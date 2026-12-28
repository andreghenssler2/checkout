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

        OfferAmount::checkMinimum($offer, $value);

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

public static function syncPaymentHealth(
    array $remotePayment,
    string $event
): void {
    $subscriptionId = trim(
        (string)($remotePayment['subscription'] ?? '')
    );

    if ($subscriptionId === '') {
        return;
    }

    $recurrence = self::byProviderSubscription(
        'Asaas',
        $subscriptionId
    );

    if (!$recurrence) {
        return;
    }

    $providerStatus = strtoupper(
        trim(
            (string)($remotePayment['status'] ?? '')
        )
    );

    $event = strtoupper(trim($event));

    $failed =
        $providerStatus === 'OVERDUE'
        || $event === 'PAYMENT_OVERDUE';

    $recovered = in_array(
        $providerStatus,
        [
            'RECEIVED',
            'CONFIRMED',
            'RECEIVED_IN_CASH',
        ],
        true
    ) || in_array(
        $event,
        [
            'PAYMENT_RECEIVED',
            'PAYMENT_CONFIRMED',
            'PAYMENT_RECEIVED_IN_CASH',
        ],
        true
    );

    if ($failed) {
        $reason =
            'Cobrança recorrente não confirmada. '
            . 'Status Asaas: '
            . ($providerStatus ?: $event);

        Database::connection()->prepare(
            "UPDATE ofertas_recorrencias
             SET
                status='Atencao',
                falhaEm=NOW(),
                falhaMotivo=:m,
                atualizadoEm=NOW()
             WHERE idRecorrencia=:id
               AND status<>'Cancelada'"
        )->execute([
            ':m' => mb_substr($reason, 0, 500),
            ':id' => (int)$recurrence['idRecorrencia'],
        ]);

        self::sendRecoveryEmail(
            (int)$recurrence['idRecorrencia'],
            false
        );

        return;
    }

    if ($recovered) {
        Database::connection()->prepare(
            "UPDATE ofertas_recorrencias
             SET
                status='Ativa',
                falhaEm=NULL,
                falhaMotivo=NULL,
                atualizadoEm=NOW()
             WHERE idRecorrencia=:id
               AND status<>'Cancelada'"
        )->execute([
            ':id' => (int)$recurrence['idRecorrencia'],
        ]);
    }
}

public static function sendRecoveryEmail(
    int $id,
    bool $force = true
): void {
    $recurrence = self::find($id);

    if (!$recurrence || ($recurrence['provedor'] ?? '') !== 'Asaas') {
        throw new RuntimeException(
            'Recorrência não encontrada.'
        );
    }

    if (
        !$force
        && !empty($recurrence['recuperacaoEnviadaEm'])
        && strtotime(
            (string)$recurrence['recuperacaoEnviadaEm']
        ) >= time() - 43200
    ) {
        return;
    }

    $url = APP_URL
        . '/recorrencia/'
        . rawurlencode(
            (string)$recurrence['tokenPublico']
        );

    $body =
        '<!doctype html><html><body style="font-family:Arial,sans-serif">'
        . '<h2>Atenção à sua contribuição mensal</h2>'
        . '<p>Olá, '
        . Support::e((string)$recurrence['nome'])
        . '.</p>'
        . '<p>Identificamos que uma cobrança mensal de <strong>'
        . Support::money((float)$recurrence['valor'])
        . '</strong> para <strong>'
        . Support::e((string)$recurrence['titulo'])
        . '</strong> precisa de atenção.</p>'
        . '<p>Você pode abrir sua recorrência e informar um novo cartão, '
        . 'sem criar um novo cadastro de contribuição.</p>'
        . '<p><a href="'
        . Support::e($url)
        . '">Regularizar contribuição mensal</a></p>'
        . '</body></html>';

    EmailService::queueUnique(
        null,
        'RecorrenciaAtencao',
        (string)$recurrence['email'],
        'Atualize sua contribuição mensal - '
            . (string)$recurrence['titulo'],
        $body
    );

    Database::connection()->prepare(
        'UPDATE ofertas_recorrencias
         SET recuperacaoEnviadaEm=NOW()
         WHERE idRecorrencia=:id'
    )->execute([':id' => $id]);
}

