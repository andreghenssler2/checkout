<?php

require_once dirname(__DIR__, 2)
    . '/bootstrap.php';

Auth::require();
AdminPermissionService::
    requirePermission(
        'configuracoes'
    );

$error = '';

if (
    $_SERVER['REQUEST_METHOD']
    === 'POST'
) {
    try {
        if (
            !Support::checkCsrf(
                $_POST['_csrf']
                ?? null
            )
        ) {
            throw new RuntimeException(
                'Sessão expirada.'
            );
        }

        $action = (string)(
            $_POST['acao']
            ?? ''
        );

        if ($action === 'reprocessar') {
            $eventId = trim(
                (string)(
                    $_POST['eventoId']
                    ?? ''
                )
            );

            if ($eventId === '') {
                throw new RuntimeException(
                    'Evento inválido.'
                );
            }

            $result =
                AsaasWebhookService::
                    processStored(
                        $eventId
                    );

            AsaasWebhookService::
                notifyIfPaid(
                    $result
                );

            AuditLog::record(
                'asaas_webhook_reprocessado',
                'asaas_webhook_eventos',
                $eventId,
                'Webhook Asaas reprocessado manualmente.'
            );

            Support::flash(
                'success',
                !empty(
                    $result['pending']
                )
                    ? 'O evento continua pendente porque o pagamento local ainda não foi localizado.'
                    : 'Evento reprocessado com sucesso.'
            );

            Support::redirect(
                '/admin/configuracoes/asaas-webhooks.php'
            );
        }

        if (
            $action
            === 'reprocessar_pendentes'
        ) {
            $result =
                AsaasWebhookService::
                    retryPending(
                        200
                    );

            AuditLog::record(
                'asaas_webhooks_reprocessados',
                'asaas_webhook_eventos',
                null,
                'Webhooks Asaas pendentes reprocessados.',
                $result
            );

            Support::flash(
                'success',
                'Reprocessamento concluído: '
                . (int)$result[
                    'processados'
                ]
                . ' processado(s), '
                . (int)$result[
                    'pendentes'
                ]
                . ' pendente(s) e '
                . (int)$result[
                    'falhas'
                ]
                . ' falha(s).'
            );

            Support::redirect(
                '/admin/configuracoes/asaas-webhooks.php'
            );
        }

        throw new RuntimeException(
            'Ação inválida.'
        );
    } catch (Throwable $e) {
        $error =
            $e->getMessage();
    }
}

$events =
    AsaasWebhookService::recent(
        150
    );

$pending = 0;
$failed = 0;

foreach ($events as $item) {
    if (
        empty(
            $item['processadoEm']
        )
    ) {
        $pending++;
    }

    if (
        !empty(
            $item['erro']
        )
    ) {
        $failed++;
    }
}

$pageTitle =
    'Webhooks Asaas';

require dirname(__DIR__)
    . '/_header.php';
?>

<?php if ($error): ?>
    <div class="alert error">
        <?= Support::e($error) ?>
    </div>
<?php endif; ?>

<div class="panel">
    <span class="content-type-badge">
        Diagnóstico Asaas
    </span>

    <h2>Webhooks de pagamentos</h2>

    <p>
        O evento é persistido antes de ser processado.
        Erros de processamento ficam registrados aqui
        e podem ser reprocessados sem pedir uma nova
        cobrança ao Asaas.
    </p>

    <div class="stats">
        <div class="stat">
            <small>
                Eventos exibidos
            </small>
            <strong>
                <?= count($events) ?>
            </strong>
        </div>

        <div class="stat">
            <small>
                Pendentes
            </small>
            <strong>
                <?= $pending ?>
            </strong>
        </div>

        <div class="stat">
            <small>
                Com erro
            </small>
            <strong>
                <?= $failed ?>
            </strong>
        </div>
    </div>

    <div class="actions">
        <form method="post">
            <input
                type="hidden"
                name="_csrf"
                value="<?= Support::csrf() ?>"
            >

            <input
                type="hidden"
                name="acao"
                value="reprocessar_pendentes"
            >

            <button
                class="btn primary"
                type="submit"
            >
                Reprocessar pendentes
            </button>
        </form>

        <a
            class="btn"
            href="<?= APP_URL ?>/admin/configuracoes/asaas.php"
        >
            Voltar ao Asaas
        </a>
    </div>

    <p class="form-note">
        Para automação, execute periodicamente
        <code>cron/reprocessar-webhooks-asaas.php</code>.
    </p>
</div>

<div class="panel tablewrap">
    <table>
        <thead>
        <tr>
            <th>Recebido</th>
            <th>Evento</th>
            <th>ID Asaas</th>
            <th>Situação</th>
            <th>Erro</th>
            <th></th>
        </tr>
        </thead>

        <tbody>
        <?php foreach ($events as $item): ?>
            <?php
            $processed =
                !empty(
                    $item['processadoEm']
                );

            $hasError =
                trim(
                    (string)(
                        $item['erro']
                        ?? ''
                    )
                ) !== '';
            ?>

            <tr>
                <td>
                    <?= Support::e(
                        date(
                            'd/m/Y H:i:s',
                            strtotime(
                                (string)$item[
                                    'criadoEm'
                                ]
                            )
                        )
                    ) ?>

                    <br>

                    <small>
                        <?= Support::e(
                            $item[
                                'eventoId'
                            ]
                        ) ?>
                    </small>
                </td>

                <td>
                    <code>
                        <?= Support::e(
                            $item[
                                'evento'
                            ]
                        ) ?>
                    </code>
                </td>

                <td>
                    <code>
                        <?= Support::e(
                            $item[
                                'asaasPaymentId'
                            ]
                            ?? '—'
                        ) ?>
                    </code>
                </td>

                <td>
                    <?php if ($processed): ?>
                        <span class="badge paid">
                            Processado
                        </span>
                    <?php elseif ($hasError): ?>
                        <span class="badge error-badge">
                            Erro
                        </span>
                    <?php else: ?>
                        <span class="badge muted">
                            Pendente
                        </span>
                    <?php endif; ?>

                    <?php if ($processed): ?>
                        <br>
                        <small>
                            <?= Support::e(
                                date(
                                    'd/m/Y H:i:s',
                                    strtotime(
                                        (string)$item[
                                            'processadoEm'
                                        ]
                                    )
                                )
                            ) ?>
                        </small>
                    <?php endif; ?>
                </td>

                <td class="asaas-webhook-error">
                    <?= $hasError
                        ? nl2br(
                            Support::e(
                                (string)$item[
                                    'erro'
                                ]
                            )
                        )
                        : '—' ?>
                </td>

                <td>
                    <?php if (!$processed): ?>
                        <form method="post">
                            <input
                                type="hidden"
                                name="_csrf"
                                value="<?= Support::csrf() ?>"
                            >

                            <input
                                type="hidden"
                                name="acao"
                                value="reprocessar"
                            >

                            <input
                                type="hidden"
                                name="eventoId"
                                value="<?= Support::e(
                                    $item[
                                        'eventoId'
                                    ]
                                ) ?>"
                            >

                            <button
                                class="btn small"
                                type="submit"
                            >
                                Reprocessar
                            </button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>

        <?php if (!$events): ?>
            <tr>
                <td colspan="6">
                    Nenhum webhook recebido.
                </td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php require dirname(__DIR__)
    . '/_footer.php'; ?>
