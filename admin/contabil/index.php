<?php

require_once dirname(__DIR__, 2) . '/bootstrap.php';
Auth::require();
AdminPermissionService::requirePermission('contabil');

$year = max(
    2020,
    min(
        2100,
        (int)($_GET['ano'] ?? date('Y'))
    )
);

$summary = Database::connection()->prepare(
    "SELECT
        COUNT(*) AS qtd,
        COALESCE(SUM(valor),0) AS bruto,
        COALESCE(SUM(COALESCE(taxa,0)),0) AS taxas,
        COALESCE(SUM(COALESCE(valorLiquido,valor)),0) AS liquido
     FROM pagamentos
     WHERE status IN ('Pago','ParcialmenteEstornado')
       AND YEAR(COALESCE(dataPagamento,criadoEm))=:ano"
);
$summary->execute([':ano'=>$year]);
$summary = $summary->fetch() ?: [];

$pageTitle = 'Exportação contábil';

require dirname(__DIR__) . '/_header.php';
?>

<div class="panel">
    <span class="content-type-badge">
        Contábil
    </span>

    <h2>Exportação financeira</h2>

    <p>
        Gere CSV com pagamento, pessoa, CPF, campanha,
        valor bruto, taxa, líquido, provedor, forma e origem.
    </p>

    <form method="get" class="actions">
        <label>
            Ano
            <input
                type="number"
                name="ano"
                min="2020"
                max="2100"
                value="<?= $year ?>"
            >
        </label>

        <button class="btn" type="submit">
            Atualizar
        </button>

        <a
            class="btn primary"
            href="<?= APP_URL ?>/admin/contabil/exportar.php?ano=<?= $year ?>"
        >
            Exportar CSV
        </a>

        <a
            class="btn"
            href="<?= APP_URL ?>/admin/contabil/exportar-excel.php?ano=<?= $year ?>"
        >
            Exportar Excel
        </a>
    </form>
</div>

<div class="stats">
    <div class="stat">
        <small>Pagamentos</small>
        <strong><?= (int)($summary['qtd'] ?? 0) ?></strong>
    </div>

    <div class="stat">
        <small>Bruto</small>
        <strong>
            <?= Support::money(
                (float)($summary['bruto'] ?? 0)
            ) ?>
        </strong>
    </div>

    <div class="stat">
        <small>Taxas registradas</small>
        <strong>
            <?= Support::money(
                (float)($summary['taxas'] ?? 0)
            ) ?>
        </strong>
    </div>

    <div class="stat">
        <small>Líquido</small>
        <strong>
            <?= Support::money(
                (float)($summary['liquido'] ?? 0)
            ) ?>
        </strong>
    </div>
</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
