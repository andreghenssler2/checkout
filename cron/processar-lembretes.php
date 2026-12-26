<?php

require_once dirname(__DIR__) . '/bootstrap.php';

$result = PaymentReminderService::process(100);

echo sprintf(
    "[%s] Pendentes: %d | Boletos: %d\n",
    date('Y-m-d H:i:s'),
    (int)$result['pendentes'],
    (int)$result['boletos']
);
