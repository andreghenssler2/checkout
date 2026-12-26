<?php

declare(strict_types=1);

final class Auth
{
    private const SESSION_TOKEN_KEY =
        '_admin_session_token';

    private const TWO_FACTOR_KEY =
        '_admin_2fa';

    public static function attempt(
        string $email,
        string $password
    ): bool {
        $email = strtolower(trim($email));

        RateLimiter::hit(
            'admin_login_ip',
            Support::clientIp(),
            20,
            30
        );

        $stmt = Database::connection()->prepare(
            'SELECT *
             FROM administradores
             WHERE email=:email
             LIMIT 1'
        );

        $stmt->execute([
            ':email' => $email,
        ]);

        $admin = $stmt->fetch();

        if (!$admin || empty($admin['ativo'])) {
            self::recordLogin(
                null,
                $email,
                false,
                'Credenciais inválidas'
            );

            return false;
        }

        if (
            !empty($admin['bloqueado_ate'])
            && strtotime(
                (string)$admin['bloqueado_ate']
            ) > time()
        ) {
            self::recordLogin(
                (int)$admin['idAdministrador'],
                $email,
                false,
                'Conta temporariamente bloqueada'
            );

            return false;
        }

        if (
            !password_verify(
                $password,
                (string)$admin['senha']
            )
        ) {
            self::registerFailure($admin);

            self::recordLogin(
                (int)$admin['idAdministrador'],
                $email,
                false,
                'Senha inválida'
            );

            return false;
        }

        Database::connection()->prepare(
            'UPDATE administradores
             SET falhas_login=0,bloqueado_ate=NULL
             WHERE idAdministrador=:id'
        )->execute([
            ':id' => (int)$admin['idAdministrador'],
        ]);

        $settings =
            AdminSecuritySettings::get();

        $requires2fa =
            !empty($admin['dois_fatores_ativo'])
            || (
                !empty(
                    $settings[
                        'dois_fatores_obrigatorio_admin'
                    ]
                )
                && (
                    ($admin['perfil'] ?? 'Administrador')
                    === 'Administrador'
                )
            );

        if ($requires2fa) {
            self::startTwoFactor($admin);

            return false;
        }

        self::finishLogin($admin);

        return true;
    }

    public static function pendingTwoFactor(): bool
    {
        $pending = $_SESSION[
            self::TWO_FACTOR_KEY
        ] ?? null;

        return is_array($pending)
            && !empty($pending['admin_id'])
            && !empty($pending['hash'])
            && (int)($pending['expires'] ?? 0) >= time();
    }

    public static function pendingTwoFactorEmail(): string
    {
        $pending = $_SESSION[
            self::TWO_FACTOR_KEY
        ] ?? [];

        return (string)(
            $pending['email']
            ?? ''
        );
    }

    public static function verifyTwoFactor(
        string $code
    ): bool {
        $pending = $_SESSION[
            self::TWO_FACTOR_KEY
        ] ?? null;

        if (
            !is_array($pending)
            || !self::pendingTwoFactor()
        ) {
            unset(
                $_SESSION[
                    self::TWO_FACTOR_KEY
                ]
            );

            return false;
        }

        $attempts = (int)(
            $pending['attempts']
            ?? 0
        ) + 1;

        $_SESSION[
            self::TWO_FACTOR_KEY
        ]['attempts'] = $attempts;

        if ($attempts > 5) {
            self::recordLogin(
                (int)$pending['admin_id'],
                (string)$pending['email'],
                false,
                '2FA excedeu tentativas'
            );

            unset(
                $_SESSION[
                    self::TWO_FACTOR_KEY
                ]
            );

            return false;
        }

        $code = preg_replace(
            '/\D+/',
            '',
            $code
        ) ?? '';

        if (
            strlen($code) !== 6
            || !password_verify(
                $code,
                (string)$pending['hash']
            )
        ) {
            return false;
        }

        $stmt = Database::connection()->prepare(
            'SELECT *
             FROM administradores
             WHERE idAdministrador=:id
               AND ativo=1
             LIMIT 1'
        );

        $stmt->execute([
            ':id' => (int)$pending['admin_id'],
        ]);

        $admin = $stmt->fetch();

        unset(
            $_SESSION[
                self::TWO_FACTOR_KEY
            ]
        );

        if (!$admin) {
            return false;
        }

        self::finishLogin($admin);

        return true;
    }

