<?php

declare(strict_types=1);

final class EmailTemplateService
{
    public static function definitions(): array
    {
        return [
            'Criacao' => [
                'nome' => 'Pagamento criado (legado)',
                'assunto' => 'Recebemos sua solicitação - {titulo}',
            ],
            'CriacaoPIX' => [
                'nome' => 'Pagamento criado — PIX',
                'assunto' => 'Seu PIX foi gerado - {titulo}',
            ],
            'CriacaoBoleto' => [
                'nome' => 'Pagamento criado — Boleto',
                'assunto' => 'Seu boleto foi gerado - {titulo}',
            ],
            'CriacaoCartao' => [
                'nome' => 'Pagamento criado — Cartão',
                'assunto' => 'Recebemos seu pagamento por cartão - {titulo}',
            ],
            'Aprovado' => [
                'nome' => 'Pagamento aprovado / comprovante',
                'assunto' => 'Pagamento aprovado - {titulo}',
            ],
            'PalpiteGanhador' => [
                'nome' => 'Ganhador de Palpite',
                'assunto' => 'Você acertou o palpite - {titulo}',
            ],
            'Estorno' => [
                'nome' => 'Estorno solicitado',
                'assunto' => 'Estorno solicitado - {titulo}',
            ],
            'LembretePendente' => [
                'nome' => 'Lembrete de pagamento pendente',
                'assunto' => 'Lembrete de pagamento - {titulo}',
            ],
            'LembreteBoleto' => [
                'nome' => 'Lembrete de vencimento do boleto',
                'assunto' => 'Seu boleto vence em breve - {titulo}',
            ],
        ];
    }

    public static function all(): array
    {
        self::ensureRows();

        return Database::connection()->query(
            'SELECT *
             FROM email_modelos
             ORDER BY nome'
        )->fetchAll();
    }

    public static function find(string $key): ?array
    {
        self::ensureRows();

        $stmt = Database::connection()->prepare(
            'SELECT *
             FROM email_modelos
             WHERE chave=:c
             LIMIT 1'
        );
        $stmt->execute([':c' => $key]);

        return $stmt->fetch() ?: null;
    }

    public static function save(
        string $key,
        string $subject,
        string $body,
        bool $active
    ): void {
        $definitions = self::definitions();

        if (!isset($definitions[$key])) {
            throw new RuntimeException(
                'Modelo de e-mail inválido.'
            );
        }

        $subject = trim($subject);
        $body = trim($body);

        if ($subject === '' || $body === '') {
            throw new RuntimeException(
                'Informe assunto e conteúdo do modelo.'
            );
        }

        if (mb_strlen($subject) > 220) {
            throw new RuntimeException(
                'O assunto pode ter no máximo 220 caracteres.'
            );
        }

        self::ensureRows();

        Database::connection()->prepare(
            'UPDATE email_modelos
             SET assunto=:a,corpoHtml=:c,ativo=:at
             WHERE chave=:k'
        )->execute([
            ':a' => $subject,
            ':c' => $body,
            ':at' => $active ? 1 : 0,
            ':k' => $key,
        ]);
    }

    public static function apply(
        string $type,
        ?int $paymentId,
        string $fallbackSubject,
        string $fallbackHtml
    ): array {
        try {
            $model = self::find($type);

            if (!$model || empty($model['ativo'])) {
                return [
                    'subject' => $fallbackSubject,
                    'html' => $fallbackHtml,
                ];
            }

            $variables = self::variables(
                $paymentId
            );

            return [
                'subject' => self::replace(
                    (string)$model['assunto'],
                    $variables,
                    false
                ),
                'html' => self::replace(
                    (string)$model['corpoHtml'],
                    $variables,
                    true
                ),
            ];
        } catch (Throwable $e) {
            error_log(
                'Falha ao aplicar modelo de e-mail: '
                . $e->getMessage()
            );

            return [
                'subject' => $fallbackSubject,
                'html' => $fallbackHtml,
            ];
        }
    }

