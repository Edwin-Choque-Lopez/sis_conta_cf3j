{{-- Estado de resultados en PDF (lo genera App\Exports\EstadoResultadosExportador con DomPDF) --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Estado de resultados</title>
    @include('pdf.partes.estilos-libro')
    <style>
        .estado { font-size: 11px; }
        .siguiente { page-break-before: always; }
        .estado td, .estado th { padding: 2px 5px; line-height: 1.1; }
        .estado th { border-top: 1px solid #000000; border-bottom: 1px solid #000000; padding: 3px 5px; }
        .estado .derecha { text-align: right; white-space: nowrap; }
        .estado tr.rubro td { font-weight: bold; padding-top: 7px; padding-bottom: 3px; }
        .estado tr.resultado td { font-weight: bold; border-top: 1px solid #000000; border-bottom: 1px solid #000000; padding-top: 4px; padding-bottom: 4px; }
        .estado tr.neta td { border-bottom: 3px double #000000; }
        .firmas { margin-top: 65px; page-break-inside: avoid; }
        .firmas td { width: 50%; padding: 0 35px; }
        .firmas .linea { border-top: 1px solid #000000; text-align: center; font-weight: bold; padding-top: 3px; }
    </style>
</head>
<body>
    @include('pdf.partes.encabezado-libro', ['cf3j_tituloLibro' => $cf3j_titulo, 'cf3j_subtitulo' => $cf3j_estado->periodo->textoLargo()])

    @foreach ($cf3j_avisos as $cf3j_aviso)
        <p style="margin: 0 0 8px 0;">{{ $cf3j_aviso }}</p>
    @endforeach

    {{-- Una tabla por hoja: el exportador reparte las filas --}}
    @foreach ($cf3j_hojas as $cf3j_hoja)
        <table class="estado{{ $loop->first ? '' : ' siguiente' }}">
            <thead>
                <tr>
                    <th style="width: {{ $cf3j_anchos[0] }}%;">CÓDIGO</th>
                    <th style="width: {{ $cf3j_anchos[1] }}%;">CUENTA</th>
                    <th class="derecha" style="width: {{ $cf3j_anchos[2] }}%;">PARCIAL</th>
                    <th class="derecha" style="width: {{ $cf3j_anchos[3] }}%;">TOTAL</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($cf3j_hoja as $cf3j_fila)
                    @if ($cf3j_fila['tipo'] === 'cuenta')
                        <tr>
                            <td>{{ $cf3j_fila['codigo'] }}</td>
                            <td>{{ $cf3j_fila['nombre'] }}</td>
                            <td class="derecha">{{ $cf3j_estado::mostrar($cf3j_fila['parcial']) }}</td>
                            <td></td>
                        </tr>
                    @else
                        <tr class="{{ $cf3j_fila['tipo'] }} {{ $cf3j_fila['clave'] }}">
                            <td colspan="3">{{ $cf3j_fila['nombre'] }}</td>
                            <td class="derecha">{{ $cf3j_estado::mostrar($cf3j_fila['total']) }}</td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table>
    @endforeach

    @if (! $cf3j_estado->tieneMovimientos())
        <p class="subtitulo">No hay ingresos ni egresos en este período.</p>
    @endif

    {{-- Espacio para las firmas --}}
    <table class="firmas">
        <tr>
            <td><div class="linea">CONTADOR</div></td>
            <td><div class="linea">REPRESENTANTE LEGAL</div></td>
        </tr>
    </table>
</body>
</html>
