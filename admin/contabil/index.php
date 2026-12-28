<?php
require_once dirname(__DIR__, 2) . '/bootstrap.php';

Auth::require();
AdminPermissionService::requirePermission('contabil');

$year = max(2020, min(2100, (int)($_GET['ano'] ?? date('Y'))));
$isSummary = ($_GET['visao'] ?? '') === 'resumido';
$view = $isSummary ? 'resumido' : 'detalhado';
$pageTitle = $isSummary ? 'Relatório Resumido' : 'Relatório Detalhado';
$monthNames = [
    1 => 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho',
    'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro',
];
$db = Database::connection();

// São os mesmos critérios da exportação contábil existente.
$period = "p.status IN ('Pago','ParcialmenteEstornado')
           AND YEAR(COALESCE(p.dataPagamento,p.criadoEm))=:ano";
$totals = 'COUNT(*) AS qtd,
           COALESCE(SUM(p.valor),0) AS bruto,
           COALESCE(SUM(COALESCE(p.taxa,0)),0) AS taxas,
           COALESCE(SUM(COALESCE(p.valorLiquido,p.valor)),0) AS liquido';
$summaryQuery = $db->prepare("SELECT {$totals} FROM pagamentos p WHERE {$period}");
$summaryQuery->execute([':ano' => $year]);
$summary = $summaryQuery->fetch();

if ($isSummary) {
    $query = $db->prepare(
        "SELECT MONTH(COALESCE(p.dataPagamento,p.criadoEm)) AS mes, {$totals}
           FROM pagamentos p
          WHERE {$period}
          GROUP BY MONTH(COALESCE(p.dataPagamento,p.criadoEm))
          ORDER BY mes"
    );
    $query->execute([':ano' => $year]);
    $rows = $query->fetchAll();

    if (($_GET['exportar'] ?? '') === 'csv') {
        AuditLog::record('exportacao_resumida', 'pagamentos', (string)$year, 'CSV mensal exportado.');
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="checkout-resumido-' . $year . '.csv"');
        header('Cache-Control: no-store');
        $out = fopen('php://output', 'wb');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, ['Mês', 'Pagamentos', 'Bruto', 'Taxas', 'Líquido'], ';', '"', '');
        foreach ($rows as $row) {
            fputcsv($out, [
                $monthNames[(int)$row['mes']] . '/' . $year,
                (int)$row['qtd'],
                number_format((float)$row['bruto'], 2, ',', ''),
                number_format((float)$row['taxas'], 2, ',', ''),
                number_format((float)$row['liquido'], 2, ',', ''),
            ], ';', '"', '');
        }
        fclose($out);
        exit;
    }
} else {
    $perPage = 30;
    $pages = max(1, (int)ceil((int)$summary['qtd'] / $perPage));
    $page = max(1, min($pages, (int)($_GET['pagina'] ?? 1)));
    $offset = ($page - 1) * $perPage;
    $query = $db->prepare(
        "SELECT p.codigo, COALESCE(p.dataPagamento,p.criadoEm) AS data,
                COALESCE(o.titulo, pe.titulo, 'Pagamento') AS campanha, p.formaPagamento,
                p.valor AS bruto, COALESCE(p.taxa,0) AS taxas, COALESCE(p.valorLiquido,p.valor) AS liquido
           FROM pagamentos p
           LEFT JOIN ofertas o ON o.idOferta=p.idOferta
           LEFT JOIN palpites pl ON pl.idPalpite=p.idPalpite
           LEFT JOIN palpites_eventos pe ON pe.idEventoPalpite=pl.idEventoPalpite
          WHERE {$period}
          ORDER BY data DESC, p.idPagamento DESC
          LIMIT {$perPage} OFFSET {$offset}"
    );
    $query->execute([':ano' => $year]);
    $rows = $query->fetchAll();
}

require dirname(__DIR__) . '/_header.php';
?>

