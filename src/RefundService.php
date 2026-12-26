<?php

declare(strict_types=1);

final class RefundService
{
    public static function remaining(
        int $paymentId
    ): float {
        $payment =
            PagamentoRepository::byId(
                $paymentId
            );

        if (!$payment) {
            return 0.0;
        }

        $stmt = Database::connection()->prepare(
            "SELECT COALESCE(SUM(valor),0)
             FROM pagamentos_estornos
             WHERE idPagamento=:p
               AND status NOT IN ('Erro','Cancelado')"
        );
        $stmt->execute([':p' => $paymentId]);

        $already = (float)$stmt->fetchColumn();

        return round(
            max(
                0,
                (float)$payment['valor']
                    - $already
            ),
            2
        );
    }

    public static function request(
        int $paymentId,
        float $value,
        string $reason,
        ?int $adminId
    ): array {
        $payment =
            PagamentoRepository::detailsById(
                $paymentId
            );

        if (!$payment) {
            throw new RuntimeException(
                'Pagamento não encontrado.'
            );
        }

        if (
            !in_array(
                (string)$payment['status'],
                ['Pago','ParcialmenteEstornado'],
                true
            )
        ) {
            throw new RuntimeException(
                'Somente pagamentos recebidos podem ser estornados.'
            );
        }

        $remaining = self::remaining(
            $paymentId
        );

        $value = round($value, 2);
        $reason = trim($reason);

        if (
            $value <= 0
            || $value > $remaining + 0.001
        ) {
            throw new RuntimeException(
                'Informe um valor de estorno válido. Saldo disponível: '
                . Support::money($remaining)
            );
        }

        if ($reason === '') {
            throw new RuntimeException(
                'Informe o motivo do estorno.'
            );
        }

        if (
            (string)$payment['provedor'] === 'Asaas'
            && (string)$payment['formaPagamento'] === 'Boleto'
            && abs($value - $remaining) > 0.01
        ) {
            throw new RuntimeException(
                'No Asaas, o reembolso de boleto deve ser solicitado pelo valor integral restante.'
            );
        }

        $provider = trim(
            (string)(
                $payment['provedor']
                ?? 'Asaas'
            )
        );

        $providerPaymentId = trim(
            (string)(
                $payment['provedorPaymentId']
                ?? $payment['asaasPaymentId']
                ?? ''
            )
        );

        if ($providerPaymentId === '') {
            throw new RuntimeException(
                'O pagamento ainda não possui identificador no provedor.'
            );
        }

        $db = Database::connection();

        $db->prepare(
            "INSERT INTO pagamentos_estornos (
                idPagamento,idAdministrador,provedor,
                valor,motivo,status
             ) VALUES (
                :p,:a,:pr,:v,:m,'Processando'
             )"
        )->execute([
            ':p' => $paymentId,
            ':a' => $adminId,
            ':pr' => $provider,
            ':v' => $value,
            ':m' => mb_substr($reason, 0, 500),
        ]);

        $refundId = (int)$db->lastInsertId();

        try {
            if ($provider === 'Asaas') {
                $service = new AsaasService();

                if (
                    (string)$payment['formaPagamento']
                    === 'Boleto'
                ) {
                    $response =
                        $service->refundBankSlip(
                            $providerPaymentId
                        );
                } else {
                    $response =
                        $service->refundPayment(
                            $providerPaymentId,
                            $value,
                            $reason
                        );
                }
            } elseif ($provider === 'PagBank') {
                $response =
                    (new PagBankService())
                    ->refundOrder(
                        $providerPaymentId,
                        $value
                    );
            } else {
                throw new RuntimeException(
                    'Estorno ainda não implementado para '
                    . $provider
                    . '.'
                );
            }

            $link = self::findLink(
                $response
            );

            $providerRefundId = trim(
                (string)(
                    $response['id']
                    ?? $response['charge']['id']
                    ?? ''
                )
            );

            $db->prepare(
                "UPDATE pagamentos_estornos
                 SET
                    status='Solicitado',
                    provedorRefundId=:r,
                    linkReembolso=:l,
                    resposta=:j,
                    atualizadoEm=NOW()
                 WHERE idEstorno=:id"
            )->execute([
                ':r' => $providerRefundId ?: null,
                ':l' => $link,
                ':j' => json_encode(
                    $response,
                    JSON_UNESCAPED_UNICODE
                    | JSON_UNESCAPED_SLASHES
                ),
                ':id' => $refundId,
            ]);

            $after = self::remaining(
                $paymentId
            );

            Database::connection()->prepare(
                'UPDATE pagamentos
                 SET status=:s,atualizadoEm=NOW()
                 WHERE idPagamento=:id'
            )->execute([
                ':s' => $after <= 0.009
                    ? 'EstornoSolicitado'
                    : 'ParcialmenteEstornado',
                ':id' => $paymentId,
            ]);

            self::notify(
                $payment,
                $value,
                $reason,
                $link
            );

            AuditLog::record(
                'estorno_solicitado',
                'pagamentos',
                $paymentId,
                'Estorno enviado ao provedor.',
                [
                    'valor' => $value,
                    'provedor' => $provider,
                    'motivo' => $reason,
                ]
            );

            return self::find(
                $refundId
            ) ?? [];
        } catch (Throwable $e) {
            $db->prepare(
                "UPDATE pagamentos_estornos
                 SET
                    status='Erro',
                    resposta=:r,
                    atualizadoEm=NOW()
                 WHERE idEstorno=:id"
            )->execute([
                ':r' => $e->getMessage(),
                ':id' => $refundId,
            ]);

            throw $e;
        }
    }

