{{-- Estado de evolución del patrimonio en PDF (lo genera App\Exports\EvolucionPatrimonioExportador con DomPDF) --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $cf3j_titulo }}</title>
    @include('pdf.partes.estilos-libro')
    <style>
        .evolucion { font-size: {{ $cf3j_letra }}px; }
        .evolucion td, .evolucion th { border: 1px solid #000000; padding: 4px; line-height: 1.1; }
        .evolucion th { text-align: center; vertical-align: middle; }
        .evolucion .derecha { text-align: right; white-space: nowrap; }
        .evolucion tr.final td { font-weight: bold; }
        .firmas { margin-top: 65px; page-break-inside: avoid; }
        .firmas td { width: 50%; padding: 0 70px; }
        .firmas .linea { border-top: 1px solid #000000; text-align: center; font-weight: bold; padding-top: 3px; }
    </style>
</head>
<body>
    @include('pdf.partes.encabezado-libro', ['cf3j_tituloLibro' => $cf3j_titulo, 'cf3j_subtitulo' => $cf3j_subtitulo])

    <table class="evolucion">
        <thead>
            <tr>
                <th style="width: {{ $cf3j_anchoDetalle }}%;">DETALLE</th>
                @foreach ($cf3j_evolucion->columnas() as $cf3j_columna)
                    <th style="width: {{ $cf3j_anchoImporte }}%;">{{ $cf3j_columna['nombre'] }}</th>
                @endforeach
                <th style="width: {{ $cf3j_anchoImporte }}%;">TOTAL PATRIMONIO</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($cf3j_evolucion->filas() as $cf3j_fila)
                <tr class="{{ $cf3j_fila['tipo'] }}">
                    <td>{{ $cf3j_fila['nombre'] }}</td>
                    @foreach ([...$cf3j_fila['importes'], $cf3j_fila['total']] as $cf3j_importe)
                        <td class="derecha">{{ $cf3j_importe !== 0 || $cf3j_fila['tipo'] === 'final' ? \App\Support\Montos::mostrar($cf3j_importe) : '' }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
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
