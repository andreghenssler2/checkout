<?php

declare(strict_types=1);

require_once __DIR__ . '/bootstrap.php';

$code = trim(
    (string)($_GET['codigo'] ?? '')
);

$link = ShortUrlService::resolve(
    $code
);

if (!$link) {
    http_response_code(404);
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
                'Link não encontrado'
            )
        ) ?></title>

        <?php SiteSettings::renderFavicon(); ?>
        <link
            rel="stylesheet"
            href="<?= APP_URL ?>/assets/css/app.css?v=2.1.5"
        >
    </head>
    <body class="bg">
        <header class="public-head">
            <div class="public-brand">
                <strong>
                    <?= Support::e(
                        SiteSettings::title()
                    ) ?>
                </strong>
            </div>

            <a
                class="public-account-link"
                href="<?= APP_URL ?>/minha-conta/"
            >
                Minha conta
            </a>
        </header>

        <main class="public-container">
            <section class="home-empty-state">
                <span class="content-type-badge">
                    Link curto
                </span>

                <h1>Este link não foi encontrado</h1>

                <p class="home-empty-lead">
                    Verifique se o endereço foi copiado corretamente.
                </p>

                <a
                    class="btn primary"
                    href="<?= APP_URL ?>/"
                >
                    Voltar ao início
                </a>
            </section>
        </main>
    </body>
    </html>
    <?php
    exit;
}

$destination = MarketingService::withSource(
    (string)$link['urlDestino'],
    $_GET['origem'] ?? null
);

/*
 * 302 é intencional: se o título/slug da Oferta ou Palpite mudar,
 * o mesmo link curto continua apontando para o endereço atual.
 */
header(
    'Location: ' . $destination,
    true,
    302
);

exit;
