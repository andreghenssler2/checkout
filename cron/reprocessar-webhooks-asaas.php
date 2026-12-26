<?php

require_once dirname(__DIR__)
    . '/bootstrap.php';

$result =
    AsaasWebhookService::retryPending(
        100
    );

echo sprintf(
    "[%s] Webhooks Asaas: processados=%d | pendentes=%d | falhas=%d%s",
    date('Y-m-d H:i:s'),
    (int)$result['processados'],
    (int)$result['pendentes'],
    (int)$result['falhas'],
    PHP_EOL
);
