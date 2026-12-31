<?php

namespace App\Services;

use App\Models\Asignaciones;
use App\Models\CatBancoCuentasMovimientos;
use App\Models\CobroPago;
use App\Models\CobroPagoCotizacion;
use App\Models\Gasto;
use App\Models\GastoPago;
use App\Models\Liquidaciones;
use Illuminate\Support\Facades\DB;

class ContabilidadUnidadSyncService
{
    /**
     * Vincula retroactivamente id_equipo en gastos, movimientos bancarios, pólizas y poliza_movimientos.
     *
     * - En empresas propias (empresa_propia = 1) sin config global (requiere_unidad_gasto = 0) y con exactamente
     *   1 tractocamión activo: vincula todos los registros sin unidad a ese tracto único (y opcionalmente
     *   reasigna registros con equipo de otra empresa).
     * - En empresas con 2+ tractocamiones o requiere_unidad_gasto = 1 (ej. Oliva en prod, SITA):
     *   vincula estrictamente lo trazable por viaje/asignación/gasto y reporta los registros generales/ambiguos
     *   sin mezclar unidades.
     */
    public function vincularUnidadesEmpresa(
        int $idEmpresa,
        bool $dryRun = false,
        bool $corregirEquiposAjenos = false,
        ?int $unidadDefaultId = null,
        ?string $hastaFecha = null,
        bool $incluirDetalle = false
    ): array {
        $empresa = DB::table('empresas')
            ->where('id', $idEmpresa)
            ->select('id', 'nombre', 'empresa_propia', 'requiere_unidad_gasto')
            ->first();

        if (!$empresa) {
            return [
                'empresa_id' => $idEmpresa,
                'empresa' => 'No encontrada',
                'modo' => 'omitida',
                'error' => 'Empresa no encontrada',
            ];
        }

        $tractosActivos = DB::table('equipos')
            ->where('id_empresa', $idEmpresa)
            ->where('tipo', 'Tractos / Camiones')
            ->where('activo', 1)
            ->select('id', 'id_equipo', 'placas')
            ->orderBy('id')
            ->get();

        $esPropia = (int) ($empresa->empresa_propia ?? 0) === 1;
        $esGlobalMultiUnidad = (int) ($empresa->requiere_unidad_gasto ?? 0) === 1;
        $esUnidadUnica = $esPropia && !$esGlobalMultiUnidad && $tractosActivos->count() === 1;

        $resumen = [
            'empresa_id'                  => $idEmpresa,
            'empresa'                     => $empresa->nombre,
            'modo'                        => $esUnidadUnica ? 'unidad_unica' : 'multi_unidad_trazable',
            'tractos_activos'             => $tractosActivos->count(),
            'equipo_unico_id'             => $esUnidadUnica ? (int) $tractosActivos->first()->id : null,
            'equipo_unico_label'          => $esUnidadUnica ? ($tractosActivos->first()->id_equipo ?: $tractosActivos->first()->placas) : null,
            'gastos_actualizados'         => 0,
            'movs_banco_actualizados'     => 0,
            'polizas_actualizadas'        => 0,
            'poliza_movs_actualizados'    => 0,
            'equipos_ajenos_corregidos'   => 0,
            'gastos_sin_unidad_restantes' => 0,
            'polizas_sin_unidad_restantes'=> 0,
            'detalle_sin_unidad'          => [],
            'polizas_pendientes_lista'    => [],
            'dry_run'                     => $dryRun,
        ];

        $ejecutar = function () use ($idEmpresa, $esUnidadUnica, $tractosActivos, $dryRun, $corregirEquiposAjenos, $unidadDefaultId, $hastaFecha, $incluirDetalle, &$resumen) {
            if ($esUnidadUnica) {
                $this->procesarUnidadUnica(
                    $idEmpresa,
                    (int) $tractosActivos->first()->id,
                    $dryRun,
                    $corregirEquiposAjenos,
                    $resumen
                );
            } else {
                $this->procesarMultiUnidadTrazable($idEmpresa, $dryRun, $unidadDefaultId, $hastaFecha, $resumen);
            }

            // Conteo final de registros aún sin unidad
            $resumen['gastos_sin_unidad_restantes'] = DB::table('gastos')
                ->where('id_empresa', $idEmpresa)
                ->whereNull('deleted_at')
                ->where('estatus', '!=', 'cancelado')
                ->where(fn ($q) => $q->whereNull('id_equipo')->orWhere('id_equipo', 0))
                ->count();

            $sinUnidadPorOrigen = DB::table('polizas')
                ->where('id_empresa', $idEmpresa)
                ->where('estatus', 'aplicada')
                ->where(fn ($q) => $q->whereNull('id_equipo')->orWhere('id_equipo', 0))
                ->select('origen_tipo', DB::raw('COUNT(*) as total'))
                ->groupBy('origen_tipo')
                ->orderBy('origen_tipo')
                ->get();

            $resumen['polizas_sin_unidad_restantes'] = (int) $sinUnidadPorOrigen->sum('total');
            $resumen['detalle_sin_unidad'] = $sinUnidadPorOrigen
                ->mapWithKeys(fn ($r) => [($r->origen_tipo ?? '(null)') => (int) $r->total])
                ->toArray();

            if ($incluirDetalle && $resumen['polizas_sin_unidad_restantes'] > 0) {
                $resumen['polizas_pendientes_lista'] = DB::table('polizas')
                    ->where('id_empresa', $idEmpresa)
                    ->where('estatus', 'aplicada')
                    ->where(fn ($q) => $q->whereNull('id_equipo')->orWhere('id_equipo', 0))
                    ->orderBy('fecha')
                    ->orderBy('id')
                    ->limit(100)
                    ->get(['id', 'fecha', 'origen_tipo', 'origen_id', 'total_debe', 'concepto'])
                    ->map(fn ($p) => (array) $p)
                    ->toArray();
            }
        };

        if ($dryRun) {
            $ejecutar();
        } else {
            DB::transaction($ejecutar);
        }

        return $resumen;
    }

