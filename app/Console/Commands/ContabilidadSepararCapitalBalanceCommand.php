<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ContabilidadSepararCapitalBalanceCommand extends Command
{
    protected $signature = 'contabilidad:separar-capital-balance
                            {--dry-run : Simula la operación sin modificar la base de datos}';

    protected $description = 'Separa el rubro Capital / Saldos Iniciales Bancarios (3.1%) de Resultado del ejercicio (3.2.1%) en el Balance General';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        // 1. Asegurar jerarquía correcta: cuentas 3.1.* cuyo padre apunta a raíz '3' deben colgar de '3.1'
        $cuenta31 = DB::table('cat_cuentas_contables')->where('codigo', '3.1')->first();
        $cuenta3  = DB::table('cat_cuentas_contables')->where('codigo', '3')->first();
        if ($cuenta31 && $cuenta3) {
            $huerfanas31 = DB::table('cat_cuentas_contables')
                ->where('codigo', 'like', '3.1.%')
                ->where('cuenta_padre_id', $cuenta3->id)
                ->count();

            if ($huerfanas31 > 0) {
                if ($dryRun) {
                    $this->info("[DRY-RUN] Se reubicará(n) {$huerfanas31} cuenta(s) 3.1.* bajo el nodo padre '3.1' (ID #{$cuenta31->id}).");
                } else {
                    DB::transaction(function () use ($cuenta31, $cuenta3) {
                        DB::table('cat_cuentas_contables')
                            ->where('codigo', 'like', '3.1.%')
                            ->where('cuenta_padre_id', $cuenta3->id)
                            ->update([
                                'cuenta_padre_id' => $cuenta31->id,
                                'updated_at'      => now(),
                            ]);
                    });
                    $this->info("✓ {$huerfanas31} cuenta(s) 3.1.* vinculadas correctamente al padre '3.1' (PATRIMONIO CONTRIBUIDO).");
                }
            }
        }

        // 2. Asegurar rubro 'Capital / Saldos Iniciales Bancarios' (3.1%) en balance_general_conceptos_cuentas
        $existente = DB::table('balance_general_conceptos_cuentas')
            ->whereNull('id_empresa')
            ->where('seccion', 'patrimonio')
            ->where(function ($q) {
                $q->where('cuenta_codigo_prefijo', '3.1%')
                  ->orWhere('cuenta_codigo_prefijo', '3.1.1%');
            })
            ->first();

        if ($existente) {
            if ((int) $existente->activo === 1) {
                $this->info("El rubro '{$existente->concepto}' ({$existente->cuenta_codigo_prefijo}) ya existe y está activo (ID #{$existente->id}).");
                return Command::SUCCESS;
            }

            if ($dryRun) {
                $this->info("[DRY-RUN] Se reactivaría el rubro ID #{$existente->id} ('{$existente->concepto}', {$existente->cuenta_codigo_prefijo}).");
                return Command::SUCCESS;
            }

            DB::transaction(function () use ($existente) {
                DB::table('balance_general_conceptos_cuentas')
                    ->where('id', $existente->id)
                    ->update([
                        'activo' => 1,
                        'updated_at' => now(),
                    ]);
            });

            $this->info("✓ Rubro '{$existente->concepto}' ({$existente->cuenta_codigo_prefijo}) reactivado correctamente.");
            return Command::SUCCESS;
        }

        $registro = [
            'id_empresa'            => null,
            'seccion'               => 'patrimonio',
            'concepto'              => 'Capital / Saldos Iniciales Bancarios',
            'cuenta_codigo_prefijo' => '3.1%',
            'cuenta_id'             => null,
            'columna'               => 2,
            'orden'                 => 35,
            'es_calculado'          => 0,
            'activo'                => 1,
            'created_at'            => now(),
            'updated_at'            => now(),
        ];

        if ($dryRun) {
            $this->info('[DRY-RUN] Se insertaría el rubro global en balance_general_conceptos_cuentas:');
            $this->table(
                ['Sección', 'Concepto', 'Prefijo', 'Orden'],
                [[$registro['seccion'], $registro['concepto'], $registro['cuenta_codigo_prefijo'], $registro['orden']]]
            );
            return Command::SUCCESS;
        }

        $nuevoId = DB::transaction(function () use ($registro) {
            return DB::table('balance_general_conceptos_cuentas')->insertGetId($registro);
        });

        $this->info("✓ Rubro 'Capital / Saldos Iniciales Bancarios' (3.1%) creado con ID #{$nuevoId}.");
        $this->line('  Ahora el Balance General separa los saldos iniciales de apertura (3.1%) del Resultado del ejercicio (3.2.1%).');

        return Command::SUCCESS;
    }
}
