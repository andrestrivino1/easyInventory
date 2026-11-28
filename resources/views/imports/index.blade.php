@extends('layouts.app')

@section('content')
<style>
    .table-wrapper {
        overflow-x: auto;
        width: 100%;
        -webkit-overflow-scrolling: touch;
        margin-top: 20px;
    }
    .table-wrapper::-webkit-scrollbar {
        height: 8px;
    }
    .table-wrapper::-webkit-scrollbar-track {
        background: #f1f1f1;
        border-radius: 4px;
    }
    .table-wrapper::-webkit-scrollbar-thumb {
        background: #888;
        border-radius: 4px;
    }
    .table-wrapper::-webkit-scrollbar-thumb:hover {
        background: #555;
    }
    .imports-table {
        width: 100%;
        min-width: 1800px;
        border-collapse: collapse;
        background: white;
        border-radius: 10px;
        overflow: hidden;
        box-shadow: 0 4px 10px rgba(0, 0, 0, 0.08);
        font-size: 12px;
    }
    .imports-table th {
        background: var(--ei-primary);
        color: white;
        text-align: left;
        padding: 10px 8px;
        font-size: 11px;
        font-weight: 600;
        letter-spacing: 0.2px;
        white-space: nowrap;
    }
    .imports-table td {
        padding: 10px 8px;
        border-bottom: 1px solid #ebebeb;
        vertical-align: middle;
        font-size: 11px;
    }
    .imports-table th:nth-child(1),
    .imports-table td:nth-child(1) {
        min-width: 90px;
        max-width: 90px;
    }
    .imports-table th:nth-child(2),
    .imports-table td:nth-child(2) {
        min-width: 120px;
        max-width: 120px;
    }
    .imports-table th:nth-child(3),
    .imports-table td:nth-child(3),
    .imports-table th:nth-child(4),
    .imports-table td:nth-child(4),
    .imports-table th:nth-child(5),
    .imports-table td:nth-child(5) {
        min-width: 110px;
        max-width: 110px;
    }
    .imports-table th:nth-child(6),
    .imports-table td:nth-child(6),
    .imports-table th:nth-child(7),
    .imports-table td:nth-child(7) {
        min-width: 100px;
        max-width: 100px;
    }
    .imports-table th:nth-child(8),
    .imports-table td:nth-child(8),
    .imports-table th:nth-child(9),
    .imports-table td:nth-child(9),
    .imports-table th:nth-child(10),
    .imports-table td:nth-child(10) {
        min-width: 100px;
        max-width: 100px;
    }
    .imports-table th:nth-child(11),
    .imports-table td:nth-child(11) {
        min-width: 120px;
        max-width: 120px;
    }
    .imports-table th:nth-child(12),
    .imports-table td:nth-child(12) {
        min-width: 80px;
        max-width: 80px;
    }
    .imports-table th:nth-child(13),
    .imports-table td:nth-child(13) {
        min-width: 100px;
        max-width: 100px;
    }
    .imports-table th:nth-child(14),
    .imports-table td:nth-child(14) {
        min-width: 120px;
        max-width: 120px;
    }
    .imports-table th:nth-child(15),
    .imports-table td:nth-child(15) {
        min-width: 200px;
        max-width: 200px;
    }
    .imports-table th:nth-child(16),
    .imports-table td:nth-child(16) {
        min-width: 120px;
        max-width: 120px;
    }
    .imports-table tbody tr:last-child td {
        border-bottom: none;
    }
    .imports-table tr:hover {
        background: #f2f8ff;
    }
    .imports-table tr.row-admin-confirmed {
        background: #e9ecef;
        opacity: 0.85;
    }
    .imports-table tr.row-admin-confirmed:hover {
        background: #dee2e6;
    }
    .actions {
        white-space: nowrap;
        display: flex;
        gap: 8px;
        align-items: center;
        flex-wrap: wrap;
    }
    .actions button,
    .actions a {
        padding: 6px 12px;
        border: none;
        border-radius: 6px;
        cursor: pointer;
        font-size: 12px;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-weight: 500;
        transition: opacity 0.2s;
        white-space: nowrap;
    }
    .actions button:hover,
    .actions a:hover {
        opacity: 0.9;
    }
    .actions form {
        display: inline-flex;
        margin: 0;
    }
    .btn-download {
        background: #198754;
        color: white;
    }
    .btn-report {
        background: var(--ei-primary);
        color: white;
    }
    .btn-delete {
        background: #dc3545;
        color: white;
        border: none;
        padding: 6px 12px;
        border-radius: 6px;
        font-size: 12px;
        cursor: pointer;
        transition: background 0.2s;
    }
    .btn-delete:hover {
        background: #c82333;
    }
    .status-badge {
        padding: 3px 8px;
        border-radius: 10px;
        font-size: 10px;
        font-weight: 500;
        display: inline-block;
    }
    .status-pending {
        background: #ffc107;
        color: #212529;
    }
    .row-nationalized {
        background-color: #d4edda !important;
    }
    .row-nationalized:hover {
        background-color: #c3e6cb !important;
    }
    .btn-nationalize {
        background: #28a745;
        color: white;
        border: none;
        padding: 6px 12px;
        border-radius: 6px;
        cursor: pointer;
        font-size: 12px;
        display: inline-flex;
        align-items: center;
        gap: 4px;
    }
    .btn-nationalize:hover {
        background: #218838;
        opacity: 0.9;
    }
    .btn-nationalized {
        background: #6c757d;
        color: white;
        border: none;
        padding: 6px 12px;
        border-radius: 6px;
        font-size: 12px;
        display: inline-flex;
        align-items: center;
        gap: 4px;
        cursor: default;
    }
    .status-completed {
        background: #4caf50;
        color: white;
    }
    .status-in-transit {
        background: #0dcaf0;
        color: #212529;
    }
    .progress-container {
        margin: 8px 0;
    }
    .progress-bar-wrapper {
        background: #e9ecef;
        border-radius: 8px;
        height: 16px;
        overflow: hidden;
        position: relative;
        margin-top: 4px;
    }
    .progress-bar-fill {
        height: 100%;
        background: linear-gradient(90deg, #28a745 0%, #20c997 100%);
        border-radius: 8px;
        transition: width 0.3s ease;
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-size: 9px;
        font-weight: 600;
    }
    .file-viewer {
        display: inline-flex;
        align-items: center;
        gap: 2px;
        padding: 2px 6px;
        background: #e3f2fd;
        color: #1565c0;
        border-radius: 3px;
        text-decoration: none;
        font-size: 9px;
        font-weight: 500;
        transition: background 0.2s;
        white-space: nowrap;
    }
    .file-viewer:hover {
        background: #bbdefb;
        color: #0d47a1;
    }
    .file-viewer i {
        font-size: 11px;
    }
    .files-container {
        display: flex;
        flex-direction: column;
        gap: 8px;
        max-width: 100%;
    }
    .files-section {
        display: flex;
        flex-direction: column;
        gap: 4px;
    }
    .files-section-title {
        font-size: 10px;
        font-weight: 600;
        color: #666;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin-bottom: 2px;
    }
    .files-grid {
        display: flex;
        flex-wrap: wrap;
        gap: 3px;
    }
    .container-files {
        background: #f8f9fa;
        border: 1px solid #e0e0e0;
        border-radius: 4px;
        padding: 4px 6px;
        margin-bottom: 4px;
    }
    .container-ref {
        font-size: 10px;
        font-weight: 600;
        color: #495057;
        margin-bottom: 3px;
    }
    .documents-section {
        border-top: 1px solid #e0e0e0;
        padding-top: 6px;
        margin-top: 4px;
    }
</style>

<div class="container-fluid" style="padding-top:32px; padding-bottom:40px; min-height:88vh;">
    <div class="mx-auto" style="max-width:1400px;">
        @if(session('success') || session('error') || session('warning') || session('pdfs_omitted_info'))
        <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
        <script>
        document.addEventListener('DOMContentLoaded', function() {
            @if(session('success'))
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon: 'success',
                    title: '{{ session('success') }}',
                    timer: 3300,
                    timerProgressBar: true,
                    showConfirmButton: false
                });
            @endif
            @if(session('error'))
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon: 'error',
                    title: '{{ session('error') }}',
                    timer: 3800,
                    timerProgressBar: true,
                    showConfirmButton: false
                });
            @endif
            @if(session('warning'))
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon: 'warning',
                    title: '{{ session('warning') }}',
                    timer: 3500,
                    timerProgressBar: true,
                    showConfirmButton: false
                });
            @endif
            @if(session('pdfs_omitted_info'))
                @php
                    $omittedInfo = session('pdfs_omitted_info');
                    $omittedList = is_array($omittedInfo['omitted_list']) ? $omittedInfo['omitted_list'] : [];
                    $omittedListText = implode(', ', array_slice($omittedList, 0, 5));
                    if (count($omittedList) > 5) {
                        $omittedListText .= ' y ' . (count($omittedList) - 5) . ' más';
                    }
                @endphp
                Swal.fire({
                    icon: 'warning',
                    title: 'PDFs Omitidos en el Reporte',
                    html: `
                        <div style="text-align: left;">
                            <p><strong>DO:</strong> {{ $omittedInfo['do_code'] ?? 'N/A' }}</p>
                            <p><strong>Total de PDFs:</strong> {{ $omittedInfo['total_pdfs'] ?? 0 }}</p>
                            <p><strong>PDFs incluidos:</strong> {{ $omittedInfo['included_pdfs'] ?? 0 }} (1 reporte + {{ ($omittedInfo['included_pdfs'] ?? 1) - 1 }} PDFs adjuntos)</p>
                            <p><strong>PDFs omitidos:</strong> <span style="color: #dc3545; font-weight: bold;">{{ $omittedInfo['omitted_pdfs'] ?? 0 }}</span></p>
                            <p style="margin-top: 10px;"><strong>Razón:</strong> {{ $omittedInfo['reason'] ?? 'Compresión no soportada' }}</p>
                            @if(!empty($omittedList))
                            <div style="margin-top: 15px; padding: 10px; background: #fff3cd; border-radius: 4px; border-left: 4px solid #ffc107;">
                                <strong>PDFs que no pudieron incluirse:</strong>
                                <ul style="margin: 8px 0 0 20px; padding: 0;">
                                    @foreach(array_slice($omittedList, 0, 10) as $omittedPdf)
                                        <li style="margin: 4px 0;">{{ $omittedPdf }}</li>
                                    @endforeach
                                    @if(count($omittedList) > 10)
                                        <li style="margin: 4px 0; color: #666;">... y {{ count($omittedList) - 10 }} más</li>
                                    @endif
                                </ul>
                            </div>
                            @endif
                            <p style="margin-top: 15px; font-size: 12px; color: #666;">
                                <strong>Nota:</strong> Algunos PDFs no pudieron ser incluidos porque utilizan una técnica de compresión no soportada por la versión gratuita de la librería FPDI. 
                                Para incluir estos PDFs, considere convertirlos a un formato compatible o usar una librería de pago.
                            </p>
                        </div>
                    `,
                    confirmButtonText: 'Entendido',
                    confirmButtonColor: 'var(--ei-primary)',
                    width: '600px',
                    allowOutsideClick: false
                }).then(() => {
                    // Limpiar la información después de que el usuario confirme el mensaje
                    fetch('{{ route("imports.clear-omitted-info") }}', {
                        method: 'POST',
                        headers: {
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'Content-Type': 'application/json'
                        }
                    }).catch(error => console.error('Error al limpiar información:', error));
                });
            @endif
        });
        </script>
        @endif

        <x-page-header title="Importaciones" subtitle="Seguimiento de cada DO: llegada, contenedores, bodega, liquidación y crédito.">
            <a href="{{ route('imports.export-all-reports') }}" class="ei-btn ei-btn-secondary"><i class="bi bi-file-earmark-pdf"></i> Informe general</a>
            <a href="{{ route('imports.export-excel', request()->query()) }}" class="ei-btn ei-btn-secondary"><i class="bi bi-file-earmark-excel"></i> Excel</a>
            <a href="{{ route('imports.create') }}" class="ei-btn ei-btn-primary"><i class="bi bi-plus-lg"></i> Nueva importación</a>
        </x-page-header>

        <!-- Filtros y Búsqueda -->
        <div style="background: white; padding: 20px; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); margin-bottom: 24px;">
            <form method="GET" action="{{ route('imports.index') }}" id="filter-form" style="display: flex; flex-wrap: wrap; gap: 15px; align-items: flex-end;">
                <!-- Campo de búsqueda -->
                <div style="flex: 1; min-width: 250px;">
                    <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #333; font-size: 13px;">Buscar</label>
                    <div style="position: relative;">
                        <input type="text" name="search" id="search-imports" class="form-control" value="{{ request('search') }}" placeholder="Buscar importaciones..." style="padding-left: 40px; border-radius: 6px; border: 2px solid #e0e0e0; width: 100%;">
                        <i class="bi bi-search" style="position: absolute; left: 15px; top: 50%; transform: translateY(-50%); color: #999; font-size: 16px; pointer-events: none;"></i>
                    </div>
                </div>
                
                <!-- Filtro de Fechas -->
                <div style="flex: 1; min-width: 200px;">
                    <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #333; font-size: 13px;">Fecha Desde</label>
                    <input type="date" name="date_from" value="{{ request('date_from') }}" style="width: 100%; padding: 8px; border-radius: 6px; border: 2px solid #e0e0e0;">
                </div>
                
                <div style="flex: 1; min-width: 200px;">
                    <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #333; font-size: 13px;">Fecha Hasta</label>
                    <input type="date" name="date_to" value="{{ request('date_to') }}" style="width: 100%; padding: 8px; border-radius: 6px; border: 2px solid #e0e0e0;">
                </div>
                
                <!-- Filtro de Porcentaje -->
                <div style="flex: 1; min-width: 150px;">
                    <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #333; font-size: 13px;">Porcentaje Mínimo</label>
                    <input type="number" name="progress_min" value="{{ request('progress_min') }}" min="0" max="100" placeholder="Ej: 90" style="width: 100%; padding: 8px; border-radius: 6px; border: 2px solid #e0e0e0;">
                </div>
                
                <!-- Filtro de Créditos -->
                <div style="flex: 1; min-width: 150px;">
                    <label style="display: block; margin-bottom: 5px; font-weight: 600; color: #333; font-size: 13px;">Tiempo de Crédito</label>
                    <select name="credit_time" style="width: 100%; padding: 8px; border-radius: 6px; border: 2px solid #e0e0e0;">
                        <option value="">Todos</option>
                        <option value="sin_credito" {{ request('credit_time') == 'sin_credito' ? 'selected' : '' }}>Sin crédito</option>
                        <option value="15" {{ request('credit_time') == '15' ? 'selected' : '' }}>15 días</option>
                        <option value="30" {{ request('credit_time') == '30' ? 'selected' : '' }}>30 días</option>
                        <option value="45" {{ request('credit_time') == '45' ? 'selected' : '' }}>45 días</option>
                    </select>
                </div>
                
                <!-- Botones -->
                <div style="display: flex; gap: 10px;">
                    <button type="submit" style="background: var(--ei-primary); color: white; border: none; padding: 8px 20px; border-radius: 6px; cursor: pointer; font-weight: 500; white-space: nowrap;">
                        <i class="bi bi-funnel"></i> Filtrar
                    </button>
                    <a href="{{ route('imports.index') }}" style="background: #6c757d; color: white; border: none; padding: 8px 20px; border-radius: 6px; cursor: pointer; font-weight: 500; text-decoration: none; white-space: nowrap; display: inline-flex; align-items: center;">
                        <i class="bi bi-x-circle"></i> Limpiar
                    </a>
                </div>
            </form>
        </div>
        
        @include('imports.partials.alert-legend')
        @include('imports.partials.imports-table')

    </div>
