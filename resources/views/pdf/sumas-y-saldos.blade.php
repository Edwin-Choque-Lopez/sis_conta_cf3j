{{-- Balance de comprobación de sumas y saldos en PDF (lo genera App\Exports\SumasYSaldosExportador con DomPDF) --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Balance de comprobación de sumas y saldos</title>
    @include('pdf.partes.estilos-libro')
    <style>
        /* Márgenes angostos y el título a la altura de los datos de la empresa, como en el Libro Mayor */
        @page { margin: 96px 28px 28px 28px; }
        .fijo { top: -68px; }
        .fijo h1 { margin-top: -51px; font-size: 16px; }
        .balance { font-size: 10px; }
        .siguiente { page-break-before: always; }
        .balance td, .balance th { border: 1px solid #000000; padding: 1.5px 3px; line-height: 1.1; }
        .balance th { text-align: center; vertical-align: middle; font-size: 9px; }
        .balance .centro { text-align: center; }
        .balance .derecha { text-align: right; white-space: nowrap; }
        .balance tr.total td { font-weight: bold; padding: 3px; }
        .firmas { margin-top: 60px; page-break-inside: avoid; }
        .firmas td { width: 50%; padding: 0 70px; }
        .firmas .linea { border-top: 1px solid #000000; text-align: center; font-weight: bold; padding-top: 3px; }
    </style>
</head>
<body>
    @include('pdf.partes.encabezado-libro', ['cf3j_tituloLibro' => $cf3j_titulo, 'cf3j_subtitulo' => $cf3j_balance->periodo->textoLargo()])

    @foreach ($cf3j_avisos as $cf3j_aviso)
        <p style="margin: 0 0 8px 0;">{{ $cf3j_aviso }}</p>
    @endforeach

    {{-- Una tabla por hoja: el exportador reparte las cuentas --}}
    @foreach ($cf3j_hojas as $cf3j_hoja)
        <table class="balance{{ $loop->first ? '' : ' siguiente' }}">
            <thead>
                <tr>
                    <th colspan="5">CODIFICACIÓN DE LA CUENTA</th>
                    <th rowspan="2" style="width: {{ $cf3j_anchos[5] }}%;">NOMBRE DE LA CUENTA</th>
                    <th rowspan="2" style="width: {{ $cf3j_anchos[6] }}%;">CUENTA PRINCIPAL</th>
                    <th colspan="2">SUMAS</th>
                    <th colspan="2">SALDOS</th>
                </tr>
                <tr>
                    <th style="width: {{ $cf3j_anchos[0] }}%;">CLASE</th>
                    <th style="width: {{ $cf3j_anchos[1] }}%;">GRUPO</th>
                    <th style="width: {{ $cf3j_anchos[2] }}%;">SUBGRUPO</th>
                    <th style="width: {{ $cf3j_anchos[3] }}%;">CUENTA PRINCIPAL</th>
                    <th style="width: {{ $cf3j_anchos[4] }}%;">CUENTA ANALÍTICA</th>
                    <th style="width: {{ $cf3j_anchos[7] }}%;">DEBE</th>
                    <th style="width: {{ $cf3j_anchos[8] }}%;">HABER</th>
                    <th style="width: {{ $cf3j_anchos[9] }}%;">DEUDOR</th>
                    <th style="width: {{ $cf3j_anchos[10] }}%;">ACREEDOR</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($cf3j_hoja as $cf3j_cuenta)
                    <tr>
                        @foreach (['clase', 'grupo', 'subgrupo', 'principal', 'analitica'] as $cf3j_parte)
                            <td class="centro">{{ $cf3j_cuenta[$cf3j_parte] }}</td>
                        @endforeach
                        <td>{{ $cf3j_cuenta['nombre'] }}</td>
                        <td>{{ $cf3j_cuenta['cuenta_principal'] }}</td>
                        @foreach ($cf3j_balance::IMPORTES as $cf3j_columna)
                            <td class="derecha">{{ $cf3j_balance::mostrar($cf3j_cuenta[$cf3j_columna]) }}</td>
                        @endforeach
                    </tr>
                @endforeach
                @if ($cf3j_balance->cuentas()->isEmpty())
                    <tr><td colspan="11" class="centro">No hay cuentas con movimientos en este período.</td></tr>
                @endif
                @if ($loop->last)
                    <tr class="total">
                        <td colspan="7" class="derecha">TOTALES</td>
                        @foreach ($cf3j_balance->totales() as $cf3j_total)
                            <td class="derecha">{{ $cf3j_balance::mostrar($cf3j_total) }}</td>
                        @endforeach
                    </tr>
                @endif
            </tbody>
        </table>
    @endforeach

    {{-- Espacio para las firmas --}}
    <table class="firmas">
        <tr>
            <td><div class="linea">CONTADOR</div></td>
            <td><div class="linea">REPRESENTANTE LEGAL</div></td>
        </tr>
    </table>
</body>
</html>
