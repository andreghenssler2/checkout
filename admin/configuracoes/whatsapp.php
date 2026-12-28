<?php
require_once dirname(__DIR__, 2) . '/bootstrap.php';
Auth::require();
AdminPermissionService::requirePermission('site');

$siteSettingsScreen = true;
$pageTitle = 'WhatsApp após pagamento';
$error = '';
$enabled = SiteSettings::whatsappEnabled();
$number = SiteSettings::whatsappNumber();
$message = SiteSettings::whatsappMessage();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!Support::checkCsrf($_POST['_csrf'] ?? null)) {
            throw new RuntimeException('Sessão expirada. Atualize a página e tente novamente.');
        }
        if (!is_string($_POST['whatsapp_numero'] ?? null)
            || !is_string($_POST['whatsapp_mensagem'] ?? null)) {
            throw new InvalidArgumentException('Confira o número e a mensagem do WhatsApp.');
        }
        $enabled = ($_POST['whatsapp_ativo'] ?? '') === '1';
        $number = trim($_POST['whatsapp_numero']);
        $message = trim($_POST['whatsapp_mensagem']);
        SiteSettings::saveWhatsApp($enabled, $number, $message);
        AuditLog::record(
            'whatsapp_configurado', 'configuracoes_site', 1,
            'WhatsApp após pagamento atualizado.', ['ativo' => $enabled]
        );
        Support::flash('success', 'Configurações do WhatsApp salvas.');
        Support::redirect('/admin/configuracoes/whatsapp.php');
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

require dirname(__DIR__) . '/_header.php';
?>
<div class="sc-page">
    <?php if ($error !== ''): ?>
        <div class="alert error" role="alert"><?= Support::e($error) ?></div>
    <?php endif; ?>

    <section class="sc-card">
        <header class="sc-heading">
            <div>
                <h2>Compartilhamento pelo WhatsApp</h2>
                <p>Após a confirmação do pagamento, a pessoa pode abrir o WhatsApp e enviar a mensagem.</p>
            </div>
        </header>

        <form class="sc-form" method="post">
            <input type="hidden" name="_csrf" value="<?= Support::csrf() ?>">

            <label class="sc-check">
                <input type="checkbox" name="whatsapp_ativo" value="1" <?= $enabled ? 'checked' : '' ?>>
                Mostrar o botão do WhatsApp após a confirmação do pagamento
            </label>

            <label>
                Número do WhatsApp
                <input type="tel" name="whatsapp_numero" inputmode="tel"
                       value="<?= Support::e($number) ?>" placeholder="55 51 99999 9999">
                <small>Inclua o código do país e o DDD. Deixe em branco para a pessoa escolher o destinatário.</small>
            </label>

            <label for="whatsapp-text">Mensagem pronta</label>
            <textarea id="whatsapp-text" name="whatsapp_mensagem" rows="5"
                      maxlength="600" aria-describedby="whatsapp-vars"><?= Support::e($message) ?></textarea>
            <p class="form-note" id="whatsapp-vars">
                Use <code>{site_titulo}</code> para o nome do site, <code>{titulo}</code> para a campanha,
                <code>{valor}</code> para o valor pago e <code>{comprovante}</code> para o link do comprovante.
            </p>

            <div class="sc-save">
                <button class="btn primary" type="submit">Salvar WhatsApp</button>
            </div>
        </form>
    </section>
</div>
<?php require dirname(__DIR__) . '/_footer.php'; ?>
