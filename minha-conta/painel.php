<?php

require_once dirname(__DIR__) . '/bootstrap.php';

DonorPortalService::requireLogin();

$donor = DonorPortalService::donor();

if (!$donor) {
    DonorPortalService::logout();
    Support::redirect('/minha-conta/');
}

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && ($_POST['acao'] ?? '') === 'cancelar_recorrencia'
) {
    try {
        if (!Support::checkCsrf($_POST['_csrf'] ?? null)) {
            throw new RuntimeException(
                'Sessão expirada.'
            );
        }

        RecurringService::cancel(
            (int)($_POST['idRecorrencia'] ?? 0),
            (int)$donor['idDoador']
        );

        Support::flash(
            'success',
            'Contribuição mensal cancelada.'
        );

        Support::redirect(
            '/minha-conta/painel.php'
        );
    } catch (Throwable $e) {
        Support::flash(
            'error',
            $e->getMessage()
        );

        Support::redirect(
            '/minha-conta/painel.php'
        );
    }
}

$payments = DonorPortalService::payments();
$recurrences =
    DonorPortalService::recurrences();

?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta
        name="viewport"
        content="width=device-width,initial-scale=1"
    >
    <title><?= Support::e(
        SiteSettings::pageTitle(
            'Minha conta'
        )
    ) ?></title>
    <?php SiteSettings::renderFavicon(); ?>
    <link
        rel="stylesheet"
        href="<?= APP_URL ?>/assets/css/app.css?v=2.1.5"
    >
</head>

<body class="bg">
<header class="public-head">
    <a href="<?= APP_URL ?>/">
        <strong><?= Support::e(
            SiteSettings::title()
        ) ?></strong>
    </a>

    <a
        class="public-account-link"
        href="<?= APP_URL ?>/minha-conta/logout.php"
    >
        Sair
    </a>
</header>

<main class="public-container donor-portal">
    <?php foreach (Support::flashes() as $flash): ?>
        <div class="alert <?= Support::e(
            $flash['type']
        ) ?>">
            <?= Support::e($flash['message']) ?>
        </div>
    <?php endforeach; ?>

    <section class="panel donor-portal-head">
        <span class="content-type-badge">
            Área do contribuinte
        </span>

        <h1>
            Olá,
            <?= Support::e(
                (string)$donor['nome']
            ) ?>
        </h1>

        <p>
            Aqui você encontra seus pagamentos,
            comprovantes e contribuições mensais.
        </p>
    </section>

    <section class="panel">
        <h2>Contribuições mensais</h2>

        <?php if ($recurrences): ?>
            <div class="portal-card-list">
                <?php foreach (
                    $recurrences
                    as $recurrence
                ): ?>
                    <article class="portal-item">
                        <div>
                            <strong>
                                <?= Support::e(
                                    $recurrence['titulo']
                                ) ?>
                            </strong>

                            <small>
                                <?= Support::money(
                                    (float)$recurrence['valor']
                                ) ?>
                                por mês
                            </small>
                        </div>

                        <span class="badge <?= $recurrence['status'] === 'Ativa'
                            ? 'paid'
                            : 'muted' ?>">
                            <?= Support::e(
                                $recurrence['status']
                            ) ?>
                        </span>

                        <?php if (
                            $recurrence['status']
                            === 'Ativa'
                        ): ?>
                            <form
                                method="post"
                                onsubmit="return confirm('Cancelar esta contribuição mensal?');"
                            >
                                <input
                                    type="hidden"
                                    name="_csrf"
                                    value="<?= Support::csrf() ?>"
                                >

                                <input
                                    type="hidden"
                                    name="acao"
                                    value="cancelar_recorrencia"
                                >

                                <input
                                    type="hidden"
                                    name="idRecorrencia"
                                    value="<?= (int)$recurrence['idRecorrencia'] ?>"
                                >

                                <button
                                    class="btn small"
                                    type="submit"
                                >
                                    Cancelar mensalidade
                                </button>
                            </form>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p>
                Você não possui contribuições mensais.
            </p>
        <?php endif; ?>
    </section>

    <section class="panel tablewrap">
        <h2>Pagamentos</h2>

        <table>
            <thead>
            <tr>
                <th>Data</th>
                <th>Tipo</th>
                <th>Campanha</th>
                <th>Forma</th>
                <th>Valor</th>
                <th>Status</th>
                <th>Pagamento</th>
                <th>Comprovante</th>
            </tr>
            </thead>

            <tbody>
            <?php foreach ($payments as $payment): ?>
                <tr>
                    <td>
                        <?= Support::e(
                            date(
                                'd/m/Y H:i',
                                strtotime(
                                    (string)$payment['criadoEm']
                                )
                            )
                        ) ?>
                    </td>

                    <td>
                        <?= Support::e(
                            $payment['tipo']
                        ) ?>
                    </td>

                    <td>
                        <?= Support::e(
                            $payment['titulo']
                            ?? '—'
                        ) ?>
                    </td>

                    <td>
                        <?= Support::e(
                            ReportRepository::paymentMethodLabel(
                                (string)$payment['formaPagamento']
                            )
                        ) ?>

                        <?php if (
                            (int)($payment['parcelas'] ?? 1)
                            > 1
                        ): ?>
                            <small>
                                <?= (int)$payment['parcelas'] ?>x
                            </small>
                        <?php endif; ?>
                    </td>

                    <td>
                        <?= Support::money(
                            (float)$payment['valor']
                        ) ?>
                    </td>

                    <td>
                        <span class="badge <?= $payment['status'] === 'Pago'
                            ? 'paid'
                            : 'muted' ?>">
                            <?= Support::e(
                                $payment['status']
                            ) ?>
                        </span>
                    </td>

                    <td>
                        <a
                            href="<?= APP_URL ?>/pagamento/<?= rawurlencode(
                                (string)$payment['codigo']
                            ) ?>"
                        >
                            Abrir
                        </a>
                    </td>

                    <td>
                        <?php if (
                            !empty(
                                $payment['comprovanteToken']
                            )
                        ): ?>
                            <a
                                href="<?= APP_URL ?>/comprovante/<?= rawurlencode(
                                    (string)$payment['comprovanteToken']
                                ) ?>"
                                target="_blank"
                            >
                                <?= Support::e(
                                    $payment['comprovanteNumero']
                                    ?? 'Abrir'
                                ) ?>
                            </a>
                        <?php elseif (
                            $payment['status'] === 'Pago'
                        ): ?>
                            <?php
                            $receipt =
                                ComprovanteService::ensureForPayment(
                                    (int)$payment['idPagamento']
                                );
                            ?>
                            <a
                                href="<?= Support::e(
                                    ComprovanteService::url(
                                        $receipt
                                    )
                                ) ?>"
                                target="_blank"
                            >
                                Abrir
                            </a>
                        <?php else: ?>
                            —
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>

            <?php if (!$payments): ?>
                <tr>
                    <td colspan="8">
                        Nenhum pagamento encontrado.
                    </td>
                </tr>
            <?php endif; ?>
            </tbody>
        </table>
    </section>
</main>
</body>
</html>
