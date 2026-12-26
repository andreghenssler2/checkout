<?php

declare(strict_types=1);

final class DonorPortalService
{
    private const SESSION_KEY = 'doador_portal_id';
    private const CODE_MINUTES = 15;
    private const MAX_ATTEMPTS = 5;

    public static function requestCode(string $email): void
    {
        $email = strtolower(trim($email));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $db = Database::connection();

        $stmt = $db->prepare(
            'SELECT *
             FROM doadores
             WHERE LOWER(email)=:e
             ORDER BY idDoador DESC
             LIMIT 1'
        );
        $stmt->execute([':e' => $email]);
        $donor = $stmt->fetch();

        if (!$donor) {
            return;
        }

        /*
         * Limita reenvios por e-mail: no máximo um código a cada minuto.
         */
        $check = $db->prepare(
            'SELECT criadoEm
             FROM doador_acessos
             WHERE email=:e
             ORDER BY idAcesso DESC
             LIMIT 1'
        );
        $check->execute([':e' => $email]);
        $last = $check->fetchColumn();

        if (
            $last
            && strtotime((string)$last) > time() - 60
        ) {
            return;
        }

        $code = (string)random_int(100000, 999999);
        $hash = password_hash($code, PASSWORD_DEFAULT);

        $db->prepare(
            'INSERT INTO doador_acessos (
                idDoador,email,codigo_hash,expiraEm
             ) VALUES (
                :d,:e,:h,DATE_ADD(NOW(),INTERVAL 15 MINUTE)
             )'
        )->execute([
            ':d' => (int)$donor['idDoador'],
            ':e' => $email,
            ':h' => $hash,
        ]);

        $body = self::layout(
            'Seu código de acesso',
            '<p>Olá, '
            . Support::e((string)$donor['nome'])
            . '.</p>'
            . '<p>Use o código abaixo para acessar seus pagamentos e comprovantes:</p>'
            . '<div style="font-size:30px;font-weight:800;letter-spacing:6px;'
            . 'padding:16px 20px;background:#f2f4f2;border-radius:10px;'
            . 'text-align:center">'
            . Support::e($code)
            . '</div>'
            . '<p>O código é válido por '
            . self::CODE_MINUTES
            . ' minutos.</p>'
            . '<p style="color:#667067;font-size:13px">'
            . 'Se você não solicitou este acesso, ignore este e-mail.'
            . '</p>'
        );

        EmailService::queueUnique(
            null,
            'AcessoDoador',
            $email,
            'Código de acesso - ' . SiteSettings::title(),
            $body
        );
    }

    public static function verify(
        string $email,
        string $code
    ): bool {
        $email = strtolower(trim($email));
        $code = preg_replace('/\D+/', '', $code) ?? '';

        if (
            !filter_var($email, FILTER_VALIDATE_EMAIL)
            || strlen($code) !== 6
        ) {
            return false;
        }

        $db = Database::connection();

        $stmt = $db->prepare(
            'SELECT *
             FROM doador_acessos
             WHERE email=:e
               AND usadoEm IS NULL
               AND expiraEm>=NOW()
               AND tentativas<:max
             ORDER BY idAcesso DESC
             LIMIT 1'
        );

        $stmt->bindValue(':e', $email);
        $stmt->bindValue(
            ':max',
            self::MAX_ATTEMPTS,
            PDO::PARAM_INT
        );
        $stmt->execute();

        $access = $stmt->fetch();

        if (!$access) {
            return false;
        }

        $db->prepare(
            'UPDATE doador_acessos
             SET tentativas=tentativas+1
             WHERE idAcesso=:id'
        )->execute([
            ':id' => (int)$access['idAcesso'],
        ]);

        if (
            !password_verify(
                $code,
                (string)$access['codigo_hash']
            )
        ) {
            return false;
        }

        $db->prepare(
            'UPDATE doador_acessos
             SET usadoEm=NOW()
             WHERE idAcesso=:id'
        )->execute([
            ':id' => (int)$access['idAcesso'],
        ]);

        session_regenerate_id(true);
        $_SESSION[self::SESSION_KEY] =
            (int)$access['idDoador'];

        return true;
    }

    public static function check(): bool
    {
        return !empty($_SESSION[self::SESSION_KEY]);
    }

    public static function donorId(): int
    {
        return (int)(
            $_SESSION[self::SESSION_KEY]
            ?? 0
        );
    }

    public static function requireLogin(): void
    {
        if (!self::check()) {
            Support::redirect('/minha-conta/');
        }
    }

    public static function logout(): void
    {
        unset($_SESSION[self::SESSION_KEY]);
        session_regenerate_id(true);
    }

    public static function donor(): ?array
    {
        $id = self::donorId();

        if ($id <= 0) {
            return null;
        }

        $stmt = Database::connection()->prepare(
            'SELECT *
             FROM doadores
             WHERE idDoador=:id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);

        return $stmt->fetch() ?: null;
    }

    public static function payments(): array
    {
        self::requireLogin();

        $stmt = Database::connection()->prepare(
            "SELECT
                p.*,
                COALESCE(o.titulo,pe.titulo) AS titulo,
                CASE
                    WHEN p.idPalpite IS NOT NULL THEN 'Palpite'
                    ELSE 'Oferta'
                END AS tipo,
                c.token AS comprovanteToken,
                c.numero AS comprovanteNumero
             FROM pagamentos p
             LEFT JOIN ofertas o
               ON o.idOferta=p.idOferta
             LEFT JOIN palpites pl
               ON pl.idPalpite=p.idPalpite
             LEFT JOIN palpites_eventos pe
               ON pe.idEventoPalpite=pl.idEventoPalpite
             LEFT JOIN comprovantes c
               ON c.idPagamento=p.idPagamento
             WHERE p.idDoador=:d
             ORDER BY p.criadoEm DESC"
        );

        $stmt->execute([
            ':d' => self::donorId(),
        ]);

        return $stmt->fetchAll();
    }

    public static function recurrences(): array
    {
        self::requireLogin();

        $stmt = Database::connection()->prepare(
            "SELECT
                r.*,
                o.titulo
             FROM ofertas_recorrencias r
             JOIN ofertas o
               ON o.idOferta=r.idOferta
             WHERE r.idDoador=:d
             ORDER BY r.criadoEm DESC"
        );

        $stmt->execute([
            ':d' => self::donorId(),
        ]);

        return $stmt->fetchAll();
    }

    private static function layout(
        string $title,
        string $content
    ): string {
        return '<!doctype html><html><body style="margin:0;background:#f3f5f3;'
            . 'font-family:Arial,sans-serif;color:#253229">'
            . '<div style="max-width:620px;margin:0 auto;padding:24px">'
            . '<div style="background:#fff;border-radius:12px;padding:26px">'
            . '<h2 style="margin-top:0">'
            . Support::e($title)
            . '</h2>'
            . $content
            . '</div></div></body></html>';
    }
}
