<?php

declare(strict_types=1);

/** Itens do painel. Cada destino usa a permissão do próprio módulo. */
final class AdminMenu
{
    // Rótulo, ícone, caminho a partir de /admin/ e permissão.
    private const DIRECT = [
        ['Dashboard', 'grid', '', 'dashboard'],
        ['Ofertas', 'giving', 'ofertas/', 'ofertas'],
        ['Palpite', 'ball', 'palpites/', 'palpites'],
    ];

    private const GROUPS = [
        ['Financeiro', 'wallet', [
            ['Pagamentos', 'card', 'pagamentos/', 'financeiro'],
            ['Conciliação', 'checklist', 'financeiro/conciliacao.php', 'financeiro'],
            ['Conta Sicredi', 'bank', 'financeiro/sicredi.php', 'financeiro'],
            ['Recorrentes', 'repeat', 'recorrencias/', 'financeiro'],
        ]],
        ['Exportações', 'download', [
            ['Relatório', 'report', 'relatorios/', 'relatorios'],
            ['Relatório de Ofertas', 'giving', 'relatorios/ofertas.php', 'relatorios'],
            ['Relatório de Palpites', 'ball', 'relatorios/palpites.php', 'relatorios'],
            ['Relatório Detalhado', 'list', 'contabil/?visao=detalhado', 'contabil'],
            ['Relatório Resumido', 'bars', 'contabil/?visao=resumido', 'contabil'],
        ]],
        ['Provedores', 'layers', [
            ['Formas de pagamento', 'sliders', 'configuracoes/pagamentos.php', 'configuracoes'],
            ['Asaas', 'bank', 'configuracoes/asaas.php', 'configuracoes'],
            ['PagBank', 'card', 'configuracoes/pagbank.php', 'configuracoes'],
            ['Sicredi', 'bank', 'configuracoes/sicredi.php', 'configuracoes'],
        ]],
        ['Segurança', 'shield', [
            ['Segurança', 'lock', 'seguranca/', 'administradores'],
            ['Auditoria', 'history', 'auditoria/', 'administradores'],
        ]],
        ['Configurações', 'settings', [
            ['Informações gerais', 'globe', 'configuracoes/site.php', 'site'],
            ['Ofertas', 'sliders', 'configuracoes/ofertas.php', 'site'],
            ['Privacidade e LGPD', 'shield', 'privacidade/', 'painel_privacidade'],
            ['WhatsApp após pagamento', 'chat', 'configuracoes/whatsapp.php', 'site'],
            ['Google Analytics', 'chart', 'configuracoes/analytics.php', 'configuracoes'],
            ['E-mail', 'mail', 'configuracoes/email.php', 'email'],
            ['Modelo de E-mail', 'template', 'emails/modelos.php', 'email'],
        ]],
        ['Usuário', 'user', [
            ['Administradores', 'users', 'administradores/', 'administradores'],
            ['Meu perfil', 'badge', 'meu-perfil.php', 'perfil'],
        ]],
    ];

