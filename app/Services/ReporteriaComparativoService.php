<?php

namespace App\Services;

use App\Models\Estado_Cuenta;
use App\Models\Proveedor;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ReporteriaComparativoService
{
    public function __construct(protected ReporteriaService $reporteriaService)
    {
    }

    /**
     * Obtiene los catálogos para los filtros superiores del Reporte Comparativo.
     */
    public function getCatalogosFiltros(int $idEmpresa): array
    {
        $clientes = $this->reporteriaService->getClientesUtilidad($idEmpresa);

        $proveedores = Proveedor::where(function ($q) use ($idEmpresa) {
            $q->where('id_empresa', $idEmpresa)
              ->orWhereIn('id', function ($sub) use ($idEmpresa) {
                  $sub->select('a.id_proveedor')
                      ->from('asignaciones as a')
                      ->join('docum_cotizacion as dc', 'dc.id', '=', 'a.id_contenedor')
                      ->join('cotizaciones as c', 'c.id', '=', 'dc.id_cotizacion')
                      ->where('c.id_empresa', $idEmpresa)
                      ->whereNotNull('a.id_proveedor')
                      ->where('a.id_proveedor', '>', 0);
              });
        })
            ->orderBy('nombre')
            ->get(['id', 'nombre']);

        $estadosCuenta = Estado_Cuenta::where('id_empresa', $idEmpresa)
            ->has('cotizaciones')
            ->orderBy('numero', 'asc')
            ->get(['id', 'numero']);

        return [
            'clientes' => $clientes,
            'proveedores' => $proveedores,
            'estadosCuenta' => $estadosCuenta,
        ];
    }

    /**
     * Consulta los viajes comparando únicamente Precio Final de Venta vs Precio Final de Costo.
     */
    public function obtenerComparativo(int $idEmpresa, array $filtros): array
    {
        $fechaInicio = Carbon::parse($filtros['startDate'])->format('Y-m-d');
        $fechaFin = Carbon::parse($filtros['endDate'])->format('Y-m-d');

        $fechaExpr = 'a.fecha_inicio';

        $baseQuery = DB::table('cotizaciones as c')
            ->join('docum_cotizacion as dc', 'c.id', '=', 'dc.id_cotizacion')
            ->join('asignaciones as a', 'dc.id', '=', 'a.id_contenedor')
            ->leftJoin('clients as cl', 'c.id_cliente', '=', 'cl.id')
            ->leftJoin('proveedores as pr', 'a.id_proveedor', '=', 'pr.id')
            ->leftJoin('operadores as op', 'a.id_operador', '=', 'op.id')
            ->leftJoin('estado_cuenta_cotizaciones as ecc', 'c.id', '=', 'ecc.cotizacion_id')
            ->leftJoin('estado_cuenta as ec', 'ecc.estado_cuenta_id', '=', 'ec.id')
            ->where('c.id_empresa', $idEmpresa)
            ->where('c.estatus', '!=', 'Cancelada')
            ->where(function ($q) {
                $q->whereNull('c.tipo_viaje_seleccion')
                    ->orWhere('c.tipo_viaje_seleccion', '!=', 'local');
            })
            ->where(function ($q) {
                $q->where('c.jerarquia', '!=', 'Secundario')
                    ->orWhereNull('c.jerarquia');
            })
            ->whereNotNull('a.fecha_inicio')
            ->whereRaw("DATE({$fechaExpr}) BETWEEN ? AND ?", [$fechaInicio, $fechaFin]);

        if (!empty($filtros['id_cliente'])) {
            $baseQuery->where('c.id_cliente', (int) $filtros['id_cliente']);
        }

        // Catálogos dinámicos del rango de fechas (y cliente si está seleccionado)
        $proveedoresPeriodo = (clone $baseQuery)
            ->whereNotNull('pr.id')
            ->distinct()
            ->orderBy('pr.nombre')
            ->get(['pr.id', 'pr.nombre'])
            ->map(fn ($p) => ['id' => (int) $p->id, 'nombre' => (string) $p->nombre])
            ->values()
            ->all();

        $estadosCuentaPeriodo = (clone $baseQuery)
            ->whereNotNull('ec.id')
            ->distinct()
            ->orderBy('ec.numero')
            ->get(['ec.id', 'ec.numero'])
            ->map(fn ($e) => ['id' => (int) $e->id, 'numero' => (string) $e->numero])
            ->values()
            ->all();

        $query = clone $baseQuery;

        if (!empty($filtros['id_proveedor'])) {
            $idProvFiltro = (int) $filtros['id_proveedor'];
            $query->where(function ($q) use ($idProvFiltro) {
                $q->where('a.id_proveedor', $idProvFiltro)
                  ->orWhere(function ($sub) use ($idProvFiltro) {
                      $sub->where(function ($p) {
                          $p->whereNull('a.id_proveedor')->orWhere('a.id_proveedor', 0);
                      })->where('c.id_proveedor', $idProvFiltro);
                  });
            });
        }

        if (!empty($filtros['id_estado_cuenta'])) {
            if ($filtros['id_estado_cuenta'] === 'sin_estado') {
                $query->whereNull('ecc.estado_cuenta_id');
            } elseif (ctype_digit((string) $filtros['id_estado_cuenta'])) {
                $query->where('ec.id', (int) $filtros['id_estado_cuenta']);
            }
        }

        $tipoOperacion = $filtros['tipo_operacion'] ?? 'todos';
        if ($tipoOperacion === 'subcontratado') {
            $query->where(function ($q) {
                $q->where('a.tipo_contrato', 'Subcontratado')
                    ->orWhere(function ($sub) {
                        $sub->whereNotNull('a.id_proveedor')
                            ->where('a.id_proveedor', '>', 0)
                            ->where(function ($tc) {
                                $tc->whereNull('a.tipo_contrato')
                                   ->orWhere('a.tipo_contrato', '!=', 'Propio');
                            });
                    });
            });
        } elseif ($tipoOperacion === 'propio') {
            $query->where(function ($q) {
                $q->where('a.tipo_contrato', 'Propio')
                    ->orWhere(function ($sub) {
                        $sub->whereNotNull('a.id')
                            ->where(function ($p) {
                                $p->whereNull('a.id_proveedor')->orWhere('a.id_proveedor', 0);
                            })
                            ->where(function ($tc) {
                                $tc->whereNull('a.tipo_contrato')
                                   ->orWhere('a.tipo_contrato', '!=', 'Subcontratado');
                            });
                    });
            });
        }

        $estatusPago = $filtros['estatus_pago'] ?? 'todos';
        if ($estatusPago === '1' || $estatusPago === 1) {
            $query->where('c.estatus_pago', 1);
        } elseif ($estatusPago === '0' || $estatusPago === 0) {
            $query->where(function ($q) {
                $q->where('c.estatus_pago', 0)
                    ->orWhereNull('c.estatus_pago');
            });
        }

        if (!empty($filtros['selected_ids']) && is_array($filtros['selected_ids'])) {
            $query->whereIn('c.id', array_map('intval', $filtros['selected_ids']));
        }

        $registros = $query->select([
            'c.id as id_cotizacion',
            'dc.num_contenedor',
            'c.referencia_full',
            'cl.nombre as cliente',
            'a.id_proveedor',
            'a.tipo_contrato',
            'pr.nombre as proveedor_nombre',
            'op.nombre as operador_nombre',
            'ec.id as estado_cuenta_id',
            'ec.numero as estado_cuenta_numero',
            'c.total',
            'a.precio as prov_precio',
            'a.burreo as prov_burreo',
            'a.maniobra as prov_maniobra',
            'a.estadia as prov_estadia',
            'a.otro as prov_otro',
            'a.total_tonelada as prov_total_tonelada',
            'a.iva as prov_iva',
            'a.retencion as prov_retencion',
            'a.total_proveedor',
            'a.sueldo_viaje',
            'c.estatus_pago',
            DB::raw("{$fechaExpr} as fecha_referencia"),
        ])
            ->orderByDesc(DB::raw($fechaExpr))
            ->orderByDesc('c.id')
            ->get()
            ->unique('id_cotizacion')
            ->values();

        // Resolver contenedores secundarios de viajes Full en una sola consulta (evita N+1)
        $refsFull = $registros->pluck('referencia_full')->filter()->unique()->values()->all();
        $secundariosMap = [];
        if (!empty($refsFull)) {
            $secundariosMap = DB::table('cotizaciones as c')
                ->join('docum_cotizacion as dc', 'c.id', '=', 'dc.id_cotizacion')
                ->whereIn('c.referencia_full', $refsFull)
                ->where('c.jerarquia', 'Secundario')
                ->pluck('dc.num_contenedor', 'c.referencia_full')
                ->all();
        }

        // Resolver totales en tiempo real desde viajes_costos (motor de edición de cotizaciones) en lote sin N+1
        $cotIds = $registros->pluck('id_cotizacion')->filter()->unique()->values()->all();
        $totalesViajesCostos = [];
        $gastosCotizacionMap = [];

        if (!empty($cotIds)) {
            $conceptosSuma = ['viaje', 'burreo', 'maniobra', 'estadia', 'otro', 'sobrepeso', 'iva', 'retencion'];
            $vcRows = DB::table('viajes_cotizacion as vcot')
                ->join('viajes as v', 'v.id', '=', 'vcot.viaje_id')
                ->join('viajes_costos as vc', 'vc.viaje_id', '=', 'v.id')
                ->whereIn('vcot.cotizacion_id', $cotIds)
                ->whereIn('vc.concepto', $conceptosSuma)
                ->select(
                    'vcot.cotizacion_id',
                    'v.id as viaje_id',
                    'v.estado',
                    'vc.concepto',
                    'vc.monto',
                    'vc.tipo_operacion'
                )
                ->orderByRaw("CASE WHEN v.estado = 'activo' THEN 0 ELSE 1 END")
                ->orderByDesc('v.id')
                ->get();

            $viajeElegidoPorCot = [];
            foreach ($vcRows as $vc) {
                $cid = (int) $vc->cotizacion_id;
                if (!isset($viajeElegidoPorCot[$cid])) {
                    $viajeElegidoPorCot[$cid] = (int) $vc->viaje_id;
                }
                if ($viajeElegidoPorCot[$cid] !== (int) $vc->viaje_id) {
                    continue;
                }
                $monto = (float) ($vc->monto ?? 0);
                $signo = ($vc->concepto === 'retencion' || $vc->tipo_operacion === 'descuento') ? -1 : 1;
                $totalesViajesCostos[$cid] = ($totalesViajesCostos[$cid] ?? 0.0) + ($signo * $monto);
            }

            // Sumar gastos de viaje / extras imputados a la cotización (mismo criterio que CotizacionesController::edit)
            $gastosCotizacionMap = DB::table('gasto_imputaciones as gi')
                ->join('gastos as g', 'g.id', '=', 'gi.gasto_id')
                ->whereNull('g.deleted_at')
                ->where('g.estatus', '!=', 'cancelado')
                ->where('gi.tipo_imputacion', 'cotizacion')
                ->where('gi.imputable_type', \App\Models\Cotizaciones::class)
                ->whereIn('gi.imputable_id', $cotIds)
                ->groupBy('gi.imputable_id')
                ->select('gi.imputable_id', DB::raw('SUM(gi.monto_imputado) as total_gastos'))
                ->pluck('total_gastos', 'imputable_id')
                ->all();
        }

        $filas = [];
        $totalVenta = 0.0;
        $totalCosto = 0.0;

        foreach ($registros as $row) {
            $contenedor = trim((string) ($row->num_contenedor ?? 'SIN CONTENEDOR'));
            if (!empty($row->referencia_full) && !empty($secundariosMap[$row->referencia_full])) {
                $contenedor .= ' / ' . trim((string) $secundariosMap[$row->referencia_full]);
            }

            $esSubcontratado = ($row->tipo_contrato === 'Subcontratado')
                || ((int) ($row->id_proveedor ?? 0) > 0 && $row->tipo_contrato !== 'Propio');

            if (!empty($row->proveedor_nombre)) {
                $proveedorTexto = trim((string) $row->proveedor_nombre);
            } elseif (!empty($row->operador_nombre)) {
                $proveedorTexto = 'Propio (' . trim((string) $row->operador_nombre) . ')';
            } else {
                $proveedorTexto = 'Propio';
            }

            $fechaCarbon = !empty($row->fecha_referencia)
                ? Carbon::parse($row->fecha_referencia)
                : Carbon::parse($fechaInicio);

            // Precio de Venta en tiempo real: viajes_costos (fallback a cotizaciones.total) + gastos imputados a cotización
            $cid = (int) $row->id_cotizacion;
            $baseVenta = isset($totalesViajesCostos[$cid]) && round($totalesViajesCostos[$cid], 2) > 0
                ? round((float) $totalesViajesCostos[$cid], 2)
                : $this->limpiarMonto($row->total ?? 0);
            $gastosCotizacion = round((float) ($gastosCotizacionMap[$cid] ?? 0), 2);
            $precioVenta = round($baseVenta + $gastosCotizacion, 2);

            // Precio de Costo: en subcontratado calcula en tiempo real desde asignaciones (limpiando comas/$)
            if ($esSubcontratado) {
                $calcProv = round(
                    $this->limpiarMonto($row->prov_precio ?? 0)
                    + $this->limpiarMonto($row->prov_burreo ?? 0)
                    + $this->limpiarMonto($row->prov_maniobra ?? 0)
                    + $this->limpiarMonto($row->prov_estadia ?? 0)
                    + $this->limpiarMonto($row->prov_otro ?? 0)
                    + $this->limpiarMonto($row->prov_total_tonelada ?? 0)
                    + $this->limpiarMonto($row->prov_iva ?? 0)
                    - $this->limpiarMonto($row->prov_retencion ?? 0),
                    2
                );
                $precioCosto = $calcProv > 0 ? $calcProv : $this->limpiarMonto($row->total_proveedor ?? 0);
            } else {
                $precioCosto = $this->limpiarMonto($row->sueldo_viaje ?? 0);
            }
            $diferencia = round($precioVenta - $precioCosto, 2);
            $margenPct = $precioVenta > 0 ? round(($diferencia / $precioVenta) * 100, 2) : 0.0;

            $totalVenta += $precioVenta;
            $totalCosto += $precioCosto;

            $filas[] = [
                'id_cotizacion' => (int) $row->id_cotizacion,
                'contenedor' => $contenedor,
                'fecha' => $fechaCarbon->format('Y-m-d'),
                'fecha_formateada' => $fechaCarbon->format('d/m/Y'),
                'cliente' => trim((string) ($row->cliente ?? 'Sin Cliente')),
                'proveedor' => $proveedorTexto,
                'tipo_operacion' => $esSubcontratado ? 'Subcontratado' : 'Propio',
                'estado_cuenta' => !empty($row->estado_cuenta_numero)
                    ? (string) $row->estado_cuenta_numero
                    : 'Sin Estado de Cuenta',
                'estatus_pago' => ((int) ($row->estatus_pago ?? 0) === 1) ? 'Pagado' : 'Por Cobrar',
                'precio_venta' => $precioVenta,
                'precio_costo' => $precioCosto,
                'diferencia' => $diferencia,
                'margen_pct' => $margenPct,
            ];
        }

        $totalVenta = round($totalVenta, 2);
        $totalCosto = round($totalCosto, 2);
        $totalDiferencia = round($totalVenta - $totalCosto, 2);
        $margenPromedio = $totalVenta > 0 ? round(($totalDiferencia / $totalVenta) * 100, 2) : 0.0;

        return [
            'filas' => $filas,
            'resumen' => [
                'total_contenedores' => count($filas),
                'total_venta' => $totalVenta,
                'total_costo' => $totalCosto,
                'total_diferencia' => $totalDiferencia,
                'margen_promedio' => $margenPromedio,
            ],
            'periodo' => [
                'startDate' => $fechaInicio,
                'endDate' => $fechaFin,
            ],
            'catalogos_periodo' => [
                'proveedores' => $proveedoresPeriodo,
                'estados_cuenta' => $estadosCuentaPeriodo,
            ],
        ];
    }

    private function limpiarMonto($valor): float
    {
        if ($valor === null || $valor === '') {
            return 0.0;
        }
        $limpio = preg_replace('/[^\d.\-]/', '', str_replace(',', '', (string) $valor));

        return is_numeric($limpio) ? round((float) $limpio, 2) : 0.0;
    }
}
