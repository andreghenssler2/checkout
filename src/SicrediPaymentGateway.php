<?php
declare(strict_types=1);

/** Apenas o boleto híbrido usa o seletor comum. O Pix Automático exige autorização própria. */
final class SicrediPaymentGateway implements PaymentGatewayInterface
{
    private array $payer = [];
    private array $last = [];

    public function key(): string { return 'Sicredi'; }
    public function label(): string { return 'Sicredi'; }
    public function supports(string $method): bool { return $method === 'Boleto'; }

    public function assertReady(string $method): void
    {
        if (!$this->supports($method) || !SicrediSettings::enabled('boleto')) {
            throw new RuntimeException('Boleto Sicredi indisponível.');
        }
    }

    public function preparePayer(array $payer): array
    {
        $address = $payer['endereco'] ?? [];
        $cpf = Support::cpfDigits((string)$payer['cpf']);
        $zip = preg_replace('/\D/', '', (string)($address['cep'] ?? ''));
        $state = strtoupper(trim((string)($address['estado'] ?? '')));
        foreach (['cidade','logradouro','numero','bairro'] as $k) {
            if (trim((string)($address[$k] ?? '')) === '') throw new RuntimeException('Complete o endereço do boleto.');
        }
        if (strlen($zip) !== 8 || !preg_match('/^[A-Z]{2}$/D', $state) || !Support::validCpf($cpf)) {
            throw new RuntimeException('Confira CPF, CEP e UF do boleto.');
        }
        $this->payer = [
            'tipoPessoa'=>'PESSOA_FISICA','documento'=>$cpf,'nome'=>mb_substr(trim($payer['nome']), 0, 40),
            'endereco'=>mb_substr(trim($address['logradouro']) . ', ' . $address['numero'] . ' ' .
                ($address['complemento'] ?? '') . ' ' . $address['bairro'], 0, 40),
            'cidade'=>mb_substr(trim($address['cidade']),0,25),'uf'=>$state,'cep'=>$zip,
        ];
        // Não há cadastro de cliente na API de boleto.
        return ['id'=>'local-' . hash_hmac('sha256', $cpf, APP_KEY)];
    }

