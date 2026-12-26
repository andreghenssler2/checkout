<?php

declare(strict_types=1);

final class AsaasWebhookService
{
    public static function persist(
        array $data,
        string $raw
    ): array {
        $eventId = trim(
            (string)($data['id'] ?? '')
        );

        $event = trim(
            (string)($data['event'] ?? '')
        );

        $payment = is_array(
            $data['payment'] ?? null
        )
            ? $data['payment']
            : [];

        $asaasId = trim(
            (string)(
                $payment['id']
                ?? ''
            )
        );

        if (
            $eventId === ''
            || $event === ''
        ) {
            throw new InvalidArgumentException(
                'Evento Asaas sem id ou tipo.'
            );
        }

        $stmt = Database::connection()->prepare(
            'INSERT IGNORE INTO asaas_webhook_eventos (
                eventoId,
                evento,
                asaasPaymentId,
                payload
             ) VALUES (
                :i,
                :e,
                :p,
                :r
             )'
        );

        $stmt->execute([
            ':i' => mb_substr(
                $eventId,
                0,
                160
            ),
            ':e' => mb_substr(
                $event,
                0,
                120
            ),
            ':p' => $asaasId !== ''
                ? mb_substr(
                    $asaasId,
                    0,
                    100
                )
                : null,
            ':r' => $raw,
        ]);

        $created =
            $stmt->rowCount() > 0;

        $stored =
            self::findByEventId(
                $eventId
            );

        if (!$stored) {
            throw new RuntimeException(
                'O evento não pôde ser persistido.'
            );
        }

