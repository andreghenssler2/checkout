<?php

require_once dirname(__DIR__, 2) . '/bootstrap.php';
Auth::require();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!Support::checkCsrf($_POST['_csrf'] ?? null)) {
            throw new RuntimeException(
                'Sessão expirada.'
            );
        }

        FinancialReconciliationService::save(
            (int)($_POST['idPagamento'] ?? 0),
            Support::decimal(
                $_POST['valor_creditado']
                ?? 0
            ),
            (string)(
                $_POST['observacao']
                ?? ''
            ),
            (int)(
                $_SESSION['admin_id']
                ?? 0
            ) ?: null
        );

        Support::flash(
            'success',
            'Conciliação atualizada.'
        );

        $status = (string)(
            $_GET['status']
            ?? ''
        );

        Support::redirect(
            '/admin/financeiro/conciliacao.php'
            . ($status !== ''
                ? '?status='
                    . rawurlencode($status)
                : '')
        );
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$status = (string)(
    $_GET['status']
    ?? ''
);

$items =
    FinancialReconciliationService::items(
        $status
    );

$summary =
    FinancialReconciliationService::summary();

$pageTitle = 'Conciliação financeira';

require dirname(__DIR__) . '/_header.php';
?>

<?php if ($error): ?>
    <div class="alert error">
        <?= Support::e($error) ?>
    </div>
<?php endif; ?>

<div class="stats">
    <a
        class="stat"
        href="<?= APP_URL ?>/admin/financeiro/conciliacao.php?status=Pendente"
    >
        <small>Pendentes</small>
        <strong>
            <?= (int)$summary['pendentes'] ?>
        </strong>
    </a>

    <a
        class="stat"
        href="<?= APP_URL ?>/admin/financeiro/conciliacao.php?status=Conferido"
    >
        <small>Conferidos</small>
        <strong>
            <?= (int)$summary['conferidos'] ?>
        </strong>
    </a>

    <a
        class="stat"
        href="<?= APP_URL ?>/admin/financeiro/conciliacao.php?status=Divergente"
    >
        <small>Divergentes</small>
        <strong>
            <?= (int)$summary['divergentes'] ?>
        </strong>
    </a>
</div>

<div class="panel">
    <div class="payment-admin-filter-head">
        <div>
            <h2>Conferência de créditos</h2>
            <p>
                Informe o valor realmente creditado pelo provedor.
                O sistema compara com o líquido registrado.
            </p>
        </div>

        <a
            class="btn"
            href="<?= APP_URL ?>/admin/financeiro/conciliacao.php"
        >
            Todos
        </a>
    </div>
</div>

<div class="panel tablewrap">
    <table>
        <thead>
        <tr>
            <th>Pagamento</th>
            <th>Campanha</th>
            <th>Provedor</th>
            <th>Bruto</th>
            <th>Líquido esperado</th>
            <th>Creditado</th>
            <th>Diferença</th>
            <th>Status</th>
            <th>Conferir</th>
        </tr>
        </thead>

        <tbody>
        <?php foreach ($items as $item): ?>
            <?php
            $expected =
                $item['valorLiquido'] !== null
                    ? (float)$item['valorLiquido']
                    : (
                        (float)$item['valor']
                        - (float)($item['taxa'] ?? 0)
                    );
            ?>
            <tr>
                <td>
                    <strong>
                        <?= Support::e(
                            $item['nome']
                        ) ?>
                    </strong>
                    <br>
                    <small>
                        <?= Support::e(
                            date(
                                'd/m/Y',
                                strtotime(
                                    (string)(
                                        $item['dataPagamento']
                                        ?: $item['criadoEm']
                                    )
                                )
                            )
                        ) ?>
                    </small>
                </td>

                <td>
                    <?= Support::e(
                        $item['titulo']
                        ?? '—'
                    ) ?>
                </td>

                <td>
                    <?= Support::e(
                        $item['provedor']
                    ) ?>
                </td>

                <td>
                    <?= Support::money(
                        (float)$item['valor']
                    ) ?>
                </td>

                <td>
                    <?= Support::money(
                        $expected
                    ) ?>
                </td>

                <td>
                    <?= $item['valorCreditado'] !== null
                        ? Support::money(
                            (float)$item['valorCreditado']
                        )
                        : '—' ?>
                </td>

                <td>
                    <?= $item['diferenca'] !== null
                        ? Support::money(
                            (float)$item['diferenca']
                        )
                        : '—' ?>
                </td>

                <td>
                    <span class="badge <?= $item['conciliacaoStatus'] === 'Conferido'
                        ? 'paid'
                        : 'muted' ?>">
                        <?= Support::e(
                            $item['conciliacaoStatus']
                        ) ?>
                    </span>
                </td>

                <td>
                    <form
                        method="post"
                        class="reconciliation-inline"
                    >
                        <input
                            type="hidden"
                            name="_csrf"
                            value="<?= Support::csrf() ?>"
                        >

                        <input
                            type="hidden"
                            name="idPagamento"
                            value="<?= (int)$item['idPagamento'] ?>"
                        >

                        <input
                            type="number"
                            step="0.01"
                            min="0"
                            name="valor_creditado"
                            placeholder="Valor creditado"
                            value="<?= $item['valorCreditado'] !== null
                                ? Support::e(
                                    number_format(
                                        (float)$item['valorCreditado'],
                                        2,
                                        '.',
                                        ''
                                    )
                                )
                                : '' ?>"
                            required
                        >

                        <input
                            name="observacao"
                            maxlength="600"
                            placeholder="Observação"
                            value="<?= Support::e(
                                $item['observacao']
                                ?? ''
                            ) ?>"
                        >

                        <button
                            class="btn small"
                            type="submit"
                        >
                            Conferir
                        </button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>

        <?php if (!$items): ?>
            <tr>
                <td colspan="9">
                    Nenhum pagamento encontrado.
                </td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
