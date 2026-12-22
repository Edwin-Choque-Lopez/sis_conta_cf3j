{{-- Logo y datos de la empresa; la página y la fecha de generación se escriben arriba a la derecha al dibujar --}}
<div class="fijo">
    <table class="encabezado">
        <tr>
            <td style="width: 9%;">
                @if ($cf3j_logo)
                    <img src="{{ $cf3j_logo }}" style="width: 50px; height: 50px;" alt="Logo">
                @endif
            </td>
            <td style="width: 91%;">
                <div class="empresa">{{ $cf3j_empresa['nombre'] }}</div>
                <div>NIT: {{ $cf3j_empresa['nit'] }}</div>
                <div>{{ mb_strtoupper($cf3j_empresa['ciudad']) }}</div>
            </td>
        </tr>
    </table>
    <h1>{{ $cf3j_tituloLibro }}</h1>
    <div class="subtitulo">{{ $cf3j_subtitulo }}</div>
    <div class="subtitulo">(Expresado en Bolivianos)</div>
</div>
