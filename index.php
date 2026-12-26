<?php

require_once __DIR__ . '/bootstrap.php';

$now = new DateTimeImmutable('now');

$currentYear = (int)$now->format('Y');
$currentMonth = (int)$now->format('m');

$monthNames = [
    1 => 'Janeiro',
    2 => 'Fevereiro',
    3 => 'Março',
    4 => 'Abril',
    5 => 'Maio',
    6 => 'Junho',
    7 => 'Julho',
    8 => 'Agosto',
    9 => 'Setembro',
    10 => 'Outubro',
    11 => 'Novembro',
    12 => 'Dezembro',
];

$currentMonthName = $monthNames[$currentMonth];

$monthOffers = OfertaRepository::activeForMonth($currentYear, $currentMonth);

// A primeira data de hoje em diante ganha destaque. Se todas já
// passaram, mantemos em destaque a mais recente ainda disponível.
if ($monthOffers) {
    $today = $now->format('Y-m-d');
    $highlight = array_key_last($monthOffers);

    foreach ($monthOffers as $index => $offer) {
        if ($offer['data_inicio'] >= $today) {
            $highlight = $index;
            break;
        }
    }

    if ($highlight !== 0) {
        $featured = $monthOffers[$highlight];
        array_splice($monthOffers, $highlight, 1);
        array_unshift($monthOffers, $featured);
    }
}

// Os três intervalos de início não se sobrepõem.
$upcomingOffers = OfertaRepository::upcomingAfterMonth($currentYear, $currentMonth);
$previousOffers = OfertaRepository::previousOffers($currentYear, $currentMonth, limit: 6);

$weekdays = [
    'Domingo', 'Segunda-feira', 'Terça-feira', 'Quarta-feira',
    'Quinta-feira', 'Sexta-feira', 'Sábado',
];

function offerPeriodLabel(array $offer): string
{
    $start = trim(
        (string)($offer['data_inicio'] ?? '')
    );

    $end = trim(
        (string)($offer['data_fim'] ?? '')
    );

    if ($start !== '' && $end !== '') {
        return date('d/m/Y', strtotime($start))
            . ' até '
            . date('d/m/Y', strtotime($end));
    }

    if ($start !== '') {
        return 'A partir de '
            . date('d/m/Y', strtotime($start));
    }

    if ($end !== '') {
        return 'Até '
            . date('d/m/Y', strtotime($end));
    }

    return 'Disponível agora';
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
        SiteSettings::pageTitle()
    ) ?></title>

    <meta
        name="description"
        content="<?= Support::e(
            SiteSettings::description()
        ) ?>"
    >

    <?php SiteSettings::renderFavicon(); ?>

    <link
        rel="stylesheet"
        href="<?= APP_URL ?>/assets/css/app.css?v=2.2.5"
    >

    <?= AnalyticsService::renderHead() ?>
</head>

<body class="bg offers-home">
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
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <circle cx="12" cy="8" r="4"/>
            <path d="M4 21v-2a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v2"/>
        </svg>
        Minha conta
    </a>
</header>

