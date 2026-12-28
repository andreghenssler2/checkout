<?php
require_once __DIR__ . '/bootstrap.php';

$slug = trim((string)($_GET['slug'] ?? ''));
$offer = OfertaRepository::bySlug($slug);

if (!$offer) {
    $offerAnyStatus = $slug !== ''
        ? OfertaRepository::bySlug($slug, false)
        : null;

    AvailabilityPage::render('oferta', $offerAnyStatus);
}

$min = SiteSettings::minimumOffer($offer);
$values = array_values(array_filter(
    OfertaRepository::values((int)$offer['idOferta']),
    static fn (array $option): bool => (float)$option['valor'] >= $min
));
$hasAmount = $values || !empty($offer['permitir_valor_livre']);
$checkoutError = (string)($_SESSION['_checkout_error'] ?? '');
unset($_SESSION['_checkout_error']);

$boleto = BoletoOfertaService::disponibilidade($offer);
$boletoDisponivel = (bool)$boleto['disponivel'];

$pixProvider =
    PaymentGatewaySettings::providerFor('PIX');

$cartaoProvider =
    PaymentGatewaySettings::providerFor('Cartao');

$boletoProvider =
    PaymentGatewaySettings::providerFor('Boleto');

$pixStatus = PixAvailabilityService::status(true);

$temPixConfigurado =
    !empty($offer['pix_ativo']);

$temPix = $temPixConfigurado
    && PixAvailabilityService::checkoutAvailable();

$temCartaoConfigurado =
    !empty($offer['cartao_ativo']);

$temCartao = $temCartaoConfigurado
    && PaymentGatewayManager::configuredFor(
        'Cartao'
    );

$boletoGatewayConfigurado =
    PaymentGatewayManager::configuredFor(
        'Boleto'
    );

$temBoleto = $boletoDisponivel
    && $boletoGatewayConfigurado;

$boletoExigeEndereco =
    $temBoleto
    && in_array($boletoProvider, ['PagBank','Sicredi'], true);

$temAuto = SicrediPix::available($offer);
if ($temBoleto && $boletoProvider === 'Sicredi') {
    $_SESSION['sicredi_boleto'][(int)$offer['idOferta']] = bin2hex(random_bytes(20));
}
if ($temAuto) {
    $_SESSION['sicredi_pix'][(int)$offer['idOferta']] = bin2hex(random_bytes(20));
    $primeiroPix = SicrediPix::first();
}
$temFormaDisponivel =
    $temPix || $temCartao || $temBoleto || $temAuto;

$formaInicial = $temPix
    ? 'PIX'
    : ($temCartao ? 'Cartao' : ($temBoleto ? 'Boleto' : ($temAuto ? 'PixAutomatico' : '')));

$source = MarketingService::sanitizeSource(
    $_GET['origem'] ?? null
);

if (class_exists(FunnelService::class)) {
    FunnelService::track(
        'Oferta',
        (int)$offer['idOferta'],
        'Visualizacao',
        $source
    );
}

$prefill = class_exists(DuplicatePaymentService::class)
    ? DuplicatePaymentService::prefill('Oferta', (int)$offer['idOferta'])
    : [];

$prefillValue = isset($prefill['valor'])
    ? round((float)$prefill['valor'], 2)
    : null;

if ($prefillValue !== null && $prefillValue < $min) {
    $prefillValue = null;
}
$prefillFixed = false;

if ($prefillValue !== null) {
    foreach ($values as $configuredValue) {
        if (
            abs(
                (float)$configuredValue['valor']
                - $prefillValue
            ) < 0.005
        ) {
            $prefillFixed = true;
            break;
        }
    }
}

if (!$prefillFixed && empty($offer['permitir_valor_livre'])) {
    $prefillValue = null;
}
$prefillMethod = (string)(
    $prefill['formaPagamento']
    ?? ''
);

if (
    ($prefillMethod === 'PIX' && $temPix)
    || ($prefillMethod === 'PixAutomatico' && $temAuto)
    || ($prefillMethod === 'Cartao' && $temCartao)
    || ($prefillMethod === 'Boleto' && $temBoleto)
) {
    $formaInicial = $prefillMethod;
}

