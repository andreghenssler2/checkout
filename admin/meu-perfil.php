<?php

require_once dirname(__DIR__) . '/bootstrap.php';

Auth::require();
AdminPermissionService::requirePermission(
    'perfil'
);

$adminId = (int)(
    $_SESSION['admin_id']
    ?? 0
);

$error = '';

function loadCurrentAdmin(
    int $adminId
): array {
    $stmt = Database::connection()->prepare(
        'SELECT *
         FROM administradores
         WHERE idAdministrador=:id
         LIMIT 1'
    );

    $stmt->execute([
        ':id' => $adminId,
    ]);

    $admin = $stmt->fetch();

    if (!$admin) {
        throw new RuntimeException(
            'Usuário administrativo não encontrado.'
        );
    }

    return $admin;
}

$admin = loadCurrentAdmin(
    $adminId
);

$securitySettings =
    AdminSecuritySettings::get();

$mandatoryTwoFactor =
    !empty(
        $securitySettings[
            'dois_fatores_obrigatorio_admin'
        ]
    )
    && (
        ($admin['perfil'] ?? '')
        === 'Administrador'
    );

if (
    $_SERVER['REQUEST_METHOD']
    === 'POST'
) {
    try {
        if (
            !Support::checkCsrf(
                $_POST['_csrf']
                ?? null
            )
        ) {
            throw new RuntimeException(
                'Sessão expirada. Atualize a página e tente novamente.'
            );
        }

        $action = (string)(
            $_POST['acao']
            ?? ''
        );

        if ($action === 'dados') {
            $name = trim(
                (string)(
                    $_POST['nome']
                    ?? ''
                )
            );

            $email = strtolower(
                trim(
                    (string)(
                        $_POST['email']
                        ?? ''
                    )
                )
            );

            $currentPassword =
                (string)(
                    $_POST['senha_atual']
                    ?? ''
                );

            if ($name === '') {
                throw new RuntimeException(
                    'Informe seu nome.'
                );
            }

            if (
                mb_strlen($name) > 150
            ) {
                throw new RuntimeException(
                    'O nome pode ter no máximo 150 caracteres.'
                );
            }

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

            $emailChanged =
                $email
                !== strtolower(
                    (string)$admin['email']
                );

            if ($emailChanged) {
                if (
                    !password_verify(
                        $currentPassword,
                        (string)$admin['senha']
                    )
                ) {
                    throw new RuntimeException(
                        'Informe sua senha atual para alterar o e-mail.'
                    );
                }

                $dup =
                    Database::connection()
                    ->prepare(
                        'SELECT idAdministrador
                         FROM administradores
                         WHERE email=:e
                           AND idAdministrador<>:id
                         LIMIT 1'
                    );

                $dup->execute([
                    ':e' => $email,
                    ':id' => $adminId,
                ]);

                if ($dup->fetchColumn()) {
                    throw new RuntimeException(
                        'Este e-mail já está sendo utilizado por outro administrador.'
                    );
                }
            }

            Database::connection()->prepare(
                'UPDATE administradores
                 SET
                    nome=:n,
                    email=:e
                 WHERE idAdministrador=:id'
            )->execute([
                ':n' => $name,
                ':e' => $email,
                ':id' => $adminId,
            ]);

            $_SESSION['admin_nome'] =
                $name;

            AuditLog::record(
                'meu_perfil_atualizado',
                'administradores',
                $adminId,
                'Dados do próprio perfil foram atualizados.',
                [
                    'nome' => $name,
                    'email_alterado' =>
                        $emailChanged,
                ]
            );

            Support::flash(
                'success',
                'Seus dados foram atualizados.'
            );

            Support::redirect(
                '/admin/meu-perfil.php'
            );
        }

        if ($action === 'senha') {
            $currentPassword =
                (string)(
                    $_POST['senha_atual']
                    ?? ''
                );

            $newPassword =
                (string)(
                    $_POST['nova_senha']
                    ?? ''
                );

            $confirmation =
                (string)(
                    $_POST['confirmar_senha']
                    ?? ''
                );

            if (
                !password_verify(
                    $currentPassword,
                    (string)$admin['senha']
                )
            ) {
                throw new RuntimeException(
                    'A senha atual está incorreta.'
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

            if (
                !hash_equals(
                    $newPassword,
                    $confirmation
                )
            ) {
                throw new RuntimeException(
                    'A confirmação da nova senha não confere.'
                );
            }

            if (
                password_verify(
                    $newPassword,
                    (string)$admin['senha']
                )
            ) {
                throw new RuntimeException(
                    'A nova senha deve ser diferente da senha atual.'
                );
            }

            $passwordHash =
                password_hash(
                    $newPassword,
                    PASSWORD_DEFAULT
                );

            if ($passwordHash === false) {
                throw new RuntimeException(
                    'Não foi possível proteger a nova senha.'
                );
            }

            $db =
                Database::connection();

            $db->beginTransaction();

            try {
                $db->prepare(
                    'UPDATE administradores
                     SET
                        senha=:s,
                        falhas_login=0,
                        bloqueado_ate=NULL
                     WHERE idAdministrador=:id'
                )->execute([
                    ':s' => $passwordHash,
                    ':id' => $adminId,
                ]);

                $db->prepare(
                    'UPDATE admin_recuperacao_senha
                     SET usadoEm=COALESCE(
                        usadoEm,
                        NOW()
                     )
                     WHERE idAdministrador=:id
                       AND usadoEm IS NULL'
                )->execute([
                    ':id' => $adminId,
                ]);

                $db->commit();
            } catch (Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }

                throw $e;
            }

            $closed =
                Auth::revokeOtherSessions();

            session_regenerate_id(
                true
            );

            AuditLog::record(
                'senha_alterada_meu_perfil',
                'administradores',
                $adminId,
                'Senha alterada pelo próprio usuário.',
                [
                    'outras_sessoes_encerradas' =>
                        $closed,
                ]
            );

            Support::flash(
                'success',
                'Senha alterada com sucesso. '
                . (
                    $closed > 0
                        ? $closed
                            . ' outra(s) sessão(ões) foram encerradas.'
                        : ''
                )
            );

            Support::redirect(
                '/admin/meu-perfil.php'
            );
        }

        if ($action === 'dois_fatores') {
            $currentPassword =
                (string)(
                    $_POST['senha_atual']
                    ?? ''
                );

            if (
                !password_verify(
                    $currentPassword,
                    (string)$admin['senha']
                )
            ) {
                throw new RuntimeException(
                    'Informe sua senha atual para alterar a autenticação em dois fatores.'
                );
            }

            $enable =
                !empty(
                    $_POST['dois_fatores_ativo']
                );

            if (
                $mandatoryTwoFactor
                && !$enable
            ) {
                throw new RuntimeException(
                    'O segundo fator é obrigatório para o seu perfil e não pode ser desativado.'
                );
            }

            Database::connection()->prepare(
                'UPDATE administradores
                 SET dois_fatores_ativo=:d
                 WHERE idAdministrador=:id'
            )->execute([
                ':d' => $enable ? 1 : 0,
                ':id' => $adminId,
            ]);

            AuditLog::record(
                'meu_perfil_2fa',
                'administradores',
                $adminId,
                $enable
                    ? 'Autenticação em dois fatores ativada pelo usuário.'
                    : 'Autenticação em dois fatores desativada pelo usuário.'
            );

            Support::flash(
                'success',
                $enable
                    ? 'Autenticação em dois fatores ativada.'
                    : 'Autenticação em dois fatores desativada.'
            );

            Support::redirect(
                '/admin/meu-perfil.php'
            );
        }

        if (
            $action
            === 'encerrar_outras_sessoes'
        ) {
            $closed =
                Auth::revokeOtherSessions();

            Support::flash(
                'success',
                $closed > 0
                    ? $closed
                        . ' outra(s) sessão(ões) foram encerradas.'
                    : 'Não havia outras sessões abertas.'
            );

            Support::redirect(
                '/admin/meu-perfil.php'
            );
        }

        throw new RuntimeException(
            'Ação inválida.'
        );
    } catch (Throwable $e) {
        $error = $e->getMessage();

        $admin = loadCurrentAdmin(
            $adminId
        );
    }
}

$sessions =
    Auth::sessions();

$loginStmt =
    Database::connection()->prepare(
        'SELECT
            sucesso,
            motivo,
            ip,
            criadoEm
         FROM admin_login_historico
         WHERE idAdministrador=:id
         ORDER BY criadoEm DESC
         LIMIT 8'
    );

$loginStmt->execute([
    ':id' => $adminId,
]);

$loginHistory =
    $loginStmt->fetchAll();

$pageTitle = 'Meu Perfil';

require __DIR__ . '/_header.php';
?>

<?php if ($error): ?>
    <div class="alert error">
        <?= Support::e($error) ?>
    </div>
<?php endif; ?>

<div class="profile-overview-grid">
    <section class="panel profile-summary-card">
        <div class="profile-avatar">
            <?= Support::e(
                mb_strtoupper(
                    mb_substr(
                        trim(
                            (string)$admin['nome']
                        ),
                        0,
                        1
                    )
                )
            ) ?>
        </div>

        <div>
            <span class="content-type-badge">
                Meu Perfil
            </span>

            <h2>
                <?= Support::e(
                    $admin['nome']
                ) ?>
            </h2>

            <p>
                <?= Support::e(
                    $admin['email']
                ) ?>
            </p>
        </div>
    </section>

    <section class="panel profile-security-card">
        <div>
            <small>Perfil de acesso</small>
            <strong>
                <?= Support::e(
                    $admin['perfil']
                ) ?>
            </strong>
        </div>

        <div>
            <small>2FA</small>
            <strong>
                <?= (
                    !empty(
                        $admin[
                            'dois_fatores_ativo'
                        ]
                    )
                    || $mandatoryTwoFactor
                )
                    ? 'Ativo'
                    : 'Desativado' ?>
            </strong>
        </div>

        <div>
            <small>Último login</small>
            <strong>
                <?= !empty(
                    $admin['ultimo_login']
                )
                    ? Support::e(
                        date(
                            'd/m/Y H:i',
                            strtotime(
                                (string)$admin[
                                    'ultimo_login'
                                ]
                            )
                        )
                    )
                    : '—' ?>
            </strong>
        </div>

        <div>
            <small>Conta criada em</small>
            <strong>
                <?= Support::e(
                    date(
                        'd/m/Y',
                        strtotime(
                            (string)$admin[
                                'criadoEm'
                            ]
                        )
                    )
                ) ?>
            </strong>
        </div>
    </section>
</div>

<div class="profile-columns">
    <section class="panel">
        <h2>Dados do perfil</h2>

        <p class="form-note">
            Você pode alterar seu nome e e-mail.
            Para trocar o e-mail, informe sua senha atual.
        </p>

        <form method="post">
            <input
                type="hidden"
                name="_csrf"
                value="<?= Support::csrf() ?>"
            >

            <input
                type="hidden"
                name="acao"
                value="dados"
            >

            <label>
                Nome
                <input
                    name="nome"
                    maxlength="150"
                    value="<?= Support::e(
                        $admin['nome']
                    ) ?>"
                    autocomplete="name"
                    required
                >
            </label>

            <label>
                E-mail
                <input
                    type="email"
                    name="email"
                    maxlength="180"
                    value="<?= Support::e(
                        $admin['email']
                    ) ?>"
                    autocomplete="email"
                    required
                >
            </label>

            <label>
                Senha atual
                <input
                    type="password"
                    name="senha_atual"
                    autocomplete="current-password"
                >
                <small>
                    Necessária somente se você alterar o e-mail.
                </small>
            </label>

            <button
                class="btn primary"
                type="submit"
            >
                Salvar dados
            </button>
        </form>
    </section>

    <section class="panel">
        <h2>Alterar senha</h2>

        <p class="form-note">
            A nova senha deve ter pelo menos
            8 caracteres.
        </p>

        <form method="post">
            <input
                type="hidden"
                name="_csrf"
                value="<?= Support::csrf() ?>"
            >

            <input
                type="hidden"
                name="acao"
                value="senha"
            >

            <label>
                Senha atual
                <input
                    type="password"
                    name="senha_atual"
                    autocomplete="current-password"
                    required
                >
            </label>

            <label>
                Nova senha
                <input
                    type="password"
                    name="nova_senha"
                    minlength="8"
                    maxlength="255"
                    autocomplete="new-password"
                    required
                >
            </label>

            <label>
                Confirmar nova senha
                <input
                    type="password"
                    name="confirmar_senha"
                    minlength="8"
                    maxlength="255"
                    autocomplete="new-password"
                    required
                >
            </label>

            <button
                class="btn primary"
                type="submit"
            >
                Alterar senha
            </button>
        </form>
    </section>
