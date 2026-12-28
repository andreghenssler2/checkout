<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/bootstrap.php';

Auth::require();
AdminPermissionService::requirePermission('configuracoes');

// Diagnóstico local. Não chama o banco, não exibe chaves e não muda os provedores.
$pageTitle = 'Sicredi';
$siteSettingsScreen = true;
$curl = function_exists('curl_version') ? curl_version() : [];
$hasHttps = function_exists('curl_init')
    && in_array('https', $curl['protocols'] ?? [], true)
    && defined('CURL_VERSION_SSL')
    && ((int)($curl['features'] ?? 0) & CURL_VERSION_SSL) !== 0;
$hasCrypto = function_exists('openssl_encrypt')
    && function_exists('openssl_decrypt')
    && function_exists('openssl_get_cipher_methods')
    && in_array('aes-256-gcm', openssl_get_cipher_methods(), true);
$checks = [
    ['PHP 8.1 ou superior', PHP_VERSION_ID >= 80100, 'Selecione uma versão compatível do PHP na hospedagem.'],
    ['Conexões HTTPS via cURL', $hasHttps, 'Habilite o cURL com suporte a HTTPS no PHP.'],
    ['Proteção de credenciais', $hasCrypto, 'Habilite o OpenSSL com suporte ao AES-256-GCM usado pelo checkout.'],
    ['Chave do checkout', defined('APP_KEY') && strlen((string)APP_KEY) >= 32,
        'Confira a APP_KEY existente com o administrador da hospedagem. Mantenha a chave usada pelos demais provedores.'],
    ['Leitura de certificado de cliente', function_exists('openssl_x509_read')
        && function_exists('openssl_pkey_get_private') && function_exists('openssl_x509_check_private_key'),
        'Confira o OpenSSL se a API contratada exigir certificado de cliente.'],
];
$pending = count(array_filter($checks, static fn(array $item): bool => !$item[1]));
require dirname(__DIR__) . '/_header.php';
?>
<div class="sc-page">
    <section class="sc-card">
        <header class="sc-heading">
            <div>
                <h2>Integração com o Sicredi</h2>
                <p>Confirme com a cooperativa o nome da API contratada e a operação que será usada no checkout.</p>
            </div>
            <span class="badge muted">Sem conexão com o banco</span>
        </header>
        <div class="sc-form">
            <p>As formas de pagamento continuam com os provedores atuais. Esta tela verifica apenas os recursos locais do servidor.</p>
            <div class="actions">
                <a class="btn" href="https://developers.sicredi.com.br/public/docs/general-information"
                   target="_blank" rel="noopener noreferrer">Consultar APIs do Sicredi</a>
                <a class="btn" href="<?= Support::e(APP_URL) ?>/admin/configuracoes/pagamentos.php">Ver provedores de pagamento</a>
            </div>
        </div>
    </section>

    <section class="sc-card">
        <header class="sc-heading">
            <div>
                <h2>Diagnóstico do servidor</h2>
                <p>O teste local não valida credenciais ou permissões da conta bancária.</p>
            </div>
            <span class="badge <?= $pending ? 'muted' : 'paid' ?>">
                <?= count($checks) - $pending ?> de <?= count($checks) ?> disponíveis
            </span>
        </header>
        <div class="sc-form">
            <?php foreach ($checks as [$label, $ok, $help]): ?>
                <div class="sc-heading">
                    <div>
                        <strong><?= Support::e($label) ?></strong>
                        <?php if (!$ok): ?><small><?= Support::e($help) ?></small><?php endif; ?>
                    </div>
                    <span class="badge <?= $ok ? 'paid' : 'muted' ?>"><?= $ok ? 'Disponível' : 'Verificar' ?></span>
                </div>
            <?php endforeach; ?>
            <div class="sc-save">
                <a class="btn primary" href="<?= Support::e(APP_URL) ?>/admin/configuracoes/sicredi.php">Verificar novamente</a>
            </div>
        </div>
    </section>
</div>
<?php require dirname(__DIR__) . '/_footer.php'; ?>
