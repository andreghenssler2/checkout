<?php

require_once dirname(__DIR__) . '/bootstrap.php';
Auth::require();

$db = Database::connection();
$pageTitle = 'Dashboard';

$today = $db->query(
    "SELECT
        COUNT(*) AS qtd,
        COALESCE(SUM(valor),0) AS bruto,
        COALESCE(SUM(COALESCE(valorLiquido,valor)),0) AS liquido,
        COALESCE(SUM(COALESCE(taxa,0)),0) AS taxas
     FROM pagamentos
     WHERE status='Pago'
       AND DATE(COALESCE(dataPagamento,criadoEm))=CURDATE()"
)->fetch() ?: [];

$month = $db->query(
    "SELECT
        COUNT(*) AS qtd,
        COALESCE(SUM(valor),0) AS bruto,
        COALESCE(SUM(COALESCE(valorLiquido,valor)),0) AS liquido,
        COALESCE(SUM(COALESCE(taxa,0)),0) AS taxas
     FROM pagamentos
     WHERE status='Pago'
       AND YEAR(COALESCE(dataPagamento,criadoEm))=YEAR(CURDATE())
       AND MONTH(COALESCE(dataPagamento,criadoEm))=MONTH(CURDATE())"
)->fetch() ?: [];

$year = $db->query(
    "SELECT
        COUNT(*) AS qtd,
        COALESCE(SUM(valor),0) AS bruto,
        COALESCE(SUM(COALESCE(valorLiquido,valor)),0) AS liquido,
        COALESCE(SUM(COALESCE(taxa,0)),0) AS taxas
     FROM pagamentos
     WHERE status='Pago'
       AND YEAR(COALESCE(dataPagamento,criadoEm))=YEAR(CURDATE())"
)->fetch() ?: [];

$pending = (int)$db->query(
    "SELECT COUNT(*)
     FROM pagamentos
     WHERE status='Pendente'"
)->fetchColumn();

$methods = $db->query(
    "SELECT
        formaPagamento,
        COUNT(*) AS qtd,
        COALESCE(SUM(valor),0) AS bruto
     FROM pagamentos
     WHERE status='Pago'
       AND YEAR(COALESCE(dataPagamento,criadoEm))=YEAR(CURDATE())
       AND MONTH(COALESCE(dataPagamento,criadoEm))=MONTH(CURDATE())
     GROUP BY formaPagamento
     ORDER BY bruto DESC"
)->fetchAll();

$monthly = $db->query(
    "SELECT
        MONTH(COALESCE(dataPagamento,criadoEm)) AS mes,
        COALESCE(SUM(valor),0) AS bruto
     FROM pagamentos
     WHERE status='Pago'
       AND YEAR(COALESCE(dataPagamento,criadoEm))=YEAR(CURDATE())
     GROUP BY MONTH(COALESCE(dataPagamento,criadoEm))
     ORDER BY mes"
)->fetchAll();

$monthMap = [];
$maxMonth = 0.0;

foreach ($monthly as $row) {
    $monthMap[(int)$row['mes']] =
        (float)$row['bruto'];

    $maxMonth = max(
        $maxMonth,
        (float)$row['bruto']
    );
}

$topOffers = $db->query(
    "SELECT
        o.idOferta,
        o.titulo,
        o.meta_arrecadacao,
        COALESCE(
            SUM(
                CASE
                    WHEN p.status IN (
                        'Pago',
                        'ParcialmenteEstornado'
                    )
                    THEN GREATEST(
                        0,
                        p.valor
                        - COALESCE(
                            (
                                SELECT SUM(e.valor)
                                FROM pagamentos_estornos e
                                WHERE e.idPagamento=p.idPagamento
                                  AND e.status NOT IN (
                                    'Erro',
                                    'Cancelado'
                                  )
                            ),
                            0
                        )
                    )
                    ELSE 0
                END
            ),
            0
        ) AS bruto,
        SUM(
            p.status IN (
                'Pago',
                'ParcialmenteEstornado'
            )
        ) AS pagamentos
     FROM ofertas o
     LEFT JOIN pagamentos p
       ON p.idOferta=o.idOferta
     GROUP BY
        o.idOferta,
        o.titulo,
        o.meta_arrecadacao
     ORDER BY bruto DESC
     LIMIT 8"
)->fetchAll();

