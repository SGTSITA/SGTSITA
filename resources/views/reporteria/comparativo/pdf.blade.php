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
            table-layout: fixed;
        }
        table.data-table.chunk-next {
            margin-top: -1px;
        }
        table.data-table th {
            background-color: #1b365d;
            color: #ffffff;
            font-weight: bold;
            text-align: left;
            padding: 5px 5px;
            border: 1px solid #1b365d;
            font-size: 8.5px;
        }
        table.data-table td {
            padding: 3.5px 5px;
            border: 1px solid #cbd5e1;
            font-size: 8.5px;
            word-wrap: break-word;
            overflow-wrap: break-word;
        }
        table.data-table tr.alt td {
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
                <div class="summary-label">Total Precio Venta (Cotización)</div>
                <div class="summary-value text-venta">${{ number_format((float) ($resumen['total_venta'] ?? 0), 2) }}</div>
            </td>
            <td>
                <div class="summary-label">Total Precio Costo (Proveedor)</div>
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

    @php
        $chunks = !empty($filas) ? array_chunk($filas, 80) : [[]];
        $totalChunks = count($chunks);
        $colWidths = $mostrarDiferencia
            ? ['13%', '8%', '18%', '17%', '12%', '9%', '9%', '8%', '6%']
            : ['15%', '9%', '22%', '21%', '13%', '10%', '10%'];
    @endphp

    @foreach ($chunks as $chunkIndex => $chunkFilas)
        <table class="data-table {{ $chunkIndex > 0 ? 'chunk-next' : '' }}">
            @if ($chunkIndex === 0)
                <thead>
                    <tr>
                        <th style="width: {{ $colWidths[0] }};">Contenedor</th>
                        <th class="text-center" style="width: {{ $colWidths[1] }};">Fecha</th>
                        <th style="width: {{ $colWidths[2] }};">Cliente</th>
                        <th style="width: {{ $colWidths[3] }};">Proveedor</th>
                        <th style="width: {{ $colWidths[4] }};">Estado de Cuenta</th>
                        <th class="text-right" style="width: {{ $colWidths[5] }};">Precio Venta (Cotización)</th>
                        <th class="text-right" style="width: {{ $colWidths[6] }};">Precio Costo (Proveedor)</th>
                        @if ($mostrarDiferencia)
                            <th class="text-right" style="width: {{ $colWidths[7] }};">Diferencia</th>
                            <th class="text-right" style="width: {{ $colWidths[8] }};">% Margen</th>
                        @endif
                    </tr>
                </thead>
            @endif
            <tbody>
                @forelse ($chunkFilas as $fila)
                    <tr class="{{ $loop->even ? 'alt' : '' }}">
                        <td style="width: {{ $colWidths[0] }};"><strong>{{ $fila['contenedor'] }}</strong></td>
                        <td class="text-center" style="width: {{ $colWidths[1] }};">{{ $fila['fecha_formateada'] }}</td>
                        <td style="width: {{ $colWidths[2] }};">{{ $fila['cliente'] }}</td>
                        <td style="width: {{ $colWidths[3] }};">{{ $fila['proveedor'] }}</td>
                        <td style="width: {{ $colWidths[4] }};">{{ $fila['estado_cuenta'] }}</td>
                        <td class="text-right text-venta" style="width: {{ $colWidths[5] }};">${{ number_format((float) $fila['precio_venta'], 2) }}</td>
                        <td class="text-right text-costo" style="width: {{ $colWidths[6] }};">${{ number_format((float) $fila['precio_costo'], 2) }}</td>
                        @if ($mostrarDiferencia)
                            <td class="text-right {{ $fila['diferencia'] < 0 ? 'text-neg' : 'text-pos' }}" style="width: {{ $colWidths[7] }};">
                                ${{ number_format((float) $fila['diferencia'], 2) }}
                            </td>
                            <td class="text-right {{ $fila['margen_pct'] < 0 ? 'text-neg' : 'text-pos' }}" style="width: {{ $colWidths[8] }};">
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
            @if (!empty($filas) && $chunkIndex === $totalChunks - 1)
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
    @endforeach
</body>
</html>
