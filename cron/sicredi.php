<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__).'/bootstrap.php';

if (!SicrediSettings::installed()) { fwrite(STDERR,"Importe a migração Sicredi.\n"); exit(1); }
$today = new DateTimeImmutable('today');
try {
    if ($argc>2 || ($argc===2 && !str_starts_with($argv[1],'--data='))) throw new RuntimeException();
    $day = $argc===2 ? SicrediAccount::date(substr($argv[1],7)) : null;
    if ($day && $day>$today) throw new RuntimeException();
} catch (Throwable) {
    fwrite(STDERR,"Use --data=AAAA-MM-DD para reconsultar uma data passada.\n");
    exit(2);
}
$lock = 'checkout.sicredi.'.substr(hash('sha256',__DIR__),0,24);
if ((int)(SicrediSettings::one('SELECT GET_LOCK(?,0) AS ok',[$lock])['ok'] ?? 0)!==1) exit;
$errors=0;
$log=[];
try {
    foreach (['boleto'=>'bol','automatico'=>'rec','extrato'=>'extrato'] as $service=>$kind) {
        try {
            if ($day && $service==='automatico') continue;
            $pending = $kind!=='extrato' && SicrediSettings::one("SELECT idLocal FROM sicredi_operacoes
                WHERE tipo IN (?,?) AND etapa IN ('Aguardando','Ativa','Pendente','Enviando') LIMIT 1",
                [$kind,$kind==='rec'?'pix':$kind]);
            $active = SicrediSettings::enabled($service);
            $wanted = SicrediSettings::one('SELECT ativo FROM sicredi_modulos WHERE servico=?',[$service]);
            if (!$active && !empty($wanted['ativo'])) throw new RuntimeException();
            if (!$active && !$pending) continue;
            if ($service==='boleto') {
                $count = 0;
                foreach ($day ? [$day] : [$today->modify('-1 day'),$today] as $date) {
                    try { $count+=SicrediPaymentGateway::syncDay($date); }
                    catch (Throwable) { ++$errors; $log[]='Verificar boletos de '.$date->format('d/m/Y'); }
                }
                $log[]="$count boletos confirmados";
            } elseif ($service==='automatico') {
                $result=SicrediPix::sync();
                $errors+=$result['errors'];
                $log[]=$result['done'].' consultas Pix';
            } else {
                $from=($day ?: $today->modify('-4 days'))->format('Y-m-d');
                $to=($day ?: $today)->format('Y-m-d');
                $result=SicrediAccount::reconcile($from,$to);
                $log[]=$result['found'].' novas conciliações e '.$result['review'].' créditos sem correspondência segura';
            }
        } catch (Throwable) {
            ++$errors;
            $log[]='Verificar '.SicrediSettings::LABELS[$service];
        }
    }
    $alerts=(int)(SicrediSettings::one("SELECT COUNT(*) AS n FROM sicredi_operacoes
        WHERE aviso IS NOT NULL OR etapa='Enviando'")['n'] ?? 0);
    if ($alerts) $log[]="$alerts operações para conferir em Provedores > Sicredi";
    $log[]="$errors falhas";
    $summary=implode(' · ',$log);
    try { HeartbeatService::touch('sicredi',($errors || $alerts)?'Aviso':'OK',$summary); } catch (Throwable) {}
    echo $summary.PHP_EOL;
} finally {
    SicrediSettings::one('SELECT RELEASE_LOCK(?)',[$lock]);
}
exit($errors ? 1 : 0);
