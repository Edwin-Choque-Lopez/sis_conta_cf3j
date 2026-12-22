{{-- Encabezado común de los reportes: logo, empresa, título, subtítulo y detalle a la derecha --}}
<table class="encabezado">
    <tr>
        <td style="width: 50px;">
            @if ($cf3j_logo)
                <img src="{{ $cf3j_logo }}" style="width: 44px; height: 44px;" alt="Logo">
            @endif
        </td>
        <td>
            <div class="empresa">{{ $cf3j_empresa['nombre'] }}</div>
            <div class="dato">NIT: {{ $cf3j_empresa['nit'] }} · {{ $cf3j_empresa['ciudad'] }}</div>
        </td>
        <td class="titulo">
            {{ $cf3j_tituloReporte }}
            <div style="font-size: 9px;">{{ $cf3j_subtitulo }}</div>
            <div class="dato" style="font-size: 8px; font-weight: normal;">Generado el {{ $cf3j_fecha }} · {{ $cf3j_detalle }}</div>
        </td>
    </tr>
</table>
