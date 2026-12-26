<?php

declare(strict_types=1);

final class RecurringService
{
    public static function createMonthlyCard(
        array $offer,
        array $donor,
        string $customerId,
        float $value,
        array $card,
        array $holder,
        bool $privacyAccepted = false
    ): array {
        if (empty($offer['recorrencia_ativa'])) {
            throw new RuntimeException(
                'Esta oferta não aceita contribuição recorrente.'
            );
        }

        if (
            PaymentGatewaySettings::providerFor('Cartao')
            !== 'Asaas'
        ) {
            throw new RuntimeException(
                'A contribuição recorrente está disponível quando o Cartão de Crédito usa o provedor Asaas.'
            );
        }

        $value = round($value, 2);

        if ($value < APP_MIN_OFFER) {
            throw new RuntimeException(
                'Valor inválido para contribuição recorrente.'
            );
        }

        $db = Database::connection();
        $token = bin2hex(random_bytes(24));

        $db->prepare(
            "INSERT INTO ofertas_recorrencias (
                idOferta,idDoador,tokenPublico,provedor,
                valor,ciclo,status,proximoVencimento,
                lgpd_aceite_em,lgpd_versao
             ) VALUES (
                :o,:d,:t,'Asaas',
                :v,'MONTHLY','Criando',CURDATE(),
                :la,:lv
             )"
        )->execute([
            ':o' => (int)$offer['idOferta'],
            ':d' => (int)$donor['idDoador'],
            ':t' => $token,
            ':v' => $value,
            ':la' => $privacyAccepted
                ? date('Y-m-d H:i:s')
                : null,
            ':lv' => $privacyAccepted
                ? SiteSettings::privacyVersion()
                : null,
        ]);

        $id = (int)$db->lastInsertId();

