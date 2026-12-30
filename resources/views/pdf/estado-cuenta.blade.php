{{-- Estado de Cuenta en PDF (lo genera App\Exports\EstadoCuentaExportador con DomPDF): una tabla por cuenta, como la hoja de la empresa --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Estado de cuenta</title>
    @include('pdf.partes.estilos-libro')
    <style>
        @page { margin: 116px 40px 40px 40px; }
        .fijo { top: -92px; }
        .estado { font-size: 9px; margin-bottom: 34px; }
        .estado td, .estado th { border: 1px solid #000000; padding: 2px 4px; line-height: 1.15; }
        .estado th { text-align: center; font-size: 8.5px; }
        /* Los tres títulos van en el encabezado de la tabla: se repiten si la cuenta pasa a otra hoja */
        .estado th.titulo { border: none; font-size: 11px; padding: 0 0 6px 0; line-height: 1.3; }
        .estado .derecha { text-align: right; white-space: nowrap; }
        .estado tr.total td { font-weight: bold; }
        .estado tr { page-break-inside: avoid; }
    </style>
</head>
<body>
    <div class="fijo">
        <table class="encabezado">
            <tr>
                <td style="width: 68px;">
                    @if ($cf3j_logo)
                        <img src="{{ $cf3j_logo }}" style="height: 72px;" alt="Logo">
                    @endif
                </td>
                <td>
                    <div class="empresa">{{ $cf3j_empresa['nombre'] }}</div>
                    <div>NIT: {{ $cf3j_empresa['nit'] }}</div>
                    <div>{{ mb_strtoupper($cf3j_empresa['ciudad']) }}</div>
                </td>
            </tr>
        </table>
    </div>

    @forelse ($cf3j_bloques as $cf3j_bloque)
        <table class="estado">
            <thead>
                <tr><th class="titulo" colspan="5">{{ $cf3j_titulo }}<br>{{ $cf3j_bloque['nombre'] }}<br>{{ $cf3j_corte }}</th></tr>
                <tr>
                    @foreach ([13, 23, 36, 13, 15] as $cf3j_indice => $cf3j_ancho)
                        <th style="width: {{ $cf3j_ancho }}%;">{{ $cf3j_columnas[$cf3j_indice] }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($cf3j_bloque['filas'] as $cf3j_deuda)
                    <tr>
                        <td>{{ $cf3j_deuda['documento'] }}</td>
                        <td>{{ $cf3j_deuda['nombre'] }}</td>
                        <td>{{ $cf3j_deuda['detalle'] }}</td>
                        <td class="derecha">{{ \App\Support\Montos::mostrar($cf3j_deuda['saldo']) }}</td>
                        <td>{{ $cf3j_deuda['observaciones'] }}</td>
                    </tr>
                @endforeach
                <tr class="total">
                    <td colspan="3" style="text-align: center;">TOTAL</td>
                    <td class="derecha">{{ \App\Support\Montos::mostrar($cf3j_bloque['total']) }}</td>
                    <td></td>
                </tr>
            </tbody>
        </table>
    @empty
        <p style="text-align: center; font-weight: bold;">{{ $cf3j_titulo }}<br>{{ $cf3j_corte }}</p>
        <p style="text-align: center;">No hay deudas por cobrar a esta fecha.</p>
    @endforelse
</body>
</html>
