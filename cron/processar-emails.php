<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

$reminders = PaymentReminderService::process(100);
$result = EmailService::processPending(30);

echo sprintf(
    "[%s] Lembretes pendentes: %d | Lembretes boleto: %d | Processados: %d | Enviados: %d | Falhas: %d%s",
    date('d/m/Y H:i:s'),
    $reminders['pendentes'],
    $reminders['boletos'],
    $result['processados'],
    $result['enviados'],
    $result['falhas'],
    PHP_EOL
);
