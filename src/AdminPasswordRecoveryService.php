<?php

declare(strict_types=1);

final class AdminPasswordRecoveryService
{
    private const TOKEN_TTL_MINUTES = 30;

    public static function request(
        string $email
    ): void {
        $email = strtolower(
            trim($email)
        );

        if (
            !filter_var(
                $email,
                FILTER_VALIDATE_EMAIL
            )
        ) {
            throw new RuntimeException(
                'Informe um e-mail válido.'
            );
        }

        self::rateLimitRequest(
            $email
        );

        self::cleanup();

        $stmt = Database::connection()->prepare(
            'SELECT
                idAdministrador,
                nome,
                email
             FROM administradores
             WHERE email=:e
               AND ativo=1
             LIMIT 1'
        );

        $stmt->execute([
            ':e' => $email,
        ]);

        $admin = $stmt->fetch();

        /*
         * Não informamos publicamente se o e-mail existe.
         * Isso evita enumeração de contas administrativas.
         */
        if (!$admin) {
            return;
        }

        $rawToken = bin2hex(
            random_bytes(32)
        );

        $tokenHash = hash(
            'sha256',
            $rawToken
        );

        $db = Database::connection();

        $db->beginTransaction();

        try {
            $db->prepare(
                'UPDATE admin_recuperacao_senha
                 SET usadoEm=COALESCE(
                    usadoEm,
                    NOW()
                 )
                 WHERE idAdministrador=:a
                   AND usadoEm IS NULL'
            )->execute([
                ':a' =>
                    (int)$admin['idAdministrador'],
            ]);

            $db->prepare(
                'INSERT INTO admin_recuperacao_senha (
                    idAdministrador,
                    tokenHash,
                    expiraEm,
                    solicitadoIp
                 ) VALUES (
                    :a,
                    :h,
                    DATE_ADD(
                        NOW(),
                        INTERVAL 30 MINUTE
                    ),
                    :ip
                 )'
            )->execute([
                ':a' =>
                    (int)$admin['idAdministrador'],
                ':h' => $tokenHash,
                ':ip' => mb_substr(
                    Support::clientIp(),
                    0,
                    45
                ),
            ]);

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }

