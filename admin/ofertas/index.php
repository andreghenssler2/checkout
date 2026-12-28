<?php

require_once dirname(__DIR__, 2) . '/bootstrap.php';

Auth::require();

// Há instalações anteriores ao suporte a rascunhos.
$canDuplicate = is_callable([OfertaRepository::class, 'duplicate']);

if ($canDuplicate && $_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!Support::checkCsrf($_POST['_csrf'] ?? null)) {
            throw new RuntimeException('Sessão expirada.');
        }

        if (
            ($_POST['acao'] ?? '') === 'duplicar'
            && PublicationService::hasColumn('ofertas', 'status_publicacao')
        ) {
            $newId = OfertaRepository::duplicate(
                (int)($_POST['idOferta'] ?? 0)
            );

            AuditLog::record(
                'oferta_duplicada',
                'ofertas',
                $newId,
                'Oferta duplicada como rascunho.'
            );

            Support::flash(
                'success',
                'Oferta duplicada. Revise o título e as datas antes de publicar.'
            );

            Support::redirect(
                '/admin/ofertas/form.php?id=' . $newId
            );
        }
    } catch (Throwable $e) {
        Support::flash('error', $e->getMessage());
        Support::redirect('/admin/ofertas/');
    }
}

$pageTitle = 'Planos de oferta';

[$selectedYear, $years] = AdminYearFilter::resolve(
    $_GET['ano'] ?? null,
    OfertaRepository::years()
);

$items = OfertaRepository::all(
    $selectedYear
);

require dirname(__DIR__) . '/_header.php';
?>

<div class="admin-list-toolbar">
    <div class="actions">
        <a
            class="btn primary"
            href="<?= APP_URL ?>/admin/ofertas/form.php"
        >
            + Nova oferta
        </a>
    </div>

    <form
        method="get"
        class="admin-year-filter"
    >
        <label>
            Ano

            <select
                name="ano"
                onchange="this.form.submit()"
            >
                <option value="" <?= $selectedYear === null ? 'selected' : '' ?>>
                    Todos os anos
                </option>

                <?php foreach ($years as $filterYear): ?>
                    <option
                        value="<?= (int)$filterYear ?>"
                        <?= $selectedYear === (int)$filterYear
                            ? 'selected'
                            : '' ?>
                    >
                        <?= (int)$filterYear ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <?php if ($selectedYear !== null): ?>
            <a
                class="btn"
                href="<?= APP_URL ?>/admin/ofertas/?ano="
            >
                Limpar filtro
            </a>
        <?php endif; ?>
    </form>
</div>

<?php if ($selectedYear !== null): ?>
    <div class="admin-filter-result">
        Exibindo Ofertas de
        <strong><?= $selectedYear ?></strong>.
        <span>
            <?= count($items) ?>
            registro(s) encontrado(s).
        </span>
    </div>
<?php endif; ?>

<div class="panel tablewrap">
    <table>
        <thead>
        <tr>
            <th>Título</th>
            <th>Categoria</th>
            <th>Período</th>
            <th>PIX</th>
            <th>Cartão</th>
            <th>Status</th>
            <th>Link curto</th>
            <th></th>
        </tr>
        </thead>

        <tbody>
        <?php foreach ($items as $o): ?>
            <tr>
                <td>
                    <strong>
                        <?= Support::e($o['titulo']) ?>
                    </strong>
                    <br>
                    <small>
                        /oferta/<?= Support::e($o['slug']) ?>
                    </small>
                </td>

                <td>
                    <span class="badge muted">
                        <?= Support::e(
                            OfertaRepository::categoryLabel(
                                $o['categoria'] ?? 'Local'
                            )
                        ) ?>
                    </span>
                </td>

                <td>
                    <?= Support::e($o['data_inicio'] ?: '—') ?>
                    <br>
                    <?= Support::e($o['data_fim'] ?: '—') ?>
                </td>

                <td>
                    <?= $o['pix_ativo'] ? 'Sim' : 'Não' ?>
                </td>

                <td>
                    <?= $o['cartao_ativo'] ? 'Sim' : 'Não' ?>
                </td>

                <td>
                    <span
                        class="badge <?= (
                            !empty($o['ativo'])
                            && ($o['status_publicacao'] ?? 'Publicado') === 'Publicado'
                        )
                            ? 'paid'
                            : 'muted' ?>"
                    >
                        <?= isset($o['status_publicacao'])
                            ? Support::e($o['status_publicacao'] . (!empty($o['ativo']) ? '' : ' / Inativa'))
                            : (!empty($o['ativo']) ? 'Ativa' : 'Inativa') ?>
                    </span>
                </td>

                <td>
                    <?php
                    $shortUrl = ShortUrlService::urlFor(
                        ShortUrlService::TYPE_OFFER,
                        (int)$o['idOferta']
                    );
                    ?>

                    <a
                        href="<?= Support::e($shortUrl) ?>"
                        target="_blank"
                    >
                        <?= Support::e(
                            str_replace(
                                APP_URL . '/',
                                '',
                                $shortUrl
                            )
                        ) ?>
                    </a>

                    <br>

                    <button
                        class="btn small"
                        type="button"
                        data-copy-url="<?= Support::e($shortUrl) ?>"
                    >
                        Copiar
                    </button>
                </td>

                <td>
                    <a
                        class="btn small"
                        href="<?= APP_URL ?>/admin/ofertas/form.php?id=<?= (int)$o['idOferta'] ?>"
                    >
                        Editar
                    </a>

                    <a
                        class="btn small"
                        target="_blank"
                        href="<?= APP_URL ?>/oferta/<?= Support::e($o['slug']) ?>"
                    >
                        Abrir
                    </a>

                    <?php if ($canDuplicate && isset($o['status_publicacao'])): ?>
                        <form
                            method="post"
                            class="inline-form"
                            onsubmit="return confirm('Duplicar esta Oferta como rascunho?');"
                        >
                            <input
                                type="hidden"
                                name="_csrf"
                                value="<?= Support::csrf() ?>"
                            >
                            <input
                                type="hidden"
                                name="acao"
                                value="duplicar"
                            >
                            <input
                                type="hidden"
                                name="idOferta"
                                value="<?= (int)$o['idOferta'] ?>"
                            >
                            <button
                                class="btn small"
                                type="submit"
                            >
                                Duplicar
                            </button>
                        </form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>

        <?php if (!$items): ?>
            <tr>
                <td colspan="8">
                    Nenhuma Oferta encontrada
                    <?= $selectedYear !== null
                        ? 'para o ano selecionado.'
                        : '.' ?>
                </td>
            </tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
