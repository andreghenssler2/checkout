(() => {
    'use strict';
    const layout = document.querySelector('[data-admin-layout]');
    if (!layout) return;

    const side = layout.querySelector('[data-admin-sidebar]');
    const main = layout.querySelector('main.admin-main');
    const trigger = layout.querySelector('[data-admin-menu-toggle]');
    const close = side.querySelector('[data-admin-menu-close]');
    const backdrop = layout.querySelector('[data-admin-menu-overlay]');
    const shortcuts = layout.querySelector('.am-shortcuts');
    const groups = [...side.querySelectorAll('.am-group')];
    const mobile = window.matchMedia('(max-width: 900px)');
    const storageKey = 'checkout_admin_menu_collapsed';

    function keepVisible(node) {
        const nav = side.querySelector('.am-menu');
        if (!node || !nav) return;
        const area = nav.getBoundingClientRect();
        const item = node.getBoundingClientRect();
        if (item.top < area.top || item.height > area.height) {
            nav.scrollTop += item.top - area.top;
        } else if (item.bottom > area.bottom) {
            nav.scrollTop += item.bottom - area.bottom + 4;
        }
    }

    // O grupo aberto pelo servidor acompanha a página ativa. O primeiro clique
    // em outro grupo também fecha o anterior em navegadores sem details[name].
    groups.forEach(group => {
        group.addEventListener('toggle', () => {
            if (!group.open) return;
            groups.forEach(other => {
                if (other !== group) other.open = false;
            });
            if (!side.inert) keepVisible(group);
        });
    });

    function setVisible(visible, focus = false) {
        const modal = mobile.matches && visible;
        layout.classList.toggle('admin-menu-open', modal);
        layout.classList.toggle('admin-menu-collapsed', !mobile.matches && !visible);
        document.body.classList.toggle('admin-menu-lock', modal);
        trigger.setAttribute('aria-expanded', String(visible));
        trigger.setAttribute('aria-label', visible ? 'Recolher menu' : 'Abrir menu');
        side.inert = !visible;
        main.inert = modal;
        if (modal) {
            side.setAttribute('role', 'dialog');
            side.setAttribute('aria-modal', 'true');
            if (shortcuts) shortcuts.open = false;
            close.focus({preventScroll: true});
        } else {
            side.removeAttribute('aria-modal');
            side.removeAttribute('role');
            if (focus) trigger.focus({preventScroll: true});
        }
        if (visible) keepVisible(side.querySelector('[aria-current="page"]'));
    }

    function resetView() {
        let collapsed = false;
        try { collapsed = localStorage.getItem(storageKey) === '1'; } catch (_) {}
        setVisible(!mobile.matches && !collapsed, side.contains(document.activeElement));
    }

    trigger.addEventListener('click', () => {
        const show = trigger.getAttribute('aria-expanded') !== 'true';
        if (!mobile.matches) {
            try { localStorage.setItem(storageKey, show ? '0' : '1'); } catch (_) {}
        }
        setVisible(show);
    });

    [backdrop, close].forEach(el => el.addEventListener('click', () => setVisible(false, true)));
    side.addEventListener('click', e => {
        if (mobile.matches && e.target.closest('a')) setVisible(false, true);
    });
    document.addEventListener('click', e => {
        if (shortcuts && (!shortcuts.contains(e.target) || e.target.closest('a'))) {
            shortcuts.open = false;
        }
    });
    document.addEventListener('focusin', e => {
        if (shortcuts && !shortcuts.contains(e.target)) shortcuts.open = false;
    });
    document.addEventListener('keydown', e => {
        if (e.key === 'Escape' && shortcuts?.open) {
            shortcuts.open = false;
            shortcuts.querySelector('summary').focus();
            return;
        }
        if (!layout.classList.contains('admin-menu-open')) return;
        if (e.key === 'Escape') {
            e.preventDefault();
            setVisible(false, true);
        }
        if (e.key === 'Tab') {
            const links = [...side.querySelectorAll('a[href], button, summary')]
                .filter(el => el.getClientRects().length);
            const first = links[0], last = links[links.length - 1];
            if (e.shiftKey && document.activeElement === first) {
                e.preventDefault();
                last.focus();
            } else if (!e.shiftKey && document.activeElement === last) {
                e.preventDefault();
                first.focus();
            }
        }
    });
    if (mobile.addEventListener) mobile.addEventListener('change', resetView);
    else mobile.addListener(resetView);
    resetView();
})();