</div>

<section class="panel">
    <h2>Autenticação em dois fatores</h2>

    <?php if ($mandatoryTwoFactor): ?>
        <div class="alert success">
            O segundo fator é obrigatório
            para administradores conforme
            a política de segurança do sistema.
        </div>
    <?php endif; ?>

    <form
        method="post"
        class="profile-2fa-form"
    >
        <input
            type="hidden"
            name="_csrf"
            value="<?= Support::csrf() ?>"
        >

        <input
            type="hidden"
            name="acao"
            value="dois_fatores"
        >

        <label class="profile-toggle-row">
            <input
                type="checkbox"
                name="dois_fatores_ativo"
                value="1"
                <?= (
                    !empty(
                        $admin[
                            'dois_fatores_ativo'
                        ]
                    )
                    || $mandatoryTwoFactor
                )
                    ? 'checked'
                    : '' ?>
                <?= $mandatoryTwoFactor
                    ? 'disabled'
                    : '' ?>
            >

            <span>
                <strong>
                    Exigir código enviado por e-mail
                    ao entrar
                </strong>

                <small>
                    Depois da senha, o sistema envia
                    um código de 6 dígitos para seu
                    e-mail administrativo.
                </small>
            </span>
        </label>

        <?php if ($mandatoryTwoFactor): ?>
            <input
                type="hidden"
                name="dois_fatores_ativo"
                value="1"
            >
        <?php endif; ?>

        <label>
            Senha atual
            <input
                type="password"
                name="senha_atual"
                autocomplete="current-password"
                required
            >
        </label>

        <button
            class="btn"
            type="submit"
        >
            Salvar segurança
        </button>
    </form>
