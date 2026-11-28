{{-- Filtro instantáneo sobre las filas visibles: <input data-ei-filter="#id-de-la-tabla"> --}}
<script>
document.addEventListener('input', function (e) {
    const target = e.target.dataset && e.target.dataset.eiFilter;
    if (!target) return;
    const table = document.querySelector(target);
    if (!table) return;
    const plain = s => s.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    const words = plain(e.target.value).split(/\s+/).filter(Boolean);
    let visible = 0;
    table.querySelectorAll('tbody tr:not(.ei-filter-empty)').forEach(function (row) {
        const show = words.every(w => plain(row.textContent).includes(w));
        row.style.display = show ? '' : 'none';
        if (show) visible++;
    });
    let empty = table.querySelector('tbody tr.ei-filter-empty');
    if (!visible && words.length) {
        if (!empty) {
            empty = document.createElement('tr');
            empty.className = 'ei-filter-empty';
            empty.innerHTML = '<td class="ei-empty" colspan="99"><i class="bi bi-search"></i>Ningún resultado en esta página.</td>';
            table.querySelector('tbody').appendChild(empty);
        }
        empty.style.display = '';
    } else if (empty) {
        empty.style.display = 'none';
    }
});
</script>
