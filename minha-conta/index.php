<?php

require_once dirname(__DIR__) . '/bootstrap.php';

$error = '';
$message = '';

if (DonorPortalService::check()) {
    Support::redirect('/minha-conta/painel.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!Support::checkCsrf($_POST['_csrf'] ?? null)) {
            throw new RuntimeException(
                'Sessão expirada. Atualize a página.'
            );
        }

        $action = (string)(
            $_POST['acao']
            ?? 'solicitar'
        );

        $email = strtolower(
            trim(
                (string)(
                    $_POST['email']
                    ?? ''
                )
            )
        );

        if ($action === 'solicitar') {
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

            RateLimiter::hit(
                'portal_email',
                $email,
                5,
                30
            );

            DonorPortalService::requestCode(
                $email
            );

            $_SESSION['_portal_email'] = $email;

            $message =
                'Se este e-mail estiver cadastrado, enviamos um código de 6 dígitos. Confira também a caixa de spam.';
        } elseif ($action === 'entrar') {
            $code = (string)(
                $_POST['codigo']
                ?? ''
            );

            if (
                DonorPortalService::verify(
                    $email,
                    $code
                )
            ) {
                unset($_SESSION['_portal_email']);

                Support::redirect(
                    '/minha-conta/painel.php'
                );
            }

            throw new RuntimeException(
                'Código inválido ou expirado.'
            );
        }
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$emailValue = (string)(
    $_POST['email']
    ?? $_SESSION['_portal_email']
    ?? ''
);

$showCode = $message !== ''
    || !empty($_SESSION['_portal_email']);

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
            'Minha conta'
        )
    ) ?></title>

    <?php SiteSettings::renderFavicon(); ?>

    <link
        rel="stylesheet"
        href="<?= APP_URL ?>/assets/css/app.css?v=2.3.0"
    >
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/portal.css?v=2.3.0">
</head>

<body class="pl-public bg">
<?php PortalLayout::header('account'); ?>

<main id="conteudo" class="portal-login-wrap">
    <section class="panel portal-login-panel">
        <div class="pl-auth-art" aria-hidden="true"></div>
        <span class="content-type-badge">
            Área do contribuinte
        </span>

        <h1>Minha conta</h1>

        <p>
            Consulte seus pagamentos, comprovantes e
            contribuições mensais usando um código enviado
            para o seu e-mail.
        </p>

        <?php if ($error): ?>
            <div class="alert error">
                <?= Support::e($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($message): ?>
            <div class="alert success">
                <?= Support::e($message) ?>
            </div>
        <?php endif; ?>

        <form method="post">
            <input
                type="hidden"
                name="_csrf"
                value="<?= Support::csrf() ?>"
            >

            <input
                type="hidden"
                name="acao"
                value="<?= $showCode
                    ? 'entrar'
                    : 'solicitar' ?>"
            >

            <label>
                E-mail
                <input
                    type="email"
                    name="email"
                    value="<?= Support::e(
                        $emailValue
                    ) ?>"
                    required
                    autocomplete="email"
                >
            </label>

            <?php if ($showCode): ?>
                <label>
                    Código de acesso
                    <input
                        name="codigo"
                        inputmode="numeric"
                        maxlength="6"
                        pattern="[0-9]{6}"
                        autocomplete="one-time-code"
                        required
                    >
                    <small>
                        O código expira em 15 minutos.
                    </small>
                </label>

                <button
                    class="btn primary"
                    type="submit"
                >
                    Entrar
                </button>

                <a
                    class="btn"
                    href="<?= APP_URL ?>/minha-conta/"
                >
                    Solicitar outro código
                </a>
            <?php else: ?>
                <button
                    class="btn primary"
                    type="submit"
                >
                    Enviar código
                </button>
            <?php endif; ?>
        </form>
    </section>
</main>
<?php PortalLayout::footer(); ?>
</body>
</html>
