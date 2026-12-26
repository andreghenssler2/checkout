<?php

declare(strict_types=1);

final class PaymentReminderService
{
    public static function process(
        int $limit = 50
    ): array {
        $settings = EmailSettings::get();

        $result = [
            'pendentes' => 0,
            'boletos' => 0,
        ];

        if (
            !EmailSettings::enabled()
        ) {
            return $result;
        }

        if (
            !empty(
                $settings['lembrete_pendente_ativo']
            )
        ) {
            $hours = max(
                1,
                min(
                    168,
                    (int)(
                        $settings['lembrete_pendente_horas']
                        ?? 12
                    )
                )
            );

            $stmt = Database::connection()->query(
                "SELECT p.idPagamento
                 FROM pagamentos p
                 LEFT JOIN emails_envios e
                   ON e.idPagamento=p.idPagamento
                  AND e.tipo='LembretePendente'
                 WHERE p.status='Pendente'
                   AND p.formaPagamento<>'Boleto'
                   AND p.criadoEm<=DATE_SUB(
                        NOW(),
                        INTERVAL {$hours} HOUR
                   )
                   AND e.idEmail IS NULL
                 ORDER BY p.criadoEm
                 LIMIT {$limit}"
            );

            foreach ($stmt->fetchAll() as $row) {
                if (
                    self::queuePending(
                        (int)$row['idPagamento']
                    )
                ) {
                    $result['pendentes']++;
                }
            }
        }

        if (
            !empty(
                $settings['lembrete_boleto_ativo']
            )
        ) {
            $hours = max(
                1,
                min(
                    168,
                    (int)(
                        $settings['lembrete_boleto_horas']
                        ?? 24
                    )
                )
            );

            $stmt = Database::connection()->query(
                "SELECT p.idPagamento
                 FROM pagamentos p
                 LEFT JOIN emails_envios e
                   ON e.idPagamento=p.idPagamento
                  AND e.tipo='LembreteBoleto'
                 WHERE p.status='Pendente'
                   AND p.formaPagamento='Boleto'
                   AND p.dataVencimento IS NOT NULL
                   AND TIMESTAMP(
                        p.dataVencimento,
                        '23:59:59'
                   ) BETWEEN NOW()
                     AND DATE_ADD(
                        NOW(),
                        INTERVAL {$hours} HOUR
                     )
                   AND e.idEmail IS NULL
                 ORDER BY p.dataVencimento
                 LIMIT {$limit}"
            );

            foreach ($stmt->fetchAll() as $row) {
                if (
                    self::queueBoleto(
                        (int)$row['idPagamento']
                    )
                ) {
                    $result['boletos']++;
                }
            }
        }

        return $result;
    }

    private static function queuePending(
        int $paymentId
    ): bool {
        $payment =
            PagamentoRepository::detailsById(
                $paymentId
            );

        if (
            !$payment
            || ($payment['status'] ?? '') !== 'Pendente'
        ) {
            return false;
        }

        $url = APP_URL
            . '/pagamento/'
            . rawurlencode(
                (string)$payment['codigo']
            );

        $html =
            '<!doctype html><html><body style="font-family:Arial,sans-serif">'
            . '<h2>Seu pagamento ainda está pendente</h2>'
            . '<p>Olá, '
            . Support::e((string)$payment['nome'])
            . '.</p>'
            . '<p>A cobrança de <strong>'
            . Support::money((float)$payment['valor'])
            . '</strong> para <strong>'
            . Support::e((string)$payment['titulo'])
            . '</strong> ainda não foi confirmada.</p>'
            . '<p><a href="'
            . Support::e($url)
            . '">Retomar pagamento</a></p>'
            . '</body></html>';

        EmailService::queueUnique(
            $paymentId,
            'LembretePendente',
            (string)$payment['email'],
            'Lembrete de pagamento - '
                . (string)$payment['titulo'],
            $html
        );

        return true;
    }

    private static function queueBoleto(
        int $paymentId
    ): bool {
        $payment =
            PagamentoRepository::detailsById(
                $paymentId
            );

        if (
            !$payment
            || ($payment['status'] ?? '') !== 'Pendente'
            || empty($payment['dataVencimento'])
        ) {
            return false;
        }

        $url = APP_URL
            . '/pagamento/'
            . rawurlencode(
                (string)$payment['codigo']
            );

        $due = date(
            'd/m/Y',
            strtotime(
                (string)$payment['dataVencimento']
            )
        );

        $html =
            '<!doctype html><html><body style="font-family:Arial,sans-serif">'
            . '<h2>Seu boleto vence em breve</h2>'
            . '<p>Olá, '
            . Support::e((string)$payment['nome'])
            . '.</p>'
            . '<p>O boleto de <strong>'
            . Support::money((float)$payment['valor'])
            . '</strong> vence em <strong>'
            . Support::e($due)
            . '</strong>.</p>'
            . '<p><a href="'
            . Support::e($url)
            . '">Abrir boleto</a></p>'
            . '</body></html>';

        EmailService::queueUnique(
            $paymentId,
            'LembreteBoleto',
            (string)$payment['email'],
            'Seu boleto vence em breve - '
                . (string)$payment['titulo'],
            $html
        );

        return true;
    }
}
