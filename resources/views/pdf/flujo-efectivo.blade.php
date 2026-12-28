{{-- Estado de flujo de efectivo en PDF (lo genera App\Exports\FlujoEfectivoExportador con DomPDF) --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $cf3j_titulo }}</title>
    @include('pdf.partes.estilos-libro')
    <style>
        .flujo { font-size: 10px; }
        .siguiente { page-break-before: always; }
        .flujo td { padding: 1.5px 4px; line-height: 1.1; }
        .flujo th { border-top: 1px solid #000000; border-bottom: 1px solid #000000; padding: 3px 4px; vertical-align: bottom; font-size: 9px; }
        .flujo .derecha { text-align: right; white-space: nowrap; }
        .totales { border-top: 1px solid #000000; border-bottom: 1px solid #000000; page-break-inside: avoid; }
        .totales td { font-weight: bold; padding: 3px 4px; text-align: right; white-space: nowrap; }
        .firmas { margin-top: 65px; page-break-inside: avoid; }
        .firmas td { width: 50%; padding: 0 35px; }
        .firmas .linea { border-top: 1px solid #000000; text-align: center; font-weight: bold; padding-top: 3px; }
    </style>
</head>
<body>
    @include('pdf.partes.encabezado-libro', ['cf3j_tituloLibro' => $cf3j_titulo, 'cf3j_subtitulo' => $cf3j_subtitulo])

    {{-- Una tabla por hoja: el exportador reparte las filas --}}
    @foreach ($cf3j_hojas as $cf3j_hoja)
        <table class="flujo{{ $loop->first ? '' : ' siguiente' }}">
            <thead>
                <tr>
                    <th style="width: {{ $cf3j_anchos[0] }}%;">CUENTA</th>
                    <th style="width: {{ $cf3j_anchos[1] }}%;">VARIACION</th>
                    <th style="width: {{ $cf3j_anchos[2] }}%;">DETALLE DE LA CUENTA</th>
                    <th style="width: {{ $cf3j_anchos[3] }}%;">CLASIFICACIÓN</th>
                    <th class="derecha" style="width: {{ $cf3j_anchos[4] }}%;">GESTIÓN<br>ANTERIOR</th>
                    <th class="derecha" style="width: {{ $cf3j_anchos[5] }}%;">GESTIÓN<br>ACTUAL</th>
                    <th class="derecha" style="width: {{ $cf3j_anchos[6] }}%;">VARIACIÓN</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($cf3j_hoja as $cf3j_fila)
                    <tr>
                        <td>{{ $cf3j_fila['codigo'] }}</td>
                        <td>{{ $cf3j_fila['variacion'] }}</td>
                        <td>{{ $cf3j_fila['nombre'] }}</td>
                        <td>{{ $cf3j_fila['clasificacion'] ?? $cf3j_sinClasificar }}</td>
                        <td class="derecha">{{ $cf3j_fila['anterior'] !== 0 ? \App\Support\Montos::mostrar($cf3j_fila['anterior']) : '' }}</td>
                        <td class="derecha">{{ \App\Support\Montos::mostrar($cf3j_fila['actual']) }}</td>
                        <td class="derecha">{{ \App\Support\Montos::mostrar($cf3j_fila['efecto']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach

    <table class="totales">
        @foreach ($cf3j_nombresTotales as $cf3j_clave => $cf3j_nombre)
            <tr>
                <td style="width: 80%;">{{ $cf3j_nombre }}:</td>
                <td style="width: 20%;">{{ \App\Support\Montos::mostrar($cf3j_totales[$cf3j_clave]) }}</td>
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
