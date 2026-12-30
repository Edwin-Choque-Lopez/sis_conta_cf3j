{{-- Seguimiento en PDF: una tabla por acción (lo genera App\Exports\SeguimientoExportador con DomPDF) --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Seguimiento</title>
    @include('pdf.partes.estilos')
    <style>
        .accion { width: 100%; border-collapse: collapse; margin-bottom: 8px; table-layout: fixed; }
        .cabecera { background: #e5e7eb; padding: 3px 5px; border: 1px solid #9ca3af; font-size: 9px; font-weight: bold; page-break-after: avoid; }
        .accion th { text-align: left; padding: 2px 5px; border: 1px solid #d1d5db; color: #4b5563; }
        .accion td { vertical-align: top; padding: 2px 5px; border: 1px solid #d1d5db; word-wrap: break-word; }
        .accion .campo { font-weight: bold; }
    </style>
</head>
<body>
    @include('pdf.partes.encabezado')

    @forelse ($cf3j_acciones as $cf3j_accion)
        <div class="cabecera">
            {{ $cf3j_accion['fecha_hora']->format('d/m/Y H:i:s') }} — {{ $cf3j_accion['usuario'] }}{{ $cf3j_accion['ip'] ? ' ('.$cf3j_accion['ip'].')' : '' }}
            — {{ $cf3j_accion['accion'] }} — {{ $cf3j_accion['titulo'] }}
            @if ($cf3j_accion['motivo'])
                <div style="font-weight: normal;">Motivo: {{ $cf3j_accion['motivo'] }}</div>
            @endif
        </div>
        <table class="accion">
            <thead>
                <tr>
                    <th style="width: 16%;">Campo</th>
                    <th style="width: 42%;">Antes</th>
                    <th style="width: 42%;">Después</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($cf3j_accion['filas'] as [$cf3j_campo, $cf3j_antes, $cf3j_despues])
                    <tr>
                        <td class="campo">{{ $cf3j_campo }}</td>
                        <td>{{ $cf3j_antes }}</td>
                        <td>{{ $cf3j_despues }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @empty
        <p class="nota">No hay acciones con estos filtros.</p>
    @endforelse
</body>
</html>