        try {
            $service = new AsaasService();

            $response = $service->createSubscriptionCreditCard(
                $customerId,
                $value,
                'Oferta recorrente mensal - '
                    . (string)$offer['titulo'],
                'REC-' . $token,
                $card,
                $holder,
                new DateTimeImmutable(
                    'today',
                    new DateTimeZone(APP_TIMEZONE)
                )
            );

            $subscriptionId = trim(
                (string)(
                    $response['id']
                    ?? ''
                )
            );

            if ($subscriptionId === '') {
                throw new RuntimeException(
                    'O Asaas não retornou o identificador da recorrência.'
                );
            }

            $nextDueDate = trim(
                (string)(
                    $response['nextDueDate']
                    ?? date('Y-m-d')
                )
            );

            $db->prepare(
                "UPDATE ofertas_recorrencias
                 SET
                    provedorSubscriptionId=:p,
                    status='Ativa',
                    proximoVencimento=:n,
                    atualizadoEm=NOW()
                 WHERE idRecorrencia=:id"
            )->execute([
                ':p' => $subscriptionId,
                ':n' => $nextDueDate ?: null,
                ':id' => $id,
            ]);

            self::notifyCreated($id);

            return self::find($id)
                ?? throw new RuntimeException(
                    'Recorrência criada, mas não foi possível recarregar o registro.'
                );
        } catch (Throwable $e) {
            $db->prepare(
                "UPDATE ofertas_recorrencias
                 SET status='Erro',atualizadoEm=NOW()
                 WHERE idRecorrencia=:id"
            )->execute([':id' => $id]);

            throw $e;
        }
    }

    public static function find(int $id): ?array
    {
        $stmt = Database::connection()->prepare(
            "SELECT r.*,o.titulo,d.nome,d.email
             FROM ofertas_recorrencias r
             JOIN ofertas o ON o.idOferta=r.idOferta
             JOIN doadores d ON d.idDoador=r.idDoador
             WHERE r.idRecorrencia=:id
             LIMIT 1"
        );
        $stmt->execute([':id' => $id]);

        return $stmt->fetch() ?: null;
    }

    public static function byToken(string $token): ?array
    {
        if (
            !preg_match(
                '/^[a-f0-9]{48}$/',
                strtolower(trim($token))
            )
        ) {
            return null;
        }

        $stmt = Database::connection()->prepare(
            "SELECT r.*,o.titulo,d.nome,d.email
             FROM ofertas_recorrencias r
             JOIN ofertas o ON o.idOferta=r.idOferta
             JOIN doadores d ON d.idDoador=r.idDoador
             WHERE r.tokenPublico=:t
             LIMIT 1"
        );
        $stmt->execute([
            ':t' => strtolower(trim($token)),
        ]);

        return $stmt->fetch() ?: null;
    }

    public static function byProviderSubscription(
        string $provider,
        string $id
    ): ?array {
        $stmt = Database::connection()->prepare(
            'SELECT *
             FROM ofertas_recorrencias
             WHERE provedor=:p
               AND provedorSubscriptionId=:id
             LIMIT 1'
        );
        $stmt->execute([
            ':p' => $provider,
            ':id' => $id,
        ]);

        return $stmt->fetch() ?: null;
    }

    public static function linkAsaasPayment(
        array $remotePayment
    ): ?array {
        $subscriptionId = trim(
            (string)(
                $remotePayment['subscription']
                ?? ''
            )
        );

        $asaasId = trim(
            (string)(
                $remotePayment['id']
                ?? ''
            )
        );

        if (
            $subscriptionId === ''
            || $asaasId === ''
        ) {
            return null;
        }

        $recurrence = self::byProviderSubscription(
            'Asaas',
            $subscriptionId
        );

        if (!$recurrence) {
            return null;
        }

        $existing =
            PagamentoRepository::byAsaas(
                $asaasId
            );

        if ($existing) {
            return $existing;
        }

        $value = round(
            (float)(
                $remotePayment['value']
                ?? $recurrence['valor']
            ),
            2
        );

        $code = Support::randomCode('REC-');

        $paymentId =
            PagamentoRepository::createRecurring(
                (int)$recurrence['idRecorrencia'],
                (int)$recurrence['idOferta'],
                (int)$recurrence['idDoador'],
                $code,
                $value,
                'Cartao',
                'Asaas'
            );

        PagamentoRepository::setAsaas(
            $paymentId,
            $remotePayment
        );

        return PagamentoRepository::byId(
            $paymentId
        );
    }

    public static function cancel(
        int $id,
        int $donorId = 0
    ): void {
        $recurrence = self::find($id);

        if (!$recurrence) {
            throw new RuntimeException(
                'Recorrência não encontrada.'
            );
        }

        if (
            $donorId > 0
            && (int)$recurrence['idDoador'] !== $donorId
        ) {
            throw new RuntimeException(
                'Você não pode cancelar esta recorrência.'
            );
        }

        if (
            in_array(
                (string)$recurrence['status'],
                ['Cancelada','Erro'],
                true
            )
        ) {
            return;
        }

        $providerId = trim(
            (string)(
                $recurrence['provedorSubscriptionId']
                ?? ''
            )
        );

        if (
            ($recurrence['provedor'] ?? '') === 'Asaas'
            && $providerId !== ''
        ) {
            (new AsaasService())
                ->removeSubscription(
                    $providerId
                );
        }

        Database::connection()->prepare(
            "UPDATE ofertas_recorrencias
             SET
                status='Cancelada',
                canceladoEm=NOW(),
                atualizadoEm=NOW()
             WHERE idRecorrencia=:id"
        )->execute([':id' => $id]);
    }

    private static function notifyCreated(
        int $id
    ): void {
        $recurrence = self::find($id);

        if (!$recurrence) {
            return;
        }

        $url = APP_URL
            . '/recorrencia/'
            . rawurlencode(
                (string)$recurrence['tokenPublico']
            );

        $html =
            '<!doctype html><html><body style="font-family:Arial,sans-serif">'
            . '<h2>Contribuição recorrente criada</h2>'
            . '<p>Olá, '
            . Support::e((string)$recurrence['nome'])
            . '.</p>'
            . '<p>Sua contribuição mensal para <strong>'
            . Support::e((string)$recurrence['titulo'])
            . '</strong> foi criada.</p>'
            . '<p>Valor mensal: <strong>'
            . Support::money((float)$recurrence['valor'])
            . '</strong></p>'
            . '<p><a href="'
            . Support::e($url)
            . '">Acompanhar recorrência</a></p>'
            . '</body></html>';

        EmailService::queueUnique(
            null,
            'RecorrenciaCriada',
            (string)$recurrence['email'],
            'Contribuição mensal criada - '
                . (string)$recurrence['titulo'],
            $html
        );
    }
}