<main class="public-container home-offers-page">
    <?php if ($monthOffers): ?>
        <section class="home-month-section" aria-labelledby="month-heading">
            <div class="home-section-heading home-month-heading">
                <div>
                    <span class="home-month-label">Ofertas do mês</span>
                    <h1 id="month-heading">
                        <?= Support::e($currentMonthName) ?>
                        <span><?= $currentYear ?></span>
                    </h1>
                </div>
                <span class="home-month-count">
                    <?= count($monthOffers) === 1 ? '1 oferta' : count($monthOffers) . ' ofertas' ?>
                </span>
            </div>

            <div class="home-featured-offers">
                <?php foreach ($monthOffers as $index => $offer): ?>
                    <?php
                    $id = (int)$offer['idOferta'];
                    $category = OfertaRepository::categoryLabel($offer['categoria'] ?? 'Local');
                    $date = new DateTimeImmutable($offer['data_inicio']);
                    $weekday = $weekdays[$date->format('w')];
                    $description = trim((string)($offer['descricao'] ?? ''));
                    ?>
                    <article class="home-featured-card<?= $index === 0 ? ' is-current' : '' ?>">
                        <?php if ($index === 0): ?>
                            <span class="home-current-label">Oferta atual</span>
                        <?php endif; ?>

                        <div class="home-featured-image">
                            <?php if (!empty($offer['imagem'])): ?>
                                <img
                                    src="<?= APP_URL ?>/<?= Support::e($offer['imagem']) ?>"
                                    alt="<?= Support::e($offer['titulo']) ?>"
                                    loading="<?= $index < 4 ? 'eager' : 'lazy' ?>"
                                >
                            <?php else: ?>
                                <div class="home-offer-art" data-category="<?= Support::e($category) ?>">
                                    <strong><?= $date->format('d/m/Y') ?></strong>
                                    <span><?= $weekday ?></span>
                                    <b>Oferta <?= Support::e($category) ?></b>
                                    <svg width="32" height="36" viewBox="0 0 32 36" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                        <path d="M16 1v31M6 11h20M2 35q14-8 28 0"/>
                                    </svg>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="home-featured-body">
                            <h2 id="offer-title-<?= $id ?>"><?= Support::e($offer['titulo']) ?></h2>
                            <details class="home-offer-details">
                                <summary aria-describedby="offer-title-<?= $id ?>">
                                    <span>
                                        Ver detalhes
                                        <svg width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true">
                                            <path d="M2 10h15m-6-6 6 6-6 6"/>
                                        </svg>
                                    </span>
                                    <time datetime="<?= $date->format('Y-m-d') ?>">
                                        <?= $date->format('d/m/Y') ?>
                                    </time>
                                </summary>
                                <div class="home-offer-info">
                                    <span class="home-offer-category">
                                        <?= $weekday ?>, <?= $date->format('d/m/Y') ?>
                                    </span>
                                    <?php if (strcasecmp(trim($offer['titulo']), 'Oferta ' . $category) !== 0): ?>
                                        <p class="home-offer-period">Oferta <?= Support::e($category) ?></p>
                                    <?php endif; ?>
                                    <?php if (!empty($offer['data_fim'])): ?>
                                        <p class="home-offer-period">
                                            Disponível até <?= date('d/m/Y \à\s H:i', strtotime($offer['data_fim'])) ?>
                                        </p>
                                    <?php endif; ?>
                                    <?php if ($description !== ''): ?>
                                        <p class="home-offer-text"><?= Support::e($description) ?></p>
                                    <?php endif; ?>
                                    <a class="btn primary" href="<?= APP_URL ?>/oferta/<?= Support::e($offer['slug']) ?>">
                                        Ver oferta
                                    </a>
                                </div>
                            </details>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>

            <dialog class="home-offer-dialog" aria-labelledby="home-dialog-title">
                <form method="dialog">
                    <button type="submit" aria-label="Fechar detalhes" autofocus>
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path d="m6 6 12 12M6 18 18 6"/>
                        </svg>
                    </button>
                </form>
                <div class="home-dialog-content"></div>
            </dialog>
            <script src="<?= APP_URL ?>/assets/js/ofertas-mes.js?v=2.2.2" defer></script>
        </section>
    <?php elseif ($upcomingOffers || $previousOffers): ?>
        <section class="home-month-empty">
            <span class="content-type-badge">
                <?= Support::e($currentMonthName) ?>
                <?= $currentYear ?>
            </span>

            <h1>Nenhuma oferta com início neste mês</h1>

            <?php if ($upcomingOffers): ?>
                <p>Confira abaixo as próximas campanhas já programadas.</p>
            <?php else: ?>
                <p>Confira abaixo as ofertas anteriores.</p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($upcomingOffers): ?>
        <section class="home-upcoming-section">
            <div class="home-section-heading home-upcoming-heading">
                <div>
                    <span class="content-type-badge">
                        Em breve
                    </span>

                    <h2>Próximas ofertas</h2>

                    <p>
                        Campanhas programadas para os próximos meses.
                    </p>
                </div>
            </div>

            <div class="home-upcoming-list">
                <?php foreach ($upcomingOffers as $offer): ?>
                    <article class="home-upcoming-card">
                        <a
                            class="home-upcoming-thumb"
                            href="<?= APP_URL ?>/oferta/<?= Support::e(
                                $offer['slug']
                            ) ?>"
                        >
                            <?php if (!empty($offer['imagem'])): ?>
                                <img
                                    src="<?= APP_URL ?>/<?= Support::e(
                                        $offer['imagem']
                                    ) ?>"
                                    alt="<?= Support::e(
                                        $offer['titulo']
                                    ) ?>"
                                >
                            <?php else: ?>
                                <div class="home-offer-placeholder compact">
                                    <span>Oferta</span>
                                </div>
                            <?php endif; ?>
                        </a>

                        <div class="home-upcoming-content">
                            <div>
                                <span class="home-offer-category">
                                    <?= Support::e(
                                        OfertaRepository::categoryLabel(
                                            $offer['categoria']
                                            ?? 'Local'
                                        )
                                    ) ?>
                                </span>

                                <h3>
                                    <a
                                        href="<?= APP_URL ?>/oferta/<?= Support::e(
                                            $offer['slug']
                                        ) ?>"
                                    >
                                        <?= Support::e(
                                            $offer['titulo']
                                        ) ?>
                                    </a>
                                </h3>

                                <p>
                                    <?= Support::e(
                                        offerPeriodLabel($offer)
                                    ) ?>
                                </p>
                            </div>

                            <a
                                class="btn"
                                href="<?= APP_URL ?>/oferta/<?= Support::e(
                                    $offer['slug']
                                ) ?>"
                            >
                                Abrir
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($previousOffers): ?>
        <section class="home-previous-section">
            <div class="home-section-heading home-previous-heading">
                <div>
                    <span class="content-type-badge">
                        Histórico
                    </span>

                    <h2>Ofertas anteriores</h2>

                    <p>
                        Campanhas iniciadas antes do mês atual.
                    </p>
                </div>

                <a
                    class="btn"
                    href="<?= APP_URL ?>/ofertas-anteriores"
                >
                    Ver todas as ofertas anteriores
                </a>
            </div>

            <div class="home-previous-list">
                <?php foreach ($previousOffers as $offer): ?>
                    <article class="home-previous-card">
                        <a
                            class="home-previous-thumb"
                            href="<?= APP_URL ?>/oferta/<?= Support::e(
                                $offer['slug']
                            ) ?>"
                        >
                            <?php if (!empty($offer['imagem'])): ?>
                                <img
                                    src="<?= APP_URL ?>/<?= Support::e(
                                        $offer['imagem']
                                    ) ?>"
                                    alt="<?= Support::e(
                                        $offer['titulo']
                                    ) ?>"
                                >
                            <?php else: ?>
                                <div class="home-offer-placeholder compact">
                                    <span>
                                        <?= Support::e(
                                            OfertaRepository::categoryLabel(
                                                $offer['categoria']
                                                ?? 'Local'
                                            )
                                        ) ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                        </a>

                        <div class="home-previous-content">
                            <span class="home-offer-category">
                                <?= Support::e(
                                    OfertaRepository::categoryLabel(
                                        $offer['categoria']
                                        ?? 'Local'
                                    )
                                ) ?>
                            </span>

                            <h3>
                                <a
                                    href="<?= APP_URL ?>/oferta/<?= Support::e(
                                        $offer['slug']
                                    ) ?>"
                                >
                                    <?= Support::e($offer['titulo']) ?>
                                </a>
                            </h3>

                            <p>
                                <?= Support::e(
                                    offerPeriodLabel($offer)
                                ) ?>
                            </p>

                            <a
                                class="btn small"
                                href="<?= APP_URL ?>/oferta/<?= Support::e(
                                    $offer['slug']
                                ) ?>"
                            >
                                Ver oferta
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!$monthOffers && !$upcomingOffers && !$previousOffers): ?>
        <section class="home-empty-state">
            <span class="content-type-badge">
                Checkout IECLB Parobé
            </span>

            <h1>Nenhuma oferta disponível agora</h1>

            <p class="home-empty-lead">
                No momento não temos campanhas de oferta abertas
                ou programadas.
            </p>

            <div class="home-empty-status">
                <span class="home-empty-status-dot"></span>
                <span>Aguardando novas campanhas</span>
            </div>

            <button
                class="btn primary"
                type="button"
                onclick="location.reload()"
            >
                Atualizar página
            </button>
        </section>
    <?php endif; ?>
</main>
</body>
</html>
