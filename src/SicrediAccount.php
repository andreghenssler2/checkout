<?php
declare(strict_types=1);

/** Consultas GET. Cada caminho JSON vem da versão liberada para a conta. */
final class SicrediAccount
{
    private static function field(array $data, string $path): mixed
    {
        if ($path === '') return null;
        if ($path === '$') return $data;
        $v = $data;
        foreach (explode('.', $path) as $k) {
            if (!is_array($v) || !array_key_exists($k, $v)) return null;
            $v = $v[$k];
        }
        return $v;
    }

    public static function balance(): int
    {
        $c = SicrediSettings::config('saldo');
        $r = (new SicrediApi('saldo'))->request('GET', $c['url']);
        return SicrediLedger::cents(self::field($r,$c['campos']['disponivel']));
    }

    public static function date(string $input, string $format='Y-m-d'): DateTimeImmutable
    {
        if (!in_array($format,['Y-m-d','d/m/Y','dmY','Ymd','d-m-Y'],true)) throw new RuntimeException('Formato de data inválido.');
        $date = DateTimeImmutable::createFromFormat('!'.$format,$input);
        if (!$date || $date->format($format)!==$input) throw new RuntimeException('Data inválida.');
        return $date;
    }

    public static function statement(string $from, string $to): array
    {
        $a = self::date($from);
        $b = self::date($to);
        if ($a>$b || $b>new DateTimeImmutable('today') || $a->diff($b)->days>30) {
            throw new RuntimeException('Escolha até 31 dias, sem datas futuras.');
        }
        $c = SicrediSettings::config('extrato');
        $api = new SicrediApi('extrato');
        $fields = $c['campos'];
        $fmt = $c['formato_data'] ?? 'Y-m-d';
        $paged = str_contains($c['url'],'{pagina}');
        if ($paged !== !empty($fields['mais'])) throw new RuntimeException('Confira a paginação do extrato.');
        $entries = [];
        for ($page=0;$page<50;$page++) {
            $url = strtr($c['url'],['{inicio}'=>rawurlencode($a->format($fmt)), '{fim}'=>rawurlencode($b->format($fmt)),
                '{pagina}'=>(string)($page+(int)($c['pagina_inicial'] ?? 0))]);
            $r = $api->request('GET',$url);
            $items = self::field($r,$fields['lista']);
            if (!is_array($items) || !array_is_list($items)) throw new RuntimeException('Lista do extrato inválida.');
            foreach ($items as $item) {
                $row = [];
                foreach (['id','data','natureza','valor','descricao','txid','e2e','nosso_numero'] as $name) {
                    $val = self::field($item,$fields[$name] ?? '');
                    if (!is_scalar($val) && $val!==null) throw new RuntimeException('Campo do extrato inválido.');
                    $row[$name] = trim((string)$val);
                }
                $key = hash('sha256',$c['account']."\0".$row['id']);
                if ($row['id']==='' || $row['natureza']==='' || isset($entries[$key])) throw new RuntimeException('Movimento sem identificação única.');
                $date = self::date($row['data'],$c['formato_retorno'] ?? $fmt);
                if ($date<$a || $date>$b) throw new RuntimeException('Movimento fora do período.');
                $row['data']=$date->format('Y-m-d');
                $row['centavos']=SicrediLedger::cents($row['valor']);
                $row['credito']=$row['natureza']===$c['valor_credito'];
                $row['descricao']=mb_substr($row['descricao'],0,180);
                $entries[$key]=$row;
            }
            if (!$paged) return $entries;
            $more = self::field($r,$fields['mais']);
            if (!is_bool($more)) throw new RuntimeException('Indicador de próxima página inválido.');
            if (!$more) return $entries;
        }
        throw new RuntimeException('Reduza o período do extrato.');
    }

