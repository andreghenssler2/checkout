<?php
require_once dirname(__DIR__, 2) . '/bootstrap.php';
Auth::require();
AdminPermissionService::requirePermission('painel_privacidade');

$pageTitle = 'Privacidade e LGPD';
$siteSettingsScreen = true;
$canSearch = AdminPermissionService::can('privacidade');
$canEditPolicy = AdminPermissionService::can('site');
$policyVersion = SiteSettings::privacyVersion();
$policyText = SiteSettings::privacyPolicy();
$requireConsent = SiteSettings::privacyConsentRequired();
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    AdminPermissionService::requirePermission('site');
    try {
        if (!Support::checkCsrf($_POST['_csrf'] ?? null)) {
            throw new RuntimeException('Sessão expirada. Atualize a página e tente novamente.');
        }
        if (!is_string($_POST['politica_versao'] ?? null)
            || !is_string($_POST['politica_privacidade'] ?? null)) {
            throw new InvalidArgumentException('Preencha a versão e o texto da política.');
        }
        $policyVersion = trim($_POST['politica_versao']);
        $policyText = $_POST['politica_privacidade'];
        $requireConsent = ($_POST['exigir_aceite_privacidade'] ?? '') === '1';
        SiteSettings::savePrivacyPolicy($policyVersion, $policyText, $requireConsent);
        AuditLog::record(
            'politica_privacidade_atualizada', 'configuracoes_site', 1,
            'Política de Privacidade atualizada.',
            ['versao' => $policyVersion, 'exigir_aceite' => $requireConsent]
        );
        Support::flash('success', 'Política de Privacidade salva.');
        Support::redirect('/admin/privacidade/');
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

// Editar a política não permite consultar pessoas nem exportar cadastros.
$query = $canSearch && is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$donors = [];

if ($canSearch && $query !== '') {
    $digits = preg_replace(
        '/\D+/',
        '',
        $query
    ) ?? '';

    $stmt = Database::connection()->prepare(
        "SELECT
            d.*,
            COUNT(DISTINCT p.idPagamento) AS pagamentos,
            COALESCE(
                SUM(
                    CASE
                        WHEN p.status='Pago'
                        THEN p.valor
                        ELSE 0
                    END
                ),
                0
            ) AS recebido
         FROM doadores d
         LEFT JOIN pagamentos p
           ON p.idDoador=d.idDoador
         WHERE
            LOWER(d.email) LIKE :q
            OR d.nome LIKE :q2
            OR d.cpf=:cpf
         GROUP BY d.idDoador
         ORDER BY d.nome
         LIMIT 50"
    );

    $like = '%' . strtolower($query) . '%';

    $stmt->execute([
        ':q' => $like,
        ':q2' => '%' . $query . '%',
        ':cpf' => $digits,
    ]);

    $donors = $stmt->fetchAll();
}

require dirname(__DIR__) . '/_header.php';
?>
<div class="sc-page">
    <?php if ($error !== ''): ?>
        <div class="alert error" role="alert"><?= Support::e($error) ?></div>
    <?php endif; ?>

    <?php if ($canSearch): ?>
        <section class="sc-card" id="consulta">
            <header class="sc-heading">
                <div>
                    <h2>Localizar dados de uma pessoa</h2>
                    <p>Consulte e exporte os dados de um cadastro pelo nome, e-mail ou CPF.</p>
                </div>
            </header>
            <form method="get" class="sc-search" action="<?= APP_URL ?>/admin/privacidade/">
                <input name="q" type="search" value="<?= Support::e($query) ?>"
                       placeholder="Nome, e-mail ou CPF" aria-label="Nome, e-mail ou CPF" required>
                <button class="btn primary" type="submit">Pesquisar</button>
                <?php if ($query !== ''): ?>
                    <a class="btn" href="<?= APP_URL ?>/admin/privacidade/">Limpar</a>
                <?php endif; ?>
            </form>
            <?php if ($query !== ''): ?>
                <div class="sc-results" tabindex="0" role="region" aria-label="Resultados da busca">
                    <h2>Resultados</h2>

                    <table>
                        <thead>
                        <tr>
                            <th>Pessoa</th>
                            <th>CPF</th>
                            <th>Telefone</th>
                            <th>Pagamentos</th>
                            <th>Recebido</th>
                            <th>Dados</th>
                        </tr>
                        </thead>

                        <tbody>
                        <?php foreach ($donors as $donor): ?>
                            <tr>
                                <td>
                                    <strong>
                                        <?= Support::e(
                                            $donor['nome']
                                        ) ?>
                                    </strong>
                                    <br>
                                    <small>
                                        <?= Support::e(
                                            $donor['email']
                                        ) ?>
                                    </small>
                                </td>

                                <td>
                                    <?= Support::e(
                                        $donor['cpf']
                                    ) ?>
                                </td>

                                <td>
                                    <?= Support::e(
                                        $donor['telefone']
                                    ) ?>
                                </td>

                                <td>
                                    <?= (int)$donor['pagamentos'] ?>
                                </td>

                                <td>
                                    <?= Support::money(
                                        (float)$donor['recebido']
                                    ) ?>
                                </td>

                                <td>
                                    <a
                                        class="btn small"
                                        href="<?= APP_URL ?>/admin/privacidade/exportar.php?id=<?= (int)$donor['idDoador'] ?>"
                                    >
                                        Exportar dados
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                        <?php if (!$donors): ?>
                            <tr>
                                <td colspan="6">
                                    Nenhum cadastro encontrado.
                                </td>
                            </tr>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <section id="politica" class="sc-card">
        <header class="sc-heading">
            <div>
                <h2>Política de Privacidade</h2>
                <p>Versão publicada <strong><?= Support::e(SiteSettings::privacyVersion()) ?></strong></p>
            </div>
            <a class="btn" href="<?= APP_URL ?>/privacidade" target="_blank" rel="noopener noreferrer">
                <?= AdminMenu::icon('launch') ?> Ver política pública
            </a>
        </header>
        <?php if ($canEditPolicy): ?>
            <form class="sc-form" method="post" action="<?= APP_URL ?>/admin/privacidade/">
                <input type="hidden" name="_csrf" value="<?= Support::csrf() ?>">
                <label>
                    Versão da política
                    <input type="text" name="politica_versao" maxlength="30"
                           value="<?= Support::e($policyVersion) ?>" required>
                </label>
                <label>
                    Texto da Política de Privacidade
                    <textarea name="politica_privacidade" rows="10" required><?= Support::e($policyText) ?></textarea>
                </label>
                <label class="sc-check">
                    <input type="checkbox" name="exigir_aceite_privacidade" value="1"
                           <?= $requireConsent ? 'checked' : '' ?>>
                    Exigir aceite da Política de Privacidade antes do pagamento
                </label>
                <div class="sc-save">
                    <button class="btn primary" type="submit">Salvar política de privacidade</button>
                </div>
            </form>
        <?php endif; ?>
    </section>
</div>
<?php require dirname(__DIR__) . '/_footer.php'; ?>
