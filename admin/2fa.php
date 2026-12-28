<?php

require_once dirname(__DIR__) . '/bootstrap.php';

if (Auth::check()) {
    Support::redirect('/admin/');
}

if (!Auth::pendingTwoFactor()) {
    Support::redirect('/admin/login.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!Support::checkCsrf($_POST['_csrf'] ?? null)) {
            throw new RuntimeException(
                'Sessão expirada.'
            );
        }

        if (
            Auth::verifyTwoFactor(
                (string)($_POST['codigo'] ?? '')
            )
        ) {
            Support::redirect('/admin/');
        }

        $error =
            'Código inválido ou expirado.';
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
            'Confirmação de acesso'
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
        <h1>Confirme seu acesso</h1>

        <p>
            Enviamos um código de 6 dígitos para
            <strong>
                <?= Support::e(
                    Auth::pendingTwoFactorEmail()
                ) ?>
            </strong>.
        </p>

        <?php if ($error): ?>
            <div class="alert error">
                <?= Support::e($error) ?>
            </div>
        <?php endif; ?>

        <form method="post">
            <input
                type="hidden"
                name="_csrf"
                value="<?= Support::csrf() ?>"
            >

            <label>
                Código
                <input
                    name="codigo"
                    inputmode="numeric"
                    maxlength="6"
                    pattern="[0-9]{6}"
                    autocomplete="one-time-code"
                    required
                    autofocus
                >
            </label>

            <button
                class="btn primary fullbtn"
                type="submit"
            >
                Confirmar
            </button>
        </form>

        <p>
            <a href="<?= APP_URL ?>/admin/login.php">
                Voltar ao login
            </a>
        </p>
    </div>
</main>
</body>
</html>
