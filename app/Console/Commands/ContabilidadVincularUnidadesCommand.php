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
                            {--corregir-ajenos : En empresas de 1 tracto, reasigna pólizas que apuntan a un equipo de otra empresa}
                            {--unidad-default= : ID de equipo por defecto para registros históricos anteriores a --hasta (solo empresas multi-unidad)}
                            {--hasta= : Fecha límite YYYY-MM-DD para aplicar --unidad-default (ej. fecha previa al 2do tracto)}
                            {--detalle : Lista hasta 100 pólizas que aún queden sin unidad al finalizar}';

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
        $unidadDefault = $this->option('unidad-default') ? (int) $this->option('unidad-default') : null;
        $hasta = $this->option('hasta') ?: null;
        $incluirDetalle = (bool) $this->option('detalle');

        if ($hasta && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) {
            $this->error('La opción --hasta debe tener formato YYYY-MM-DD.');
            return Command::FAILURE;
        }
        if (($unidadDefault && !$hasta) || (!$unidadDefault && $hasta)) {
            $this->error('Debes especificar tanto --unidad-default=<id_equipo> como --hasta=<YYYY-MM-DD> juntos.');
            return Command::FAILURE;
        }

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
            $r = $this->unidadSyncService->vincularUnidadesEmpresa(
                (int) $emp->id,
                $dryRun,
                $corregirAjenos,
                $unidadDefault,
                $hasta,
                $incluirDetalle
            );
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

            if ($incluirDetalle && !empty($r['polizas_pendientes_lista'])) {
                $this->table(
                    ['Poliza ID', 'Fecha', 'Origen', 'Origen ID', 'Monto', 'Concepto'],
                    collect($r['polizas_pendientes_lista'])->map(fn ($p) => [
                        $p['id'],
                        $p['fecha'],
                        $p['origen_tipo'] ?? '(null)',
                        $p['origen_id'] ?? '-',
                        number_format((float) $p['total_debe'], 2),
                        mb_substr((string) ($p['concepto'] ?? ''), 0, 55),
                    ])->toArray()
                );
            }
        }

        $this->table(
            ['ID', 'Empresa', 'Modo', 'Unidad', 'Gastos', 'Movs Banco', 'Pólizas', 'Asientos', 'Ajenos', 'Restantes sin Eq'],
            $filas
        );

        return Command::SUCCESS;
    }
}
