(() => {
    const grid = document.querySelector('.home-featured-offers');
    const dialog = document.querySelector('.home-offer-dialog');

    // Sem suporte a dialog, o próprio <details> abre o conteúdo no cartão.
    if (!grid || !dialog || typeof dialog.showModal !== 'function') return;

    const content = dialog.querySelector('.home-dialog-content');
    grid.querySelectorAll('summary').forEach(summary => {
        summary.setAttribute('aria-haspopup', 'dialog');
    });

    grid.addEventListener('click', event => {
        const summary = event.target.closest('summary');
        if (!summary) return;

        const card = summary.closest('.home-featured-card');
        const image = card.querySelector('.home-featured-image').cloneNode(true);
        const title = card.querySelector('h2').cloneNode(true);
        const info = card.querySelector('.home-offer-info').cloneNode(true);
        title.id = 'home-dialog-title';
        info.querySelector('.home-offer-category').after(title);
        content.replaceChildren(image, info);

        dialog.showModal();
        dialog.scrollTop = 0;
        event.preventDefault();
    });

    dialog.addEventListener('click', event => {
        if (event.target === dialog) dialog.close();
    });
})();
