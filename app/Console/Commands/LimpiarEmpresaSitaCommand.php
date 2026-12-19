<?php

namespace App\Console\Commands;

use App\Models\Asignaciones;
use App\Models\Bancos;
use App\Models\BitacoraViajeOperador;
use App\Models\CatBancoCuentasMovimientos;
use App\Models\Cotizaciones;
use App\Models\DineroContenedor;
use App\Models\DocumCotizacion;
use App\Models\Empresas;
use App\Models\Gasto;
use App\Models\GastoImputacion;
use App\Models\GastoPago;
use App\Models\GastoPartida;
use App\Models\GastoProgramacion;
use App\Models\GastoRecuperacion;
use App\Models\GastoVinculo;
use App\Models\GastosOperadores;
use App\Models\LiquidacionAjuste;
use App\Models\LiquidacionAjusteDetalle;
use App\Models\LiquidacionContenedor;
use App\Models\Liquidaciones;
use App\Models\Operador;
use App\Models\PagoPrestamo;
use App\Models\Poliza;
use App\Models\PolizaMovimiento;
use App\Models\Prestamo;
use App\Models\ViaticosOperador;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class LimpiarEmpresaSitaCommand extends Command
{
    protected $signature = 'sita:limpiar-global
                            {--empresa= : ID de la empresa a limpiar (si se omite, busca automáticamente SITA con configuración global)}
                            {--dry-run : Solo simula y muestra el conteo exacto de registros sin borrar nada}
                            {--force : Omite la confirmación interactiva}';

    protected $description = 'Limpia contenedores, cobros, gastos, contabilidad, liquidaciones y cuentas bancarias de la empresa global SITA, conservando catálogo de bancos (cat_bancos), operadores y equipos.';

    public function handle(): int
    {
        $empresa = $this->resolverEmpresaObjetivo();
        if (!$empresa) {
            return Command::FAILURE;
        }

        $empresaId = (int) $empresa->id;
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');

        $this->warn('================================================================================');
        $this->warn("  SGTSITA — LIMPIEZA OPERATIVA DE EMPRESA GLOBAL: [{$empresaId}] {$empresa->nombre}");
        $this->warn('================================================================================');
        $this->info('Se CONSERVAN intactos: cat_bancos (catálogo de bancos), operadores, equipos, clientes, proveedores, usuarios y catálogo contable.');
        $this->warn('Se ELIMINAN de esta empresa: contenedores/cotizaciones, cobros/estados de cuenta, gastos, liquidaciones/préstamos, pólizas contables, movimientos y cuentas bancarias (bancos).');

        // 1. Recolectar IDs estrictamente acotados a la empresa objetivo
        $cotizacionIds = Cotizaciones::where('id_empresa', $empresaId)->pluck('id')->all();
        $documIds = DocumCotizacion::where('id_empresa', $empresaId)
            ->when(!empty($cotizacionIds), fn ($q) => $q->orWhereIn('id_cotizacion', $cotizacionIds))
            ->pluck('id')
            ->unique()
            ->values()
            ->all();

        $asignacionIds = Asignaciones::where('id_empresa', $empresaId)
            ->when(!empty($documIds), fn ($q) => $q->orWhereIn('id_contenedor', $documIds))
            ->pluck('id')
            ->unique()
            ->values()
            ->all();

        $bancosIds = Bancos::where('id_empresa', $empresaId)->pluck('id')->all();
        $operadorIds = Operador::where('id_empresa', $empresaId)->pluck('id')->all();

        $gastoIds = Gasto::withTrashed()
            ->where('id_empresa', $empresaId)
            ->when(!empty($cotizacionIds), fn ($q) => $q->orWhereIn('origen_cotizacion_id', $cotizacionIds))
            ->pluck('id')
            ->unique()
            ->values()
            ->all();

        $gastosGeneralesCount = Schema::hasTable('gastos_generales')
            ? DB::table('gastos_generales')->where('id_empresa', $empresaId)->count()
            : 0;

        $polizaIds = Poliza::where('id_empresa', $empresaId)->pluck('id')->all();

        $liquidacionIds = Liquidaciones::where(function ($q) use ($operadorIds, $bancosIds, $documIds) {
            $hasCond = false;
            if (!empty($operadorIds)) {
                $q->whereIn('id_operador', $operadorIds);
                $hasCond = true;
            }
            if (!empty($bancosIds)) {
                $hasCond ? $q->orWhereIn('id_banco', $bancosIds) : $q->whereIn('id_banco', $bancosIds);
                $hasCond = true;
            }
            if (!empty($documIds)) {
                $q->orWhereHas('Viajes', fn ($vQ) => $vQ->whereIn('id_contenedor', $documIds));
                $hasCond = true;
            }
            if (!$hasCond) {
                $q->whereRaw('1 = 0');
            }
        })->pluck('id')->all();

        $ajusteIds = LiquidacionAjuste::where('id_empresa', $empresaId)
            ->when(!empty($liquidacionIds), fn ($q) => $q->orWhereIn('id_liquidacion', $liquidacionIds))
            ->pluck('id')
            ->unique()
            ->values()
            ->all();

        $prestamoIds = Prestamo::where(function ($q) use ($asignacionIds, $bancosIds, $operadorIds) {
            $hasCond = false;
            if (!empty($asignacionIds)) {
                $q->whereIn('origen_asignacion_id', $asignacionIds);
                $hasCond = true;
            }
            if (!empty($bancosIds)) {
                $hasCond ? $q->orWhereIn('id_banco', $bancosIds) : $q->whereIn('id_banco', $bancosIds);
                $hasCond = true;
            }
            if (!empty($operadorIds)) {
                $hasCond ? $q->orWhereIn('id_operador', $operadorIds) : $q->whereIn('id_operador', $operadorIds);
                $hasCond = true;
            }
            if (!$hasCond) {
                $q->whereRaw('1 = 0');
            }
        })->pluck('id')->all();

        $cobroPagoIds = $this->recolectarCobrosPagosIds($empresaId, $cotizacionIds, $bancosIds);
        $estadoCuentaIds = Schema::hasTable('estado_cuenta')
            ? DB::table('estado_cuenta')->where('id_empresa', $empresaId)->pluck('id')->all()
            : [];
        $movimientosBancariosCount = !empty($bancosIds)
            ? CatBancoCuentasMovimientos::whereIn('cuenta_bancaria_id', $bancosIds)->count()
            : 0;
        $catBancosConservados = Schema::hasTable('cat_bancos')
            ? DB::table('cat_bancos')->where('id_empresa', $empresaId)->count()
            : 0;

        $this->table(
            ['Módulo / Tabla', 'Acción', 'Registros'],
            [
                ['Cotizaciones (cotizaciones)', 'ELIMINAR', count($cotizacionIds)],
                ['Contenedores (docum_cotizacion)', 'ELIMINAR', count($documIds)],
                ['Asignaciones / Planeación (asignaciones)', 'ELIMINAR', count($asignacionIds)],
                ['Cobros / Pagos (cobros_pagos)', 'ELIMINAR', count($cobroPagoIds)],
                ['Estados de Cuenta (estado_cuenta)', 'ELIMINAR', count($estadoCuentaIds)],
                ['Gastos V2 (gastos + hijas)', 'ELIMINAR', count($gastoIds)],
                ['Gastos Generales (gastos_generales)', 'ELIMINAR', $gastosGeneralesCount],
                ['Liquidaciones + Ajustes', 'ELIMINAR', count($liquidacionIds) . ' liq / ' . count($ajusteIds) . ' aj'],
                ['Préstamos Operadores (prestamos)', 'ELIMINAR', count($prestamoIds)],
                ['Contabilidad (polizas + poliza_movimientos)', 'ELIMINAR', count($polizaIds)],
                ['Movimientos Bancarios (cat_bancos_cuentas_movimientos)', 'ELIMINAR', $movimientosBancariosCount],
                ['Cuentas Bancarias (bancos)', 'ELIMINAR', count($bancosIds)],
                ['Catálogo de Bancos (cat_bancos)', 'CONSERVAR', $catBancosConservados],
                ['Operadores (operadores)', 'CONSERVAR', count($operadorIds)],
            ]
        );

        if ($dryRun) {
            $this->warn('[DRY-RUN] Simulación completada. No se modificó ningún registro.');
            return Command::SUCCESS;
        }

        if (!$force && !$this->confirm("¿CONFIRMAS eliminar permanentemente estos registros de [{$empresaId}] {$empresa->nombre}?", false)) {
            $this->line('Operación cancelada.');
            return Command::SUCCESS;
        }

        DB::transaction(function () use (
            $empresaId,
            $cotizacionIds,
            $documIds,
            $asignacionIds,
            $gastoIds,
            $liquidacionIds,
            $ajusteIds,
            $prestamoIds,
            $polizaIds,
            $cobroPagoIds,
            $estadoCuentaIds,
            $bancosIds
        ) {
            // 1. Liquidaciones, ajustes y préstamos
            if (!empty($ajusteIds)) {
                LiquidacionAjusteDetalle::whereIn('id_ajuste', $ajusteIds)->delete();
                LiquidacionAjuste::whereIn('id', $ajusteIds)->delete();
            }
            if (!empty($liquidacionIds)) {
                PagoPrestamo::whereIn('id_liquidacion', $liquidacionIds)->delete();
                LiquidacionContenedor::whereIn('id_liquidacion', $liquidacionIds)->delete();
                Liquidaciones::whereIn('id', $liquidacionIds)->delete();
            }
            if (!empty($prestamoIds)) {
                PagoPrestamo::whereIn('id_prestamo', $prestamoIds)->delete();
                Prestamo::whereIn('id', $prestamoIds)->delete();
            }

            // 2. Gastos operativos, generales y socios
            if (!empty($gastoIds)) {
                GastoPartida::whereIn('gasto_id', $gastoIds)->forceDelete();
                GastoImputacion::whereIn('gasto_id', $gastoIds)->forceDelete();
                GastoProgramacion::whereIn('gasto_id', $gastoIds)->forceDelete();
                GastoPago::whereIn('gasto_id', $gastoIds)->forceDelete();
                GastoRecuperacion::whereIn('gasto_id', $gastoIds)->forceDelete();
                GastoVinculo::whereIn('gasto_id', $gastoIds)->forceDelete();
                Gasto::withTrashed()->whereIn('id', $gastoIds)->forceDelete();
            }
            if (Schema::hasTable('gastos_generales')) {
                DB::table('gastos_generales')->where('id_empresa', $empresaId)->delete();
            }
            if (Schema::hasTable('socio_pagos') && Schema::hasColumn('socio_pagos', 'id_empresa')) {
                DB::table('socio_pagos')->where('id_empresa', $empresaId)->delete();
            }

            // 3. Cobros / Pagos y Estados de Cuenta
            if (!empty($cotizacionIds) && Schema::hasTable('cobros_pagos_cotizaciones')) {
                DB::table('cobros_pagos_cotizaciones')->whereIn('cotizacion_id', $cotizacionIds)->delete();
            }
            if (!empty($cobroPagoIds)) {
                if (Schema::hasTable('cobros_pagos_cotizaciones')) {
                    DB::table('cobros_pagos_cotizaciones')->whereIn('cobro_pago_id', $cobroPagoIds)->delete();
                }
                if (Schema::hasTable('cobros_pagos')) {
                    DB::table('cobros_pagos')->whereIn('id', $cobroPagoIds)->delete();
                }
            }
            if (!empty($cotizacionIds) && Schema::hasTable('estado_cuenta_cotizaciones')) {
                DB::table('estado_cuenta_cotizaciones')->whereIn('cotizacion_id', $cotizacionIds)->delete();
            }
            if (!empty($estadoCuentaIds)) {
                if (Schema::hasTable('estado_cuenta_cotizaciones')) {
                    DB::table('estado_cuenta_cotizaciones')->whereIn('estado_cuenta_id', $estadoCuentaIds)->delete();
                }
                DB::table('estado_cuenta')->whereIn('id', $estadoCuentaIds)->delete();
            }

            // 4. Bitácoras, viáticos, comprobantes, dinero de viaje y asignaciones
            if (!empty($asignacionIds)) {
                $tablasHijasAsig = [
                    'comprobantes_gastos'        => 'id_asignacion',
                    'banco_dinero_operadores'    => 'id_asignacion',
                    'coordenadas'                => 'id_asignacion',
                    'bitacora_viajes_operadores' => 'id_asignacion',
                    'gastos_operadores'          => 'id_asignacion',
                ];
                foreach ($tablasHijasAsig as $tabla => $columna) {
                    if (Schema::hasTable($tabla) && Schema::hasColumn($tabla, $columna)) {
                        DB::table($tabla)->whereIn($columna, $asignacionIds)->delete();
                    }
                }
                BitacoraViajeOperador::whereIn('id_asignacion', $asignacionIds)->delete();
                GastosOperadores::whereIn('id_asignacion', $asignacionIds)->delete();
                Asignaciones::whereIn('id', $asignacionIds)->delete();
            }

            if (!empty($documIds)) {
                DineroContenedor::whereIn('id_contenedor', $documIds)->delete();
                ViaticosOperador::whereIn('id_cotizacion', $documIds)->delete();
                $tablasHijasDoc = [
                    'docum_cotizacion_accesos' => 'documento_id',
                    'gasto_recuperaciones'     => 'docum_cotizacion_id',
                    'liquidacion_contenedor'   => 'id_contenedor',
                ];
                foreach ($tablasHijasDoc as $tabla => $columna) {
                    if (Schema::hasTable($tabla) && Schema::hasColumn($tabla, $columna)) {
                        DB::table($tabla)->whereIn($columna, $documIds)->delete();
                    }
                }
            }

            if (!empty($cotizacionIds)) {
                ViaticosOperador::whereIn('id_cotizacion', $cotizacionIds)->delete();
                GastosOperadores::whereIn('id_cotizacion', $cotizacionIds)->delete();
            }

            // 5. Viajes, tablas hijas de cotizaciones, contenedores y cotizaciones
            if (!empty($cotizacionIds)) {
                if (Schema::hasTable('viajes_cotizacion')) {
                    $viajeIds = DB::table('viajes_cotizacion')
                        ->whereIn('cotizacion_id', $cotizacionIds)
                        ->pluck('viaje_id')
                        ->unique()
                        ->values()
                        ->all();

                    if (!empty($viajeIds)) {
                        if (Schema::hasTable('viajes_costos')) {
                            DB::table('viajes_costos')->whereIn('viaje_id', $viajeIds)->delete();
                        }
                        DB::table('viajes_cotizacion')->whereIn('viaje_id', $viajeIds)->delete();
                        if (Schema::hasTable('viajes')) {
                            DB::table('viajes')->whereIn('id', $viajeIds)->delete();
                        }
                    }
                }

                $tablasHijasCot = [
                    'viaticos_operadores'           => 'id_cotizacion',
                    'gasto_recuperaciones'          => 'cotizacion_id',
                    'bitacora_cotizaciones_estatus' => 'cotizaciones_id',
                    'coordenadas'                   => 'id_cotizacion',
                    'gastos_extras'                 => 'id_cotizacion',
                    'gastos_operadores'             => 'id_cotizacion',
                    'banco_dinero_operadores'       => 'id_cotizacion',
                    'planeacion'                    => 'id_cotizacion',
                ];
                foreach ($tablasHijasCot as $tabla => $columna) {
                    if (Schema::hasTable($tabla) && Schema::hasColumn($tabla, $columna)) {
                        DB::table($tabla)->whereIn($columna, $cotizacionIds)->delete();
                    }
                }
            }

            if (!empty($documIds)) {
                DocumCotizacion::whereIn('id', $documIds)->delete();
            }
            if (!empty($cotizacionIds)) {
                Cotizaciones::whereIn('id', $cotizacionIds)->delete();
            }

            // 6. Movimientos bancarios y tablas hijas de bancos (ANTES de pólizas y bancos por FK poliza_id)
            if (!empty($bancosIds)) {
                CatBancoCuentasMovimientos::whereIn('cuenta_bancaria_id', $bancosIds)->delete();

                $tablasHijasBancos = [
                    ['banco_saldo_diario', 'id_banco'],
                    ['saldos_bancarios', 'id_banco'],
                    ['movimientos_bancarios', 'id_banco'],
                    ['banco_dinero', 'id_banco1'],
                    ['banco_dinero', 'id_banco2'],
                    ['banco_dinero_operadores', 'id_banco1'],
                    ['banco_dinero_operadores', 'id_banco2'],
                    ['dinero_contenedor', 'id_banco'],
                    ['gasto_pagos', 'cuenta_bancaria_id'],
                    ['gastos_extras', 'cuenta_bancaria_id'],
                    ['gastos_generales', 'id_banco1'],
                    ['gastos_generales', 'id_banco2'],
                    ['socio_pagos', 'banco_id'],
                ];
                foreach ($tablasHijasBancos as [$tabla, $columna]) {
                    if (Schema::hasTable($tabla) && Schema::hasColumn($tabla, $columna)) {
                        DB::table($tabla)->whereIn($columna, $bancosIds)->delete();
                    }
                }
            }

            // 7. Contabilidad transaccional (conservar catálogo cat_cuentas_contables y cat_empresa_cuentas_config)
            if (!empty($polizaIds)) {
                CatBancoCuentasMovimientos::whereIn('poliza_id', $polizaIds)->update(['poliza_id' => null]);
                PolizaMovimiento::whereIn('poliza_id', $polizaIds)->delete();
                Poliza::whereIn('id', $polizaIds)->delete();
            }
            foreach (['cierres_contables', 'cuentas_saldos_mensuales'] as $tablaCont) {
                if (Schema::hasTable($tablaCont) && Schema::hasColumn($tablaCont, 'id_empresa')) {
                    DB::table($tablaCont)->where('id_empresa', $empresaId)->delete();
                }
            }

            // 8. Cuentas bancarias (CONSERVANDO cat_bancos)
            if (!empty($bancosIds)) {
                Bancos::whereIn('id', $bancosIds)->delete();
            }
        });

        $this->info("✓ Limpieza completada para [{$empresaId}] {$empresa->nombre}.");
        $this->info('✓ Se conservaron intactos: catálogo de bancos (cat_bancos), operadores y equipos.');

        return Command::SUCCESS;
    }

    private function resolverEmpresaObjetivo(): ?Empresas
    {
        $empresaOpt = $this->option('empresa');
        if ($empresaOpt !== null && $empresaOpt !== '') {
            $empresa = Empresas::withoutGlobalScopes()->find((int) $empresaOpt);
            if (!$empresa) {
                $this->error("No se encontró ninguna empresa con ID {$empresaOpt}.");
                return null;
            }
            return $empresa;
        }

        // Búsqueda automática de SITA con configuración global (requiere_unidad_gasto = 1)
        $empresa = Empresas::withoutGlobalScopes()
            ->whereRaw('LOWER(TRIM(nombre)) = ?', ['sita'])
            ->where('requiere_unidad_gasto', 1)
            ->first()
            ?? Empresas::withoutGlobalScopes()
                ->whereRaw('LOWER(TRIM(nombre)) = ?', ['sita'])
                ->first();

        if (!$empresa) {
            $this->error('No se encontró la empresa SITA. Pasa el ID explícitamente con --empresa=<ID>.');
            return null;
        }

        return $empresa;
    }

    private function recolectarCobrosPagosIds(int $empresaId, array $cotizacionIds, array $bancosIds): array
    {
        if (!Schema::hasTable('cobros_pagos')) {
            return [];
        }

        $ids = [];
        if (!empty($cotizacionIds) && Schema::hasTable('cobros_pagos_cotizaciones')) {
            $ids = array_merge(
                $ids,
                DB::table('cobros_pagos_cotizaciones')
                    ->whereIn('cotizacion_id', $cotizacionIds)
                    ->pluck('cobro_pago_id')
                    ->all()
            );
        }

        $q = DB::table('cobros_pagos');
        $hasCond = false;
        if (Schema::hasColumn('cobros_pagos', 'id_empresa')) {
            $q->where('id_empresa', $empresaId);
            $hasCond = true;
        }
        if (!empty($bancosIds)) {
            if (Schema::hasColumn('cobros_pagos', 'bancoA_id')) {
                $hasCond ? $q->orWhereIn('bancoA_id', $bancosIds) : $q->whereIn('bancoA_id', $bancosIds);
                $hasCond = true;
            }
            if (Schema::hasColumn('cobros_pagos', 'bancoB_id')) {
                $hasCond ? $q->orWhereIn('bancoB_id', $bancosIds) : $q->whereIn('bancoB_id', $bancosIds);
                $hasCond = true;
            }
        }

        if ($hasCond) {
            $ids = array_merge($ids, $q->pluck('id')->all());
        }

        return array_values(array_unique(array_filter($ids)));
    }
}
