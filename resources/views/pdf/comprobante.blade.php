{{-- Comprobante contable en PDF según el diseño de la empresa (lo genera App\Exports\ComprobantePdf con DomPDF) --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $cf3j_titulo }} {{ $cf3j_comprobante->numeroFormateado() }}</title>
    <style>
        @page { margin: 32px 40px 40px 40px; }
        body { font-family: Helvetica, sans-serif; font-size: 11px; color: #000000; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        td, th { border: none; vertical-align: top; }
        .encabezado { margin-top: -12px; }
        .encabezado td { vertical-align: middle; }
        .empresa { font-size: 14px; font-weight: bold; }
        h1 { text-align: center; font-size: 18px; margin: 4px 0 12px 0; }
        .datos td { padding: 2px 0; }
        .lineas { margin-top: 12px; }
        .lineas thead { display: table-header-group; }
        .lineas th { border-top: 1px solid #000000; border-bottom: 1px solid #000000; text-align: left; padding: 4px 0; }
        .lineas td { padding: 3px 0; }
        .lineas tfoot td { border-top: 1px solid #000000; border-bottom: 3px double #000000; padding: 4px 0; font-weight: bold; }
        .lineas tfoot tr.literal td { border: none; font-weight: normal; padding-top: 6px; }
        .derecha, .lineas th.derecha { text-align: right; }
        .glosa-linea { font-size: 10px; color: #444444; }
        /* Firmas: cuatro casillas con todos sus bordes visibles */
        .firmas { margin-top: 30px; }
        .firmas td { border: 1px solid #000000; height: 80px; vertical-align: bottom; padding: 6px 10px; }
        .firma-cargo { text-align: center; border-top: 1px solid #000000; padding-top: 3px; }
        /* Quien recibe: cada dato sobre su renglón punteado, que empieza donde empieza el texto, con alto para letra grande */
        .renglon { border-bottom: 1px dotted #000000; padding-top: 8px; padding-bottom: 2px; }
        .renglon-firma { padding-top: 24px; }
        /* Marca de agua en cada hoja; rojo claro en vez de opacidad para no aclarar el resto de la página */
        .anulado { position: fixed; top: 330px; left: 0; right: 0; text-align: center; font-size: 110px; font-weight: bold;
            color: #f8c4c4; transform: rotate(-30deg); z-index: -1; }
        .aviso-anulado { border: 1.5px solid #dc2626; color: #b91c1c; padding: 5px; margin-bottom: 8px; }
    </style>
</head>
<body>
    @if ($cf3j_comprobante->esAnulado())
        <div class="anulado">ANULADO</div>
    @endif

    {{-- Encabezado: logo y datos de la empresa ("Página N" se escribe arriba a la derecha al dibujar) --}}
    <table class="encabezado">
        <tr>
            <td style="width: 10%;">
                @if ($cf3j_logo)
                    <img src="{{ $cf3j_logo }}" style="height: 72px;" alt="Logo">
                @endif
            </td>
            <td style="width: 90%;">
                <div class="empresa">{{ $cf3j_empresa['nombre'] }}</div>
                <div>NIT: {{ $cf3j_empresa['nit'] }}</div>
                <div>{{ mb_strtoupper($cf3j_empresa['ciudad']) }}</div>
            </td>
        </tr>
    </table>

    <h1>{{ $cf3j_titulo }}</h1>

    @if ($cf3j_comprobante->esAnulado())
        <div class="aviso-anulado">
            <strong>COMPROBANTE ANULADO</strong> el {{ $cf3j_comprobante->anulado_en?->format('d/m/Y H:i') }} por {{ $cf3j_anuladoPor }}.
            Motivo: {{ $cf3j_comprobante->motivo_anulacion }}
        </div>
    @endif

    {{-- Datos de la cabecera --}}
    <table class="datos">
        <tr>
            <td style="width: 15%;"></td>
            <td style="width: 52%;"></td>
            <td style="width: 20%;"><strong>Fecha:</strong></td>
            <td style="width: 13%;">{{ $cf3j_comprobante->fecha->format('d/m/Y') }}</td>
        </tr>
        <tr>
            <td><strong>Nro. Doc.:</strong></td>
            <td>{{ $cf3j_comprobante->numeroFormateado() }}</td>
            <td><strong>T.C.:</strong></td>
            <td>{{ $cf3j_tipoCambio }}</td>
        </tr>
        <tr>
            <td><strong>Razón Social:</strong></td>
            <td>{{ $cf3j_destinatario['nombre'] }}</td>
            <td><strong>{{ $cf3j_etiquetaDocumento }}:</strong></td>
            <td>{{ $cf3j_comprobante->numero_documento }}</td>
        </tr>
        <tr>
            <td><strong>Glosa:</strong></td>
            <td colspan="3">{{ $cf3j_comprobante->glosa_general }}</td>
        </tr>
    </table>

    {{-- Líneas del asiento --}}
    <table class="lineas">
        <thead>
            <tr>
                <th style="width: 15%;">Cuenta</th>
                <th style="width: 59%;">Nombre de la cuenta</th>
                <th class="derecha" style="width: 13%;">Debe {{ $cf3j_simbolo }}</th>
                <th class="derecha" style="width: 13%;">Haber {{ $cf3j_simbolo }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($cf3j_lineas as $cf3j_linea)
                <tr>
                    <td>{{ $cf3j_linea['codigo'] }}</td>
                    <td>
                        {{ $cf3j_linea['cuenta'] }}
                        @if ($cf3j_linea['glosa'])
                            <div class="glosa-linea">{{ $cf3j_linea['glosa'] }}</div>
                        @endif
                    </td>
                    <td class="derecha">{{ $cf3j_linea['debe'] }}</td>
                    <td class="derecha">{{ $cf3j_linea['haber'] }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2" class="derecha" style="padding-right: 8px;">TOTALES {{ $cf3j_simbolo }}:</td>
                <td class="derecha">{{ $cf3j_totalDebe }}</td>
                <td class="derecha">{{ $cf3j_totalHaber }}</td>
            </tr>
            <tr class="literal">
                <td colspan="4"><strong>Son:</strong> {{ $cf3j_literal }}</td>
            </tr>
        </tfoot>
    </table>

    {{-- Firmas: casilla en blanco, contador, gerente y quien recibe (en blanco en los traspasos) --}}
    <table class="firmas">
        <tr>
            <td style="width: 20%;"></td>
            <td style="width: 24%;"><div class="firma-cargo"><strong>CONTADOR</strong></div></td>
            <td style="width: 24%;"><div class="firma-cargo"><strong>GERENTE</strong></div></td>
            <td style="width: 32%;">
                @if ($cf3j_comprobante->tipo_comprobante !== 'TRASPASO')
                    <div class="renglon renglon-firma"><strong>Firma:</strong></div>
                    <div class="renglon"><strong>Nombre:</strong></div>
                    <div class="renglon"><strong>C.I.:</strong></div>
                @endif
            </td>
        </tr>
    </table>
</body>
</html>
