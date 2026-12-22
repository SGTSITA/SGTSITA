<table>
    <thead>
        <tr>
            <th colspan="12">CONTROL DE DINERO DE VIAJE (ANTICIPOS A OPERADORES){{ $empresaNombre ? ' - ' . $empresaNombre : '' }}</th>
        </tr>
        <tr>
            <th colspan="12">Periodo: {{ $from }} al {{ $to }} | Generado: {{ now()->format('d/m/Y H:i') }}</th>
        </tr>
        <tr>
            <th colspan="12"></th>
        </tr>
        <tr>
            <th>Fecha</th>
            <th>Contenedor</th>
            <th>Operador</th>
            <th>Banco</th>
            <th>Entregado</th>
            <th>Comprobado</th>
            <th>Desc. Sueldo</th>
            <th>Excedente</th>
            <th>A Préstamo</th>
            <th>Devuelto Banco</th>
            <th>Pendiente</th>
            <th>Estatus</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($filas as $f)
            <tr>
                <td>{{ $f['fecha'] ?? '-' }}</td>
                <td>{{ $f['contenedor'] ?? '-' }}</td>
                <td>{{ $f['operador'] ?? '-' }}</td>
                <td>{{ $f['banco'] ?? '-' }}</td>
                <td>{{ number_format((float) ($f['entregado'] ?? 0), 2, '.', '') }}</td>
                <td>{{ number_format((float) ($f['comprobado'] ?? 0), 2, '.', '') }}</td>
                <td>{{ number_format((float) ($f['descontado_sueldo'] ?? 0), 2, '.', '') }}</td>
                <td>{{ number_format((float) ($f['excedente'] ?? 0), 2, '.', '') }}</td>
                <td>{{ number_format((float) ($f['enviado_prestamo'] ?? 0), 2, '.', '') }}</td>
                <td>{{ number_format((float) ($f['devuelto_banco'] ?? 0), 2, '.', '') }}</td>
                <td>{{ number_format((float) ($f['pendiente'] ?? 0), 2, '.', '') }}</td>
                <td>{{ $f['estatus'] ?? '-' }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="12">Sin registros de dinero de viaje en el periodo seleccionado.</td>
            </tr>
        @endforelse
    </tbody>
    <tfoot>
        <tr>
            <th colspan="4">TOTALES</th>
            <th>{{ number_format((float) ($resumen['entregado'] ?? 0), 2, '.', '') }}</th>
            <th>{{ number_format((float) ($resumen['comprobado'] ?? 0), 2, '.', '') }}</th>
            <th>{{ number_format((float) ($resumen['descontado_sueldo'] ?? 0), 2, '.', '') }}</th>
            <th>{{ number_format((float) ($resumen['excedente'] ?? 0), 2, '.', '') }}</th>
            <th>{{ number_format((float) ($resumen['enviado_prestamo'] ?? 0), 2, '.', '') }}</th>
            <th>{{ number_format((float) ($resumen['devuelto_banco'] ?? 0), 2, '.', '') }}</th>
            <th>{{ number_format((float) ($resumen['pendiente'] ?? 0), 2, '.', '') }}</th>
            <th></th>
        </tr>
    </tfoot>
</table>
