<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';

header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
try {
    $code = (string)($_GET['codigo'] ?? '');
    if ($_SERVER['REQUEST_METHOD']!=='GET' || !preg_match('/^OFR-[a-zA-Z0-9_-]{24}$/D',$code)) throw new RuntimeException();
    RateLimiter::hit('sicredi_pdf',Support::clientIp(),12,10);
    $row = SicrediSettings::one("SELECT p.boletoLinhaDigitavel,p.codigo,s.conta
        FROM pagamentos p JOIN sicredi_operacoes s ON s.idLocal=p.idPagamento
        WHERE s.tipo='bol' AND s.etapa='Pendente' AND p.provedor='Sicredi' AND p.formaPagamento='Boleto'
        AND p.provedorPaymentId=s.remoto AND p.status='Pendente' AND p.dataVencimento>=? AND p.codigo=?",
        [date('Y-m-d'),$code]);
    if (!$row || !hash_equals($row['codigo'],$code) || $row['conta']!==SicrediSettings::config('boleto')['account']
        || !preg_match('/^748\d{44}$/D',(string)$row['boletoLinhaDigitavel'])) throw new RuntimeException();
    $pdf = (new SicrediApi('boleto'))->request('GET','v1/boletos/pdf?linhaDigitavel='.$row['boletoLinhaDigitavel'],null,true);
    header("Content-Security-Policy: default-src 'none'; sandbox");
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="boleto-sicredi.pdf"');
    echo $pdf;
} catch (Throwable) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Boleto indisponível. Confira a situação do pagamento ou consulte a secretaria.';
}
