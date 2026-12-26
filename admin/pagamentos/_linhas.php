<?php
/** @var array $items */
?>
<?php foreach ($items as $payment): ?>
    <tr>
        <td>
            <?= Support::e(
                date(
                    'd/m/Y H:i',
                    strtotime(
                        $payment['dataPagamento']
                        ?: $payment['criadoEm']
                    )
                )
            ) ?>
        </td>

        <td>
            <span class="badge muted">
                <?= Support::e($payment['tipo']) ?>
            </span>
        </td>

        <td>
            <?= Support::e($payment['titulo'] ?? '—') ?>
        </td>

        <td>
            <strong>
                <?= !empty($payment['anonimo'])
                    ? 'Anônimo (interno: ' . Support::e($payment['nome']) . ')'
                    : Support::e($payment['nome']) ?>
            </strong>
            <br>
            <small><?= Support::e($payment['cpf']) ?></small>

            <?php if (!empty($payment['origem'])): ?>
                <br>
                <small>
                    Origem:
                    <?= Support::e($payment['origem']) ?>
                </small>
            <?php endif; ?>
        </td>

        <td>
            <?= Support::e($payment['palpite'] ?? '—') ?>
        </td>

        <td>
            <?= Support::e(
                ReportRepository::paymentMethodLabel(
                    (string)$payment['formaPagamento']
                )
            ) ?>

            <?php if (
                (int)($payment['parcelas'] ?? 1) > 1
            ): ?>
                <br>
                <small>
                    <?= (int)$payment['parcelas'] ?>x
                </small>
            <?php endif; ?>
        </td>

        <td>
            <?= Support::money((float)$payment['valor']) ?>
        </td>

        <td>
            <span class="badge <?= $payment['status'] === 'Pago'
                ? 'paid'
                : 'muted' ?>">
                <?= Support::e($payment['status']) ?>
            </span>

            <?php if (!empty($payment['provedorStatus'] ?? $payment['asaasStatus'])): ?>
                <br>
                <small class="payment-asaas-status">
                    <?= Support::e($payment['provedor'] ?? 'Asaas') ?>:
                    <?= Support::e(
                        $payment['provedorStatus']
                        ?? $payment['asaasStatus']
                    ) ?>
                </small>
            <?php endif; ?>
        </td>

        <td>
            <strong>
                <?= Support::e(
                    $payment['provedor'] ?? 'Asaas'
                ) ?>
            </strong>
            <br>

            <?php if (!empty($payment['provedorPaymentId'] ?? $payment['asaasPaymentId'])): ?>
                <small>
                    <?= Support::e(
                        $payment['provedorPaymentId']
                        ?? $payment['asaasPaymentId']
                    ) ?>
                </small>
            <?php else: ?>
                <span>—</span>

                <?php if (($payment['provedor'] ?? 'Asaas') === 'Asaas'): ?>
                    <form
                        method="post"
                        action="<?= APP_URL ?>/admin/pagamentos/reconciliar.php"
                        class="reconcile-form"
                    >
                        <input
                            type="hidden"
                            name="_csrf"
                            value="<?= Support::csrf() ?>"
                        >

                        <input
                            type="hidden"
                            name="idPagamento"
                            value="<?= (int)$payment['idPagamento'] ?>"
                        >

                        <button
                            class="btn small"
                            type="submit"
                        >
                            Reconciliar
                        </button>
                    </form>
                <?php else: ?>
                    <small>Aguardando vínculo pelo webhook.</small>
                <?php endif; ?>
            <?php endif; ?>
        </td>

        <td class="payment-error-cell">
            <?php if (
                !empty($payment['erro'])
                && str_contains(
                    (string)$payment['erro'],
                    '[SANDBOX_PIX_DISABLED]'
                )
            ): ?>
                <small>
                    Sandbox: cobrança criada no Asaas, mas esta conta
                    está com recebimentos Pix desabilitados.
                </small>
            <?php elseif (!empty($payment['erro'])): ?>
                <small>
                    <?= Support::e($payment['erro']) ?>
                </small>
            <?php else: ?>
                —
            <?php endif; ?>
        </td>

        <td>
            <?php if ($payment['status'] === 'Pago'): ?>
                <?php
                $receipt = ComprovanteService::ensureForPayment(
                    (int)$payment['idPagamento']
                );
                ?>

                <a
                    href="<?= Support::e(
                        ComprovanteService::url($receipt)
                    ) ?>"
                    target="_blank"
                >
                    Abrir
                </a>
            <?php else: ?>
                —
            <?php endif; ?>

            <?php if (
                in_array(
                    (string)$payment['status'],
                    ['Pago','ParcialmenteEstornado'],
                    true
                )
            ): ?>
                <br>
                <a
                    href="<?= APP_URL ?>/admin/pagamentos/estorno.php?id=<?= (int)$payment['idPagamento'] ?>"
                >
                    Estornar
                </a>
            <?php endif; ?>
        </td>
    </tr>
<?php endforeach; ?>

<?php if (!$items): ?>
    <tr>
        <td colspan="11">
            Nenhum pagamento encontrado para os filtros selecionados.
        </td>
    </tr>
<?php endif; ?>