    // Desenhos vetoriais locais, sem fontes ou scripts externos.
    private const ICONS = [
        'sliders' => 'M3 6h5m4 0h9M3 12h10m4 0h4M3 18h3m4 0h11M12 6a2 2 0 1 1-4 0 2 2 0 0 1 4 0Zm5 6a2 2 0 1 1-4 0 2 2 0 0 1 4 0Zm-7 6a2 2 0 1 1-4 0 2 2 0 1 1 4 0Z',
        'chat' => 'M21.5 11.7a9.4 9.4 0 0 1-13.7 8.4l-5.3 1.4 1.4-5.2A9.4 9.4 0 1 1 21.5 11.7ZM8 8c.8-.8 1.4-.8 1.9 0l.9 1.7-1 1.2q1.3 2.4 3.7 3.4l1.2-1 1.8 1q.8.5 0 1.5C14 18.5 5.3 11 8 8Z',
        'church' => 'M12 2v7m-3-4h6M4 21V14l8-6 8 6v7H4Zm6 0v-4a2 2 0 0 1 4 0v4M2 15l10-7 10 7',
        'grid' => 'M3 3h7v8H3zM14 3h7v5h-7zM3 15h7v6H3zM14 12h7v9h-7z',
        'giving' => 'M12.4 11 8.7 7.5a2.7 2.7 0 0 1 3.7-4 2.7 2.7 0 0 1 3.8 4L12.4 11ZM2 13h4v7H2zM6 14h6.1a1.6 1.6 0 1 1 0 3.2H9.6M13.4 16.8l5.8-3.1a1.75 1.75 0 0 1 1.9 2.9l-7 4.1a4 4 0 0 1-3 .3L6 19',
        'ball' => 'M21.5 12a9.5 9.5 0 1 1-19 0 9.5 9.5 0 0 1 19 0ZM12 7.5l4.2 3-1.6 5H9.4l-1.6-5L12 7.5ZM12 7.5V4.6L9.1 3m2.9 1.6L14.9 3m1.3 7.5 3-1 1-2.1M19.2 9.5l2.3 2.5m-6.9 3.5 1.9 2.7 2.5-.1m-2.5.1-.9 2.5m-6.2-5.2-1.9 2.7.9 2.5m-.9-2.5L5 18m2.8-7.5-3-1-1-2.1m1 2.1L2.5 12',
        'wallet' => 'M19 7H5a2 2 0 0 1-.5-4L17 2v5M3 5v13a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-2m0-5V9a2 2 0 0 0-2-2m3 4h-5a2.5 2.5 0 0 0 0 5h5zM17 13.5h.3',
        'card' => 'M5 5h14q2 0 2 2v10q0 2-2 2H5q-2 0-2-2V7q0-2 2-2ZM3 10h18M6 15h4',
        'checklist' => 'M8 5H5v16h14V5h-3M8 3h8v4H8zM8.5 13l2.5 2.5 4.5-5',
        'repeat' => 'M4 11V9a4 4 0 0 1 4-4h12m-3.5-3.2L20 5l-3.5 3.3M20 13v2a4 4 0 0 1-4 4H4m3.5 3.2L4 19l3.5-3.3',
        'download' => 'M12 3v12m-5-5 5 5 5-5M3 15v4a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-4',
        'report' => 'M5 2h10l5 5v15H5zM14 2v6h6M9 17v-3m3 3v-6m3 6v-4',
        'list' => 'M4 3h16v18H4zM8 8h.2M11 8h5M8 12h.2M11 12h5M8 16h.2M11 16h5',
        'bars' => 'M4 3v18h17M8 7h10M8 12h6M8 17h12',
        'layers' => 'm12 3 10 5-10 5L2 8zM2 12l10 5 10-5M2 16l10 5 10-5',
        'bank' => 'M2 9l10-6 10 6H2Zm3 3v6m5-6v6m4-6v6m5-6v6M3 21h18',
        'shield' => 'M12 2c3 2 6 3 8 3v6c0 5-4 9-8 11-4-2-8-6-8-11V5c2 0 5-1 8-3Zm-3.4 9.6 2.3 2.3 4.8-5',
        'lock' => 'M7 10V7a5 5 0 0 1 10 0v3M6 10h12a2 2 0 0 1 2 2v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2v-7a2 2 0 0 1 2-2Zm6 5v2',
        'history' => 'M3 5v5h5M3.6 10a9 9 0 1 1 .8 6M12 7v5l3.3 2',
        'settings' => 'M10 2h4l.6 2.4 2.4 1.3 2.3-.7 2 3.5-1.8 1.8v3.4l1.8 1.8-2 3.5-2.3-.7-2.4 1.3L14 22h-4l-.6-2.4L7 18.3l-2.3.7-2-3.5 1.8-1.8v-3.4L2.7 8.5l2-3.5 2.3.7 2.4-1.3L10 2Zm5.5 10a3.5 3.5 0 1 1-7 0 3.5 3.5 0 0 1 7 0Z',
        'globe' => 'M21.5 12a9.5 9.5 0 1 1-19 0 9.5 9.5 0 0 1 19 0ZM2.5 12h19M12 2.5c-5 5-5 14 0 19 5-5 5-14 0-19Z',
        'chart' => 'M5 20v-5m7 5V9m7 11V3',
        'mail' => 'M4 5h16q2 0 2 2v10q0 2-2 2H4q-2 0-2-2V7q0-2 2-2Zm-2 2 10 7L22 7',
        'template' => 'M3 4h18v16H3zM3 9h18M8 9v11m4-7h5m-5 3h3',
        'user' => 'M16 7a4 4 0 1 1-8 0 4 4 0 1 1 8 0ZM4.5 21c0-4.3 3-7 7.5-7s7.5 2.7 7.5 7',
        'users' => 'M13 7a3.7 3.7 0 1 1-7.4 0 3.7 3.7 0 1 1 7.4 0ZM2 20a7.3 6 0 0 1 14.6 0m0-16.4a3.7 3.7 0 0 1 0 7.2M19 15a5 5 0 0 1 3 5',
        'badge' => 'M3 5h18v15H3zM12 3v4m-1 5a2 2 0 1 1-4 0 2 2 0 1 1 4 0ZM6 17c.6-3 5.4-3 6 0m2-6h4m-4 4h3',
        'launch' => 'M13 4h7v7M20 4 10 14M9 5H5q-2 0-2 2v12q0 2 2 2h12q2 0 2-2v-4',
        'exit' => 'M9 4H5a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h4m6-13 5 5-5 5m5-5H8',
        'arrow' => 'm6 9 6 6 6-6',
        'close' => 'M6 6l12 12M18 6 6 18',
        'link' => 'M9 15l6-6m-4 9-2 2a4.3 4.3 0 0 1-6-6l4-4a4.3 4.3 0 0 1 5.6-.4M13 6l2-2a4.3 4.3 0 0 1 6 6l-4 4a4.3 4.3 0 0 1-5.6.4',
        'bolt' => 'M14 2 4 14h7l-1 8 10-12h-7z',
    ];

