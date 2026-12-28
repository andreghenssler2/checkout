<?php

require_once __DIR__ . '/bootstrap.php';
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');

$token = strtolower(
    trim(
        (string)(
            $_GET['token']
            ?? ''
        )
    )
);

$recurrence =
    RecurringService::byToken($token);

$recoveryError = (string)(
    $_SESSION['_recorrencia_error']
    ?? ''
);
unset($_SESSION['_recorrencia_error']);

if (!$recurrence) {
    http_response_code(404);
    die('Recorrência não encontrada.');
}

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
            'Contribuição mensal'
        )
    ) ?></title>
    <?php SiteSettings::renderFavicon(); ?>
    <link
        rel="stylesheet"
        href="<?= APP_URL ?>/assets/css/app.css?v=2.3.0"
    >
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/portal.css?v=2.3.0">
</head>

<body class="pl-public bg">
<?php PortalLayout::header(''); ?>

<main id="conteudo" class="result-container">
    <?php foreach (Support::flashes() as $flash): ?>
        <div class="alert <?= Support::e($flash['type']) ?>">
            <?= Support::e($flash['message']) ?>
        </div>
    <?php endforeach; ?>

    <?php if ($recoveryError): ?>
        <div class="alert error">
            <?= Support::e($recoveryError) ?>
        </div>
    <?php endif; ?>

    <section class="panel center">
        <span class="badge <?= $recurrence['status'] === 'Ativa'
            ? 'paid'
            : 'muted' ?>">
            <?= Support::e(
                $recurrence['status']
            ) ?>
        </span>

        <h1>Contribuição mensal</h1>

        <h2>
            <?= Support::e(
                $recurrence['titulo']
            ) ?>
        </h2>

        <div class="result-value">
            <?= Support::money(
                (float)$recurrence['valor']
            ) ?>
            <small>/ mês</small>
        </div>

        <?php if (($recurrence['provedor'] ?? '') === 'Sicredi'): ?>
            <p><strong>Pix Automático · Sicredi</strong></p>
            <?php if ($recurrence['status'] === 'Aguardando'): ?>
                <p>Abra o Pix do seu banco e autorize esta contribuição mensal. Confira o recebedor, o valor e a data antes de confirmar. A autorização não gera débito imediato.</p>
                <?php $op = SicrediPix::operation((int)$recurrence['idRecorrencia']); ?>
                <?php if (!empty($op['codigoPix'])): ?>
                    <?php SicrediQr::render($op['codigoPix'], 'Código de autorização do Pix Automático'); ?>
                <?php else: ?>
                    <p>O banco ainda não disponibilizou o código de autorização.</p>
                <?php endif; ?>
                <p>A confirmação pode levar alguns minutos.</p>
                <a class="btn" href="<?= Support::e(APP_URL . '/recorrencia/' . $token) ?>">Atualizar situação</a>
            <?php elseif ($recurrence['status'] === 'Ativa'): ?>
                <p>Autorização ativa. Você pode cancelar no aplicativo do banco ou em Minha conta.</p>
            <?php else: ?>
                <p>Esta autorização não está ativa.</p>
            <?php endif; ?>
        <?php else: ?>
            <p>O Asaas gera as cobranças automaticamente conforme a recorrência mensal.</p>
        <?php endif; ?>

        <?php if (
            !empty($recurrence['proximoVencimento'])
        ): ?>
            <p>
                Próximo vencimento registrado:
                <strong>
                    <?= Support::e(
                        date(
                            'd/m/Y',
                            strtotime(
                                (string)$recurrence['proximoVencimento']
                            )
                        )
                    ) ?>
                </strong>
            </p>
        <?php endif; ?>

        <?php if (
            ($recurrence['provedor'] ?? '') === 'Asaas' && in_array(
                (string)$recurrence['status'],
                ['Atencao','Erro'],
                true
            )
        ): ?>
            <div class="alert warning recurring-recovery-warning">
                <strong>Esta contribuição precisa de atenção.</strong>
                <p>
                    <?= Support::e(
                        $recurrence['falhaMotivo']
                        ?? 'Atualize os dados do cartão para continuar.'
                    ) ?>
                </p>
            </div>

            <form
                class="recurring-recovery-form"
                method="post"
                action="<?= APP_URL ?>/recuperar-recorrencia.php"
                autocomplete="off"
            >
                <input
                    type="hidden"
                    name="_csrf"
                    value="<?= Support::csrf() ?>"
                >
                <input
                    type="hidden"
                    name="token"
                    value="<?= Support::e($token) ?>"
                >

                <h3>Atualizar cartão</h3>

                <div class="grid2">
                    <label class="full">
                        Nome no cartão*
                        <input
                            name="card_holder"
                            autocomplete="cc-name"
                            required
                        >
                    </label>

                    <label class="full">
                        Número do cartão*
                        <input
                            name="card_number"
                            inputmode="numeric"
                            autocomplete="cc-number"
                            required
                        >
                    </label>

                    <label>
                        Mês*
                        <input
                            name="card_month"
                            inputmode="numeric"
                            maxlength="2"
                            autocomplete="cc-exp-month"
                            required
                        >
                    </label>

                    <label>
                        Ano*
                        <input
                            name="card_year"
                            inputmode="numeric"
                            maxlength="4"
                            autocomplete="cc-exp-year"
                            required
                        >
                    </label>

                    <label>
                        CVV*
                        <input
                            name="card_ccv"
                            inputmode="numeric"
                            maxlength="4"
                            autocomplete="cc-csc"
                            required
                        >
                    </label>

                    <label>
                        CPF do titular*
                        <input
                            name="holder_cpf"
                            inputmode="numeric"
                            required
                        >
                    </label>

                    <label>
                        CEP*
                        <input
                            name="holder_cep"
                            inputmode="numeric"
                            required
                        >
                    </label>

                    <label>
                        Número*
                        <input
                            name="holder_numero"
                            required
                        >
                    </label>

                    <label class="full">
                        Complemento
                        <input
                            name="holder_complemento"
                        >
                    </label>

                    <label class="full">
                        Telefone / WhatsApp*
                        <input
                            name="holder_telefone"
                            inputmode="tel"
                            required
                        >
                    </label>
                </div>

                <p class="form-note">
                    Os dados do cartão são enviados ao Asaas
                    e não são armazenados pelo Checkout.
                </p>

                <button
                    class="btn primary"
                    type="submit"
                >
                    Atualizar e regularizar
                </button>
            </form>
        <?php endif; ?>

        <div class="actions">
            <a
                class="btn primary"
                href="<?= APP_URL ?>/minha-conta/"
            >
                Acessar minha conta
            </a>

            <a
                class="btn"
                href="<?= APP_URL ?>/"
            >
                Voltar ao início
            </a>
        </div>
    </section>
</main>
<?php PortalLayout::footer(); ?>
</body>
</html>
