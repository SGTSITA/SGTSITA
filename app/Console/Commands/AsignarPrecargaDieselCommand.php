<?php

namespace App\Console\Commands;

use App\Models\Asignaciones;
use App\Models\Cotizaciones;
use App\Models\DocumCotizacion;
use App\Models\Gasto;
use App\Services\PlaneacionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AsignarPrecargaDieselCommand extends Command
{
    protected $signature = 'diesel:asignar-precarga
        {--origen= : Número (o prefijo) del contenedor origen con precarga de diésel (ej. CSLU6157258)}
        {--destino= : Número (o prefijo) del contenedor destino al que se aplicará (ej. CAIU8972736)}
        {--litros= : (Opcional) Forzar litros de la precarga si el origen no tiene litros capturados}
        {--dry-run : Simular la operación sin guardar cambios en la base de datos}
        {--revertir : Regresar al tanque la precarga de --origen ya aplicada en --destino}';

    protected $description = 'Simula, aplica o revierte la asignación de diésel precargado en tanque de un contenedor origen a un viaje destino, preservando gastos propios, litros y trazabilidad.';

    public function handle(PlaneacionService $planeacionService): int
    {
        $origen = trim((string) ($this->option('origen') ?: $this->ask('Contenedor ORIGEN (precarga en tanque, ej. CSLU6157258)')));
        $destino = trim((string) ($this->option('destino') ?: $this->ask('Contenedor DESTINO (viaje que recibirá la precarga, ej. CAIU8972736)')));
        $dryRun = (bool) $this->option('dry-run');
        $revertir = (bool) $this->option('revertir');
        $litrosForzados = $this->option('litros') !== null && $this->option('litros') !== ''
            ? round((float) $this->option('litros'), 3)
            : null;

        if ($origen === '' || $destino === '') {
            $this->error('Debe indicar tanto --origen como --destino.');
            return self::FAILURE;
        }

        $this->info('=== ' . ($revertir ? 'Revertir' : 'Asignar') . ' Precarga de Diésel ===');
        if ($dryRun) {
            $this->warn('MODO DRY-RUN: No se modificará ningún registro en la base de datos.');
        }

        // 1. Localizar contenedor, cotización y asignación destino
        $docDestino = DocumCotizacion::where('num_contenedor', $destino)->first()
            ?? DocumCotizacion::where('num_contenedor', 'like', "%{$destino}%")->latest('id')->first();

        if (!$docDestino) {
            $this->error("No se encontró el contenedor destino '{$destino}' en docum_cotizacion.");
            return self::FAILURE;
        }

        $cotDestino = Cotizaciones::find($docDestino->id_cotizacion);
        $asigDestino = Asignaciones::where('id_contenedor', $docDestino->id)->latest('id')->first();

        if (!$cotDestino || !$asigDestino) {
            $this->error("El contenedor destino '{$docDestino->num_contenedor}' no tiene cotización o asignación activa.");
            return self::FAILURE;
        }

        $this->line("Destino : {$docDestino->num_contenedor} (Cotización #{$cotDestino->id}, Asignación #{$asigDestino->id}, Unidad #{$asigDestino->id_camion})");

        if ($revertir) {
            return $this->ejecutarReversion($planeacionService, $origen, $docDestino, $cotDestino, $asigDestino, $dryRun);
        }

        // 2. Localizar precarga(s) disponible(s) en tanque del contenedor origen
        $docOrigen = DocumCotizacion::where('num_contenedor', $origen)->first()
            ?? DocumCotizacion::where('num_contenedor', 'like', "%{$origen}%")->latest('id')->first();

        $precargas = Gasto::with(['pagos.cuentaBancaria'])
            ->where('es_precarga_combustible', true)
            ->where('estatus', '!=', 'cancelado')
            ->where(function ($q) use ($origen, $docOrigen) {
                $q->where('origen_contenedor_num', 'like', "%{$origen}%");
                if ($docOrigen?->id_cotizacion) {
                    $q->orWhere('origen_cotizacion_id', $docOrigen->id_cotizacion);
                }
            })
            ->orderBy('id')
            ->get();

        if ($precargas->isEmpty()) {
            $this->error("No se encontró ninguna precarga activa en tanque para el origen '{$origen}'.");
            return self::FAILURE;
        }

        // 3. Mostrar gastos de diésel actuales en destino
        $gastosDestino = Gasto::where(function ($query) use ($asigDestino) {
            $query->where(function ($q) use ($asigDestino) {
                $q->where('origen_legacy_id', $asigDestino->id)
                    ->where('origen_legacy', 'like', 'asignacion_planeacion%');
            })->orWhereHas('vinculos', function ($q) use ($asigDestino) {
                $q->where('vinculable_type', Asignaciones::class)
                    ->where('vinculable_id', $asigDestino->id);
            });
        })
            ->where('estatus', '!=', 'cancelado')
            ->get()
            ->filter(fn ($g) => $planeacionService->esGastoDiesel($g))
            ->values();

        $this->newLine();
        $this->info('--- Estado ACTUAL del viaje destino ---');
        $this->line('Litros diésel actuales en cotización : ' . number_format((float) $cotDestino->litros_diesel, 3) . ' L');
        if ($gastosDestino->isEmpty()) {
            $this->line('Gastos de diésel actuales            : Ninguno');
        } else {
            foreach ($gastosDestino as $gd) {
                $tipo = $gd->esPrecargaHeredada($cotDestino->id) ? "Precarga de {$gd->origen_contenedor_num}" : 'Carga propia';
                $this->line("  • Gasto #{$gd->id} [{$tipo}]: \$" . number_format((float) $gd->monto_total, 2) . " ({$gd->estatus})");
            }
        }

        $this->newLine();
        $this->info('--- Precarga(s) encontrada(s) a aplicar ---');
        $litrosASumar = 0.0;
        $montoASumar = 0.0;
        foreach ($precargas as $p) {
            $litrosP = $litrosForzados ?? $planeacionService->resolverLitrosPrecarga($p);
            $evidencia = $planeacionService->extraerComprobantesPrecarga($p);
            $litrosASumar += $litrosP;
            $montoASumar += (float) $p->monto_total;

            $this->line("  • Gasto #{$p->id} | Origen: " . ($p->origen_contenedor_num ?: $origen)
                . " | Monto: \$" . number_format((float) $p->monto_total, 2)
                . " | Litros: " . number_format($litrosP, 3) . " L"
                . " | Equipo tanque: #{$p->id_equipo_precarga}"
                . " | Tickets: " . (empty($evidencia) ? 'Sin tickets' : implode(', ', $evidencia)));
        }

        $litrosFinales = round((float) $cotDestino->litros_diesel + $litrosASumar, 3);
        $montoFinal = round((float) $gastosDestino->sum('monto_total') + $montoASumar, 2);

        $this->newLine();
        $this->info('--- Resultado PREVISTO tras aplicar ---');
        $this->line('Total gastos de diésel en destino : ' . ($gastosDestino->count() + $precargas->count()) . ' registro(s) por $' . number_format($montoFinal, 2));
        $this->line('Litros diésel finales en cotización: ' . number_format($litrosFinales, 3) . ' L');

        if ($dryRun) {
            $this->newLine();
            $this->comment('Simulación finalizada sin cambios. Para aplicar realmente, ejecute sin --dry-run:');
            $this->line("php artisan diesel:asignar-precarga --origen={$origen} --destino={$destino}" . ($litrosForzados !== null ? " --litros={$litrosForzados}" : ''));
            return self::SUCCESS;
        }

        if (!$this->confirm("¿Confirma aplicar {$precargas->count()} precarga(s) al contenedor {$docDestino->num_contenedor}?", false)) {
            $this->warn('Operación cancelada por el usuario.');
            return self::SUCCESS;
        }

        DB::transaction(function () use ($planeacionService, $precargas, $asigDestino, $docDestino, $cotDestino, $litrosForzados, $litrosFinales) {
            foreach ($precargas as $p) {
                $planeacionService->aplicarPrecargaAViaje($p, $asigDestino, $docDestino, 'aplicado_a_viaje_cli');

                if ($litrosForzados !== null) {
                    $hist = is_array($p->historial_reasignaciones) ? $p->historial_reasignaciones : [];
                    if (!empty($hist)) {
                        $hist[count($hist) - 1]['litros'] = $litrosForzados;
                        $p->historial_reasignaciones = $hist;
                        $p->save();
                    }
                }
            }

            $cotDestino->litros_diesel = $litrosFinales;
            $cotDestino->save();
        });

        $this->newLine();
        $this->info("Precarga aplicada correctamente al contenedor {$docDestino->num_contenedor}.");

        $desglose = $planeacionService->obtenerDesgloseDieselViaje($asigDestino, $cotDestino->fresh(), $docDestino->num_contenedor);
        if (!empty($desglose['items'])) {
            $this->info('--- Desglose final verificado ---');
            foreach ($desglose['items'] as $item) {
                $etq = $item['es_precarga'] ? 'Precarga' : 'Actual';
                $this->line("  • {$item['contenedor']} ({$etq}): " . number_format((float) $item['litros'], 3) . ' L · $' . number_format((float) $item['monto'], 2)
                    . ' · Tickets: ' . (empty($item['comprobantes']) ? 'N/D' : count($item['comprobantes'])));
            }
        }

        return self::SUCCESS;
    }

    private function ejecutarReversion(
        PlaneacionService $planeacionService,
        string $origen,
        DocumCotizacion $docDestino,
        Cotizaciones $cotDestino,
        Asignaciones $asigDestino,
        bool $dryRun
    ): int {
        $precargasAplicadas = Gasto::where(function ($query) use ($asigDestino) {
            $query->where(function ($q) use ($asigDestino) {
                $q->where('origen_legacy_id', $asigDestino->id)
                    ->where('origen_legacy', 'like', 'asignacion_planeacion%');
            })->orWhereHas('vinculos', function ($q) use ($asigDestino) {
                $q->where('vinculable_type', Asignaciones::class)
                    ->where('vinculable_id', $asigDestino->id);
            });
        })
            ->where('origen_contenedor_num', 'like', "%{$origen}%")
            ->where('estatus', '!=', 'cancelado')
            ->get()
            ->filter(fn ($g) => $planeacionService->esGastoDiesel($g) && $g->esPrecargaHeredada($cotDestino->id))
            ->values();

        if ($precargasAplicadas->isEmpty()) {
            $this->error("No se encontró ninguna precarga heredada de '{$origen}' aplicada en '{$docDestino->num_contenedor}'.");
            return self::FAILURE;
        }

        $litrosARestar = 0.0;
        foreach ($precargasAplicadas as $p) {
            $litrosP = $planeacionService->resolverLitrosPrecarga($p);
            $litrosARestar += $litrosP;
            $this->line("  • Regresará al tanque Gasto #{$p->id} ({$p->origen_contenedor_num}): \$"
                . number_format((float) $p->monto_total, 2) . ' · ' . number_format($litrosP, 3) . ' L');
        }

        $litrosRestantes = max(0, round((float) $cotDestino->litros_diesel - $litrosARestar, 3));
        $this->line('Litros diésel resultantes en destino: ' . number_format($litrosRestantes, 3) . ' L');

        if ($dryRun) {
            $this->comment('Simulación de reversión finalizada sin cambios.');
            return self::SUCCESS;
        }

        if (!$this->confirm("¿Confirma regresar {$precargasAplicadas->count()} precarga(s) al tanque?", false)) {
            $this->warn('Operación cancelada por el usuario.');
            return self::SUCCESS;
        }

        DB::transaction(function () use ($planeacionService, $precargasAplicadas, $asigDestino, $docDestino, $cotDestino, $litrosRestantes) {
            foreach ($precargasAplicadas as $p) {
                $planeacionService->regresarPrecargaATanque($p, $asigDestino, $docDestino);
            }
            $cotDestino->litros_diesel = $litrosRestantes;
            $cotDestino->save();
        });

        $this->info('Precarga regresada al tanque correctamente (el gasto propio del destino quedó intacto).');
        return self::SUCCESS;
    }
}