$checkoutWarning = (string)(
    $_SESSION['_checkout_warning']
    ?? ''
);
unset($_SESSION['_checkout_warning']);

$raised = OfertaRepository::amountRaised(
    (int)$offer['idOferta']
);

$target = max(
    0,
    (float)($offer['meta_arrecadacao'] ?? 0)
);

$targetPercent = $target > 0
    ? min(
        100,
        round(
            ($raised / $target) * 100,
            1
        )
    )
    : 0;

$maxInstallments = max(
    1,
    min(
        12,
        (int)($offer['parcelas_maximas'] ?? 1)
    )
);

$recurringAvailable =
    !empty($offer['recorrencia_ativa'])
    && $temCartao
    && $cartaoProvider === 'Asaas';

$futureStart = null;

if (!empty($offer['data_inicio'])) {
    try {
        $startDate = new DateTimeImmutable(
            (string)$offer['data_inicio'],
            new DateTimeZone(APP_TIMEZONE)
        );

        $now = new DateTimeImmutable(
            'now',
            new DateTimeZone(APP_TIMEZONE)
        );

        if ($startDate > $now) {
            $futureStart = $startDate;
        }
    } catch (Throwable) {
        $futureStart = null;
    }
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= Support::e(
        SiteSettings::pageTitle(
            (string)$offer['titulo']
        )
    ) ?></title>

    <meta
        name="description"
        content="<?= Support::e(
            SiteSettings::description()
        ) ?>"
    >

    <?php SiteSettings::renderFavicon(); ?>

    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/app.css?v=2.3.0">
    <?= AnalyticsService::renderHead() ?>
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/portal.css?v=2.3.0">
</head>
<body class="pl-public bg">

<?php PortalLayout::header('home'); ?>

