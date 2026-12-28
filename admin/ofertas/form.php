<?php

require_once dirname(__DIR__, 2) . '/bootstrap.php';
Auth::require();

$id = (int)($_GET['id'] ?? $_POST['idOferta'] ?? 0);
$offer = $id ? OfertaRepository::find($id) : null;
$pageTitle = $id ? 'Editar oferta' : 'Nova oferta';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!Support::checkCsrf($_POST['_csrf'] ?? null)) {
            throw new RuntimeException('Sessão expirada.');
        }

        $image = $offer['imagem'] ?? null;

        if (
            isset($_FILES['imagem'])
            && ($_FILES['imagem']['error'] ?? UPLOAD_ERR_NO_FILE)
                === UPLOAD_ERR_OK
        ) {
            if ((int)$_FILES['imagem']['size'] > 5 * 1024 * 1024) {
                throw new RuntimeException(
                    'A imagem deve ter no máximo 5 MB.'
                );
            }

            $info = new finfo(FILEINFO_MIME_TYPE);
            $mime = $info->file(
                (string)$_FILES['imagem']['tmp_name']
            );

            $map = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp',
            ];

            if (!isset($map[$mime])) {
                throw new RuntimeException(
                    'Use imagem JPG, PNG ou WEBP.'
                );
            }

            $dir = dirname(__DIR__, 2) . '/uploads/ofertas';

            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }

            $filename = date('YmdHis')
                . '-'
                . bin2hex(random_bytes(5))
                . '.'
                . $map[$mime];

            if (
                !move_uploaded_file(
                    (string)$_FILES['imagem']['tmp_name'],
                    $dir . '/' . $filename
                )
            ) {
                throw new RuntimeException(
                    'Falha ao salvar imagem.'
                );
            }

            $image = 'uploads/ofertas/' . $filename;
        }

        $values = OfferAmount::fixedList((string)($_POST['valores_fixos'] ?? ''));

        $id = OfertaRepository::save([
            'idOferta' => $id,
            'titulo' => $_POST['titulo'] ?? '',
            'categoria' => $_POST['categoria'] ?? '',
            'descricao' => $_POST['descricao'] ?? '',
            'imagem' => $image,
            'data_inicio' => $_POST['data_inicio'] ?? null,
            'data_fim' => $_POST['data_fim'] ?? null,
            'meta_arrecadacao' =>
                $_POST['meta_arrecadacao'] ?? null,
            'meta_publica' => $_POST['meta_publica'] ?? 0,
            'prestacao_publica' =>
                $_POST['prestacao_publica'] ?? 0,
            'prestacao_titulo' =>
                $_POST['prestacao_titulo'] ?? '',
            'prestacao_texto' =>
                $_POST['prestacao_texto'] ?? '',
            'prestacao_valor' =>
                $_POST['prestacao_valor'] ?? null,
            'permitir_valor_livre' =>
                $_POST['permitir_valor_livre'] ?? 0,
            'permitir_anonimo' =>
                $_POST['permitir_anonimo'] ?? 0,
            'recorrencia_ativa' =>
                $_POST['recorrencia_ativa'] ?? 0,
            'parcelas_maximas' =>
                $_POST['parcelas_maximas'] ?? 1,
            'pix_ativo' => $_POST['pix_ativo'] ?? 0,
            'cartao_ativo' => $_POST['cartao_ativo'] ?? 0,
            'boleto_ativo' => $_POST['boleto_ativo'] ?? 0,
            'ativo' => $_POST['ativo'] ?? 0,
            'valores' => $values,
        ]);

        AuditLog::record(
            'oferta_salva',
            'ofertas',
            $id,
            'Oferta criada ou atualizada.',
            [
                'titulo' => $_POST['titulo'] ?? '',
                'meta_publica' => !empty($_POST['meta_publica']),
                'prestacao_publica' => !empty($_POST['prestacao_publica']),
            ]
        );

        Support::flash(
            'success',
            'Oferta salva com sucesso.'
        );

        Support::redirect(
            '/admin/ofertas/form.php?id=' . $id
        );
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

