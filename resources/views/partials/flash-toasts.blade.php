{{-- Avisos de sesión (success / error / warning) como notificaciones flotantes. --}}
@if(session('success') || session('error') || session('warning'))
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const toast = (icon, title, timer) => Swal.fire({ toast: true, position: 'top-end', icon, title, timer, timerProgressBar: true, showConfirmButton: false });
            @if(session('success')) toast('success', @json(session('success')), 3300); @endif
            @if(session('error')) toast('error', @json(session('error')), 3800); @endif
            @if(session('warning')) toast('warning', @json(session('warning')), 3500); @endif
        });
    </script>
@endif
