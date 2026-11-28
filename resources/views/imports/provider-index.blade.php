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
    .imports-table td:nth-child(2),
    .imports-table th:nth-child(3),
    .imports-table td:nth-child(3),
    .imports-table th:nth-child(4),
    .imports-table td:nth-child(4) {
        min-width: 110px;
        max-width: 110px;
    }
    .imports-table th:nth-child(5),
    .imports-table td:nth-child(5),
    .imports-table th:nth-child(6),
    .imports-table td:nth-child(6) {
        min-width: 100px;
        max-width: 100px;
    }
    .imports-table th:nth-child(7),
    .imports-table td:nth-child(7),
    .imports-table th:nth-child(8),
    .imports-table td:nth-child(8),
    .imports-table th:nth-child(9),
    .imports-table td:nth-child(9) {
        min-width: 100px;
        max-width: 100px;
    }
    .imports-table th:nth-child(10),
    .imports-table td:nth-child(10) {
        min-width: 120px;
        max-width: 120px;
    }
    .imports-table th:nth-child(11),
    .imports-table td:nth-child(11) {
        min-width: 80px;
        max-width: 80px;
    }
    .imports-table th:nth-child(12),
    .imports-table td:nth-child(12) {
        min-width: 100px;
        max-width: 100px;
    }
    .imports-table th:nth-child(13),
    .imports-table td:nth-child(13) {
        min-width: 120px;
        max-width: 120px;
    }
    .imports-table th:nth-child(14),
    .imports-table td:nth-child(14) {
        min-width: 200px;
        max-width: 200px;
    }
    .imports-table th:nth-child(15),
    .imports-table td:nth-child(15) {
        min-width: 120px;
        max-width: 120px;
    }
    .imports-table tbody tr:last-child td {
        border-bottom: none;
    }
    .imports-table tr:hover {
        background: #f2f8ff;
    }
    .actions {
        white-space: nowrap;
        display: flex;
        gap: 6px;
        align-items: center;
    }
    .actions button,
    .actions a {
        padding: 6px 12px;
        border: none;
        border-radius: 6px;
        cursor: pointer;
        font-size: 12px;
        text-decoration: none;
        display: inline-block;
        font-weight: 500;
        transition: opacity 0.2s;
    }
    .actions button:hover,
    .actions a:hover {
        opacity: 0.9;
    }
    .btn-edit {
        background: #198754;
        color: white;
    }
    .btn-download {
        background: var(--ei-primary);
        color: white;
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
        @if(session('success') || session('error') || session('warning'))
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
        });
        </script>
        @endif

        <x-page-header title="{{ __('common.mis_importaciones') }}">
            <a href="{{ route('imports.create') }}" class="ei-btn ei-btn-primary"><i class="bi bi-plus-lg"></i> {{ __('common.nueva_importacion') }}</a>
        </x-page-header>

        <div class="ei-card ei-toolbar">
            <div class="ei-field ei-grow" style="max-width:420px;">
                <div class="ei-search">
                    <i class="bi bi-search"></i>
                    <input type="text" id="search-imports" class="ei-input" placeholder="{{ __('common.buscar_importaciones') }}">
                </div>
            </div>
        </div>

        @include('imports.partials.alert-legend')
        @include('imports.partials.imports-table')

    </div>
</div>
@endsection

<script>
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('search-imports');
    const table = document.getElementById('imports-table');
    if (searchInput && table) {
        searchInput.addEventListener('input', function() {
            const searchTerm = this.value.toLowerCase().trim();
            const rows = table.querySelectorAll('tbody tr');
            rows.forEach(function(row) {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(searchTerm) ? '' : 'none';
            });
        });
    }
});
</script>