$offer = $id
    ? OfertaRepository::find($id)
    : $offer;

$values = $id
    ? array_column(
        OfertaRepository::values($id),
        'valor'
    )
    : [];

$shortUrl = $id
    ? ShortUrlService::urlFor(
        ShortUrlService::TYPE_OFFER,
        $id
    )
    : null;

$raised = $id
    ? OfertaRepository::amountRaised($id)
    : 0.0;

require dirname(__DIR__) . '/_header.php';
?>

<?php if ($error): ?>
    <div class="alert error">
        <?= Support::e($error) ?>
    </div>
<?php endif; ?>

<?php if ($shortUrl): ?>
    <div class="panel short-url-panel">
        <div>
            <span class="content-type-badge">
                Link e divulgação
            </span>

            <h2>URL encurtada da Oferta</h2>

            <p>
                Use o link geral ou gere links com origem para
                descobrir quais canais geram mais contribuições.
            </p>
        </div>

        <div class="short-url-control">
            <input
                type="text"
                value="<?= Support::e($shortUrl) ?>"
                readonly
            >

            <button
                class="btn"
                type="button"
                data-copy-url="<?= Support::e($shortUrl) ?>"
            >
                Copiar link
            </button>

            <a
                class="btn primary"
                href="<?= Support::e($shortUrl) ?>"
                target="_blank"
            >
                Abrir
            </a>

            <a
                class="btn"
                href="<?= APP_URL ?>/admin/qrcode.php?tipo=Oferta&id=<?= $id ?>"
            >
                Gerar QR Code
            </a>
        </div>

        <div
            class="origin-link-builder"
            data-origin-builder
            data-base-url="<?= Support::e($shortUrl) ?>"
        >
            <label>
                Origem / canal
                <input
                    type="text"
                    placeholder="instagram, whatsapp, cartaz..."
                    data-origin-input
                >
            </label>

            <label>
                Link identificado
                <input
                    type="text"
                    readonly
                    data-origin-output
                    value="<?= Support::e($shortUrl) ?>"
                >
            </label>

            <button
                class="btn"
                type="button"
                data-origin-copy
            >
                Copiar link com origem
            </button>
        </div>
    </div>
<?php endif; ?>

<form
    method="post"
    enctype="multipart/form-data"
    class="panel"