public static function recoverWithNewCard(
    string $token,
    array $card,
    array $holder
): array {
    $recurrence = self::byToken($token);

    if (!$recurrence || ($recurrence['provedor'] ?? '') !== 'Asaas') {
        throw new RuntimeException(
            'Recorrência não encontrada.'
        );
    }

    if (
        !in_array(
            (string)$recurrence['status'],
            ['Atencao','Erro','Ativa'],
            true
        )
    ) {
        throw new RuntimeException(
            'Esta recorrência não pode ser atualizada.'
        );
    }

    $customerId =
        DoadorGatewayRepository::get(
            (int)$recurrence['idDoador'],
            'Asaas'
        );

    if (!$customerId) {
        $stmt = Database::connection()->prepare(
            'SELECT asaasCustomerId
             FROM doadores
             WHERE idDoador=:id
             LIMIT 1'
        );
        $stmt->execute([
            ':id' => (int)$recurrence['idDoador'],
        ]);
        $customerId = (string)($stmt->fetchColumn() ?: '');
    }

    if ($customerId === '') {
        throw new RuntimeException(
            'Não foi possível localizar o cadastro do contribuinte no Asaas.'
        );
    }

    $service = new AsaasService();

    $response =
        $service->createSubscriptionCreditCard(
            $customerId,
            (float)$recurrence['valor'],
            'Oferta recorrente mensal - '
                . (string)$recurrence['titulo'],
            'RECOVERY-'
                . (string)$recurrence['tokenPublico']
                . '-'
                . time(),
            $card,
            $holder,
            new DateTimeImmutable(
                'today',
                new DateTimeZone(APP_TIMEZONE)
            )
        );

    $newId = trim(
        (string)($response['id'] ?? '')
    );

    if ($newId === '') {
        throw new RuntimeException(
            'O Asaas não retornou a nova assinatura.'
        );
    }

    $oldId = trim(
        (string)(
            $recurrence['provedorSubscriptionId']
            ?? ''
        )
    );

    if ($oldId !== '' && $oldId !== $newId) {
        try {
            $service->removeSubscription($oldId);
        } catch (Throwable $e) {
            try {
                $service->removeSubscription($newId);
            } catch (Throwable $cleanupError) {
                error_log(
                    'Falha ao remover nova assinatura após erro de recuperação: '
                    . $cleanupError->getMessage()
                );
            }

            throw new RuntimeException(
                'Não foi possível substituir a assinatura anterior no Asaas. '
                . 'Nenhuma alteração foi aplicada no Checkout.'
            );
        }
    }

    Database::connection()->prepare(
        "UPDATE ofertas_recorrencias
         SET
            provedorSubscriptionId=:p,
            status='Ativa',
            proximoVencimento=:n,
            falhaEm=NULL,
            falhaMotivo=NULL,
            recuperacaoEnviadaEm=NULL,
            canceladoEm=NULL,
            atualizadoEm=NOW()
         WHERE idRecorrencia=:id"
    )->execute([
        ':p' => $newId,
        ':n' => trim(
            (string)(
                $response['nextDueDate']
                ?? date('Y-m-d')
            )
        ) ?: null,
        ':id' => (int)$recurrence['idRecorrencia'],
    ]);

    AuditLog::record(
        'recorrencia_recuperada',
        'ofertas_recorrencias',
        (int)$recurrence['idRecorrencia'],
        'Recorrência atualizada com novo cartão.'
    );

    return self::find(
        (int)$recurrence['idRecorrencia']
    ) ?? [];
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
            (string)$recurrence['status'] === 'Cancelada'
            || ((string)$recurrence['status'] === 'Erro' && !array_key_exists('falhaEm', $recurrence))
        ) {
            return;
        }

        if (($recurrence['provedor'] ?? '') === 'Sicredi') {
            SicrediPix::cancel($id);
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
