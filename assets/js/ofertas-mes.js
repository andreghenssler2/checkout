(() => {
    const grid = document.querySelector('.home-featured-offers');
    if (!grid) return;
    const cards = [...grid.querySelectorAll('.home-featured-card')];
    // As faixas laterais acompanham a cor da capa, sem cortar textos da imagem original.
    for (const photo of grid.querySelectorAll('.home-featured-image img')) {
        const tint = photo.cloneNode(false);
        tint.className = 'pl-tint';
        tint.alt = '';
        tint.setAttribute('aria-hidden', 'true');
        photo.before(tint);
    }
    const toolbar = document.querySelector('.pl-toolbar');
    if (toolbar) {
        const filters = toolbar.querySelector('.pl-filters');
        const views = toolbar.querySelector('.pl-views');
        const count = toolbar.querySelector('.home-month-count');
        const bindGroup = (group, action) => {
            const buttons = [...group.querySelectorAll('button')];
            buttons.forEach(button => button.addEventListener('click', () => {
                for (const item of buttons) item.setAttribute('aria-pressed', String(item === button));
                action(button);
            }));
            group.hidden = false;
        };
        if (filters.querySelectorAll('button').length > 2) {
            bindGroup(filters, button => {
                const filter = button.dataset.filter;
                let visible = 0;
                for (const card of cards) {
                    card.hidden = !!filter && filter !== card.dataset.category;
                    if (!card.hidden) visible++;
                }
                count.textContent = visible === 1 ? '1 oferta' : visible + ' ofertas';
            });
        }
        if (cards.length > 1) {
            bindGroup(views, button => grid.classList.toggle('pl-list', button.dataset.view === 'list'));
        }
    }

    const dialog = document.querySelector('.home-offer-dialog');
    // Sem suporte a dialog, o próprio details abre o conteúdo no cartão.
    if (!dialog || typeof dialog.showModal !== 'function') return;
    const content = dialog.querySelector('.home-dialog-content');
    grid.querySelectorAll('summary').forEach(summary => summary.setAttribute('aria-haspopup', 'dialog'));
    grid.addEventListener('click', event => {
        const summary = event.target.closest('summary');
        if (!summary) return;
        const card = summary.closest('.home-featured-card');
        const image = card.querySelector('.home-featured-image').cloneNode(true);
        image.querySelector('.pl-tint')?.remove();
        const photo = image.querySelector('img');
        if (photo) photo.loading = 'eager';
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
    dialog.addEventListener('close', () => content.replaceChildren());
})();
