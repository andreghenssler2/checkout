<?php

require_once dirname(__DIR__) . '/bootstrap.php';

$items = CartService::items();
$total = CartService::total();
$methods = CartService::methods();
$maxInstallments = CartService::maxInstallments();

$pixAvailable =
    in_array('PIX', $methods, true)
    && PaymentGatewayManager::isMethodAvailable('PIX');

$cardAvailable =
    in_array('Cartao', $methods, true)
    && PaymentGatewayManager::isMethodAvailable('Cartao');

$boletoAvailable =
    in_array('Boleto', $methods, true)
    && PaymentGatewayManager::isMethodAvailable('Boleto');

$cardProvider =
    PaymentGatewaySettings::providerFor('Cartao');

$boletoProvider =
    PaymentGatewaySettings::providerFor('Boleto');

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
        SiteSettings::pageTitle('Carrinho')
    ) ?></title>
    <?php SiteSettings::renderFavicon(); ?>
    <link
        rel="stylesheet"
        href="<?= APP_URL ?>/assets/css/app.css?v=2.1.0"
    >
</head>

<body class="bg">
<header class="public-head">
    <a href="<?= APP_URL ?>/">
        <strong><?= Support::e(
            SiteSettings::title()
        ) ?></strong>
    </a>

    <div class="public-head-actions">
        <a
            class="public-account-link"
            href="<?= APP_URL ?>/minha-conta/"
        >
            Minha conta
        </a>
        <a
            class="public-account-link"
            href="<?= APP_URL ?>/carrinho/"
        >
            Carrinho (<?= count($items) ?>)
        </a>
    </div>
</header>

