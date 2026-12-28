<?php

namespace App\Services;

use App\Models\Cotizaciones;
use App\Models\DocumCotizacion;
use App\Models\GpsCompany;
use Illuminate\Support\Facades\Http;
use App\Traits\GlobalGpsTrait as GlobalGps;
use App\Traits\SkyAngelGpsTrait as SkyAngel;
use App\Traits\JimiGpsTrait;
use App\Traits\LegoGpsTrait as LegoGps;
use App\Traits\GpsTrackerMXTrait as GpsTrackerMXTrait;
use App\Traits\CommonGpsTrait;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Models\Empresas;
use App\Services\GpsCredentialsService;
use App\Traits\BeyondGPSTrait;
use App\Traits\WialonGpsTrait;
use Illuminate\Support\Facades\Log;

use App\Traits\SISGPSTrait as SISGPSTrait;
use App\Traits\NaanixGPSTrait as NaanixGPSTrait;
use App\Traits\TelcelGpsTrait;
use App\Traits\SitrackGpsTrait;

class UbicacionService
{

public function obtenerUbicacionPorItems(array $items)
{
    $inicio = microtime(true);

    $dispositivos = [];

    log::info('RASTREO OBTENER UBICACION POR ITEMS INICIO', [
        'items_recibidos' => count($items),
    ]);

    foreach ($items as $item) {
        $tipo = $item['tipo'] ?? null;
        $id = $item['id'] ?? null;

        if (!$tipo || !$id) {
            continue;
        }
        log::info('RASTREO OBTENER UBICACION POR ITEM', [
            'tipo' => $tipo,
            'id' => $id,
        ]);

        if ($tipo === 'Contenedor') {
            $dispositivos = array_merge(
                $dispositivos,
                $this->resolverDispositivosPorContenedor((int) $id,$tipo, (int) $id)
            );
        }

        if ($tipo === 'Convoy') {
            $dispositivos = array_merge(
                $dispositivos,
                $this->resolverDispositivosPorConvoy((int) $id,$tipo)
            );
        }

        if ($tipo === 'Equipo') {
            $dispositivos = array_merge(
                $dispositivos,
                $this->resolverDispositivoEquipo((int) $id,$tipo)
            );
        }
    }

    Log::info('RASTREO OBTENER UBICACION POR ITEMS', [
        'items_recibidos' => count($items),
        'dispositivos_resueltos' => count($dispositivos),
        'ms' => round((microtime(true) - $inicio) * 1000, 2),
    ]);

    if (empty($dispositivos)) {
        return [];
    }

    return $this->obtenerUbicacionByDispositivos($dispositivos);
}
public function obtenerUbicacionByDispositivos(array $dispositivos)
{
    $inicioPrep = microtime(true);

    $grupos = [];

    foreach ($dispositivos as $dispositivo) {
        if (empty($dispositivo['imei'])) {
            continue;
        }

        if (empty($dispositivo['gps_company_id']) || empty($dispositivo['tipoGps'])) {
            Log::warning('RASTREO OMITIDO: equipo con IMEI pero sin proveedor GPS configurado', [
                'contenedor' => $dispositivo['contenedor'] ?? null,
                'equipo' => $dispositivo['equipo'] ?? null,
                'id_equipo' => $dispositivo['id_equipoUnic'] ?? null,
                'imei' => $dispositivo['imei'] ?? null,
            ]);
            continue;
        }

        $esDatoEmp = (Auth::user() && (int) $dispositivo['empresaIdRastro'] === (int) Auth::user()->id_empresa)
            ? 'SI'
            : 'NO';

            log::info('RASTREO RESOLVER CREDENCIALES GPS', [
                'dispositivo' => $dispositivo,
            ]);
        $result = GpsCredentialsService::getByProveedor(
            (string) ($dispositivo['Rfc'] ?? ''),
            (int) $dispositivo['gps_company_id'],
            (string) ($dispositivo['tipo_viaje_contrato'] ?? ''),
            (string) ($dispositivo['tipo_camion_rev'] ?? ''),
            (int) ($dispositivo['tipoConfig'] ?? 0),
            (string) ($dispositivo['equipo'] ?? ''),
            (int) ($dispositivo['id_equipoUnic'] ?? 0)
        );

        if (!$result['success']) {
            Log::warning('RASTREO CREDENCIALES NO RESUELTAS PARA EQUIPO', [
                'contenedor' => $dispositivo['contenedor'] ?? null,
                'equipo' => $dispositivo['equipo'] ?? null,
                'mensaje' => $result['message'] ?? 'Sin credenciales',
            ]);
            continue;
        }

        $credenciales = $result['credentials'];

        $grupoKey = md5(json_encode([
            'tipoGps' => $dispositivo['tipoGps'],
            'credenciales' => $credenciales,
        ]));

        $item = [
            'contenedor' => $dispositivo['contenedor'],
             'contenedorB' => $dispositivo['contenedorB'] ?? null,
            'imei' => $dispositivo['imei'],
            'id_contenendor' => $dispositivo['id_contenendor'],
            'id_grupo' => $dispositivo['id_grupo'] ?? null,
            'tipoGps' => $dispositivo['tipoGps'],
            'credenciales' => $credenciales,
            'placas' => $dispositivo['placas'],
            'TipoEquipo' => $dispositivo['TipoEquipo'],
            'esDatoEmp' => $esDatoEmp,
            'equipo' => $dispositivo['equipo'],
            'value' => $dispositivo['value'],
            'gps_company_id' => $dispositivo['gps_company_id'],

            'grupo_tipo' => $dispositivo['grupo_tipo'] ?? null,
            'grupo_id' => $dispositivo['grupo_id'] ?? null,
            'dispositivo_tipo' => $dispositivo['TipoEquipo'],
            'transportista_nombre' => $dispositivo['transportista_nombre'] ?? null,
        ];

        $grupos[$grupoKey]['tipoGps'] = $dispositivo['tipoGps'];
        $grupos[$grupoKey]['credenciales'] = $credenciales;
        $grupos[$grupoKey]['items'][] = $item;
    }

    Log::info('RASTREO PREPARACION DISPOSITIVOS', [
        'dispositivos' => count($dispositivos),
        'grupos' => count($grupos),
        'ms' => round((microtime(true) - $inicioPrep) * 1000, 2),
    ]);

    return $this->consultarGpsPorGrupos($grupos);
}

private function resolverDispositivosPorContenedor(int $idContenedor, string $tipo, int $idgrupo): array
{
    $datosAll = $this->obtenerAsignacionContenedor($idContenedor);

    if (!$datosAll) {
        Log::warning('RASTREO SIN PLANEACION PARA CONTENEDOR', [
            'id_contenedor' => $idContenedor,
        ]);

        return [];
    }

    $PosibleSecudaria= Cotizaciones::
        join('docum_cotizacion', 'docum_cotizacion.id_cotizacion', '=', 'cotizaciones.id')
        ->where('docum_cotizacion.id', '=', $idContenedor)
        ->first();

        $referenciaFull = $PosibleSecudaria?->referencia_full ?? null;
        $contenedorB= '';
       if (
    $PosibleSecudaria &&
      !empty($referenciaFull)
) {

log::info('RASTREO BUSCANDO SECUNDARIA PARA CONTENEDOR', [
            'id_contenedor' => $idContenedor,
            'referencia_full' => $referenciaFull,
        ]);
             $secundariaB = DocumCotizacion::with('Cotizacion')
           ->whereHas('Cotizacion', function ($query) use ($referenciaFull) {
            $query->where('referencia_full', $referenciaFull)
                ->whereNotNull('referencia_full')
                                ->where('jerarquia', 'Secundario');
        })
        ->first();

//        dd($secundariaB);

    $contenedorB = $secundariaB?->num_contenedor;
        }

   // dd($datosAll);

    return $this->resolverDispositivosDesdeAsignacion($datosAll,$contenedorB,$tipo,$idgrupo);
}
private function resolverDispositivosDesdeAsignacion($datosAll, $contenedorB, string $tipo, int $idgrupo): array
{
    $dispositivos = [];


    $transportista_nombre = $datosAll->transportista_nombre ?? $datosAll->Empresa ?? null;

    if (!empty($datosAll->imei)) {
        $dispositivos[] = [
            'contenedor' => $datosAll->contenedor,
            'contenedorB' => $contenedorB,
            'imei' => $datosAll->imei,
            'id_contenendor' => $datosAll->id_contenedor,
            'tipoGps' => $datosAll->tipoGps,
            'equipo' => $datosAll->id_equipo,
            'placas' => $datosAll->placas,
            'TipoEquipo' => 'Camion',
            'gps_company_id' => $datosAll->gps_company_id,
            'tipoConfig' => $datosAll->usar_config_global,
            'id_equipoUnic' => $datosAll->id_camion,
            'Rfc' => $datosAll->RFC,
            'empresaIdRastro' => $datosAll->id_empresa,
            'tipo_viaje_contrato' => $datosAll->tipo_viaje_contratado,
            'tipo_camion_rev' => $datosAll->tipo_camion_rev ?? null,
            'value' => "{$datosAll->contenedor}|{$datosAll->imei}|{$datosAll->id_contenedor}|{$datosAll->tipoGps}",
            'transportista_nombre' => $transportista_nombre,
            'grupo_tipo' => $tipo,
            'id_grupo' => $idgrupo,
        ];
    }

    if (!empty($datosAll->imei_chasis)) {
        $dispositivos[] = [
            'contenedor' => $datosAll->contenedor,
             'contenedorB' => $contenedorB,
            'imei' => $datosAll->imei_chasis,
            'id_contenendor' => $datosAll->id_contenedor,
            'tipoGps' => $datosAll->tipoGps_chasis,
            'equipo' => $datosAll->id_equipo_chasis,
            'placas' => $datosAll->placas_chasis,
            'TipoEquipo' => 'ChasisA',
            'gps_company_id' => $datosAll->gps_company_id_chasis,
            'tipoConfig' => $datosAll->usar_config_global_chasis,
            'id_equipoUnic' => $datosAll->id_chasis,
            'Rfc' => $datosAll->RFC,
            'empresaIdRastro' => $datosAll->id_empresa,
            'tipo_viaje_contrato' => $datosAll->tipo_viaje_contratado,
            'tipo_camion_rev' => $datosAll->tipo_camion_rev ?? null,
            'value' => "{$datosAll->contenedor}|{$datosAll->imei_chasis}|{$datosAll->id_contenedor}|{$datosAll->tipoGps_chasis}",
             'transportista_nombre' => $transportista_nombre,
             'grupo_tipo' => $tipo,
             'id_grupo' => $idgrupo,
        ];
    }

    if (!empty($datosAll->imei_chasis_b)) {
        $dispositivos[] = [
            'contenedor' => $datosAll->contenedor,
             'contenedorB' => $contenedorB,
            'imei' => $datosAll->imei_chasis_b,
            'id_contenendor' => $datosAll->id_contenedor,
            'tipoGps' => $datosAll->tipoGps_chasis_b,
            'equipo' => $datosAll->id_equipo_chasis_b,
            'placas' => $datosAll->placas_chasis_b,
            'TipoEquipo' => 'ChasisB',
            'gps_company_id' => $datosAll->gps_company_id_chasis_b,
            'tipoConfig' => $datosAll->usar_config_global_chasis_b,
            'id_equipoUnic' => $datosAll->id_chasis2,
            'Rfc' => $datosAll->RFC,
            'empresaIdRastro' => $datosAll->id_empresa,
            'tipo_viaje_contrato' => $datosAll->tipo_viaje_contratado,
            'tipo_camion_rev' => $datosAll->tipo_camion_rev ?? null,
            'value' => "{$datosAll->contenedor}|{$datosAll->imei_chasis_b}|{$datosAll->id_contenedor}|{$datosAll->tipoGps_chasis_b}",
             'transportista_nombre' => $transportista_nombre,
                'grupo_tipo' => $tipo,
                'id_grupo' => $idgrupo,
        ];
    }

    return $dispositivos;
}
private function resolverDispositivosPorConvoy(int $convoyId, string $tipo): array
{
    $contenedoresIds = DB::table('conboys_contenedores')
        ->where('conboy_id', $convoyId)
        ->pluck('id_contenedor');

    $dispositivos = [];

    foreach ($contenedoresIds as $idContenedor) {
        $dispositivos = array_merge(
            $dispositivos,
            $this->resolverDispositivosPorContenedor((int) $idContenedor, $tipo, (int) $convoyId)
        );
    }

   // dd($dispositivos);

    return $dispositivos;
}
private function resolverDispositivoEquipo(int $idEquipo, string $tipo): array
{
    $equipo = DB::table('equipos')
        ->join('gps_company', 'gps_company.id', '=', 'equipos.gps_company_id')
        ->join('empresas', 'empresas.id', '=', 'equipos.id_empresa')
        ->leftJoin('user_proveedores', 'user_proveedores.user_id', '=', 'equipos.user_id')
        ->leftJoin('proveedores', 'proveedores.id', '=', 'user_proveedores.proveedor_id')
        ->select(
            'equipos.id as id_equipo_unico',
            'equipos.imei',
            'equipos.id_equipo',
            'equipos.placas',
            'equipos.usar_config_global',
            'equipos.gps_company_id',
            DB::raw("COALESCE(NULLIF(gps_company.identifier, ''), gps_company.url_conexion) as tipoGps"),
            'equipos.id_empresa',
            DB::raw("COALESCE(proveedores.rfc, empresas.rfc) as RFC"),
            DB::raw("
                CASE
                    WHEN proveedores.rfc IS NOT NULL AND proveedores.rfc <> ''
                    THEN 'camion_proveedor'
                    ELSE 'camion_propio'
                END as tipo_camion_rev
            ")
        )
        ->where('equipos.id', $idEquipo)
        ->first();

    if (!$equipo || empty($equipo->imei)) {
        return [];
    }

    return [
        [
            'contenedor' => $equipo->id_equipo,
            'imei' => $equipo->imei,
            'id_contenendor' => $equipo->id_equipo_unico,
            'tipoGps' => $equipo->tipoGps,
            'Rfc' => $equipo->RFC,
            'equipo' => $equipo->id_equipo,
            'empresaIdRastro' => $equipo->id_empresa,
            'TipoEquipo' => 'Camion',
            'gps_company_id' => $equipo->gps_company_id,
            'tipo_viaje_contrato' => 'Propio',
            'placas' => $equipo->placas,
            'tipo_camion_rev' => $equipo->tipo_camion_rev,
            'tipoConfig' => $equipo->usar_config_global,
            'id_equipoUnic' => $equipo->id_equipo_unico,
            'grupo_tipo' => 'Equipo',
            'grupo_id' => $equipo->id_equipo_unico,
            'value' => "{$equipo->id_equipo}|{$equipo->imei}|{$equipo->id_equipo_unico}|{$equipo->tipoGps}",
                'transportista_nombre' => $equipo->tipo_camion_rev === 'camion_proveedor' ? $equipo->RFC : null,
                'grupo_tipo' => $tipo,
                'id_grupo' => $equipo->id_equipo_unico
        ],
    ];
}

private function obtenerAsignacionContenedor(int $idContenedor): ?object
{


    $asignaciones = DB::table('asignaciones')
        ->join('docum_cotizacion', 'docum_cotizacion.id', '=', 'asignaciones.id_contenedor')

        // Camión
        ->join('equipos', 'equipos.id', '=', 'asignaciones.id_camion')
        ->join('gps_company', 'gps_company.id', '=', 'equipos.gps_company_id')

        // Chasis A
        ->leftJoin('equipos as eq_chasis', 'eq_chasis.id', '=', 'asignaciones.id_chasis')
        ->leftJoin('gps_company as gps_company_chasis', 'gps_company_chasis.id', '=', 'eq_chasis.gps_company_id')

        // Chasis B
        ->leftJoin('equipos as eq_chasis_b', 'eq_chasis_b.id', '=', 'asignaciones.id_chasis2')
        ->leftJoin('gps_company as gps_company_chasis_b', 'gps_company_chasis_b.id', '=', 'eq_chasis_b.gps_company_id')

        ->select(
            'docum_cotizacion.id as id_contenedor',
            'docum_cotizacion.id_cotizacion as id_cotizacion_doc',

            'asignaciones.id_proveedor',
            'asignaciones.id_empresa',

            'asignaciones.id',
            'asignaciones.id_camion',
            'asignaciones.id_chasis',
            'asignaciones.id_chasis2',

            'docum_cotizacion.num_contenedor',
            'asignaciones.fecha_inicio',
            'asignaciones.fecha_fin',
            'asignaciones.tipo_contrato as tipo_viaje_contratado',

            // Camión
            'equipos.imei',
            'equipos.id_equipo',
            'equipos.marca',
            'equipos.modelo',
            'equipos.placas',
            'equipos.usar_config_global',
            DB::raw("COALESCE(NULLIF(gps_company.identifier, ''), gps_company.url_conexion) as tipoGps"),
            'gps_company.id as gps_company_id',

            // Chasis A
            'eq_chasis.imei as imei_chasis',
            'eq_chasis.id_equipo as id_equipo_chasis',
            'eq_chasis.placas as placas_chasis',
            'eq_chasis.usar_config_global as usar_config_global_chasis',
            'eq_chasis.gps_company_id as gps_company_id_chasis',
            DB::raw("COALESCE(NULLIF(gps_company_chasis.identifier, ''), gps_company_chasis.url_conexion) as tipoGps_chasis"),

            // Chasis B
            'eq_chasis_b.imei as imei_chasis_b',
            'eq_chasis_b.id_equipo as id_equipo_chasis_b',
            'eq_chasis_b.placas as placas_chasis_b',
            'eq_chasis_b.usar_config_global as usar_config_global_chasis_b',
            'eq_chasis_b.gps_company_id as gps_company_id_chasis_b',
            DB::raw("COALESCE(NULLIF(gps_company_chasis_b.identifier, ''), gps_company_chasis_b.url_conexion) as tipoGps_chasis_b"),

            DB::raw("CASE WHEN asignaciones.id_proveedor IS NULL THEN asignaciones.id_operador ELSE asignaciones.id_proveedor END as beneficiario_id"),
            DB::raw("CASE WHEN asignaciones.id_proveedor IS NULL THEN 'Propio' ELSE 'Subcontratado' END as tipo_contrato")
        );

    $beneficiarios = DB::table(function ($query) {
        $query->select(
                'id',
                'nombre',
                'telefono',
                DB::raw("'buscarEmpresaRFC' as RFC"),
                DB::raw("'Propio' as tipo_contrato"),
                'id_empresa'
            )
            ->from('operadores')
            ->union(
                DB::table('proveedores')
                    ->select(
                        'id',
                        'nombre',
                        'telefono',
                        'RFC',
                        DB::raw("'Subcontratado' as tipo_contrato"),
                        'id_empresa'
                    )
            );
    }, 'beneficiarios');

    return DB::table('cotizaciones')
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
            'asig.id_chasis2',

            'asig.imei',
            'asig.id_equipo',
            'asig.placas',
            'asig.usar_config_global',
            'asig.id_contenedor',
            'asig.tipo_contrato',
            'asig.fecha_inicio',
            'asig.fecha_fin',
            'asig.tipoGps',
            'asig.gps_company_id',

            // Chasis A
            'asig.imei_chasis',
            'asig.id_equipo_chasis',
            'asig.placas_chasis',
            'asig.usar_config_global_chasis',
            'asig.gps_company_id_chasis',
            'asig.tipoGps_chasis',

            // Chasis B
            'asig.imei_chasis_b',
            'asig.id_equipo_chasis_b',
            'asig.placas_chasis_b',
            'asig.usar_config_global_chasis_b',
            'asig.gps_company_id_chasis_b',
            'asig.tipoGps_chasis_b',

            'cotizaciones.id_empresa',
            'beneficiarios.RFC',
              DB::raw("COALESCE(NULLIF(em.nombre, ''), emc.nombre) as Empresa"),
              'proveedores.nombre as transportista_nombre',
        )
        ->join('clients', 'cotizaciones.id_cliente', '=', 'clients.id')
        ->joinSub($asignaciones, 'asig', function ($join) {
            $join->on('asig.id_cotizacion_doc', '=', 'cotizaciones.id');
        })
        ->joinSub($beneficiarios, 'beneficiarios', function ($join) {
            $join->on('asig.beneficiario_id', '=', 'beneficiarios.id')
                ->on('asig.tipo_contrato', '=', 'beneficiarios.tipo_contrato');
        })
         ->leftJoin('empresas as em', 'em.id', '=', 'asig.id_empresa')
        ->leftJoin('empresas as emc', 'emc.id', '=', 'cotizaciones.id_empresa')
          ->leftjoin('proveedores', 'proveedores.id', '=', 'asig.id_proveedor')
        ->where('cotizaciones.estatus', '=', 'Aprobada')
        ->where('asig.id_contenedor', '=', $idContenedor)
        ->first();

}
private function armarDatoGps(
    string $contenedor,
    string $imei,
    int $idContenedor,
    string $tipoGps,
    string $tipoEquipo
): string {
    /*
     * Mantengo el formato viejo:
     * contenedor|imei|id_contenendor|tipoGps
     *
     * Pero si quieres meter tipoEquipo sin romper, puedes hacerlo en un arreglo aparte.
     */
    return $contenedor . '|' . $imei . '|' . $idContenedor . '|' . $tipoGps;
}
public function obtenerUbicacionByImei($datos)
{
    if (!is_array($datos)) {
        $datos = explode(';', $datos);
    }
$inicioPrep = microtime(true);

log::info('RASTREO OBTENER UBICACION POR IMEI INICIO', [
    'items_recibidos' => count($datos),
]);
    $grupos = [];
    $itemsOriginales = [];

    foreach ($datos as $dato) {
        if (empty($dato)) {
            continue;
        }

        $esDatoEmp = "NO";

        [$contenedor, $imei, $id_contenendor, $tipoGps] = explode('|', $dato);

        $RfcyEquipo = $this->buscartipoProveedor(
            $contenedor,
            $id_contenendor,
            $imei
        );

        if (empty($RfcyEquipo) || strpos($RfcyEquipo, '|') === false) {
            log::warning("No se pudo obtener la información de RFC y Equipo para el contenedor: $contenedor");
            continue;
        }

        [
            $Rfc,
            $equipo,
            $empresaIdRastro,
            $TipoEquipo,
            $gps_company_id,
            $tipo_viaje_contrato,
            $placas,
            $tipo_camion_rev,
            $tipoConfig,
            $id_equipoUnic
        ] = explode('|', $RfcyEquipo);

        $empresaIdRastro = (int) $empresaIdRastro;

        if (Auth::user() && $empresaIdRastro === Auth::user()->id_empresa) {
            $esDatoEmp = "SI";
        }

        $result = GpsCredentialsService::getByProveedor(
            $Rfc,
            $gps_company_id,
            $tipo_viaje_contrato,
            $tipo_camion_rev,
            $tipoConfig,
            $equipo,
            $id_equipoUnic
        );

        if (!$result['success']) {
            return $result;
        }

        $credenciales = $result['credentials'];

        $grupoKey = md5(json_encode([
            'tipoGps' => $tipoGps,
            'credenciales' => $credenciales,
        ]));

        $item = [
            'contenedor' => $contenedor,
            'imei' => $imei,
            'id_contenendor' => $id_contenendor,
            'tipoGps' => $tipoGps,
            'credenciales' => $credenciales,
            'placas' => $placas,
            'TipoEquipo' => $TipoEquipo,
            'esDatoEmp' => $esDatoEmp,
            'equipo' => $equipo,
            'value' => $dato,
            'gps_company_id' => $gps_company_id,
        ];

        $grupos[$grupoKey]['tipoGps'] = $tipoGps;
        $grupos[$grupoKey]['credenciales'] = $credenciales;
        $grupos[$grupoKey]['items'][] = $item;
    }
Log::info('RASTREO PREPARACION ITEMS', [
    'items' => count($grupos),
    'ms' => round((microtime(true) - $inicioPrep) * 1000, 2),
    'segundos' => round(microtime(true) - $inicioPrep, 2),
]);
    return $this->consultarGpsPorGrupos($grupos);
}


private function consultarGpsPorGrupos(array $grupos): array
{
    $inicioTotal = microtime(true);
    $resultados = [];

    $gruposGlobal = [];
    $gruposOtros = [];


    log::info('RASTREO CONSULTAR GPS POR GRUPOS INICIO', [
        'grupos_recibidos' => count($grupos),
    ]);

    foreach ($grupos as $grupo) {
        if (GpsCompany::resolveIdentifier($grupo['tipoGps'] ?? null) === GpsCompany::IDENTIFIER_GLOBAL) {
            $gruposGlobal[] = $grupo;
            log::info('RASTREO GRUPO GLOBAL GPS fff', [
                'grupo' => $grupo,
            ]);
        } else {
            $gruposOtros[] = $grupo;
        }

         log::info('grupo item', [
                'grupo' => $grupo,
            ]);
    }

    if (!empty($gruposGlobal)) {
        $resultados = array_merge(
            $resultados,
            $this->consultarGlobalGpsGruposParalelo($gruposGlobal)
        );
    }

    foreach ($gruposOtros as $grupo) {
        $tipoGps = $grupo['tipoGps'];
        $provider = GpsCompany::resolveIdentifier($tipoGps);
        $credenciales = $grupo['credenciales'];
        $items = $grupo['items'];

        switch ($provider) {
            case GpsCompany::IDENTIFIER_SKYANGEL:
                $resultados = array_merge($resultados, $this->consultarSkyAngelGrupo($items, $credenciales));
                break;

            case GpsCompany::IDENTIFIER_WIALON:
                $resultados = array_merge($resultados, $this->consultarWialonGrupo($items, $credenciales));
                break;

            case GpsCompany::IDENTIFIER_JIMI:
                $resultados = array_merge($resultados, $this->consultarJimiGrupo($items, $credenciales));
                break;

            case GpsCompany::IDENTIFIER_LEGO:
                $resultados = array_merge($resultados, $this->consultarLegoGrupo($items, $credenciales));
                break;

            case GpsCompany::IDENTIFIER_TRACKER_MX:
                $resultados = array_merge($resultados, $this->consultarGpsTrackerMxGrupo($items, $credenciales));
                break;

            case GpsCompany::IDENTIFIER_BEYOND:
                $resultados = array_merge($resultados, $this->consultarBeyondGrupo($items, $credenciales));
                break;

            case GpsCompany::IDENTIFIER_SIS_NAANIX:
                $resultados = array_merge($resultados, $this->consultarSisGpsGrupo($items, $credenciales));
                break;

            case GpsCompany::IDENTIFIER_TELCEL:
                $resultados = array_merge($resultados, $this->consultarTelcelGrupo($items, $credenciales));
                break;

            case GpsCompany::IDENTIFIER_SITRACK:
                $resultados = array_merge($resultados, $this->consultarSitrackGrupo($items, $credenciales));
                break;
        }
    }

    Log::info('GPS TODOS LOS GRUPOS FIN', [
        'ms' => round((microtime(true) - $inicioTotal) * 1000, 2),
        'segundos' => round(microtime(true) - $inicioTotal, 2),
    ]);

    return $resultados;
}
private function consultarGlobalGpsGruposParalelo(array $gruposGlobal): array
{
    $resultados = [];
    $inicio = microtime(true);

    $respuestas = GlobalGps::getManyByCredentialGroups($gruposGlobal);

    foreach ($gruposGlobal as $index => $grupo) {
        foreach ($grupo['items'] as $item) {
            $imei = (string) $item['imei'];

            $data = $respuestas[$index][$imei] ?? null;
            $ubicacionApiResponse = $data?->data ?? [];

            $ubicacion = [
                'lat' => $ubicacionApiResponse['lat'] ?? 0,
                'lng' => $ubicacionApiResponse['lng'] ?? 0,
                'velocidad' => $ubicacionApiResponse['speed'] ?? 0,
                'imei' => $imei,
                'deviceName' => $ubicacionApiResponse['deviceName'] ?? '',
                'mcType' => $ubicacionApiResponse['mcType'] ?? '',
                'datac' => $data,
                'esDatoEmp' => $item['esDatoEmp'],
                'tipoEquipo' => $item['TipoEquipo'],
            ];

            $status = floatval($ubicacion['lat']) != 0
                && floatval($ubicacion['lng']) != 0;

            $responseGps = [
                'ubicacion' => $ubicacion,
                'tipogps' => 'Global GPS',
                'status' => $status,
                'messageAp' => $status
                    ? 'Sin error'
                    : ($data?->message ?? 'Sin ubicación para mostrar'),
                'tiemporespuesta' => round((microtime(true) - $inicio) * 1000, 2),
            ];

            $resultados[] = $this->formatearResultadoGps($item, $responseGps);
        }
    }

    return $resultados;
}


private function consultarSkyAngelGrupo(array $items, array $credenciales): array
{
    $resultados = [];
    $inicio = microtime(true);

    try {
        $accessToken = SkyAngel::getAccessToken(
            $credenciales['email'] ?? null,
            $credenciales['password'] ?? null
        );

        $response = SkyAngel::getLocation($accessToken);

        if (!$response || !$response->success) {
            throw new \Exception($response->message ?? 'No se pudo obtener la ubicación desde SkyAngel.');
        }

        $data = $response->data ?? [];

        $indexado = collect($data)->keyBy(function ($item) {
            return (string)($item['imei'] ?? '');
        });

        foreach ($items as $item) {
            $imei = (string)$item['imei'];

            $ubicacionApiResponse = $indexado->get($imei);

            $track = $ubicacionApiResponse['tracks'][0] ?? null;

            $ubicacion = [
                'lat' => $track['position']['latitude'] ?? 0,
                'lng' => $track['position']['longitude'] ?? 0,
                'velocidad' => $track['velocity']['groundSpeed'] ?? 0,
                'imei' => $imei,
                'deviceName' => $ubicacionApiResponse['economico'] ?? null,
                'mcType' => '',
                'datac' => $ubicacionApiResponse,
                'esDatoEmp' => $item['esDatoEmp'],
                'tipoEquipo' => $item['TipoEquipo'],
            ];

            $status = (
                floatval($ubicacion['lat']) != 0 &&
                floatval($ubicacion['lng']) != 0
            );

            $responseGps = [
                'ubicacion' => $ubicacion,
                'tipogps' => 'SkyAngel',
                'status' => $status,
                'messageAp' => $status
                    ? 'Sin error'
                    : 'Sin ubicación para mostrar',
                'tiemporespuesta' => round((microtime(true) - $inicio) * 1000, 2),
            ];

            $resultados[] = $this->formatearResultadoGps($item, $responseGps);
        }

    } catch (\Throwable $e) {
         foreach ($items as $item) {
            $resultados[] = $this->formatearResultadoGps($item, $this->gpsErrorResponse($item, 'SkyAngel', $e, $inicio));
        }
    }

    return $resultados;
}

private function consultarWialonGrupo(
    array $items,
    array $credenciales
    ): array {

    $resultados = [];
    $inicio = microtime(true);

    try {

        $data = WialonGpsTrait::getloginLocation(
            $credenciales['token'] ?? null,
            $credenciales['SID'] ?? null
        );

        $itemsWialon = $data?->data['items'] ?? [];
               // dd($itemsWialon);


        $indexado = collect($itemsWialon)->mapWithKeys(function ($item) {

            $unidad = str_replace(
                '-',
                '',
                strtoupper($item['unidad'] ?? '')
            );

            $placas = str_replace(
                '-',
                '',
                strtoupper($item['placas'] ?? '')
            );

            return [
                $unidad => $item,
                $placas => $item,
            ];
        });

      //  dd($indexado, $itemsWialon);

        foreach ($items as $item) {

            $placasBuscar = str_replace(
                '-',
                '',
                strtoupper($item['placas'] ?? '')
            );

           $unidadBuscar = str_replace('-',   '',    strtoupper($item['equipo'] ?? '') );

    $ubicacionApi =
    $indexado->get($placasBuscar)
    ??
    $indexado->get($unidadBuscar);


    if (!$ubicacionApi && $placasBuscar !== '') {
    $ubicacionApi = collect($itemsWialon)->first(function ($wialonItem) use ($placasBuscar) {

        $unidad = str_replace(
            '-',
            '',
            strtoupper($wialonItem['unidad'] ?? '')
        );

        $placasUnidad = str_replace(
            '-',
            '',
            strtoupper($wialonItem['placas'] ?? '')
        );

        return str_contains($unidad, $placasBuscar)
            || str_contains($placasUnidad, $placasBuscar);
    });
    }

            $ubicacion = [
                'lat' => $ubicacionApi['latitud'] ?? 0,
                'lng' => $ubicacionApi['longitud'] ?? 0,
                'velocidad' => $ubicacionApi['velocidad'] ?? null,
                'imei' => $ubicacionApi['imei'] ?? $item['imei'],
                'deviceName' => $ubicacionApi['unidad'] ?? null,
                'mcType' => $ubicacionApi['rumbo'] ?? null,
                'timestamp' => $ubicacionApi['timestamp'] ?? null,
                'datac' => $ubicacionApi,
                'esDatoEmp' => $item['esDatoEmp'],
                'tipoEquipo' => $item['TipoEquipo'],
            ];

            $status = (
                floatval($ubicacion['lat']) != 0 &&
                floatval($ubicacion['lng']) != 0
            );

            $responseGps = [
                'ubicacion' => $ubicacion,
                'tipogps' => 'Wialon',
                'status' => $status,
                'messageAp' => $status
                    ? 'Sin error'
                    : 'Sin ubicación para mostrar',
                'tiemporespuesta' => round(
                    (microtime(true) - $inicio) * 1000,
                    2
                ),
            ];

            $resultados[] = $this->formatearResultadoGps(
                $item,
                $responseGps
            );
        }

    } catch (\Throwable $e) {

          foreach ($items as $item) {
            $resultados[] = $this->formatearResultadoGps($item, $this->gpsErrorResponse($item, 'Wialon', $e, $inicio));
        }
    }

    return $resultados;
}

private function consultarJimiGrupo(array $items, array $credenciales): array
{
    $resultados = [];
    $inicio = microtime(true);

    try {
        $imeis = collect($items)
            ->pluck('imei')
            ->filter()
            ->unique()
            ->implode(',');




        $data = JimiGpsTrait::callGpsApi(
            'jimi.device.location.get',
            $credenciales,
            [
                'imeis' => $imeis,
            ]
        );

        $indexado = collect($data['result'] ?? [])
            ->keyBy(fn ($item) => (string)($item['imei'] ?? ''));

        foreach ($items as $item) {
            $imei = (string)$item['imei'];

            $ubicacionApi = $indexado->get($imei);

            $ubicacion = [
                'lat' => $ubicacionApi['lat'] ?? 0,
                'lng' => $ubicacionApi['lng'] ?? 0,
                'velocidad' => $ubicacionApi['speed'] ?? null,
                'imei' => $ubicacionApi['imei'] ?? $imei,
                'deviceName' => $ubicacionApi['deviceName'] ?? null,
                'mcType' => $ubicacionApi['mcType'] ?? null,
                'datac' => $ubicacionApi ?: $data,
                'esDatoEmp' => $item['esDatoEmp'],
                'tipoEquipo' => $item['TipoEquipo'],
            ];

            $status = floatval($ubicacion['lat']) != 0
                && floatval($ubicacion['lng']) != 0;

            $responseGps = [
                'ubicacion' => $ubicacion,
                'tipogps' => 'Jimi',
                'status' => $status,
                'messageAp' => $status ? 'Sin error' : 'Sin ubicación para mostrar',
                'tiemporespuesta' => round((microtime(true) - $inicio) * 1000, 2),
            ];

            $resultados[] = $this->formatearResultadoGps($item, $responseGps);
        }

    } catch (\Throwable $e) {
          foreach ($items as $item) {
            $resultados[] = $this->formatearResultadoGps($item, $this->gpsErrorResponse($item, 'Jimi', $e, $inicio));
        }
    }

    return $resultados;
}
private function consultarLegoGrupo(array $items, array $credenciales): array
{
    $resultados = [];
    $inicio = microtime(true);

    try {
        $data = LegoGps::getLocation($credenciales);

        $eventos = $data?->data ?? [];

        $indexado = collect($eventos)
            ->keyBy(fn ($x) => (string)($x['imei'] ?? ''));

        foreach ($items as $item) {
            $imei = (string)$item['imei'];

            $ubicacionApi = $indexado->get($imei);

            $ubicacion = [
                'lat' => $ubicacionApi['latitud'] ?? 0,
                'lng' => $ubicacionApi['longitud'] ?? 0,
                'velocidad' => $ubicacionApi['velocidad'] ?? null,
                'imei' => $ubicacionApi['imei'] ?? $imei,
                'deviceName' => $ubicacionApi['unidad'] ?? null,
                'mcType' => '',
                'datac' => $ubicacionApi ?: $data,
                'esDatoEmp' => $item['esDatoEmp'],
                'tipoEquipo' => $item['TipoEquipo'],
            ];

            $status = floatval($ubicacion['lat']) != 0
                && floatval($ubicacion['lng']) != 0;

            $responseGps = [
                'ubicacion' => $ubicacion,
                'tipogps' => 'Lego GPS',
                'status' => $status,
                'messageAp' => $status ? 'Sin error' : 'Sin ubicación para mostrar',
                'tiemporespuesta' => round((microtime(true) - $inicio) * 1000, 2),
            ];

            $resultados[] = $this->formatearResultadoGps($item, $responseGps);
        }

    } catch (\Throwable $e) {
         foreach ($items as $item) {
            $resultados[] = $this->formatearResultadoGps($item, $this->gpsErrorResponse($item, 'Lego GPS', $e, $inicio));
        }
    }

    return $resultados;
}

private function consultarGpsTrackerMxGrupo(array $items, array $credenciales): array
{
      $resultados = [];
    $inicio = microtime(true);

    try {
        $data = GpsTrackerMXTrait::getDevicesWithPositions($credenciales);

        if (!$data?->success) {
            foreach ($items as $item) {
                $resultados[] = $this->formatearResultadoGps($item, [
                    'ubicacion' => [
                        'lat' => 0,
                        'lng' => 0,
                        'velocidad' => null,
                        'imei' => $item['imei'] ?? null,
                        'deviceName' => null,
                        'mcType' => null,
                        'altitud' => null,
                        'timestamp' => null,
                        'datac' => $data,
                        'esDatoEmp' => $item['esDatoEmp'] ?? null,
                        'tipoEquipo' => $item['TipoEquipo'] ?? null,
                    ],
                    'tipogps' => 'Tracker GPS',
                    'status' => false,
                    'messageAp' => $data?->message ?? 'Error al consultar GpsTrackerMX',
                    'tiemporespuesta' => round((microtime(true) - $inicio) * 1000, 2),
                ]);
            }

            return $resultados;
        }

        $devices = $data->data['devices'] ?? [];
        $positions = $data->data['positions'] ?? [];

        $devicesPorImei = collect($devices)->keyBy(function ($device) {
            return (string) ($device['uniqueId'] ?? '');
        });

        $positionsPorId = collect($positions)->keyBy(function ($position) {
            return (string) ($position['id'] ?? '');
        });

        log::info('Devices and Positions Data', [
            'imeis' => collect($items)->pluck('imei'),
            'devices' => $devices,
            'positions' => $positions,
        ]);

        foreach ($items as $item) {
            $imei = (string) $item['imei'];

            $device = $devicesPorImei->get($imei);

            $positionId = $device['positionId'] ?? null;

            $position = $positionId
                ? $positionsPorId->get((string) $positionId)
                : null;

            $ubicacion = [
                'lat' => $position['latitude'] ?? 0,
                'lng' => $position['longitude'] ?? 0,
                'velocidad' => $position['speed'] ?? null,
                'imei' => $imei,


                'deviceName' => $device['name'] ?? null,
                'uniqueId' => $device['uniqueId'] ?? null,
                'phone' => $device['phone'] ?? null,
                'model' => $device['model'] ?? null,
                'contact' => $device['contact'] ?? null,
                'category' => $device['category'] ?? null,
                'statusDevice' => $device['status'] ?? null,


                'mcType' => $position['course'] ?? null,
                'altitud' => $position['altitude'] ?? null,
                'timestamp' => $position['deviceTime'] ?? $device['lastUpdate'] ?? null,
                'address' => $position['address'] ?? null,

                'datac' => [
                    'device' => $device,
                    'position' => $position,
                ],

                'esDatoEmp' => $item['esDatoEmp'] ?? null,
                'tipoEquipo' => $item['TipoEquipo'] ?? null,
            ];

            $tieneDevice = !empty($device);
            $tienePosition = !empty($position);

            $status = $tieneDevice
                && $tienePosition
                && floatval($ubicacion['lat']) != 0
                && floatval($ubicacion['lng']) != 0;

            $message = match (true) {
                !$tieneDevice => 'Dispositivo no encontrado en GpsTrackerMX',
                !$tienePosition => 'Dispositivo encontrado, pero sin posición para mostrar',
                !$status => 'Posición encontrada, pero sin coordenadas válidas',
                default => 'Sin error',
            };

            $resultados[] = $this->formatearResultadoGps($item, [
                'ubicacion' => $ubicacion,
                'tipogps' => 'Tracker GPS',
                'status' => $status,
                'messageAp' => $message,
                'tiemporespuesta' => round((microtime(true) - $inicio) * 1000, 2),
            ]);
        }

    } catch (\Throwable $e) {
        foreach ($items as $item) {
            $resultados[] = $this->formatearResultadoGps(
                $item,
                $this->gpsErrorResponse($item, 'Tracker GPS', $e, $inicio)
            );
        }
    }

    return $resultados;

}

private function consultarBeyondGrupo(array $items, array $credenciales): array
{
    log::info('Consultando grupo Beyond GPS', [
        'credenciales' => $credenciales,
        'items' => $items,
    ]);
    $resultados = [];
    $inicio = microtime(true);

    try {
        $data = BeyondGPSTrait::getLocation(
            $credenciales['user'] ?? null,
            $credenciales['password'] ?? null,
            $credenciales['endpoint'] ?? null
        );


        log::info('Respuesta de Beyond GPS', [
            'data' => $data,
        ]);
        $eventos = $data?->data['events'] ?? [];

        $indexado = collect($eventos)->keyBy(fn ($x) => (string)($x['IMEI'] ?? ''));

        foreach ($items as $item) {
            $imei = (string) $item['imei'];
            $ubicacionApi = $indexado->get($imei);

            $ubicacion = [
                'lat' => $ubicacionApi['Lat'] ?? 0,
                'lng' => $ubicacionApi['Lon'] ?? 0,
                'velocidad' => $ubicacionApi['Speed'] ?? null,
                'imei' => $imei,
                'deviceName' => $ubicacionApi['Alias'] ?? null,
                'mcType' => $ubicacionApi['Course'] ?? null,
                'datac' => $ubicacionApi ?: $data,
                'esDatoEmp' => $item['esDatoEmp'],
                'tipoEquipo' => $item['TipoEquipo'],
            ];

            $status = floatval($ubicacion['lat']) != 0 && floatval($ubicacion['lng']) != 0;

            $resultados[] = $this->formatearResultadoGps($item, [
                'ubicacion' => $ubicacion,
                'tipogps' => 'Beyond',
                'status' => $status,
                'messageAp' => $status ? 'Sin error' : 'Sin ubicación para mostrar',
                'tiemporespuesta' => round((microtime(true) - $inicio) * 1000, 2),
            ]);
        }
    } catch (\Throwable $e) {
        foreach ($items as $item) {
            $resultados[] = $this->formatearResultadoGps($item, $this->gpsErrorResponse($item, 'Beyond', $e, $inicio));
        }
    }

    return $resultados;
}
private function consultarSisGpsGrupo(array $items, array $credenciales): array
{
    $resultados = [];
    $inicio = microtime(true);
    $idCliente = !empty($credenciales['appkey'])
        ? $credenciales['appkey']
        : ($credenciales['account'] ?? ($credenciales['client_id'] ?? config('services.GPS_SIS_URL.client_id', 937184269)));

    // Intentar primero con el nuevo servicio REST/JSON de Naanix
    try {
        $posicionesResp = NaanixGPSTrait::sisGetPosicionesActuales($idCliente, 0);
        $unidadesResp = NaanixGPSTrait::sisObtenerUnidades($idCliente);
  log::info('Respuesta de servicio REST/JSON de Naanix', [
            'data' => $posicionesResp,
        ]);

          log::info('Respuesta de servicio REST/JSON de Naanix', [
            'data' => $unidadesResp,
        ]);


        $posicionesPorIdUnidad = [];
        if ($posicionesResp->success && !empty($posicionesResp->data['Posiciones'])) {
            foreach ($posicionesResp->data['Posiciones'] as $pos) {
                $idU = (int) ($pos['IdUnidad'] ?? 0);
                if ($idU > 0) {
                    $posicionesPorIdUnidad[$idU] = $pos;
                }
            }
        }

        $mapImeiAIdUnidad = [];
        if ($unidadesResp->success && !empty($unidadesResp->data['map_por_imei'])) {
            foreach ($unidadesResp->data['map_por_imei'] as $imeiKey => $uInfo) {
                $mapImeiAIdUnidad[trim((string) $imeiKey)] = (int) ($uInfo['IdUnidad'] ?? 0);
            }
        }

        foreach ($items as $item) {
            $imeiItem = trim((string) ($item['imei'] ?? ''));
            $targetIdUnidad = $mapImeiAIdUnidad[$imeiItem] ?? (is_numeric($imeiItem) ? (int) $imeiItem : null);

            $pos = ($targetIdUnidad && isset($posicionesPorIdUnidad[$targetIdUnidad]))
                ? $posicionesPorIdUnidad[$targetIdUnidad]
                : null;

            if ($pos) {
                $ubicacion = [
                    'lat'        => (float) ($pos['Latitud'] ?? 0),
                    'lng'        => (float) ($pos['Longitud'] ?? 0),
                    'velocidad'  => (float) ($pos['Velocidad'] ?? 0),
                    'imei'       => $imeiItem,
                    'deviceName' => $pos['Empresa'] ?? 'SIS GPS',
                    'mcType'     => $pos['Evento'] ?? null,
                    'datac'      => $pos,
                    'esDatoEmp'  => $item['esDatoEmp'],
                    'tipoEquipo' => $item['TipoEquipo'],
                ];

                $status = (floatval($ubicacion['lat']) != 0 && floatval($ubicacion['lng']) != 0);

                $responseGps = [
                    'ubicacion'       => $ubicacion,
                    'tipogps'         => 'SIS GPS',
                    'status'          => $status,
                    'messageAp'       => $status ? 'Sin error' : 'Sin ubicación para mostrar',
                    'tiemporespuesta' => round((microtime(true) - $inicio) * 1000, 2),
                ];

                $resultados[] = $this->formatearResultadoGps($item, $responseGps);
            } else {
                // Consulta individual por si es un ID de unidad directo en vez de IMEI
                $singleResp = NaanixGPSTrait::sisGetLastPosition($idCliente, null, $imeiItem);
                if ($singleResp->success && isset($singleResp->data['posicion'])) {
                    $p = $singleResp->data['posicion'];
                    $ubicacion = [
                        'lat'        => (float) ($p['Latitud'] ?? 0),
                        'lng'        => (float) ($p['Longitud'] ?? 0),
                        'velocidad'  => (float) ($p['Velocidad'] ?? 0),
                        'imei'       => $imeiItem,
                        'deviceName' => $p['Empresa'] ?? 'SIS GPS',
                        'mcType'     => $p['Evento'] ?? null,
                        'datac'      => $p,
                        'esDatoEmp'  => $item['esDatoEmp'],
                        'tipoEquipo' => $item['TipoEquipo'],
                    ];
                    $status = (floatval($ubicacion['lat']) != 0 && floatval($ubicacion['lng']) != 0);
                    $responseGps = [
                        'ubicacion'       => $ubicacion,
                        'tipogps'         => 'SIS GPS',
                        'status'          => $status,
                        'messageAp'       => $status ? 'Sin error' : 'Sin ubicación para mostrar',
                        'tiemporespuesta' => round((microtime(true) - $inicio) * 1000, 2),
                    ];
                    $resultados[] = $this->formatearResultadoGps($item, $responseGps);
                } else {
                    $ubicacion = [
                        'lat'        => 0,
                        'lng'        => 0,
                        'velocidad'  => null,
                        'imei'       => $item['imei'],
                        'deviceName' => null,
                        'mcType'     => null,
                        'datac'      => [],
                        'esDatoEmp'  => $item['esDatoEmp'],
                        'tipoEquipo' => $item['TipoEquipo'],
                    ];
                    $responseGps = [
                        'ubicacion'       => $ubicacion,
                        'tipogps'         => 'SIS GPS',
                        'status'          => false,
                        'messageAp'       => 'Sin ubicación para mostrar',
                        'tiemporespuesta' => round((microtime(true) - $inicio) * 1000, 2),
                    ];
                    $resultados[] = $this->formatearResultadoGps($item, $responseGps);
                }
            }
        }
    } catch (\Throwable $e) {
        Log::error('Error en consultarSisGpsGrupo (Naanix), intentando fallback SOAP', ['error' => $e->getMessage()]);

        // Fallback a SOAP heredado en caso de excepción general
        foreach ($items as $item) {
            try {
                $data = SISGPSTrait::sisGetLastPosition(
                    $credenciales['account'] ?? null,
                    $credenciales['appkey'] ?? null,
                    $item['imei']
                );

                $raw = $data->data['raw']->return ?? null;
                $ubicacionApi = $raw ? json_decode($raw, true) : [];

                $ubicacion = [
                    'lat'        => $ubicacionApi['Latitude'] ?? 0,
                    'lng'        => $ubicacionApi['Longitude'] ?? 0,
                    'velocidad'  => $ubicacionApi['Speed'] ?? null,
                    'imei'       => $ubicacionApi['ID'] ?? $item['imei'],
                    'deviceName' => $ubicacionApi['UnitType'] ?? null,
                    'mcType'     => $ubicacionApi['DataCommType'] ?? null,
                    'datac'      => $ubicacionApi,
                    'esDatoEmp'  => $item['esDatoEmp'],
                    'tipoEquipo' => $item['TipoEquipo'],
                ];

                $status = (floatval($ubicacion['lat']) != 0 && floatval($ubicacion['lng']) != 0);

                $responseGps = [
                    'ubicacion'       => $ubicacion,
                    'tipogps'         => 'SIS GPS',
                    'status'          => $status,
                    'messageAp'       => $status ? 'Sin error' : 'Sin ubicación para mostrar',
                    'tiemporespuesta' => round((microtime(true) - $inicio) * 1000, 2),
                ];

                $resultados[] = $this->formatearResultadoGps($item, $responseGps);
            } catch (\Throwable $soapEx) {
                $resultados[] = $this->formatearResultadoGps(
                    $item,
                    $this->gpsErrorResponse($item, 'SIS GPS', $soapEx, $inicio)
                );
            }
        }
    }

    return $resultados;
}
private function consultarTelcelGrupo(array $items, array $credenciales): array
{
    $resultados = [];
    $inicio = microtime(true);

    $username = $credenciales['username'] ?? ($credenciales['user'] ?? ($credenciales['email'] ?? null));
    $password = $credenciales['password'] ?? null;

    try {
        $lastMinutes = (int) config('services.TelcelGps.last_minutes', 30);
        $posicionesResp = TelcelGpsTrait::getLatestPositions($username, $password, '*', $lastMinutes);

        if (!$posicionesResp->success) {
            foreach ($items as $item) {
                $resultados[] = $this->formatearResultadoGps($item, [
                    'ubicacion' => [
                        'lat'        => 0,
                        'lng'        => 0,
                        'velocidad'  => null,
                        'imei'       => $item['imei'] ?? null,
                        'deviceName' => null,
                        'mcType'     => null,
                        'datac'      => $posicionesResp->data ?? null,
                        'esDatoEmp'  => $item['esDatoEmp'] ?? null,
                        'tipoEquipo' => $item['TipoEquipo'] ?? null,
                    ],
                    'tipogps'         => 'Telcel GPS',
                    'status'          => false,
                    'messageAp'       => $posicionesResp->message ?: 'Error al consultar Telcel GPS',
                    'tiemporespuesta' => round((microtime(true) - $inicio) * 1000, 2),
                ]);
            }

            return $resultados;
        }

        $porImei = [];
        $porUid = [];
        $porName = [];

        foreach ($posicionesResp->data as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $parsed = TelcelGpsTrait::extractPositionData($entry);
            if ($parsed['imei'] !== '') {
                $porImei[$parsed['imei']] = $entry;
            }
            if ($parsed['uid'] !== '') {
                $porUid[strtoupper($parsed['uid'])] = $entry;
            }
            if (!empty($parsed['deviceName'])) {
                $porName[TelcelGpsTrait::normalizeTelcelKey((string) $parsed['deviceName'])] = $entry;
            }
        }

        $unitListResp = null;

        foreach ($items as $item) {
            $imeiItem = trim((string) ($item['imei'] ?? ''));
            $uidKey = strtoupper($imeiItem);
            $equipoKey = TelcelGpsTrait::normalizeTelcelKey((string) ($item['equipo'] ?? ''));
            $placasKey = TelcelGpsTrait::normalizeTelcelKey((string) ($item['placas'] ?? ''));

            $entry = ($imeiItem !== '' && isset($porImei[$imeiItem]))
                ? $porImei[$imeiItem]
                : (($uidKey !== '' && isset($porUid[$uidKey]))
                    ? $porUid[$uidKey]
                    : (($equipoKey !== '' && isset($porName[$equipoKey]))
                        ? $porName[$equipoKey]
                        : (($placasKey !== '' && isset($porName[$placasKey]))
                            ? $porName[$placasKey]
                            : null)));

            // Fallback: si no reportó en la ventana reciente, buscar Uid en catálogo y consultar última posición sin filtro de tiempo
            if (!$entry) {
                if ($unitListResp === null) {
                    $unitListResp = TelcelGpsTrait::getUnitList($username, $password);
                }

                $targetUid = null;
                if ($unitListResp->success && is_array($unitListResp->data)) {
                    $unitMatch = ($imeiItem !== '' && isset($unitListResp->data['map_por_imei'][$imeiItem]))
                        ? $unitListResp->data['map_por_imei'][$imeiItem]
                        : (($uidKey !== '' && isset($unitListResp->data['map_por_uid'][$uidKey]))
                            ? $unitListResp->data['map_por_uid'][$uidKey]
                            : (($equipoKey !== '' && isset($unitListResp->data['map_por_name'][$equipoKey]))
                                ? $unitListResp->data['map_por_name'][$equipoKey]
                                : (($placasKey !== '' && isset($unitListResp->data['map_por_name'][$placasKey]))
                                    ? $unitListResp->data['map_por_name'][$placasKey]
                                    : null)));

                    $targetUid = is_array($unitMatch) ? ($unitMatch['Uid'] ?? $unitMatch['uid'] ?? null) : null;
                }

                if (!empty($targetUid)) {
                    $singleResp = TelcelGpsTrait::getLatestPositions($username, $password, (string) $targetUid, null);
                    if ($singleResp->success && !empty($singleResp->data) && is_array($singleResp->data[0] ?? null)) {
                        $entry = $singleResp->data[0];
                    }
                }
            }

            if ($entry) {
                $p = TelcelGpsTrait::extractPositionData($entry);
                $ubicacion = [
                    'lat'        => $p['lat'],
                    'lng'        => $p['lng'],
                    'velocidad'  => $p['velocidad'],
                    'imei'       => $p['imei'] !== '' ? $p['imei'] : $imeiItem,
                    'deviceName' => $p['deviceName'] ?? 'Telcel GPS',
                    'mcType'     => $p['heading'],
                    'timestamp'  => $p['timestamp'],
                    'address'    => $p['address'],
                    'datac'      => $entry,
                    'esDatoEmp'  => $item['esDatoEmp'] ?? null,
                    'tipoEquipo' => $item['TipoEquipo'] ?? null,
                ];

                $status = (floatval($ubicacion['lat']) != 0 && floatval($ubicacion['lng']) != 0);

                $resultados[] = $this->formatearResultadoGps($item, [
                    'ubicacion'       => $ubicacion,
                    'tipogps'         => 'Telcel GPS',
                    'status'          => $status,
                    'messageAp'       => $status ? 'Sin error' : 'Sin ubicación para mostrar',
                    'tiemporespuesta' => round((microtime(true) - $inicio) * 1000, 2),
                ]);
            } else {
                $resultados[] = $this->formatearResultadoGps($item, [
                    'ubicacion' => [
                        'lat'        => 0,
                        'lng'        => 0,
                        'velocidad'  => null,
                        'imei'       => $imeiItem,
                        'deviceName' => null,
                        'mcType'     => null,
                        'datac'      => [],
                        'esDatoEmp'  => $item['esDatoEmp'] ?? null,
                        'tipoEquipo' => $item['TipoEquipo'] ?? null,
                    ],
                    'tipogps'         => 'Telcel GPS',
                    'status'          => false,
                    'messageAp'       => 'Sin ubicación para mostrar',
                    'tiemporespuesta' => round((microtime(true) - $inicio) * 1000, 2),
                ]);
            }
        }
    } catch (\Throwable $e) {
        foreach ($items as $item) {
            $resultados[] = $this->formatearResultadoGps(
                $item,
                $this->gpsErrorResponse($item, 'Telcel GPS', $e, $inicio)
            );
        }
    }

    return $resultados;
}

private function consultarSitrackGrupo(array $items, array $credenciales): array
{
    $resultados = [];
    $inicio = microtime(true);

    $username = $credenciales['username'] ?? ($credenciales['user'] ?? ($credenciales['email'] ?? null));
    $password = $credenciales['password'] ?? null;

    try {
        $posicionesResp = SitrackGpsTrait::getLatestReports($username, $password);

        if (!$posicionesResp->success) {
            foreach ($items as $item) {
                $resultados[] = $this->formatearResultadoGps($item, [
                    'ubicacion' => [
                        'lat'        => 0,
                        'lng'        => 0,
                        'velocidad'  => null,
                        'imei'       => $item['imei'] ?? null,
                        'deviceName' => null,
                        'mcType'     => null,
                        'datac'      => $posicionesResp->data ?? null,
                        'esDatoEmp'  => $item['esDatoEmp'] ?? null,
                        'tipoEquipo' => $item['TipoEquipo'] ?? null,
                    ],
                    'tipogps'         => 'Sitrack GPS',
                    'status'          => false,
                    'messageAp'       => $posicionesResp->message ?: 'Error al consultar Sitrack GPS',
                    'tiemporespuesta' => round((microtime(true) - $inicio) * 1000, 2),
                ]);
            }

            return $resultados;
        }

        $porDeviceId = [];
        $porAssetId = [];
        $porHolderId = [];
        $porAssetName = [];

        foreach ($posicionesResp->data as $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $parsed = SitrackGpsTrait::extractPositionData($entry);
            if ($parsed['deviceId'] !== '') {
                $porDeviceId[SitrackGpsTrait::normalizeSitrackKey($parsed['deviceId'])] = $entry;
            }
            if ($parsed['assetId'] !== '') {
                $porAssetId[SitrackGpsTrait::normalizeSitrackKey($parsed['assetId'])] = $entry;
            }
            if ($parsed['holderId'] !== '') {
                $porHolderId[SitrackGpsTrait::normalizeSitrackKey($parsed['holderId'])] = $entry;
            }
            if ($parsed['assetName'] !== '') {
                $porAssetName[SitrackGpsTrait::normalizeSitrackKey($parsed['assetName'])] = $entry;
            }
        }

        foreach ($items as $item) {
            $imeiKey = SitrackGpsTrait::normalizeSitrackKey((string) ($item['imei'] ?? ''));
            $placasKey = SitrackGpsTrait::normalizeSitrackKey((string) ($item['placas'] ?? ''));
            $equipoKey = SitrackGpsTrait::normalizeSitrackKey((string) ($item['equipo'] ?? ''));

            $candidatos = array_values(array_unique(array_filter([$imeiKey, $placasKey, $equipoKey])));
            $entry = null;

            foreach ($candidatos as $key) {
                $entry = $porDeviceId[$key]
                    ?? $porAssetId[$key]
                    ?? $porHolderId[$key]
                    ?? $porAssetName[$key]
                    ?? null;
                if ($entry !== null) {
                    break;
                }
            }

            if ($entry) {
                $p = SitrackGpsTrait::extractPositionData($entry);
                $deviceName = $p['assetName'] !== ''
                    ? $p['assetName']
                    : ($p['assetId'] !== '' ? $p['assetId'] : 'Sitrack GPS');

                $ubicacion = [
                    'lat'        => $p['lat'],
                    'lng'        => $p['lng'],
                    'velocidad'  => $p['velocidad'],
                    'imei'       => $p['deviceId'] !== '' ? $p['deviceId'] : ($item['imei'] ?? null),
                    'deviceName' => $deviceName,
                    'mcType'     => $p['heading'],
                    'timestamp'  => $p['timestamp'],
                    'address'    => $p['address'],
                    'datac'      => $entry,
                    'esDatoEmp'  => $item['esDatoEmp'] ?? null,
                    'tipoEquipo' => $item['TipoEquipo'] ?? null,
                ];

                $status = $p['positionReliable'] && (floatval($ubicacion['lat']) != 0 && floatval($ubicacion['lng']) != 0);
                $messageAp = $status
                    ? 'Sin error'
                    : (!$p['positionReliable']
                        ? 'Posición GPS no confiable (gpsValidity >= 90)'
                        : 'Sin ubicación para mostrar');

                $resultados[] = $this->formatearResultadoGps($item, [
                    'ubicacion'       => $ubicacion,
                    'tipogps'         => 'Sitrack GPS',
                    'status'          => $status,
                    'messageAp'       => $messageAp,
                    'tiemporespuesta' => round((microtime(true) - $inicio) * 1000, 2),
                ]);
            } else {
                $resultados[] = $this->formatearResultadoGps($item, [
                    'ubicacion' => [
                        'lat'        => 0,
                        'lng'        => 0,
                        'velocidad'  => null,
                        'imei'       => $item['imei'] ?? null,
                        'deviceName' => null,
                        'mcType'     => null,
                        'datac'      => [],
                        'esDatoEmp'  => $item['esDatoEmp'] ?? null,
                        'tipoEquipo' => $item['TipoEquipo'] ?? null,
                    ],
                    'tipogps'         => 'Sitrack GPS',
                    'status'          => false,
                    'messageAp'       => 'Sin ubicación para mostrar',
                    'tiemporespuesta' => round((microtime(true) - $inicio) * 1000, 2),
                ]);
            }
        }
    } catch (\Throwable $e) {
        foreach ($items as $item) {
            $resultados[] = $this->formatearResultadoGps(
                $item,
                $this->gpsErrorResponse($item, 'Sitrack GPS', $e, $inicio)
            );
        }
    }

    return $resultados;
}
private function gpsErrorResponse(array $item, string $nombreGps, \Throwable $e, float $inicio): array
{
    return [
        'ubicacion' => [
            'lat' => 0,
            'lng' => 0,
            'velocidad' => null,
            'imei' => $item['imei'],
            'deviceName' => null,
            'mcType' => null,
            'datac' => null,
            'esDatoEmp' => $item['esDatoEmp'],
            'tipoEquipo' => $item['TipoEquipo'],
        ],
        'tipogps' => $nombreGps,
        'status' => false,
        'messageAp' => $e->getMessage(),
        'tiemporespuesta' => round((microtime(true) - $inicio) * 1000, 2),
    ];
}
private function formatearResultadoGps(array $item, array $responseGps): array
{
    return [
        'contenedor' => $item['contenedor'],
        'contenedorB' => $item['contenedorB'] ?? null,
        'ubicacion' => $responseGps['ubicacion'],
        'id_contenendor' => $item['id_contenendor'],
        'id_grupo' => $item['id_grupo'] ?? null,
        'tipogps' => $responseGps['tipogps'],
        'EquipoBD' => $item['equipo'],
        'value' => $item['value'],
        'tiemporespuesta' => $responseGps['tiemporespuesta'],
        'messageAp' => $responseGps['messageAp'],
        'status' => $responseGps['status'],
        'new_id' => $item['gps_company_id'],
        'TipoEquipo' => $item['TipoEquipo'],
        'transportista_nombre' => $item['transportista_nombre'] ?? null,
        'grupo_tipo' => $item['grupo_tipo'] ?? null,

    ];
}



public function consultarEquiposGps(array $items): array
{

log::info('Preparando grupos equipos para consulta GPS', [
    'items' => $items,
]);
    $grupos = [];

    foreach ($items as $item) {
        ksort($item['credenciales']);

        $grupoKey = md5(json_encode([
            'tipoGps' => $item['tipoGps'],
            'credenciales' => $item['credenciales'],
        ]));

        $grupos[$grupoKey]['tipoGps'] = $item['tipoGps'];
        $grupos[$grupoKey]['credenciales'] = $item['credenciales'];
        $grupos[$grupoKey]['items'][] = [
            'contenedor' => null,
            'contenedorB' => null,
            'imei' => $item['imei'],
            'id_contenendor' => $item['id'],
            'tipoGps' => $item['tipoGps'],
            'credenciales' => $item['credenciales'],
            'placas' => $item['placas'],
            'TipoEquipo' => $item['tipo'],
            'esDatoEmp' => true,
            'equipo' => $item['equipo'],
            'value' => null,
            'gps_company_id' => $item['gps_company_id'],
        ];
    }

    log::info('Grupos preparados para consulta GPS', [
        'grupos' => $grupos,
    ]);

    return $this->consultarGpsPorGrupos($grupos);
}

public function consultarGps(
    $tipoGps,
    $credenciales,
    $imei,
    $placas = null,
    $TipoEquipo = null,
    $esDatoEmp = false
) {

    $ubicacion = [
        'lat' => 0,
        'lng' => 0,
        'velocidad' => null,
        'imei' => $imei,
        'deviceName' => null,
        'mcType' => null,
        'datac' => null,
        'esDatoEmp' => $esDatoEmp,
        'tipoEquipo' => $TipoEquipo
    ];

    $tipoGpsresponse = '';
    $messageError = 'Sin error';
    $status = false;

    $inicio = microtime(true);

    try {

        $provider = GpsCompany::resolveIdentifier($tipoGps);

        switch ($provider) {

            case GpsCompany::IDENTIFIER_GLOBAL: // ok refactor grupo

                $data = GlobalGps::getDeviceRealTimeLocation(
                    $imei,
                    $credenciales['appkey'] ?? null,
                    $credenciales['account'] ?? null
                );

              //  dd( $data);
                $ubicacionApiResponse = $data->data ?? [];

                $ubicacion = [
                    'lat' => $ubicacionApiResponse['lat'] ?? 0,
                    'lng' => $ubicacionApiResponse['lng'] ?? 0,
                    'velocidad' => 0,
                    'imei' => $imei,
                    'deviceName' => '',
                    'mcType' => '',
                    'datac' => $data,
                    'esDatoEmp' => $esDatoEmp,
                    'tipoEquipo' => $TipoEquipo
                ];

                $tipoGpsresponse = "Global GPS";

            break;

            case GpsCompany::IDENTIFIER_SKYANGEL: // ok refactor grupo

                $accessToken = SkyAngel::getAccessToken(
                    $credenciales['email'] ?? null,
                    $credenciales['password'] ?? null
                );

                $response = SkyAngel::getLocation($accessToken);

                $ubicacionApiResponse = null;

                if ($response && $response->success && is_array($response->data)) {
                    foreach ($response->data as $item) {

                        if ((string)$item['imei'] === (string)$imei) {
                            $ubicacionApiResponse = $item;
                            break;
                        }

                    }
                }

                $track = $ubicacionApiResponse['tracks'][0] ?? null;

                $ubicacion = [
                    'lat' => $track['position']['latitude'] ?? 0,
                    'lng' => $track['position']['longitude'] ?? 0,
                    'velocidad' => $track['velocity']['groundSpeed'] ?? 0,
                    'imei' => $imei,
                    'deviceName' => $ubicacionApiResponse['economico'] ?? null,
                    'mcType' => '',
                    'datac' => $ubicacionApiResponse,
                    'esDatoEmp' => $esDatoEmp,
                    'tipoEquipo' => $TipoEquipo
                ];

                $tipoGpsresponse = "SkyAngel";

            break;

            case GpsCompany::IDENTIFIER_JIMI: // ok refactor grupo

                $data = JimiGpsTrait::callGpsApi(
                    'jimi.device.location.get',
                    $credenciales,
                    ['imeis' => $imei]
                );

                $ubicacionApi = collect($data['result'] ?? [])->first();

                $ubicacion = [
                    'lat' => $ubicacionApi['lat'] ?? 0,
                    'lng' => $ubicacionApi['lng'] ?? 0,
                    'velocidad' => $ubicacionApi['speed'] ?? null,
                    'imei' => $ubicacionApi['imei'] ?? null,
                    'deviceName' => $ubicacionApi['deviceName'] ?? null,
                    'mcType' => $ubicacionApi['mcType'] ?? null,
                    'datac' => $data,
                    'esDatoEmp' => $esDatoEmp,
                    'tipoEquipo' => $TipoEquipo
                ];

                $tipoGpsresponse = "Jimi";

            break;

            case GpsCompany::IDENTIFIER_LEGO:

                $data = LegoGps::getLocation($credenciales);

                $ubicacionApi = $data?->data[0] ?? null;

                $ubicacion = [
                    'lat' => $ubicacionApi['latitud'] ?? 0,
                    'lng' => $ubicacionApi['longitud'] ?? 0,
                    'velocidad' => $ubicacionApi['velocidad'] ?? null,
                    'imei' => $ubicacionApi['imei'] ?? null,
                    'deviceName' => $ubicacionApi['unidad'] ?? null,
                    'mcType' => '',
                    'datac' => $data,
                    'esDatoEmp' => $esDatoEmp,
                    'tipoEquipo' => $TipoEquipo
                ];

                $tipoGpsresponse = "Lego GPS";

            break;

            case GpsCompany::IDENTIFIER_TRACKER_MX:

                $data = GpsTrackerMXTrait::getMutiDevicePosition($credenciales);

               // $ubicacion['datac'] = $data;

                $eventos =  $data?->data ?? null;
               dd( $data ,$eventos,);

$ubicacionApi = collect($eventos)->first(function ($item) use ($imei) {

    return isset($item['deviceId']) &&
        (string)$item['deviceId'] === (string)$imei;

});

if ($ubicacionApi) {

    $ubicacion = [
        'lat' => $ubicacionApi['latitude'] ?? 0,
        'lng' => $ubicacionApi['longitude'] ?? 0,
        'velocidad' => $ubicacionApi['speed'] ?? null,
        'imei' => $imei,
        'deviceName' => $ubicacionApi['address'] ?? null,
        'mcType' => $ubicacionApi['course'] ?? null,
        'altitud' => $ubicacionApi['altitude'] ?? null,
        'timestamp' => $ubicacionApi['deviceTime'] ?? null,
        'datac' => $data,
        'esDatoEmp' => $esDatoEmp,
        'tipoEquipo' => $TipoEquipo
    ];

}

                $tipoGpsresponse = "Tracker GPS";

            break;

            case GpsCompany::IDENTIFIER_BEYOND:

                $data = BeyondGPSTrait::getLocation(
                    $credenciales['user'] ?? null,
                    $credenciales['password'] ?? null,
                    $credenciales['endpoint'] ?? null,
                );

                $eventos = $data?->data['events'] ?? [];

                $ubicacionApi = collect($eventos)->first(function ($item) use ($imei) {

                    return isset($item['IMEI']) &&
                        (string)$item['IMEI'] === (string)$imei;

                });

                if ($ubicacionApi) {

                    $ubicacion = [
                        'lat' => $ubicacionApi['Lat'] ?? 0,
                        'lng' => $ubicacionApi['Lon'] ?? 0,
                        'velocidad' => $ubicacionApi['Speed'] ?? null,
                        'imei' => $imei,
                        'deviceName' => $ubicacionApi['Alias'] ?? null,
                        'mcType' => $ubicacionApi['Course'] ?? null,
                        'datac' => $ubicacionApi,
                        'esDatoEmp' => $esDatoEmp,
                        'tipoEquipo' => $TipoEquipo
                    ];

                }

                $tipoGpsresponse = "Beyond";

            break;

            case GpsCompany::IDENTIFIER_WIALON: // ok refactor grupo

              $data = WialonGpsTrait::getloginLocation(
    $credenciales['token'] ?? null,
    $credenciales['SID'] ?? null
);

$items = $data?->data['items'] ?? [];

$placasBuscar = str_replace('-', '', strtoupper($placas));

$ubicacionApi = collect($items)->first(function ($item) use ($placasBuscar) {

    $unidad = str_replace(
        '-',
        '',
        strtoupper($item['unidad'] ?? '')
    );

    $placasUnidad = str_replace(
        '-',
        '',
        strtoupper($item['placas'] ?? '')
    );

    return
        str_contains($unidad, $placasBuscar)
        ||
        str_contains($placasUnidad, $placasBuscar);
});

if ($ubicacionApi) {

    $ubicacion = [
        'lat' => $ubicacionApi['latitud'] ?? 0,
        'lng' => $ubicacionApi['longitud'] ?? 0,
        'velocidad' => $ubicacionApi['velocidad'] ?? null,
        'imei' => $ubicacionApi['imei'] ?? $imei,
        'deviceName' => $ubicacionApi['unidad'] ?? null,
        'mcType' => $ubicacionApi['rumbo'] ?? null,
        'timestamp' => $ubicacionApi['timestamp'] ?? null,
        'datac' => $data,
        'esDatoEmp' => $esDatoEmp,
        'tipoEquipo' => $TipoEquipo
    ];
}

                $tipoGpsresponse = "Wialon";

            break;

            case GpsCompany::IDENTIFIER_SIS_NAANIX:

                $idCliente = !empty($credenciales['appkey'])
                    ? $credenciales['appkey']
                    : ($credenciales['account'] ?? ($credenciales['client_id'] ?? config('services.GPS_SIS_URL.client_id', 937184269)));

                // 1. Intentar con Naanix REST
                $data = NaanixGPSTrait::sisGetLastPosition(
                    $idCliente,
                    $credenciales['appkey'] ?? null,
                    $imei
                );

                // 2. Si no tuvo éxito, fallback a SOAP heredado
                if (!$data->success) {
                    $data = SISGPSTrait::sisGetLastPosition(
                        $credenciales['account'] ?? '',
                        $credenciales['appkey'] ?? '',
                        $imei
                    );
                }

                $raw = $data->data['raw'] ?? null;
                $ubicacionApi = [];

                if (is_object($raw) && isset($raw->return)) {
                    $ubicacionApi = json_decode($raw->return, true) ?: [];
                } elseif (is_object($raw)) {
                    $ubicacionApi = (array) $raw;
                } elseif (is_array($raw)) {
                    $ubicacionApi = $raw;
                }

                $ubicacion = [
                    'lat'        => (float) ($ubicacionApi['Latitude'] ?? ($ubicacionApi['Latitud'] ?? 0)),
                    'lng'        => (float) ($ubicacionApi['Longitude'] ?? ($ubicacionApi['Longitud'] ?? 0)),
                    'velocidad'  => (float) ($ubicacionApi['Speed'] ?? ($ubicacionApi['Velocidad'] ?? 0)),
                    'imei'       => $ubicacionApi['ID'] ?? ($ubicacionApi['DispositivoAsignado'] ?? $imei),
                    'deviceName' => $ubicacionApi['UnitType'] ?? ($ubicacionApi['Empresa'] ?? 'SIS GPS'),
                    'mcType'     => $ubicacionApi['DataCommType'] ?? ($ubicacionApi['Evento'] ?? null),
                    'datac'      => $ubicacionApi,
                    'esDatoEmp'  => $esDatoEmp,
                    'tipoEquipo' => $TipoEquipo
                ];

                $tipoGpsresponse = "SIS GPS";

            break;

            case GpsCompany::IDENTIFIER_TELCEL:

                $resTelcel = $this->consultarTelcelGrupo([
                    [
                        'contenedor'     => null,
                        'contenedorB'    => null,
                        'imei'           => $imei,
                        'id_contenendor' => null,
                        'tipoGps'        => $tipoGps,
                        'credenciales'   => $credenciales,
                        'placas'         => $placas,
                        'TipoEquipo'     => $TipoEquipo,
                        'esDatoEmp'      => $esDatoEmp,
                        'equipo'         => $placas,
                        'value'          => null,
                        'gps_company_id' => null,
                    ],
                ], $credenciales);

                if (!empty($resTelcel[0]['ubicacion'])) {
                    $ubicacion = $resTelcel[0]['ubicacion'];
                    $messageError = $resTelcel[0]['messageAp'] ?? $messageError;
                }

                $tipoGpsresponse = "Telcel GPS";

            break;

            case GpsCompany::IDENTIFIER_SITRACK:

                $resSitrack = $this->consultarSitrackGrupo([
                    [
                        'contenedor'     => null,
                        'contenedorB'    => null,
                        'imei'           => $imei,
                        'id_contenendor' => null,
                        'tipoGps'        => $tipoGps,
                        'credenciales'   => $credenciales,
                        'placas'         => $placas,
                        'TipoEquipo'     => $TipoEquipo,
                        'esDatoEmp'      => $esDatoEmp,
                        'equipo'         => $placas,
                        'value'          => null,
                        'gps_company_id' => null,
                    ],
                ], $credenciales);

                if (!empty($resSitrack[0]['ubicacion'])) {
                    $ubicacion = $resSitrack[0]['ubicacion'];
                    $messageError = $resSitrack[0]['messageAp'] ?? $messageError;
                }

                $tipoGpsresponse = "Sitrack GPS";

            break;

            default:

                $messageError = 'No encontrado el servicio GPS';

            break;
        }

        if (
            floatval($ubicacion['lat']) != 0 &&
            floatval($ubicacion['lng']) != 0
        ) {
            $status = true;
        } else {
            $messageError = 'Sin ubicación para mostrar';
        }

    } catch (\Exception $e) {

        $messageError = $e->getMessage();
        $status = false;

    }

    $fin = microtime(true);

    $tiempoRespuesta = round(($fin - $inicio) * 1000, 2);

    return [
        'ubicacion' => $ubicacion,
        'tipogps' => $tipoGpsresponse,
        'status' => $status,
        'messageAp' => $messageError,
        'tiemporespuesta' => $tiempoRespuesta,
    ];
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
            ->leftJoin('equipos as eq_chasis_b', 'eq_chasis_b.id', '=', 'asignaciones.id_chasis2')

            ->select(
                'docum_cotizacion.id as id_contenedor',
                'docum_cotizacion.id_cotizacion as id_cotizacion_doc',
                'asignaciones.id',
                'asignaciones.id_camion',
                'asignaciones.id_chasis',
                'asignaciones.id_chasis2',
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

                'eq_chasis_b.imei as imei_chasis_b',
                'eq_chasis_b.id_equipo as id_equipo_chasis_b',
                'eq_chasis_b.placas as placas_chasis_b',
                'eq_chasis_b.usar_config_global as usar_config_global_chasis_b',
                'eq_chasis_b.gps_company_id as gps_company_id_chasis_b',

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

                'asig.imei_chasis_b',
                'asig.id_equipo_chasis_b',
                'asig.placas_chasis_b',
                'asig.usar_config_global_chasis_b',
                'asig.gps_company_id_chasis_b',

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
                $TipoEquipo = 'Chasis A';
                $placas = $datosAll?->placas_chasis;
                $tipoConfig = $datosAll?->usar_config_global_chasis;
                $id_equipoUnic = $datosAll?->id_chasis;
                $gps_company_id = $datosAll?->gps_company_id_chasis;


            } elseif ($imei === $datosAll?->imei_chasis_b) {
                // Chasis B
                $Equipo = $datosAll?->id_equipo_chasis_b;
                $TipoEquipo = 'Chasis B';
                $placas = $datosAll?->placas_chasis_b;
                $tipoConfig = $datosAll?->usar_config_global_chasis_b;
                $id_equipoUnic = $datosAll?->id_chasis2;
                $gps_company_id = $datosAll?->gps_company_id_chasis_b;
            }

            if ($RFCContenedor === 'buscarEmpresaRFC') {
                //buscamos el rfc de la empresa o del proveedor de forma segura
                $cotizaciones = DB::table('cotizaciones')
                    ->join('docum_cotizacion', 'docum_cotizacion.id_cotizacion', '=', 'cotizaciones.id')
                    ->leftJoin('proveedores', 'proveedores.id', '=', 'cotizaciones.id_proveedor')
                    ->leftJoin('empresas', 'empresas.id', '=', 'cotizaciones.id_empresa')
                    ->select(DB::raw('COALESCE(proveedores.rfc, empresas.rfc) as rfc'))
                    ->where('docum_cotizacion.num_contenedor', '=', $num_Contenendor)
                    ->first();

                $RFCContenedor = $cotizaciones?->rfc ?? 'desconocido';
            }
           //  dd($datosAll, $imei);

            return   $RFCContenedor . '|'. $Equipo . '|'.  $empresaIdRastreo .'|'. $TipoEquipo.'|'. $gps_company_id.'|'.$tipoviaje.'|'.$placas.'|'.$tipo_camion_rev.'|'.$tipoConfig.'|'.$id_equipoUnic;


        }

    }




}