<main id="conteudo" class="checkout-wrap pl-donation">
    <div class="pl-checkout-heading">
        <a href="<?= APP_URL ?>/"><?= PortalLayout::icon('back') ?> Voltar às ofertas</a>
        <h1>Faça sua oferta</h1>
    </div>
    <?php if (!$hasAmount): ?>
        <section class="checkout-main panel">
            <h2>Oferta temporariamente indisponível</h2>
            <p>Não há valores disponíveis para esta oferta no momento.</p>
            <a class="btn primary" href="<?= APP_URL ?>/">Ver outras ofertas</a>
        </section>
    <?php else: ?>
    <form
        class="checkout-main panel"
        action="<?= APP_URL ?>/processar.php"
        method="post"
        autocomplete="on"
    >
        <input type="hidden" name="_csrf" value="<?= Support::csrf() ?>">
        <input type="hidden" name="idOferta" value="<?= (int)$offer['idOferta'] ?>">

        <input
            type="hidden"
            name="origem"
            value="<?= Support::e($source ?? '') ?>"
        >

        <input
            type="text"
            name="website"
            value=""
            tabindex="-1"
            autocomplete="off"
            class="honeypot-field"
            aria-hidden="true"
        >

        <?php if ($checkoutError): ?>
            <div class="alert error"><?= Support::e($checkoutError) ?></div>
        <?php endif; ?>

        <?php if ($checkoutWarning): ?>
            <div class="alert warning">
                <?= Support::e($checkoutWarning) ?>
            </div>
        <?php endif; ?>

        <h2>Escolha o valor da oferta</h2>

        <p class="form-note" id="offerMinimumNote">
            Valor mínimo da oferta <strong><?= Support::money($min) ?></strong>
        </p>

        <?php if ($values): ?>
        <div class="amounts">
            <?php foreach ($values as $i => $value): ?>
                <label class="amount-option">
                    <input
                        type="radio"
                        name="valor_escolhido"
                        value="<?= number_format((float)$value['valor'], 2, '.', '') ?>"
                        <?= (
                            $prefillFixed
                                ? abs(
                                    (float)$value['valor']
                                    - (float)$prefillValue
                                ) < 0.005
                                : (
                                    $prefillValue === null
                                    && $i === 0
                                )
                        ) ? 'checked' : '' ?>
                    >
                    <span><?= Support::money((float)$value['valor']) ?></span>
                </label>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if (!empty($offer['permitir_valor_livre'])): ?>
            <label>
                <?= $values ? 'Ou digite outro valor' : 'Digite o valor da oferta' ?>
                <input
                    id="valorLivre"
                    name="valor_livre"
                    data-offer-minimum="<?= number_format($min, 2, '.', '') ?>"
                    aria-describedby="offerMinimumNote offerAmountError"
                    maxlength="13"
                    <?= !$values ? 'required' : '' ?>
                    inputmode="decimal"
                    placeholder="Mínimo <?= Support::money($min) ?>"
                    value="<?= (
                        $prefillValue !== null
                        && !$prefillFixed
                    )
                        ? Support::e(
                            number_format(
                                $prefillValue,
                                2,
                                ',',
                                ''
                            )
                        )
                        : '' ?>"
                >
            </label>
            <small id="offerAmountError" role="status" style="color:var(--brand)" hidden></small>
        <?php endif; ?>

        <h2>Dados da pessoa pagadora</h2>

        <div class="grid2">
            <label>
                Nome completo*
                <input
                    name="nome"
                    autocomplete="name"
                    value="<?= Support::e($prefill['nome'] ?? '') ?>"
                    required
                >
            </label>

            <label>
                CPF*
                <input
                    name="cpf"
                    inputmode="numeric"
                    autocomplete="off"
                    maxlength="14"
                    value="<?= Support::e($prefill['cpf'] ?? '') ?>"
                    required
                >
            </label>

            <label>
                E-mail*
                <input
                    type="email"
                    name="email"
                    autocomplete="email"
                    value="<?= Support::e($prefill['email'] ?? '') ?>"
                    required
                >
            </label>

            <label>
                Telefone*
                <input
                    name="telefone"
                    inputmode="tel"
                    autocomplete="tel"
                    value="<?= Support::e($prefill['telefone'] ?? '') ?>"
                    required
                >
            </label>
        </div>

        <?php if (!empty($offer['permitir_anonimo'])): ?>
            <label class="anonymous-contribution-option">
                <input
                    type="checkbox"
                    name="anonimo"
                    value="1"
                    <?= !empty($prefill['anonimo'])
                        ? 'checked'
                        : '' ?>
                >
                <span>
                    <strong>Contribuição anônima</strong>
                    <small>
                        Seus dados continuam sendo usados somente para
                        processar o pagamento e controles internos.
                    </small>
                </span>
            </label>
        <?php endif; ?>

        <h2>Escolha a forma de pagamento</h2>

        <?php if ($temBoleto && $boletoProvider === 'Sicredi'): ?>
            <input type="hidden" name="pedido_boleto" value="<?= Support::e($_SESSION['sicredi_boleto'][(int)$offer['idOferta']]) ?>">
        <?php endif; ?>
        <div class="payment-methods">
            <?php if ($temPix): ?>
                <label>
                    <input
                        type="radio"
                        name="formaPagamento"
                        value="PIX"
                        <?= $formaInicial === 'PIX' ? 'checked' : '' ?>
                    >
                    <span><?= PortalLayout::icon('pix') ?> <b>Pix</b></span>
                </label>
            <?php endif; ?>

            <?php if ($temPixConfigurado && !$temPix): ?>
                <div class="payment-method-disabled">
                    <span><?= PortalLayout::icon('pix') ?> <b>PIX indisponível</b></span>
                    <small>
                        O provedor PIX configurado
                        (<?= Support::e($pixProvider) ?>)
                        não está disponível neste momento.
                    </small>
                </div>
            <?php endif; ?>

            <?php if ($temAuto): ?>
                <label>
                    <input type="radio" name="formaPagamento" value="PixAutomatico"
                        <?= $formaInicial === 'PixAutomatico' ? 'checked' : '' ?>>
                    <span><?= PortalLayout::icon('pix') ?> <b>Pix Automático</b></span>
                </label>
            <?php endif; ?>
            <?php if ($temCartao): ?>
                <label>
                    <input
                        type="radio"
                        name="formaPagamento"
                        value="Cartao"
                        <?= $formaInicial === 'Cartao' ? 'checked' : '' ?>
                    >
                    <span><?= PortalLayout::icon('card') ?> <b>Cartão de crédito</b></span>
                </label>
            <?php endif; ?>

            <?php if ($temBoleto): ?>
                <label>
                    <input
                        type="radio"
                        name="formaPagamento"
                        value="Boleto"
                        <?= $formaInicial === 'Boleto' ? 'checked' : '' ?>
                    >
                    <span><?= PortalLayout::icon('boleto') ?> <b><?= $boletoProvider === 'Sicredi' ? 'Boleto + Pix' : 'Boleto' ?></b></span>
                </label>
            <?php elseif (!empty($offer['boleto_ativo'])): ?>
                <div class="payment-method-disabled">
                    <span><?= PortalLayout::icon('boleto') ?> <b>Boleto indisponível</b></span>
                    <small>
                        <?= Support::e(
                            !$boletoDisponivel
                                ? (string)$boleto['motivo']
                                : 'O provedor de Boleto configurado ('
                                    . $boletoProvider
                                    . ') ainda não está configurado/ativo.'
                        ) ?>
                    </small>
                </div>
            <?php endif; ?>
        </div>

        <?php if (!$temFormaDisponivel): ?>
            <div class="alert error">
                Nenhuma forma de pagamento está disponível para esta oferta neste momento.
            </div>
        <?php endif; ?>

        <?php if ($temAuto): ?>
            <div id="pixAutoInfo" class="payment-info hidden">
                <div>
                    <strong>Oferta mensal de <span id="pixAutoValor"></span></strong>
                    <p>Autorize no aplicativo do seu banco. Hoje não haverá débito. O primeiro vencimento previsto é
                        <b><?= date('d/m/Y', strtotime($primeiroPix)) ?></b>.
                        Autorizações tardias podem passar para o mês seguinte.
                        <?php if (!empty($offer['data_fim'])): ?>
                            As cobranças vão até <?= date('d/m/Y', strtotime($offer['data_fim'])) ?>.
                        <?php endif; ?>
                        Você pode cancelar pelo banco ou em Minha conta.</p>
                    <input type="hidden" name="primeiro_pix" value="<?= $primeiroPix ?>">
                    <input type="hidden" name="pedido_pix" value="<?= Support::e($_SESSION['sicredi_pix'][(int)$offer['idOferta']]) ?>">
                    <label class="privacy-consent-option">
                        <input type="checkbox" id="pixAutoConsent" name="autorizar_pix" value="1" disabled>
                        <span>Quero contribuir todo mês com o valor selecionado pelo Pix Automático.</span>
                    </label>
                </div>
            </div>
        <?php endif; ?>

        <div id="pixMessage" class="payment-info pix-payment-info hidden">
            <span class="payment-info-icon" aria-hidden="true"><?= PortalLayout::icon('pix') ?></span>
            <div>
                <strong>Pagamento via Pix</strong>
                <p>
                    O QR Code e o código Pix Copia e Cola serão exibidos após
                    clicar no botão <b>Pagar agora</b>.
                </p>
                <p class="pix-validity-note">
                    <strong>Validade:</strong>
                    a chave Pix Copia e Cola tem validade de 1 hora após a geração.
                </p>
            </div>
        </div>

        <div id="boletoMessage" class="payment-info boleto-payment-info hidden">
            <span class="payment-info-icon" aria-hidden="true"><?= PortalLayout::icon('boleto') ?></span>
            <div>
                <strong>Pagamento via Boleto</strong>
                <p>
                    O boleto e a linha digitável serão exibidos após clicar em
                    <b>Pagar agora</b>.
                </p>
                <p>
                    Vencimento previsto:
                    <b><?= Support::e(BoletoOfertaService::vencimentoFormatado($boleto['vencimento'])) ?></b>.
                </p>
            </div>
        </div>