    protected function procesarUnidadUnica(
        int $idEmpresa,
        int $equipoUnicoId,
        bool $dryRun,
        bool $corregirEquiposAjenos,
        array &$resumen
    ): void {
        // 1. Gastos sin id_equipo
        $gastosQ = DB::table('gastos')
            ->where('id_empresa', $idEmpresa)
            ->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereNull('id_equipo')->orWhere('id_equipo', 0));
        $resumen['gastos_actualizados'] = $gastosQ->count();
        if (!$dryRun && $resumen['gastos_actualizados'] > 0) {
            $gastosQ->update(['id_equipo' => $equipoUnicoId]);
        }

        // 2. Movimientos bancarios sin id_equipo en detalles
        $cuentasIds = DB::table('bancos')->where('id_empresa', $idEmpresa)->pluck('id');
        if ($cuentasIds->isNotEmpty()) {
            $movs = CatBancoCuentasMovimientos::whereIn('cuenta_bancaria_id', $cuentasIds)->get();
            foreach ($movs as $mov) {
                $detalles = is_array($mov->detalles) ? $mov->detalles : [];
                $yaTiene = !empty($detalles['id_equipo']);
                if (!$yaTiene) {
                    foreach ($detalles as $item) {
                        if (is_array($item) && !empty($item['id_equipo'])) {
                            $yaTiene = true;
                            break;
                        }
                    }
                }
                if (!$yaTiene) {
                    $resumen['movs_banco_actualizados']++;
                    if (!$dryRun) {
                        $detalles['id_equipo'] = $equipoUnicoId;
                        DB::table('cat_bancos_cuentas_movimientos')
                            ->where('id', $mov->id)
                            ->update(['detalles' => json_encode($detalles, JSON_UNESCAPED_UNICODE)]);
                    }
                }
            }
        }

        // 3. Pólizas sin id_equipo
        $polizasQ = DB::table('polizas')
            ->where('id_empresa', $idEmpresa)
            ->where('estatus', 'aplicada')
            ->where(fn ($q) => $q->whereNull('id_equipo')->orWhere('id_equipo', 0));
        $resumen['polizas_actualizadas'] = $polizasQ->count();
        if (!$dryRun && $resumen['polizas_actualizadas'] > 0) {
            $polizasQ->update(['id_equipo' => $equipoUnicoId]);
        }

