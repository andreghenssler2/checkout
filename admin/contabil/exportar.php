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

AuditLog::record(
    'exportacao_contabil',
    'pagamentos',
    (string)$year,
    'CSV contábil exportado.'
);

header(
    'Content-Type: text/csv; charset=UTF-8'
);
header(
    'Content-Disposition: attachment; filename="checkout-contabil-'
    . $year
    . '.csv"'
);
header('Cache-Control: no-store');

$out = fopen('php://output', 'wb');

fwrite(
    $out,
    "\xEF\xBB\xBF"
);

fputcsv(
    $out,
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
    ],
    ';'
);

foreach ($stmt->fetchAll() as $row) {
    fputcsv(
        $out,
        [
            $row['idPagamento'],
            $row['codigo'],
            $row['data'],
            $row['nome'],
            $row['cpf'],
            $row['email'],
            $row['campanha'],
            ReportRepository::paymentMethodLabel(
                (string)$row['formaPagamento']
            ),
            $row['parcelas'],
            $row['provedor'],
            $row['provedorPaymentId'],
            $row['status'],
            number_format(
                (float)$row['bruto'],
                2,
                ',',
                ''
            ),
            number_format(
                (float)($row['taxa'] ?? 0),
                2,
                ',',
                ''
            ),
            number_format(
                (float)(
                    $row['liquido']
                    ?? $row['bruto']
                ),
                2,
                ',',
                ''
            ),
            $row['origem'],
            !empty($row['anonimo'])
                ? 'Sim'
                : 'Não',
        ],
        ';'
    );
}

fclose($out);
