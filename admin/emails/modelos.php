<?php

require_once dirname(__DIR__, 2) . '/bootstrap.php';
Auth::require();
AdminPermissionService::requirePermission('email');

$error = '';
$selected = (string)(
    $_GET['modelo']
    ?? $_POST['modelo']
    ?? 'Criacao'
);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!Support::checkCsrf($_POST['_csrf'] ?? null)) {
            throw new RuntimeException('Sessão expirada.');
        }

        EmailTemplateService::save(
            $selected,
            (string)($_POST['assunto'] ?? ''),
            (string)($_POST['corpoHtml'] ?? ''),
            !empty($_POST['ativo'])
        );

        AuditLog::record(
            'email_modelo_salvo',
            'email_modelos',
            $selected,
            'Modelo de e-mail atualizado.'
        );

        Support::flash(
            'success',
            'Modelo de e-mail salvo.'
        );

        Support::redirect(
            '/admin/emails/modelos.php?modelo='
            . rawurlencode($selected)
        );
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$models = EmailTemplateService::all();
$model = EmailTemplateService::find($selected);

if (!$model && $models) {
    $model = $models[0];
    $selected = (string)$model['chave'];
}

$pageTitle = 'Modelos de e-mail';
require dirname(__DIR__) . '/_header.php';
?>

<?php if ($error): ?>
    <div class="alert error">
        <?= Support::e($error) ?>
    </div>
<?php endif; ?>

<div class="dashboard-grid-two">
    <aside class="panel email-template-list">
        <h2>Modelos</h2>

        <?php foreach ($models as $item): ?>
            <a
                class="<?= $selected === $item['chave'] ? 'active' : '' ?>"
                href="<?= APP_URL ?>/admin/emails/modelos.php?modelo=<?= rawurlencode($item['chave']) ?>"
            >
                <strong>
                    <?= Support::e($item['nome']) ?>
                </strong>
                <small>
                    <?= !empty($item['ativo'])
                        ? 'Personalizado ativo'
                        : 'Usando modelo padrão' ?>
                </small>
            </a>
        <?php endforeach; ?>
    </aside>

    <section class="panel">
        <span class="content-type-badge">
            Personalização
        </span>

        <h2>
            <?= Support::e($model['nome'] ?? '') ?>
        </h2>

        <p>
            Ao desativar o modelo personalizado, o Checkout
            volta a usar o conteúdo padrão do sistema.
        </p>

        <form method="post">
            <input
                type="hidden"
                name="_csrf"
                value="<?= Support::csrf() ?>"
            >
            <input
                type="hidden"
                name="modelo"
                value="<?= Support::e($selected) ?>"
            >

            <label>
                <input
                    type="checkbox"
                    name="ativo"
                    value="1"
                    <?= !empty($model['ativo']) ? 'checked' : '' ?>
                >
                Usar este modelo personalizado
            </label>

            <label>
                Assunto
                <input
                    name="assunto"
                    maxlength="220"
                    value="<?= Support::e($model['assunto'] ?? '') ?>"
                    required
                >
            </label>

            <label>
                Conteúdo HTML
                <textarea
                    name="corpoHtml"
                    rows="18"
                    required
                ><?= Support::e($model['corpoHtml'] ?? '') ?></textarea>
            </label>

            <button
                class="btn primary"
                type="submit"
            >
                Salvar modelo
            </button>
        </form>
    </section>
</div>

<div class="panel">
    <h2>Variáveis disponíveis</h2>

    <div class="email-variable-grid">
        <?php foreach (
            EmailTemplateService::variableHelp()
            as $variable => $description
        ): ?>
            <div>
                <code>
                    <?= Support::e($variable) ?>
                </code>
                <span>
                    <?= Support::e($description) ?>
                </span>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
