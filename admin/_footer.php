</main>
</div>

<script src="<?= APP_URL ?>/assets/js/admin-menu.js?v=2.2.7"></script>
<script>
document.addEventListener('click', async function (event) {
    const button = event.target.closest('[data-copy-url]');

    if (!button) {
        return;
    }

    const value = button.getAttribute('data-copy-url') || '';

    if (!value) {
        return;
    }

    const original = button.textContent;

    try {
        if (
            navigator.clipboard
            && window.isSecureContext
        ) {
            await navigator.clipboard.writeText(value);
        } else {
            const input = document.createElement('textarea');
            input.value = value;
            input.setAttribute('readonly', '');
            input.style.position = 'fixed';
            input.style.opacity = '0';
            document.body.appendChild(input);
            input.select();
            document.execCommand('copy');
            input.remove();
        }

        button.textContent = 'Copiado!';
    } catch (_) {
        button.textContent = 'Não foi possível copiar';
    }

    window.setTimeout(function () {
        button.textContent = original;
    }, 1600);
});
</script>
</body>
</html>
