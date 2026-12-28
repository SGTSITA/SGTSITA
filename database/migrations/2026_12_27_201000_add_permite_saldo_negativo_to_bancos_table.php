<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('bancos') && !Schema::hasColumn('bancos', 'permite_saldo_negativo')) {
            Schema::table('bancos', function (Blueprint $table) {
                $table->boolean('permite_saldo_negativo')->default(false)->after('estado');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('bancos') && Schema::hasColumn('bancos', 'permite_saldo_negativo')) {
            Schema::table('bancos', function (Blueprint $table) {
                $table->dropColumn('permite_saldo_negativo');
            });
        }
    }
};