$reconciliation =
    FinancialReconciliationService::summary();

require __DIR__ . '/_header.php';
?>

<div class="pl-dashboard-head">
    <div>
        <h1>Visão geral</h1>
        <span><?= PortalLayout::icon('calendar') ?> <?= date('d/m/Y') ?></span>
    </div>
    <?php if (AdminPermissionService::can('ofertas')): ?>
        <a class="btn primary" href="<?= APP_URL ?>/admin/ofertas/form.php"><?= PortalLayout::icon('plus') ?> Nova oferta</a>
    <?php endif; ?>
</div>
<div class="stats dashboard-financial-stats">
    <div class="stat">
        <small><i><?= PortalLayout::icon('wallet') ?></i> Recebido hoje</small>
        <strong>
            <?= Support::money(
                (float)$today['bruto']
            ) ?>
        </strong>
        <span>
            Líquido:
            <?= Support::money(
                (float)$today['liquido']
            ) ?>
        </span>
    </div>

    <div class="stat">
        <small><i><?= PortalLayout::icon('calendar') ?></i> Recebido no mês</small>
        <strong>
            <?= Support::money(
                (float)$month['bruto']
            ) ?>
        </strong>
        <span>
            <?= (int)$month['qtd'] ?>
            pagamentos
        </span>
    </div>

    <div class="stat">
        <small><i><?= PortalLayout::icon('check') ?></i> Líquido no mês</small>
        <strong>
            <?= Support::money(
                (float)$month['liquido']
            ) ?>
        </strong>
        <span>
            Taxas:
            <?= Support::money(
                (float)$month['taxas']
            ) ?>
        </span>
    </div>

    <div class="stat">
        <small><i><?= PortalLayout::icon('trend') ?></i> Recebido no ano</small>
        <strong>
            <?= Support::money(
                (float)$year['bruto']
            ) ?>
        </strong>
        <span>
            <?= (int)$year['qtd'] ?>
            pagamentos
        </span>
    </div>

    <div class="stat">
        <small><i><?= PortalLayout::icon('clock') ?></i> Pagamentos pendentes</small>
        <strong><?= $pending ?></strong>
    </div>

    <?php if (AdminPermissionService::can('financeiro')): ?>
    <a
        class="stat" 
        href="<?= APP_URL ?>/admin/financeiro/conciliacao.php?status=Divergente"
    >
    <?php else: ?>
    <div class="stat">
    <?php endif; ?>
        <small><i><?= PortalLayout::icon('alert') ?></i> Divergências financeiras</small>
        <strong>
            <?= (int)$reconciliation['divergentes'] ?>
        </strong>
        <span>
            Pendentes:
            <?= (int)$reconciliation['pendentes'] ?>
        </span>
    <?php if (AdminPermissionService::can('financeiro')): ?></a><?php else: ?></div><?php endif; ?>
</div>

