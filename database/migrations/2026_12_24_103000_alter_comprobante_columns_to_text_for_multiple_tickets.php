<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bitacora_viajes_operadores')) {
            if (Schema::hasColumn('bitacora_viajes_operadores', 'comprobante')) {
                DB::statement('ALTER TABLE bitacora_viajes_operadores MODIFY COLUMN comprobante TEXT NULL');
            }
            if (Schema::hasColumn('bitacora_viajes_operadores', 'comprobante_urea')) {
                DB::statement('ALTER TABLE bitacora_viajes_operadores MODIFY COLUMN comprobante_urea TEXT NULL');
            }
        }

        if (Schema::hasTable('gastos_operadores') && Schema::hasColumn('gastos_operadores', 'comprobante')) {
            DB::statement('ALTER TABLE gastos_operadores MODIFY COLUMN comprobante TEXT NULL');
        }
    }

    public function down(): void
    {
        // No se trunca a VARCHAR(255) en rollback para evitar pérdida de datos si ya existen múltiples tickets.
    }
};