    /** Nunca dá baixa por valor ou pelo histórico textual do extrato. */
    public static function reconcile(string $from,string $to): array
    {
        $rows = self::statement($from,$to);
        $found = $review = 0;
        $seen = [];
        $choices = [];
        foreach ($rows as $hash=>$r) {
            if (!$r['credito'] || $r['centavos']<=0) continue;
            $params = $conditions = [];
            foreach (['txid'=>'txid','e2e'=>'e2e','nosso_numero'=>'remoto'] as $field=>$column) {
                if ($r[$field]==='') continue;
                $conditions[] = $field==='nosso_numero' ? "(tipo='bol' AND remoto=?)" : "$column=?";
                $params[] = $r[$field];
            }
            if (!$conditions) { ++$review; continue; }
            $st = Database::connection()->prepare("SELECT * FROM sicredi_operacoes WHERE tipo IN ('pix','bol') AND ("
                .implode(' OR ',$conditions).') LIMIT 2');
            $st->execute($params);
            $matches = $st->fetchAll(PDO::FETCH_ASSOC);
            if (count($matches)!==1) { ++$review; continue; }
            $op = $matches[0];
            $id=(int)$op['idLocal'];
            $seen[$id]=($seen[$id] ?? 0)+1;
            if ($op['etapa']!=='Pago' || ($r['txid']!=='' && $op['txid']!==$r['txid'])
                || ($r['e2e']!=='' && $op['e2e']!==$r['e2e'])
                || ($r['nosso_numero']!=='' && ($op['tipo']!=='bol' || $op['remoto']!==$r['nosso_numero']))) {
                ++$review;
                continue;
            }
            $choices[$hash]=$op;
        }
        foreach ($choices as $hash=>$op) {
            $id=(int)$op['idLocal'];
            $r=$rows[$hash];
            if ($seen[$id]!==1) { ++$review; continue; }
            try { $account = SicrediSettings::config($op['tipo']==='bol'?'boleto':'automatico')['account']; }
            catch (Throwable) { ++$review; continue; }
            if ($account!==$op['conta']) { ++$review; continue; }
            $result = SicrediLedger::atomic(static function () use ($id,$op,$r,$hash) {
                $p = SicrediSettings::one('SELECT * FROM pagamentos WHERE idPagamento=? FOR UPDATE',[$id]);
                if (!$p || $p['provedor']!=='Sicredi' || $p['provedorPaymentId']!==$op['remoto'] ||
                    $p['status']!=='Pago' || empty($p['dataPagamento'])) return -1;
                $date = self::date(substr($p['dataPagamento'],0,10));
                $expected = $p['valorLiquido']!==null ? SicrediLedger::cents($p['valorLiquido'])
                    : SicrediLedger::cents($p['valor']) - SicrediLedger::cents($p['taxa'] ?? 0);
                if ($expected!==$r['centavos'] || $date->format('Y-m-d')>$r['data']
                    || $date->modify('+10 days')->format('Y-m-d')<$r['data']) return -1;
                if (SicrediSettings::one('SELECT movimento FROM sicredi_creditos WHERE movimento=? OR idPagamento=?',[$hash,$id])
                    || SicrediSettings::one('SELECT status FROM conciliacoes_financeiras WHERE idPagamento=? FOR UPDATE',[$id])) return 0;
                SicrediSettings::run('INSERT INTO sicredi_creditos (movimento,idPagamento) VALUES (?,?)',[$hash,$id]);
                SicrediSettings::run("INSERT INTO conciliacoes_financeiras
                    (idPagamento,idAdministrador,valorEsperado,valorCreditado,diferenca,status,observacao,conferidoEm)
                    VALUES (?,NULL,?,?,0,'Conferido','Sicredi · crédito identificado automaticamente',NOW())",
                    [$id,$expected/100,$expected/100]);
                AuditLog::record('sicredi_conciliado','pagamentos',$id,'Crédito bancário conferido pelo identificador e valor.');
                return 1;
            });
            if ($result>0) ++$found;
            if ($result<0) ++$review;
        }
        return compact('found','review');
    }
}
