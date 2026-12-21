{{-- Plan de cuentas en PDF (lo genera App\Exports\PlanCuentasExportador con DomPDF) --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Plan de cuentas</title>
    <style>
        @page { margin: 28px 28px 36px 28px; }
        body { font-family: Helvetica, sans-serif; font-size: 8px; color: #111827; }
        .encabezado { width: 100%; border-bottom: 2px solid #1d4ed8; margin-bottom: 8px; }
        .encabezado td { vertical-align: middle; }
        .empresa { font-size: 12px; font-weight: bold; }
        .dato { color: #4b5563; }
        .titulo { font-size: 13px; font-weight: bold; text-align: right; color: #1d4ed8; }
        table.cuentas { width: 100%; border-collapse: collapse; }
        table.cuentas thead { display: table-header-group; }
        table.cuentas th { background: #1d4ed8; color: #ffffff; text-align: left; padding: 4px; }
        table.cuentas td { padding: 3px 4px; border-bottom: 1px solid #e5e7eb; vertical-align: top; }
        table.cuentas tr.nivel-1 td { background: #f1f5f9; }
        table.cuentas tr.contexto td { color: #6b7280; font-style: italic; }
        .nota { color: #6b7280; font-style: italic; margin-bottom: 6px; }
        .codigo { font-family: Courier, monospace; white-space: nowrap; }
        .centro { text-align: center; }
    </style>
</head>
<body>
    {{-- Encabezado con logo y datos de la empresa --}}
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
                PLAN DE CUENTAS
                <div style="font-size: 9px;">{{ mb_strtoupper($cf3j_titulo) }}</div>
                <div class="dato" style="font-size: 8px; font-weight: normal;">Generado el {{ $cf3j_fecha }} · {{ $cf3j_filas->where('contexto', false)->count() }} cuentas</div>
            </td>
        </tr>
    </table>

    @if ($cf3j_nota)
        <div class="nota">{{ $cf3j_nota }}</div>
    @endif

    {{-- Detalle: una fila por cuenta, con sangría según el nivel --}}
    <table class="cuentas">
        <thead>
            <tr>
                <th style="width: 90px;">Cuenta</th>
                <th>Nombre de la cuenta</th>
                <th class="centro" style="width: 40px;">Nivel</th>
                <th style="width: 90px;">Mayor</th>
                <th style="width: 90px;">Tipo</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($cf3j_filas as $cf3j_fila)
                @php
                    $cf3j_estilo = $cf3j_estilos[$cf3j_fila['nivel']] ?? $cf3j_estilos[5];
                    $cf3j_css = 'color: #'.$cf3j_estilo['color'].'; font-weight: '.($cf3j_estilo['negrita'] ? 'bold' : 'normal').';'
                        .($cf3j_estilo['subrayado'] ? ' text-decoration: underline;' : '');
                @endphp
                {{-- Estilo del nivel (PlanCuentasExportador::ESTILOS_NIVEL); las de contexto, en cursiva gris --}}
                <tr @class(['nivel-'.$cf3j_fila['nivel'], 'contexto' => $cf3j_fila['contexto']])>
                    <td class="codigo" style="{{ $cf3j_fila['contexto'] ? '' : $cf3j_css }}">{{ $cf3j_fila['codigo'] }}</td>
                    <td style="padding-left: {{ 4 + ($cf3j_fila['nivel'] - 1) * 8 }}px; {{ $cf3j_fila['contexto'] ? '' : $cf3j_css }}">{{ $cf3j_fila['nombre'] }}</td>
                    <td class="centro" style="{{ $cf3j_fila['contexto'] ? '' : $cf3j_css }}">{{ $cf3j_fila['nivel'] }}</td>
                    <td class="codigo" style="{{ $cf3j_fila['contexto'] ? '' : $cf3j_css }}">{{ $cf3j_fila['codigo_padre'] }}</td>
                    <td style="{{ $cf3j_fila['contexto'] ? '' : $cf3j_css }}">{{ $cf3j_fila['tipo'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
