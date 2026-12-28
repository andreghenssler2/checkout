/* Em telas pequenas, os rótulos acompanham cada célula da tabela.
   Mantém o HTML original para impressão e para leitura sem JavaScript. */
(() => {
    function labelRows(table) {
        const head = table.tHead;
        if (!head || head.rows.length !== 1 || table.tFoot || table.querySelector('table')) return;
        const columns = [...head.rows[0].cells];
        if (columns.length < 4 || columns.some(col => col.colSpan !== 1)) return;
        const names = columns.map(cell => cell.textContent.trim());
        const sync = () => {
            const rows = [...table.tBodies].flatMap(body => [...body.rows]);
            const simple = rows.length > 0 && rows.every(row => row.cells.length === names.length &&
                [...row.cells].every(cell => cell.rowSpan === 1 && cell.colSpan === 1));
            table.classList.toggle('pl-compact-table', simple);
            if (!simple) return;
            for (const row of rows) {
                [...row.cells].forEach((cell, index) => {
                    cell.dataset.columnLabel = names[index] || 'Ações';
                });
            }
        };
        sync();
        // A lista de pagamentos é atualizada pelo painel mesmo sem recarregar a página.
        if (table.querySelector('[data-payment-table-body]')) {
            new MutationObserver(sync).observe(table, {childList:true, subtree:true});
        }
    }
    document.querySelectorAll('.admin-list-toolbar ~ .tablewrap > table, .dashboard-grid-two ~ .tablewrap > table, .payment-admin-filter ~ .tablewrap > table, .sc-results > table, .donor-portal .tablewrap > table').forEach(labelRows);
})();