    public static function check(): bool
    {
        $adminId = (int)(
            $_SESSION['admin_id']
            ?? 0
        );

        $token = (string)(
            $_SESSION[
                self::SESSION_TOKEN_KEY
            ]
            ?? ''
        );

        if (
            $adminId <= 0
            || !preg_match(
                '/^[a-f0-9]{64}$/',
                $token
            )
        ) {
            return false;
        }

        $stmt = Database::connection()->prepare(
            'SELECT
                s.idSessao,
                s.expiraEm,
                a.nome,
                a.email,
                a.perfil,
                a.ativo
             FROM admin_sessoes s
             JOIN administradores a
               ON a.idAdministrador=s.idAdministrador
             WHERE s.idAdministrador=:a
               AND s.token=:t
               AND s.encerradaEm IS NULL
               AND s.expiraEm>NOW()
               AND a.ativo=1
             LIMIT 1'
        );

        $stmt->execute([
            ':a' => $adminId,
            ':t' => $token,
        ]);

        $session = $stmt->fetch();

        if (!$session) {
            self::clearSessionState();

            return false;
        }

        $_SESSION['admin_nome'] =
            (string)$session['nome'];

        $_SESSION['admin_perfil'] =
            (string)$session['perfil'];

        Database::connection()->prepare(
            'UPDATE admin_sessoes
             SET ultimoUsoEm=NOW()
             WHERE idSessao=:id'
        )->execute([
            ':id' => (int)$session['idSessao'],
        ]);

        return true;
    }

    public static function require(): void
    {
        if (!self::check()) {
            Support::redirect(
                '/admin/login.php'
            );
        }

        AdminPermissionService::assertCurrentPath();
    }

    public static function currentAdmin(): ?array
    {
        if (!self::check()) {
            return null;
        }

        $stmt = Database::connection()->prepare(
            'SELECT
                idAdministrador,nome,email,perfil,
                dois_fatores_ativo,ativo,
                ultimo_login,criadoEm
             FROM administradores
             WHERE idAdministrador=:id
             LIMIT 1'
        );

        $stmt->execute([
            ':id' => (int)$_SESSION['admin_id'],
        ]);

        return $stmt->fetch() ?: null;
    }

    public static function currentProfile(): string
    {
        return (string)(
            $_SESSION['admin_perfil']
            ?? 'Consulta'
        );
    }

    public static function sessions(): array
    {
        if (!self::check()) {
            return [];
        }

        $stmt = Database::connection()->prepare(
            'SELECT *
             FROM admin_sessoes
             WHERE idAdministrador=:a
               AND encerradaEm IS NULL
               AND expiraEm>NOW()
             ORDER BY ultimoUsoEm DESC'
        );

        $stmt->execute([
            ':a' => (int)$_SESSION['admin_id'],
        ]);

        return $stmt->fetchAll();
    }

public static function revokeOtherSessions(): int
{
    if (!self::check()) {
        return 0;
    }

    $token = (string)(
        $_SESSION[
            self::SESSION_TOKEN_KEY
        ]
        ?? ''
    );

    if (
        !preg_match(
            '/^[a-f0-9]{64}$/',
            $token
        )
    ) {
        return 0;
    }

    $stmt = Database::connection()->prepare(
        'UPDATE admin_sessoes
         SET encerradaEm=NOW()
         WHERE idAdministrador=:a
           AND token<>:t
           AND encerradaEm IS NULL'
    );

    $stmt->execute([
        ':a' => (int)$_SESSION['admin_id'],
        ':t' => $token,
    ]);

    $count = $stmt->rowCount();

    if ($count > 0) {
        AuditLog::record(
            'sessoes_secundarias_encerradas',
            'admin_sessoes',
            (int)$_SESSION['admin_id'],
            'Outras sessões administrativas foram encerradas.',
            [
                'quantidade' => $count,
            ]
        );
    }

    return $count;
}

    public static function revokeSession(
        int $sessionId
    ): void {
        if (!self::check()) {
            return;
        }

        Database::connection()->prepare(
            'UPDATE admin_sessoes
             SET encerradaEm=NOW()
             WHERE idSessao=:s
               AND idAdministrador=:a'
        )->execute([
            ':s' => $sessionId,
            ':a' => (int)$_SESSION['admin_id'],
        ]);

        AuditLog::record(
            'sessao_encerrada',
            'admin_sessoes',
            $sessionId,
            'Sessão administrativa encerrada manualmente.'
        );
    }

