<?php

require_once dirname(__DIR__, 2) . '/bootstrap.php';
Auth::require();

$id = (int)(
    $_GET['id']
    ?? $_POST['idPagamento']
    ?? 0
);

$payment =
    PagamentoRepository::detailsById($id);

if (!$payment) {
    http_response_code(404);
    die('Pagamento não encontrado.');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!Support::checkCsrf($_POST['_csrf'] ?? null)) {
            throw new RuntimeException(
                'Sessão expirada.'
            );
        }

        RefundService::request(
            $id,
            Support::decimal(
                $_POST['valor']
                ?? 0
            ),
            (string)(
                $_POST['motivo']
                ?? ''
            ),
            (int)(
                $_SESSION['admin_id']
                ?? 0
            ) ?: null
        );

        Support::flash(
            'success',
            'Solicitação de estorno enviada ao provedor.'
        );

        Support::redirect(
            '/admin/pagamentos/estorno.php?id='
            . $id
        );
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$remaining =
    RefundService::remaining($id);

$refunds =
    RefundService::forPayment($id);

$pageTitle = 'Estorno de pagamento';

require dirname(__DIR__) . '/_header.php';
?>

<?php if ($error): ?>
    <div class="alert error">
        <?= Support::e($error) ?>
    </div>
<?php endif; ?>

<div class="panel">
    <span class="content-type-badge">
        Estorno / reembolso
    </span>

    <h2>
        <?= Support::e(
            $payment['titulo']
        ) ?>
    </h2>

    <div class="refund-summary-grid">
        <div>
            <small>Pagador</small>
            <strong>
                <?= Support::e(
                    $payment['nome']
                ) ?>
            </strong>
        </div>

        <div>
            <small>Valor original</small>
            <strong>
                <?= Support::money(
                    (float)$payment['valor']
                ) ?>
            </strong>
        </div>

        <div>
            <small>Disponível para estorno</small>
            <strong>
                <?= Support::money(
                    $remaining
                ) ?>
            </strong>
        </div>

        <div>
            <small>Provedor</small>
            <strong>
                <?= Support::e(
                    $payment['provedor']
                    ?? 'Asaas'
                ) ?>
            </strong>
        </div>
    </div>

    <?php if ($remaining > 0): ?>
        <form method="post">
            <input
                type="hidden"
                name="_csrf"
                value="<?= Support::csrf() ?>"
            >

            <input
                type="hidden"
                name="idPagamento"
                value="<?= $id ?>"
            >

            <div class="grid2">
                <label>
                    Valor do estorno
                    <input
                        type="number"
                        name="valor"
                        step="0.01"
                        min="0.01"
                        max="<?= Support::e(
                            number_format(
                                $remaining,
                                2,
                                '.',
                                ''
                            )
                        ) ?>"
                        value="<?= Support::e(
                            number_format(
                                $remaining,
                                2,
                                '.',
                                ''
                            )
                        ) ?>"
                        required
                    >
                </label>

                <label class="full">
                    Motivo
                    <textarea
                        name="motivo"
                        rows="3"
                        maxlength="500"
                        required
                    ></textarea>
                </label>
            </div>

            <div class="alert muted">
                A solicitação será enviada diretamente ao provedor.
                O prazo de devolução varia conforme PIX, cartão ou
                boleto.
            </div>

            <button
                class="btn primary"
                type="submit"
                onclick="return confirm('Confirmar o envio deste estorno?');"
            >
                Solicitar estorno
            </button>
        </form>
    <?php else: ?>
        <div class="alert success">
            Não há saldo restante para estorno.
        </div>
    <?php endif; ?>
</div>

<div class="panel tablewrap">
    <h2>Histórico de estornos</h2>

    <table>
        <thead>
        <tr>
            <th>Data</th>
            <th>Valor</th>
            <th>Motivo</th>
            <th>Status</th>
            <th>Provedor</th>
            <th>Continuação</th>
        </tr>
        </thead>

        <tbody>
        <?php foreach ($refunds as $refund): ?>
            <tr>
                <td>
                    <?= Support::e(
                        date(
                            'd/m/Y H:i',
                            strtotime(
                                (string)$refund['criadoEm']
                            )
                        )
                    ) ?>
                </td>

                <td>
                    <?= Support::money(
                        (float)$refund['valor']
                    ) ?>
                </td>

                <td>
                    <?= Support::e(
                        $refund['motivo']
                    ) ?>
                </td>

                <td>
                    <span class="badge <?= $refund['status'] === 'Erro'
                        ? 'muted'
                        : 'paid' ?>">
                        <?= Support::e(
                            $refund['status']
                        ) ?>
                    </span>
                </td>

                <td>
                    <?= Support::e(
                        $refund['provedor']
                    ) ?>
                </td>

                <td>
                    <?php if (
                        !empty($refund['linkReembolso'])
                    ): ?>
                        <a
                            href="<?= Support::e(
                                $refund['linkReembolso']
                            ) ?>"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            Abrir formulário
                        </a>
                    <?php else: ?>
                        —
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>

        <?php if (!$refunds): ?>
            <tr>
                <td colspan="6">
                    Nenhum estorno solicitado.
                </td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