</div>
@endsection

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Búsqueda en tiempo real (solo si no hay filtros aplicados)
    const searchInput = document.getElementById('search-imports');
    const table = document.getElementById('imports-table');
    const filterForm = document.getElementById('filter-form');
    
    // Si hay filtros en la URL, desactivar búsqueda en tiempo real
    const urlParams = new URLSearchParams(window.location.search);
    const hasFilters = urlParams.has('date_from') || urlParams.has('date_to') || 
                       urlParams.has('progress_min') || 
                       urlParams.has('credit_time');
    
    if (searchInput && table && !hasFilters) {
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase().trim();
            const rows = table.querySelectorAll('tbody tr');
            rows.forEach(function(row) {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(searchTerm) ? '' : 'none';
            });
        });
    }
    
    // Si hay filtros, el formulario se enviará al hacer búsqueda
    if (hasFilters && searchInput) {
        searchInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                filterForm.submit();
            }
        });
    }

    // Confirmación para eliminar importaciones
    const deleteForms = document.querySelectorAll('.delete-form');
    deleteForms.forEach(function(form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            const doCode = form.getAttribute('data-do-code');
            Swal.fire({
                title: '¿Estás seguro?',
                text: `¿Deseas eliminar la importación ${doCode}? Esta acción no se puede deshacer.`,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Sí, eliminar',
                cancelButtonText: 'Cancelar'
            }).then((result) => {
                if (result.isConfirmed) {
                    form.submit();
                }
            });
        });
    });

    // Confirmación para confirmar importación por admin
    const adminConfirmForms = document.querySelectorAll('.admin-confirm-form');
    adminConfirmForms.forEach(function(form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            const doCode = form.getAttribute('data-do-code');
            Swal.fire({
                title: 'Confirmar importación',
                text: `¿Confirmar la importación ${doCode}? Pasará al final del listado y quedará deshabilitada.`,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#6f42c1',
                cancelButtonColor: '#6c757d',
                confirmButtonText: 'Sí, confirmar',
                cancelButtonText: 'Cancelar'
            }).then((result) => {
                if (result.isConfirmed) {
                    form.submit();
                }
            });
        });
    });
});
</script>
