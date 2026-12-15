<?php

use App\Models\GpsCompany;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TELCEL_URL_V2 = 'https://apiv2.3dtracking.net';

    public function up(): void
    {
        if (!Schema::hasColumn('gps_company', 'identifier')) {
            Schema::table('gps_company', function (Blueprint $table) {
                $table->string('identifier', 50)->nullable()->index()->after('nombre');
            });
        }

        $companies = DB::table('gps_company')->get();

        foreach ($companies as $company) {
            $rawUrl = trim((string) ($company->url_conexion ?: $company->url ?: ''));
            $identifier = GpsCompany::resolveIdentifier(
                $company->identifier ?: $rawUrl,
                (int) $company->id
            );

            $updates = [];

            if ($identifier && empty($company->identifier)) {
                $updates['identifier'] = $identifier;
            }

            if ($identifier === GpsCompany::IDENTIFIER_TELCEL) {
                $updates['url'] = self::TELCEL_URL_V2;
                $updates['url_conexion'] = self::TELCEL_URL_V2;
            }

            if (!empty($updates)) {
                $updates['updated_at'] = now();
                DB::table('gps_company')
                    ->where('id', $company->id)
                    ->update($updates);
            }
        }

        $telcelExists = DB::table('gps_company')
            ->where('identifier', GpsCompany::IDENTIFIER_TELCEL)
            ->exists();

        if (!$telcelExists) {
            DB::table('gps_company')->insert([
                'nombre'         => 'Telcel GPS (Tecnologistik)',
                'identifier'     => GpsCompany::IDENTIFIER_TELCEL,
                'icono'          => 'TECNOLOGISTIK.png',
                'url'            => self::TELCEL_URL_V2,
                'url_conexion'   => self::TELCEL_URL_V2,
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
        if (Schema::hasColumn('gps_company', 'identifier')) {
            DB::table('gps_company')
                ->where('identifier', GpsCompany::IDENTIFIER_TELCEL)
                ->update([
                    'url'          => 'https://api.3dtracking.net/api/v1.0',
                    'url_conexion' => 'https://api.3dtracking.net/api/v1.0',
                    'updated_at'   => now(),
                ]);

            Schema::table('gps_company', function (Blueprint $table) {
                $table->dropIndex(['identifier']);
                $table->dropColumn('identifier');
            });
        }
    }
};