<section class="am-report" aria-label="<?= Support::e($pageTitle) ?>">
    <div class="am-toolbar">
        <form method="get" class="am-filter">
            <input type="hidden" name="visao" value="<?= $view ?>">
            <label for="report-year">Ano</label>
            <input type="number" name="ano" id="report-year" min="2020" max="2100"
                   value="<?= $year ?>" required>
            <button class="btn" type="submit">Atualizar</button>
        </form>
        <div class="am-export">
            <?php if ($isSummary): ?>
                <a class="btn primary" href="?visao=resumido&amp;ano=<?= $year ?>&amp;exportar=csv">
                    <?= AdminMenu::icon('download') ?> Exportar CSV
                </a>
            <?php else: ?>
                <a class="btn" href="<?= APP_URL ?>/admin/contabil/exportar-excel.php?ano=<?= $year ?>">
                    <?= AdminMenu::icon('download') ?> Exportar Excel
                </a>
                <a class="btn primary" href="<?= APP_URL ?>/admin/contabil/exportar.php?ano=<?= $year ?>">
                    <?= AdminMenu::icon('download') ?> Exportar CSV
                </a>
            <?php endif; ?>
        </div>
    </div>

    <dl class="am-totals">
        <?php foreach (['qtd' => 'Pagamentos', 'bruto' => 'Valor bruto',
                        'taxas' => 'Taxas registradas', 'liquido' => 'Valor líquido'] as $key => $label): ?>
            <div>
                <dt><?= $label ?></dt>
                <dd><?= $key === 'qtd' ? (int)$summary[$key] : Support::money((float)$summary[$key]) ?></dd>
            </div>
        <?php endforeach; ?>
    </dl>

    <div class="am-sheet">
        <div class="am-sheet-heading">
            <h2><?= $isSummary ? 'Recebimentos por mês' : 'Pagamentos por campanha' ?> · <?= $year ?></h2>
            <p>Inclui pagamentos confirmados e parcialmente estornados.</p>
        </div>
        <?php if (!$rows): ?>
            <p class="am-empty">Nenhum pagamento encontrado em <?= $year ?>.</p>
        <?php else: ?>
            <div class="am-scroll" tabindex="0" role="region" aria-label="Tabela de recebimentos">
                <table class="<?= $isSummary ? 'am-months' : 'am-entries' ?>">
                    <thead>
                    <tr>
                        <?php if ($isSummary): ?>
                            <th scope="col">Mês</th>
                            <th scope="col" class="num">Pagamentos</th>
                        <?php else: ?>
                            <th scope="col">Data e código</th>
                            <th scope="col">Campanha</th>
                            <th scope="col">Forma de pagamento</th>
                        <?php endif; ?>
                        <th scope="col" class="num">Bruto</th>
                        <th scope="col" class="num">Taxas</th>
                        <th scope="col" class="num">Líquido</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <?php if ($isSummary): ?>
                                <th scope="row"><?= $monthNames[(int)$row['mes']] ?></th>
                                <td class="num" data-count><?= (int)$row['qtd'] ?><span class="am-count-unit"><?= (int)$row['qtd'] === 1 ? ' pagamento' : ' pagamentos' ?></span></td>
                            <?php else: ?>
                                <th scope="row">
                                    <?= date('d/m/Y', strtotime((string)$row['data'])) ?>
                                    <small><?= Support::e($row['codigo']) ?></small>
                                </th>
                                <td class="am-campaign"><?= Support::e($row['campanha']) ?></td>
                                <td class="am-method"><?= Support::e(ReportRepository::paymentMethodLabel((string)$row['formaPagamento'])) ?></td>
                            <?php endif; ?>
                            <?php foreach (['bruto' => 'Bruto', 'taxas' => 'Taxas', 'liquido' => 'Líquido'] as $field => $label): ?>
                                <td class="num" data-label="<?= $label ?>"><?= Support::money((float)$row[$field]) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if (!$isSummary && $pages > 1): ?>
                <nav class="am-pagination" aria-label="Páginas do relatório">
                    <?php if ($page > 1): ?>
                        <a class="btn" href="?visao=detalhado&amp;ano=<?= $year ?>&amp;pagina=<?= $page - 1 ?>">Anterior</a>
                    <?php endif; ?>
                    <span>Página <?= $page ?> de <?= $pages ?></span>
                    <?php if ($page < $pages): ?>
                        <a class="btn" href="?visao=detalhado&amp;ano=<?= $year ?>&amp;pagina=<?= $page + 1 ?>">Próxima</a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div>
    <?php if (!$isSummary): ?>
        <p class="am-footnote">Os arquivos CSV e Excel incluem o ano inteiro e os dados de identificação de quem pagou.</p>
    <?php endif; ?>
</section>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