            throw $e;
        }

        $url = APP_URL
            . '/admin/redefinir-senha.php?token='
            . rawurlencode(
                $rawToken
            );

        $subject =
            'Recuperação de senha administrativa - '
            . SiteSettings::title();

        $html =
            '<!doctype html>'
            . '<html lang="pt-BR">'
            . '<body style="font-family:Arial,sans-serif;'
            . 'color:#253129;background:#f4f5f7;'
            . 'padding:24px">'
            . '<div style="max-width:620px;margin:0 auto;'
            . 'background:#fff;padding:28px;'
            . 'border-radius:12px">'
            . '<h2 style="margin-top:0">'
            . 'Recuperação de senha'
            . '</h2>'
            . '<p>Olá, '
            . Support::e(
                (string)$admin['nome']
            )
            . '.</p>'
            . '<p>Recebemos uma solicitação para redefinir '
            . 'a senha do seu acesso administrativo.</p>'
            . '<p style="margin:26px 0">'
            . '<a href="'
            . Support::e($url)
            . '" style="display:inline-block;'
            . 'background:#526c58;color:#fff;'
            . 'text-decoration:none;padding:12px 18px;'
            . 'border-radius:8px;font-weight:700">'
            . 'Redefinir minha senha'
            . '</a>'
            . '</p>'
            . '<p>Este link é válido por '
            . self::TOKEN_TTL_MINUTES
            . ' minutos e pode ser utilizado somente uma vez.</p>'
            . '<p style="color:#6b746e;font-size:13px">'
            . 'Se você não solicitou a recuperação, ignore esta '
            . 'mensagem. Sua senha atual continuará válida.'
            . '</p>'
            . '</div>'
            . '</body>'
            . '</html>';

        try {
            EmailService::queueUnique(
                null,
                'AdminRecuperacaoSenha',
                (string)$admin['email'],
                $subject,
                $html
            );

            AuditLog::record(
                'senha_recuperacao_solicitada',
                'administradores',
                (int)$admin['idAdministrador'],
                'Solicitação de recuperação de senha administrativa.'
            );
        } catch (Throwable $e) {
            /*
             * A resposta pública continua genérica para não
             * revelar se o e-mail informado possui uma conta.
             */
            error_log(
                'Falha ao enviar recuperação de senha administrativa: '
                . $e->getMessage()
            );
        }
    }

    public static function validToken(
        string $rawToken
    ): bool {
        if (
            !preg_match(
                '/^[a-f0-9]{64}$/',
                $rawToken
            )
        ) {
            return false;
        }

        $stmt = Database::connection()->prepare(
            'SELECT r.idRecuperacao
             FROM admin_recuperacao_senha r
             JOIN administradores a
               ON a.idAdministrador=
                  r.idAdministrador
             WHERE r.tokenHash=:h
               AND r.usadoEm IS NULL
               AND r.expiraEm>NOW()
               AND a.ativo=1
             LIMIT 1'
        );

        $stmt->execute([
            ':h' => hash(
                'sha256',
                $rawToken
            ),
        ]);

        return (bool)$stmt->fetchColumn();
    }

    public static function reset(
        string $rawToken,
        string $newPassword
    ): void {
        self::rateLimitReset();

        if (
            !preg_match(
                '/^[a-f0-9]{64}$/',
                $rawToken
            )
        ) {
            throw new RuntimeException(
                'O link de recuperação é inválido ou expirou.'
            );
        }

        if (
            strlen($newPassword) < 8
        ) {
            throw new RuntimeException(
                'A nova senha deve ter pelo menos 8 caracteres.'
            );
        }

        if (
            strlen($newPassword) > 255
        ) {
            throw new RuntimeException(
                'A nova senha é muito longa.'
            );
        }

        $db = Database::connection();

        $db->beginTransaction();

        try {
            $stmt = $db->prepare(
                'SELECT
                    r.idRecuperacao,
                    r.idAdministrador,
                    a.nome,
                    a.email
                 FROM admin_recuperacao_senha r
                 JOIN administradores a
                   ON a.idAdministrador=
                      r.idAdministrador
                 WHERE r.tokenHash=:h
                   AND r.usadoEm IS NULL
                   AND r.expiraEm>NOW()
                   AND a.ativo=1
                 LIMIT 1
                 FOR UPDATE'
            );

            $stmt->execute([
                ':h' => hash(
                    'sha256',
                    $rawToken
                ),
            ]);

            $recovery = $stmt->fetch();

            if (!$recovery) {
                throw new RuntimeException(
                    'O link de recuperação é inválido ou expirou.'
                );
            }

            $adminId =
                (int)$recovery['idAdministrador'];

            $passwordHash = password_hash(
                $newPassword,
                PASSWORD_DEFAULT
            );

            if ($passwordHash === false) {
                throw new RuntimeException(
                    'Não foi possível proteger a nova senha.'
                );
            }

            $db->prepare(
                'UPDATE administradores
                 SET
                    senha=:s,
                    falhas_login=0,
                    bloqueado_ate=NULL
                 WHERE idAdministrador=:a'
            )->execute([
                ':s' => $passwordHash,
                ':a' => $adminId,
            ]);

            /*
             * Invalida todos os links anteriores do mesmo
             * administrador, inclusive o utilizado agora.
             */
            $db->prepare(
                'UPDATE admin_recuperacao_senha
                 SET usadoEm=COALESCE(
                    usadoEm,
                    NOW()
                 )
                 WHERE idAdministrador=:a
                   AND usadoEm IS NULL'
            )->execute([
                ':a' => $adminId,
            ]);

            /*
             * Ao alterar a senha, todas as sessões
             * administrativas existentes são encerradas.
             */
            $db->prepare(
                'UPDATE admin_sessoes
                 SET encerradaEm=COALESCE(
                    encerradaEm,
                    NOW()
                 )
                 WHERE idAdministrador=:a
                   AND encerradaEm IS NULL'
            )->execute([
                ':a' => $adminId,
            ]);

            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }

            throw $e;
        }

        AuditLog::record(
            'senha_redefinida',
            'administradores',
            $adminId,
            'Senha administrativa redefinida pelo fluxo de recuperação.'
        );

        self::sendPasswordChangedNotice(
            (string)$recovery['email'],
            (string)$recovery['nome']
        );
    }

    private static function rateLimitRequest(
        string $email
    ): void {
        try {
            RateLimiter::hit(
                'admin_password_reset_ip',
                Support::clientIp(),
                6,
                30
            );

            RateLimiter::hit(
                'admin_password_reset_email',
                $email,
                3,
                30
            );
        } catch (RuntimeException) {
            throw new RuntimeException(
                'Muitas solicitações de recuperação foram feitas. Aguarde alguns minutos e tente novamente.'
            );
        }
    }

    private static function rateLimitReset(): void
    {
        try {
            RateLimiter::hit(
                'admin_password_reset_submit',
                Support::clientIp(),
                10,
                30
            );
        } catch (RuntimeException) {
            throw new RuntimeException(
                'Muitas tentativas foram realizadas. Aguarde alguns minutos e tente novamente.'
            );
        }
    }

    private static function cleanup(): void
    {
        try {
            Database::connection()->exec(
                'DELETE FROM admin_recuperacao_senha
                 WHERE
                    expiraEm<DATE_SUB(
                        NOW(),
                        INTERVAL 7 DAY
                    )
                    OR (
                        usadoEm IS NOT NULL
                        AND usadoEm<DATE_SUB(
                            NOW(),
                            INTERVAL 7 DAY
                        )
                    )'
            );
        } catch (Throwable $e) {
            error_log(
                'Falha ao limpar tokens antigos de recuperação: '
                . $e->getMessage()
            );
        }
    }

    private static function sendPasswordChangedNotice(
        string $email,
        string $name
    ): void {
        try {
            $subject =
                'Senha administrativa alterada - '
                . SiteSettings::title();

            $html =
                '<!doctype html>'
                . '<html lang="pt-BR">'
                . '<body style="font-family:Arial,sans-serif;'
                . 'color:#253129;background:#f4f5f7;'
                . 'padding:24px">'
                . '<div style="max-width:620px;margin:0 auto;'
                . 'background:#fff;padding:28px;'
                . 'border-radius:12px">'
                . '<h2 style="margin-top:0">'
                . 'Senha alterada'
                . '</h2>'
                . '<p>Olá, '
                . Support::e($name)
                . '.</p>'
                . '<p>A senha do seu acesso administrativo foi '
                . 'redefinida com sucesso.</p>'
                . '<p>Todas as sessões administrativas que estavam '
                . 'abertas foram encerradas por segurança.</p>'
                . '<p style="color:#6b746e;font-size:13px">'
                . 'Se você não realizou esta alteração, entre em '
                . 'contato imediatamente com o responsável pelo sistema.'
                . '</p>'
                . '</div>'
                . '</body>'
                . '</html>';

            EmailService::queueUnique(
                null,
                'AdminSenhaAlterada',
                $email,
                $subject,
                $html
            );
        } catch (Throwable $e) {
            /*
             * A senha já foi alterada. Uma falha no e-mail
             * de confirmação não pode desfazer a operação.
             */
            error_log(
                'Falha ao enviar confirmação de alteração de senha: '
                . $e->getMessage()
            );
        }
    }
}