    public static function icon(string $key): string
    {
        return '<svg class="am-icon am-i-' . $key . '" aria-hidden="true" focusable="false"'
            . ' width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"'
            . ' stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">'
            . '<path d="' . self::ICONS[$key] . '"/></svg>';
    }

    private static function currentPath(): string
    {
        $script = (string)($_SERVER['SCRIPT_NAME'] ?? '');
        $start = strrpos($script, '/admin/');
        $path = $start === false ? '' : substr($script, $start + 7);
        $path = preg_replace('~(^|/)index\.php$~', '$1', $path) ?? '';
        $section = explode('/', $path)[0];

        if ($section === 'contabil') {
            return 'contabil/?visao=' . (($_GET['visao'] ?? '') === 'resumido'
                ? 'resumido' : 'detalhado');
        }

        if ($section === 'relatorios') {
            if (str_starts_with($path, 'relatorios/ofertas')) return 'relatorios/ofertas.php';
            if (str_starts_with($path, 'relatorios/palpites')) return 'relatorios/palpites.php';
            return 'relatorios/';
        }

        if (in_array($section, [
            'ofertas', 'palpites', 'pagamentos', 'recorrencias',
            'administradores', 'seguranca', 'auditoria',
        ], true)) {
            return $section . '/';
        }
        if ($section === 'privacidade' && $path !== 'privacidade/retencao.php') {
            return 'privacidade/';
        }
        if (preg_match('~^configuracoes/(asaas|pagbank)-~', $path, $matches)) {
            return 'configuracoes/' . $matches[1] . '.php';
        }
        return $path;
    }

    private static function allowed(array $items): array
    {
        return array_filter($items, static fn (array $item): bool =>
            AdminPermissionService::can($item[3]));
    }

    private static function links(array $items, string $current): void
    {
        foreach ($items as [$title, $icon, $path]) {
            ?>
            <a class="am-item" href="<?= Support::e(APP_URL . '/admin/' . $path) ?>"
               <?= $current === $path ? 'aria-current="page"' : '' ?>>
                <?= self::icon($icon) ?>
                <span><?= Support::e($title) ?></span>
            </a>
            <?php
        }
    }

    public static function navigation(): void
    {
        $current = self::currentPath();
        ?>
        <nav class="am-menu" aria-label="Navegação principal">
            <div class="am-direct">
                <?php self::links(self::allowed(self::DIRECT), $current); ?>
            </div>
            <?php foreach (self::GROUPS as [$title, $icon, $items]):
                $visible = self::allowed($items);
                if (!$visible) continue;
                $selected = in_array($current, array_column($visible, 2), true);
                ?>
                <details class="am-group<?= $selected ? ' am-current-group' : '' ?>"
                         name="admin-sections" <?= $selected ? 'open' : '' ?>>
                    <summary class="am-item">
                        <?= self::icon($icon) ?>
                        <span><?= Support::e($title) ?></span>
                        <?= self::icon('arrow') ?>
                    </summary>
                    <div class="am-submenu">
                        <?php self::links($visible, $current); ?>
                    </div>
                </details>
            <?php endforeach; ?>
        </nav>
        <?php
    }

    public static function shortcuts(): void
    {
        $items = [
            ['Origens', 'link', 'marketing/origens.php', 'marketing'],
            ['Configurar provedores', 'card', 'configuracoes/pagamentos.php', 'configuracoes'],
        ];
        // Alguns recursos foram distribuídos apenas em versões com módulos adicionais.
        foreach ([
            ['Funil', 'chart', 'marketing/funil.php', 'marketing'],
            ['Retenção LGPD', 'shield', 'privacidade/retencao.php', 'privacidade'],
            ['Saúde do sistema', 'settings', 'sistema/saude.php', 'configuracoes'],
        ] as $item) {
            if (is_file(dirname(__DIR__) . '/admin/' . $item[2])) {
                $items[] = $item;
            }
        }
        $items = self::allowed($items);
        if (!$items) return;
        $current = self::currentPath();
        ?>
        <details class="am-shortcuts<?= in_array($current, array_column($items, 2), true)
            ? ' am-current-group' : '' ?>">
            <summary aria-label="Atalhos" title="Atalhos">
                <?= self::icon('bolt') ?><span>Atalhos</span><?= self::icon('arrow') ?>
            </summary>
            <nav aria-label="Atalhos">
                <?php self::links($items, $current); ?>
            </nav>
        </details>
        <?php
    }
}
