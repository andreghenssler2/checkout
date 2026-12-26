<?php

require_once __DIR__ . '/bootstrap.php';

?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= Support::e(
        SiteSettings::pageTitle('Política de Privacidade')
    ) ?></title>
    <meta
        name="description"
        content="Política de Privacidade do Checkout"
    >
    <?php SiteSettings::renderFavicon(); ?>
    <link
        rel="stylesheet"
        href="<?= APP_URL ?>/assets/css/app.css?v=2.1.5"
    >
</head>
<body class="bg">
<header class="public-head">
    <a href="<?= APP_URL ?>/">
        <strong><?= Support::e(
            SiteSettings::title()
        ) ?></strong>
    </a>
</header>

<main class="public-container privacy-page">
    <article class="panel">
        <span class="content-type-badge">
            LGPD e Privacidade
        </span>

        <h1>Política de Privacidade</h1>

        <p class="form-note">
            Versão:
            <?= Support::e(
                SiteSettings::privacyVersion()
            ) ?>
        </p>

        <div class="privacy-policy-text">
            <?= nl2br(
                Support::e(
                    SiteSettings::privacyPolicy()
                )
            ) ?>
        </div>

        <hr>

        <p>
            Para consultar os dados relacionados às suas
            contribuições e pagamentos, utilize a
            <a href="<?= APP_URL ?>/minha-conta/">
                Área do Contribuinte
            </a>.
        </p>
    </article>
</main>
</body>
</html>
