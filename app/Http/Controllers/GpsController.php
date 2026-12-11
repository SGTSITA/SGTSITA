<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use App\Traits\GlobalGpsTrait as GlobalGps;
use App\Traits\SkyAngelGpsTrait as SkyAngel;
use App\Traits\JimiGpsTrait;
use App\Traits\LegoGpsTrait as LegoGps;
use App\Traits\CommonGpsTrait;
use App\Traits\GpsTrackerMXTrait;
use App\Traits\SISGPSTrait as SISGPSTrait;
use App\Traits\NaanixGPSTrait as NaanixGPSTrait;
use App\Models\Empresas;
use App\Models\GpsCompanyProveedor;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Termwind\Components\Dd;
use App\Services\GpsCredentialsService;
use App\Traits\BeyondGPSTrait;
use App\Traits\WialonGpsTrait;
use App\Services\UbicacionService;
use Illuminate\Support\Facades\Log;

class GpsController extends Controller
{
public function obtenerUbicacionByImei(Request $request, UbicacionService $ubicacionService)
{
    $inicioTotal = microtime(true);

    $items = $request->input('items', []);

    if (is_array($items) && count($items) > 0) {
        $result = $ubicacionService->obtenerUbicacionPorItems($items);

        $config = \App\Models\RastreoIntervals::where('task_name', 'rastreo_gps_interval')->first();

        // Inject configuration into result envelope
        $responseEnvelope = [
            'success' => true,
            'alerta_distancia' => $config ? (bool)$config->alerta_distancia : false,
            'metros_alerta' => $config ? (int)$config->metros_alerta : 50,
            'data' => $result
        ];

        Log::info('RASTREO TOTAL REQUEST ITEMS', [
            'items_recibidos' => count($items),
            'total_resultado' => count($result),
            'ms' => round((microtime(true) - $inicioTotal) * 1000, 2),
            'segundos' => round(microtime(true) - $inicioTotal, 2),
        ]);

        return response()->json($responseEnvelope);
    }

    $imeis = $request->input('imeis', []);

    if (!empty($imeis)) {
        $result = $ubicacionService->obtenerUbicacionByImei($imeis);

        Log::info('RASTREO TOTAL REQUEST IMEIS LEGACY', [
            'imeis_recibidos' => is_countable($imeis) ? count($imeis) : 0,
            'total_resultado' => is_countable($result) ? count($result) : 0,
            'ms' => round((microtime(true) - $inicioTotal) * 1000, 2),
            'segundos' => round(microtime(true) - $inicioTotal, 2),
        ]);

        return response()->json($result);
    }

    return response()->json([
        'success' => false,
        'message' => 'No se recibieron items ni imeis para consultar ubicación.',
        'debug' => [
            'request' => $request->all(),
        ],
    ], 422);
}


    public function getLocationSkyAngel()
    {
        //Sustituir por valores de BD cuando se tenga la implementacion
        $username = config('services.SkyAngelGps.username');
        $password = config('services.SkyAngelGps.password');

        $accessToken = SkyAngel::getAccessToken($username, $password);
        $location = SkyAngel::getLocation($accessToken);

        return $location;
    }

    public function tokenJimi()
    {
        return $this->getGpsAccessToken(0, []);
    }

    public function detalleDispositivo($imei)
    {
        $data = $this->callGpsApi('jimi.track.device.detail', [
            'imei' => $imei
        ]);

        return response()->json($data);
    }

    // pruebas de sis gps / Naanix
    public function loginSisGps(Request $request)
    {
        $user = $request->input('user', config('services.GPS_SIS_URL.client_id', 937184269));
        $pass = $request->input('pass');

        // Intentar primero con el nuevo servicio Naanix
        $isValid = NaanixGPSTrait::sisValidarCredenciales($user, $pass);

        if (!$isValid->success && !empty($pass)) {
            // Fallback opcional a SOAP heredado
            $isValid = SISGPSTrait::sisValidarCredenciales($user, $pass);
        }

        return response()->json([
            'success' => $isValid
        ]);
    }

    public function getlocationSIS(Request $request, $deviceid)
    {
        $user = $request->input('user', config('services.GPS_SIS_URL.client_id', 937184269));
        $pass = $request->input('pass');

        // Intentar primero con Naanix REST
        $location = NaanixGPSTrait::sisGetLastPosition($user, $pass, $deviceid);

        if (!$location->success && !empty($pass)) {
            // Fallback a SOAP heredado
            $location = SISGPSTrait::sisGetLastPosition($user, $pass, $deviceid);
        }

        return response()->json([
            'location' => $location
        ]);
    }




