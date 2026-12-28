<?php
declare(strict_types=1);

final class SicrediLedger
{
    public static function cents(mixed $amount): int
    {
        if ((!is_numeric($amount)) || !preg_match('/^(-?)(\d{1,12})(?:\.(\d{1,2}))?$/D', (string)$amount, $m)) {
            throw new RuntimeException('Valor bancário ausente ou inválido.');
        }
        return ($m[1] === '-' ? -1 : 1) * (100 * (int)$m[2] + (int)str_pad($m[3] ?? '', 2, '0'));
    }

    public static function timeOf(string $raw): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[T ]\d\d:\d\d:\d\d(?:\.\d+)?(?:Z|[+-]\d\d:\d\d)?)?$/D', $raw, $m)
            || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            throw new RuntimeException('Data bancária inválida.');
        }
        return (new DateTimeImmutable($raw))->setTimezone(new DateTimeZone(APP_TIMEZONE))->format('Y-m-d H:i:s');
    }

    public static function atomic(callable $call): mixed
    {
        $db = Database::connection();
        $db->beginTransaction();
        try {
            $result = $call();
            $db->commit();
            return $result;
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    public static function issue(string $kind, int $id, string $warning): void
    {
        SicrediSettings::run('UPDATE sicredi_operacoes SET aviso=?,consultadoEm=NOW() WHERE tipo=? AND idLocal=?',
            [mb_substr($warning, 0, 128), $kind, $id]);
    }

    public static function settle(array $op, mixed $value, string $received, ?string $e2e = null): bool
    {
        $id = (int)$op['idLocal'];
        $at = self::timeOf($received);
        $cents = self::cents($value);
        $changed = self::atomic(static function () use ($op,$id,$at,$cents,$e2e) {
            $p = SicrediSettings::one('SELECT * FROM pagamentos WHERE idPagamento=? FOR UPDATE', [$id]);
            if (!$p || $p['provedor'] !== 'Sicredi' || $p['status'] === 'Pago') return false;
            if ($cents <= 0 || $cents !== self::cents($p['valor']) || $p['provedorPaymentId'] !== $op['remoto']
                || $p['formaPagamento'] !== ($op['tipo'] === 'bol' ? 'Boleto' : 'PIX')
                || !in_array($p['status'], ['Pendente','Vencido'], true)
                || ($op['tipo']==='pix' && substr($at,0,10)<$op['vencimento'])
                || substr($at, 0, 10) > date('Y-m-d') || substr($at,0,10) < substr($p['criadoEm'],0,10)) {
                self::issue($op['tipo'], $id, 'Valor, data ou estado divergente. Conferir manualmente.');
                return false;
            }
            if (SicrediSettings::run("UPDATE sicredi_operacoes SET etapa='Pago',e2e=?,aviso=NULL,consultadoEm=NOW()
                 WHERE idLocal=? AND tipo=? AND remoto=? AND conta=? AND etapa IN ('Pendente','Enviando')",
                [$e2e,$id,$op['tipo'],$op['remoto'],$op['conta']]) !== 1) return false;
            SicrediSettings::run("UPDATE pagamentos SET status='Pago',provedorStatus='LIQUIDADO',
                dataPagamento=?,erro=NULL WHERE idPagamento=?", [$at,$id]);
            AuditLog::record('sicredi_recebido','pagamentos',$id,'Liquidação confirmada pela API Sicredi.');
            return true;
        });
        if ($changed) {
            try { NotificationService::paymentApproved($id); }
            catch (Throwable) { self::issue($op['tipo'], $id, 'Liquidação registrada. Conferir envio do comprovante.'); }
        }
        return $changed;
    }
}
