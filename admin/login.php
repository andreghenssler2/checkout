<?php

require_once dirname(__DIR__) . '/bootstrap.php';

if (Auth::check()) {
    Support::redirect('/admin/');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!Support::checkCsrf($_POST['_csrf'] ?? null)) {
            throw new RuntimeException(
                'Sessão expirada. Tente novamente.'
            );
        }

        if (
            Auth::attempt(
                (string)($_POST['email'] ?? ''),
                (string)($_POST['senha'] ?? '')
            )
        ) {
            Support::redirect('/admin/');
        }

        if (Auth::pendingTwoFactor()) {
            Support::redirect(
                '/admin/2fa.php'
            );
        }

        $error =
            'E-mail ou senha inválidos, ou acesso temporariamente bloqueado.';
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
        SiteSettings::pageTitle('Entrar')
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
        <h1><?= Support::e(
            SiteSettings::title()
        ) ?></h1>
        <p>Administração</p>

        <?php foreach (Support::flashes() as $flash): ?>
            <div class="alert <?= Support::e($flash['type']) ?>">
                <?= Support::e($flash['message']) ?>
            </div>
        <?php endforeach; ?>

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
                E-mail
                <input
                    type="email"
                    name="email"
                    autocomplete="username"
                    required
                >
            </label>

            <label>
                Senha
                <input
                    type="password"
                    name="senha"
                    autocomplete="current-password"
                    required
                >
            </label>

            <button
                class="btn primary fullbtn"
                type="submit"
            >
                Entrar
            </button>
        </form>

        <div class="login-help-actions">
            <a
                class="btn fullbtn"
                href="<?= APP_URL ?>/admin/recuperar-senha.php"
            >
                Recuperar senha
            </a>
        </div>
    </div>
</main>
</body>
</html>
