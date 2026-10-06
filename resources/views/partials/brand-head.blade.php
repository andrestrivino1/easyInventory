{{-- Marca del desarrollador (ATRIO) en el <head>: icono de pestaña, tipografía del nombre y estilos de <x-atrio-brand>. --}}
<link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
<link rel="apple-touch-icon" href="{{ asset('icons/apple-touch-icon.png') }}">
<link href="https://fonts.googleapis.com/css2?family=Chakra+Petch:wght@700&display=swap&text=ATRIO" rel="stylesheet">
<link href="{{ asset('css/atrio.css') }}?v={{ file_exists(public_path('css/atrio.css')) ? filemtime(public_path('css/atrio.css')) : config('app.version') }}" rel="stylesheet">