</section>

<section class="panel tablewrap">
    <div class="profile-section-head">
        <div>
            <h2>Sessões abertas</h2>

            <p class="form-note">
                Confira onde sua conta administrativa
                está conectada.
            </p>
        </div>

        <?php if (count($sessions) > 1): ?>
            <form method="post">
                <input
                    type="hidden"
                    name="_csrf"
                    value="<?= Support::csrf() ?>"
                >

                <input
                    type="hidden"
                    name="acao"
                    value="encerrar_outras_sessoes"
                >

                <button
                    class="btn"
                    type="submit"
                >
                    Encerrar outras sessões
                </button>
            </form>
        <?php endif; ?>
    </div>

    <table>
        <thead>
        <tr>
            <th>IP</th>
            <th>Navegador</th>
            <th>Último uso</th>
            <th>Expira</th>
        </tr>
        </thead>

        <tbody>
        <?php foreach ($sessions as $session): ?>
            <tr>
                <td>
                    <?= Support::e(
                        $session['ip']
                        ?? ''
                    ) ?>
                </td>

                <td>
                    <small>
                        <?= Support::e(
                            mb_strimwidth(
                                (string)(
                                    $session[
                                        'user_agent'
                                    ]
                                    ?? ''
                                ),
                                0,
                                95,
                                '…'
                            )
                        ) ?>
                    </small>
                </td>

                <td>
                    <?= Support::e(
                        date(
                            'd/m/Y H:i',
                            strtotime(
                                (string)$session[
                                    'ultimoUsoEm'
                                ]
                            )
                        )
                    ) ?>
                </td>

                <td>
                    <?= Support::e(
                        date(
                            'd/m/Y H:i',
                            strtotime(
                                (string)$session[
                                    'expiraEm'
                                ]
                            )
                        )
                    ) ?>
                </td>
            </tr>
        <?php endforeach; ?>

        <?php if (!$sessions): ?>
            <tr>
                <td colspan="4">
                    Nenhuma sessão ativa encontrada.
                </td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>