    public static function variables(
        ?int $paymentId
    ): array {
        $values = [
            '{site_titulo}' => SiteSettings::title(),
            '{nome}' => '',
            '{titulo}' => SiteSettings::title(),
            '{valor}' => '',
            '{forma_pagamento}' => '',
            '{status}' => '',
            '{link_pagamento}' => '',
            '{link_comprovante}' => '',
            '{vencimento}' => '',
            '{codigo}' => '',
        ];

        if ($paymentId === null) {
            return $values;
        }

        $payment =
            PagamentoRepository::detailsById(
                $paymentId
            );

        if (!$payment) {
            return $values;
        }

        $values['{nome}'] =
            (string)($payment['nome'] ?? '');

        $values['{titulo}'] =
            (string)($payment['titulo'] ?? SiteSettings::title());

        $values['{valor}'] =
            Support::money(
                (float)($payment['valor'] ?? 0)
            );

        $values['{forma_pagamento}'] =
            ReportRepository::paymentMethodLabel(
                (string)($payment['formaPagamento'] ?? '')
            );

        if (
            ($payment['formaPagamento'] ?? '') === 'Cartao'
            && (int)($payment['parcelas'] ?? 1) > 1
        ) {
            $values['{forma_pagamento}'] .=
                ' - '
                . (int)$payment['parcelas']
                . 'x';
        }

        $values['{status}'] =
            (string)($payment['status'] ?? '');

        $values['{codigo}'] =
            (string)($payment['codigo'] ?? '');

        if (!empty($payment['codigo'])) {
            $values['{link_pagamento}'] =
                APP_URL
                . '/pagamento/'
                . rawurlencode(
                    (string)$payment['codigo']
                );
        }

        if (!empty($payment['dataVencimento'])) {
            $values['{vencimento}'] =
                date(
                    'd/m/Y',
                    strtotime(
                        (string)$payment['dataVencimento']
                    )
                );
        }

        try {
            if (
                ($payment['status'] ?? '') === 'Pago'
            ) {
                $receipt =
                    ComprovanteService::ensureForPayment(
                        $paymentId
                    );

                $values['{link_comprovante}'] =
                    ComprovanteService::url(
                        $receipt
                    );
            }
        } catch (Throwable) {
        }

        return $values;
    }

    public static function variableHelp(): array
    {
        return [
            '{nome}' => 'Nome da pessoa pagadora',
            '{titulo}' => 'Oferta ou Palpite',
            '{valor}' => 'Valor do pagamento',
            '{forma_pagamento}' => 'PIX, cartão ou boleto',
            '{status}' => 'Status atual',
            '{link_pagamento}' => 'Link para acompanhar o pagamento',
            '{link_comprovante}' => 'Link do comprovante, quando disponível',
            '{vencimento}' => 'Data de vencimento do boleto',
            '{codigo}' => 'Código interno da cobrança',
            '{site_titulo}' => 'Título configurado do site',
        ];
    }

    private static function replace(
        string $text,
        array $variables,
        bool $escapeHtml
    ): string {
        $values = [];

        foreach ($variables as $key => $value) {
            $values[$key] = $escapeHtml
                ? Support::e($value)
                : (string)$value;
        }

        return strtr($text, $values);
    }

    private static function ensureRows(): void
    {
        $db = Database::connection();

        foreach (
            self::definitions()
            as $key => $definition
        ) {
            $body =
                '<!doctype html><html><body style="font-family:Arial,sans-serif">'
                . '<h2>'
                . Support::e($definition['nome'])
                . '</h2>'
                . '<p>Olá, {nome}.</p>'
                . '<p><strong>{titulo}</strong></p>'
                . '<p>Valor: <strong>{valor}</strong></p>'
                . '<p>Forma: {forma_pagamento}</p>'
                . '<p>Status: {status}</p>'
                . '<p><a href="{link_pagamento}">Acompanhar pagamento</a></p>'
                . '</body></html>';

            $db->prepare(
                "INSERT IGNORE INTO email_modelos (
                    chave,nome,assunto,corpoHtml,ativo
                 ) VALUES (
                    :c,:n,:a,:b,0
                 )"
            )->execute([
                ':c' => $key,
                ':n' => $definition['nome'],
                ':a' => $definition['assunto'],
                ':b' => $body,
            ]);
        }
    }
}
