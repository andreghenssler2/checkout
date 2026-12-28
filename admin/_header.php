<?php
Auth::require();
$pageTitle = $pageTitle ?? 'Administrador';
?>
<!doctype html>
<html lang="pt-BR" class="admin-root">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= Support::e(
        SiteSettings::pageTitle($pageTitle)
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
        href="<?= APP_URL ?>/assets/css/app.css?v=2.3.0"
    >
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/admin-menu.css?v=2.2.7">
    <?php if (!empty($siteSettingsScreen)): ?>
        <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/admin-settings.css?v=2.2.8">
    <?php endif; ?>
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/portal.css?v=2.3.0">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/painel.css?v=2.3.3">
    <script src="<?= APP_URL ?>/assets/js/tabelas.js?v=2.3.0" defer></script>
</head>

<body class="admin-body">
<div class="admin-layout" data-admin-layout>
    <aside
        class="sidebar admin-navigation"
        id="adminSidebar"
        data-admin-sidebar
        aria-label="Menu administrativo"
    >
        <div class="sidebar-head">
            <a class="am-brand" href="<?= APP_URL ?>/admin/">
                <span class="am-mark"><?= PortalLayout::mark() ?></span>
                <span class="am-site">
                    <strong><?= Support::e(SiteSettings::title()) ?></strong>
                    <small>Painel administrativo</small>
                </span>
            </a>
            <button type="button" class="sidebar-close" data-admin-menu-close aria-label="Fechar menu">
                <?= AdminMenu::icon('close') ?>
            </button>
        </div>

        <?php AdminMenu::navigation(); ?>

        <div class="am-utilities">
            <a href="<?= APP_URL ?>/" target="_blank" rel="noopener noreferrer">
                <?= AdminMenu::icon('launch') ?> Ver site
            </a>
            <a href="<?= APP_URL ?>/admin/logout.php">
                <?= AdminMenu::icon('exit') ?> Sair
            </a>
        </div>
    </aside>

    <button
        class="admin-sidebar-overlay"
        type="button"
        data-admin-menu-overlay
        aria-label="Fechar menu"
        tabindex="-1"
    ></button>

    <main class="admin-main">
        <header class="admin-top">
            <div class="admin-top-left">
                <button
                    class="admin-menu-toggle"
                    type="button"
                    data-admin-menu-toggle
                    aria-controls="adminSidebar"
                    aria-expanded="true"
                    aria-label="Abrir ou fechar menu"
                    title="Menu"
                >
                    <span class="hamburger-lines" aria-hidden="true">
                        <span></span>
                        <span></span>
                        <span></span>
                    </span>
                </button>

                <strong><?= Support::e($pageTitle) ?></strong>
            </div>

            <div class="am-account">
                <?php AdminMenu::shortcuts(); ?>
                <a class="admin-user-name admin-user-profile-link"
                   href="<?= APP_URL ?>/admin/meu-perfil.php" title="Meu perfil">
                    <span class="am-avatar"><?= AdminMenu::icon('user') ?></span>
                    <span class="am-profile">
                        <strong><?= Support::e($_SESSION['admin_nome'] ?? 'Administrador') ?></strong>
                        <small><?= Support::e(Auth::currentProfile() === 'Comunicacao'
                            ? 'Comunicação' : Auth::currentProfile()) ?></small>
                    </span>
                </a>
            </div>
        </header>

        <?php foreach (Support::flashes() as $flash): ?>
            <div class="alert <?= Support::e($flash['type']) ?>">
                <?= Support::e($flash['message']) ?>
            </div>
        <?php endforeach; ?>