    public function createBoleto(string $customerId, float $value, string $description, string $reference,
        DateTimeImmutable $dueDate): array
    {
        $this->assertReady('Boleto');
        $v = SicrediSettings::config('boleto');
        $p = SicrediSettings::one("SELECT idPagamento,valor FROM pagamentos
            WHERE codigo=? AND provedor='Sicredi' AND formaPagamento='Boleto' AND status='Pendente'", [$reference]);
        if (!$p || !$this->payer || SicrediLedger::cents($p['valor']) !== SicrediLedger::cents($value)) {
            throw new RuntimeException('Confira os dados da oferta.');
        }
        $id = (int)$p['idPagamento'];
        $ourRef = 'O' . strtoupper(base_convert((string)$id, 10, 36));
        if (strlen($ourRef)>10) throw new RuntimeException('Referência inválida.');
        $date = $dueDate->format('Y-m-d');
        $data = ['codigoBeneficiario'=>$v['beneficiario'],'dataVencimento'=>$date,
            'especieDocumento'=>$v['especie_documento'],'pagador'=>$this->payer,'tipoCobranca'=>'HIBRIDO',
            'seuNumero'=>$ourRef,'idTituloEmpresa'=>substr(hash('sha256',$reference),0,25),
            'valor'=>round($value,2),'validadeAposVencimento'=>0];
        // A referência local fica reservada antes do POST, que não é repetido automaticamente.
        SicrediSettings::run("INSERT INTO sicredi_operacoes (tipo,chave,idLocal,conta,etapa,vencimento)
            VALUES ('bol',?,?,?,'Enviando',?)", [$ourRef,$id,$v['account'],$date]);
        try {
            $r = (new SicrediApi('boleto'))->request('POST','v1/boletos',$data);
            $line = (string)($r['linhaDigitavel'] ?? '');
            $remote = (string)($r['nossoNumero'] ?? '');
            $qr = trim((string)($r['qrCode'] ?? ''));
            $txid = (string)($r['txid'] ?? $r['txId'] ?? '');
            if (!preg_match('/^\d{9}$/D', $remote) || !preg_match('/^748\d{44}$/D',$line)
                || (isset($r['cooperativa']) && $r['cooperativa'] !== $v['cooperativa'])
                || (isset($r['posto']) && $r['posto'] !== $v['posto'])) {
                throw new RuntimeException('Retorno do boleto inválido.');
            }
            if (!preg_match('/^[a-zA-Z0-9]{26,35}$/D',$txid) || !str_starts_with($qr,'000201')
                || !str_contains(strtolower($qr),'br.gov.bcb.pix') || strlen($qr)>2048) {
                $qr = $txid = null;
            }
            $this->last = ['id'=>$remote,'linha'=>$line,'pix'=>$qr,'vencimento'=>$date,'txid'=>$txid,
                'codigo'=>$reference,'local'=>$id];
            return $this->last;
        } catch (Throwable $e) {
            SicrediLedger::issue('bol',$id,'Emissão sem confirmação. Verificar no banco antes de qualquer reenvio.');
            throw new RuntimeException('Emissão não confirmada. Consulte a secretaria antes de tentar novamente.');
        }
    }

    public static function persist(int $id, array $r): void
    {
        if ($id !== $r['local']) throw new RuntimeException('Referência da cobrança inválida.');
        SicrediLedger::atomic(static function () use ($id,$r) {
            $n = SicrediSettings::run("UPDATE sicredi_operacoes SET remoto=?,txid=?,etapa='Pendente',aviso=?
                WHERE tipo='bol' AND idLocal=? AND etapa='Enviando'", [$r['id'],$r['txid'],
                $r['pix'] ? null : 'Banco não retornou Pix válido. Verificar o convênio híbrido.',$id]);
            $pdf = APP_URL . '/sicredi-boleto.php?codigo=' . rawurlencode($r['codigo']);
            $n += SicrediSettings::run("UPDATE pagamentos SET provedorPaymentId=?,provedorStatus='EM CARTEIRA',
                boletoLinhaDigitavel=?,pixCopiaCola=?,dataVencimento=?,bankSlipUrl=?
                WHERE idPagamento=? AND codigo=? AND provedor='Sicredi' AND status='Pendente'",
                [$r['id'],$r['linha'],$r['pix'],$r['vencimento'],$pdf,$id,$r['codigo']]);
            if ($n !== 2) throw new RuntimeException('Confira o registro da cobrança com a secretaria.');
        });
    }

    public function boletoData(string $paymentId): array
    {
        return ($this->last['id'] ?? null) === $paymentId ? ['identificationField'=>$this->last['linha']] : [];
    }

    public function getPayment(string $paymentId): array
    {
        if (!preg_match('/^\d{9}$/D',$paymentId)) throw new RuntimeException('Identificador de boleto inválido.');
        $cfg = SicrediSettings::config('boleto');
        return (new SicrediApi('boleto'))->request('GET','v1/boletos?' . http_build_query([
            'codigoBeneficiario'=>$cfg['beneficiario'],'nossoNumero'=>$paymentId]));
    }

    public static function syncDay(DateTimeImmutable $day): int
    {
        $v = SicrediSettings::config('boleto');
        $api = new SicrediApi('boleto');
        $count = 0;
        for ($page=0; $page<50; ++$page) {
            $r = $api->request('GET','v1/boletos/liquidados/dia?' . http_build_query([
                'codigoBeneficiario'=>$v['beneficiario'],'dia'=>$day->format('d/m/Y'),'pagina'=>$page]));
            if (!is_array($r['items'] ?? null)) throw new RuntimeException('Confira o retorno de liquidações.');
            foreach ($r['items'] as $b) {
                if (($b['codigoBeneficiario'] ?? '') !== $v['beneficiario'] || ($b['cooperativa'] ?? '') !== $v['cooperativa']
                    || (isset($b['posto']) && $b['posto']!==$v['posto'])) continue;
                $op = SicrediSettings::one("SELECT * FROM sicredi_operacoes WHERE tipo='bol'
                    AND conta=? AND remoto=? AND chave=? AND etapa='Pendente'",
                    [$v['account'],$b['nossoNumero'] ?? '',$b['seuNumero'] ?? '']);
                if (!$op) continue;
                try {
                    if (SicrediLedger::cents($b['valor']) !== SicrediLedger::cents($b['valorLiquidado'])) {
                        throw new RuntimeException('Liquidação divergente.');
                    }
                    $count += (int)SicrediLedger::settle($op,$b['valorLiquidado'],$b['dataPagamento'] ?? '');
                } catch (Throwable) {
                    SicrediLedger::issue('bol',(int)$op['idLocal'],'Conferir valor e data da liquidação.');
                }
            }
            if (!isset($r['hasNext']) || !is_bool($r['hasNext'])) throw new RuntimeException('Confira a paginação dos boletos.');
            if (!$r['hasNext']) return $count;
        }
        throw new RuntimeException('Limite de páginas da consulta de boletos atingido.');
    }

    public function createPix(string $customerId,float $value,string $description,string $reference): array
    { throw new LogicException('Pix avulso não configurado no Sicredi.'); }
    public function pixQrCode(string $paymentId): array
    { throw new LogicException('Pix avulso não configurado no Sicredi.'); }
    public function createCreditCard(string $customerId,float $value,string $description,string $reference,array $card,array $holder): array
    { throw new LogicException('Cartões do Sicredi não habilitados.'); }
}
