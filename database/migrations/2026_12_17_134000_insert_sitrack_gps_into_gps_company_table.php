<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SITRACK_URL = 'https://externalappgw.mx.sitrack.com';
    private const SITRACK_IDENTIFIER = 'sitrack_gps';

    public function up(): void
    {
        $existing = DB::table('gps_company')
            ->where('identifier', self::SITRACK_IDENTIFIER)
            ->orWhere('url_conexion', 'like', '%sitrack.com%')
            ->orWhere('url', 'like', '%sitrack.com%')
            ->first();

        $accountFields = json_encode([
            ['field' => 'username', 'label' => 'Usuario API', 'type' => 'text'],
            ['field' => 'password', 'label' => 'Contraseña', 'type' => 'password'],
        ], JSON_UNESCAPED_UNICODE);

        if ($existing) {
            DB::table('gps_company')
                ->where('id', $existing->id)
                ->update([
                    'identifier'     => self::SITRACK_IDENTIFIER,
                    'url'            => $existing->url ?: self::SITRACK_URL,
                    'url_conexion'   => $existing->url_conexion ?: self::SITRACK_URL,
                    'account_fields' => $existing->account_fields ?: $accountFields,
                    'updated_at'     => now(),
                ]);

            return;
        }

        DB::table('gps_company')->insert([
            'nombre'         => 'Sitrack GPS',
            'identifier'     => self::SITRACK_IDENTIFIER,
            'icono'          => 'SITRACK.png',
            'url'            => self::SITRACK_URL,
            'url_conexion'   => self::SITRACK_URL,
            'telefono'       => null,
            'correo'         => 'integraciones.mx@sitrack.com',
            'contacto'       => 'Sitrack México',
            'account_fields' => $accountFields,
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('gps_company')
            ->where('identifier', self::SITRACK_IDENTIFIER)
            ->delete();
    }
};
