{{-- Estado financiero en forma de árbol de cuentas (lo genera App\Exports\Concerns\ExportaEstado con DomPDF) --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $cf3j_titulo }}</title>
    @include('pdf.partes.estilos-libro')
    <style>
        .estado { font-size: 11px; }
        .siguiente { page-break-before: always; }
        .estado td { padding: 1.5px 5px; line-height: 1.1; }
        .estado th { border-top: 1px solid #000000; border-bottom: 1px solid #000000; padding: 3px 5px; }
        .estado .derecha { text-align: right; white-space: nowrap; }
        .estado tr.agrupa td { font-weight: bold; }
        .estado tr.agrupa td.codigo { font-weight: normal; }
        .estado tr.principal .nombre { text-decoration: underline; }
        .totales { border-top: 1px solid #000000; border-bottom: 1px solid #000000; font-size: 12px; page-break-inside: avoid; }
        .totales td { font-weight: bold; padding: 5px; text-align: right; white-space: nowrap; }
        .firmas { margin-top: 65px; page-break-inside: avoid; }
        .firmas td { width: 50%; padding: 0 35px; }
        .firmas .linea { border-top: 1px solid #000000; text-align: center; font-weight: bold; padding-top: 3px; }
    </style>
</head>
<body>
    @include('pdf.partes.encabezado-libro', ['cf3j_tituloLibro' => $cf3j_titulo, 'cf3j_subtitulo' => $cf3j_subtitulo])

    {{-- Una tabla por hoja: el exportador reparte las filas --}}
    @foreach ($cf3j_hojas as $cf3j_hoja)
        <table class="estado{{ $loop->first ? '' : ' siguiente' }}">
            <thead>
                <tr>
                    <th style="width: {{ $cf3j_anchos[0] }}%;">CUENTA</th>
                    <th style="width: {{ $cf3j_anchos[1] }}%;">NOMBRE DE CUENTA</th>
                    <th class="derecha" style="width: {{ $cf3j_anchos[2] }}%;">SALDO</th>
                    <th class="derecha" style="width: {{ $cf3j_anchos[3] }}%;">TOTAL</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($cf3j_hoja as $cf3j_fila)
                    <tr class="{{ $cf3j_fila['nivel'] <= 4 ? 'agrupa' : '' }} {{ $cf3j_fila['nivel'] <= 2 ? 'principal' : '' }}">
                        <td class="codigo">{{ $cf3j_fila['codigo'] }}</td>
                        <td class="nombre" style="padding-left: {{ 5 / 0.75 + $cf3j_sangria / 0.75 * ($cf3j_fila['nivel'] - 1) }}px;">{{ $cf3j_fila['nombre'] }}</td>
                        <td class="derecha">{{ $cf3j_fila['nivel'] > 1 ? \App\Support\Montos::mostrar($cf3j_fila['importe']) : '' }}</td>
                        <td class="derecha">{{ $cf3j_fila['nivel'] === 1 ? \App\Support\Montos::mostrar($cf3j_fila['importe']) : '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach

    <table class="totales">
        @foreach ($cf3j_totales as $cf3j_nombre => $cf3j_total)
            <tr>
                <td style="width: 80%;">{{ $cf3j_nombre }}:</td>
                <td style="width: 20%;">{{ \App\Support\Montos::mostrar($cf3j_total) }}</td>
            </tr>
        @endforeach
    </table>

    {{-- Espacio para las firmas --}}
    <table class="firmas">
        <tr>
            <td><div class="linea">CONTADOR</div></td>
            <td><div class="linea">GERENTE</div></td>
        </tr>
    </table>
</body>
</html>
