<?php

namespace App\Services;

use App\Models\GpsCompanyProveedor;
use App\Models\Equipo;
use Illuminate\Support\Facades\Crypt;

class GpsCredentialsService
{
    public static function getByProveedor(
        ?string $proveedorRFC,
        ?int $gpsCompanyId,
        ?string $tipo_viaje_contrato,
        ?string $tipo_camion_rev,
        ?int $tipoConfig,
        ?string $Equipo,
        ?int $id_equipoUnic
    ): array {
        if (empty($gpsCompanyId)) {
            return [
                'success' => false,
                'message' => 'El equipo no tiene proveedor GPS (gps_company_id) asignado.',
            ];
        }

        $proveedorRFC = (string) ($proveedorRFC ?? '');
        $tipo_viaje_contrato = (string) ($tipo_viaje_contrato ?? '');
        $tipo_camion_rev = (string) ($tipo_camion_rev ?? '');
        $tipoConfig = (int) ($tipoConfig ?? 0);
        $Equipo = (string) ($Equipo ?? '');
        $id_equipoUnic = (int) ($id_equipoUnic ?? 0);
        $cuentaA = 0;
        $config = [];
        $desencript = true;
        if ($tipo_viaje_contrato == 'Propio' && $tipo_camion_rev != 'camion_proveedor') {
            //buscar en la config anterior por empresa para global y camiones propios nada mas, si el sistema se renta a otro proveedor o cliente y seran empresas propias verificar esto dinamico
            $key = config('services.globalGps.appkey');
            $apiid = config('services.globalGps.appid');

            $config =  [
             'success' => true,
             'message' => 'Credenciales obtenidas propias',
             'credentials' => ['key' => $key, 'apiid' => $apiid ]
        ];



            $desencript = false;


        } else {
            $config = GpsCompanyProveedor::with('proveedor', 'empresa', 'gpsCompany')
                  ->whereHas('proveedor', function ($q) use ($proveedorRFC) {
                      $q->where('RFC', $proveedorRFC);
                  })->where('id_gps_company', $gpsCompanyId)
                  ->first();
           //   dd($tipoConfig, $Equipo);
            if ($tipoConfig == 0 && $Equipo) {
                //   dd('entra');
                $equipo =  Equipo::find($id_equipoUnic);

                $config = (object)[
                    'account_info' => $equipo->credenciales_gps
                ];
                $desencript = false;

                $raw = json_decode(
                    Crypt::decryptString($equipo->credenciales_gps),
                    true
                );

                $config =  $raw ;

            }
        }






        if (!$config) {
            return [
                'success' => false,
                'message' => 'No existe configuración GPS para el proveedor',
                'credentials' => []
            ];
        }


        return [
            'success' => true,
            'message' => 'Credenciales obtenidas',
           'credentials' => $desencript
    ? self::normalize($config->account_info)
    : $config,
        ];
    }


    private static function normalize(string $encrypted): array
    {
        $raw = json_decode(
            Crypt::decryptString($encrypted),
            true
        );


        $desen =  collect($raw)
             ->pluck('valor', 'field')
             ->toArray();

        if (!$desen) {
            $desen = is_array($raw) ? $raw : [];
        }
        return $desen;
    }
}
