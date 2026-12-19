<?php

namespace App\Http\Controllers;

use App\Models\GpsCompany;
use App\Models\User;
use App\Models\GpsCompanyProveedor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use App\Models\ServicioGps;
use App\Traits\JimiGpsTrait;
use App\Traits\LegoGpsTrait;
use App\Traits\CommonGpsTrait;
use App\Traits\GpsTrackerMXTrait;
use App\Traits\BeyondGPSTrait;
use App\Traits\WialonGpsTrait;
use App\Traits\GlobalGpsTrait;
use App\Traits\SISGPSTrait;
use App\Traits\NaanixGPSTrait;
use App\Traits\TelcelGpsTrait;
use App\Traits\SitrackGpsTrait;
use App\Traits\SkyAngelGpsTrait as SkyAngel;
use App\Models\Equipo;
use App\Models\Proveedor;
use Illuminate\Support\Facades\Log;

class GpsCompanyController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $user = auth()->user();
            if (
                !$user
                || (
                    (int) $user->es_admin !== 1
                    && !$user->can('equipos-list')
                    && !$user->can('mep-config-equipos-gps')
                )
            ) {
                abort(403, 'No autorizado para gestionar proveedores GPS.');
            }

            return $next($request);
        });
    }

    public function index()
    {
        return view('gps.index');
    }

    public function setupGps()
    {
        // $empresaId = auth()->user()->id_empresa;
        // $gpsCompanies = GpsCompany::with(['serviciosGps' => function ($q) use ($empresaId) {
        //     $q->where('id_empresa', $empresaId);
        // }])->get();

        // $companies = $gpsCompanies->map(function ($g) {
        //     $g->estado = $g->serviciosGps->isNotEmpty() ? 'Activo' : 'No contratado';
        //     return $g;
        // });
        $user =  User::find(auth()->user()->id);
        $empresaId   = auth()->user()->id_empresa;
        $proveedorId =   $user ->proveedores()
            ->value('proveedor_id');

        $gpsCompanies = GpsCompany::with([
    'empresas' => function ($q) use ($empresaId, $proveedorId) {
        $q->when($empresaId != 0, function ($query) use ($empresaId) {
            return $query->where('id_empresa', $empresaId);
        })
          ->where('id_proveedor', $proveedorId)
          ->where('estado', 1);
    }
])->get();

        $companies = $gpsCompanies->map(function ($g) {
            $g->estado = $g->empresas->isNotEmpty()
                ? 'Activo'
                : 'No contratado';


            $g->configuracion = $g->empresas->first();

            return $g;
        });
        return view('gps.setup', ["companies" => $companies]);
    }

    //Obtiene la configuración GPS-Proveedor, verificar con los usuarios nuevos con proveedor asignado
    public function getConfig(Request $r)
    {
        // $empresaId = auth()->user()->id_empresa;

        // $gpsConfig = GpsCompany::leftJoin('servicio_gps_empresa as ge', 'gps_company.id', "=", 'ge.id_gps_company')
        //                         ->where('gps_company.id', $r->gps)
        //                         ->get();

        // $cuenta = $gpsConfig->where('id_empresa', $empresaId);
        // $account = (sizeof($cuenta) > 0) ? json_decode(Crypt::decryptString($gpsConfig[0]->account_info)) : [];
        $user =  User::find(auth()->user()->id);

        $empresaId   = auth()->user()->id_empresa;
        $proveedorId = $user->proveedores()
            ->value('proveedor_id');


        $gpsCompany = GpsCompany::findOrFail($r->gps);


        $config = GpsCompanyProveedor::when($empresaId != 0, function ($q) use ($empresaId) {
            return $q->where('id_empresa', $empresaId);
        })
             ->where('id_proveedor', $proveedorId)
             ->where('id_gps_company', $r->gps)
             ->first();


        //DD($config);

        $account = $config
            ? json_decode(
                Crypt::decryptString($config->account_info),
                true
            )
            : [];

        return response()->json([
            'data'    => $gpsCompany,
            'account' => $account,
            'estado'  => $config?->estado ?? 0
        ]);

        return response()->json(["data" => $gpsConfig,"account" => ($account)]);
    }

    public function setConfig(Request $r)
    {

        /*
            - Primero validaremos las credenciales del GPS Seleccionado.
            - Si la conexion al servicio Falla con las credenciales proporcionadas no se Guardaran cambios
        */
        $empresaId = auth()->user()->id_empresa;
        $user =  User::find(auth()->user()->id);

        $proveedorIds = $user->proveedores()
    ->pluck('proveedor_id');


        $credenciales = collect($r->account)
            ->pluck('valor', 'field')
            ->toArray();

        /* ================= VALIDACIÓN ================= */
        $mensajeError = null;
        $resp = null;
        $gpsCompany = GpsCompany::find((int) $r->gps);
        $gpsIdentifier = $gpsCompany?->resolved_identifier
            ?? GpsCompany::resolveIdentifier(null, (int) $r->gps);
        switch ($gpsIdentifier) {
            case GpsCompany::IDENTIFIER_GLOBAL: //Global GPS ok refactor
                try {
                    $token = GlobalGpsTrait::getAccessToken(
                        $credenciales['appkey'] ?? null,
                        $credenciales['account'] ?? null, true
                    );
                } catch (\Throwable $eGlobal) {
                    $token = false;
                    $mensajeError = $eGlobal->getMessage();
                }
                break;

            case GpsCompany::IDENTIFIER_JIMI: //Jimi GPS refactor ok


                $token = JimiGpsTrait::getGpsAccessToken(
                                       $credenciales,true
                );
                break;

            case GpsCompany::IDENTIFIER_LEGO: //Lego GPS refactor ok
                $response = LegoGpsTrait::getLocation($credenciales,true);

                $token = $response->success;
                $resp = $response;
                 break;


            case GpsCompany::IDENTIFIER_TRACKER_MX: //Tracker GPS MX refactor ok
                $token = GpsTrackerMXTrait::getGpsAccessToken(
                                      $credenciales, true
                );
                break;

            case GpsCompany::IDENTIFIER_BEYOND: // Beyond GPS tajiro refactor ok

                $response = BeyondGPSTrait::getLocation(
                    $credenciales['user'] ?? null,
                    $credenciales['password'] ?? null,
                    $credenciales['endpoint'] ?? null, true
                );
                $resp = $response;
                if (!$response->success) {
                    return response()->json([
                        'success' => false,
                        'message' => $response->message ?? 'Error en conexión'
                    ]);
                }

                $data = $response->data;

                if (!($data['success'] ?? false)) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Proveedor GPS respondió sin éxito'
                    ]);
                }


                if (empty($data['events'])) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Sin eventos / sin datos de ubicación'
                    ]);
                }


                $token = true;


                break;

            case GpsCompany::IDENTIFIER_WIALON: // Wialon GPS refactor ok
                $responseWialon =   WialonGpsTrait::getloginLocation(
                    $credenciales['token'] ?? null,
                    $credenciales['SID'] ?? null, true
                );
                $resp = $responseWialon;
                if (
                    !$responseWialon->success ||
                    !is_array($responseWialon->data) ||
                    count($responseWialon->data) === 0
                ) {
                    $mensajeError = "Error al validar las credenciales con Wialon GPS";
                    $token = null;
                    break;
                }

                $token = true;
                break;

            case GpsCompany::IDENTIFIER_SIS_NAANIX: // SIS GPS / Naanix refactor
                $accountVal = !empty($credenciales['appkey'])
                    ? $credenciales['appkey']
                    : ($credenciales['account'] ?? ($credenciales['client_id'] ?? config('services.GPS_SIS_URL.client_id', 937184269)));
                $response = NaanixGPSTrait::sisValidarCredenciales($accountVal);

                if (!$response->success) {
                    // Fallback a SOAP legacy si estuviera configurado
                    try {
                        $response = SISGPSTrait::sisValidarCredenciales(
                            $credenciales['account'] ?? '',
                            $credenciales['key'] ?? ($credenciales['appkey'] ?? '')
                        );
                    } catch (\Throwable $eSoap) {
                        // Mantener el error de Naanix si falla SOAP
                    }
                }

                $resp = $response;
                if ($response->success) {
                    $token = is_array($response->data)
                        ? ($response->data['token'] ?? true)
                        : (is_object($response->data) ? ($response->data->token ?? true) : true);
                } else {
                    throw new \Exception($response->message);
                }
                break;


            case GpsCompany::IDENTIFIER_SKYANGEL: //SkyAngel GPS refactor ok


                $username =    $credenciales['email'] ?? null;
                $password = $credenciales['password'] ?? null;

                // $username = $credenciales['email'] ?? null;
                // $password = $credenciales['password'] ?? null;

                // dd($username, $password);
                $accessToken = SkyAngel::getAccessToken($username, $password, true);
                $ubicacion = SkyAngel::getLocation($accessToken);
             //   $ubicacionApiResponse = $ubicacion->data;
                $token = $accessToken;
                $resp =   $ubicacion;



                break;

            case GpsCompany::IDENTIFIER_TELCEL: // Telcel GPS / Tecnologistik (3dtracking)
                $username = $credenciales['username'] ?? ($credenciales['user'] ?? ($credenciales['email'] ?? null));
                $password = $credenciales['password'] ?? null;

                $responseTelcel = TelcelGpsTrait::validarCredenciales($username, $password);
                $resp = $responseTelcel;
                $token = $responseTelcel->success
                    ? ($responseTelcel->data['SessionId'] ?? true)
                    : false;
                if (!$responseTelcel->success) {
                    $mensajeError = $responseTelcel->message;
                }
                break;

            case GpsCompany::IDENTIFIER_SITRACK: // Sitrack GPS (API v2 Polling)
                $username = $credenciales['username'] ?? ($credenciales['user'] ?? ($credenciales['email'] ?? null));
                $password = $credenciales['password'] ?? null;

                $responseSitrack = SitrackGpsTrait::validarCredenciales($username, $password);
                $resp = $responseSitrack;
                $token = $responseSitrack->success
                    ? ($responseSitrack->data['sessionId'] ?? true)
                    : false;
                if (!$responseSitrack->success) {
                    $mensajeError = $responseSitrack->message;
                }
                break;

            default:
                $token = false;
        }



         if (!$token) {
             $detalles = $mensajeError ? ' ' . $mensajeError : '';
             if (isset($resp) && is_object($resp) && !empty($resp->message)) {
                 $detalles = ' Detalle: ' . $resp->message;
             }
             return response()->json([
                 "Titulo"   => "Error de validación",
                 "Mensaje"  => "No se pudo validar el acceso al proveedor GPS." . $detalles,
                 "TMensaje" => "warning",
                 "resp"    => $token,
                 "r" => $resp
             ]);
         }

        foreach ($proveedorIds as $proveedorId) {
            $prov = Proveedor::find($proveedorId);
            if (!$prov) {
                continue;
            }

            $empresaIdProv = $prov->empresa()->value('id')
                ?? ($prov->id_empresa ?: ($empresaId ?: 0));

            GpsCompanyProveedor::updateOrCreate(
                [
                    'id_empresa'     => $empresaIdProv,
                    'id_proveedor'   => $proveedorId,
                    'id_gps_company' => $r->gps,
                ],
                [
                    'account_info' => Crypt::encryptString(
                        json_encode($r->account)
                    ),
                    'estado' => 1
                ]
            );
        }
        // $config = GpsCompanyProveedor::updateOrCreate(
        //     [
        //         'id_empresa'     => $empresaId,
        //         'id_proveedor'   => $proveedorId,
        //         'id_gps_company' => $r->gps,
        //     ],
        //     [
        //         'account_info' => Crypt::encryptString(
        //             json_encode($r->account)
        //         ),
        //         'estado' => 1
        //     ]
        // );
        // dd($config);

        return response()->json([
            "Titulo"   => "Correcto",
            "Mensaje"  => "Se guardó la configuración del servicio GPS",
            "TMensaje" => "success",
            "token"    => $token,
             "r" => $resp
        ]);
    }

    public function data()
    {
        $user =  User::find(auth()->user()->id);
        $empresaId = auth()->user()->id_empresa;
        $proveedorId = $user->proveedores()
            ->value('proveedor_id');

        return GpsCompany::withTrashed()
            ->with([
                'empresas' => function ($q) use ($empresaId, $proveedorId) {
                    $q->when($empresaId != 0, function ($q) use ($empresaId) {
                        $q->where('id_empresa', $empresaId);
                    })
                      ->where('id_proveedor', $proveedorId);
                }
            ])
            ->get()
            ->map(function ($gps) {
                $config = $gps->empresas->first();

                return [
                    'id'           => $gps->id,
                    'nombre'       => $gps->nombre,
                    'url'          => $gps->url,
                    'url_conexion' => $gps->url_conexion,
                    'telefono'     => $gps->telefono,
                    'correo'       => $gps->correo,
                    'contacto'     => $gps->contacto,
                    'icono'        => $gps->icono,
                    'estado'       => $config ? ($config->estado ? 'Activo' : 'Inactivo') : 'No configurado',
                    'config_id'    => $config?->id,
                    'deleted_at'   => $gps->deleted_at,
                ];
            });
    }


    public function store(Request $request)
    {
        $request->validate([
            'nombre'       => 'required|string|max:255',
            'url'          => 'required|string|max:255',
            'url_conexion' => 'nullable|string|max:255',
            'telefono'     => 'nullable|string|max:50',
            'correo'       => 'nullable|email|max:255',
            'contacto'     => 'nullable|string|max:255',
            'icono'        => 'nullable|image|mimes:png,jpg,jpeg,webp,gif,svg|max:2048',
        ]);

        $data = $request->only(['nombre', 'url', 'url_conexion', 'telefono', 'correo', 'contacto']);

        if ($request->hasFile('icono')) {
            $data['icono'] = $this->guardarIconoProveedor($request->file('icono'), $data['nombre']);
        }

        $company = GpsCompany::create($data);

        return response()->json(['success' => true, 'data' => $company]);
    }

    public function update(Request $request, $id)
    {
        $company = GpsCompany::findOrFail($id);

        $request->validate([
            'nombre'       => 'required|string|max:255',
            'url'          => 'required|string|max:255',
            'url_conexion' => 'nullable|string|max:255',
            'telefono'     => 'nullable|string|max:50',
            'correo'       => 'nullable|email|max:255',
            'contacto'     => 'nullable|string|max:255',
            'icono'        => 'nullable|image|mimes:png,jpg,jpeg,webp,gif,svg|max:2048',
        ]);

        // Descarta campos que no deben actualizarse ni pisar el icono si no se subió archivo nuevo
        $data = $request->only(['nombre', 'url', 'url_conexion', 'telefono', 'correo', 'contacto']);

        if ($request->hasFile('icono')) {
            $data['icono'] = $this->guardarIconoProveedor($request->file('icono'), $data['nombre']);
        }

        $company->update($data);

        return response()->json(['success' => true, 'data' => $company]);
    }

    private function guardarIconoProveedor(\Illuminate\Http\UploadedFile $file, string $nombre): string
    {
        $destino = public_path('assets/icons');
        if (!is_dir($destino)) {
            mkdir($destino, 0755, true);
        }

        $extension = strtolower($file->getClientOriginalExtension() ?: 'png');
        $slug = \Illuminate\Support\Str::slug($nombre) ?: 'gps-provider';
        $filename = $slug . '-' . time() . '.' . $extension;

        $file->move($destino, $filename);

        return $filename;
    }


    public function destroy($id)
    {
        $company = GpsCompany::findOrFail($id);
        $company->delete();
        return response()->json(['success' => true]);
    }

    public function restore($id)
    {
        $company = GpsCompany::withTrashed()->findOrFail($id);
        $company->restore();

        return response()->json(['success' => true]);
    }

   /*  public function testGpsApi()
    {

        $toTest = 'JimiGps';

        $empresaId = auth()->user()->id_empresa;

        switch ($toTest) {
            case 'LegoGPS':
                $credenciales = CommonGpsTrait::getAuthenticationCredentials('AECC890930E41', 3);
                $data = ($credenciales['success']) ? LegoGpsTrait::getLocation($credenciales['accessAccount']) : [];
                break;
            case 'JimiGps':
                //Datos de dispositivo por IMEI
                $adicionales['imeis'] = '356153592336785'; //869066061506169 y  356153592336785
                $credenciales = JimiGpsTrait::getAuthenticationCredentials('XAXA890930E41');

                $data = JimiGpsTrait::callGpsApi('jimi.device.location.get', $credenciales['accessAccount'], $adicionales);
                break;
            case 'TrackerGps':
                $credenciales = CommonGpsTrait::getAuthenticationCredentials('AECC890930E41', 4);
                $data = GpsTrackerMXTrait::getMutiDevicePosition($credenciales['accessAccount']);
                break;
            case 'BeyondGps':
                $credenciales = CommonGpsTrait::getAuthenticationCredentials('AECC890930E41', 5);
                $data = BeyondGPSTrait::getLocation($credenciales['accessAccount']['user'], $credenciales['accessAccount']['password'], $credenciales['accessAccount']['endpoint']);
                break;
            case 'WialonGps':
                $credenciales = CommonGpsTrait::getAuthenticationCredentials('AECC890930E41', 6);
                //    return $credenciales;
                $data = WialonGpsTrait::getLocation($credenciales['accessAccount']['token'], $credenciales['accessAccount']['SID']);
                break;
            default:
                $data = "Bad GPS Config";
        }

        return $data;
    } */
    public function setConfigEquipo(Request $r)
    {
        try {
            $equipo = Equipo::findOrFail($r->equipo_id);

            if ($r->tipo_config === 'sistema') {
                $equipo->update([
                    'gps_company_id'     => $r->gps_company_id,
                    'usar_config_global' => 1,
                    'credenciales_gps'   => null,
                ]);

                return response()->json([
                    'success' => true,
                    'message' => 'Configuración de Sistema guardada correctamente'
                ]);
            }

            $credenciales = collect($r->cuentaConfig)
                ->pluck('valor', 'field')
                ->toArray();


            //  dd($credenciales, $r->cuentaConfig);

            $mensajeError = null;
            $resp = null;
            $token = null;

            $gpsCompanyEquipo = GpsCompany::find((int) $r->gps_company_id);
            $gpsIdentifierEquipo = $gpsCompanyEquipo?->resolved_identifier
                ?? GpsCompany::resolveIdentifier(null, (int) $r->gps_company_id);

            /* ================= VALIDACIÓN ================= */
            switch ($gpsIdentifierEquipo) {
                case GpsCompany::IDENTIFIER_GLOBAL: // Global GPS refactor ok
                    $token = GlobalGpsTrait::getAccessToken(
                        $credenciales['appkey'] ?? null,
                        $credenciales['account'] ?? null, true
                    );
                    $resp = $token;
                    break;

                case GpsCompany::IDENTIFIER_JIMI: // Jimi GPS refactor ok
                    $token = JimiGpsTrait::getGpsAccessToken(

                        $credenciales, true
                    );
                    $resp = $token;
                    break;

                case GpsCompany::IDENTIFIER_LEGO: // Lego GPS refactor ok
                    $response = LegoGpsTrait::getLocation($credenciales, true);

                     $resp = $response;
                    $token = $response->success;
                    break;

                case GpsCompany::IDENTIFIER_TRACKER_MX: // Tracker GPS MX refactor ok
                    $token = GpsTrackerMXTrait::getGpsAccessToken(

                        $credenciales, true
                    );
                    $resp = $token;
                    break;


                case GpsCompany::IDENTIFIER_BEYOND: // Beyond GPS tajiro refactor ok

                    $response = BeyondGPSTrait::getLocation(
                        $credenciales['user'] ?? null,
                        $credenciales['password'] ?? null,
                        $credenciales['endpoint'] ?? null, true
                    );

                    $resp = $response;

                    if (!$response->success) {
                        return response()->json([
                            'success' => false,
                            'message' => $response->message ?? 'Error en conexión'
                        ]);
                    }

                    $data = $response->data;

                    if (!($data['success'] ?? false)) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Proveedor GPS respondió sin éxito'
                        ]);
                    }

                    if (empty($data['events'])) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Sin eventos / sin datos de ubicación'
                        ]);
                    }

                    $token = true;
                    break;

                case GpsCompany::IDENTIFIER_WIALON: // Wialon GPS refactor ok

                    $responseWialon = WialonGpsTrait::getloginLocation(
                        $credenciales['token'] ?? null,
                        $credenciales['SID'] ?? null, true
                    );

                    $resp = $responseWialon;

                    if (
                        !$responseWialon->success ||
                        !is_array($responseWialon->data) ||
                        count($responseWialon->data) === 0
                    ) {
                        return response()->json([
                            'success' => false,
                            'message' => 'Error al validar credenciales con Wialon'
                        ]);
                    }

                    $token = true;
                    break;


                case GpsCompany::IDENTIFIER_SIS_NAANIX: // SIS GPS / Naanix refactor
                    $accountVal = !empty($credenciales['appkey'])
                        ? $credenciales['appkey']
                        : ($credenciales['account'] ?? ($credenciales['client_id'] ?? config('services.GPS_SIS_URL.client_id', 937184269)));
                    $data = NaanixGPSTrait::sisValidarCredenciales($accountVal);

                    if (!$data->success) {
                        try {
                            $data = SISGPSTrait::sisValidarCredenciales(
                                $credenciales['account'] ?? '',
                                $credenciales['appkey'] ?? ''
                            );
                        } catch (\Throwable $eSoap) {
                            // Mantener respuesta de Naanix
                        }
                    }

                    $resp = $data;
                    $token = $data->success;
                    break;

                case GpsCompany::IDENTIFIER_SKYANGEL: //SkyAngel GPS refactor ok


                    $username =    $credenciales['email'] ?? null;
                    $password = $credenciales['password'] ?? null;

                    // $username = $credenciales['email'] ?? null;
                    // $password = $credenciales['password'] ?? null;

                    //  dd($username, $password);
                    $accessToken = SkyAngel::getAccessToken($username, $password, true);
                    $ubicacion = SkyAngel::getLocation($accessToken);
                    $ubicacionApiResponse = $ubicacion->data;
                    $token = $accessToken;
                    $resp =   $ubicacion;



                    break;

                case GpsCompany::IDENTIFIER_TELCEL: // Telcel GPS / Tecnologistik (3dtracking)
                    $username = $credenciales['username'] ?? ($credenciales['user'] ?? ($credenciales['email'] ?? null));
                    $password = $credenciales['password'] ?? null;

                    $responseTelcel = TelcelGpsTrait::validarCredenciales($username, $password);
                    $resp = $responseTelcel;
                    $token = $responseTelcel->success;
                    break;

                case GpsCompany::IDENTIFIER_SITRACK: // Sitrack GPS (API v2 Polling)
                    $username = $credenciales['username'] ?? ($credenciales['user'] ?? ($credenciales['email'] ?? null));
                    $password = $credenciales['password'] ?? null;

                    $responseSitrack = SitrackGpsTrait::validarCredenciales($username, $password);
                    $resp = $responseSitrack;
                    $token = $responseSitrack->success;
                    break;

                default:
                    return response()->json([
                        'success' => false,
                        'message' => 'Proveedor GPS no soportado'
                    ]);
            }


            if (!$token) {
                $msg = 'Credenciales inválidas';
                if (isset($resp) && is_object($resp) && !empty($resp->message)) {
                    $msg .= ' o error. Detalle: ' . $resp->message;
                }
                return response()->json([
                    'success' => false,
                    'message' => $msg
                ]);
            }



            // dd($equipo, $credenciales);

            $equipo->update([
                'gps_company_id'   => $r->gps_company_id,
                'usar_config_global' => 0,
                'credenciales_gps' => Crypt::encryptString(
                    json_encode($credenciales)
                ),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Configuración guardada correctamente',
                'data' => $resp
            ]);

        } catch (\Throwable $e) {

            Log::error('Error setConfigEquipo', [
                'error' => $e->getMessage()
            ]);

            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
                'erradmin' => $e->getMessage()
            ], 200);
        }
    }

}