        return [
            'created' => $created,
            'row' => $stored,
        ];
    }

    public static function process(
        array $data
    ): array {
        $eventId = trim(
            (string)($data['id'] ?? '')
        );

        $event = strtoupper(
            trim(
                (string)(
                    $data['event']
                    ?? ''
                )
            )
        );

        if (
            $eventId === ''
            || $event === ''
        ) {
            throw new InvalidArgumentException(
                'Evento Asaas inválido.'
            );
        }

        /*
         * O mesmo endpoint pode eventualmente receber
         * eventos que não sejam de cobrança. Eles são
         * confirmados, mas não alteram pagamentos.
         */
        if (
            !str_starts_with(
                $event,
                'PAYMENT_'
            )
        ) {
            self::markProcessed(
                $eventId
            );

            return [
                'ignored' => true,
                'localPaymentId' => 0,
                'localStatus' => '',
            ];
        }

        $payment = is_array(
            $data['payment'] ?? null
        )
            ? $data['payment']
            : [];

        $asaasId = trim(
            (string)(
                $payment['id']
                ?? ''
            )
        );

        if ($asaasId === '') {
            /*
             * Alguns eventos podem não carregar cobrança.
             * Não transformamos isso em erro de entrega:
             * o payload já foi persistido.
             */
            self::markProcessed(
                $eventId
            );

            return [
                'ignored' => true,
                'localPaymentId' => 0,
                'localStatus' => '',
            ];
        }

        $local =
            PagamentoRepository::byAsaas(
                $asaasId
            );

        if (!$local) {
            $local =
                RecurringService::linkAsaasPayment(
                    $payment
                );
        }

        if (!$local) {
            $externalReference = trim(
                (string)(
                    $payment[
                        'externalReference'
                    ]
                    ?? ''
                )
            );

            if (
                $externalReference !== ''
            ) {
                $local =
                    PagamentoRepository::
                    linkAsaasByCode(
                        $externalReference,
                        $payment
                    );
            }
        }

        if (!$local) {
            /*
             * O evento pode chegar muito próximo da criação
             * local. Mantemos o evento pendente para nova
             * tentativa pelo cron/Admin, sem devolver 500
             * ao Asaas.
             */
            self::markError(
                $eventId,
                'Pagamento local ainda não localizado. '
                . 'Asaas ID: '
                . $asaasId
            );

            return [
                'pending' => true,
                'localPaymentId' => 0,
                'localStatus' => '',
            ];
        }

        PagamentoRepository::updateWebhook(
            $asaasId,
            (string)(
                $payment['status']
                ?? ''
            ),
            $event,
            (string)(
                $payment['paymentDate']
                ?? $payment['confirmedDate']
                ?? ''
            ),
            $payment
        );

        $local =
            PagamentoRepository::byAsaas(
                $asaasId
            );

        $localPaymentId = $local
            ? (int)$local['idPagamento']
            : 0;

        $localStatus = $local
            ? (string)$local['status']
            : '';

        if ($localPaymentId > 0) {
            RefundService::syncAsaasEvent(
                $localPaymentId,
                $event
            );
        }

        self::markProcessed(
            $eventId
        );

        return [
            'ignored' => false,
            'pending' => false,
            'localPaymentId' =>
                $localPaymentId,
            'localStatus' =>
                $localStatus,
        ];
    }

    public static function processStored(
        string $eventId
    ): array {
        $stored =
            self::findByEventId(
                $eventId
            );

        if (!$stored) {
            throw new RuntimeException(
                'Evento de webhook não encontrado.'
            );
        }

        $data = json_decode(
            (string)(
                $stored['payload']
                ?? ''
            ),
            true
        );

        if (!is_array($data)) {
            self::markError(
                $eventId,
                'Payload armazenado inválido.'
            );

            throw new RuntimeException(
                'Payload armazenado inválido.'
            );
        }

        try {
            return self::process(
                $data
            );
        } catch (Throwable $e) {
            self::markException(
                $eventId,
                $e
            );

            throw $e;
        }
    }

    public static function retryPending(
        int $limit = 100
    ): array {
        $limit = max(
            1,
            min(
                500,
                $limit
            )
        );

        $rows =
            Database::connection()->query(
                "SELECT eventoId
                 FROM asaas_webhook_eventos
                 WHERE processadoEm IS NULL
                 ORDER BY criadoEm,id
                 LIMIT {$limit}"
            )->fetchAll();

        $result = [
            'processados' => 0,
            'pendentes' => 0,
            'falhas' => 0,
        ];

        foreach ($rows as $row) {
            $eventId = (string)(
                $row['eventoId']
                ?? ''
            );

            try {
                $processed =
                    self::processStored(
                        $eventId
                    );

                if (
                    !empty(
                        $processed['pending']
                    )
                ) {
                    $result[
                        'pendentes'
                    ]++;
                } else {
                    $result[
                        'processados'
                    ]++;
                }
            } catch (Throwable $e) {
                $result['falhas']++;

                error_log(
                    'Reprocessamento webhook Asaas '
                    . $eventId
                    . ': '
                    . $e->getMessage()
                );
            }
        }

        return $result;
    }

    public static function recent(
        int $limit = 100
    ): array {
        $limit = max(
            1,
            min(
                500,
                $limit
            )
        );

        return Database::connection()->query(
            "SELECT
                id,
                eventoId,
                evento,
                asaasPaymentId,
                processadoEm,
                erro,
                criadoEm
             FROM asaas_webhook_eventos
             ORDER BY id DESC
             LIMIT {$limit}"
        )->fetchAll();
    }

    public static function findByEventId(
        string $eventId
    ): ?array {
        $stmt = Database::connection()->prepare(
            'SELECT *
             FROM asaas_webhook_eventos
             WHERE eventoId=:i
             LIMIT 1'
        );

        $stmt->execute([
            ':i' => mb_substr(
                trim($eventId),
                0,
                160
            ),
        ]);

        return $stmt->fetch() ?: null;
    }

    public static function markProcessed(
        string $eventId
    ): void {
        Database::connection()->prepare(
            'UPDATE asaas_webhook_eventos
             SET
                processadoEm=NOW(),
                erro=NULL
             WHERE eventoId=:i'
        )->execute([
            ':i' => mb_substr(
                trim($eventId),
                0,
                160
            ),
        ]);
    }

    public static function markError(
        string $eventId,
        string $message
    ): void {
        Database::connection()->prepare(
            'UPDATE asaas_webhook_eventos
             SET
                processadoEm=NULL,
                erro=:e
             WHERE eventoId=:i'
        )->execute([
            ':e' => mb_substr(
                trim($message),
                0,
                4000
            ),
            ':i' => mb_substr(
                trim($eventId),
                0,
                160
            ),
        ]);
    }

    public static function markException(
        string $eventId,
        Throwable $e
    ): void {
        $message =
            get_class($e)
            . ' ['
            . (string)$e->getCode()
            . '] '
            . $e->getMessage();

        self::markError(
            $eventId,
            $message
        );
    }

    public static function notifyIfPaid(
        array $result
    ): void {
        if (
            (int)(
                $result[
                    'localPaymentId'
                ]
                ?? 0
            ) <= 0
            || (
                (string)(
                    $result[
                        'localStatus'
                    ]
                    ?? ''
                )
                !== 'Pago'
            )
        ) {
            return;
        }

        try {
            NotificationService::
                paymentApproved(
                    (int)$result[
                        'localPaymentId'
                    ]
                );
        } catch (Throwable $e) {
            /*
             * E-mail/comprovante nunca deve transformar
             * um webhook financeiro já processado em 500.
             */
            error_log(
                'Pós-processamento webhook Asaas: '
                . $e->getMessage()
            );
        }
    }
}
