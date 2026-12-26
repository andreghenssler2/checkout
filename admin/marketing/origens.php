<?php

require_once dirname(__DIR__, 2) . '/bootstrap.php';
Auth::require();

$pageTitle = 'Origem das contribuições';

$rows = Database::connection()->query(
    "SELECT
        COALESCE(NULLIF(origem,''),'direto') AS origem,
        COUNT(*) AS total,
        SUM(status='Pago') AS pagos,
        COALESCE(
            SUM(
                CASE
                    WHEN status='Pago'
                    THEN valor
                    ELSE 0
                END
            ),
            0
        ) AS bruto,
        COALESCE(
            SUM(
                CASE
                    WHEN status='Pago'
                    THEN COALESCE(valorLiquido,valor)
                    ELSE 0
                END
            ),
            0
        ) AS liquido
     FROM pagamentos
     GROUP BY COALESCE(NULLIF(origem,''),'direto')
     ORDER BY bruto DESC,total DESC"
)->fetchAll();

require dirname(__DIR__) . '/_header.php';
?>

<div class="panel">
    <span class="content-type-badge">
        Marketing
    </span>

    <h2>Origem das contribuições</h2>

    <p>
        Links criados com
        <code>?origem=instagram</code>,
        <code>?origem=whatsapp</code> etc.
        são agrupados automaticamente aqui.
    </p>
</div>

<div class="panel tablewrap">
    <table>
        <thead>
        <tr>
            <th>Origem</th>
            <th>Checkouts registrados</th>
            <th>Pagamentos pagos</th>
            <th>Valor bruto pago</th>
            <th>Valor líquido</th>
        </tr>
        </thead>

        <tbody>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td>
                    <strong>
                        <?= Support::e(
                            $row['origem']
                        ) ?>
                    </strong>
                </td>

                <td>
                    <?= (int)$row['total'] ?>
                </td>

                <td>
                    <?= (int)$row['pagos'] ?>
                </td>

                <td>
                    <?= Support::money(
                        (float)$row['bruto']
                    ) ?>
                </td>

                <td>
                    <?= Support::money(
                        (float)$row['liquido']
                    ) ?>
                </td>
            </tr>
        <?php endforeach; ?>

        <?php if (!$rows): ?>
            <tr>
                <td colspan="5">
                    Nenhuma origem registrada.
                </td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