</section>

<section class="panel tablewrap">
    <h2>Histórico recente de acesso</h2>

    <table>
        <thead>
        <tr>
            <th>Data</th>
            <th>Resultado</th>
            <th>Motivo</th>
            <th>IP</th>
        </tr>
        </thead>

        <tbody>
        <?php foreach (
            $loginHistory
            as $login
        ): ?>
            <tr>
                <td>
                    <?= Support::e(
                        date(
                            'd/m/Y H:i',
                            strtotime(
                                (string)$login[
                                    'criadoEm'
                                ]
                            )
                        )
                    ) ?>
                </td>

                <td>
                    <span
                        class="badge <?= !empty(
                            $login['sucesso']
                        )
                            ? 'paid'
                            : 'muted' ?>"
                    >
                        <?= !empty(
                            $login['sucesso']
                        )
                            ? 'Sucesso'
                            : 'Falha' ?>
                    </span>
                </td>

                <td>
                    <?= Support::e(
                        $login['motivo']
                        ?? ''
                    ) ?>
                </td>

                <td>
                    <?= Support::e(
                        $login['ip']
                        ?? ''
                    ) ?>
                </td>
            </tr>
        <?php endforeach; ?>

        <?php if (!$loginHistory): ?>
            <tr>
                <td colspan="4">
                    Nenhum acesso registrado.
                </td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>
</section>

<?php require __DIR__ . '/_footer.php'; ?>