>
    <input
        type="hidden"
        name="_csrf"
        value="<?= Support::csrf() ?>"
    >

    <input
        type="hidden"
        name="idOferta"
        value="<?= $id ?>"
    >

    <div class="grid2">
        <label class="full">
            Título*
            <input
                name="titulo"
                value="<?= Support::e(
                    $offer['titulo'] ?? ''
                ) ?>"
                required
            >
            <small>
                O endereço é gerado automaticamente pelo título.
            </small>
        </label>

        <label>
            Categoria*
            <select name="categoria" required>
                <option value="">
                    Selecione a categoria
                </option>

                <?php foreach (
                    OfertaRepository::categories()
                    as $category
                ): ?>
                    <option
                        value="<?= Support::e($category) ?>"
                        <?= ($offer['categoria'] ?? '') === $category
                            ? 'selected'
                            : '' ?>
                    >
                        <?= Support::e($category) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>
            Parcelas máximas no cartão
            <select name="parcelas_maximas">
                <?php for ($i = 1; $i <= 12; $i++): ?>
                    <option
                        value="<?= $i ?>"
                        <?= (int)($offer['parcelas_maximas'] ?? 1) === $i
                            ? 'selected'
                            : '' ?>
                    >
                        <?= $i ?>x
                    </option>
                <?php endfor; ?>
            </select>

            <small>
                Este é o limite máximo da campanha.
                O Checkout também limita automaticamente
                conforme o valor: até R$ 15,00 = 1x;
                de R$ 15,01 a R$ 100,00 = até 5x;
                acima de R$ 100,00 = até 12x.
            </small>
        </label>

        <label class="full">
            Descrição
            <textarea
                name="descricao"
                rows="5"
            ><?= Support::e(
                $offer['descricao'] ?? ''
            ) ?></textarea>
        </label>

        <label>
            Início
            <input
                type="datetime-local"
                name="data_inicio"
                value="<?= !empty($offer['data_inicio'])
                    ? Support::e(
                        str_replace(
                            ' ',
                            'T',
                            substr(
                                (string)$offer['data_inicio'],
                                0,
                                16
                            )
                        )
                    )
                    : '' ?>"
            >
        </label>

        <label>
            Fim
            <input
                type="datetime-local"
                name="data_fim"
                value="<?= !empty($offer['data_fim'])
                    ? Support::e(
                        str_replace(
                            ' ',
                            'T',
                            substr(
                                (string)$offer['data_fim'],
                                0,
                                16
                            )
                        )
                    )
                    : '' ?>"
            >
        </label>

        <label>
            Valores fixos
            <input
                name="valores_fixos"
                value="<?= Support::e(
                    $_POST['valores_fixos'] ?? implode(
                        '; ',
                        array_map(
                            static fn ($v): string =>
                                number_format(
                                    (float)$v,
                                    2,
                                    ',',
                                    ''
                                ),
                            $values
                        )
                    )
                ) ?>"
                placeholder="10,00; 20,00; 50,00"
            >
            <small>
                Separe os valores por ponto e vírgula. Os que ficarem abaixo
                do mínimo serão mantidos no cadastro e ocultos no checkout.
            </small>
        </label>

        <label>
            Valor mínimo da oferta
            <input
                type="text"
                value="<?= Support::money(SiteSettings::minimumOffer($offer)) ?>"
                readonly
            >
            <small>
                <?php if (Auth::currentProfile() === 'Administrador'): ?>
                    <a href="<?= APP_URL ?>/admin/configuracoes/ofertas.php">
                        Alterar nas configurações de ofertas
                    </a>
                <?php else: ?>
                    Definido pelo administrador nas configurações de ofertas.
                <?php endif; ?>
            </small>
        </label>

        <label>
            Meta de arrecadação
            <input
                type="number"
                step="0.01"
                min="0"
                name="meta_arrecadacao"
                value="<?= Support::e(
                    $offer['meta_arrecadacao']
                    ?? ''
                ) ?>"
                placeholder="10000.00"
            >
            <?php if ($id): ?>
                <small>
                    Arrecadado atualmente:
                    <?= Support::money($raised) ?>
                </small>
            <?php endif; ?>
        </label>

        <div class="full offer-accountability-admin">
            <h3>Prestação de contas pública</h3>

            <label>
                <input
                    type="checkbox"
                    name="prestacao_publica"
                    value="1"
                    <?= !empty($offer['prestacao_publica'])
                        ? 'checked'
                        : '' ?>
                >
                Publicar prestação de contas desta Oferta
            </label>

            <div class="grid2">
                <label class="full">
                    Título da prestação
                    <input
                        name="prestacao_titulo"
                        maxlength="180"
                        value="<?= Support::e(
                            $offer['prestacao_titulo']
                            ?? ''
                        ) ?>"
                        placeholder="Prestação de contas"
                    >
                </label>

                <label>
                    Valor apresentado publicamente
                    <input
                        type="number"
                        step="0.01"
                        min="0"
                        name="prestacao_valor"
                        value="<?= Support::e(
                            $offer['prestacao_valor']
                            ?? ''
                        ) ?>"
                    >
                    <small>
                        Se ficar vazio, o sistema usa o valor arrecadado.
                    </small>
                </label>

                <label class="full">
                    Texto da prestação de contas
                    <textarea
                        name="prestacao_texto"
                        rows="6"
                    ><?= Support::e(
                        $offer['prestacao_texto']
                        ?? ''
                    ) ?></textarea>
                </label>
            </div>

            <?php if (
                $id
                && !empty($offer['prestacao_publica'])
            ): ?>
                <a
                    class="btn"
                    href="<?= APP_URL ?>/prestacao/<?= Support::e(
                        $offer['slug']
                    ) ?>"
                    target="_blank"
                >
                    Ver prestação pública
                </a>
            <?php endif; ?>
        </div>

        <label class="full">
            Imagem
            <input
                type="file"
                name="imagem"
                accept="image/jpeg,image/png,image/webp"
            >
        </label>
    </div>

    <div class="checks">
        <label>
            <input
                type="checkbox"
                name="permitir_valor_livre"
                value="1"
                <?= !isset($offer['permitir_valor_livre'])
                    || !empty($offer['permitir_valor_livre'])
                    ? 'checked'
                    : '' ?>
            >
            Permitir outro valor
        </label>

        <label>
            <input
                type="checkbox"
                name="permitir_anonimo"
                value="1"
                <?= !empty($offer['permitir_anonimo'])
                    ? 'checked'
                    : '' ?>
            >
            Permitir contribuição anônima
        </label>

        <label>
            <input
                type="checkbox"
                name="meta_publica"
                value="1"
                <?= !empty($offer['meta_publica'])
                    ? 'checked'
                    : '' ?>
            >
            Mostrar meta publicamente
        </label>

        <label>
            <input
                type="checkbox"
                name="recorrencia_ativa"
                value="1"
                <?= !empty($offer['recorrencia_ativa'])
                    ? 'checked'
                    : '' ?>
            >
            Permitir contribuição mensal recorrente
        </label>

        <label>
            <input
                type="checkbox"
                name="pix_ativo"
                value="1"
                <?= !isset($offer['pix_ativo'])
                    || !empty($offer['pix_ativo'])
                    ? 'checked'
                    : '' ?>
            >
            PIX
        </label>

        <label>
            <input
                type="checkbox"
                name="cartao_ativo"
                value="1"
                <?= !isset($offer['cartao_ativo'])
                    || !empty($offer['cartao_ativo'])
                    ? 'checked'
                    : '' ?>
            >
            Cartão de Crédito
        </label>

        <label>
            <input
                type="checkbox"
                name="boleto_ativo"
                value="1"
                <?= !empty($offer['boleto_ativo'])
                    ? 'checked'
                    : '' ?>
            >
            Boleto
        </label>

        <label>
            <input
                type="checkbox"
                name="ativo"
                value="1"
                <?= !isset($offer['ativo'])
                    || !empty($offer['ativo'])
                    ? 'checked'
                    : '' ?>
            >
            Oferta ativa
        </label>
    </div>

    <div class="alert muted">
        <strong>Recorrência mensal:</strong>
        atualmente utiliza o Cartão de Crédito pelo Asaas.
        Se o Cartão estiver configurado no PagBank, o checkout
        continuará aceitando cartão avulso, mas não oferecerá
        a opção mensal.
    </div>

    <div class="alert muted boleto-admin-note">
        <strong>Regra do Boleto:</strong>
        o vencimento será de 1 dia útil. O boleto não será
        exibido quando o vencimento ficar no mesmo dia ou após
        o encerramento da Oferta.
    </div>

    <button
        class="btn primary"
        type="submit"
    >
        Salvar oferta
    </button>
</form>

<script>
(() => {
    const builder = document.querySelector(
        '[data-origin-builder]'
    );

    if (!builder) return;

    const input = builder.querySelector(
        '[data-origin-input]'
    );

    const output = builder.querySelector(
        '[data-origin-output]'
    );

    const button = builder.querySelector(
        '[data-origin-copy]'
    );

    const base = builder.dataset.baseUrl || '';

    const normalize = value => value
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .toLowerCase()
        .replace(/[^a-z0-9_-]+/g, '-')
        .replace(/^[-_]+|[-_]+$/g, '')
        .slice(0, 80);

    function refresh() {
        const source = normalize(input.value);

        output.value = source
            ? `${base}?origem=${encodeURIComponent(source)}`
            : base;
    }

    input.addEventListener('input', refresh);

    button.addEventListener('click', async () => {
        refresh();

        try {
            await navigator.clipboard.writeText(
                output.value
            );

            const original = button.textContent;
            button.textContent = 'Copiado';

            setTimeout(() => {
                button.textContent = original;
            }, 1200);
        } catch (_) {
            output.select();
            document.execCommand('copy');
        }
    });
})();
</script>

<?php require dirname(__DIR__) . '/_footer.php'; ?>