<?php if (in_array($boletoProvider, ['PagBank','Sicredi'], true)): ?>
    <div
        id="pagbankBoletoAddress"
        class="pagbank-boleto-address hidden"
    >
        <h3>Endereço para o boleto <?= Support::e($boletoProvider) ?></h3>

        <p class="section-help">
            Informe o endereço completo do pagador para
            emitir o boleto.
        </p>

        <div class="grid2">
            <label>
                CEP*
                <input
                    name="pagbank_cep"
                    inputmode="numeric"
                    autocomplete="postal-code"
                    maxlength="9"
                >
            </label>

            <label>
                Estado (UF)*
                <input
                    name="pagbank_estado"
                    maxlength="2"
                    autocomplete="address-level1"
                    placeholder="RS"
                >
            </label>

            <label class="full">
                Logradouro*
                <input
                    name="pagbank_logradouro"
                    autocomplete="address-line1"
                >
            </label>

            <label>
                Número*
                <input
                    name="pagbank_numero"
                    autocomplete="address-line2"
                >
            </label>

            <label>
                Bairro*
                <input
                    name="pagbank_bairro"
                    autocomplete="address-level3"
                >
            </label>

            <label>
                Cidade*
                <input
                    name="pagbank_cidade"
                    autocomplete="address-level2"
                >
            </label>

            <label>
                Complemento
                <input
                    name="pagbank_complemento"
                    autocomplete="address-line3"
                >
            </label>
        </div>
    </div>
