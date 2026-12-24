<table>
    <tr>
        <td colspan="{{ $mostrarDiferencia ? 9 : 7 }}">
            <strong>REPORTE COMPARATIVO (PRECIO DE VENTA VS PRECIO DE COSTO) — {{ $empresaNombre }}</strong>
        </td>
    </tr>
    <tr>
        <td colspan="{{ $mostrarDiferencia ? 9 : 7 }}">
            Periodo: {{ $periodo['startDate'] ?? '' }} al {{ $periodo['endDate'] ?? '' }} | Generado: {{ now()->format('d/m/Y H:i') }}
        </td>
    </tr>
    <tr></tr>
    <thead>
        <tr>
            <th>Contenedor</th>
            <th>Fecha</th>
            <th>Cliente</th>
            <th>Proveedor</th>
            <th>Estado de Cuenta</th>
            <th>Precio Venta (Cotización)</th>
            <th>Precio Costo (Proveedor)</th>
            @if ($mostrarDiferencia)
                <th>Diferencia</th>
                <th>% Margen</th>
            @endif
        </tr>
    </thead>
    <tbody>
        @foreach ($filas as $fila)
            <tr>
                <td>{{ $fila['contenedor'] }}</td>
                <td>{{ $fila['fecha_formateada'] }}</td>
                <td>{{ $fila['cliente'] }}</td>
                <td>{{ $fila['proveedor'] }}</td>
                <td>{{ $fila['estado_cuenta'] }}</td>
                <td>{{ number_format((float) $fila['precio_venta'], 2, '.', '') }}</td>
                <td>{{ number_format((float) $fila['precio_costo'], 2, '.', '') }}</td>
                @if ($mostrarDiferencia)
                    <td>{{ number_format((float) $fila['diferencia'], 2, '.', '') }}</td>
                    <td>{{ number_format((float) $fila['margen_pct'], 2, '.', '') }}%</td>
                @endif
            </tr>
        @endforeach
    </tbody>
    <tfoot>
        <tr>
            <td><strong>TOTAL ({{ $resumen['total_contenedores'] ?? 0 }})</strong></td>
            <td></td>
            <td></td>
            <td></td>
            <td></td>
            <td><strong>{{ number_format((float) ($resumen['total_venta'] ?? 0), 2, '.', '') }}</strong></td>
            <td><strong>{{ number_format((float) ($resumen['total_costo'] ?? 0), 2, '.', '') }}</strong></td>
            @if ($mostrarDiferencia)
                <td><strong>{{ number_format((float) ($resumen['total_diferencia'] ?? 0), 2, '.', '') }}</strong></td>
                <td><strong>{{ number_format((float) ($resumen['margen_promedio'] ?? 0), 2, '.', '') }}%</strong></td>
            @endif
        </tr>
    </tfoot>
</table>
