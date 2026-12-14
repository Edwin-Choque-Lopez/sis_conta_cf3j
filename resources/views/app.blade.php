{{-- Plantilla raíz de Inertia: es la única vista Blade, Vue se monta dentro de @inertia --}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="campoferial">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title inertia>{{ config('app.name') }}</title>
        <link rel="icon" type="image/png" href="{{ asset('images/logo.png') }}">

        {{-- Aplica el tema guardado (o el del sistema operativo) antes de pintar, para que no parpadee --}}
        <script>
            (function () {
                var tema = null;
                try { tema = localStorage.getItem('tema'); } catch (e) {}
                if (tema !== 'campoferial' && tema !== 'campoferial-oscuro') {
                    tema = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'campoferial-oscuro' : 'campoferial';
                }
                document.documentElement.setAttribute('data-theme', tema);
            })();
        </script>

        @routes
        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @inertiaHead
    </head>
    <body class="antialiased">
        @inertia
    </body>
</html>