<?php endif; ?>

        <div id="cardFields" class="card-fields hidden">
            <h3>Dados do cartão</h3>

            <div class="grid2">
                <label class="full">
                    Nome no cartão*
                    <input name="card_holder" autocomplete="cc-name">
                </label>

                <label class="full">
                    Número do cartão*
                    <input
                        name="card_number"
                        inputmode="numeric"
                        autocomplete="cc-number"
                        maxlength="23"
                    >
                </label>

                <label>
                    Mês*
                    <select name="card_month">
                        <option value="">Mês</option>
                        <?php for ($m = 1; $m <= 12; $m++): ?>
                            <option value="<?= $m ?>">
                                <?= str_pad((string)$m, 2, '0', STR_PAD_LEFT) ?>
                            </option>
                        <?php endfor; ?>
                    </select>
                </label>

                <label>
                    Ano*
                    <select name="card_year">
                        <option value="">Ano</option>
                        <?php for ($y = (int)date('Y'); $y <= (int)date('Y') + 15; $y++): ?>
                            <option><?= $y ?></option>
                        <?php endfor; ?>
                    </select>
                </label>

                <label>
                    CVV*
                    <input
                        name="card_ccv"
                        inputmode="numeric"
                        autocomplete="cc-csc"
                        maxlength="4"
                    >
                </label>

                <label>
                    CPF do titular*
                    <input name="holder_cpf" inputmode="numeric">
                </label>

                <?php if ($cartaoProvider === 'Asaas'): ?>
                    <label>
                        CEP*
                        <input
                            name="holder_cep"
                            inputmode="numeric"
                            autocomplete="postal-code"
                        >
                    </label>

                    <label>
                        Número*
                        <input
                            name="holder_numero"
                            autocomplete="address-line2"
                        >
                    </label>

                    <label class="full">
                        Complemento
                        <input name="holder_complemento">
                    </label>
                <?php else: ?>
                    <input
                        type="hidden"
                        name="pagbank_encrypted_card"
                        id="pagbankEncryptedCard"
                        value=""
                    >
                <?php endif; ?>
            </div>

            <?php if (
                $cartaoProvider === 'PagBank'
                && PagBankSettings::activeEnvironment() === 'sandbox'
            ): ?>
                <div class="pagbank-sandbox-card-note">
                    <strong>Ambiente Sandbox PagBank</strong>
                    <p>
                        Use somente cartões de teste PagBank.
                        Exemplo aprovado:
                        <code>4539620659922097</code>,
                        validade <code>12/2026</code>,
                        CVV <code>123</code>.
                    </p>
                </div>
            <?php endif; ?>

            <?php if ($maxInstallments > 1): ?>
                <label class="card-installments-field">
                    Parcelamento

                    <select
                        name="parcelas"
                        id="cardInstallments"
                    >
                        <?php for ($i = 1; $i <= $maxInstallments; $i++): ?>
                            <option value="<?= $i ?>">
                                <?= $i ?>x
                            </option>
                        <?php endfor; ?>
                    </select>

                    <small
                        id="installmentAvailability"
                        class="installment-availability"
                    >
                        O número de parcelas é liberado conforme
                        o valor da contribuição.
                    </small>
                </label>
            <?php else: ?>
                <input
                    type="hidden"
                    name="parcelas"
                    value="1"
                >
            <?php endif; ?>

            <?php if ($recurringAvailable): ?>
                <label class="recurring-offer-option">
                    <input
                        type="checkbox"
                        name="recorrente"
                        value="1"
                        id="recurringOffer"
                    >

                    <span>
                        <strong>
                            Tornar esta contribuição mensal
                        </strong>

                        <small>
                            O mesmo valor será cobrado mensalmente
                            no cartão pelo Asaas até o cancelamento.
                        </small>
                    </span>
                </label>
            <?php elseif (!empty($offer['recorrencia_ativa']) && !$temAuto): ?>
                <div class="payment-info recurring-unavailable-note">
                    A contribuição mensal está configurada para esta
                    Oferta, mas exige que o Cartão de Crédito esteja
                    usando o provedor Asaas.
                </div>
            <?php endif; ?>

            <p class="privacy">
                <?php if ($cartaoProvider === 'PagBank'): ?>
                    Número, validade e CVV são criptografados no navegador
                    pelo SDK do PagBank. O Checkout envia ao servidor apenas
                    o cartão criptografado e não grava os dados sensíveis.
                <?php else: ?>
                    Os dados do cartão são enviados ao provedor
                    <?= Support::e($cartaoProvider) ?> para processamento
                    e não são gravados pelo sistema.
                <?php endif; ?>
            </p>
        </div>

        <?php if (SiteSettings::privacyConsentRequired()): ?>
            <label class="privacy-consent-option">
                <input
                    type="checkbox"
                    name="aceite_privacidade"
                    value="1"
                    required
                >
                <span>
                    Li e aceito a
                    <a
                        href="<?= APP_URL ?>/privacidade"
                        target="_blank"
                    >
                        Política de Privacidade
                    </a>
                    (versão
                    <?= Support::e(
                        SiteSettings::privacyVersion()
                    ) ?>).
                </span>
            </label>
        <?php endif; ?>

        <?php $sicrediNotice=($temAuto || ($temBoleto && $boletoProvider==='Sicredi')) && TransparencyNotice::isVisible()
            ? SicrediSettings::receiverNotice() : ''; ?>
        <?php if ($sicrediNotice!==''): ?>
            <div id="defaultNotice"><?php TransparencyNotice::render(); ?></div>
            <section id="sicrediNotice" class="transparency-box hidden">
                <div class="transparency-content"><h3>Transparência sobre os pagamentos</h3>
                    <p><?= Support::e($sicrediNotice) ?></p>
                </div>
            </section>
        <?php else: ?>
            <?php TransparencyNotice::render(); ?>
        <?php endif; ?>

        <div class="checkout-primary-actions">
            <button
                class="btn primary paybtn"
            type="submit"
            <?= !$temFormaDisponivel ? 'disabled' : '' ?>
            >
                <span id="offerSubmitLabel">Pagar agora</span> <?= PortalLayout::icon('arrow') ?>
            </button>

        </div>
    </form>
    <?php endif; ?>

    <aside class="checkout-summary panel">
        <?php if (!empty($offer['imagem'])): ?>
            <img
                src="<?= APP_URL ?>/<?= Support::e($offer['imagem']) ?>"
                alt="<?= Support::e($offer['titulo']) ?>"
            >
        <?php else: ?>
            <?= PortalLayout::cover(OfertaRepository::categoryLabel($offer['categoria'] ?? null)) ?>
        <?php endif; ?>

        <span class="content-type-badge">
            Oferta <?= Support::e(
                OfertaRepository::categoryLabel(
                    $offer['categoria'] ?? 'Local'
                )
            ) ?>
        </span>

        <h2>Oferta selecionada</h2>
        <h3><?= Support::e($offer['titulo']) ?></h3>

        <?php if (!empty($offer['prestacao_publica'])): ?>
            <a
                class="btn small"
                href="<?= APP_URL ?>/prestacao/<?= Support::e(
                    $offer['slug']
                ) ?>"
                target="_blank"
            >
                Ver prestação de contas
            </a>
        <?php endif; ?>

        <?php if (!empty($offer['data_inicio']) || !empty($offer['data_fim'])): ?>
            <p>
                <?= Support::e(
                    $offer['data_inicio']
                        ? date('d/m/Y', strtotime($offer['data_inicio']))
                        : ''
                ) ?>
                <?= $offer['data_inicio'] && $offer['data_fim'] ? ' – ' : '' ?>
                <?= Support::e(
                    $offer['data_fim']
                        ? date('d/m/Y', strtotime($offer['data_fim']))
                        : ''
                ) ?>
            </p>
        <?php endif; ?>

        <?php if (
            !empty($offer['meta_publica'])
            && $target > 0
        ): ?>
            <div class="public-goal">
                <div class="public-goal-head">
                    <strong>Meta de arrecadação</strong>
                    <span>
                        <?= Support::money($raised) ?>
                        de
                        <?= Support::money($target) ?>
                    </span>
                </div>

                <div
                    class="public-goal-track"
                    role="progressbar"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-valuenow="<?= Support::e($targetPercent) ?>"
                >
                    <span
                        style="width:<?= Support::e($targetPercent) ?>%"
                    ></span>
                </div>

                <small>
                    <?= Support::e(
                        number_format(
                            $targetPercent,
                            1,
                            ',',
                            '.'
                        )
                    ) ?>% da meta
                </small>
            </div>
        <?php endif; ?>

        <?php if ($hasAmount): ?>
        <hr>

        <div class="total" aria-live="polite" aria-atomic="true">
            <strong>Total</strong>
            <span id="summaryTotal">
                <?= Support::money($prefillValue ?? (float)($values[0]['valor'] ?? 0)) ?>
            </span>
        </div>

        <?php if ($futureStart instanceof DateTimeImmutable): ?>
            <div class="future-offer-donation-notice summary-notice">
                <span class="content-type-badge">
                    Doações antecipadas abertas
                </span>

                <strong>
                    Esta Oferta está programada para
                    <?= Support::e(
                        $futureStart->format('d/m/Y')
                    ) ?>,
                    mas já pode receber doações.
                </strong>

                <p>
                    A data inicial organiza a campanha no calendário.
                    Você pode contribuir normalmente agora.
                </p>
            </div>
        <?php endif; ?>
        <?php endif; ?>
    </aside>
