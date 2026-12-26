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

        RecurringService::cancel(
            (int)($_POST['idRecorrencia'] ?? 0)
        );

        Support::flash(
            'success',
            'Recorrência cancelada.'
        );

        Support::redirect(
            '/admin/recorrencias/'
        );
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$items = Database::connection()->query(
    "SELECT
        r.*,
        o.titulo,
        d.nome,d.email,d.cpf,
        (
            SELECT COUNT(*)
            FROM pagamentos p
            WHERE p.idRecorrencia=r.idRecorrencia
        ) AS pagamentosGerados,
        (
            SELECT COALESCE(SUM(p.valor),0)
            FROM pagamentos p
            WHERE p.idRecorrencia=r.idRecorrencia
              AND p.status='Pago'
        ) AS recebido
     FROM ofertas_recorrencias r
     JOIN ofertas o
       ON o.idOferta=r.idOferta
     JOIN doadores d
       ON d.idDoador=r.idDoador
     ORDER BY r.criadoEm DESC"
)->fetchAll();

$pageTitle = 'Contribuições mensais';

require dirname(__DIR__) . '/_header.php';
?>

<?php if ($error): ?>
    <div class="alert error">
        <?= Support::e($error) ?>
    </div>
<?php endif; ?>

<div class="panel">
    <span class="content-type-badge">
        Recorrência
    </span>

    <h2>Contribuições mensais</h2>

    <p>
        As recorrências de cartão são administradas pelo
        Asaas. Cada cobrança mensal recebida é vinculada
        automaticamente ao histórico do Checkout pelo webhook.
    </p>
</div>

<div class="panel tablewrap">
    <table>
        <thead>
        <tr>
            <th>Contribuinte</th>
            <th>Oferta</th>
            <th>Valor mensal</th>
            <th>Status</th>
            <th>Próximo vencimento</th>
            <th>Cobranças</th>
            <th>Recebido</th>
            <th>Ação</th>
        </tr>
        </thead>

        <tbody>
        <?php foreach ($items as $item): ?>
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
                            $item['email']
                        ) ?>
                    </small>
                </td>

                <td>
                    <?= Support::e(
                        $item['titulo']
                    ) ?>
                </td>

                <td>
                    <?= Support::money(
                        (float)$item['valor']
                    ) ?>
                </td>

                <td>
                    <span class="badge <?= $item['status'] === 'Ativa'
                        ? 'paid'
                        : 'muted' ?>">
                        <?= Support::e(
                            $item['status']
                        ) ?>
                    </span>
                </td>

                <td>
                    <?= !empty($item['proximoVencimento'])
                        ? Support::e(
                            date(
                                'd/m/Y',
                                strtotime(
                                    (string)$item['proximoVencimento']
                                )
                            )
                        )
                        : '—' ?>
                </td>

                <td>
                    <?= (int)$item['pagamentosGerados'] ?>
                </td>

                <td>
                    <?= Support::money(
                        (float)$item['recebido']
                    ) ?>
                </td>

                <td>
                    <?php if ($item['status'] === 'Ativa'): ?>
                        <form
                            method="post"
                            onsubmit="return confirm('Cancelar esta recorrência?');"
                        >
                            <input
                                type="hidden"
                                name="_csrf"
                                value="<?= Support::csrf() ?>"
                            >

                            <input
                                type="hidden"
                                name="idRecorrencia"
                                value="<?= (int)$item['idRecorrencia'] ?>"
                            >

                            <button
                                class="btn small"
                                type="submit"
                            >
                                Cancelar
                            </button>
                        </form>
                    <?php else: ?>
                        —
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>

        <?php if (!$items): ?>
            <tr>
                <td colspan="8">
                    Nenhuma contribuição mensal cadastrada.
                </td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
