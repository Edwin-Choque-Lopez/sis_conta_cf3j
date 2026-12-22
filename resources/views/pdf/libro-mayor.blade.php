{{-- Libro Mayor en PDF según el diseño de la empresa (lo genera App\Exports\LibroMayorExportador con DomPDF) --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Libro Mayor</title>
    @include('pdf.partes.estilos-libro')
    <style>
        /* Más lugar para los movimientos: márgenes angostos y el título a la altura de los datos de la empresa */
        @page { margin: 96px 28px 28px 28px; }
        .fijo { top: -68px; }
        .fijo h1 { margin-top: -51px; }
        /* Cada cuenta empieza en una hoja; su nombre y los títulos se repiten si sigue en otras */
        .cuenta { font-size: 10px; }
        .siguiente { page-break-before: always; }
        .cuenta thead { display: table-header-group; }
        .cuenta td, .cuenta th { padding: 1.5px 3px; line-height: 1.1; }
        .cuenta th { border-top: 1px solid #000000; border-bottom: 1px solid #000000; padding: 3px; }
        .cuenta tr.nombre td { font-size: 11px; font-weight: bold; padding: 1px 3px; white-space: nowrap; }
        .cuenta .derecha { text-align: right; white-space: nowrap; }
        .cuenta tr.total td { border-top: 1px solid #000000; border-bottom: 3px double #000000; padding: 3px; font-weight: bold; }
    </style>
</head>
<body>
    @include('pdf.partes.encabezado-libro', ['cf3j_tituloLibro' => 'LIBRO MAYOR', 'cf3j_subtitulo' => $cf3j_mayor->periodo->textoLargo()])

    @if ($cf3j_aviso)
        <p style="margin: 0 0 8px 0;">{{ $cf3j_aviso }}</p>
    @endif

    {{-- Una tabla por hoja: el exportador reparte los movimientos --}}
    @foreach ($cf3j_hojas as $cf3j_hoja)
        @php($cf3j_cuenta = $cf3j_hoja['cuenta'])
        <table class="cuenta{{ $loop->index === 0 ? '' : ' siguiente' }}">
            <thead>
                <tr class="nombre"><td colspan="2">Cuenta:</td><td colspan="8">{{ $cf3j_cuenta['codigo'] }}</td></tr>
                <tr class="nombre"><td colspan="2">Nombre de Cuenta:</td><td colspan="8">{{ $cf3j_cuenta['nombre'] }}</td></tr>
                <tr>
                    <th style="width: {{ $cf3j_anchos[0] }}%;">FECHA</th>
                    <th style="width: {{ $cf3j_anchos[1] }}%;">N° Doc.</th>
                    <th style="width: {{ $cf3j_anchos[2] }}%;">RAZÓN SOCIAL</th>
                    <th style="width: {{ $cf3j_anchos[3] }}%;">GLOSA</th>
                    <th style="width: {{ $cf3j_anchos[4] }}%;">REFERENCIA</th>
                    <th style="width: {{ $cf3j_anchos[5] }}%;">N° CHEQUE</th>
                    <th class="derecha" style="width: {{ $cf3j_anchos[6] }}%;">T.C.</th>
                    <th class="derecha" style="width: {{ $cf3j_anchos[7] }}%;">DEBE</th>
                    <th class="derecha" style="width: {{ $cf3j_anchos[8] }}%;">HABER</th>
                    <th class="derecha" style="width: {{ $cf3j_anchos[9] }}%;">SALDO</th>
                </tr>
            </thead>
            <tbody>
                @if ($cf3j_hoja['primera'])
                    <tr>
                        <td>{{ $cf3j_mayor->fechaAnterior()->format('d/m/Y') }}</td>
                        <td colspan="8">Saldo anterior</td>
                        <td class="derecha">{{ \App\Support\Montos::mostrar($cf3j_cuenta['anterior']) }}</td>
                    </tr>
                @endif
                @foreach ($cf3j_hoja['movimientos'] as $cf3j_movimiento)
                    <tr>
                        <td>{{ $cf3j_movimiento['fecha']->format('d/m/Y') }}</td>
                        <td>{{ $cf3j_movimiento['numero'] }}</td>
                        <td>{{ $cf3j_movimiento['razon_social'] }}</td>
                        <td>{{ $cf3j_movimiento['glosa'] }}</td>
                        <td>{{ $cf3j_movimiento['referencia'] }}</td>
                        <td>{{ $cf3j_movimiento['documento'] }}</td>
                        <td class="derecha">{{ $cf3j_movimiento['tipo_cambio'] }}</td>
                        <td class="derecha">{{ \App\Support\Montos::mostrar($cf3j_movimiento['debe']) }}</td>
                        <td class="derecha">{{ \App\Support\Montos::mostrar($cf3j_movimiento['haber']) }}</td>
                        <td class="derecha">{{ \App\Support\Montos::mostrar($cf3j_movimiento['saldo']) }}</td>
                    </tr>
                @endforeach
                @if ($cf3j_hoja['ultima'])
                    <tr class="total">
                        <td colspan="7" style="text-align: center;">TOTALES</td>
                        <td class="derecha">{{ \App\Support\Montos::mostrar($cf3j_cuenta['debe']) }}</td>
                        <td class="derecha">{{ \App\Support\Montos::mostrar($cf3j_cuenta['haber']) }}</td>
                        <td class="derecha">{{ \App\Support\Montos::mostrar($cf3j_cuenta['saldo']) }}</td>
                    </tr>
                @endif
            </tbody>
        </table>
    @endforeach

    @if ($cf3j_mayor->cuentas()->isEmpty())
        <p class="subtitulo">No hay cuentas con movimientos en este período.</p>
    @endif
</body>
</html>
