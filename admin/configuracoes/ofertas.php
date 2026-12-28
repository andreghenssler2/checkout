<?php
require_once dirname(__DIR__, 2) . '/bootstrap.php';
Auth::require();
AdminPermissionService::requirePermission('site');
$siteSettingsScreen = true;
$error = '';
$pageTitle = 'Configurações de ofertas';
$canChangeMinimum = Auth::currentProfile() === 'Administrador';
$minimumField = number_format(SiteSettings::minimumOffer(), 2, ',', '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canChangeMinimum) {
        http_response_code(403);
        exit('Somente o administrador pode alterar o valor mínimo das ofertas.');
    }
    try {
        if (!Support::checkCsrf($_POST['_csrf'] ?? null)) {
            throw new RuntimeException('Sessão expirada. Atualize a página e tente novamente.');
        }
        $minimumField = is_string($_POST['valor_minimo_ofertas'] ?? null)
            ? trim($_POST['valor_minimo_ofertas']) : '';
        $minimum = SiteSettings::saveOfferMinimum($minimumField);
        AuditLog::record(
            'minimo_ofertas_atualizado', 'configuracoes_site', 1,
            'Valor mínimo das ofertas atualizado.', ['valor_minimo_ofertas' => $minimum]
        );
        Support::flash('success', 'Valor mínimo das ofertas salvo.');
        Support::redirect('/admin/configuracoes/ofertas.php');
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$fixedOffers = [];
if ($canChangeMinimum) {
    try {
        $fixedOffers = OfertaRepository::fixedOfferLimits();
    } catch (PDOException $e) {
        // A consulta de aviso não impede o acesso às demais configurações.
        $fixedOffers = null;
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
                <h2>Valor mínimo das ofertas</h2>
                <p>Esta regra vale para todas as campanhas de ofertas do site.</p>
            </div>
            <a class="btn" href="<?= APP_URL ?>/admin/ofertas/">Gerenciar ofertas</a>
        </header>
        <?php if ($canChangeMinimum): ?>
            <form class="sc-form" method="post">
                <input type="hidden" name="_csrf" value="<?= Support::csrf() ?>">
                <label for="valor-minimo-ofertas">Valor mínimo (R$)</label>
                <input
                    id="valor-minimo-ofertas"
                    name="valor_minimo_ofertas"
                    type="text"
                    inputmode="decimal"
                    maxlength="13"
                    style="max-width: 16rem"
                    value="<?= Support::e($minimumField) ?>"
                    placeholder="Ex. 5,50"
                    aria-describedby="ajuda-minimo-ofertas"
                    required
                >
                <p id="ajuda-minimo-ofertas" class="form-note">
                    O novo mínimo também será aplicado às ofertas já cadastradas.
                    Os valores fixos menores ficarão ocultos. Os palpites e as contribuições
                    mensais já contratadas permanecem iguais.
                </p>
                <?php if ($fixedOffers === null): ?>
                    <p class="form-note">Não foi possível conferir as ofertas que aceitam somente valores fixos.</p>
                <?php elseif ($fixedOffers): ?>
                    <div id="aviso-valores-fixos" class="alert warning" role="status" hidden>
                        <strong>Com esse mínimo, as ofertas abaixo ficam sem opções de pagamento.</strong>
                        Ajuste os valores fixos ou habilite “Permitir outro valor” no cadastro.
                        <ul>
                            <?php foreach ($fixedOffers as $fixedOffer): ?>
                                <li data-maximum="<?= (float)$fixedOffer['maior_valor'] ?>">
                                    <a href="<?= APP_URL ?>/admin/ofertas/form.php?id=<?= (int)$fixedOffer['idOferta'] ?>">
                                        <u><?= Support::e($fixedOffer['titulo']) ?></u>
                                    </a>
                                    (máximo de <?= Support::money((float)$fixedOffer['maior_valor']) ?>)
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
                <script>
                (() => {
                    const field = document.getElementById('valor-minimo-ofertas');
                    const warning = document.getElementById('aviso-valores-fixos');
                    function validate() {
                        let raw = field.value.trim();
                        if (/^[1-9]\d{0,2}(?:\.\d{3}){1,2},\d{1,2}$/.test(raw)) {
                            raw = raw.replace(/\./g, '');
                        }
                        const minimum = /^\d{1,8}(?:[,.]\d{1,2})?$/.test(raw)
                            ? Number(raw.replace(',', '.')) : 0;
                        field.setCustomValidity(minimum > 0 ? ''
                            : 'Informe um valor maior que zero com até duas casas decimais.');
                        if (!warning) return;
                        let unavailable = false;
                        warning.querySelectorAll('[data-maximum]').forEach(item => {
                            item.hidden = Number(item.dataset.maximum) >= minimum;
                            if (!item.hidden) unavailable = true;
                        });
                        warning.hidden = !unavailable;
                    }
                    field.addEventListener('input', validate);
                    validate();
                })();
                </script>
                <div class="sc-save">
                    <button type="submit" class="btn primary">Salvar valor mínimo</button>
                </div>
            </form>
        <?php else: ?>
            <div class="sc-form">
                <strong><?= SiteSettings::configuredOfferMinimum() === null
                    ? 'Definido por oferta' : Support::money(SiteSettings::minimumOffer()) ?></strong>
                <p class="form-note">Somente o administrador pode alterar este valor.</p>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php require dirname(__DIR__) . '/_footer.php'; ?>