public static function syncAsaasEvent(
    int $paymentId,
    string $event
): void {
    $event = strtoupper(
        trim($event)
    );

    if (
        !in_array(
            $event,
            [
                'PAYMENT_REFUND_IN_PROGRESS',
                'PAYMENT_PARTIALLY_REFUNDED',
                'PAYMENT_REFUNDED',
            ],
            true
        )
    ) {
        return;
    }

    $status = $event === 'PAYMENT_REFUND_IN_PROGRESS'
        ? 'Processando'
        : 'Concluido';

    self::updateLatestPending(
        $paymentId,
        $status
    );
}

public static function syncPagBankStatus(
    int $paymentId,
    string $providerStatus
): void {
    $providerStatus = strtoupper(
        trim($providerStatus)
    );

    if (
        str_contains(
            $providerStatus,
            'CANCELED'
        )
        || str_contains(
            $providerStatus,
            'CANCELLED'
        )
    ) {
        self::updateLatestPending(
            $paymentId,
            'Concluido'
        );
    }
}

private static function updateLatestPending(
    int $paymentId,
    string $status
): void {
    $stmt = Database::connection()->prepare(
        "SELECT idEstorno
         FROM pagamentos_estornos
         WHERE idPagamento=:p
           AND status IN (
                'Solicitado',
                'Processando'
           )
         ORDER BY idEstorno DESC
         LIMIT 1"
    );

    $stmt->execute([
        ':p' => $paymentId,
    ]);

    $id = (int)$stmt->fetchColumn();

    if ($id <= 0) {
        return;
    }

    Database::connection()->prepare(
        'UPDATE pagamentos_estornos
         SET status=:s,atualizadoEm=NOW()
         WHERE idEstorno=:id'
    )->execute([
        ':s' => $status,
        ':id' => $id,
    ]);
}

    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            'SELECT *
             FROM pagamentos_estornos
             WHERE idEstorno=:id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);

        return $stmt->fetch() ?: null;
    }

    public static function forPayment(
        int $paymentId
    ): array {
        $stmt = Database::connection()->prepare(
            'SELECT *
             FROM pagamentos_estornos
             WHERE idPagamento=:p
             ORDER BY criadoEm DESC'
        );
        $stmt->execute([':p' => $paymentId]);

        return $stmt->fetchAll();
    }

    private static function notify(
        array $payment,
        float $value,
        string $reason,
        ?string $link
    ): void {
        if (
            !filter_var(
                (string)$payment['email'],
                FILTER_VALIDATE_EMAIL
            )
        ) {
            return;
        }

        $extra = '';

        if ($link) {
            $extra =
                '<p>Para concluir a devolução, o provedor poderá solicitar dados bancários: '
                . '<a href="'
                . Support::e($link)
                . '">continuar reembolso</a>.</p>';
        }

        $html =
            '<!doctype html><html><body style="font-family:Arial,sans-serif">'
            . '<h2>Estorno solicitado</h2>'
            . '<p>Foi solicitado um estorno de <strong>'
            . Support::money($value)
            . '</strong> referente a <strong>'
            . Support::e((string)$payment['titulo'])
            . '</strong>.</p>'
            . '<p>Motivo: '
            . Support::e($reason)
            . '</p>'
            . $extra
            . '<p>O prazo de conclusão depende do meio de pagamento e do provedor.</p>'
            . '</body></html>';

        EmailService::queueUnique(
            null,
            'Estorno',
            (string)$payment['email'],
            'Estorno solicitado - '
                . (string)$payment['titulo'],
            $html
        );
    }

    private static function findLink(
        mixed $value
    ): ?string {
        if (is_string($value)) {
            $value = trim($value);
            return preg_match('#^https://#i', $value)
                ? $value
                : null;
        }

        if (!is_array($value)) {
            return null;
        }

        foreach (
            [
                'refundUrl',
                'bankSlipRefundUrl',
                'url',
                'link',
            ]
            as $key
        ) {
            if (
                isset($value[$key])
                && is_string($value[$key])
                && preg_match(
                    '#^https://#i',
                    trim($value[$key])
                )
            ) {
                return trim($value[$key]);
            }
        }

        foreach ($value as $item) {
            $found = self::findLink($item);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }
}
