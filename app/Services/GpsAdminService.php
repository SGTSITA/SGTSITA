<?php

namespace App\Services;

use App\Models\Equipo;
use App\Models\GpsCompany;
use App\Models\GpsCompanyProveedor;
use App\Traits\BeyondGPSTrait;
use App\Traits\GlobalGpsTrait;
use App\Traits\GpsTrackerMXTrait;
use App\Traits\JimiGpsTrait;
use App\Traits\LegoGpsTrait;
use App\Traits\NaanixGPSTrait;
use App\Traits\SISGPSTrait;
use App\Traits\SkyAngelGpsTrait;
use App\Traits\TelcelGpsTrait;
use App\Traits\SitrackGpsTrait;
use App\Traits\WialonGpsTrait;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Throwable;

class GpsAdminService
{
    private const SECRET_KEYS = [
        'appkey',
        'app_key',
        'key',
        'password',
        'pass',
        'secret',
        'appsecret',
        'token',
        'accesstoken',
        'access_token',
        'sessionid',
        'session_id',
        'sid',
        'x_access_token',
    ];

    public function __construct(
        private readonly UbicacionService $ubicacionService
    ) {
    }

    /**
     * Retorna catálogo de compañías GPS para poblar filtros iniciales de la vista.
     */
    public function obtenerCompaniasGps(): array
    {
        return GpsCompany::withTrashed()
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'identifier', 'url_conexion', 'icono', 'deleted_at'])
            ->map(function (GpsCompany $c) {
                return [
                    'id'         => $c->id,
                    'nombre'     => $c->nombre,
                    'identifier' => $c->resolved_identifier,
                    'url'        => $c->url_conexion,
                    'icono'      => $c->icono,
                    'activo'     => is_null($c->deleted_at),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Obtiene KPIs, estado de rate-limit Global GPS, listado de cuentas globales (/gps/setup)
     * y listado de equipos personalizados (/equipos-gps/index) con filtros aplicados.
     */
    public function obtenerResumenYListados(array $filtros = []): array
    {
        $gpsCompanyId = !empty($filtros['gps_company_id']) ? (int) $filtros['gps_company_id'] : null;
        $estadoFiltro = trim((string) ($filtros['estado'] ?? ''));
        $busqueda = mb_strtolower(trim((string) ($filtros['q'] ?? '')));

        $tokensGlobalFile = $this->leerTokensGlobalArchivo();
        $companias = GpsCompany::withTrashed()->get()->keyBy('id');

        // 1. Cuentas Globales (/gps/setup -> gps_company_proveedores)
        $usuariosPorProveedor = DB::table('user_proveedores as up')
            ->join('users as u', 'u.id', '=', 'up.user_id')
            ->select('up.proveedor_id', 'u.name', 'u.email')
            ->get()
            ->groupBy('proveedor_id');

        $queryGlobales = DB::table('gps_company_proveedores as gcp')
            ->leftJoin('proveedores as p', 'p.id', '=', 'gcp.id_proveedor')
            ->leftJoin('empresas as e', 'e.id', '=', 'gcp.id_empresa')
            ->leftJoin('gps_company as gc', 'gc.id', '=', 'gcp.id_gps_company')
            ->select(
                'gcp.id',
                'gcp.id_gps_company',
                'gcp.id_proveedor',
                'gcp.id_empresa',
                'gcp.estado',
                'gcp.account_info',
                'gcp.updated_at',
                'p.nombre as proveedor_nombre',
                'e.nombre as empresa_nombre',
                'gc.nombre as gps_nombre',
                'gc.identifier as gps_identifier',
                'gc.url_conexion as gps_url'
            )
            ->when($gpsCompanyId, fn ($q) => $q->where('gcp.id_gps_company', $gpsCompanyId))
            ->orderByDesc('gcp.updated_at');

        $globales = [];
        foreach ($queryGlobales->get() as $row) {
            $credenciales = $this->decodificarCredenciales($row->account_info);
            $identifier = GpsCompany::resolveIdentifier(
                $row->gps_identifier ?: $row->gps_url,
                $row->id_gps_company ? (int) $row->id_gps_company : null
            );
            $cuentaPublica = $this->extraerCuentaPublica($credenciales);
            $tokenInfo = $this->resolverEstadoToken($identifier, $credenciales, $tokensGlobalFile);

            $usuarios = ($usuariosPorProveedor->get($row->id_proveedor) ?? collect())
                ->map(fn ($u) => trim(($u->name ?? '') . ($u->email ? " ({$u->email})" : '')))
                ->filter()
                ->values()
                ->all();

            $item = [
                'id'               => (int) $row->id,
                'origen'           => 'global',
                'gps_company_id'   => (int) $row->id_gps_company,
                'gps_nombre'       => $row->gps_nombre ?: ($companias[$row->id_gps_company]->nombre ?? 'N/A'),
                'gps_identifier'   => $identifier,
                'proveedor_id'     => (int) $row->id_proveedor,
                'proveedor'        => $row->proveedor_nombre ?: "Proveedor #{$row->id_proveedor}",
                'empresa'          => $row->empresa_nombre ?: ($row->id_empresa ? "Empresa #{$row->id_empresa}" : 'Sin empresa'),
                'usuarios'         => $usuarios,
                'cuenta_publica'   => $cuentaPublica,
                'estado_bd'        => (int) $row->estado === 1,
                'token_vigente'    => $tokenInfo['vigente'],
                'token_detalle'    => $tokenInfo['detalle'],
                'updated_at'       => (string) $row->updated_at,
            ];

            if (!$this->cumpleFiltrosComunes($item, $estadoFiltro, $busqueda)) {
                continue;
            }

            $globales[] = $item;
        }

        // 2. Equipos con configuración personalizada (/equipos-gps/index -> equipos.usar_config_global = 0)
        $queryEquipos = DB::table('equipos as eq')
            ->leftJoin('users as u', 'u.id', '=', 'eq.user_id')
            ->leftJoin('empresas as e', 'e.id', '=', 'eq.id_empresa')
            ->leftJoin('gps_company as gc', 'gc.id', '=', 'eq.gps_company_id')
            ->where('eq.usar_config_global', 0)
            ->whereNotNull('eq.credenciales_gps')
            ->where('eq.credenciales_gps', '!=', '')
            ->select(
                'eq.id',
                'eq.id_equipo',
                'eq.placas',
                'eq.imei',
                'eq.tipo',
                'eq.gps_company_id',
                'eq.credenciales_gps',
                'eq.updated_at',
                'u.name as usuario_nombre',
                'u.email as usuario_email',
                'e.nombre as empresa_nombre',
                'gc.nombre as gps_nombre',
                'gc.identifier as gps_identifier',
                'gc.url_conexion as gps_url'
            )
            ->when($gpsCompanyId, fn ($q) => $q->where('eq.gps_company_id', $gpsCompanyId))
            ->orderByDesc('eq.updated_at');

        $equipos = [];
        foreach ($queryEquipos->get() as $row) {
            $credenciales = $this->decodificarCredenciales($row->credenciales_gps);
            $identifier = GpsCompany::resolveIdentifier(
                $row->gps_identifier ?: $row->gps_url,
                $row->gps_company_id ? (int) $row->gps_company_id : null
            );
            $cuentaPublica = $this->extraerCuentaPublica($credenciales);
            $tokenInfo = $this->resolverEstadoToken($identifier, $credenciales, $tokensGlobalFile);

            $usuarioLabel = trim(($row->usuario_nombre ?? '') . ($row->usuario_email ? " ({$row->usuario_email})" : ''));

            $item = [
                'id'               => (int) $row->id,
                'origen'           => 'equipo',
                'gps_company_id'   => (int) $row->gps_company_id,
                'gps_nombre'       => $row->gps_nombre ?: 'N/A',
                'gps_identifier'   => $identifier,
                'id_equipo'        => $row->id_equipo ?: "Equipo #{$row->id}",
                'tipo'             => $row->tipo ?: '-',
                'placas'           => $row->placas ?: '-',
                'imei'             => $row->imei ?: '-',
                'usuario'          => $usuarioLabel !== '' ? $usuarioLabel : 'Sin usuario',
                'empresa'          => $row->empresa_nombre ?: 'Sin empresa',
                'cuenta_publica'   => $cuentaPublica,
                'estado_bd'        => true,
                'token_vigente'    => $tokenInfo['vigente'],
                'token_detalle'    => $tokenInfo['detalle'],
                'updated_at'       => (string) $row->updated_at,
            ];

            if (!$this->cumpleFiltrosComunes($item, $estadoFiltro, $busqueda)) {
                continue;
            }

            $equipos[] = $item;
        }

        // 3. Estado del rate-limit de Global GPS
        $authHits = Cache::get('gps:globalgps:auth_timestamps', []);
        if (!is_array($authHits)) {
            $authHits = [];
        }
        $now = time();
        $authHitsRecientes = array_values(array_filter(
            $authHits,
            static fn ($ts) => is_numeric($ts) && ($now - (int) $ts) < 65
        ));

        return [
            'kpis' => [
                'total_globales'          => count($globales),
                'globales_con_token'      => count(array_filter($globales, fn ($g) => $g['token_vigente'])),
                'total_equipos'           => count($equipos),
                'equipos_con_token'       => count(array_filter($equipos, fn ($e) => $e['token_vigente'])),
                'global_auth_cooldown'    => Cache::has('gps:globalgps:auth_cooldown'),
                'global_auth_hits_minuto' => count($authHitsRecientes),
                'global_auth_limite'      => 2,
            ],
            'globales' => $globales,
            'equipos'  => $equipos,
        ];
    }

    /**
     * Ejecuta una prueba de conexión en tiempo real contra el proveedor GPS configurado
     * (cuenta global o equipo personalizado) devolviendo tiempo, estatus y payload sanitizado.
     */
    public function probarConexion(string $origen, int $registroId, bool $forzarRefresh = false): array
    {
        $inicio = microtime(true);

        try {
            if ($origen === 'global') {
                $registro = GpsCompanyProveedor::findOrFail($registroId);
                $gpsCompany = GpsCompany::withTrashed()->find($registro->id_gps_company);
                $identifier = $gpsCompany?->resolved_identifier
                    ?? GpsCompany::resolveIdentifier(null, (int) $registro->id_gps_company);
                $credenciales = $this->decodificarCredenciales($registro->account_info);

                $resultado = $this->ejecutarPruebaProveedor($identifier, $credenciales, $forzarRefresh);

                return [
                    'success'        => $resultado['success'],
                    'origen'         => 'global',
                    'gps_nombre'     => $gpsCompany?->nombre ?? 'Desconocido',
                    'gps_identifier' => $identifier,
                    'cuenta_publica' => $this->extraerCuentaPublica($credenciales),
                    'http_status'    => $resultado['status'],
                    'tiempo_ms'      => round((microtime(true) - $inicio) * 1000, 2),
                    'message'        => $resultado['message'],
                    'coordenadas'    => null,
                    'payload'        => $this->sanitizarPayload($resultado['payload']),
                ];
            }

            // Origen: equipo personalizado
            $equipo = Equipo::findOrFail($registroId);
            $gpsCompany = GpsCompany::withTrashed()->find($equipo->gps_company_id);
            $identifier = $gpsCompany?->resolved_identifier
                ?? GpsCompany::resolveIdentifier(null, (int) $equipo->gps_company_id);
            $credenciales = $this->decodificarCredenciales($equipo->credenciales_gps);

            if (empty($credenciales)) {
                return [
                    'success'        => false,
                    'origen'         => 'equipo',
                    'gps_nombre'     => $gpsCompany?->nombre ?? 'Desconocido',
                    'gps_identifier' => $identifier,
                    'cuenta_publica' => '-',
                    'http_status'    => 400,
                    'tiempo_ms'      => round((microtime(true) - $inicio) * 1000, 2),
                    'message'        => 'El equipo no cuenta con credenciales personalizadas guardadas.',
                    'coordenadas'    => null,
                    'payload'        => [],
                ];
            }

            // Si tiene IMEI, consultamos ubicación en tiempo real a través de UbicacionService
            if (!empty($equipo->imei) && $identifier) {
                if ($forzarRefresh) {
                    $this->ejecutarPruebaProveedor($identifier, $credenciales, true);
                }

                $respuestas = $this->ubicacionService->consultarEquiposGps([
                    [
                        'id'             => $equipo->id,
                        'equipo'         => $equipo->id_equipo,
                        'imei'           => $equipo->imei,
                        'placas'         => $equipo->placas,
                        'tipoGps'        => $identifier,
                        'tipo'           => $equipo->tipo,
                        'gps_company_id' => $equipo->gps_company_id,
                        'credenciales'   => $credenciales,
                    ],
                ]);

                $res = $respuestas[0] ?? [];
                $ubi = $res['ubicacion'] ?? null;
                $ok = (bool) ($res['status'] ?? false);

                return [
                    'success'        => $ok,
                    'origen'         => 'equipo',
                    'gps_nombre'     => $gpsCompany?->nombre ?? 'Desconocido',
                    'gps_identifier' => $identifier,
                    'cuenta_publica' => $this->extraerCuentaPublica($credenciales),
                    'equipo'         => $equipo->id_equipo,
                    'imei'           => $equipo->imei,
                    'http_status'    => $ok ? 200 : 422,
                    'tiempo_ms'      => round((microtime(true) - $inicio) * 1000, 2),
                    'message'        => $ok ? 'Equipo en línea y respondiendo coordenadas' : ($res['messageAp'] ?? 'Sin señal / sin ubicación'),
                    'coordenadas'    => ($ubi && (!empty($ubi['lat']) || !empty($ubi['lng']))) ? [
                        'lat'       => $ubi['lat'] ?? null,
                        'lng'       => $ubi['lng'] ?? null,
                        'velocidad' => $ubi['velocidad'] ?? null,
                        'timestamp' => $ubi['timestamp'] ?? null,
                        'address'   => $ubi['address'] ?? null,
                    ] : null,
                    'payload'        => $this->sanitizarPayload($res),
                ];
            }

            $resultado = $this->ejecutarPruebaProveedor($identifier, $credenciales, $forzarRefresh);

            return [
                'success'        => $resultado['success'],
                'origen'         => 'equipo',
                'gps_nombre'     => $gpsCompany?->nombre ?? 'Desconocido',
                'gps_identifier' => $identifier,
                'cuenta_publica' => $this->extraerCuentaPublica($credenciales),
                'equipo'         => $equipo->id_equipo,
                'imei'           => $equipo->imei,
                'http_status'    => $resultado['status'],
                'tiempo_ms'      => round((microtime(true) - $inicio) * 1000, 2),
                'message'        => $resultado['message'],
                'coordenadas'    => null,
                'payload'        => $this->sanitizarPayload($resultado['payload']),
            ];
        } catch (Throwable $e) {
            return [
                'success'        => false,
                'origen'         => $origen,
                'gps_nombre'     => '-',
                'gps_identifier' => null,
                'cuenta_publica' => '-',
                'http_status'    => 500,
                'tiempo_ms'      => round((microtime(true) - $inicio) * 1000, 2),
                'message'        => $e->getMessage(),
                'coordenadas'    => null,
                'payload'        => ['exception' => get_class($e), 'message' => $e->getMessage()],
            ];
        }
    }

    /**
     * Lee de forma segura (desde el final del archivo, máx. 2MB) las líneas de log
     * relacionadas con GPS, filtradas por proveedor, nivel y búsqueda, con secretos enmascarados.
     */
    public function leerLogsGps(array $filtros = []): array
    {
        $proveedor = strtolower(trim((string) ($filtros['proveedor'] ?? '')));
        $nivel = strtoupper(trim((string) ($filtros['nivel'] ?? '')));
        $busqueda = mb_strtolower(trim((string) ($filtros['q'] ?? '')));
        $limite = (int) ($filtros['limite'] ?? 150);
        $limite = max(20, min(500, $limite));

        $logPath = $this->resolverArchivoLogActivo();
        if (!$logPath || !is_readable($logPath)) {
            return [
                'archivo' => null,
                'tamano_mb' => 0,
                'lineas' => [],
            ];
        }

        $sizeBytes = filesize($logPath) ?: 0;
        $maxReadBytes = 2 * 1024 * 1024; // 2 MB desde el final para proteger RAM
        $contenido = '';

        $fp = @fopen($logPath, 'rb');
        if ($fp !== false) {
            if ($sizeBytes > $maxReadBytes) {
                fseek($fp, -$maxReadBytes, SEEK_END);
                fgets($fp); // descartar primera línea parcial
            }
            $contenido = stream_get_contents($fp) ?: '';
            fclose($fp);
        }

        $rawLines = preg_split('/\r\n|\r|\n/', $contenido) ?: [];
        $rawLines = array_reverse($rawLines);

        $keywordsGps = [
            'global gps', 'globalgps', 'iopgps', 'telcel', '3dtracking',
            'wialon', 'skyangel', 'jimi', 'beyond', 'naanix', 'sis gps',
            'lego gps', 'tracker', 'rastreo', 'gps ',
        ];

        $providerPatterns = [
            'global_gps'   => ['global gps', 'globalgps', 'iopgps'],
            'telcel_gps'   => ['telcel', '3dtracking', 'tecnologistik'],
            'wialon_gps'   => ['wialon'],
            'skyangel_gps' => ['skyangel'],
            'jimi_gps'     => ['jimi'],
            'beyond_gps'   => ['beyond'],
            'sis_naanix'   => ['naanix', 'sis gps', 'rastreogps'],
            'lego_gps'     => ['lego'],
            'tracker_mx'   => ['tracker'],
        ];

        $resultado = [];
        foreach ($rawLines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }

            $lower = mb_strtolower($line);

            // Filtrar solo líneas relacionadas con GPS
            $esGps = false;
            foreach ($keywordsGps as $kw) {
                if (str_contains($lower, $kw)) {
                    $esGps = true;
                    break;
                }
            }
            if (!$esGps) {
                continue;
            }

            if ($proveedor !== '' && isset($providerPatterns[$proveedor])) {
                $matchProv = false;
                foreach ($providerPatterns[$proveedor] as $pKw) {
                    if (str_contains($lower, $pKw)) {
                        $matchProv = true;
                        break;
                    }
                }
                if (!$matchProv) {
                    continue;
                }
            }

            $lineLevel = 'INFO';
            if (preg_match('/\.(ERROR|CRITICAL|ALERT|EMERGENCY):/i', $line)) {
                $lineLevel = 'ERROR';
            } elseif (preg_match('/\.WARNING:/i', $line)) {
                $lineLevel = 'WARNING';
            }

            if ($nivel !== '' && $nivel !== 'ALL' && $lineLevel !== $nivel) {
                continue;
            }

            if ($busqueda !== '' && !str_contains($lower, $busqueda)) {
                continue;
            }

            $sanitized = $this->sanitizarLineaLog($line);
            $timestamp = null;
            if (preg_match('/^\[(\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}:\d{2})\]/', $sanitized, $m)) {
                $timestamp = $m[1];
            }

            $resultado[] = [
                'timestamp' => $timestamp,
                'nivel'     => $lineLevel,
                'texto'     => mb_substr($sanitized, 0, 1200),
            ];

            if (count($resultado) >= $limite) {
                break;
            }
        }

        return [
            'archivo'   => basename($logPath),
            'tamano_mb' => round($sizeBytes / (1024 * 1024), 2),
            'lineas'    => $resultado,
        ];
    }

    /**
     * Limpia únicamente el cooldown y ventana de rate-limit local de Global GPS
     * sin eliminar los tokens ya almacenados.
     */
    public function limpiarCooldownGlobalGps(): array
    {
        Cache::forget('gps:globalgps:auth_cooldown');
        Cache::forget('gps:globalgps:auth_timestamps');

        return [
            'success' => true,
            'message' => 'Cooldown y contador local de rate-limit Global GPS reiniciados.',
        ];
    }

    /**
     * Ejecuta la validación en vivo contra el trait correspondiente al identifier.
     */
    private function ejecutarPruebaProveedor(?string $identifier, array $credenciales, bool $forzarRefresh): array
    {
        switch ($identifier) {
            case GpsCompany::IDENTIFIER_GLOBAL:
                $token = GlobalGpsTrait::getAccessToken(
                    $credenciales['appkey'] ?? ($credenciales['key'] ?? null),
                    $credenciales['account'] ?? ($credenciales['apiid'] ?? null),
                    $forzarRefresh
                );
                return [
                    'success' => !empty($token),
                    'status'  => !empty($token) ? 200 : 401,
                    'message' => !empty($token)
                        ? ($forzarRefresh ? 'Token Global GPS renovado correctamente' : 'Token Global GPS válido y activo')
                        : 'No se pudo obtener token Global GPS',
                    'payload' => ['token_activo' => !empty($token), 'forzar_refresh' => $forzarRefresh],
                ];

            case GpsCompany::IDENTIFIER_TELCEL:
                $username = $credenciales['username'] ?? ($credenciales['user'] ?? ($credenciales['email'] ?? null));
                $password = $credenciales['password'] ?? null;
                $resp = TelcelGpsTrait::authenticate($username, $password, $forzarRefresh);
                return [
                    'success' => (bool) $resp->success,
                    'status'  => $resp->status ?? ($resp->success ? 200 : 401),
                    'message' => $resp->message ?? '',
                    'payload' => $resp->data ?? [],
                ];

            case GpsCompany::IDENTIFIER_SITRACK:
                $username = $credenciales['username'] ?? ($credenciales['user'] ?? ($credenciales['email'] ?? null));
                $password = $credenciales['password'] ?? null;
                $resp = SitrackGpsTrait::validarCredenciales($username, $password);
                return [
                    'success' => (bool) $resp->success,
                    'status'  => $resp->status ?? ($resp->success ? 200 : 401),
                    'message' => $resp->message ?? '',
                    'payload' => $resp->data ?? [],
                ];

            case GpsCompany::IDENTIFIER_SKYANGEL:
                $token = SkyAngelGpsTrait::getAccessToken(
                    $credenciales['email'] ?? null,
                    $credenciales['password'] ?? null,
                    $forzarRefresh
                );
                return [
                    'success' => !empty($token),
                    'status'  => !empty($token) ? 200 : 401,
                    'message' => !empty($token) ? 'Conexión exitosa con SkyAngel GPS' : 'Error de autenticación SkyAngel GPS',
                    'payload' => ['autenticado' => !empty($token)],
                ];

            case GpsCompany::IDENTIFIER_WIALON:
                $resp = WialonGpsTrait::getloginLocation(
                    $credenciales['token'] ?? null,
                    $credenciales['SID'] ?? null,
                    $forzarRefresh
                );
                $ok = $resp->success && is_array($resp->data) && count($resp->data) > 0;
                return [
                    'success' => $ok,
                    'status'  => $resp->status ?? ($ok ? 200 : 401),
                    'message' => $ok ? 'Conexión exitosa con Wialon GPS' : ($resp->message ?? 'Error al validar Wialon GPS'),
                    'payload' => ['unidades_detectadas' => is_array($resp->data) ? count($resp->data) : 0],
                ];

            case GpsCompany::IDENTIFIER_JIMI:
                $token = JimiGpsTrait::getGpsAccessToken($credenciales, $forzarRefresh);
                return [
                    'success' => !empty($token),
                    'status'  => !empty($token) ? 200 : 401,
                    'message' => !empty($token) ? 'Conexión exitosa con Jimi / TrackSolid' : 'Error de autenticación Jimi GPS',
                    'payload' => ['autenticado' => !empty($token)],
                ];

            case GpsCompany::IDENTIFIER_LEGO:
                $resp = LegoGpsTrait::getLocation($credenciales, $forzarRefresh);
                return [
                    'success' => (bool) $resp->success,
                    'status'  => $resp->status ?? ($resp->success ? 200 : 400),
                    'message' => $resp->message ?? '',
                    'payload' => is_array($resp->data) ? array_slice($resp->data, 0, 5) : $resp->data,
                ];

            case GpsCompany::IDENTIFIER_TRACKER_MX:
                $token = GpsTrackerMXTrait::getGpsAccessToken($credenciales, $forzarRefresh);
                return [
                    'success' => !empty($token),
                    'status'  => !empty($token) ? 200 : 401,
                    'message' => !empty($token) ? 'Conexión exitosa con GPS Tracker MX' : 'Error de autenticación GPS Tracker MX',
                    'payload' => ['autenticado' => !empty($token)],
                ];

            case GpsCompany::IDENTIFIER_BEYOND:
                $resp = BeyondGPSTrait::getLocation(
                    $credenciales['user'] ?? null,
                    $credenciales['password'] ?? null,
                    $credenciales['endpoint'] ?? null,
                    $forzarRefresh
                );
                $events = is_array($resp->data) ? ($resp->data['events'] ?? []) : [];
                $ok = $resp->success && !empty($events);
                return [
                    'success' => $ok,
                    'status'  => $resp->status ?? ($ok ? 200 : 400),
                    'message' => $ok ? 'Conexión exitosa con Beyond GPS (' . count($events) . ' eventos)' : ($resp->message ?? 'Sin eventos en Beyond GPS'),
                    'payload' => ['total_eventos' => count($events)],
                ];

            case GpsCompany::IDENTIFIER_SIS_NAANIX:
                $accountVal = !empty($credenciales['appkey'])
                    ? $credenciales['appkey']
                    : ($credenciales['account'] ?? ($credenciales['client_id'] ?? config('services.GPS_SIS_URL.client_id', 937184269)));
                $resp = NaanixGPSTrait::sisValidarCredenciales($accountVal);
                if (!$resp->success) {
                    try {
                        $resp = SISGPSTrait::sisValidarCredenciales(
                            $credenciales['account'] ?? '',
                            $credenciales['key'] ?? ($credenciales['appkey'] ?? '')
                        );
                    } catch (Throwable $e) {
                        // Conservar error de Naanix
                    }
                }
                return [
                    'success' => (bool) $resp->success,
                    'status'  => $resp->status ?? ($resp->success ? 200 : 400),
                    'message' => $resp->message ?? '',
                    'payload' => $resp->data ?? [],
                ];

            default:
                return [
                    'success' => false,
                    'status'  => 400,
                    'message' => 'Proveedor GPS no soportado para prueba directa.',
                    'payload' => [],
                ];
        }
    }

    private function decodificarCredenciales(?string $encryptedOrJson): array
    {
        if (!$encryptedOrJson) {
            return [];
        }

        try {
            $raw = json_decode(Crypt::decryptString($encryptedOrJson), true);
        } catch (Throwable $e) {
            $raw = json_decode($encryptedOrJson, true);
        }

        if (!is_array($raw)) {
            return [];
        }

        if (isset($raw[0]) && is_array($raw[0]) && array_key_exists('field', $raw[0])) {
            return collect($raw)->pluck('valor', 'field')->toArray();
        }

        return $raw;
    }

    private function extraerCuentaPublica(array $credenciales): string
    {
        foreach (['account', 'apiid', 'username', 'user', 'email', 'client_id', 'endpoint'] as $k) {
            if (!empty($credenciales[$k])) {
                return (string) $credenciales[$k];
            }
        }

        return '-';
    }

    private function leerTokensGlobalArchivo(): array
    {
        $filePath = storage_path('app/gps_tokens.json');
        if (!file_exists($filePath)) {
            return [];
        }
        $data = json_decode(@file_get_contents($filePath), true);
        return is_array($data) ? $data : [];
    }

    private function resolverEstadoToken(?string $identifier, array $credenciales, array $tokensGlobalFile): array
    {
        if ($identifier === GpsCompany::IDENTIFIER_GLOBAL) {
            $acc = trim((string) ($credenciales['account'] ?? ($credenciales['apiid'] ?? '')));
            $key = trim((string) ($credenciales['appkey'] ?? ($credenciales['key'] ?? '')));
            if ($acc === '' || $key === '') {
                return ['vigente' => false, 'detalle' => 'Credenciales incompletas'];
            }
            $ck = 'gps:globalgps:token:' . md5($acc . '|' . $key);
            if (Cache::has($ck)) {
                return ['vigente' => true, 'detalle' => 'Token activo en caché'];
            }
            if (isset($tokensGlobalFile[$ck]['expires_at']) && time() < (int) $tokensGlobalFile[$ck]['expires_at']) {
                $mins = max(1, (int) round(((int) $tokensGlobalFile[$ck]['expires_at'] - time()) / 60));
                return ['vigente' => true, 'detalle' => "Token vigente (~{$mins} min)"];
            }
            return ['vigente' => false, 'detalle' => 'Sin token en caché'];
        }

        if ($identifier === GpsCompany::IDENTIFIER_TELCEL) {
            $u = strtolower(trim((string) ($credenciales['username'] ?? ($credenciales['user'] ?? ($credenciales['email'] ?? '')))));
            $p = (string) ($credenciales['password'] ?? '');
            if ($u === '' || $p === '') {
                return ['vigente' => false, 'detalle' => 'Credenciales incompletas'];
            }
            $ck = 'gps:telcel:session:' . md5($u . '|' . md5($p));
            return Cache::has($ck)
                ? ['vigente' => true, 'detalle' => 'Sesión activa en caché']
                : ['vigente' => false, 'detalle' => 'Sin sesión en caché'];
        }

        if ($identifier === GpsCompany::IDENTIFIER_SITRACK) {
            $u = strtolower(trim((string) ($credenciales['username'] ?? ($credenciales['user'] ?? ($credenciales['email'] ?? '')))));
            $p = (string) ($credenciales['password'] ?? '');
            if ($u === '' || $p === '') {
                return ['vigente' => false, 'detalle' => 'Credenciales incompletas'];
            }
            if (strtolower((string) config('services.SitrackGps.auth_mode', 'session')) === 'basic') {
                return ['vigente' => true, 'detalle' => 'Basic HTTPS (sin sesión)'];
            }
            $ck = 'gps:sitrack:session:' . md5($u . '|' . md5($p));
            return Cache::has($ck)
                ? ['vigente' => true, 'detalle' => 'Sesión activa en caché']
                : ['vigente' => false, 'detalle' => 'Sin sesión en caché'];
        }

        return ['vigente' => false, 'detalle' => 'Bajo demanda'];
    }

    private function cumpleFiltrosComunes(array $item, string $estadoFiltro, string $busqueda): bool
    {
        if ($estadoFiltro === 'activo' && !$item['estado_bd']) {
            return false;
        }
        if ($estadoFiltro === 'inactivo' && $item['estado_bd']) {
            return false;
        }
        if ($estadoFiltro === 'con_token' && !$item['token_vigente']) {
            return false;
        }
        if ($estadoFiltro === 'sin_token' && $item['token_vigente']) {
            return false;
        }

        if ($busqueda !== '') {
            $haystack = mb_strtolower(implode(' ', array_filter([
                $item['gps_nombre'] ?? '',
                $item['proveedor'] ?? '',
                $item['empresa'] ?? '',
                $item['cuenta_publica'] ?? '',
                $item['id_equipo'] ?? '',
                $item['placas'] ?? '',
                $item['imei'] ?? '',
                $item['usuario'] ?? '',
                isset($item['usuarios']) ? implode(' ', $item['usuarios']) : '',
            ])));
            if (!str_contains($haystack, $busqueda)) {
                return false;
            }
        }

        return true;
    }

    private function resolverArchivoLogActivo(): ?string
    {
        $daily = storage_path('logs/laravel-' . date('Y-m-d') . '.log');
        $single = storage_path('logs/laravel.log');

        if (file_exists($daily) && file_exists($single)) {
            return filemtime($daily) >= filemtime($single) ? $daily : $single;
        }

        if (file_exists($daily)) {
            return $daily;
        }

        return file_exists($single) ? $single : null;
    }

    /**
     * Enmascara recursivamente llaves sensibles en cualquier payload JSON/objeto.
     */
    public function sanitizarPayload(mixed $data): mixed
    {
        if (is_object($data)) {
            $data = json_decode(json_encode($data), true);
        }

        if (!is_array($data)) {
            return $data;
        }

        $clean = [];
        foreach ($data as $k => $v) {
            $keyLower = strtolower((string) $k);
            if (in_array($keyLower, self::SECRET_KEYS, true)) {
                $clean[$k] = '***OCULTO***';
            } else {
                $clean[$k] = $this->sanitizarPayload($v);
            }
        }

        return $clean;
    }

    /**
     * Enmascara secretos en líneas de texto del log antes de enviarlas al navegador.
     */
    public function sanitizarLineaLog(string $line): string
    {
        return (string) preg_replace(
            '/"(appkey|app_key|password|pass|secret|appsecret|accessToken|access_token|SessionId|session_id|token|key)"\s*:\s*"[^"]*"/i',
            '"$1":"***OCULTO***"',
            $line
        );
    }
}