<main class="public-container cart-page">
    <?php foreach (Support::flashes() as $flash): ?>
        <div class="alert <?= Support::e($flash['type']) ?>">
            <?= Support::e($flash['message']) ?>
        </div>
    <?php endforeach; ?>

    <section class="panel">
        <span class="content-type-badge">
            Carrinho de contribuições
        </span>

        <h1>Suas contribuições</h1>

        <?php if (!$items): ?>
            <div class="cart-empty">
                <p>
                    Seu carrinho está vazio.
                </p>

                <a
                    class="btn primary"
                    href="<?= APP_URL ?>/"
                >
                    Ver ofertas
                </a>
            </div>
        <?php else: ?>
            <div class="cart-item-list">
                <?php foreach ($items as $item): ?>
                    <article class="cart-item">
                        <div>
                            <strong>
                                <?= Support::e(
                                    $item['titulo']
                                ) ?>
                            </strong>

                            <?php if (!empty($item['anonimo'])): ?>
                                <small>
                                    Contribuição anônima
                                </small>
                            <?php endif; ?>
                        </div>

                        <strong>
                            <?= Support::money(
                                (float)$item['valor']
                            ) ?>
                        </strong>

                        <form
                            method="post"
                            action="<?= APP_URL ?>/carrinho/remover.php"
                        >
                            <input
                                type="hidden"
                                name="_csrf"
                                value="<?= Support::csrf() ?>"
                            >
                            <input
                                type="hidden"
                                name="idOferta"
                                value="<?= (int)$item['idOferta'] ?>"
                            >
                            <button
                                class="btn small"
                                type="submit"
                            >
                                Remover
                            </button>
                        </form>
                    </article>
                <?php endforeach; ?>
            </div>

            <div class="cart-total">
                <span>Total</span>
                <strong>
                    <?= Support::money($total) ?>
                </strong>
            </div>
        <?php endif; ?>
    </section>

    <?php if ($items): ?>
        <form
            class="panel checkout-main"
            action="<?= APP_URL ?>/processar-carrinho.php"
            method="post"
        >
            <input
                type="hidden"
                name="_csrf"
                value="<?= Support::csrf() ?>"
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

            <h2>Dados da pessoa pagadora</h2>

            <div class="grid2">
                <label>
                    Nome completo*
                    <input
                        name="nome"
                        autocomplete="name"
                        required
                    >
                </label>

                <label>
                    CPF*
                    <input
                        name="cpf"
                        inputmode="numeric"
                        maxlength="14"
                        required
                    >
                </label>

                <label>
                    E-mail*
                    <input
                        type="email"
                        name="email"
                        autocomplete="email"
                        required
                    >
                </label>

                <label>
                    Telefone*
                    <input
                        name="telefone"
                        autocomplete="tel"
                        required
                    >
                </label>
            </div>

            <h2>Forma de pagamento</h2>

            <div class="payment-methods">
                <?php if ($pixAvailable): ?>
                    <label class="payment-method-option">
                        <input
                            type="radio"
                            name="formaPagamento"
                            value="PIX"
                            checked
                        >
                        <span>PIX</span>
                    </label>
                <?php endif; ?>

                <?php if ($cardAvailable): ?>
                    <label class="payment-method-option">
                        <input
                            type="radio"
                            name="formaPagamento"
                            value="Cartao"
                            <?= !$pixAvailable
                                ? 'checked'
                                : '' ?>
                        >
                        <span>Cartão de Crédito</span>
                    </label>
                <?php endif; ?>

                <?php if ($boletoAvailable): ?>
                    <label class="payment-method-option">
                        <input
                            type="radio"
                            name="formaPagamento"
                            value="Boleto"
                            <?= !$pixAvailable && !$cardAvailable
                                ? 'checked'
                                : '' ?>
                        >
                        <span>Boleto</span>
                    </label>
                <?php endif; ?>
            </div>

            <?php if (!$pixAvailable && !$cardAvailable && !$boletoAvailable): ?>
                <div class="alert error">
                    Não existe uma forma de pagamento comum a todas
                    as Ofertas deste carrinho.
                </div>
            <?php endif; ?>

            <div
                id="cardFields"
                class="card-fields"
                hidden
            >
                <h3>Dados do cartão</h3>

                <div class="grid2">
                    <label class="full">
                        Nome no cartão*
                        <input name="card_holder">
                    </label>

                    <label class="full">
                        Número do cartão*
                        <input
                            name="card_number"
                            inputmode="numeric"
                            autocomplete="cc-number"
                        >
                    </label>

                    <label>
                        Mês*
                        <input
                            name="card_month"
                            inputmode="numeric"
                            maxlength="2"
                        >
                    </label>

                    <label>
                        Ano*
                        <input
                            name="card_year"
                            inputmode="numeric"
                            maxlength="4"
                        >
                    </label>

                    <label>
                        CVV*
                        <input
                            name="card_ccv"
                            inputmode="numeric"
                            maxlength="4"
                        >
                    </label>

                    <label>
                        CPF do titular*
                        <input
                            name="holder_cpf"
                            inputmode="numeric"
                        >
                    </label>

                    <?php if ($cardProvider === 'Asaas'): ?>
                        <label>
                            CEP*
                            <input
                                name="holder_cep"
                                inputmode="numeric"
                            >
                        </label>

                        <label>
                            Número*
                            <input name="holder_numero">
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
                        >
                    <?php endif; ?>

                    <?php if ($maxInstallments > 1): ?>
                        <label>
                            Parcelas
                            <select name="parcelas">
                                <?php for ($i=1; $i<=$maxInstallments; $i++): ?>
                                    <option value="<?= $i ?>">
                                        <?= $i ?>x
                                    </option>
                                <?php endfor; ?>
                            </select>
                        </label>
                    <?php else: ?>
                        <input
                            type="hidden"
                            name="parcelas"
                            value="1"
                        >
                    <?php endif; ?>
                </div>
            </div>

            <?php if (
                $boletoProvider === 'PagBank'
                && $boletoAvailable
            ): ?>
                <div
                    id="pagbankBoletoAddress"
                    class="pagbank-boleto-address"
                    hidden
                >
                    <h3>Endereço para o boleto</h3>

                    <div class="grid2">
                        <label>
                            CEP*
                            <input
                                name="pagbank_cep"
                                inputmode="numeric"
                            >
                        </label>
                        <label>
                            UF*
                            <input
                                name="pagbank_estado"
                                maxlength="2"
                            >
                        </label>
                        <label class="full">
                            Logradouro*
                            <input name="pagbank_logradouro">
                        </label>
                        <label>
                            Número*
                            <input name="pagbank_numero">
                        </label>
                        <label>
                            Bairro*
                            <input name="pagbank_bairro">
                        </label>
                        <label>
                            Cidade*
                            <input name="pagbank_cidade">
                        </label>
                        <label>
                            Complemento
                            <input name="pagbank_complemento">
                        </label>
                    </div>
                </div>
            <?php endif; ?>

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

            <button
                class="btn primary paybtn"
                type="submit"
                <?= !$pixAvailable && !$cardAvailable && !$boletoAvailable
                    ? 'disabled'
                    : '' ?>
            >
                Pagar <?= Support::money($total) ?>
            </button>
        </form>
    <?php endif; ?>
</main>

<script>
window.checkoutCardProvider =
    <?= json_encode($cardProvider) ?>;
window.checkoutBoletoProvider =
    <?= json_encode($boletoProvider) ?>;
window.checkoutPagBankPublicKey =
    <?= json_encode(
        $cardProvider === 'PagBank'
            ? PagBankSettings::publicKey()
            : ''
    ) ?>;
window.checkoutPagBankEnvironment =
    <?= json_encode(
        $cardProvider === 'PagBank'
            ? PagBankSettings::activeEnvironment()
            : ''
    ) ?>;
</script>

<?php if ($cardProvider === 'PagBank' && $cardAvailable): ?>
    <script src="https://assets.pagseguro.com.br/checkout-sdk-js/rc/dist/browser/pagseguro.min.js"></script>
    <script src="<?= APP_URL ?>/assets/js/pagbank-card.js?v=2.1.0"></script>
<?php endif; ?>

<script src="<?= APP_URL ?>/assets/js/checkout.js?v=2.1.0"></script>
</body>
</html>
