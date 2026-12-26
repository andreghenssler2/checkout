<?php

require_once __DIR__ . '/bootstrap.php';

$slug = trim((string)($_GET['slug'] ?? ''));

$offer = OfertaRepository::bySlug(
    $slug,
    false
);

if (
    !$offer
    || empty($offer['prestacao_publica'])
) {
    http_response_code(404);
    die('Prestação de contas não encontrada.');
}

$raised = OfertaRepository::amountRaised(
    (int)$offer['idOferta']
);

$publicValue =
    !empty($offer['prestacao_valor'])
        ? (float)$offer['prestacao_valor']
        : $raised;

$countStmt = Database::connection()->prepare(
    "SELECT COUNT(*)
     FROM pagamentos p
     WHERE p.idOferta=:o
       AND p.status IN (
            'Pago',
            'ParcialmenteEstornado'
       )"
);
$countStmt->execute([
    ':o' => (int)$offer['idOferta'],
]);
$contributions = (int)$countStmt->fetchColumn();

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
            $offer['prestacao_titulo']
            ?: 'Prestação de contas'
        )
    ) ?></title>

    <meta
        name="description"
        content="<?= Support::e(
            'Prestação de contas - '
            . $offer['titulo']
        ) ?>"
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
        <strong>
            <?= Support::e(
                SiteSettings::title()
            ) ?>
        </strong>
    </a>
</header>

<main class="public-container accountability-page">
    <article class="panel">
        <span class="content-type-badge">
            Prestação de contas
        </span>

        <h1>
            <?= Support::e(
                $offer['prestacao_titulo']
                ?: 'Prestação de contas'
            ) ?>
        </h1>

        <h2>
            <?= Support::e(
                $offer['titulo']
            ) ?>
        </h2>

        <?php if (!empty($offer['imagem'])): ?>
            <img
                class="accountability-image"
                src="<?= APP_URL ?>/<?= Support::e(
                    $offer['imagem']
                ) ?>"
                alt=""
            >
        <?php endif; ?>

        <div class="accountability-stats">
            <div>
                <small>Valor apresentado</small>
                <strong>
                    <?= Support::money(
                        $publicValue
                    ) ?>
                </strong>
            </div>

            <div>
                <small>Contribuições confirmadas</small>
                <strong>
                    <?= $contributions ?>
                </strong>
            </div>
        </div>

        <?php if (!empty($offer['prestacao_texto'])): ?>
            <div class="accountability-text">
                <?= nl2br(
                    Support::e(
                        $offer['prestacao_texto']
                    )
                ) ?>
            </div>
        <?php endif; ?>

        <p class="form-note">
            Esta página não divulga nomes, CPF, e-mails,
            telefones ou outros dados dos contribuintes.
        </p>

        <a
            class="btn"
            href="<?= APP_URL ?>/oferta/<?= Support::e(
                $offer['slug']
            ) ?>"
        >
            Ver Oferta
        </a>
    </article>
</main>
</body>
</html>