        // 4. Poliza movimientos sin id_equipo
        $pmQ = DB::table('poliza_movimientos as pm')
            ->join('polizas as p', 'p.id', '=', 'pm.poliza_id')
            ->where('p.id_empresa', $idEmpresa)
            ->where('p.estatus', 'aplicada')
            ->where(fn ($q) => $q->whereNull('pm.id_equipo')->orWhere('pm.id_equipo', 0));
        $resumen['poliza_movs_actualizados'] = $pmQ->count();
        if (!$dryRun && $resumen['poliza_movs_actualizados'] > 0) {
            DB::table('poliza_movimientos as pm')
                ->join('polizas as p', 'p.id', '=', 'pm.poliza_id')
                ->where('p.id_empresa', $idEmpresa)
                ->where('p.estatus', 'aplicada')
                ->where(fn ($q) => $q->whereNull('pm.id_equipo')->orWhere('pm.id_equipo', 0))
                ->update(['pm.id_equipo' => $equipoUnicoId]);
        }

        // 5. Opcional: corregir pólizas/movimientos que apuntan a un equipo de OTRA empresa
        if ($corregirEquiposAjenos) {
            $equiposPropiosIds = DB::table('equipos')
                ->where('id_empresa', $idEmpresa)
                ->pluck('id')
                ->all();

            $polAjenas = DB::table('polizas')
                ->where('id_empresa', $idEmpresa)
                ->where('estatus', 'aplicada')
                ->whereNotNull('id_equipo')
                ->whereNotIn('id_equipo', $equiposPropiosIds);
            $cntAjenas = $polAjenas->count();
            $resumen['equipos_ajenos_corregidos'] = $cntAjenas;

            if (!$dryRun && $cntAjenas > 0) {
                $polAjenas->update(['id_equipo' => $equipoUnicoId]);
                DB::table('poliza_movimientos as pm')
                    ->join('polizas as p', 'p.id', '=', 'pm.poliza_id')
                    ->where('p.id_empresa', $idEmpresa)
                    ->where('p.estatus', 'aplicada')
                    ->whereNotNull('pm.id_equipo')
                    ->whereNotIn('pm.id_equipo', $equiposPropiosIds)
                    ->update(['pm.id_equipo' => $equipoUnicoId]);
            }
        }
    }

    protected function procesarMultiUnidadTrazable(
        int $idEmpresa,
        bool $dryRun,
        ?int $unidadDefaultId,
        ?string $hastaFecha,
        array &$resumen
    ): void {
        // Validar que unidadDefaultId pertenezca a la empresa si se especificó
        if ($unidadDefaultId) {
            $valida = DB::table('equipos')
                ->where('id', $unidadDefaultId)
                ->where('id_empresa', $idEmpresa)
                ->exists();
            if (!$valida) {
                $unidadDefaultId = null;
            }
        }

        // Mapa cotizacion_id -> id_camion (desde docum_cotizacion + asignaciones)
        $camionPorCotizacion = DB::table('asignaciones as a')
            ->join('docum_cotizacion as dc', 'dc.id', '=', 'a.id_contenedor')
            ->join('cotizaciones as c', 'c.id', '=', 'dc.id_cotizacion')
            ->where('c.id_empresa', $idEmpresa)
            ->whereNotNull('a.id_camion')
            ->where('a.id_camion', '>', 0)
            ->pluck('a.id_camion', 'c.id')
            ->map(fn ($v) => (int) $v)
            ->toArray();

        $camionPorAsignacion = DB::table('asignaciones as a')
            ->join('docum_cotizacion as dc', 'dc.id', '=', 'a.id_contenedor')
            ->join('cotizaciones as c', 'c.id', '=', 'dc.id_cotizacion')
            ->where('c.id_empresa', $idEmpresa)
            ->whereNotNull('a.id_camion')
            ->where('a.id_camion', '>', 0)
            ->pluck('a.id_camion', 'a.id')
            ->map(fn ($v) => (int) $v)
            ->toArray();

        // Mapa operador_id -> id_camion cuando el operador solo ha manejado 1 tracto en la empresa
        $camionUnicoPorOperador = DB::table('asignaciones as a')
            ->join('docum_cotizacion as dc', 'dc.id', '=', 'a.id_contenedor')
            ->join('cotizaciones as c', 'c.id', '=', 'dc.id_cotizacion')
            ->where('c.id_empresa', $idEmpresa)
            ->whereNotNull('a.id_operador')
            ->whereNotNull('a.id_camion')
            ->where('a.id_camion', '>', 0)
            ->select('a.id_operador', DB::raw('COUNT(DISTINCT a.id_camion) as cnt'), DB::raw('MAX(a.id_camion) as camion_id'))
            ->groupBy('a.id_operador')
            ->having('cnt', '=', 1)
            ->pluck('camion_id', 'id_operador')
            ->map(fn ($v) => (int) $v)
            ->toArray();

        // 1. Vincular gastos trazables por vínculo a asignación/cotización, o por corte histórico (--unidad-default + --hasta)
        $gastosSinEq = DB::table('gastos')
            ->where('id_empresa', $idEmpresa)
            ->whereNull('deleted_at')
            ->where('estatus', '!=', 'cancelado')
            ->where(fn ($q) => $q->whereNull('id_equipo')->orWhere('id_equipo', 0))
            ->select('id', 'fecha_gasto')
            ->get();

        $gastoVinculos = $gastosSinEq->isNotEmpty()
            ? DB::table('gasto_vinculos')
                ->whereIn('gasto_id', $gastosSinEq->pluck('id'))
                ->select('gasto_id', 'tipo_vinculo', 'vinculable_id')
                ->get()
                ->groupBy('gasto_id')
            : collect();

        $equipoPorGastoActualizado = [];
        foreach ($gastosSinEq as $g) {
            $eqId = null;
            if ($gastoVinculos->has($g->id)) {
                foreach ($gastoVinculos->get($g->id) as $v) {
                    if ($v->tipo_vinculo === 'asignacion' && isset($camionPorAsignacion[(int) $v->vinculable_id])) {
                        $eqId = $camionPorAsignacion[(int) $v->vinculable_id];
                        break;
                    }
                    if ($v->tipo_vinculo === 'cotizacion' && isset($camionPorCotizacion[(int) $v->vinculable_id])) {
                        $eqId = $camionPorCotizacion[(int) $v->vinculable_id];
                        break;
                    }
                }
            }
            if (!$eqId && $unidadDefaultId && $hastaFecha && !empty($g->fecha_gasto) && substr((string) $g->fecha_gasto, 0, 10) <= $hastaFecha) {
                $eqId = $unidadDefaultId;
            }
            if ($eqId) {
                $resumen['gastos_actualizados']++;
                $equipoPorGastoActualizado[$g->id] = $eqId;
                if (!$dryRun) {
                    DB::table('gastos')->where('id', $g->id)->update(['id_equipo' => $eqId]);
                }
            }
        }

        // Mapa completo gasto_id -> id_equipo
        $equipoPorGasto = DB::table('gastos')
            ->where('id_empresa', $idEmpresa)
            ->whereNotNull('id_equipo')
            ->where('id_equipo', '>', 0)
            ->pluck('id_equipo', 'id')
            ->map(fn ($v) => (int) $v)
            ->toArray() + $equipoPorGastoActualizado;

        // Mapa movimiento_bancario_id -> id_equipo vía gasto_pagos (para pagos múltiples de gastos)
        $gastoIdsConEquipo = array_keys($equipoPorGasto);
        $equipoPorMovBancoGastoPago = [];
        if (!empty($gastoIdsConEquipo)) {
            $pagosMov = DB::table('gasto_pagos')
                ->whereIn('gasto_id', $gastoIdsConEquipo)
                ->whereNotNull('movimiento_bancario_id')
                ->select('movimiento_bancario_id', 'gasto_id')
                ->get()
                ->groupBy('movimiento_bancario_id');
            foreach ($pagosMov as $movId => $items) {
                $eqs = $items->map(fn ($it) => $equipoPorGasto[(int) $it->gasto_id] ?? null)->filter()->unique()->values();
                if ($eqs->count() === 1) {
                    $equipoPorMovBancoGastoPago[(int) $movId] = (int) $eqs->first();
                }
            }
        }

        // 2. Vincular pólizas sin id_equipo trazables por origen_tipo + origen_id o corte histórico
        $polizasSinEq = DB::table('polizas')
            ->where('id_empresa', $idEmpresa)
            ->where('estatus', 'aplicada')
            ->where(fn ($q) => $q->whereNull('id_equipo')->orWhere('id_equipo', 0))
            ->select('id', 'fecha', 'origen_tipo', 'origen_id')
            ->get();

        foreach ($polizasSinEq as $pol) {
            $eqId = $this->resolverEquipoDePolizaTrazable(
                $pol->origen_tipo,
                $pol->origen_id ? (int) $pol->origen_id : null,
                $camionPorCotizacion,
                $camionPorAsignacion,
                $equipoPorGasto,
                $camionUnicoPorOperador,
                $equipoPorMovBancoGastoPago
            );

            if (!$eqId && $unidadDefaultId && $hastaFecha && !empty($pol->fecha) && substr((string) $pol->fecha, 0, 10) <= $hastaFecha) {
                $eqId = $unidadDefaultId;
            }

            if ($eqId) {
                $resumen['polizas_actualizadas']++;
                if (!$dryRun) {
                    DB::table('polizas')->where('id', $pol->id)->update(['id_equipo' => $eqId]);
                    $movsUpdated = DB::table('poliza_movimientos')
                        ->where('poliza_id', $pol->id)
                        ->where(fn ($q) => $q->whereNull('id_equipo')->orWhere('id_equipo', 0))
                        ->update(['id_equipo' => $eqId]);
                    $resumen['poliza_movs_actualizados'] += $movsUpdated;
                } else {
                    $resumen['poliza_movs_actualizados'] += DB::table('poliza_movimientos')
                        ->where('poliza_id', $pol->id)
                        ->where(fn ($q) => $q->whereNull('id_equipo')->orWhere('id_equipo', 0))
                        ->count();
                }
            }
        }

        // 3. Alinear poliza_movimientos sin id_equipo cuya póliza padre SÍ tiene id_equipo
        $pmHuerfanosQ = DB::table('poliza_movimientos as pm')
            ->join('polizas as p', 'p.id', '=', 'pm.poliza_id')
            ->where('p.id_empresa', $idEmpresa)
            ->where('p.estatus', 'aplicada')
            ->whereNotNull('p.id_equipo')
            ->where('p.id_equipo', '>', 0)
            ->where(fn ($q) => $q->whereNull('pm.id_equipo')->orWhere('pm.id_equipo', 0));
        $cntPmHuerfanos = $pmHuerfanosQ->count();
        $resumen['poliza_movs_actualizados'] += $cntPmHuerfanos;
        if (!$dryRun && $cntPmHuerfanos > 0) {
            DB::statement(
                "UPDATE poliza_movimientos pm
                 INNER JOIN polizas p ON p.id = pm.poliza_id
                 SET pm.id_equipo = p.id_equipo
                 WHERE p.id_empresa = ? AND p.estatus = 'aplicada'
                   AND p.id_equipo IS NOT NULL AND p.id_equipo > 0
                   AND (pm.id_equipo IS NULL OR pm.id_equipo = 0)",
                [$idEmpresa]
            );
        }
    }

    protected function resolverEquipoDePolizaTrazable(
        ?string $origenTipo,
        ?int $origenId,
        array $camionPorCotizacion,
        array $camionPorAsignacion,
        array $equipoPorGasto,
        array $camionUnicoPorOperador = [],
        array $equipoPorMovBancoGastoPago = []
    ): ?int {
        if (!$origenTipo || !$origenId) {
            return null;
        }

        if (in_array($origenTipo, ['cotizacion', 'cotizacion_cxp'], true)) {
            return $camionPorCotizacion[$origenId] ?? null;
        }

        if (in_array($origenTipo, ['cobro_cxc', 'cxp_proveedor_pago'], true)) {
            $cotId = CobroPagoCotizacion::where('id', $origenId)->value('cotizacion_id');
            return $cotId ? ($camionPorCotizacion[(int) $cotId] ?? null) : null;
        }

        if (in_array($origenTipo, [
            'gasto_devengado',
            'sueldo_operador_devengado',
            'gasto_comprobacion_operador',
            'gasto_excedente_operador',
            'gasto',
        ], true)) {
            return $equipoPorGasto[$origenId] ?? null;
        }

        if ($origenTipo === 'gasto_pago') {
            $gastoId = GastoPago::where('id', $origenId)->value('gasto_id');
            return $gastoId ? ($equipoPorGasto[(int) $gastoId] ?? null) : null;
        }

        if ($origenTipo === 'prestamo_operador') {
            $opId = DB::table('prestamos')->where('id', $origenId)->value('id_operador');
            return $opId ? ($camionUnicoPorOperador[(int) $opId] ?? null) : null;
        }

        if ($origenTipo === 'pago_prestamo_operador') {
            $opId = DB::table('pagos_prestamos as pp')
                ->join('prestamos as pr', 'pr.id', '=', 'pp.id_prestamo')
                ->where('pp.id', $origenId)
                ->value('pr.id_operador');
            return $opId ? ($camionUnicoPorOperador[(int) $opId] ?? null) : null;
        }

        if ($origenTipo === 'banco_movimiento') {
            if (isset($equipoPorMovBancoGastoPago[$origenId])) {
                return $equipoPorMovBancoGastoPago[$origenId];
            }
            $mov = CatBancoCuentasMovimientos::find($origenId);
            if (!$mov) {
                return null;
            }
            if (is_array($mov->detalles)) {
                if (!empty($mov->detalles['id_equipo'])) {
                    return (int) $mov->detalles['id_equipo'];
                }
                foreach ($mov->detalles as $item) {
                    if (is_array($item) && !empty($item['id_equipo'])) {
                        return (int) $item['id_equipo'];
                    }
                }
            }
            if ($mov->referenciaable_type === Gasto::class && $mov->referenciaable_id) {
                return $equipoPorGasto[(int) $mov->referenciaable_id] ?? null;
            }
            if ($mov->referenciaable_type === Asignaciones::class && $mov->referenciaable_id) {
                return $camionPorAsignacion[(int) $mov->referenciaable_id] ?? null;
            }
            if ($mov->referenciaable_type === \App\Models\Prestamo::class && $mov->referenciaable_id) {
                $opId = DB::table('prestamos')->where('id', $mov->referenciaable_id)->value('id_operador');
                return $opId ? ($camionUnicoPorOperador[(int) $opId] ?? null) : null;
            }
            if ($mov->referenciaable_type === Liquidaciones::class && $mov->referenciaable_id) {
                $contIds = DB::table('liquidacion_contenedor')
                    ->where('id_liquidacion', $mov->referenciaable_id)
                    ->pluck('id_contenedor');
                $camiones = $contIds->isNotEmpty()
                    ? DB::table('asignaciones')->whereIn('id_contenedor', $contIds)->whereNotNull('id_camion')->distinct()->pluck('id_camion')
                    : collect();
                return $camiones->count() === 1 ? (int) $camiones->first() : null;
            }
            if ($mov->referenciaable_type === CobroPago::class && $mov->referenciaable_id) {
                $cotIds = CobroPagoCotizacion::where('cobro_pago_id', $mov->referenciaable_id)->pluck('cotizacion_id');
                $camiones = $cotIds->map(fn ($cid) => $camionPorCotizacion[(int) $cid] ?? null)->filter()->unique()->values();
                return $camiones->count() === 1 ? (int) $camiones->first() : null;
            }
        }

        return null;
    }
}
