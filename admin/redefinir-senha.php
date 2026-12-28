<?php

require_once dirname(__DIR__) . '/bootstrap.php';

if (Auth::check()) {
    Support::redirect('/admin/');
}

$sessionKey =
    '_admin_password_reset_token';

$incomingToken = trim(
    (string)(
        $_GET['token']
        ?? ''
    )
);

/*
 * O token recebido pelo e-mail é movido para a sessão e
 * removido da URL. Assim ele não fica exposto em histórico,
 * formulário ou Referer após a validação inicial.
 */
if ($incomingToken !== '') {
    if (
        AdminPasswordRecoveryService::validToken(
            $incomingToken
        )
    ) {
        $_SESSION[$sessionKey] =
            $incomingToken;

        Support::redirect(
            '/admin/redefinir-senha.php'
        );
    }

    unset(
        $_SESSION[$sessionKey]
    );
}

$rawToken = (string)(
    $_SESSION[$sessionKey]
    ?? ''
);

$validToken =
    $rawToken !== ''
    && AdminPasswordRecoveryService::validToken(
        $rawToken
    );

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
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

        if (!$validToken) {
            throw new RuntimeException(
                'O link de recuperação é inválido ou expirou.'
            );
        }

        $password = (string)(
            $_POST['senha']
            ?? ''
        );

        $confirmation = (string)(
            $_POST['senha_confirmacao']
            ?? ''
        );

        if (
            !hash_equals(
                $password,
                $confirmation
            )
        ) {
            throw new RuntimeException(
                'A confirmação da senha não confere.'
            );
        }

        AdminPasswordRecoveryService::reset(
            $rawToken,
            $password
        );

        unset(
            $_SESSION[$sessionKey]
        );

        session_regenerate_id(true);

        Support::flash(
            'success',
            'Senha redefinida com sucesso. Entre com sua nova senha.'
        );

        Support::redirect(
            '/admin/login.php'
        );
    } catch (Throwable $e) {
        $error = $e->getMessage();

        $validToken =
            $rawToken !== ''
            && AdminPasswordRecoveryService::validToken(
                $rawToken
            );
    }
}

?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta
        name="viewport"
        content="width=device-width,initial-scale=1"
    >

    <title><?= Support::e(
        SiteSettings::pageTitle(
            'Redefinir senha'
        )
    ) ?></title>

    <?php SiteSettings::renderFavicon(); ?>

    <link
        rel="stylesheet"
        href="<?= APP_URL ?>/assets/css/app.css?v=2.3.0"
    >
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/portal.css?v=2.3.0">
</head>

<body class="bg pl-auth">
<main class="login-card">
    <div class="panel">
        <a class="pl-login-brand" href="<?= APP_URL ?>/" aria-label="Voltar ao site"><?= PortalLayout::mark() ?></a>
        <h1>Redefinir senha</h1>

        <?php if ($error): ?>
            <div class="alert error">
                <?= Support::e($error) ?>
            </div>
        <?php endif; ?>

        <?php if (!$validToken): ?>
            <div class="alert error">
                Este link de recuperação é inválido,
                já foi utilizado ou expirou.
            </div>

            <div class="login-help-actions">
                <a
                    class="btn primary fullbtn"
                    href="<?= APP_URL ?>/admin/recuperar-senha.php"
                >
                    Solicitar novo link
                </a>

                <a
                    class="btn fullbtn"
                    href="<?= APP_URL ?>/admin/login.php"
                >
                    Voltar para o login
                </a>
            </div>
        <?php else: ?>
            <p>
                Crie uma nova senha para o seu
                acesso administrativo.
            </p>

            <form method="post">
                <input
                    type="hidden"
                    name="_csrf"
                    value="<?= Support::csrf() ?>"
                >

                <label>
                    Nova senha
                    <input
                        type="password"
                        name="senha"
                        minlength="8"
                        maxlength="255"
                        autocomplete="new-password"
                        required
                        autofocus
                    >
                    <small>
                        Utilize pelo menos 8 caracteres.
                    </small>
                </label>

                <label>
                    Confirmar nova senha
                    <input
                        type="password"
                        name="senha_confirmacao"
                        minlength="8"
                        maxlength="255"
                        autocomplete="new-password"
                        required
                    >
                </label>

                <button
                    class="btn primary fullbtn"
                    type="submit"
                >
                    Salvar nova senha
                </button>
            </form>

            <div class="login-help-actions">
                <a
                    class="btn fullbtn"
                    href="<?= APP_URL ?>/admin/login.php"
                >
                    Cancelar
                </a>
            </div>
        <?php endif; ?>
    </div>
</main>
</body>
</html>
