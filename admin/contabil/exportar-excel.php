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

$stmt = Database::connection()->prepare(
    "SELECT
        p.idPagamento,
        p.codigo,
        COALESCE(
            p.dataPagamento,
            p.criadoEm
        ) AS data,
        d.nome,
        d.cpf,
        d.email,
        COALESCE(
            o.titulo,
            pe.titulo,
            'Pagamento'
        ) AS campanha,
        p.formaPagamento,
        p.parcelas,
        p.provedor,
        p.provedorPaymentId,
        p.status,
        p.valor AS bruto,
        p.taxa,
        p.valorLiquido AS liquido,
        p.origem,
        p.anonimo
     FROM pagamentos p
     JOIN doadores d
       ON d.idDoador=p.idDoador
     LEFT JOIN ofertas o
       ON o.idOferta=p.idOferta
     LEFT JOIN palpites pl
       ON pl.idPalpite=p.idPalpite
     LEFT JOIN palpites_eventos pe
       ON pe.idEventoPalpite=pl.idEventoPalpite
     WHERE p.status IN (
        'Pago',
        'ParcialmenteEstornado'
     )
       AND YEAR(
            COALESCE(
                p.dataPagamento,
                p.criadoEm
            )
       )=:ano
     ORDER BY
        COALESCE(
            p.dataPagamento,
            p.criadoEm
        ),
        p.idPagamento"
);
$stmt->execute([
    ':ano' => $year,
]);

$rows = $stmt->fetchAll();

AuditLog::record(
    'exportacao_contabil_excel',
    'pagamentos',
    (string)$year,
    'Planilha Excel contábil exportada.'
);

function xmlCell(
    mixed $value,
    string $type = 'String'
): string {
    return '<Cell><Data ss:Type="'
        . $type
        . '">'
        . htmlspecialchars(
            (string)$value,
            ENT_XML1 | ENT_QUOTES,
            'UTF-8'
        )
        . '</Data></Cell>';
}

header(
    'Content-Type: application/vnd.ms-excel; charset=UTF-8'
);
header(
    'Content-Disposition: attachment; filename="checkout-contabil-'
    . $year
    . '.xml"'
);
header('Cache-Control: no-store');

echo '<?xml version="1.0" encoding="UTF-8"?>';
?>
<Workbook
    xmlns="urn:schemas-microsoft-com:office:spreadsheet"
    xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet"
>
<Worksheet ss:Name="Checkout <?= $year ?>">
<Table>
<Row>
<?php
foreach (
    [
        'ID',
        'Código',
        'Data',
        'Nome',
        'CPF',
        'E-mail',
        'Campanha',
        'Forma',
        'Parcelas',
        'Provedor',
        'ID Provedor',
        'Status',
        'Bruto',
        'Taxa',
        'Líquido',
        'Origem',
        'Anônimo',
    ]
    as $header
) {
    echo xmlCell($header);
}
?>
</Row>

<?php foreach ($rows as $row): ?>
<Row>
    <?= xmlCell(
        (int)$row['idPagamento'],
        'Number'
    ) ?>

    <?= xmlCell($row['codigo']) ?>
    <?= xmlCell($row['data']) ?>
    <?= xmlCell($row['nome']) ?>
    <?= xmlCell($row['cpf']) ?>
    <?= xmlCell($row['email']) ?>
    <?= xmlCell($row['campanha']) ?>

    <?= xmlCell(
        ReportRepository::paymentMethodLabel(
            (string)$row['formaPagamento']
        )
    ) ?>

    <?= xmlCell(
        (int)$row['parcelas'],
        'Number'
    ) ?>

    <?= xmlCell($row['provedor']) ?>
    <?= xmlCell($row['provedorPaymentId']) ?>
    <?= xmlCell($row['status']) ?>

    <?= xmlCell(
        (float)$row['bruto'],
        'Number'
    ) ?>

    <?= xmlCell(
        (float)($row['taxa'] ?? 0),
        'Number'
    ) ?>

    <?= xmlCell(
        (float)(
            $row['liquido']
            ?? $row['bruto']
        ),
        'Number'
    ) ?>

    <?= xmlCell($row['origem']) ?>

    <?= xmlCell(
        !empty($row['anonimo'])
            ? 'Sim'
            : 'Não'
    ) ?>
</Row>
<?php endforeach; ?>
</Table>
</Worksheet>
</Workbook>
