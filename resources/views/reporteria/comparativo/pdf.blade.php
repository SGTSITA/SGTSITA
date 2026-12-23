<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte Comparativo (Venta vs Costo)</title>
    <style>
        @page {
            size: letter landscape;
            margin: 12mm 10mm;
        }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10px;
            color: #1e293b;
            margin: 0;
            padding: 0;
        }
        .header {
            border-bottom: 2px solid #1b365d;
            padding-bottom: 6px;
            margin-bottom: 10px;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
        }
        .header-table td {
            border: none;
            padding: 0;
            vertical-align: middle;
        }
        .title {
            font-size: 15px;
            font-weight: bold;
            color: #1b365d;
            margin: 0;
        }
        .subtitle {
            font-size: 10px;
            color: #475569;
            margin-top: 2px;
        }
        .meta {
            text-align: right;
            font-size: 9px;
            color: #475569;
        }
        .summary-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 10px;
        }
        .summary-table td {
            border: 1px solid #cbd5e1;
            background-color: #f8fafc;
            padding: 6px 8px;
            text-align: center;
        }
        .summary-label {
            font-size: 8px;
            text-transform: uppercase;
            color: #64748b;
            font-weight: bold;
        }
        .summary-value {
            font-size: 12px;
            font-weight: bold;
            color: #0f172a;
            margin-top: 2px;
        }
        table.data-table {
            width: 100%;
            border-collapse: collapse;
        }
        table.data-table th {
            background-color: #1b365d;
            color: #ffffff;
            font-weight: bold;
            text-align: left;
            padding: 5px 6px;
            border: 1px solid #1b365d;
            font-size: 9px;
        }
        table.data-table td {
            padding: 4px 6px;
            border: 1px solid #cbd5e1;
            font-size: 9px;
        }
        table.data-table tbody tr:nth-child(even) {
            background-color: #f8fafc;
        }
        .text-right {
            text-align: right;
        }
        .text-center {
            text-align: center;
        }
        .text-venta {
            color: #0369a1;
            font-weight: bold;
        }
        .text-costo {
            color: #c2410c;
            font-weight: bold;
        }
        .text-pos {
            color: #15803d;
            font-weight: bold;
        }
        .text-neg {
            color: #dc2626;
            font-weight: bold;
        }
        .totals-row td {
            background-color: #e2e8f0 !important;
            font-weight: bold;
            border-top: 2px solid #1b365d;
            font-size: 10px;
        }
    </style>
</head>
<body>
    <div class="header">
        <table class="header-table">
            <tr>
                <td>
                    <div class="title">REPORTE COMPARATIVO — PRECIO DE VENTA VS PRECIO DE COSTO</div>
                    <div class="subtitle">Empresa: <strong>{{ $empresaNombre }}</strong></div>
                </td>
                <td class="meta">
                    <div><strong>Periodo:</strong> {{ $periodo['startDate'] ?? '' }} al {{ $periodo['endDate'] ?? '' }}</div>
                    <div><strong>Generado:</strong> {{ now()->format('d/m/Y H:i') }}</div>
                </td>
            </tr>
        </table>
    </div>

    <table class="summary-table">
        <tr>
            <td>
                <div class="summary-label">Total Contenedores</div>
                <div class="summary-value">{{ $resumen['total_contenedores'] ?? 0 }}</div>
            </td>
            <td>
                <div class="summary-label">Total Precio de Venta</div>
                <div class="summary-value text-venta">${{ number_format((float) ($resumen['total_venta'] ?? 0), 2) }}</div>
            </td>
            <td>
                <div class="summary-label">Total Precio de Costo</div>
                <div class="summary-value text-costo">${{ number_format((float) ($resumen['total_costo'] ?? 0), 2) }}</div>
            </td>
            @if ($mostrarDiferencia)
                @php
                    $difTotal = (float) ($resumen['total_diferencia'] ?? 0);
                @endphp
                <td>
                    <div class="summary-label">Diferencia (Venta − Costo)</div>
                    <div class="summary-value {{ $difTotal < 0 ? 'text-neg' : 'text-pos' }}">
                        ${{ number_format($difTotal, 2) }} ({{ number_format((float) ($resumen['margen_promedio'] ?? 0), 2) }}%)
                    </div>
                </td>
            @endif
        </tr>
    </table>

    <table class="data-table">
        <thead>
            <tr>
                <th>Contenedor</th>
                <th class="text-center">Fecha</th>
                <th>Cliente</th>
                <th>Proveedor</th>
                <th>Estado de Cuenta</th>
                <th class="text-right">Precio de Venta</th>
                <th class="text-right">Precio de Costo</th>
                @if ($mostrarDiferencia)
                    <th class="text-right">Diferencia</th>
                    <th class="text-right">% Margen</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse ($filas as $fila)
                <tr>
                    <td><strong>{{ $fila['contenedor'] }}</strong></td>
                    <td class="text-center">{{ $fila['fecha_formateada'] }}</td>
                    <td>{{ $fila['cliente'] }}</td>
                    <td>{{ $fila['proveedor'] }}</td>
                    <td>{{ $fila['estado_cuenta'] }}</td>
                    <td class="text-right text-venta">${{ number_format((float) $fila['precio_venta'], 2) }}</td>
                    <td class="text-right text-costo">${{ number_format((float) $fila['precio_costo'], 2) }}</td>
                    @if ($mostrarDiferencia)
                        <td class="text-right {{ $fila['diferencia'] < 0 ? 'text-neg' : 'text-pos' }}">
                            ${{ number_format((float) $fila['diferencia'], 2) }}
                        </td>
                        <td class="text-right {{ $fila['margen_pct'] < 0 ? 'text-neg' : 'text-pos' }}">
                            {{ number_format((float) $fila['margen_pct'], 2) }}%
                        </td>
                    @endif
                </tr>
            @empty
                <tr>
                    <td colspan="{{ $mostrarDiferencia ? 9 : 7 }}" class="text-center">
                        No se encontraron contenedores con los filtros seleccionados.
                    </td>
                </tr>
            @endforelse
        </tbody>
        @if (!empty($filas))
            <tfoot>
                <tr class="totals-row">
                    <td colspan="5">TOTALES ({{ $resumen['total_contenedores'] ?? 0 }} contenedores)</td>
                    <td class="text-right text-venta">${{ number_format((float) ($resumen['total_venta'] ?? 0), 2) }}</td>
                    <td class="text-right text-costo">${{ number_format((float) ($resumen['total_costo'] ?? 0), 2) }}</td>
                    @if ($mostrarDiferencia)
                        @php
                            $difTotal = (float) ($resumen['total_diferencia'] ?? 0);
                        @endphp
                        <td class="text-right {{ $difTotal < 0 ? 'text-neg' : 'text-pos' }}">
                            ${{ number_format($difTotal, 2) }}
                        </td>
                        <td class="text-right {{ $difTotal < 0 ? 'text-neg' : 'text-pos' }}">
                            {{ number_format((float) ($resumen['margen_promedio'] ?? 0), 2) }}%
                        </td>
                    @endif
                </tr>
            </tfoot>
        @endif
    </table>
</body>
</html>