    public function buscartipoProveedor($num_Contenendor, $idKey, $imei)
    {
        //TP-001|865468051839242|5|https://open.iopgps.com
        $datosAll = null;

        $existeContenedor = DB::table('docum_cotizacion')->where('docum_cotizacion.num_contenedor', '=', $num_Contenendor)->exists();
        $Equipo = "";
        $TipoEquipo = "";
        $placas = "";
        $tipo_camion_rev = "";
        $tipoConfig = 1;
        $id_equipoUnic = null;
        if ($existeContenedor) {


            $asignaciones = DB::table('asignaciones')
            ->join('docum_cotizacion', 'docum_cotizacion.id', '=', 'asignaciones.id_contenedor')
            ->join('equipos', 'equipos.id', '=', 'asignaciones.id_camion')
            ->join('gps_company', 'gps_company.id', '=', 'equipos.gps_company_id')
            ->leftjoin('equipos as eq_chasis', 'eq_chasis.id', '=', 'asignaciones.id_chasis')

            ->select(
                'docum_cotizacion.id as id_contenedor',
                'docum_cotizacion.id_cotizacion as id_cotizacion_doc',
                'asignaciones.id',
                'asignaciones.id_camion',
                'asignaciones.id_chasis',
                'docum_cotizacion.num_contenedor',
                'asignaciones.fecha_inicio',
                'asignaciones.fecha_fin',
                'asignaciones.tipo_contrato as tipo_viaje_contratado',
                'equipos.imei',
                'equipos.id_equipo',
                'equipos.marca',
                'equipos.modelo',
                'equipos.placas',
                'equipos.usar_config_global',
                DB::raw("COALESCE(NULLIF(gps_company.identifier, ''), gps_company.url_conexion) as tipoGps"),
                'gps_company.id as gps_company_id',
                'eq_chasis.imei as imei_chasis',
                'eq_chasis.id_equipo as id_equipo_chasis',
                'eq_chasis.placas as placas_chasis',
                'eq_chasis.usar_config_global as usar_config_global_chasis',
                'eq_chasis.gps_company_id as gps_company_id_chasis',
                DB::raw("CASE WHEN asignaciones.id_proveedor IS NULL THEN asignaciones.id_operador ELSE asignaciones.id_proveedor END as beneficiario_id"),
                DB::raw("CASE WHEN asignaciones.id_proveedor IS NULL THEN 'Propio' ELSE 'Subcontratado' END as tipo_contrato")
            );

            $beneficiarios = DB::table(function ($query) {
                $query->select('id', 'nombre', 'telefono', DB::raw("'buscarEmpresaRFC' as RFC"), DB::raw("'Propio' as tipo_contrato"), 'id_empresa')
                    ->from('operadores')
                    ->union(
                        DB::table('proveedores')
                            ->select('id', 'nombre', 'telefono', 'RFC', DB::raw("'Subcontratado' as tipo_contrato"), 'id_empresa')
                    );
            }, 'beneficiarios');


            $datosAll = DB::table('cotizaciones')
            ->select(
                'cotizaciones.id as id_cotizacion',
                'asig.id as id_asignacion',
                'clients.nombre as cliente',
                'cotizaciones.origen',
                'cotizaciones.destino',
                'asig.num_contenedor as contenedor',
                'cotizaciones.estatus',
                'asig.tipo_viaje_contratado',
                'asig.id_camion',
                'asig.id_chasis',
                'asig.imei',
                'asig.id_equipo',
                'asig.placas',
                'asig.usar_config_global',
                'asig.id_contenedor',
                'asig.tipo_contrato',
                'asig.fecha_inicio',
                'asig.fecha_fin',
                'asig.tipoGps',
                'asig.imei_chasis',
                'asig.id_equipo_chasis',
                'asig.placas_chasis',
                'asig.usar_config_global_chasis',
                'asig.gps_company_id',
                'asig.gps_company_id_chasis',
                'cotizaciones.id_empresa',
                'beneficiarios.RFC'
            )
            ->join('clients', 'cotizaciones.id_cliente', '=', 'clients.id')

            ->joinSub($asignaciones, 'asig', function ($join) {
                $join->on('asig.id_cotizacion_doc', '=', 'cotizaciones.id');
            })

            ->joinSub($beneficiarios, 'beneficiarios', function ($join) {
                $join->on('asig.beneficiario_id', '=', 'beneficiarios.id')
                    ->on('asig.tipo_contrato', '=', 'beneficiarios.tipo_contrato');
            })
            ->whereNotNull('asig.imei') ->where('cotizaciones.estatus', '=', 'Aprobada')
            ->where('asig.num_contenedor', '=', $num_Contenendor)
            ->first();




            //

        } else {

            $datosAll = DB::table('equipos')
            ->join('gps_company', 'gps_company.id', '=', 'equipos.gps_company_id')
            ->join('empresas', 'empresas.id', '=', 'equipos.id_empresa')
            ->leftjoin('user_proveedores', 'user_proveedores.user_id', '=', 'equipos.user_id')
            ->leftjoin('proveedores', 'proveedores.id', '=', 'user_proveedores.proveedor_id')

              ->select(
                  'equipos.id as id_camion',
                  'equipos.imei',
                  'equipos.id_equipo',
                  'equipos.placas',
                  DB::raw("COALESCE(NULLIF(gps_company.identifier, ''), gps_company.url_conexion) as tipoGps"),
                  'equipos.id_empresa',
                  DB::raw("
                    COALESCE(proveedores.rfc,empresas.rfc )
                    as RFC
                "),
                  DB::raw("
                    CASE
                        WHEN proveedores.rfc IS NOT NULL AND proveedores.rfc <> ''
                        THEN 'camion_proveedor'
                        ELSE 'camion_propio'
                    END as tipo_camion_rev
                "),
                  'gps_company.id as gps_company_id',
                  DB::raw("'Propio' as tipo_viaje_contratado"),
                  'equipos.usar_config_global',
                  'equipos.id_equipo as id_equipo_chasis',
                  'equipos.usar_config_global as usar_config_global_chasis',
                  'equipos.placas as placas_chasis',
                  'equipos.id as id_chasis',
                  'gps_company.id as gps_company_id_chasis'
              )
            ->where('equipos.id', '=', $idKey)->first();

            $tipo_camion_rev = $datosAll?->tipo_camion_rev;
        }



        if ($datosAll) {
            $RFCContenedor = $datosAll?->RFC;
            //  $Equipo = $datosAll?->id_equipo;
            $empresaIdRastreo = $datosAll?->id_empresa;

            $tipoviaje =  $datosAll?->tipo_viaje_contratado;
            // $placas =  $datosAll?->placas;

            if ($imei === $datosAll?->imei) {
                //corresponde al equipo del contendor
                $Equipo = $datosAll?->id_equipo;
                $placas = $datosAll?->placas;
                $TipoEquipo = 'Camion';
                $tipoConfig = $datosAll?->usar_config_global;
                $id_equipoUnic = $datosAll?->id_camion;
                $gps_company_id = $datosAll?->gps_company_id;
            } elseif ($imei === $datosAll?->imei_chasis) {
                //corresponde al equipo del chasis
                $Equipo = $datosAll?->id_equipo_chasis;
                $TipoEquipo = 'Chasis';
                $placas = $datosAll?->placas_chasis;
                $tipoConfig = $datosAll?->usar_config_global_chasis;
                $id_equipoUnic = $datosAll?->id_chasis;
                $gps_company_id = $datosAll?->gps_company_id_chasis;


            }

            if ($RFCContenedor === 'buscarEmpresaRFC') {
                //buscamos el rfc de la empresa pues no tiene asignado un proveedor....
                // $empresas = Empresas::where('id', '=', auth()->user()->Empresa->id)->orderBy('created_at', 'desc')->first();

                $cotizaciones = DB::table('cotizaciones')->join(
                    'docum_cotizacion',
                    'docum_cotizacion.id_cotizacion',
                    '=',
                    'cotizaciones.id'
                )->join('proveedores', 'proveedores.id', '=', 'cotizaciones.id_proveedor')
                ->where(
                    'docum_cotizacion.num_contenedor',
                    '=',
                    $num_Contenendor
                )->first();



                // dd($empresas);
                $RFCContenedor =   $cotizaciones->rfc; //minusculas
                //dd($RFCContenedor);
            }
            // dd($datosAll, $cotizaciones);

            return   $RFCContenedor . '|'. $Equipo . '|'.  $empresaIdRastreo .'|'. $TipoEquipo.'|'. $gps_company_id.'|'.$tipoviaje.'|'.$placas.'|'.$tipo_camion_rev.'|'.$tipoConfig.'|'.$id_equipoUnic;


        }

    }
}
