<?php

require_once __DIR__ . '/bootstrap.php';

$token = strtolower(
    trim(
        (string)(
            $_GET['token']
            ?? ''
        )
    )
);

$recurrence =
    RecurringService::byToken($token);

if (!$recurrence) {
    http_response_code(404);
    die('Recorrência não encontrada.');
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
            'Contribuição mensal'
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
    <a href="<?= APP_URL ?>/">
        <strong>
            <?= Support::e(
                SiteSettings::title()
            ) ?>
        </strong>
    </a>
</header>

<main class="result-container">
    <section class="panel center">
        <span class="badge <?= $recurrence['status'] === 'Ativa'
            ? 'paid'
            : 'muted' ?>">
            <?= Support::e(
                $recurrence['status']
            ) ?>
        </span>

        <h1>Contribuição mensal</h1>

        <h2>
            <?= Support::e(
                $recurrence['titulo']
            ) ?>
        </h2>

        <div class="result-value">
            <?= Support::money(
                (float)$recurrence['valor']
            ) ?>
            <small>/ mês</small>
        </div>

        <p>
            O Asaas gera as cobranças automaticamente
            conforme a recorrência mensal.
        </p>

        <?php if (
            !empty($recurrence['proximoVencimento'])
        ): ?>
            <p>
                Próximo vencimento registrado:
                <strong>
                    <?= Support::e(
                        date(
                            'd/m/Y',
                            strtotime(
                                (string)$recurrence['proximoVencimento']
                            )
                        )
                    ) ?>
                </strong>
            </p>
        <?php endif; ?>

        <div class="actions">
            <a
                class="btn primary"
                href="<?= APP_URL ?>/minha-conta/"
            >
                Acessar minha conta
            </a>

            <a
                class="btn"
                href="<?= APP_URL ?>/"
            >
                Voltar ao início
            </a>
        </div>
    </section>
</main>
</body>
</html>
