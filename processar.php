<?php
require_once __DIR__ . '/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    Support::redirect('/');
}

$id = (int)($_POST['idOferta'] ?? 0);
if (class_exists(PublicationService::class)) PublicationService::syncDue();
$offer = OfertaRepository::find($id);

if (
    !$offer
    || empty($offer['ativo'])
    || ($offer['status_publicacao'] ?? 'Publicado') !== 'Publicado'
) {
    die('Oferta indisponível.');
}

try {
    if (!Support::checkCsrf($_POST['_csrf'] ?? null)) {
        throw new RuntimeException(
            'Sessão expirada. Atualize a página e tente novamente.'
        );
    }

    /*
     * Ofertas podem receber doações antes da data_inicio.
     * A data inicial serve para organização/calendário no index.
     * O recebimento só é bloqueado quando a Oferta estiver inativa
     * ou quando data_fim já tiver sido atingida.
     */
    if (
        !empty($offer['data_fim'])
        && strtotime((string)$offer['data_fim']) <= time()
    ) {
        throw new RuntimeException(
            'Esta campanha já encerrou o período de recebimento.'
        );
    }

    if (!empty($_POST['website'])) {
        throw new RuntimeException('Requisição inválida.');
    }

    $privacyAccepted = !empty(
        $_POST['aceite_privacidade']
    );

    if (
        SiteSettings::privacyConsentRequired()
        && !$privacyAccepted
    ) {
        throw new RuntimeException(
            'É necessário aceitar a Política de Privacidade para continuar.'
        );
    }

    $nome = trim((string)($_POST['nome'] ?? ''));
    $cpf = (string)($_POST['cpf'] ?? '');
    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    $telefone = trim((string)($_POST['telefone'] ?? ''));

    if (
        $nome === ''
        || !Support::validCpf($cpf)
        || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || strlen(Support::phoneDigits($telefone)) < 10
    ) {
        throw new RuntimeException(
            'Confira nome, CPF, e-mail e telefone.'
        );
    }

    $value = OfferAmount::fromCheckout($offer, $_POST);

    $method = (string)($_POST['formaPagamento'] ?? '');

    if ($method === 'PIX' && empty($offer['pix_ativo'])) {
        throw new RuntimeException('PIX não está habilitado.');
    }

    if ($method === 'Cartao' && empty($offer['cartao_ativo'])) {
        throw new RuntimeException('Cartão não está habilitado.');
    }

    $vencimentoBoleto = null;

    if ($method === 'Boleto') {
        /*
         * A validação é feita novamente no servidor para impedir que
         * alguém force Boleto alterando manualmente o formulário.
         */
        $vencimentoBoleto = BoletoOfertaService::validarGeracao($offer);
    }

    if (!in_array($method, ['PIX', 'Cartao', 'Boleto', 'PixAutomatico'], true)) {
        throw new RuntimeException('Forma de pagamento inválida.');
    }

    $source = MarketingService::sanitizeSource(
        $_POST['origem'] ?? null
    );

    if (class_exists(FunnelService::class)) {
        FunnelService::track(
            'Oferta',
            $id,
            'CheckoutIniciado',
            $source
        );
    }

    if ($method !== 'PixAutomatico' && class_exists(DuplicatePaymentService::class)) {
        $recentDuplicate =
            DuplicatePaymentService::recentOffer(
                $id,
                $cpf,
                $value
            );

        if (
            $recentDuplicate
            && !DuplicatePaymentService::consumeOverride(
                'Oferta',
                $id,
                $cpf,
                $value
            )
        ) {
            DuplicatePaymentService::allowNext(
                'Oferta',
                $id,
                $cpf,
                $value,
                [
                    'nome' => $nome,
                    'cpf' => $cpf,
                    'email' => $email,
                    'telefone' => $telefone,
                    'origem' => $source,
                    'valor' => $value,
                    'formaPagamento' => $method,
                    'anonimo' => !empty($_POST['anonimo']),
                ]
            );

            $_SESSION['_checkout_warning'] =
                'Já existe uma cobrança recente de '
                . Support::money($value)
                . ' para esta Oferta, criada em '
                . date(
                    'd/m/Y H:i',
                    strtotime(
                        (string)$recentDuplicate['criadoEm']
                    )
                )
                . '. Se realmente deseja criar outra cobrança, '
                . 'confira os dados e clique em Pagar novamente.';

            Support::redirect(
                '/oferta/'
                . rawurlencode(
                    (string)$offer['slug']
                )
                . '?duplicado=1'
                . (
                    $source
                        ? '&origem='
                            . rawurlencode($source)
                        : ''
                )
            );
        }
    }

    $anonymous =
        !empty($offer['permitir_anonimo'])
        && !empty($_POST['anonimo']);

    $maxInstallments = max(
        1,
        min(
            12,
            (int)($offer['parcelas_maximas'] ?? 1)
        )
    );

    $installments = $method === 'Cartao'
        ? InstallmentPolicy::validate(
            $value,
            (int)($_POST['parcelas'] ?? 1),
            $maxInstallments
        )
        : 1;

    $recurring =
        $method === 'Cartao'
        && !empty($_POST['recorrente']);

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

    $donor = DoadorRepository::upsert([
        'nome' => $nome,
        'cpf' => $cpf,
        'email' => $email,
        'telefone' => $telefone,
    ]);

    if ($method === 'PixAutomatico') {
        if (!SicrediPix::available($offer) || ($_POST['autorizar_pix'] ?? '') !== '1'
            || ($_POST['primeiro_pix'] ?? '') !== SicrediPix::first()
            || empty($_SESSION['sicredi_pix'][$id])
            || !hash_equals($_SESSION['sicredi_pix'][$id], (string)($_POST['pedido_pix'] ?? ''))) {
            throw new RuntimeException('Atualize a página e confirme a data e a autorização do Pix Automático.');
        }
        unset($_SESSION['sicredi_pix'][$id]);
        try {
            $token = SicrediPix::create($offer, $donor, $value, $privacyAccepted, $anonymous);
        } catch (Throwable) {
            throw new RuntimeException('Solicitação não confirmada. Consulte a secretaria antes de repetir.');
        }
        Support::redirect('/recorrencia/' . $token);
    }

    $gateway = PaymentGatewayManager::forMethod($method);
    $gateway->assertReady($method);

    if ($method === 'Boleto' && $gateway->key() === 'Sicredi') {
        if (empty($_SESSION['sicredi_boleto'][$id])
            || !hash_equals($_SESSION['sicredi_boleto'][$id], (string)($_POST['pedido_boleto'] ?? ''))) {
            throw new RuntimeException('Pedido já utilizado ou expirado. Confira os seus pagamentos antes de repetir.');
        }
        unset($_SESSION['sicredi_boleto'][$id]);
    }

    $payerPayload = [
        'nome' => $nome,
        'cpf' => $cpf,
        'email' => $email,
        'telefone' => $telefone,
    ];

    if (
        $method === 'Boleto'
        && in_array($gateway->key(), ['PagBank','Sicredi'], true)
    ) {
        $payerPayload['endereco'] = [
            'cep' => $_POST['pagbank_cep'] ?? '',
            'logradouro' => $_POST['pagbank_logradouro'] ?? '',
            'numero' => $_POST['pagbank_numero'] ?? '',
            'complemento' => $_POST['pagbank_complemento'] ?? '',
            'bairro' => $_POST['pagbank_bairro'] ?? '',
            'cidade' => $_POST['pagbank_cidade'] ?? '',
            'estado' => $_POST['pagbank_estado'] ?? '',
        ];
    }

    $customer = $gateway->preparePayer(
        $payerPayload
    );

    $customerId = trim((string)($customer['id'] ?? ''));

    if ($customerId === '') {
        throw new RuntimeException(
            'O provedor de pagamento não retornou a identificação do pagador.'
        );
    }

    if ($gateway->key() !== 'Sicredi') {
        DoadorGatewayRepository::set(
            (int)$donor['idDoador'],
            $gateway->key(),
            $customerId
        );
    }

    if ($gateway->key() === 'Asaas') {
        DoadorRepository::setAsaas(
            (int)$donor['idDoador'],
            $customerId
        );
    }

if ($recurring) {
    if (empty($offer['recorrencia_ativa'])) {
        throw new RuntimeException(
            'Esta Oferta não aceita contribuição mensal recorrente.'
        );
    }

    if ($gateway->key() !== 'Asaas') {
        throw new RuntimeException(
            'A contribuição mensal recorrente está disponível com Cartão de Crédito pelo Asaas.'
        );
    }

    $card = [
        'holderName' =>
            $_POST['card_holder'] ?? '',
        'number' =>
            $_POST['card_number'] ?? '',
        'expiryMonth' =>
            $_POST['card_month'] ?? '',
        'expiryYear' =>
            $_POST['card_year'] ?? '',
        'ccv' =>
            $_POST['card_ccv'] ?? '',
        'installments' => 1,
    ];

    $holder = [
        'name' => $nome,
        'email' => $email,
        'cpfCnpj' =>
            $_POST['holder_cpf'] ?? $cpf,
        'postalCode' =>
            $_POST['holder_cep'] ?? '',
        'addressNumber' =>
            $_POST['holder_numero'] ?? '',
        'addressComplement' =>
            $_POST['holder_complemento'] ?? '',
        'mobilePhone' => $telefone,
    ];

    if (
        trim((string)$card['holderName']) === ''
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
            [3, 4],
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

    $recurrence =
        RecurringService::createMonthlyCard(
            $offer,
            $donor,
            $customerId,
            $value,
            $card,
            $holder,
            $privacyAccepted
        );

    Support::redirect(
        '/recorrencia/'
        . (string)$recurrence['tokenPublico']
    );
}

$code = Support::randomCode('OFR-');

$paymentId = PagamentoRepository::create(
        $id,
        (int)$donor['idDoador'],
        $code,
        $value,
        $method,
        $gateway->key(),
        $installments,
        $anonymous,
        $source,
        $privacyAccepted,
        SiteSettings::privacyVersion()
    );

    $description = 'Oferta - ' . (string)$offer['titulo'];

    try {
        if ($method === 'PIX') {
            /*
             * Etapa 1: cria e SALVA a cobrança.
             * Etapa 2: tenta recuperar o QR Code.
             *
             * Se a etapa 2 falhar, a cobrança continua existindo e
             * permanece Pendente. Não deve ser marcada como Recusada.
             */
            $response = $gateway->createPix(
                $customerId,
                $value,
                $description,
                $code
            );

            PagamentoRepository::setGateway(
                $paymentId,
                $gateway->key(),
                $response
            );

            try {
                $qr = $gateway->pixQrCode(
                    (string)$response['id']
                );

                PagamentoRepository::setPixData(
                    $paymentId,
                    $qr
                );
            } catch (Throwable $qrError) {
                if (
                    $gateway->key() === 'Asaas'
                    && AsaasSettings::activeEnvironment() === 'sandbox'
                    && AsaasService::isPixReceivingDisabledError($qrError)
                ) {
                    PagamentoRepository::warning(
                        $paymentId,
                        '[SANDBOX_PIX_DISABLED] Cobrança criada no Asaas. '
                        . 'O recebimento via Pix está desabilitado nesta conta Sandbox. '
                        . 'Confirme manualmente a cobrança no painel do Asaas Sandbox para testar o webhook.'
                    );
                } else {
                    PagamentoRepository::warning(
                        $paymentId,
                        'Cobrança criada no '
                        . $gateway->label()
                        . ', mas o QR Code Pix não pôde ser carregado: '
                        . $qrError->getMessage()
                    );
                }

                error_log(
                    'PIX criado sem QR Code ['
                    . (string)$response['id']
                    . ']: '
                    . $qrError->getMessage()
                );
            }
        } elseif ($method === 'Boleto') {
            if (!$vencimentoBoleto instanceof DateTimeImmutable) {
                throw new RuntimeException(
                    'Não foi possível definir o vencimento do boleto.'
                );
            }

            $response = $gateway->createBoleto(
                $customerId,
                $value,
                $description,
                $code,
                $vencimentoBoleto
            );

            /*
             * A cobrança já existe no provedor neste ponto.
             * Uma eventual falha ao recuperar a linha digitável não deve
             * transformar a cobrança válida em recusada.
             */
            $linha = [];

            try {
                $linha = $gateway->boletoData(
                    (string)$response['id']
                );
            } catch (Throwable $lineError) {
                error_log(
                    'Boleto criado, mas linha digitável não recuperada: '
                    . $lineError->getMessage()
                );
            }

            PagamentoRepository::setGateway(
                $paymentId,
                $gateway->key(),
                $response,
                $linha
            );
} else {
    if ($gateway->key() === 'PagBank') {
        $card = [
            'holderName' =>
                $_POST['card_holder'] ?? '',
            'encrypted' =>
                $_POST['pagbank_encrypted_card']
                ?? '',
            'installments' => $installments,
        ];

        $holder = [
            'name' =>
                $_POST['card_holder']
                ?? $nome,
            'email' => $email,
            'cpfCnpj' =>
                $_POST['holder_cpf']
                ?? $cpf,
            'mobilePhone' => $telefone,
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
                'Confira os dados do cartão. O cartão PagBank precisa ser criptografado novamente antes do envio.'
            );
        }
    } else {
        $card = [
            'holderName' =>
                $_POST['card_holder'] ?? '',
            'number' =>
                $_POST['card_number'] ?? '',
            'expiryMonth' =>
                $_POST['card_month'] ?? '',
            'expiryYear' =>
                $_POST['card_year'] ?? '',
            'ccv' =>
                $_POST['card_ccv'] ?? '',
            'installments' => $installments,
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
            'mobilePhone' => $telefone,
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
                [3, 4],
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

            $response = $gateway->createCreditCard(
                $customerId,
                $value,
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
        if ($gateway->key() === 'Sicredi') {
            PagamentoRepository::warning($paymentId, 'Emissão pendente de confirmação. Verifique a referência no Sicredi.');
            throw new RuntimeException('Emissão não confirmada. Consulte a secretaria antes de tentar novamente.');
        }
        PagamentoRepository::fail(
            $paymentId,
            $e->getMessage()
        );

        throw $e;
    }

    try {
        NotificationService::paymentCreated($paymentId);
    } catch (Throwable $e) {
        if ($gateway->key() !== 'Sicredi') throw $e;
        SicrediLedger::issue('bol',$paymentId,'Boleto emitido. Confira o envio da notificação.');
    }

    Support::redirect('/pagamento/' . $code);
} catch (Throwable $e) {
    $_SESSION['_checkout_error'] = $e->getMessage();

    Support::redirect(
        '/oferta/' . (string)($offer['slug'] ?? '')
    );
}