</main>

<script>
window.offerMin = <?= json_encode($min) ?>;
window.checkoutBoletoRequiresAddress =
    <?= $boletoExigeEndereco ? 'true' : 'false' ?>;
window.checkoutBoletoProvider =
    <?= json_encode($boletoProvider) ?>;
window.checkoutCardProvider =
    <?= json_encode($cartaoProvider) ?>;
window.checkoutConfiguredMaxInstallments =
    <?= (int)$maxInstallments ?>;
window.checkoutPagBankPublicKey =
    <?= json_encode(
        $cartaoProvider === 'PagBank'
            ? PagBankSettings::publicKey()
            : ''
    ) ?>;
window.checkoutPagBankEnvironment =
    <?= json_encode(
        $cartaoProvider === 'PagBank'
            ? PagBankSettings::activeEnvironment()
            : ''
    ) ?>;
</script>

<?php if ($cartaoProvider === 'PagBank' && $temCartao): ?>
    <script src="https://assets.pagseguro.com.br/checkout-sdk-js/rc/dist/browser/pagseguro.min.js"></script>
    <script src="<?= APP_URL ?>/assets/js/pagbank-card.js?v=2.2.0"></script>
<?php endif; ?>

<script src="<?= APP_URL ?>/assets/js/checkout.js?v=2.4.0"></script>

<?php PortalLayout::footer(); ?>
</body>
</html>
