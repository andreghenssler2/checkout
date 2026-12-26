<?php

require_once dirname(__DIR__) . '/bootstrap.php';
Auth::require();

$type = (string)(
    $_GET['tipo']
    ?? ''
);

$id = (int)(
    $_GET['id']
    ?? 0
);

$source =
    MarketingService::sanitizeSource(
        $_GET['origem']
        ?? null
    );

if (
    !in_array(
        $type,
        [
            ShortUrlService::TYPE_OFFER,
            ShortUrlService::TYPE_PREDICTION,
        ],
        true
    )
    || $id <= 0
) {
    http_response_code(400);
    die('Referência inválida.');
}

$baseUrl =
    ShortUrlService::urlFor(
        $type,
        $id
    );

$url =
    MarketingService::withSource(
        $baseUrl,
        $source
    );

if ($type === ShortUrlService::TYPE_OFFER) {
    $item = OfertaRepository::find($id);
} else {
    $item = PalpiteRepository::find($id);
}

if (!$item) {
    http_response_code(404);
    die('Item não encontrado.');
}

$pageTitle = 'QR Code';

require __DIR__ . '/_header.php';
?>

<div class="panel qr-admin-panel">
    <span class="content-type-badge">
        QR Code
    </span>

    <h2>
        <?= Support::e(
            $item['titulo']
            ?? $type
        ) ?>
    </h2>

    <form
        method="get"
        class="qr-source-form"
    >
        <input
            type="hidden"
            name="tipo"
            value="<?= Support::e($type) ?>"
        >

        <input
            type="hidden"
            name="id"
            value="<?= $id ?>"
        >

        <label>
            Origem do QR Code
            <input
                name="origem"
                value="<?= Support::e(
                    $source
                    ?? ''
                ) ?>"
                placeholder="cartaz, igreja, evento..."
            >
            <small>
                Opcional. Serve para identificar de onde
                vieram as contribuições.
            </small>
        </label>

        <button
            class="btn"
            type="submit"
        >
            Atualizar QR Code
        </button>
    </form>

    <div
        class="qr-code-box"
        id="qrCode"
        data-url="<?= Support::e($url) ?>"
    ></div>

    <label>
        URL
        <input
            id="qrUrl"
            value="<?= Support::e($url) ?>"
            readonly
        >
    </label>

    <div class="actions">
        <button
            class="btn primary"
            type="button"
            id="downloadQr"
        >
            Baixar PNG
        </button>

        <button
            class="btn"
            type="button"
            onclick="navigator.clipboard.writeText(document.getElementById('qrUrl').value)"
        >
            Copiar URL
        </button>

        <a
            class="btn"
            href="<?= Support::e($url) ?>"
            target="_blank"
        >
            Abrir
        </a>
    </div>

    <p class="form-note">
        O QR Code aponta para o link curto. Mesmo que o
        título da Oferta ou Palpite seja alterado, o código
        continuará funcionando.
    </p>
</div>

<script
    src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"
    referrerpolicy="no-referrer"
></script>

<script>
(() => {
    const box = document.getElementById('qrCode');

    if (
        !box
        || typeof QRCode !== 'function'
    ) {
        if (box) {
            box.textContent =
                'Não foi possível carregar o gerador de QR Code.';
        }

        return;
    }

    const url = box.dataset.url;

    new QRCode(box, {
        text: url,
        width: 320,
        height: 320,
        correctLevel: QRCode.CorrectLevel.H
    });

    document
        .getElementById('downloadQr')
        .addEventListener('click', () => {
            const canvas =
                box.querySelector('canvas');

            const image =
                box.querySelector('img');

            let href = '';

            if (canvas) {
                href = canvas.toDataURL(
                    'image/png'
                );
            } else if (image) {
                href = image.src;
            }

            if (!href) return;

            const link =
                document.createElement('a');

            link.href = href;
            link.download =
                'qrcode-<?= Support::e(
                    Support::slug(
                        (string)($item['titulo'] ?? 'checkout')
                    )
                ) ?>.png';

            link.click();
        });
})();
</script>

<?php require __DIR__ . '/_footer.php'; ?>
