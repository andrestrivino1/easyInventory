{{-- Confirmación común para formularios de eliminar: <form class="ei-confirm-delete" data-name="..."> --}}
<script>
document.addEventListener('submit', function (e) {
    const form = e.target.closest('form.ei-confirm-delete');
    if (!form || form.dataset.confirmed === '1') return;
    e.preventDefault();
    const name = form.dataset.name ? '«' + form.dataset.name + '»' : 'este registro';
    Swal.fire({
        title: '¿' + (form.dataset.action || 'Eliminar') + ' ' + name + '?',
        text: form.dataset.message || 'Esta acción no se puede deshacer.',
        icon: form.dataset.tone ? 'question' : 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, ' + (form.dataset.action || 'Eliminar').toLowerCase(),
        cancelButtonText: 'Cancelar',
        confirmButtonColor: { success: '#15803d', primary: '#1d5fbf' }[form.dataset.tone] || '#b91c1c',
        cancelButtonColor: '#6b7280',
        reverseButtons: true,
        focusCancel: true
    }).then(function (result) {
        if (result.isConfirmed) {
            form.dataset.confirmed = '1';
            form.submit();
        }
    });
});
</script>
