{{-- Libro Diario en PDF, con la letra y el encabezado del comprobante (lo genera App\Exports\LibroDiarioExportador con DomPDF) --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Libro Diario</title>
    @include('pdf.partes.estilos-libro')
    <style>
        /* Cada comprobante: recuadro de cabecera y recuadro de cuerpo, sin partirse entre hojas si cabe en una */
        .comprobante { page-break-inside: avoid; margin-bottom: 14px; }
        .cabecera { border: 1px solid #000000; }
        .cabecera td { padding: 2px 5px; }
        .cuerpo { border: 1px solid #000000; border-top: none; }
        .cuerpo th { border-bottom: 1px solid #000000; padding: 3px 5px; }
        .cuerpo td { padding: 2px 5px; }
        .cuerpo tr.total td { border-top: 1px solid #000000; padding: 3px 5px; font-weight: bold; }
        .cuerpo .derecha, .general .derecha { text-align: right; white-space: nowrap; }
        .glosa-linea { font-size: 10px; }
        .tachado { text-decoration: line-through; }
        .general td { border-top: 1px solid #000000; border-bottom: 3px double #000000; padding: 4px 5px; font-weight: bold; }
    </style>
</head>
<body>
    @include('pdf.partes.encabezado-libro', ['cf3j_tituloLibro' => 'LIBRO DIARIO', 'cf3j_subtitulo' => $cf3j_descripcion])

    @if ($cf3j_aviso)
        <p style="margin: 0 0 8px 0;">{{ $cf3j_aviso }}</p>
    @endif

    @foreach ($cf3j_asientos as $cf3j_asiento)
        @php($cf3j_tachado = $cf3j_asiento['anulado'] ? ' tachado' : '')
        <div class="comprobante">
            <table class="cabecera">
                <tr>
                    <td style="width: 15%;"><strong>Comprobante:</strong></td>
                    <td style="width: 50%;">{{ mb_convert_case($cf3j_asiento['tipo_comprobante'], MB_CASE_TITLE) }}{{ $cf3j_asiento['clase'] ? ' (asiento de '.mb_strtolower($cf3j_asiento['clase']).')' : '' }}@if ($cf3j_asiento['anulado']) <strong>— ANULADO</strong>@endif</td>
                    <td style="width: 18%;"><strong>Fecha:</strong></td>
                    <td style="width: 17%;">{{ $cf3j_asiento['fecha']->format('d/m/Y') }}</td>
                </tr>
                <tr>
                    <td><strong>Nro. Doc.:</strong></td>
                    <td>{{ $cf3j_asiento['numero'] }}</td>
                    <td><strong>T.C.:</strong></td>
                    <td>{{ $cf3j_asiento['tipo_cambio'] }}</td>
                </tr>
                <tr>
                    <td><strong>Razón Social:</strong></td>
                    <td>{{ $cf3j_asiento['destinatario'] }}</td>
                    <td>@if ($cf3j_asiento['numero_documento'])<strong>{{ $cf3j_asiento['etiqueta_documento'] }}:</strong>@endif</td>
                    <td>{{ $cf3j_asiento['numero_documento'] }}</td>
                </tr>
                <tr>
                    <td><strong>Glosa:</strong></td>
                    <td colspan="3">{{ $cf3j_asiento['glosa'] }}</td>
                </tr>
            </table>
            <table class="cuerpo">
                <thead>
                    <tr>
                        <th style="width: 13%;">Código</th>
                        <th style="width: 31%;">Cuenta</th>
                        <th style="width: 28%;">Glosa</th>
                        <th class="derecha" style="width: 14%;">Debe</th>
                        <th class="derecha" style="width: 14%;">Haber</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($cf3j_asiento['lineas'] as $cf3j_linea)
                        <tr>
                            <td>{{ $cf3j_linea['codigo'] }}</td>
                            <td>{{ $cf3j_linea['cuenta'] }}</td>
                            <td class="glosa-linea">{{ $cf3j_linea['glosa'] }}</td>
                            <td class="derecha{{ $cf3j_tachado }}">{{ $cf3j_linea['debe'] > 0 ? \App\Support\Montos::mostrar($cf3j_linea['debe']) : '' }}</td>
                            <td class="derecha{{ $cf3j_tachado }}">{{ $cf3j_linea['haber'] > 0 ? \App\Support\Montos::mostrar($cf3j_linea['haber']) : '' }}</td>
                        </tr>
                    @endforeach
                    <tr class="total">
                        <td colspan="3" style="text-align: right;">TOTAL Bs.:</td>
                        <td class="derecha{{ $cf3j_tachado }}">{{ \App\Support\Montos::mostrar($cf3j_asiento['debe']) }}</td>
                        <td class="derecha{{ $cf3j_tachado }}">{{ \App\Support\Montos::mostrar($cf3j_asiento['haber']) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    @endforeach

    @if ($cf3j_totales['asientos'] + $cf3j_totales['anulados'] === 0)
        <p class="subtitulo">No hay comprobantes en este período.</p>
    @endif

    <table class="general">
        <tr>
            <td class="derecha" style="width: 72%;">TOTAL GENERAL Bs.:</td>
            <td class="derecha" style="width: 14%;">{{ \App\Support\Montos::mostrar($cf3j_totales['debe']) }}</td>
            <td class="derecha" style="width: 14%;">{{ \App\Support\Montos::mostrar($cf3j_totales['haber']) }}</td>
        </tr>
    </table>
</body>
</html>
