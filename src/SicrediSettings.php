<?php
declare(strict_types=1);

final class SicrediSettings
{
    public const LABELS = [
        'automatico' => 'Pix Automático',
        'boleto' => 'Boleto híbrido com Pix',
        'saldo' => 'Saldo disponível',
        'extrato' => 'Extrato e conciliação',
    ];
    private static ?array $file = null;

    public static function one(string $sql, array $args = []): array
    {
        $st = Database::connection()->prepare($sql);
        $st->execute($args);
        return $st->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    public static function run(string $sql, array $args = []): int
    {
        $st = Database::connection()->prepare($sql);
        $st->execute($args);
        return $st->rowCount();
    }

    public static function installed(): bool
    {
        try {
            return (int)(self::one('SELECT COUNT(*) AS n FROM sicredi_modulos')['n'] ?? 0) === 4
                && self::one('SELECT tipo FROM sicredi_operacoes LIMIT 0') === []
                && self::one('SELECT movimento FROM sicredi_creditos LIMIT 0') === [];
        } catch (Throwable) {
            return false;
        }
    }

    private static function privateFile(string $name): string
    {
        $path = $name !== '' ? @realpath($name) : false;
        $roots = [dirname(__DIR__), $_SERVER['DOCUMENT_ROOT'] ?? ''];
        foreach ($roots as $root) {
            if ($root !== '' && $path && str_starts_with($path, rtrim((string)realpath($root), '/\\') . DIRECTORY_SEPARATOR)) {
                throw new RuntimeException('Guarde o arquivo privado fora da pasta pública.');
            }
        }
        if (!$path || !is_file($path) || !is_readable($path)) {
            throw new RuntimeException('Arquivo privado ausente ou sem permissão de leitura.');
        }
        return $path;
    }

    public static function data(): array
    {
        if (self::$file !== null) return self::$file;
        $name = getenv('SICREDI_CONFIG') ?: dirname(__DIR__, 2) . '/sicredi-checkout.json';
        $json = @file_get_contents(self::privateFile($name), false, null, 0, 65537);
        $data = $json && strlen($json) <= 65536 ? json_decode($json, true, 15) : null;
        if (!is_array($data) || !in_array($data['ambiente'] ?? '', ['homologacao','producao'], true)) {
            throw new RuntimeException('Confira o arquivo JSON e o ambiente do Sicredi.');
        }
        return self::$file = $data;
    }

    public static function receiverNotice(): string
    {
        try {
            $notice = self::data()['aviso_recebedor'] ?? '';
            return is_string($notice) ? mb_substr(trim($notice),0,600) : '';
        } catch (Throwable) {
            return '';
        }
    }

    public static function url(string $url): string
    {
        if (!preg_match('~^https://(?:[a-z0-9-]+\.)+sicredi\.com\.br/[^\s\\\\#]*$~Di', $url)
            || preg_match('/[\x00-\x1F\x7F]/', $url)) {
            throw new RuntimeException('Informe o endereço HTTPS oficial do Sicredi.');
        }
        return $url;
    }

    public static function config(string $service): array
    {
        $data = self::data();
        $v = $data[$service] ?? null;
        if (!isset(self::LABELS[$service]) || !is_array($v)) {
            throw new RuntimeException('Serviço sem configuração.');
        }
        if (!defined('APP_KEY') || strlen((string)APP_KEY) < 32 || !function_exists('curl_init')
            || !function_exists('openssl_encrypt')) {
            throw new RuntimeException('Confira a APP_KEY, o cURL e o OpenSSL.');
        }
        $v['live'] = $data['ambiente'] === 'producao';
        // O domínio público só aceita serviços de produção. A homologação completa
        // requer uma instalação local identificada pelo nome de seu banco de testes.
        $local = in_array(strtolower((string)parse_url(APP_URL,PHP_URL_HOST)),['localhost','127.0.0.1','[::1]'],true);
        $localDb = trim((string)($data['banco_teste_local'] ?? ''));
        $testing = !$v['live'] && $local && $localDb!=='' && ($data['liberar_producao'] ?? false)===false
            && (self::one('SELECT DATABASE() AS nome')['nome'] ?? null)===$localDb;
        $v['allowed'] = $testing || ($v['live'] && !$local && ($data['liberar_producao'] ?? false) === true);
        $keys = match ($service) {
            'boleto' => ['cooperativa','posto','beneficiario','api_key','codigo_acesso','especie_documento'],
            'automatico' => ['cliente','segredo','certificado','chave','agencia','conta','escopo'],
            default => ['cliente','segredo','certificado','chave','url_token','url','escopo'],
        };
        foreach ($keys as $key) {
            if (!is_string($v[$key] ?? null) || trim($v[$key]) === '' || preg_match('/[\r\n\0]/', $v[$key])) {
                throw new RuntimeException('Preencha o campo ' . $key . ' no arquivo privado.');
            }
        }
        if ($service === 'boleto') {
            if (!preg_match('/^\d{4}$/D', $v['cooperativa']) || !preg_match('/^\d{2}$/D', $v['posto'])
                || !preg_match('/^\d{5}$/D', $v['beneficiario']) || !preg_match('/^[A-Z_0-9]+$/D', $v['especie_documento'])) {
                throw new RuntimeException('Confira a cooperativa, o posto, o beneficiário e a espécie do documento.');
            }
            $v['base'] = 'https://api-parceiro.sicredi.com.br' . ($v['live'] ? '' : '/sb');
            $v['url_token'] = $v['base'] . '/auth/openapi/token';
            $account = [$v['cooperativa'],$v['posto'],$v['beneficiario']];
        } else {
            if ($service === 'automatico') {
                if (!preg_match('/^\d{1,4}$/D', $v['agencia']) || !preg_match('/^\d{1,20}$/D', $v['conta'])) {
                    throw new RuntimeException('Confira a agência e a conta do recebedor.');
                }
                $v['base'] = $v['live'] ? 'https://api-pix.sicredi.com.br' : rtrim($v['base_homologacao'] ?? '', '/');
                if (!$v['live'] && ($v['base']==='https://api-pix.sicredi.com.br'
                    || !preg_match('~^https://[a-z0-9-]+\.sicredi\.com\.br$~D', $v['base']))) {
                    throw new RuntimeException('Solicite a URL de homologação da API Pix à cooperativa.');
                }
                $v['url_token'] = $v['base'] . '/oauth/token';
                $account = [$v['agencia'],$v['conta'],$v['convenio'] ?? ''];
            } else {
                self::url($v['url']);
                foreach (($service === 'saldo' ? ['disponivel'] : ['lista','id','data','valor','natureza']) as $field) {
                    if (empty($v['campos'][$field])) throw new RuntimeException('Confira o mapeamento de ' . $field . '.');
                }
                if ($service === 'extrato' && (trim((string)($v['valor_credito'] ?? ''))==='' || !str_contains($v['url'], '{inicio}')
                    || !str_contains($v['url'], '{fim}'))) {
                    throw new RuntimeException('Informe o indicador de crédito e os parâmetros de início e fim.');
                }
                if ($service === 'extrato') {
                    if (($v['campos']['txid'] ?? '')==='' && ($v['campos']['e2e'] ?? '')==='' && ($v['campos']['nosso_numero'] ?? '')==='') {
                        $v['sem_referencias']=true;
                    }
                    if (str_contains($v['url'],'{pagina}') !== !empty($v['campos']['mais'])) {
                        throw new RuntimeException('Confira o campo de próxima página do extrato.');
                    }
                }
                $account = [$v['url'],$v['cliente']];
            }
            self::url($v['url_token']);
            $v['certificado'] = self::privateFile($v['certificado']);
            $v['chave'] = self::privateFile($v['chave']);
            $pem = @file_get_contents($v['certificado']);
            $key = @openssl_pkey_get_private((string)@file_get_contents($v['chave']), $v['senha'] ?? '');
            $cert = $pem ? @openssl_x509_read($pem) : false;
            $info = $cert ? openssl_x509_parse($cert) : false;
            if (!$cert || !$key || !@openssl_x509_check_private_key($cert, $key)
                || ($info['validTo_time_t'] ?? 0) <= time() || ($info['validFrom_time_t'] ?? PHP_INT_MAX) > time()) {
                throw new RuntimeException('Certificado vencido, incompatível com a chave ou inválido.');
            }
            $v['cert_id'] = openssl_x509_fingerprint($cert, 'sha256');
        }
        $v['account'] = hash('sha256', json_encode([$data['ambiente'],$account], JSON_THROW_ON_ERROR));
        $v['signature'] = hash_hmac('sha256', json_encode([$service,$v], JSON_THROW_ON_ERROR), APP_KEY);
        return $v;
    }

    public static function enabled(string $service): bool
    {
        try {
            $cfg = self::config($service);
            if (!$cfg['allowed']) return false;
            $row = self::one('SELECT * FROM sicredi_modulos WHERE servico=?', [$service]);
            return !empty($row['ativo']) && !empty($row['autenticadoEm']) && hash_equals($row['configuracao'], $cfg['signature']);
        } catch (Throwable) {
            return false;
        }
    }

    public static function activate(string $service, bool $enabled): void
    {
        if (!isset(self::LABELS[$service])) throw new RuntimeException('Serviço inválido.');
        if (!$enabled) {
            if ($service === 'boleto' && PaymentGatewaySettings::providerFor('Boleto') === 'Sicredi') {
                throw new RuntimeException('Escolha outro provedor de boleto antes de desativar o Sicredi.');
            }
            self::run('UPDATE sicredi_modulos SET ativo=0 WHERE servico=?', [$service]);
            return;
        }
        $v = self::config($service);
        if (!$v['allowed'] || !self::installed()) throw new RuntimeException('Ambiente ainda não liberado.');
        $count = self::run('UPDATE sicredi_modulos SET ativo=1 WHERE servico=? AND configuracao=? AND autenticadoEm IS NOT NULL',
            [$service, $v['signature']]);
        if (!$count && !self::enabled($service)) throw new RuntimeException('Teste a conexão com esta configuração antes de ativar.');
    }
}
