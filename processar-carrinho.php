<?php

require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Support::redirect('/carrinho/');
}

$items = CartService::items();

if (!$items) {
    Support::redirect('/carrinho/');
}

try {
    if (!Support::checkCsrf($_POST['_csrf'] ?? null)) {
        throw new RuntimeException(
            'Sessão expirada. Atualize a página e tente novamente.'
        );
    }

    if (!empty($_POST['website'])) {
        throw new RuntimeException(
            'Requisição inválida.'
        );
    }

    $privacyAccepted =
        !empty($_POST['aceite_privacidade']);

    if (
        SiteSettings::privacyConsentRequired()
        && !$privacyAccepted
    ) {
        throw new RuntimeException(
            'É necessário aceitar a Política de Privacidade para continuar.'
        );
    }

    $nome = trim(
        (string)($_POST['nome'] ?? '')
    );

    $cpf = (string)(
        $_POST['cpf']
        ?? ''
    );

    $email = strtolower(
        trim(
            (string)(
                $_POST['email']
                ?? ''
            )
        )
    );

    $telefone = trim(
        (string)(
            $_POST['telefone']
            ?? ''
        )
    );

    if (
        $nome === ''
        || !Support::validCpf($cpf)
        || !filter_var(
            $email,
            FILTER_VALIDATE_EMAIL
        )
        || strlen(
            Support::phoneDigits(
                $telefone
            )
        ) < 10
    ) {
        throw new RuntimeException(
            'Confira nome, CPF, e-mail e telefone.'
        );
    }

    $method = (string)(
        $_POST['formaPagamento']
        ?? ''
    );

    $availableMethods =
        CartService::methods();

    if (
        !in_array(
            $method,
            $availableMethods,
            true
        )
    ) {
        throw new RuntimeException(
            'Esta forma de pagamento não está disponível para todos os itens do carrinho.'
        );
    }

    $total = CartService::total();

    if ($total < APP_MIN_OFFER) {
        throw new RuntimeException(
            'O carrinho possui valor inválido.'
        );
    }

    $installments =
        $method === 'Cartao'
            ? max(
                1,
                min(
                    CartService::maxInstallments(),
                    (int)(
                        $_POST['parcelas']
                        ?? 1
                    )
                )
            )
            : 1;

    $dueDate = null;

    if ($method === 'Boleto') {
        foreach ($items as $item) {
            $validated =
                BoletoOfertaService::validarGeracao(
                    $item['_offer']
                );

            if (
                !$dueDate
                || $validated < $dueDate
            ) {
                $dueDate = $validated;
            }
        }
    }

    RateLimiter::hit(
        'checkout_ip',
        Support::clientIp(),
        20,
        15
    );

    if ($method === 'Cartao') {
        RateLimiter::hit(
            'cartao_ip',
            Support::clientIp(),
            8,
            15
        );

        RateLimiter::hit(
            'cartao_cpf',
            Support::cpfDigits($cpf),
            5,
            30
        );
    }

    $donor =
        DoadorRepository::upsert([
            'nome' => $nome,
            'cpf' => $cpf,
            'email' => $email,
            'telefone' => $telefone,
        ]);

    $gateway =
        PaymentGatewayManager::forMethod(
            $method
        );

    $gateway->assertReady($method);

    $payerPayload = [
        'nome' => $nome,
        'cpf' => $cpf,
        'email' => $email,
        'telefone' => $telefone,
    ];

    if (
        $method === 'Boleto'
        && $gateway->key() === 'PagBank'
    ) {
        $payerPayload['endereco'] = [
            'cep' =>
                $_POST['pagbank_cep']
                ?? '',
            'logradouro' =>
                $_POST['pagbank_logradouro']
                ?? '',
            'numero' =>
                $_POST['pagbank_numero']
                ?? '',
            'complemento' =>
                $_POST['pagbank_complemento']
                ?? '',
            'bairro' =>
                $_POST['pagbank_bairro']
                ?? '',
            'cidade' =>
                $_POST['pagbank_cidade']
                ?? '',
            'estado' =>
                $_POST['pagbank_estado']
                ?? '',
        ];
    }

    $customer =
        $gateway->preparePayer(
            $payerPayload
        );

    $customerId = trim(
        (string)(
            $customer['id']
            ?? ''
        )
    );

    if ($customerId === '') {
        throw new RuntimeException(
            'O provedor não retornou a identificação do pagador.'
        );
    }

    DoadorGatewayRepository::set(
        (int)$donor['idDoador'],
        $gateway->key(),
        $customerId
    );

    if ($gateway->key() === 'Asaas') {
        DoadorRepository::setAsaas(
            (int)$donor['idDoador'],
            $customerId
        );
    }

    $code =
        Support::randomCode('CRT-');

    $paymentId =
        PagamentoRepository::createCart(
            (int)$donor['idDoador'],
            $code,
            $total,
            $method,
            $gateway->key(),
            $installments,
            $privacyAccepted,
            SiteSettings::privacyVersion()
        );

    PagamentoRepository::addCartAllocations(
        $paymentId,
        $items
    );

    $description =
        'Carrinho de contribuições - '
        . count($items)
        . ' oferta(s)';

    try {
        if ($method === 'PIX') {
            $response =
                $gateway->createPix(
                    $customerId,
                    $total,
                    $description,
                    $code
                );

            PagamentoRepository::setGateway(
                $paymentId,
                $gateway->key(),
                $response
            );

            try {
                $qr =
                    $gateway->pixQrCode(
                        (string)$response['id']
                    );

                PagamentoRepository::setPixData(
                    $paymentId,
                    $qr
                );
            } catch (Throwable $qrError) {
                PagamentoRepository::warning(
                    $paymentId,
                    'Cobrança criada no '
                    . $gateway->label()
                    . ', mas o QR Code Pix não pôde ser carregado: '
                    . $qrError->getMessage()
                );
            }
        } elseif ($method === 'Boleto') {
            if (!$dueDate instanceof DateTimeImmutable) {
                throw new RuntimeException(
                    'Não foi possível definir o vencimento do boleto.'
                );
            }

            $response =
                $gateway->createBoleto(
                    $customerId,
                    $total,
                    $description,
                    $code,
                    $dueDate
                );

            $line = [];

            try {
                $line =
                    $gateway->boletoData(
                        (string)$response['id']
                    );
            } catch (Throwable $lineError) {
                error_log(
                    'Boleto do carrinho criado sem dados de exibição: '
                    . $lineError->getMessage()
                );
            }

            PagamentoRepository::setGateway(
                $paymentId,
                $gateway->key(),
                $response,
                $line
            );
        } else {
            if ($gateway->key() === 'PagBank') {
                $card = [
                    'holderName' =>
                        $_POST['card_holder']
                        ?? '',
                    'encrypted' =>
                        $_POST['pagbank_encrypted_card']
                        ?? '',
                    'installments' =>
                        $installments,
                ];

                $holder = [
                    'name' =>
                        $_POST['card_holder']
                        ?? $nome,
                    'email' => $email,
                    'cpfCnpj' =>
                        $_POST['holder_cpf']
                        ?? $cpf,
                    'mobilePhone' =>
                        $telefone,
                ];

                if (
                    trim(
                        (string)$card['holderName']
                    ) === ''
                    || strlen(
                        trim(
                            (string)$card['encrypted']
                        )
                    ) < 80
                    || !Support::validCpf(
                        (string)$holder['cpfCnpj']
                    )
                ) {
                    throw new RuntimeException(
                        'Confira os dados do cartão.'
                    );
                }
            } else {
                $card = [
                    'holderName' =>
                        $_POST['card_holder']
                        ?? '',
                    'number' =>
                        $_POST['card_number']
                        ?? '',
                    'expiryMonth' =>
                        $_POST['card_month']
                        ?? '',
                    'expiryYear' =>
                        $_POST['card_year']
                        ?? '',
                    'ccv' =>
                        $_POST['card_ccv']
                        ?? '',
                    'installments' =>
                        $installments,
                ];

                $holder = [
                    'name' => $nome,
                    'email' => $email,
                    'cpfCnpj' =>
                        $_POST['holder_cpf']
                        ?? $cpf,
                    'postalCode' =>
                        $_POST['holder_cep']
                        ?? '',
                    'addressNumber' =>
                        $_POST['holder_numero']
                        ?? '',
                    'addressComplement' =>
                        $_POST['holder_complemento']
                        ?? '',
                    'mobilePhone' =>
                        $telefone,
                ];

                if (
                    trim(
                        (string)$card['holderName']
                    ) === ''
                    || strlen(
                        preg_replace(
                            '/\D+/',
                            '',
                            (string)$card['number']
                        )
                    ) < 13
                    || !in_array(
                        strlen(
                            preg_replace(
                                '/\D+/',
                                '',
                                (string)$card['ccv']
                            )
                        ),
                        [3,4],
                        true
                    )
                    || !Support::validCpf(
                        (string)$holder['cpfCnpj']
                    )
                    || strlen(
                        preg_replace(
                            '/\D+/',
                            '',
                            (string)$holder['postalCode']
                        )
                    ) !== 8
                    || trim(
                        (string)$holder['addressNumber']
                    ) === ''
                ) {
                    throw new RuntimeException(
                        'Preencha corretamente os dados do cartão e do titular.'
                    );
                }
            }

            $response =
                $gateway->createCreditCard(
                    $customerId,
                    $total,
                    $description,
                    $code,
                    $card,
                    $holder
                );

            PagamentoRepository::setGateway(
                $paymentId,
                $gateway->key(),
                $response
            );
        }
    } catch (Throwable $e) {
        PagamentoRepository::fail(
            $paymentId,
            $e->getMessage()
        );

        throw $e;
    }

    NotificationService::paymentCreated(
        $paymentId
    );

    CartService::clear();

    Support::redirect(
        '/pagamento/' . $code
    );
} catch (Throwable $e) {
    Support::flash(
        'error',
        $e->getMessage()
    );

    Support::redirect('/carrinho/');
}
