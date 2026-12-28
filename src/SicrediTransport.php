<?php
declare(strict_types=1);

final class SicrediTransport
{
    public static function send(array $cfg, string $verb, string $url, array $headers, ?string $body, bool $pdf): array|string
    {
        $ch = curl_init(SicrediSettings::url($url));
        $limit = $pdf ? 8388608 : 4194304;
        $raw = '';
        $options = [
            CURLOPT_CUSTOMREQUEST => $verb,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_SSLVERSION => CURL_SSLVERSION_TLSv1_2,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_TIMEOUT => 22,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_USERAGENT => 'Checkout-IECLB/2.4',
            CURLOPT_WRITEFUNCTION => static function ($ch, string $part) use (&$raw, $limit): int {
                if (strlen($part) + strlen($raw) > $limit) return 0;
                $raw .= $part;
                return strlen($part);
            },
        ];
        if ($body !== null) $options[CURLOPT_POSTFIELDS] = $body;
        if (isset($cfg['certificado'])) {
            $options[CURLOPT_SSLCERT] = $cfg['certificado'];
            $options[CURLOPT_SSLKEY] = $cfg['chave'];
            $options[CURLOPT_KEYPASSWD] = $cfg['senha'] ?? '';
        }
        if (!$ch || !curl_setopt_array($ch, $options) || !curl_exec($ch)) {
            throw new RuntimeException('Sem confirmação do Sicredi. Consulte a operação antes de repetir.');
        }
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if ($http < 200 || $http > 299) {
            throw new RuntimeException('Sicredi retornou HTTP ' . $http . '.', $http);
        }
        if ($pdf) {
            if (!str_starts_with($raw, '%PDF-')) throw new RuntimeException('Documento indisponível.');
            return $raw;
        }
        if ($http === 204) return [];
        $result = json_decode($raw, true, 64, JSON_BIGINT_AS_STRING);
        if (!is_array($result)) throw new RuntimeException('Resposta inesperada do Sicredi.');
        return $result;
    }
}