    public static function logout(): void
    {
        $token = (string)(
            $_SESSION[
                self::SESSION_TOKEN_KEY
            ]
            ?? ''
        );

        if (
            preg_match(
                '/^[a-f0-9]{64}$/',
                $token
            )
        ) {
            Database::connection()->prepare(
                'UPDATE admin_sessoes
                 SET encerradaEm=NOW()
                 WHERE token=:t'
            )->execute([
                ':t' => $token,
            ]);
        }

        AuditLog::record(
            'logout',
            'administradores',
            $_SESSION['admin_id'] ?? null,
            'Logout administrativo.'
        );

        self::clearSessionState();

        session_regenerate_id(true);
    }

    private static function finishLogin(
        array $admin
    ): void {
        session_regenerate_id(true);

        $profile = (string)(
            $admin['perfil']
            ?? 'Administrador'
        );

        if (
            !isset(
                AdminPermissionService::profiles()[
                    $profile
                ]
            )
        ) {
            $profile = 'Consulta';
        }

        $settings =
            AdminSecuritySettings::get();

        $hours = max(
            1,
            min(
                168,
                (int)(
                    $settings['sessao_horas']
                    ?? 12
                )
            )
        );

        $token = bin2hex(
            random_bytes(32)
        );

        $_SESSION['admin_id'] =
            (int)$admin['idAdministrador'];

        $_SESSION['admin_nome'] =
            (string)$admin['nome'];

        $_SESSION['admin_perfil'] =
            $profile;

        $_SESSION[
            self::SESSION_TOKEN_KEY
        ] = $token;

        Database::connection()->prepare(
            "INSERT INTO admin_sessoes (
                idAdministrador,token,ip,user_agent,expiraEm
             ) VALUES (
                :a,:t,:ip,:ua,
                DATE_ADD(NOW(),INTERVAL {$hours} HOUR)
             )"
        )->execute([
            ':a' => (int)$admin['idAdministrador'],
            ':t' => $token,
            ':ip' => mb_substr(
                Support::clientIp(),
                0,
                45
            ),
            ':ua' => mb_substr(
                (string)(
                    $_SERVER['HTTP_USER_AGENT']
                    ?? ''
                ),
                0,
                300
            ),
        ]);

        Database::connection()->prepare(
            'UPDATE administradores
             SET
                ultimo_login=NOW(),
                falhas_login=0,
                bloqueado_ate=NULL
             WHERE idAdministrador=:id'
        )->execute([
            ':id' => (int)$admin['idAdministrador'],
        ]);

        self::recordLogin(
            (int)$admin['idAdministrador'],
            (string)$admin['email'],
            true,
            'Login concluído'
        );