<div class="dashboard-grid-two">
    <section class="panel pl-chart">
        <div class="pl-chart-head">
            <h2>Recebimentos em <?= date('Y') ?></h2>
            <label><input type="checkbox" name="mostrar_valores"> Ver valores</label>
        </div>

        <div class="dashboard-bars" aria-label="Recebimentos por mês">
            <?php
            $monthNames = [
                1 => 'Jan',
                2 => 'Fev',
                3 => 'Mar',
                4 => 'Abr',
                5 => 'Mai',
                6 => 'Jun',
                7 => 'Jul',
                8 => 'Ago',
                9 => 'Set',
                10 => 'Out',
                11 => 'Nov',
                12 => 'Dez',
            ];
            ?>

            <?php for ($m = 1; $m <= 12; $m++): ?>
                <?php
                $amount = $monthMap[$m] ?? 0;
                $percent = $maxMonth > 0
                    ? ($amount / $maxMonth) * 100
                    : 0;
                ?>
                <div class="dashboard-bar-row" tabindex="0" <?= $m === (int)date('n') ? 'aria-current="date"' : '' ?>>
                    <span>
                        <?= $monthNames[$m] ?>
                    </span>

                    <div class="dashboard-bar-track">
                        <i
                            style="--value:<?= Support::e(
                                round($percent, 2)
                            ) ?>%"
                        ></i>
                    </div>

                    <strong>
                        <?= Support::money(
                            (float)$amount
                        ) ?>
                    </strong>
                </div>
            <?php endfor; ?>
        </div>
    </section>

    <section class="panel">
        <h2>Formas de pagamento no mês</h2>

        <div class="dashboard-method-list">
            <?php foreach ($methods as $method): ?>
                <div>
                    <i><?= PortalLayout::icon(match (strtoupper((string)$method['formaPagamento'])) {
                        'PIX' => 'pix', 'BOLETO' => 'boleto', default => 'card',
                    }) ?></i>
                    <span>
                        <?= Support::e(
                            ReportRepository::paymentMethodLabel(
                                (string)$method['formaPagamento']
                            )
                        ) ?>
                    </span>

                    <strong>
                        <?= Support::money(
                            (float)$method['bruto']
                        ) ?>
                    </strong>

                    <small>
                        <?= (int)$method['qtd'] ?>
                        <?= (int)$method['qtd'] === 1 ? 'pagamento' : 'pagamentos' ?>
                    </small>
                    <?php $share = (float)$month['bruto'] > 0
                        ? min(100, max(0, 100 * (float)$method['bruto'] / (float)$month['bruto'])) : 0; ?>
                    <div class="pl-method-track" aria-hidden="true">
                        <span style="width:<?= round($share, 2) ?>%"></span>
                    </div>
                </div>
            <?php endforeach; ?>

            <?php if (!$methods): ?>
                <p>
                    Nenhum pagamento recebido neste mês.
                </p>
            <?php endif; ?>
        </div>
    </section>
</div>

<section class="panel tablewrap">
    <h2>Ofertas com maior arrecadação</h2>

    <table>
        <thead>
        <tr>
            <th>Oferta</th>
            <th>Pagamentos</th>
            <th>Arrecadado</th>
            <th>Meta</th>
            <th>Progresso</th>
        </tr>
        </thead>

        <tbody>
        <?php if (!$topOffers): ?>
            <tr><td colspan="5">Nenhuma oferta cadastrada.</td></tr>
        <?php endif; ?>
        <?php foreach ($topOffers as $offer): ?>
            <?php
            $target = (float)(
                $offer['meta_arrecadacao']
                ?? 0
            );

            $raised = (float)$offer['bruto'];

            $percent = $target > 0
                ? min(
                    100,
                    ($raised / $target) * 100
                )
                : 0;
            ?>
            <tr>
                <td>
                    <a
                        href="<?= APP_URL ?>/admin/ofertas/form.php?id=<?= (int)$offer['idOferta'] ?>"
                    >
                        <?= Support::e(
                            $offer['titulo']
                        ) ?>
                    </a>
                </td>

                <td>
                    <?= (int)$offer['pagamentos'] ?>
                </td>

                <td>
                    <?= Support::money(
                        $raised
                    ) ?>
                </td>

                <td>
                    <?= $target > 0
                        ? Support::money($target)
                        : 'Sem meta' ?>
                </td>

                <td>
                    <?php if ($target > 0): ?>
                        <div class="admin-goal-track">
                            <span
                                style="width:<?= Support::e(
                                    round(
                                        $percent,
                                        2
                                    )
                                ) ?>%"
                            ></span>
                        </div>

                        <small>
                            <?= Support::e(
                                number_format(
                                    $percent,
                                    1,
                                    ',',
                                    '.'
                                )
                            ) ?>%
                        </small>
                    <?php else: ?>
                        —
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>

<?php
$dashboardLinks = [
    ['palpites', 'palpites/form.php', 'Novo palpite', 'ball'],
    ['financeiro', 'recorrencias/', 'Recorrências', 'calendar'],
    ['financeiro', 'financeiro/conciliacao.php', 'Conciliação', 'check'],
    ['marketing', 'marketing/origens.php', 'Origens', 'trend'],
];
$dashboardLinks = array_filter($dashboardLinks, static fn(array $link): bool => AdminPermissionService::can($link[0]));
?>
<?php if ($dashboardLinks): ?>
    <div class="panel pl-quick">
        <h2>Acesso rápido</h2>
        <div class="actions">
            <?php foreach ($dashboardLinks as [, $url, $label, $icon]): ?>
                <a class="btn" href="<?= APP_URL ?>/admin/<?= $url ?>"><?= PortalLayout::icon($icon) ?> <?= $label ?></a>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/_footer.php'; ?>
