<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const TELCEL_URL = 'https://api.3dtracking.net/api/v1.0';

    public function up(): void
    {
        $exists = DB::table('gps_company')
            ->where('url_conexion', 'like', '%3dtracking.net%')
            ->orWhere('url', 'like', '%3dtracking.net%')
            ->exists();

        if (!$exists) {
            DB::table('gps_company')->insert([
                'nombre'         => 'Telcel GPS (Tecnologistik)',
                'icono'          => "TECNOLOGISTIK.png",
                'url'            => self::TELCEL_URL,
                'url_conexion'   => self::TELCEL_URL,
                'telefono'       => '4442774140',
                'correo'         => null,
                'contacto'       => 'Tecnologistik / Telcel',
                'account_fields' => json_encode([
                    ['field' => 'username', 'label' => 'Usuario', 'type' => 'text'],
                    ['field' => 'password', 'label' => 'Contraseña', 'type' => 'password'],
                ], JSON_UNESCAPED_UNICODE),
                'created_at'     => now(),
                'updated_at'     => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('gps_company')
            ->where('url_conexion', self::TELCEL_URL)
            ->delete();
    }
};
