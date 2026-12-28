<?php

declare(strict_types=1);

/** Elementos comuns de apresentação. Sem consultas de pagamentos ou dados pessoais. */
final class PortalLayout
{
    public static function icon(string $name): string
    {
        $shape = match ($name) {
            'person' => '<circle cx="12" cy="7.5" r="4"/><path d="M4.5 21a7.5 6.5 0 0 1 15 0"/>',
            'exit' => '<path d="M10 4H4v16h6m-1-8h12m-4-4 4 4-4 4"/>',
            'heart' => '<path d="M20.6 5.6a5.4 5.4 0 0 0-7.6 0l-1 1-1-1a5.4 5.4 0 0 0-7.6 7.6L12 21l8.6-7.8a5.4 5.4 0 0 0 0-7.6Z"/>',
            'history' => '<path d="M3 10a9 9 0 1 1 2 8M3 4v6h6m3-3v5l3 2"/>',
            'calendar' => '<rect x="3" y="5" width="18" height="16" rx="3"/><path d="M7 3v4M17 3v4M3 10h18M8 14h1m3 0h1m-5 3h1"/>',
            'ball' => '<circle cx="12" cy="12" r="9.4"/><path d="m12 7 5 4-2 5H9l-2-5 5-4Zm0 0V3m5 8 4-1M3 10l4 1m2 5-2 4m8-4 2 4"/>',
            'grid' => '<rect x="3" y="3" width="7" height="7" rx="1.4"/><rect x="14" y="3" width="7" height="7" rx="1.4"/><rect x="3" y="14" width="7" height="7" rx="1.4"/><rect x="14" y="14" width="7" height="7" rx="1.4"/>',
            'list' => '<path d="M4 5h1m4 0h12M4 12h1m4 0h12M4 19h1m4 0h12"/>',
            'back' => '<path d="M20 12H4m7-7-7 7 7 7"/>',
            'arrow' => '<path d="M4 12h16m-7-7 7 7-7 7"/>',
            'star' => '<path d="m12 2 3 6.4 7 1-5.1 4.9 1.2 7-6.1-3.4-6.1 3.4 1.2-7L2 9.4l7-1Z"/>',
            'shield' => '<path d="m12 2 8 3v6q0 7-8 11-8-4-8-11V5Zm-4 9 3 3 5-5"/>',
            'card' => '<rect x="2" y="5" width="20" height="14" rx="2.5"/><path d="M2 10h20M6 15h3"/>',
            'pix' => '<rect x="4.2" y="4.2" width="15.6" height="15.6" rx="3.2" transform="rotate(45 12 12)"/><path d="M4 9h4l3 3-3 3H4M20 9h-4l-3 3 3 3h4m-9-3h2"/>',
            'boleto' => '<path d="M2 6v12M5 6v12M9 6v12m3-12v12m5-12v12m2-12v12m3-12v12"/>',
            'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
            'check' => '<path d="m4 12 5 5L20 6"/>',
            'alert' => '<path d="M10 4a2.3 2.3 0 0 1 4 0l8 14a2 2 0 0 1-2 3H4a2 2 0 0 1-2-3Zm2 5v4m0 4v.2"/>',
            'trend' => '<path d="M2 18 9 11l4 4 8-9m-7 0h7v7"/>',
            'wallet' => '<path d="M19 8V4L5 6q-2 .3-2 2.4V18a2 2 0 0 0 2 2h16V8H3m18 5h-5v3h5"/>',
            'plus' => '<path d="M5 12h14M12 5v14"/>',
            default => '',
        };
        return '<svg class="pl-icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $shape . '</svg>';
    }

    public static function mark(): string
    {
        return '<svg width="44" height="46" viewBox="0 0 48 50" aria-hidden="true" class="pl-brand-mark">
            <circle cx="24" cy="26" r="20" fill="#f6d99c"/>
            <path fill="#fff" d="M5 34 16 26l8-16 8 16 11 8v8H5Z"/>
            <g fill="none" stroke="currentColor" stroke-linejoin="round" stroke-linecap="round" stroke-width="2.7">
                <path d="M24 2v10m-4-6h8M4 35l12-9v-3l8-12 8 12v3l12 9M16 26v12m16-12v12M8 32v5m32-5v5M24 22v4"/>
                <path d="M21 39v-5q3-5 6 0v5M3 41q12-4 21 2 9-6 21-2M6 46q9-3 18 2 9-5 18-2"/>
            </g></svg>';
    }

    public static function header(string $active = '', bool $signedIn = false): void
    {
        $links = [
            'home' => ['/', 'Ofertas', 'heart'],
            'archive' => ['/ofertas-anteriores', 'Ofertas anteriores', 'history'],
        ];
        if (SiteSettings::showPredictionsInMenu()) {
            $links['games'] = ['/palpites/historico', 'Palpites', 'ball'];
        }
        ?>
        <a class="pl-skip" href="#conteudo">Pular para o conteúdo</a>
        <header class="public-head pl-header">
            <a class="pl-brand" href="<?= APP_URL ?>/">
                <?= self::mark() ?>
                <strong><?= Support::e(SiteSettings::title()) ?></strong>
            </a>
            <nav class="pl-nav" aria-label="Navegação principal">
                <?php foreach ($links as $key => [$path, $label, $icon]): ?>
                    <a href="<?= APP_URL . $path ?>" <?= $active === $key ? 'aria-current="page"' : '' ?>>
                        <?= self::icon($icon) ?><?= $label ?>
                    </a>
                <?php endforeach; ?>
            </nav>
            <?php if ($signedIn): ?>
                <a class="pl-account" href="<?= APP_URL ?>/minha-conta/logout.php"><?= self::icon('exit') ?> Sair</a>
            <?php else: ?>
                <a class="pl-account" href="<?= APP_URL ?>/minha-conta/" <?= $active === 'account' ? 'aria-current="page"' : '' ?>>
                    <?= self::icon('person') ?> Minha conta
                </a>
            <?php endif; ?>
        </header>
        <?php
    }

    public static function footer(): void
    {
        ?>
        <footer class="pl-footer">
            <span><?= self::mark() ?><?= Support::e(SiteSettings::title()) ?></span>
            <a href="<?= APP_URL ?>/privacidade"><?= self::icon('shield') ?> Política de Privacidade</a>
        </footer>
        <?php
    }

    /** A capa ilustrada só é usada se a campanha não tiver imagem própria. */
    public static function cover(string $category): string
    {
        return '<div aria-hidden="true" class="pl-art" data-category="' . Support::e($category) . '"></div>';
    }
}
