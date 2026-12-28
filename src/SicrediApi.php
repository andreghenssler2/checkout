<?php
declare(strict_types=1);

final class SicrediApi
{
    private array $cfg;

    public function __construct(private string $service)
    {
        $this->cfg = SicrediSettings::config($service);
    }

    public function test(): void
    {
        $this->token(true);
    }

    private function authenticate(?string $refresh): array
    {
        $v = $this->cfg;
        $headers = ['Content-Type: application/x-www-form-urlencoded','Accept: application/json'];
        if ($this->service === 'boleto') {
            $headers[] = 'context: COBRANCA';
            $headers[] = 'x-api-key: ' . $v['api_key'];
            $fields = $refresh
                ? ['grant_type'=>'refresh_token','refresh_token'=>$refresh]
                : ['grant_type'=>'password','username'=>$v['beneficiario'] . $v['cooperativa'],
                    'password'=>$v['codigo_acesso'],'scope'=>'cobranca'];
        } else {
            $headers[] = 'Authorization: Basic ' . base64_encode($v['cliente'] . ':' . $v['segredo']);
            $fields = ['grant_type'=>'client_credentials','scope'=>$v['escopo']];
        }
        try {
            $data = SicrediTransport::send($v, 'POST', $v['url_token'], $headers, http_build_query($fields), false);
        } catch (RuntimeException $e) {
            if ($refresh && in_array($e->getCode(), [400,401], true)) return $this->authenticate(null);
            throw $e;
        }
        if (!is_string($data['access_token'] ?? null) || !preg_match('/^[!-~]+$/D', $data['access_token'])) {
            throw new RuntimeException('O Sicredi não retornou um token válido.');
        }
        return [
            'token' => $data['access_token'], 'expires' => time() + (int)($data['expires_in'] ?? 0),
            'refresh' => $data['refresh_token'] ?? '', 'renew' => time() + (int)($data['refresh_expires_in'] ?? 0),
        ];
    }

    private function token(bool $test = false): string
    {
        $db = Database::connection();
        if ($db->inTransaction()) throw new RuntimeException('Conclua a transação local antes de consultar o banco.');
        $db->beginTransaction();
        try {
            $row = SicrediSettings::one('SELECT * FROM sicredi_modulos WHERE servico=? FOR UPDATE', [$this->service]);
            if (!$row) throw new RuntimeException('Importe a migração do Sicredi.');
            $same = hash_equals($row['configuracao'], $this->cfg['signature']);
            if (!$test && (!$same || !$this->cfg['allowed'] || !$row['autenticadoEm'])) {
                throw new RuntimeException('Teste e libere a configuração deste ambiente.');
            }
            $cached = $same ? json_decode(Crypto::decrypt($row['tokens']), true) : [];
            if (!$test && ($cached['expires'] ?? 0) > time() + 35 && !empty($cached['token'])) {
                $db->commit();
                return $cached['token'];
            }
            $tokens = $this->authenticate(!$test && ($cached['renew'] ?? 0) > time()+35 ? ($cached['refresh'] ?? null) : null);
            SicrediSettings::run('UPDATE sicredi_modulos SET tokens=?,configuracao=?,ativo=?,autenticadoEm=NOW() WHERE servico=?',
                [Crypto::encrypt(json_encode($tokens, JSON_THROW_ON_ERROR)), $this->cfg['signature'],
                    $same ? (int)$row['ativo'] : 0, $this->service]);
            $db->commit();
            return $tokens['token'];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }

    public function request(string $verb, string $path, ?array $data = null, bool $pdf = false): array|string
    {
        $v = $this->cfg;
        if (in_array($verb, ['POST','PUT'],true) && !SicrediSettings::enabled($this->service)) {
            throw new RuntimeException('Novas cobranças desativadas.');
        }
        $headers = ['Accept: ' . ($pdf ? 'application/octet-stream, application/pdf' : 'application/json')];
        if ($this->service === 'boleto') {
            $url = $v['base'] . '/cobranca/boleto/' . $path;
            $headers[] = 'x-api-key: ' . $v['api_key'];
            $headers[] = 'cooperativa: ' . $v['cooperativa'];
            $headers[] = 'posto: ' . $v['posto'];
        } elseif ($this->service === 'automatico') {
            $url = $v['base'] . '/api/' . $path;
        } else {
            if ($verb !== 'GET' || !SicrediSettings::enabled($this->service)) throw new RuntimeException('Consulta desativada.');
            $url = SicrediSettings::url($path);
            if (parse_url($url, PHP_URL_HOST) !== parse_url($v['url'], PHP_URL_HOST)) throw new RuntimeException('Destino inválido.');
            foreach (($v['cabecalhos'] ?? []) as $key => $value) {
                if (!preg_match('/^[a-zA-Z0-9-]+$/D', $key) || preg_match('/[\r\n\0]/', $value)
                    || in_array(strtolower($key), ['host','authorization','content-length','transfer-encoding'], true)) {
                    throw new RuntimeException('Cabeçalho de consulta inválido.');
                }
                $headers[] = $key . ': ' . $value;
            }
        }
        if ($data !== null) $headers[] = 'Content-Type: application/json';
        $headers[] = 'Authorization: Bearer ' . $this->token();
        try {
            return SicrediTransport::send($v, $verb, $url, $headers,
                $data === null ? null : json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), $pdf);
        } catch (RuntimeException $e) {
            if ($e->getCode() === 401) {
                SicrediSettings::run('UPDATE sicredi_modulos SET tokens=NULL WHERE servico=? AND configuracao=?',
                    [$this->service,$v['signature']]);
            }
            throw $e;
        }
    }
}
