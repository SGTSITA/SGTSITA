<?php

namespace App\Console\Commands;

use App\Models\CatBancoCuentasMovimientos;
use App\Models\Gasto;
use App\Models\GastoPago;
use App\Models\Poliza;
use App\Models\Prestamo;
use App\Services\PolizaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ConciliarAnticiposOperadorCommand extends Command
{
    protected $signature = 'gastos:conciliar-anticipos-operador
        {--empresa= : ID de empresa específica (si se omite, revisa todas las empresas)}
        {--dry-run : Solo diagnóstico y vista previa sin modificar la base de datos}';

    protected $description = 'SDD-041: Diagnostica y concilia registros históricos de anticipos en gastos, gastos en $0, sueldos sobrepagados y pólizas de préstamos por viaje cancelado.';

    public function handle(PolizaService $polizaService): int
    {
        $idEmpresa = $this->option('empresa') ? (int) $this->option('empresa') : null;
        $dryRun = (bool) $this->option('dry-run');

        $this->info('=== SDD-041: Conciliación Histórica de Gastos, Anticipos y Liquidaciones ===');
        $this->line('Modo: ' . ($dryRun ? 'DRY-RUN (solo lectura / diagnóstico)' : 'APLICACIÓN REAL (DB::transaction)'));
        if ($idEmpresa) {
            $this->line('Filtro Empresa ID: ' . $idEmpresa);
        }
        $this->newLine();

        // 1. Anticipos insertados erróneamente como filas en `gastos`
        $anticiposQuery = Gasto::query()
            ->where(function ($q) {
                $q->whereIn('origen_legacy', ['asignacion_anticipo_operador', 'dinero_contenedor_anticipo'])
                  ->orWhereHas('categoria', fn ($cq) => $cq->where('categoria', 'Anticipos a Operadores por Comprobar'));
            });
        if ($idEmpresa) {
            $anticiposQuery->where('id_empresa', $idEmpresa);
        }
        $anticipos = $anticiposQuery->get();

        $this->info("1) Anticipos de viaje registrados como fila en `gastos`: {$anticipos->count()} registro(s) | Total: $" . number_format((float) $anticipos->sum('monto_total'), 2));
        if ($anticipos->isNotEmpty()) {
            $porEmpresa = $anticipos->groupBy('id_empresa')->map(fn ($items, $emp) => [
                'id_empresa' => $emp,
                'registros' => $items->count(),
                'monto_total' => '$' . number_format((float) $items->sum('monto_total'), 2),
            ])->values()->all();
            $this->table(['Empresa ID', 'Registros Anticipo en Gastos', 'Monto Total Inflado'], $porEmpresa);
        }

        // 2. Gastos basura en $0.00 de viáticos
        $viaticosCeroQuery = Gasto::query()
            ->where('origen_legacy', 'viaticos_operadores')
            ->where('monto_total', '<=', 0);
        if ($idEmpresa) {
            $viaticosCeroQuery->where('id_empresa', $idEmpresa);
        }
        $viaticosCero = $viaticosCeroQuery->get();
        $this->info("2) Gastos de viáticos en $0.00: {$viaticosCero->count()} registro(s)");

        // 3. Viajes donde viáticos comprobados exceden dinero_viaje (diagnóstico de excedentes)
        $excedentesDetectados = $this->diagnosticarExcedentes($idEmpresa);
        $this->info('3) Viajes con comprobaciones mayores al dinero de viaje (revisión de excedentes): ' . count($excedentesDetectados) . ' caso(s)');
        if (!empty($excedentesDetectados)) {
            $this->table(
                ['Empresa', 'Contenedor', 'Dinero Viaje', 'Comprobado', 'Excedente Real', 'Excedente en Gastos'],
                array_slice($excedentesDetectados, 0, 25)
            );
            if (count($excedentesDetectados) > 25) {
                $this->line('   ... y ' . (count($excedentesDetectados) - 25) . ' caso(s) adicional(es).');
            }
        }

        // 4. Sueldos sobrepagados en `gasto_pagos`
        $sueldosSobrepagados = DB::table('gastos as g')
            ->join('gasto_pagos as gp', function ($j) {
                $j->on('gp.gasto_id', '=', 'g.id')->where('gp.estatus', '=', 'aplicado');
            })
            ->whereNull('g.deleted_at')
            ->where('g.origen_legacy', 'asignacion_sueldo_operador')
            ->when($idEmpresa, fn ($q) => $q->where('g.id_empresa', $idEmpresa))
            ->groupBy('g.id', 'g.id_empresa', 'g.concepto', 'g.monto_total')
            ->havingRaw('SUM(gp.monto) > g.monto_total + 0.01')
            ->select(
                'g.id',
                'g.id_empresa',
                'g.concepto',
                'g.monto_total',
                DB::raw('SUM(gp.monto) as total_pagado')
            )
            ->get();
        $this->info("4) Gastos de sueldo sobrepagados en `gasto_pagos`: {$sueldosSobrepagados->count()} registro(s)");
        if ($sueldosSobrepagados->isNotEmpty()) {
            $this->table(
                ['Gasto ID', 'Empresa', 'Concepto', 'Sueldo Bruto', 'Pagado en GastoPago'],
                $sueldosSobrepagados->map(fn ($s) => [
                    $s->id,
                    $s->id_empresa,
                    $s->concepto,
                    '$' . number_format((float) $s->monto_total, 2),
                    '$' . number_format((float) $s->total_pagado, 2),
                ])->all()
            );
        }

        // 5. Préstamos por planeación cancelada con póliza de anticipo duplicada
        $prestamosDuplicados = Prestamo::with(['operador', 'movimientoBanco'])
            ->where('origen_tipo', 'planeacion_cancelada')
            ->when($idEmpresa, fn ($q) => $q->whereHas('operador', fn ($oq) => $oq->where('id_empresa', $idEmpresa)))
            ->get()
            ->filter(function (Prestamo $p) {
                $mov = $p->movimientoBanco;
                if (!$mov) {
                    return false;
                }
                return Poliza::where('origen_tipo', 'banco_movimiento')->where('origen_id', $mov->id)->exists();
            })
            ->values();
        $this->info("5) Préstamos por viaje cancelado con póliza de anticipo duplicada: {$prestamosDuplicados->count()} caso(s)");

        if ($dryRun) {
            $this->newLine();
            $this->comment('Dry-run finalizado. No se modificó ningún registro. Ejecuta sin --dry-run para aplicar la conciliación.');
            return self::SUCCESS;
        }

        DB::transaction(function () use ($anticipos, $viaticosCero, $sueldosSobrepagados, $prestamosDuplicados, $polizaService) {
            // 1. Retirar filas de anticipo de la tabla `gastos` (preservando dinero_contenedor, bancos y pólizas)
            foreach ($anticipos as $g) {
                $g->pagos()->delete();
                $g->imputaciones()->delete();
                $g->vinculos()->delete();
                $g->updateQuietly(['estatus' => 'cancelado']);
                $g->delete();
            }

            // 2. Retirar filas basura en $0.00
            foreach ($viaticosCero as $g) {
                $g->pagos()->delete();
                $g->imputaciones()->delete();
                $g->vinculos()->delete();
                $g->updateQuietly(['estatus' => 'cancelado']);
                $g->delete();
            }

            // 4. Eliminar pagos duplicados / ajustar sobrepagos en `gasto_pagos` de sueldos al tope del sueldo bruto
            foreach ($sueldosSobrepagados as $s) {
                $exceso = round((float) $s->total_pagado - (float) $s->monto_total, 2);
                $pagos = GastoPago::where('gasto_id', $s->id)
                    ->where('estatus', 'aplicado')
                    ->orderByDesc('id')
                    ->get();
                foreach ($pagos as $pago) {
                    if ($exceso <= 0.009) {
                        break;
                    }
                    $montoPago = round((float) $pago->monto, 2);
                    if ($montoPago <= $exceso + 0.009) {
                        $exceso = round($exceso - $montoPago, 2);
                        $pago->delete();
                    } else {
                        $pago->update(['monto' => round($montoPago - $exceso, 2)]);
                        $exceso = 0.0;
                    }
                }
            }

            // 5. Reclasificar pólizas duplicadas de préstamos por viaje cancelado
            foreach ($prestamosDuplicados as $prestamo) {
                $mov = $prestamo->movimientoBanco;
                if ($mov instanceof CatBancoCuentasMovimientos) {
                    $polizaService->reclasificarAnticipoAPrestamo($prestamo, $mov);
                }
            }
        });

        $this->newLine();
        $this->info('Conciliación aplicada correctamente dentro de DB::transaction().');

        return self::SUCCESS;
    }

    private function diagnosticarExcedentes(?int $idEmpresa): array
    {
        $viaticosPorCot = DB::table('viaticos_operadores as vo')
            ->join('cotizaciones as c', 'c.id', '=', 'vo.id_cotizacion')
            ->join('docum_cotizacion as doc', 'doc.id_cotizacion', '=', 'c.id')
            ->whereNull('vo.deleted_at')
            ->when($idEmpresa, fn ($q) => $q->where('c.id_empresa', $idEmpresa))
            ->groupBy('c.id', 'c.id_empresa', 'doc.id', 'doc.num_contenedor')
            ->select(
                'c.id as id_cotizacion',
                'c.id_empresa',
                'doc.id as id_contenedor',
                'doc.num_contenedor',
                DB::raw('SUM(vo.monto) as total_comprobado')
            )
            ->get();

        $casos = [];
        foreach ($viaticosPorCot as $row) {
            $dineroViaje = (float) DB::table('dinero_contenedor')
                ->where('id_contenedor', $row->id_contenedor)
                ->sum('monto');
            $comprobado = round((float) $row->total_comprobado, 2);
            if ($comprobado <= $dineroViaje + 0.01) {
                continue;
            }
            $excedenteReal = round($comprobado - $dineroViaje, 2);
            $excedenteGastos = (float) Gasto::where('origen_legacy', 'viaticos_operadores_excedente')
                ->where('estatus', '!=', 'cancelado')
                ->whereHas('vinculos', fn ($q) => $q->where('tipo_vinculo', 'cotizacion')->where('vinculable_id', $row->id_cotizacion))
                ->sum('monto_total');

            if (abs($excedenteReal - $excedenteGastos) > 0.01) {
                $casos[] = [
                    $row->id_empresa,
                    $row->num_contenedor,
                    '$' . number_format($dineroViaje, 2),
                    '$' . number_format($comprobado, 2),
                    '$' . number_format($excedenteReal, 2),
                    '$' . number_format($excedenteGastos, 2),
                ];
            }
        }

        return $casos;
    }
}
