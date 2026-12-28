<?php

require_once dirname(__DIR__) . '/bootstrap.php';

if (Auth::check()) {
    Support::redirect('/admin/');
}

$error = '';
$success = false;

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

        AdminPasswordRecoveryService::request(
            (string)(
                $_POST['email']
                ?? ''
            )
        );

        /*
         * A mensagem é intencionalmente genérica.
         * Não revelamos se o endereço possui uma conta.
         */
        $success = true;
    } catch (Throwable $e) {
        $error = $e->getMessage();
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
            'Recuperar senha'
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
        <h1>Recuperar senha</h1>

        <p>
            Informe o e-mail do seu usuário administrativo.
            Se houver uma conta ativa, enviaremos um link
            para criar uma nova senha.
        </p>

        <?php if ($error): ?>
            <div class="alert error">
                <?= Support::e($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert success">
                Se o e-mail informado estiver cadastrado,
                enviaremos as instruções de recuperação.
                O link será válido por 30 minutos.
            </div>
        <?php else: ?>
            <form method="post">
                <input
                    type="hidden"
                    name="_csrf"
                    value="<?= Support::csrf() ?>"
                >

                <label>
                    E-mail
                    <input
                        type="email"
                        name="email"
                        autocomplete="email"
                        required
                        autofocus
                    >
                </label>

                <button
                    class="btn primary fullbtn"
                    type="submit"
                >
                    Enviar link de recuperação
                </button>
            </form>
        <?php endif; ?>

        <div class="login-help-actions">
            <a
                class="btn fullbtn"
                href="<?= APP_URL ?>/admin/login.php"
            >
                Voltar para o login
            </a>
        </div>
    </div>
</main>
</body>
</html>
