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
        table.cuentas tr.principal td { font-weight: bold; background: #f1f5f9; }
        table.cuentas tr.inactiva td { color: #9ca3af; }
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
                @if ($logo)
                    <img src="{{ $logo }}" style="width: 44px; height: 44px;" alt="Logo">
                @endif
            </td>
            <td>
                <div class="empresa">{{ $empresa['nombre'] }}</div>
                <div class="dato">NIT: {{ $empresa['nit'] }} · {{ $empresa['ciudad'] }}</div>
            </td>
            <td class="titulo">
                PLAN DE CUENTAS
                <div style="font-size: 9px;">{{ mb_strtoupper($titulo) }}</div>
                <div class="dato" style="font-size: 8px; font-weight: normal;">Generado el {{ $fecha }} · {{ $filas->where('contexto', false)->count() }} cuentas</div>
            </td>
        </tr>
    </table>

    @if ($nota)
        <div class="nota">{{ $nota }}</div>
    @endif

    {{-- Detalle: una fila por cuenta, con sangría según el nivel --}}
    <table class="cuentas">
        <thead>
            <tr>
                <th>Código</th>
                <th>Nombre de la cuenta</th>
                <th class="centro">Nivel</th>
                <th>Tipo</th>
                <th>Cuenta padre</th>
                <th class="centro">Movimiento</th>
                <th class="centro">Estado</th>
                <th>Descripción de uso</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($filas as $fila)
                <tr @class(['principal' => $fila['nivel'] <= 2 && ! $fila['contexto'], 'inactiva' => $fila['estado'] === 'Inactiva' && ! $nota, 'contexto' => $fila['contexto']])>
                    <td class="codigo">{{ $fila['codigo'] }}</td>
                    <td style="padding-left: {{ 4 + ($fila['nivel'] - 1) * 8 }}px;">{{ $fila['nombre'] }}</td>
                    <td class="centro">{{ $fila['nivel'] }}</td>
                    <td>{{ $fila['tipo'] }}</td>
                    <td class="codigo">{{ $fila['codigo_padre'] }}</td>
                    <td class="centro">{{ $fila['acepta_movimiento'] }}</td>
                    <td class="centro">{{ $fila['estado'] }}</td>
                    <td>{{ $fila['descripcion'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
