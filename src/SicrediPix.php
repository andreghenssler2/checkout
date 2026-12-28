<?php
declare(strict_types=1);

/** Jornada 2. O QR autoriza a recorrência, sem débito imediato. */
final class SicrediPix
{
    public static function first(): string
    {
        $day = new DateTimeImmutable('today +7 days');
        if ((int)$day->format('d') > 28) $day = $day->modify('first day of next month');
        return $day->format('Y-m-d');
    }

    public static function available(array $offer): bool
    {
        return !empty($offer['ativo']) && !empty($offer['recorrencia_ativa']) && !empty($offer['pix_ativo'])
            && (empty($offer['data_fim']) || substr($offer['data_fim'],0,10) > self::first())
            && SicrediSettings::enabled('automatico');
    }

    public static function create(array $offer, array $donor, float $value, bool $privacy, bool $anonymous=false): string
    {
        if (!self::available($offer)) throw new RuntimeException('Pix Automático indisponível para esta oferta.');
        OfferAmount::checkMinimum($offer,$value);
        $cfg = SicrediSettings::config('automatico');
        $api = new SicrediApi('automatico');
        $start = self::first();
        $token = bin2hex(random_bytes(24));
        $contract = 'OF' . strtoupper(bin2hex(random_bytes(12)));
        $date = ['dataInicial'=>$start, 'periodicidade'=>'MENSAL'];
        if (!empty($offer['data_fim'])) $date['dataFinal'] = substr($offer['data_fim'],0,10);
        $id = SicrediLedger::atomic(static function () use ($offer,$donor,$value,$privacy,$cfg,$start,$token,$contract,$date,$anonymous) {
            SicrediSettings::run("INSERT INTO ofertas_recorrencias (idOferta,idDoador,tokenPublico,provedor,valor,
                ciclo,status,proximoVencimento,lgpd_aceite_em,lgpd_versao)
                VALUES (?,?,?,'Sicredi',?,'MONTHLY','Criando',?,?,?)", [
                    $offer['idOferta'],$donor['idDoador'],$token,$value,$start,
                    $privacy ? date('Y-m-d H:i:s') : null,$privacy ? SiteSettings::privacyVersion() : null]);
            $id = (int)Database::connection()->lastInsertId();
            SicrediSettings::run("INSERT INTO sicredi_operacoes (tipo,chave,idLocal,conta,etapa,vencimento,fimAutorizado,anonimo)
                VALUES ('rec',?,?,?,'Enviando',?,?,?)", [$contract,$id,$cfg['account'],$start,$date['dataFinal'] ?? null,(int)$anonymous]);
            return $id;
        });
        try {
            $loc = $api->request('POST','v1/locrec');
            if ((int)($loc['id'] ?? 0)<1) throw new RuntimeException('Location indisponível.');
            $req = [
                'vinculo'=>['contrato'=>$contract,'devedor'=>['cpf'=>Support::cpfDigits($donor['cpf']),
                    'nome'=>mb_substr($donor['nome'],0,120)],'objeto'=>mb_substr('Oferta mensal - '.$offer['titulo'],0,35)],
                'calendario'=>$date, 'valor'=>['valorRec'=>number_format($value,2,'.','')],
                'politicaRetentativa'=>'NAO_PERMITE','loc'=>(int)$loc['id'],
            ];
            if (!empty($cfg['convenio'])) $req['recebedor'] = ['convenio'=>$cfg['convenio']];
            $rec = $api->request('POST','v1/rec',$req);
            $remote = $rec['idRec'] ?? '';
            if (!preg_match('/^R[RN][a-zA-Z0-9]{27}$/D',$remote)) throw new RuntimeException('Identificador de recorrência inválido.');
            SicrediLedger::atomic(static function () use ($id,$remote) {
                SicrediSettings::run("UPDATE sicredi_operacoes SET remoto=?,etapa='Aguardando' WHERE tipo='rec' AND idLocal=?",[$remote,$id]);
                SicrediSettings::run("UPDATE ofertas_recorrencias SET provedorSubscriptionId=?,status='Aguardando' WHERE idRecorrencia=?",[$remote,$id]);
            });
        } catch (Throwable $e) {
            SicrediLedger::issue('rec',$id,'Adesão sem confirmação. Consulte a cooperativa antes de reenviar.');
            throw new RuntimeException('Não foi possível confirmar a solicitação. Consulte a secretaria antes de repetir.');
        }
        try { self::checkAuthorization($id); }
        catch (Throwable) { SicrediLedger::issue('rec',$id,'Aguardando consulta da autorização.'); }
        return $token;
    }

    public static function operation(int $id): array
    {
        return SicrediSettings::one("SELECT * FROM sicredi_operacoes WHERE tipo='rec' AND idLocal=?",[$id]);
    }

    private static function validateOwner(array $op): array
    {
        $cfg = SicrediSettings::config('automatico');
        if (!$op || $op['conta'] !== $cfg['account'] || !$op['remoto']) {
            throw new RuntimeException('A conta configurada não corresponde à recorrência.');
        }
        return $cfg;
    }

    public static function cancel(int $id): void
    {
        $op = self::operation($id);
        self::validateOwner($op);
        $api = new SicrediApi('automatico');
        $r = $api->request('GET','v1/rec/'.$op['remoto']);
        if (($r['idRec'] ?? '') !== $op['remoto']) throw new RuntimeException('Recorrência divergente.');
        if (!in_array($r['status'] ?? '', ['CANCELADA','REJEITADA','EXPIRADA'], true)) {
            $r = $api->request('PATCH','v1/rec/'.$op['remoto'],['status'=>'CANCELADA']);
            if (($r['status'] ?? '') !== 'CANCELADA' || ($r['idRec'] ?? '') !== $op['remoto']) {
                $r = $api->request('GET','v1/rec/'.$op['remoto']);
                if (($r['status'] ?? '') !== 'CANCELADA' || ($r['idRec'] ?? '') !== $op['remoto']) {
                    throw new RuntimeException('Cancelamento ainda não confirmado. Confira também no aplicativo do seu banco.');
                }
            }
        }
        self::stop($id);
    }

    private static function stop(int $id): void
    {
        SicrediLedger::atomic(static function () use ($id) {
            SicrediSettings::run("UPDATE sicredi_operacoes SET etapa='Cancelada',codigoPix=NULL,consultadoEm=NOW()
                WHERE tipo='rec' AND idLocal=?",[$id]);
            SicrediSettings::run("UPDATE ofertas_recorrencias SET status='Cancelada',canceladoEm=NOW(),
                proximoVencimento=NULL WHERE idRecorrencia=? AND provedor='Sicredi'",[$id]);
        });
    }

    public static function checkAuthorization(int $id): void
    {
        $op = self::operation($id);
        $cfg = self::validateOwner($op);
        if (!in_array($op['etapa'], ['Aguardando','Ativa'], true)) return;
        $local = RecurringService::find($id);
        if (!$local || !in_array($local['status'],['Aguardando','Ativa'],true) || $local['provedor'] !== 'Sicredi' || $op['remoto'] !== $local['provedorSubscriptionId']) return;
        $api = new SicrediApi('automatico');
        $r = $api->request('GET','v1/rec/'.$op['remoto']);
        if (($r['idRec'] ?? '') !== $op['remoto']) throw new RuntimeException('Recorrência divergente.');
        $status = $r['status'] ?? '';
        if (in_array($status,['CANCELADA','REJEITADA','EXPIRADA','ENCERRADA'],true)) {
            self::stop($id);
            return;
        }
        if (($r['vinculo']['contrato'] ?? '') !== $op['chave'] || ($r['calendario']['periodicidade'] ?? '') !== 'MENSAL'
            || ($r['calendario']['dataInicial'] ?? '') !== $op['vencimento']
            || ($r['calendario']['dataFinal'] ?? null) !== $op['fimAutorizado']
            || ($r['politicaRetentativa'] ?? '') !== 'NAO_PERMITE'
            || SicrediLedger::cents($r['valor']['valorRec'] ?? null) !== SicrediLedger::cents($local['valor'])) {
            throw new RuntimeException('Condições da autorização divergentes.');
        }
        if ($status === 'CRIADA' && $op['etapa'] === 'Aguardando') {
            $qr = trim((string)($r['dadosQR']['pixCopiaECola'] ?? $r['pixCopiaECola'] ?? ''));
            if (!str_starts_with($qr,'000201') || !str_contains(strtolower($qr),'br.gov.bcb.pix') || strlen($qr)>2048) {
                throw new RuntimeException('QR de autorização pendente.');
            }
            SicrediSettings::run("UPDATE sicredi_operacoes SET codigoPix=?,consultadoEm=NOW(),aviso=NULL
                WHERE tipo='rec' AND idLocal=? AND etapa='Aguardando'",[$qr,$id]);
            return;
        }
        if ($status !== 'APROVADA') throw new RuntimeException('Autorização ainda não aprovada.');
        $next = (string)$local['proximoVencimento'];
        if (!$next) return;
        $now = new DateTimeImmutable('today');
        $due = new DateTimeImmutable($next);
        // Uma autorização tardia não gera cobranças retroativas.
        while ($due < $now->modify('+2 days')) $due = $due->modify('+1 month');
        $date = $due->format('Y-m-d');
        if (!empty($r['calendario']['dataFinal']) && $date > $r['calendario']['dataFinal']) {
            if ($now->format('Y-m-d') > $r['calendario']['dataFinal']) self::stop($id);
            else SicrediSettings::run("UPDATE sicredi_operacoes SET consultadoEm=NOW() WHERE tipo='rec' AND idLocal=?",[$id]);
            return;
        }
        SicrediLedger::atomic(static function () use ($id,$date) {
            SicrediSettings::run("UPDATE sicredi_operacoes SET etapa='Ativa',codigoPix=NULL,consultadoEm=NOW(),aviso=NULL
                WHERE tipo='rec' AND idLocal=? AND etapa IN ('Aguardando','Ativa')",[$id]);
            SicrediSettings::run("UPDATE ofertas_recorrencias SET status='Ativa',proximoVencimento=? WHERE idRecorrencia=?
                AND status IN ('Aguardando','Ativa')",[$date,$id]);
        });
        if ($due <= $now->modify('+7 days') && SicrediSettings::enabled('automatico')) {
            self::schedule($api,$cfg,$local,$op,$date);
        }
    }


    private static function schedule(SicrediApi $api, array $cfg, array $local, array $op, string $due): void
    {
        $id = (int)$local['idRecorrencia'];
        $key = $id . '-' . $due;
        $txid = 'OF' . bin2hex(random_bytes(15));
        $payment = SicrediLedger::atomic(static function () use ($id,$key,$txid,$cfg,$local,$due,$op) {
            $row = SicrediSettings::one("SELECT * FROM ofertas_recorrencias WHERE idRecorrencia=? FOR UPDATE",[$id]);
            if (!$row || $row['status']!=='Ativa' || $row['proximoVencimento']!==$due) return 0;
            if (SicrediSettings::one("SELECT idLocal FROM sicredi_operacoes WHERE tipo='pix' AND chave=?",[$key])) return 0;
            $offer = SicrediSettings::one('SELECT * FROM ofertas WHERE idOferta=?',[$row['idOferta']]);
            if (!$offer || !$offer['ativo'] || !$offer['pix_ativo'] || !$offer['recorrencia_ativa']
                || ($offer['status_publicacao'] ?? 'Publicado')!=='Publicado'
                || (!empty($offer['encerrar_em']) && substr($offer['encerrar_em'],0,10)<$due)
                || (!empty($offer['data_fim']) && substr($offer['data_fim'],0,10)<$due)) {
                throw new RuntimeException('Confira a disponibilidade da oferta recorrente.');
            }
            OfferAmount::checkMinimum($offer,(float)$local['valor']);
            $p = PagamentoRepository::createRecurring($id,(int)$local['idOferta'],(int)$local['idDoador'],
                Support::randomCode('REC-'),(float)$local['valor'],'PIX','Sicredi');
            SicrediSettings::run("UPDATE pagamentos SET provedorPaymentId=?,provedorStatus='ENVIANDO',dataVencimento=?,anonimo=? WHERE idPagamento=?",
                [$txid,$due,(int)$op['anonimo'],$p]);
            SicrediSettings::run("INSERT INTO sicredi_operacoes (tipo,chave,idLocal,conta,remoto,txid,etapa,vencimento)
                VALUES ('pix',?,?,?,?,?,'Enviando',?)",[$key,$p,$cfg['account'],$txid,$txid,$due]);
            return $p;
        });
        if (!$payment) return;
        $payload = [
            'idRec'=>$op['remoto'],'calendario'=>['dataDeVencimento'=>$due],
            'valor'=>['original'=>number_format((float)$local['valor'],2,'.','')],
            'ajusteDiaUtil'=>false,
            'recebedor'=>['agencia'=>$cfg['agencia'],'conta'=>$cfg['conta'],'tipoConta'=>'CORRENTE'],
        ];
        try {
            $result = $api->request('PUT','v1/cobr/'.$txid,$payload);
            self::acceptCharge($payment,$result);
        } catch (Throwable) {
            SicrediLedger::issue('pix',$payment,'Verificar cobrança pelo txid. A emissão não será repetida automaticamente.');
        }
    }

    public static function acceptCharge(int $payment, array $r): void
    {
        $op = SicrediSettings::one("SELECT * FROM sicredi_operacoes WHERE tipo='pix' AND idLocal=?",[$payment]);
        self::validateOwner($op);
        $local = PagamentoRepository::byId($payment);
        $id = (int)$local['idRecorrencia'];
        $auth = self::operation($id);
        if ($auth['conta']!==$op['conta'] || $local['provedor']!=='Sicredi' || $local['provedorPaymentId']!==$op['txid']
            || ($r['txid'] ?? '') !== $op['txid'] || ($r['idRec'] ?? '') !== ($auth['remoto'] ?? null)
            || ($r['calendario']['dataDeVencimento'] ?? '') !== $op['vencimento']
            || SicrediLedger::cents($r['valor']['original'] ?? null) !== SicrediLedger::cents($local['valor'])) {
            throw new RuntimeException('Dados da cobrança divergentes.');
        }
        $status = $r['status'] ?? '';
        $fail = in_array($status,['REJEITADA','CANCELADA','EXPIRADA'],true);
        if (!$fail && !in_array($status,['CRIADA','ATIVA','CONCLUIDA'],true)) {
            throw new RuntimeException('Estado da cobrança não reconhecido.');
        }
        $next = (new DateTimeImmutable($op['vencimento']))->modify('+1 month')->format('Y-m-d');
        SicrediLedger::atomic(static function () use ($payment,$fail,$status,$next,$id,$op) {
            SicrediSettings::run("UPDATE pagamentos SET provedorStatus=?,status=?
                WHERE idPagamento=? AND provedor='Sicredi' AND status='Pendente'",
                [$status,$fail?'Cancelado':'Pendente',$payment]);
            SicrediSettings::run("UPDATE sicredi_operacoes SET etapa=?,consultadoEm=NOW(),aviso=?
                WHERE tipo='pix' AND idLocal=? AND etapa IN ('Enviando','Pendente')",
                [$fail?'Encerrada':'Pendente',$fail?'Cobrança encerrada sem liquidação.':null,$payment]);
            SicrediSettings::run("UPDATE ofertas_recorrencias SET proximoVencimento=? WHERE idRecorrencia=?
                AND proximoVencimento=? AND status='Ativa'",[$next,$id,$op['vencimento']]);
        });
        if ($status !== 'CONCLUIDA') return;
        if ($op['vencimento'] > date('Y-m-d')) throw new RuntimeException('Data de liquidação antecipada.');
        $from = (new DateTimeImmutable($op['vencimento']))->modify('-1 day');
        $api = new SicrediApi('automatico');
        $result = $api->request('GET','v2/pix?' . http_build_query([
            'inicio'=>$from->format(DATE_ATOM),'fim'=>$from->modify('+20 days')->getTimestamp() < time()
                ? $from->modify('+20 days')->format(DATE_ATOM) : date(DATE_ATOM),'txid'=>$op['txid']]));
        $entries = $result['pix'] ?? [];
        if (($result['parametros']['paginacao']['quantidadeTotalDeItens'] ?? 1) !== 1)
            throw new RuntimeException('Conferir recebimentos múltiplos.');
        if (count($entries)!==1 || ($entries[0]['txid'] ?? '') !== $op['txid'] || !empty($entries[0]['devolucoes'])
            || !preg_match('/^E[A-Za-z0-9]{31}$/D',$entries[0]['endToEndId'] ?? '')) {
            throw new RuntimeException('Recebimento Pix requer conferência.');
        }
        $pix = $entries[0];
        SicrediLedger::settle($op,$pix['valor'] ?? null,$pix['horario'] ?? '',$pix['endToEndId']);
    }

    public static function sync(): array
    {
        $cfg = SicrediSettings::config('automatico');
        $api = new SicrediApi('automatico');
        $done = $errors = 0;
        foreach (['rec','pix'] as $kind) {
            $st = Database::connection()->prepare("SELECT * FROM sicredi_operacoes
                WHERE tipo=? AND conta=? AND remoto IS NOT NULL AND etapa IN ('Ativa','Aguardando','Pendente','Enviando')
                ORDER BY consultadoEm, idLocal LIMIT 60");
            $st->execute([$kind,$cfg['account']]);
            foreach ($st->fetchAll() as $op) {
                $id = (int)$op['idLocal'];
                try {
                    if ($kind==='rec') self::checkAuthorization($id);
                    else self::acceptCharge($id,$api->request('GET','v1/cobr/'.$op['txid']));
                    ++$done;
                } catch (Throwable) {
                    ++$errors;
                    SicrediLedger::issue($kind,$id,'Conferir situação no Sicredi. A consulta será repetida.');
                }
            }
        }
        return compact('done','errors');
    }
}
