<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Control de Dinero de Viaje (Anticipos)</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 9px; color: #222; margin: 12px; }
        .header { margin-bottom: 10px; border-bottom: 2px solid #1B365D; padding-bottom: 6px; }
        .header h2 { margin: 0 0 3px 0; font-size: 13px; color: #1B365D; }
        .header .meta { font-size: 9px; color: #555; }
        .kpi-table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
        .kpi-table td { border: 1px solid #d0d7de; padding: 5px; text-align: center; background: #f8f9fa; }
        .kpi-label { font-size: 8px; color: #555; text-transform: uppercase; }
        .kpi-val { font-size: 10px; font-weight: bold; color: #1B365D; margin-top: 2px; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #1B365D; color: #fff; padding: 5px 4px; text-align: left; font-size: 8.5px; border: 1px solid #1B365D; }
        table.data td { padding: 4px; border: 1px solid #dee2e6; font-size: 8.5px; }
        table.data tbody tr:nth-child(even) { background: #f9fafb; }
        table.data tfoot td { background: #e9ecef; font-weight: bold; border-top: 2px solid #1B365D; }
        .text-end { text-align: right; }
        .text-center { text-align: center; }
        .badge { padding: 2px 5px; border-radius: 3px; font-size: 7.5px; font-weight: bold; display: inline-block; }
        .b-liq { background: #d1e7dd; color: #0f5132; }
        .b-pre { background: #cff4fc; color: #055160; }
        .b-dev { background: #e2e3e5; color: #41464b; }
        .b-com { background: #cfe2ff; color: #084298; }
        .b-cur { background: #fff3cd; color: #664d03; }
    </style>
</head>
<body>
    <div class="header">
        <h2>CONTROL DE DINERO DE VIAJE (ANTICIPOS A OPERADORES){{ $empresaNombre ? ' — ' . $empresaNombre : '' }}</h2>
        <div class="meta">
            Periodo: <strong>{{ $from }}</strong> al <strong>{{ $to }}</strong>
            | Registros: <strong>{{ count($filas) }}</strong>
            | Generado: {{ now()->format('d/m/Y H:i') }}
            | Documento informativo de conciliación (no suma al Total de Gastos)
        </div>
    </div>

    <table class="kpi-table">
        <tr>
            <td><div class="kpi-label">Entregado</div><div class="kpi-val">${{ number_format((float) ($resumen['entregado'] ?? 0), 2) }}</div></td>
            <td><div class="kpi-label">Comprobado</div><div class="kpi-val">${{ number_format((float) ($resumen['comprobado'] ?? 0), 2) }}</div></td>
            <td><div class="kpi-label">Desc. Sueldo</div><div class="kpi-val">${{ number_format((float) ($resumen['descontado_sueldo'] ?? 0), 2) }}</div></td>
            <td><div class="kpi-label">Excedente</div><div class="kpi-val">${{ number_format((float) ($resumen['excedente'] ?? 0), 2) }}</div></td>
            <td><div class="kpi-label">A Préstamo</div><div class="kpi-val">${{ number_format((float) ($resumen['enviado_prestamo'] ?? 0), 2) }}</div></td>
            <td><div class="kpi-label">Devuelto Banco</div><div class="kpi-val">${{ number_format((float) ($resumen['devuelto_banco'] ?? 0), 2) }}</div></td>
            <td><div class="kpi-label">Por Comprobar</div><div class="kpi-val">${{ number_format((float) ($resumen['pendiente'] ?? 0), 2) }}</div></td>
        </tr>
    </table>

    <table class="data">
        <thead>
            <tr>
                <th>Fecha</th>
                <th>Contenedor</th>
                <th>Operador</th>
                <th>Banco</th>
                <th class="text-end">Entregado</th>
                <th class="text-end">Comprobado</th>
                <th class="text-end">Desc. Sueldo</th>
                <th class="text-end">Excedente</th>
                <th class="text-end">A Préstamo</th>
                <th class="text-end">Dev. Banco</th>
                <th class="text-end">Pendiente</th>
                <th class="text-center">Estatus</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($filas as $f)
                @php
                    $st = $f['estatus'] ?? '-';
                    $cls = match ($st) {
                        'Liquidado' => 'b-liq',
                        'Enviado a Préstamo' => 'b-pre',
                        'Devuelto a Banco' => 'b-dev',
                        'Comprobado' => 'b-com',
                        default => 'b-cur',
                    };
                @endphp
                <tr>
                    <td>{{ $f['fecha'] ?? '-' }}</td>
                    <td><strong>{{ $f['contenedor'] ?? '-' }}</strong></td>
                    <td>{{ $f['operador'] ?? '-' }}</td>
                    <td>{{ $f['banco'] ?? '-' }}</td>
                    <td class="text-end">${{ number_format((float) ($f['entregado'] ?? 0), 2) }}</td>
                    <td class="text-end">${{ number_format((float) ($f['comprobado'] ?? 0), 2) }}</td>
                    <td class="text-end">${{ number_format((float) ($f['descontado_sueldo'] ?? 0), 2) }}</td>
                    <td class="text-end">${{ number_format((float) ($f['excedente'] ?? 0), 2) }}</td>
                    <td class="text-end">${{ number_format((float) ($f['enviado_prestamo'] ?? 0), 2) }}</td>
                    <td class="text-end">${{ number_format((float) ($f['devuelto_banco'] ?? 0), 2) }}</td>
                    <td class="text-end">${{ number_format((float) ($f['pendiente'] ?? 0), 2) }}</td>
                    <td class="text-center"><span class="badge {{ $cls }}">{{ $st }}</span></td>
                </tr>
            @empty
                <tr>
                    <td colspan="12" class="text-center">Sin registros de dinero de viaje en el periodo seleccionado.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4">TOTALES</td>
                <td class="text-end">${{ number_format((float) ($resumen['entregado'] ?? 0), 2) }}</td>
                <td class="text-end">${{ number_format((float) ($resumen['comprobado'] ?? 0), 2) }}</td>
                <td class="text-end">${{ number_format((float) ($resumen['descontado_sueldo'] ?? 0), 2) }}</td>
                <td class="text-end">${{ number_format((float) ($resumen['excedente'] ?? 0), 2) }}</td>
                <td class="text-end">${{ number_format((float) ($resumen['enviado_prestamo'] ?? 0), 2) }}</td>
                <td class="text-end">${{ number_format((float) ($resumen['devuelto_banco'] ?? 0), 2) }}</td>
                <td class="text-end">${{ number_format((float) ($resumen['pendiente'] ?? 0), 2) }}</td>
                <td></td>
            </tr>
        </tfoot>
    </table>
</body>
</html>
