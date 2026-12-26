<?php

require_once dirname(__DIR__, 2)
    . '/bootstrap.php';

header(
    'Content-Type: application/json; charset=utf-8'
);

function respond(
    int $code,
    array $body
): never {
    http_response_code($code);

    echo json_encode(
        $body,
        JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES
    );

    exit;
}

if (
    $_SERVER['REQUEST_METHOD']
    !== 'POST'
) {
    respond(
        405,
        [
            'ok' => false,
        ]
    );
}

$expectedTokens =
    AsaasSettings::webhookTokens();

$received = trim(
    (string)(
        $_SERVER[
            'HTTP_ASAAS_ACCESS_TOKEN'
        ]
        ?? ''
    )
);

$tokenValid = false;

if ($received !== '') {
    foreach (
        $expectedTokens
        as $expectedToken
    ) {
        if (
            hash_equals(
                $expectedToken,
                $received
            )
        ) {
            $tokenValid = true;
            break;
        }
    }
}

if (!$tokenValid) {
    respond(
        401,
        [
            'ok' => false,
            'message' =>
                'Token inválido',
        ]
    );
}

$raw = (string)
    file_get_contents(
        'php://input'
    );

$data = json_decode(
    $raw,
    true
);

if (!is_array($data)) {
    respond(
        400,
        [
            'ok' => false,
            'message' =>
                'JSON inválido',
        ]
    );
}

$eventId = trim(
    (string)(
        $data['id']
        ?? ''
    )
);

$event = trim(
    (string)(
        $data['event']
        ?? ''
    )
);

if (
    $eventId === ''
    || $event === ''
) {
    respond(
        400,
        [
            'ok' => false,
            'message' =>
                'Evento inválido',
        ]
    );
}

/*
 * Etapa 1:
 * Persistir primeiro o evento.
 *
 * Somente uma falha nesta etapa justifica 500,
 * porque ainda não temos como reprocessar com
 * segurança depois.
 */
try {
    $stored =
        AsaasWebhookService::persist(
            $data,
            $raw
        );
} catch (Throwable $e) {
    error_log(
        'Webhook Asaas - falha ao persistir '
        . $eventId
        . ': '
        . get_class($e)
        . ' ['
        . (string)$e->getCode()
        . '] '
        . $e->getMessage()
    );

    respond(
        500,
        [
            'ok' => false,
        ]
    );
}

$row = $stored['row'];

if (
    !$stored['created']
    && !empty(
        $row['processadoEm']
    )
) {
    respond(
        200,
        [
            'ok' => true,
            'duplicate' => true,
        ]
    );
}

/*
 * Etapa 2:
 * Processar o evento já persistido.
 *
 * Se houver uma exceção de regra de negócio,
 * registramos em asaas_webhook_eventos.erro
 * e respondemos HTTP 200. Assim o Asaas não
 * penaliza/interrompe a fila e o evento pode
 * ser reprocessado pelo cron ou pelo Admin.
 */
try {
    $result =
        AsaasWebhookService::process(
            $data
        );

    AsaasWebhookService::
        notifyIfPaid(
            $result
        );

    respond(
        200,
        [
            'ok' => true,
            'processed' =>
                empty(
                    $result['pending']
                ),
            'pending' =>
                !empty(
                    $result['pending']
                ),
        ]
    );
} catch (Throwable $e) {
    try {
        AsaasWebhookService::
            markException(
                $eventId,
                $e
            );
    } catch (Throwable $logError) {
        error_log(
            'Webhook Asaas - falha ao salvar diagnóstico '
            . $eventId
            . ': '
            . $logError->getMessage()
        );
    }

    error_log(
        'Webhook Asaas - evento persistido com erro '
        . $eventId
        . ' / '
        . $event
        . ': '
        . get_class($e)
        . ' ['
        . (string)$e->getCode()
        . '] '
        . $e->getMessage()
    );

    respond(
        200,
        [
            'ok' => true,
            'processed' => false,
            'pending' => true,
        ]
    );
}
