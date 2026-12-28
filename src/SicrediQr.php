<?php
declare(strict_types=1);

final class SicrediQr
{
    public static function render(string $code,string $title): void
    {
        if (!str_starts_with($code,'000201') || !str_contains(strtolower($code),'br.gov.bcb.pix') || strlen($code)>2048) return;
        ?>
        <div data-sicredi-qr style="margin:20px auto;max-width:430px;text-align:center">
            <canvas hidden aria-label="<?= Support::e($title) ?>" role="img" style="max-width:100%;height:auto"></canvas>
            <label><?= Support::e($title) ?><textarea readonly rows="3" style="width:100%;margin:8px auto"><?= Support::e($code) ?></textarea></label>
            <button type="button" class="btn" aria-live="polite">Copiar código Pix</button>
        </div>
        <script src="<?= Support::e(APP_URL) ?>/assets/js/sicredi-qr.js?v=2.4.0" defer></script>
        <?php
    }
}
