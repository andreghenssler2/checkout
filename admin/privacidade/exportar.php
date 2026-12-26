<?php

require_once dirname(__DIR__, 2) . '/bootstrap.php';
Auth::require();
AdminPermissionService::requirePermission('privacidade');

$id = (int)($_GET['id'] ?? 0);

$stmt = Database::connection()->prepare(
    'SELECT *
     FROM doadores
     WHERE idDoador=:id
     LIMIT 1'
);
$stmt->execute([':id' => $id]);
$donor = $stmt->fetch();

if (!$donor) {
    http_response_code(404);
    die('Cadastro não encontrado.');
}

$payments = Database::connection()->prepare(
    "SELECT
        p.*,
        COALESCE(
            o.titulo,
            pe.titulo,
            'Pagamento'
        ) AS titulo
     FROM pagamentos p
     LEFT JOIN ofertas o
       ON o.idOferta=p.idOferta
     LEFT JOIN palpites pl
       ON pl.idPalpite=p.idPalpite
     LEFT JOIN palpites_eventos pe
       ON pe.idEventoPalpite=pl.idEventoPalpite
     WHERE p.idDoador=:d
     ORDER BY p.criadoEm"
);
$payments->execute([':d' => $id]);

$recurrences = Database::connection()->prepare(
    "SELECT
        r.*,
        o.titulo
     FROM ofertas_recorrencias r
     JOIN ofertas o
       ON o.idOferta=r.idOferta
     WHERE r.idDoador=:d
     ORDER BY r.criadoEm"
);
$recurrences->execute([':d' => $id]);

$data = [
    'exportado_em' => date(DATE_ATOM),
    'politica_privacidade_versao_atual' =>
        SiteSettings::privacyVersion(),
    'pessoa' => [
        'id' => (int)$donor['idDoador'],
        'nome' => $donor['nome'],
        'cpf' => $donor['cpf'],
        'email' => $donor['email'],
        'telefone' => $donor['telefone'],
        'criadoEm' => $donor['criadoEm'],
        'atualizadoEm' => $donor['atualizadoEm'],
    ],
    'pagamentos' => $payments->fetchAll(),
    'recorrencias' => $recurrences->fetchAll(),
];

AuditLog::record(
    'lgpd_exportacao',
    'doadores',
    $id,
    'Exportação de dados pessoais realizada.'
);

header('Content-Type: application/json; charset=UTF-8');
header(
    'Content-Disposition: attachment; filename="dados-pessoais-'
    . $id
    . '.json"'
);
header('Cache-Control: no-store');

echo json_encode(
    $data,
    JSON_PRETTY_PRINT
    | JSON_UNESCAPED_UNICODE
    | JSON_UNESCAPED_SLASHES
);
