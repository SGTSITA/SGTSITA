<?php

namespace App\Console\Commands;

use App\Models\Empresas;
use App\Services\ContabilidadUnidadSyncService;
use Illuminate\Console\Command;

class ContabilidadVincularUnidadesCommand extends Command
{
    protected $signature = 'contabilidad:vincular-unidades
                            {empresa? : ID de la empresa a procesar (opcional)}
                            {--empresa= : ID de la empresa a procesar (opcional, por defecto empresas propias)}
                            {--dry-run : Simula y reporta cambios sin modificar la base de datos}
                            {--corregir-ajenos : En empresas de 1 tracto, reasigna pólizas que apuntan a un equipo de otra empresa}';

    protected $description = 'Vincula retroactivamente id_equipo en gastos, movimientos bancarios y pólizas contables respetando empresas propias de 1 tracto vs multi-unidad (Oliva/SITA)';

    public function __construct(
        protected ContabilidadUnidadSyncService $unidadSyncService
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $empresaFiltro = $this->argument('empresa') ?: $this->option('empresa');
        $dryRun = (bool) $this->option('dry-run');
        $corregirAjenos = (bool) $this->option('corregir-ajenos');

        $query = Empresas::query()->orderBy('id');
        if ($empresaFiltro) {
            $query->where('id', (int) $empresaFiltro);
        } else {
            $query->where('empresa_propia', 1);
        }

        $empresas = $query->get();
        if ($empresas->isEmpty()) {
            $this->error('No se encontraron empresas para procesar.');
            return Command::FAILURE;
        }

        $this->info($dryRun
            ? '=== SIMULACIÓN (--dry-run): VINCULACIÓN DE UNIDADES EN CONTABILIDAD ==='
            : '=== VINCULACIÓN DE UNIDADES EN CONTABILIDAD ===');

        $filas = [];
        foreach ($empresas as $emp) {
            $r = $this->unidadSyncService->vincularUnidadesEmpresa((int) $emp->id, $dryRun, $corregirAjenos);
            $filas[] = [
                $r['empresa_id'],
                $r['empresa'],
                $r['modo'],
                $r['equipo_unico_label'] ?: ($r['tractos_activos'] . ' tracto(s)'),
                $r['gastos_actualizados'],
                $r['movs_banco_actualizados'],
                $r['polizas_actualizadas'],
                $r['poliza_movs_actualizados'],
                $r['equipos_ajenos_corregidos'],
                $r['polizas_sin_unidad_restantes'],
            ];

            if (!empty($r['detalle_sin_unidad'])) {
                $det = collect($r['detalle_sin_unidad'])->map(fn ($c, $k) => "{$k}:{$c}")->implode(', ');
                $this->warn("  [{$r['empresa']}] Pólizas aún sin unidad (requieren revisión manual o son generales): {$det}");
            }
        }

        $this->table(
            ['ID', 'Empresa', 'Modo', 'Unidad', 'Gastos', 'Movs Banco', 'Pólizas', 'Asientos', 'Ajenos', 'Restantes sin Eq'],
            $filas
        );

        return Command::SUCCESS;
    }
}