        AuditLog::record(
            'login',
            'administradores',
            (int)$admin['idAdministrador'],
            'Login administrativo concluído.'
        );
    }

    private static function startTwoFactor(
        array $admin
    ): void {
        $code = (string)random_int(
            100000,
            999999
        );

        $_SESSION[
            self::TWO_FACTOR_KEY
        ] = [
            'admin_id' =>
                (int)$admin['idAdministrador'],
            'email' =>
                (string)$admin['email'],
            'hash' => password_hash(
                $code,
                PASSWORD_DEFAULT
            ),
            'expires' => time() + 600,
            'attempts' => 0,
        ];

        try {
            self::sendTwoFactorCode(
                (string)$admin['email'],
                (string)$admin['nome'],
                $code
            );
        } catch (Throwable $e) {
            unset(
                $_SESSION[
                    self::TWO_FACTOR_KEY
                ]
            );

            throw $e;
        }
    }

    private static function sendTwoFactorCode(
        string $email,
        string $name,
        string $code
    ): void {
        $settings = EmailSettings::get();

        $from = trim(
            (string)(
                $settings['remetente_email']
                ?? ''
            )
        );

        $fromName = preg_replace(
            '/[\r\n]+/',
            ' ',
            (string)(
                $settings['remetente_nome']
                ?? SiteSettings::title()
            )
        ) ?: SiteSettings::title();

        if (
            !filter_var(
                $email,
                FILTER_VALIDATE_EMAIL
            )
            || !filter_var(
                $from,
                FILTER_VALIDATE_EMAIL
            )
        ) {
            throw new RuntimeException(
                'Não foi possível enviar o código de autenticação. Confira a configuração de e-mail.'
            );
        }

        $subject = 'Código de acesso administrativo - '
            . SiteSettings::title();

        if (
            function_exists(
                'mb_encode_mimeheader'
            )
        ) {
            $subject = mb_encode_mimeheader(
                $subject,
                'UTF-8',
                'B',
                "\r\n"
            );
        }

        $html =
            '<!doctype html><html><body style="font-family:Arial,sans-serif">'
            . '<h2>Confirmação de acesso</h2>'
            . '<p>Olá, '
            . Support::e($name)
            . '.</p>'
            . '<p>Seu código administrativo é:</p>'
            . '<div style="font-size:32px;font-weight:800;letter-spacing:6px">'
            . Support::e($code)
            . '</div>'
            . '<p>O código é válido por 10 minutos.</p>'
            . '</body></html>';

        $headers = [
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'From: '
                . $fromName
                . ' <'
                . $from
                . '>',
        ];

        if (
            !mail(
                $email,
                $subject,
                $html,
                implode(
                    "\r\n",
                    $headers
                )
            )
        ) {
            throw new RuntimeException(
                'Não foi possível enviar o código de autenticação.'
            );
        }
    }

    private static function registerFailure(
        array $admin
    ): void {
        $settings =
            AdminSecuritySettings::get();

        $max = max(
            3,
            min(
                20,
                (int)(
                    $settings['max_falhas_login']
                    ?? 5
                )
            )
        );

        $minutes = max(
            1,
            min(
                1440,
                (int)(
                    $settings['bloqueio_minutos']
                    ?? 15
                )
            )
        );

        $failures =
            (int)($admin['falhas_login'] ?? 0)
            + 1;

        if ($failures >= $max) {
            $stmt = Database::connection()->prepare(
                'UPDATE administradores
                 SET
                    falhas_login=0,
                    bloqueado_ate=DATE_ADD(
                        NOW(),
                        INTERVAL :m MINUTE
                    )
                 WHERE idAdministrador=:id'
            );

            $stmt->bindValue(
                ':m',
                $minutes,
                PDO::PARAM_INT
            );

            $stmt->bindValue(
                ':id',
                (int)$admin['idAdministrador'],
                PDO::PARAM_INT
            );

            $stmt->execute();

            return;
        }

        Database::connection()->prepare(
            'UPDATE administradores
             SET falhas_login=:f
             WHERE idAdministrador=:id'
        )->execute([
            ':f' => $failures,
            ':id' => (int)$admin['idAdministrador'],
        ]);
    }

    private static function recordLogin(
        ?int $adminId,
        string $email,
        bool $success,
        string $reason
    ): void {
        try {
            Database::connection()->prepare(
                'INSERT INTO admin_login_historico (
                    idAdministrador,email,sucesso,motivo,
                    ip,user_agent
                 ) VALUES (
                    :a,:e,:s,:m,:ip,:ua
                 )'
            )->execute([
                ':a' => $adminId,
                ':e' => mb_substr(
                    strtolower(trim($email)),
                    0,
                    180
                ),
                ':s' => $success ? 1 : 0,
                ':m' => mb_substr(
                    $reason,
                    0,
                    120
                ),
                ':ip' => mb_substr(
                    Support::clientIp(),
                    0,
                    45
                ),
                ':ua' => mb_substr(
                    (string)(
                        $_SERVER['HTTP_USER_AGENT']
                        ?? ''
                    ),
                    0,
                    300
                ),
            ]);
        } catch (Throwable $e) {
            error_log(
                'Falha ao registrar login: '
                . $e->getMessage()
            );
        }
    }

    private static function clearSessionState(): void
    {
        unset(
            $_SESSION['admin_id'],
            $_SESSION['admin_nome'],
            $_SESSION['admin_perfil'],
            $_SESSION[
                self::SESSION_TOKEN_KEY
            ],
            $_SESSION[
                self::TWO_FACTOR_KEY
            ]
        );
    }
}
