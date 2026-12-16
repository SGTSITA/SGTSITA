<?php

namespace App\Services;

use App\Models\GpsPushConfig;
use App\Models\GpsPushEvent;
use App\Models\GpsPushLatestPosition;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class GlobalGpsPushService
{
    public const GPS_IDENTIFIER = 'global_gps';
    public const CACHE_CONFIG_KEY = 'gps:push:config:global_gps';
    public const DEFAULT_ALLOWED_IPS = ['163.53.170.38', '119.13.102.160'];
    public const VALID_DATA_TYPES = ['gps', 'heartbeat', 'alarm'];

    /**
     * Obtiene la configuración activa de HTTP Push (creándola si aún no existe).
     */
    public function obtenerConfig(bool $forzarFresh = false): ?GpsPushConfig
    {
        if (!$forzarFresh) {
            $cached = Cache::get(self::CACHE_CONFIG_KEY);
            if ($cached instanceof GpsPushConfig) {
                return $cached;
            }
        }

        try {
            $config = GpsPushConfig::firstOrCreate(
                ['gps_identifier' => self::GPS_IDENTIFIER],
                [
                    'enabled'               => false,
                    'fallback_rest_enabled' => true,
                    'header_name'           => config('services.global_gps_push.header_name', 'accessToken') ?: 'accessToken',
                    'enforce_ip_whitelist'  => (bool) config('services.global_gps_push.enforce_ip', false),
                    'allowed_ips'           => config('services.global_gps_push.allowed_ips', self::DEFAULT_ALLOWED_IPS) ?: self::DEFAULT_ALLOWED_IPS,
                    'accepted_data_types'   => self::VALID_DATA_TYPES,
                    'freshness_ttl_minutes' => 15,
                    'retention_days'        => 15,
                ]
            );

            Cache::put(self::CACHE_CONFIG_KEY, $config, now()->addSeconds(60));
            return $config;
        } catch (Throwable $e) {
            // Si aún no se ejecuta la migración en el entorno, no romper consultas REST existentes
            return null;
        }
    }

    /**
     * Actualiza la configuración HTTP Push desde el panel administrativo.
     */
    public function guardarConfig(array $datos, ?int $userId = null): GpsPushConfig
    {
        return DB::transaction(function () use ($datos, $userId) {
            $config = $this->obtenerConfig(true);
            if (!$config) {
                throw new \RuntimeException('La tabla gps_push_configs no está disponible. Ejecuta php artisan migrate.');
            }

            $allowedIps = array_values(array_unique(array_filter(array_map(
                static fn ($ip) => trim((string) $ip),
                is_array($datos['allowed_ips'] ?? null)
                    ? $datos['allowed_ips']
                    : preg_split('/[\s,;]+/', (string) ($datos['allowed_ips'] ?? ''))
            ))));

            $acceptedTypes = array_values(array_intersect(
                self::VALID_DATA_TYPES,
                array_map(
                    static fn ($t) => strtolower(trim((string) $t)),
                    (array) ($datos['accepted_data_types'] ?? self::VALID_DATA_TYPES)
                )
            ));
            if (empty($acceptedTypes)) {
                $acceptedTypes = ['gps'];
            }

            $config->enabled               = (bool) ($datos['enabled'] ?? false);
            $config->fallback_rest_enabled = (bool) ($datos['fallback_rest_enabled'] ?? true);
            $config->header_name           = trim((string) ($datos['header_name'] ?? 'accessToken')) ?: 'accessToken';
            $config->enforce_ip_whitelist  = (bool) ($datos['enforce_ip_whitelist'] ?? false);
            $config->allowed_ips           = !empty($allowedIps) ? $allowedIps : self::DEFAULT_ALLOWED_IPS;
            $config->accepted_data_types   = $acceptedTypes;
            $config->freshness_ttl_minutes = max(1, min(1440, (int) ($datos['freshness_ttl_minutes'] ?? 15)));
            $config->retention_days        = max(1, min(90, (int) ($datos['retention_days'] ?? 15)));
            $config->updated_by            = $userId;

            if (!empty($datos['custom_token'])) {
                $config->access_token_encrypted = Crypt::encryptString(trim((string) $datos['custom_token']));
            }

            $config->save();
            Cache::forget(self::CACHE_CONFIG_KEY);
            Cache::put(self::CACHE_CONFIG_KEY, $config->fresh(), now()->addSeconds(60));

            return $config->fresh();
        });
    }

    /**
     * Genera y guarda un nuevo token criptográfico permanente de 64 caracteres.
     */
    public function rotarToken(?int $userId = null): array
    {
        return DB::transaction(function () use ($userId) {
            $config = $this->obtenerConfig(true);
            if (!$config) {
                throw new \RuntimeException('La tabla gps_push_configs no está disponible. Ejecuta php artisan migrate.');
            }

            $plainToken = bin2hex(random_bytes(32));
            $config->access_token_encrypted = Crypt::encryptString($plainToken);
            $config->updated_by = $userId;
            $config->save();

            Cache::forget(self::CACHE_CONFIG_KEY);
            Cache::put(self::CACHE_CONFIG_KEY, $config->fresh(), now()->addSeconds(60));

            return [
                'token'          => $plainToken,
                'token_masked'   => $this->enmascararToken($plainToken),
                'header_name'    => $config->header_name ?: 'accessToken',
                'token_origen'   => 'bd',
            ];
        });
    }

    /**
     * Obtiene el token plano configurado (prioridad: BD cifrada -> .env).
     */
    public function obtenerTokenPlano(?GpsPushConfig $config = null): string
    {
        $config = $config ?? $this->obtenerConfig();

        if ($config && !empty($config->access_token_encrypted)) {
            try {
                return trim((string) Crypt::decryptString($config->access_token_encrypted));
            } catch (Throwable $e) {
                Log::warning('No se pudo desencriptar access_token_encrypted de gps_push_configs', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return trim((string) config('services.global_gps_push.token', ''));
    }

    public function enmascararToken(string $token): string
    {
        $len = strlen($token);
        if ($len === 0) {
            return '';
        }
        if ($len <= 10) {
            return str_repeat('*', $len);
        }

        return substr($token, 0, 6) . str_repeat('*', max(8, $len - 10)) . substr($token, -4);
    }

    /**
     * Valida IP whitelist y header de autenticación del webhook HTTP Push v1.1.
     */
    public function validarAccesoWebhook(Request $request): array
    {
        $config = $this->obtenerConfig();
        if (!$config) {
            return [
                'ok'      => false,
                'status'  => 503,
                'message' => 'service unavailable',
                'config'  => null,
            ];
        }

        $sourceIp = (string) $request->ip();

        // 1. Validación IP Whitelist (opcional, configurable desde panel)
        if ($config->enforce_ip_whitelist) {
            $allowed = is_array($config->allowed_ips) ? $config->allowed_ips : self::DEFAULT_ALLOWED_IPS;
            if (!in_array($sourceIp, $allowed, true)) {
                $this->registrarRechazo(
                    $sourceIp,
                    403,
                    'IP no autorizada en whitelist: ' . $sourceIp,
                    strtolower((string) $request->header('dataType', ''))
                );

                return [
                    'ok'      => false,
                    'status'  => 403,
                    'message' => 'forbidden',
                    'config'  => $config,
                ];
            }
        }

        // 2. Validación de Token permanente en header configurable
        $expectedToken = $this->obtenerTokenPlano($config);
        if ($expectedToken === '') {
            $this->registrarRechazo(
                $sourceIp,
                401,
                'Token HTTP Push no configurado en SGTSITA',
                strtolower((string) $request->header('dataType', ''))
            );

            return [
                'ok'      => false,
                'status'  => 401,
                'message' => 'unauthorized',
                'config'  => $config,
            ];
        }

        $headerName = $config->header_name ?: 'accessToken';
        $providedToken = trim((string) ($request->header($headerName) ?? ''));
        if ($providedToken === '' && strtolower($headerName) !== 'accesstoken') {
            $providedToken = trim((string) ($request->header('accessToken') ?? ''));
        }

        if ($providedToken === '' || !hash_equals($expectedToken, $providedToken)) {
            $this->registrarRechazo(
                $sourceIp,
                401,
                'Token inválido o ausente en header ' . $headerName,
                strtolower((string) $request->header('dataType', ''))
            );

            return [
                'ok'      => false,
                'status'  => 401,
                'message' => 'unauthorized',
                'config'  => $config,
            ];
        }

        return [
            'ok'      => true,
            'status'  => 200,
            'message' => 'ok',
            'config'  => $config,
        ];
    }

    /**
     * Procesa un lote de registros Push v1.1 (gps | heartbeat | alarm) con parseo defensivo,
     * deduplicación y tolerancia a paquetes fuera de orden.
     */
    public function procesarLotePush(string $dataType, array $records, string $sourceIp = ''): array
    {
        $type = strtolower(trim($dataType));
        if (!in_array($type, self::VALID_DATA_TYPES, true)) {
            $type = $this->inferirDataType($records);
        }

        $config = $this->obtenerConfig();
        $acceptedTypes = ($config && is_array($config->accepted_data_types))
            ? $config->accepted_data_types
            : self::VALID_DATA_TYPES;

        $procesados = 0;
        $duplicados = 0;
        $ignorados  = 0;

        if (!in_array($type, $acceptedTypes, true)) {
            return [
                'data_type'  => $type,
                'procesados' => 0,
                'duplicados' => 0,
                'ignorados'  => count($records),
            ];
        }

        $now = now();

        foreach ($records as $item) {
            if (!is_array($item)) {
                $ignorados++;
                continue;
            }

            $imei = trim((string) ($item['imei'] ?? ''));
            if ($imei === '') {
                $ignorados++;
                continue;
            }

            $eventTime = isset($item['time']) && is_numeric($item['time']) ? (int) $item['time'] : time();

            if ($type === 'gps') {
                $res = $this->procesarPosicionGps($imei, $eventTime, $item, $now);
            } elseif ($type === 'heartbeat') {
                $res = $this->procesarHeartbeat($imei, $eventTime, $item, $now);
            } else {
                $res = $this->procesarAlarma($imei, $eventTime, $item, $sourceIp, $now);
            }

            if ($res === 'processed') {
                $procesados++;
            } elseif ($res === 'duplicate') {
                $duplicados++;
            } else {
                $ignorados++;
            }
        }

        if ($procesados > 0 || $duplicados > 0) {
            $this->incrementarContadorDiario($type, $procesados);
            $this->actualizarUltimaRecepcion($sourceIp, $type, $now);
        }

        return [
            'data_type'  => $type,
            'procesados' => $procesados,
            'duplicados' => $duplicados,
            'ignorados'  => $ignorados,
        ];
    }

    /**
     * Consulta ubicaciones frescas en BD local (Push-First) para GlobalGpsTrait.
     *
     * @param  string[] $imeis
     * @return array{enabled: bool, fallback_rest_enabled: bool, freshness_ttl_minutes: int, locations: array<string, array>}
     */
    public function obtenerUbicacionesPorImeis(array $imeis): array
    {
        $config = $this->obtenerConfig();
        if (!$config || !$config->enabled) {
            return [
                'enabled'               => false,
                'fallback_rest_enabled' => true,
                'freshness_ttl_minutes' => $config?->freshness_ttl_minutes ?? 15,
                'locations'             => [],
            ];
        }

        $imeisLimpios = array_values(array_unique(array_filter(array_map('trim', $imeis))));
        if (empty($imeisLimpios)) {
            return [
                'enabled'               => true,
                'fallback_rest_enabled' => (bool) $config->fallback_rest_enabled,
                'freshness_ttl_minutes' => (int) $config->freshness_ttl_minutes,
                'locations'             => [],
            ];
        }

        $ttlMin = max(1, (int) $config->freshness_ttl_minutes);
        $cutoff = time() - ($ttlMin * 60);

        $rows = GpsPushLatestPosition::where('gps_identifier', self::GPS_IDENTIFIER)
            ->whereIn('imei', $imeisLimpios)
            ->whereNotNull('lat')
            ->whereNotNull('lng')
            ->get();

        $locations = [];
        foreach ($rows as $row) {
            $ultimaSenal = max(
                (int) ($row->event_time ?? 0),
                (int) ($row->last_heartbeat_at ?? 0),
                $row->received_at ? $row->received_at->timestamp : 0
            );

            if ($ultimaSenal < $cutoff) {
                continue;
            }

            $locations[$row->imei] = [
                'lat'             => (float) $row->lat,
                'lng'             => (float) $row->lng,
                'speed'           => $row->speed ?? 0,
                'course'          => $row->course ?? 0,
                'gpsTime'         => $row->event_time ?? $ultimaSenal,
                'positionType'    => $row->position_type ?: 'GPS',
                'externalVoltage' => $row->external_voltage,
                'batteryCapacity' => $row->battery_capacity,
                'accStatus'       => $row->acc_status,
                'source'          => 'http_push',
                'code'            => 0,
            ];
        }

        return [
            'enabled'               => true,
            'fallback_rest_enabled' => (bool) $config->fallback_rest_enabled,
            'freshness_ttl_minutes' => $ttlMin,
            'locations'             => $locations,
        ];
    }

    /**
     * Genera el resumen completo para la pestaña "HTTP Push (Global Móvil)" de /admin/gps-monitor.
     */
    public function obtenerResumenPanel(array $filtros = []): array
    {
        $config = $this->obtenerConfig(true);
        $busqueda = mb_strtolower(trim((string) ($filtros['q'] ?? '')));
        $tipoEvento = strtolower(trim((string) ($filtros['tipo_evento'] ?? '')));

        $tokenPlano = $this->obtenerTokenPlano($config);
        $tokenOrigen = ($config && !empty($config->access_token_encrypted))
            ? 'bd'
            : ($tokenPlano !== '' ? 'env' : 'sin_configurar');

        $hoy = now()->format('Y-m-d');
        $ayer = now()->subDay()->format('Y-m-d');
        $countGps = (int) Cache::get("gps:push:count:{$hoy}:gps", 0) + (int) Cache::get("gps:push:count:{$ayer}:gps", 0);
        $countHb  = (int) Cache::get("gps:push:count:{$hoy}:heartbeat", 0) + (int) Cache::get("gps:push:count:{$ayer}:heartbeat", 0);

        $desde24h = now()->subHours(24);
        $alarmas24h = GpsPushEvent::where('gps_identifier', self::GPS_IDENTIFIER)
            ->where('data_type', 'alarm')
            ->where('created_at', '>=', $desde24h)
            ->count();
        $rechazos24h = GpsPushEvent::where('gps_identifier', self::GPS_IDENTIFIER)
            ->where('data_type', 'rejected')
            ->where('created_at', '>=', $desde24h)
            ->count();

        $ttlMin = max(1, (int) ($config?->freshness_ttl_minutes ?? 15));
        $cutoff = time() - ($ttlMin * 60);

        $posicionesRows = DB::table('gps_push_latest_positions as p')
            ->leftJoin('equipos as e', 'e.imei', '=', 'p.imei')
            ->leftJoin('empresas as emp', 'emp.id', '=', 'e.id_empresa')
            ->where('p.gps_identifier', self::GPS_IDENTIFIER)
            ->select(
                'p.id',
                'p.imei',
                'p.lat',
                'p.lng',
                'p.speed',
                'p.course',
                'p.position_type',
                'p.external_voltage',
                'p.battery_capacity',
                'p.acc_status',
                'p.event_time',
                'p.last_heartbeat_at',
                'p.received_at',
                'e.id_equipo',
                'e.placas',
                'emp.nombre as empresa_nombre'
            )
            ->orderByDesc('p.received_at')
            ->limit(300)
            ->get();

        $posiciones = [];
        $imeisFrescos = 0;
        foreach ($posicionesRows as $r) {
            $ultimaSenal = max(
                (int) ($r->event_time ?? 0),
                (int) ($r->last_heartbeat_at ?? 0),
                $r->received_at ? Carbon::parse($r->received_at)->timestamp : 0
            );
            $fresco = $ultimaSenal >= $cutoff;
            if ($fresco) {
                $imeisFrescos++;
            }

            $item = [
                'id'               => (int) $r->id,
                'imei'             => $r->imei,
                'id_equipo'        => $r->id_equipo ?: 'No vinculado',
                'placas'           => $r->placas ?: '-',
                'empresa'          => $r->empresa_nombre ?: '-',
                'lat'              => $r->lat !== null ? (float) $r->lat : null,
                'lng'              => $r->lng !== null ? (float) $r->lng : null,
                'speed'            => $r->speed !== null ? (int) $r->speed : null,
                'course'           => $r->course !== null ? (int) $r->course : null,
                'position_type'    => $r->position_type ?: '-',
                'external_voltage' => $r->external_voltage !== null ? (float) $r->external_voltage : null,
                'battery_capacity' => $r->battery_capacity !== null ? (int) $r->battery_capacity : null,
                'acc_status'       => $r->acc_status !== null ? (bool) $r->acc_status : null,
                'event_time_iso'   => $r->event_time ? Carbon::createFromTimestamp($r->event_time)->toDateTimeString() : '-',
                'heartbeat_iso'    => $r->last_heartbeat_at ? Carbon::createFromTimestamp($r->last_heartbeat_at)->toDateTimeString() : '-',
                'received_at'      => (string) ($r->received_at ?? '-'),
                'fresco'           => $fresco,
            ];

            if ($busqueda !== '') {
                $haystack = mb_strtolower(implode(' ', [
                    $item['imei'],
                    $item['id_equipo'],
                    $item['placas'],
                    $item['empresa'],
                    $item['position_type'],
                ]));
                if (!str_contains($haystack, $busqueda)) {
                    continue;
                }
            }

            $posiciones[] = $item;
        }

        $eventosQuery = GpsPushEvent::where('gps_identifier', self::GPS_IDENTIFIER)
            ->orderByDesc('id')
            ->limit(150);

        if ($tipoEvento !== '' && in_array($tipoEvento, ['alarm', 'rejected', 'gps', 'heartbeat'], true)) {
            $eventosQuery->where('data_type', $tipoEvento);
        }

        $eventos = [];
        foreach ($eventosQuery->get() as $ev) {
            $evItem = [
                'id'            => (int) $ev->id,
                'data_type'     => $ev->data_type,
                'imei'          => $ev->imei ?: '-',
                'alarm_code'    => $ev->alarm_code ?: '-',
                'event_time'    => $ev->event_time ? Carbon::createFromTimestamp($ev->event_time)->toDateTimeString() : '-',
                'lat'           => $ev->lat,
                'lng'           => $ev->lng,
                'speed'         => $ev->speed,
                'fence_name'    => $ev->fence_name ?: '-',
                'source_ip'     => $ev->source_ip ?: '-',
                'http_status'   => (int) $ev->http_status,
                'status_detail' => $ev->status_detail ?: 'OK',
                'created_at'    => $ev->created_at ? $ev->created_at->toDateTimeString() : '-',
            ];

            if ($busqueda !== '') {
                $haystack = mb_strtolower(implode(' ', [
                    $evItem['imei'],
                    $evItem['alarm_code'],
                    $evItem['fence_name'],
                    $evItem['source_ip'],
                    $evItem['status_detail'],
                    $evItem['data_type'],
                ]));
                if (!str_contains($haystack, $busqueda)) {
                    continue;
                }
            }

            $eventos[] = $evItem;
        }

        return [
            'config' => [
                'enabled'               => (bool) ($config?->enabled ?? false),
                'fallback_rest_enabled' => (bool) ($config?->fallback_rest_enabled ?? true),
                'header_name'           => $config?->header_name ?: 'accessToken',
                'has_token'             => $tokenPlano !== '',
                'token_masked'          => $this->enmascararToken($tokenPlano),
                'token_origen'          => $tokenOrigen,
                'enforce_ip_whitelist'  => (bool) ($config?->enforce_ip_whitelist ?? false),
                'allowed_ips'           => $config?->allowed_ips ?: self::DEFAULT_ALLOWED_IPS,
                'accepted_data_types'   => $config?->accepted_data_types ?: self::VALID_DATA_TYPES,
                'freshness_ttl_minutes' => $ttlMin,
                'retention_days'        => (int) ($config?->retention_days ?? 15),
                'webhook_url'           => url('/api/webhooks/global-gps/push'),
                'queue_connection'      => (string) config('queue.default', 'sync'),
                'last_received_at'      => $config?->last_received_at ? $config->last_received_at->toDateTimeString() : null,
                'last_received_hace'    => $config?->last_received_at ? $config->last_received_at->diffForHumans() : 'Sin paquetes aún',
                'last_received_ip'      => $config?->last_received_ip ?: '-',
                'last_data_type'        => $config?->last_data_type ?: '-',
            ],
            'kpis' => [
                'total_imeis'    => count($posicionesRows),
                'imeis_frescos'  => $imeisFrescos,
                'gps_24h'        => $countGps,
                'heartbeat_24h'  => $countHb,
                'alarmas_24h'    => $alarmas24h,
                'rechazos_24h'   => $rechazos24h,
            ],
            'posiciones' => $posiciones,
            'eventos'    => $eventos,
        ];
    }

    /**
     * Simula un paquete HTTP Push v1.1 completo (para pruebas técnicas desde el panel).
     */
    public function simularPush(
        string $dataType,
        string $imei,
        ?float $lat = null,
        ?float $lng = null,
        ?string $alarmCode = null,
        string $sourceIp = '127.0.0.1'
    ): array {
        $inicio = microtime(true);
        $type = strtolower(trim($dataType));
        if (!in_array($type, self::VALID_DATA_TYPES, true)) {
            $type = 'gps';
        }

        $nowTs = time();
        $latVal = $lat !== null ? number_format($lat, 6, '.', '') : '19.432608';
        $lngVal = $lng !== null ? number_format($lng, 6, '.', '') : '-99.133209';

        if ($type === 'heartbeat') {
            $payload = [[
                'imei'            => $imei,
                'time'            => $nowTs,
                'externalVoltage' => 24.4,
                'accStatus'       => true,
                'totalMiles'      => 0,
            ]];
        } elseif ($type === 'alarm') {
            $payload = [[
                'alarmCode'    => strtoupper(trim((string) ($alarmCode ?: 'OVERSPEED'))),
                'alarmTime'    => $nowTs,
                'time'         => $nowTs,
                'imei'         => $imei,
                'lat'          => $latVal,
                'lng'          => $lngVal,
                'positionType' => 'GPS',
                'speed'        => 98,
                'course'       => 180,
                'totalMiles'   => 0,
                'type'         => 1,
            ]];
        } else {
            $payload = [[
                'imei'            => $imei,
                'time'            => $nowTs,
                'lat'             => $latVal,
                'lng'             => $lngVal,
                'positionType'    => 'GPS',
                'speed'           => 64,
                'course'          => 145,
                'totalMiles'      => 0,
                'externalVoltage' => 24.6,
                'type'            => 1,
            ]];
        }

        $resultado = $this->procesarLotePush($type, $payload, $sourceIp);
        $tiempoMs = (int) round((microtime(true) - $inicio) * 1000);

        return [
            'success'       => true,
            'http_status'   => 200,
            'tiempo_ms'     => $tiempoMs,
            'response_body' => ['code' => 0, 'message' => 'success'],
            'resultado'     => $resultado,
            'payload_sent'  => $payload,
        ];
    }

    /**
     * Purga eventos antiguos según retention_days configurado.
     */
    public function purgarEventosAntiguos(?int $diasOverride = null): int
    {
        $config = $this->obtenerConfig(true);
        $dias = $diasOverride ?? ($config?->retention_days ?? 15);
        $dias = max(1, $dias);

        return GpsPushEvent::where('gps_identifier', self::GPS_IDENTIFIER)
            ->where('created_at', '<', now()->subDays($dias))
            ->delete();
    }

    private function procesarPosicionGps(string $imei, int $eventTime, array $item, Carbon $now): string
    {
        $dedupKey = "gps:push:dedup:gps:{$imei}:{$eventTime}";
        if (!Cache::add($dedupKey, 1, now()->addMinutes(5))) {
            return 'duplicate';
        }

        $lat = isset($item['lat']) && is_numeric($item['lat']) ? (float) $item['lat'] : null;
        $lng = isset($item['lng']) && is_numeric($item['lng']) ? (float) $item['lng'] : null;
        if ($lat === null || $lng === null) {
            return 'ignored';
        }

        $existing = GpsPushLatestPosition::where('gps_identifier', self::GPS_IDENTIFIER)
            ->where('imei', $imei)
            ->first();

        if ($existing && $existing->event_time !== null && $eventTime < (int) $existing->event_time) {
            // Paquete atrasado fuera de orden: no pisar la posición más reciente
            return 'duplicate';
        }

        $data = [
            'lat'           => $lat,
            'lng'           => $lng,
            'speed'         => isset($item['speed']) && is_numeric($item['speed']) ? (int) $item['speed'] : ($existing?->speed ?? 0),
            'course'        => isset($item['course']) && is_numeric($item['course']) ? (int) $item['course'] : ($existing?->course ?? 0),
            'position_type' => isset($item['positionType']) ? substr((string) $item['positionType'], 0, 16) : ($existing?->position_type ?? 'GPS'),
            'event_time'    => $eventTime,
            'received_at'   => $now,
            'raw_payload'   => $item,
        ];

        if (isset($item['externalVoltage']) && is_numeric($item['externalVoltage'])) {
            $data['external_voltage'] = (float) $item['externalVoltage'];
        }
        if (isset($item['batteryCapacity']) && is_numeric($item['batteryCapacity'])) {
            $data['battery_capacity'] = max(0, min(100, (int) $item['batteryCapacity']));
        }
        if (array_key_exists('accStatus', $item) && is_bool($item['accStatus'])) {
            $data['acc_status'] = $item['accStatus'];
        }

        GpsPushLatestPosition::updateOrCreate(
            ['gps_identifier' => self::GPS_IDENTIFIER, 'imei' => $imei],
            $data
        );

        return 'processed';
    }

    private function procesarHeartbeat(string $imei, int $eventTime, array $item, Carbon $now): string
    {
        $dedupKey = "gps:push:dedup:hb:{$imei}:{$eventTime}";
        if (!Cache::add($dedupKey, 1, now()->addMinutes(5))) {
            return 'duplicate';
        }

        $existing = GpsPushLatestPosition::where('gps_identifier', self::GPS_IDENTIFIER)
            ->where('imei', $imei)
            ->first();

        if ($existing && $existing->last_heartbeat_at !== null && $eventTime < (int) $existing->last_heartbeat_at) {
            return 'duplicate';
        }

        $data = [
            'last_heartbeat_at' => $eventTime,
            'received_at'       => $now,
        ];

        if (isset($item['externalVoltage']) && is_numeric($item['externalVoltage'])) {
            $data['external_voltage'] = (float) $item['externalVoltage'];
        }
        if (isset($item['batteryCapacity']) && is_numeric($item['batteryCapacity'])) {
            $data['battery_capacity'] = max(0, min(100, (int) $item['batteryCapacity']));
        }
        if (array_key_exists('accStatus', $item) && is_bool($item['accStatus'])) {
            $data['acc_status'] = $item['accStatus'];
        }

        GpsPushLatestPosition::updateOrCreate(
            ['gps_identifier' => self::GPS_IDENTIFIER, 'imei' => $imei],
            $data
        );

        return 'processed';
    }

    private function procesarAlarma(string $imei, int $eventTime, array $item, string $sourceIp, Carbon $now): string
    {
        $alarmCode = strtoupper(trim((string) ($item['alarmCode'] ?? 'UNKNOWN')));
        $alarmTime = isset($item['alarmTime']) && is_numeric($item['alarmTime']) ? (int) $item['alarmTime'] : $eventTime;
        $lat = isset($item['lat']) && is_numeric($item['lat']) ? (float) $item['lat'] : null;
        $lng = isset($item['lng']) && is_numeric($item['lng']) ? (float) $item['lng'] : null;

        // Parseo defensivo de campos ADAS (attachments doble JSON y URLs protocol-relative en extData)
        $payloadNormalizado = $item;
        if (isset($item['attachments']) && is_string($item['attachments'])) {
            $decodedAtt = json_decode($item['attachments'], true);
            if (is_array($decodedAtt)) {
                $payloadNormalizado['attachments_parsed'] = $decodedAtt;
            }
        }
        if (isset($item['extData']) && is_array($item['extData'])) {
            $payloadNormalizado['extData'] = $this->normalizarUrlsExtData($item['extData']);
        }

        $inserted = DB::table('gps_push_events')->insertOrIgnore([
            'gps_identifier' => self::GPS_IDENTIFIER,
            'data_type'      => 'alarm',
            'imei'           => $imei,
            'event_time'     => $eventTime,
            'alarm_code'     => substr($alarmCode, 0, 64),
            'alarm_time'     => $alarmTime,
            'lat'            => $lat,
            'lng'            => $lng,
            'speed'          => isset($item['speed']) && is_numeric($item['speed']) ? (int) $item['speed'] : null,
            'fence_id'       => isset($item['fenceId']) && is_numeric($item['fenceId']) ? (int) $item['fenceId'] : null,
            'fence_name'     => isset($item['fenceName']) ? substr((string) $item['fenceName'], 0, 120) : null,
            'source_ip'      => substr($sourceIp, 0, 45),
            'http_status'    => 200,
            'status_detail'  => 'OK',
            'raw_payload'    => json_encode($payloadNormalizado, JSON_UNESCAPED_UNICODE),
            'created_at'     => $now,
        ]);

        if ($inserted === 0) {
            return 'duplicate';
        }

        // Si la alarma trae posición más reciente, actualizar también la última posición conocida
        if ($lat !== null && $lng !== null) {
            $existing = GpsPushLatestPosition::where('gps_identifier', self::GPS_IDENTIFIER)
                ->where('imei', $imei)
                ->first();

            if (!$existing || $existing->event_time === null || $eventTime >= (int) $existing->event_time) {
                GpsPushLatestPosition::updateOrCreate(
                    ['gps_identifier' => self::GPS_IDENTIFIER, 'imei' => $imei],
                    [
                        'lat'           => $lat,
                        'lng'           => $lng,
                        'speed'         => isset($item['speed']) && is_numeric($item['speed']) ? (int) $item['speed'] : ($existing?->speed ?? 0),
                        'course'        => isset($item['course']) && is_numeric($item['course']) ? (int) $item['course'] : ($existing?->course ?? 0),
                        'position_type' => isset($item['positionType']) ? substr((string) $item['positionType'], 0, 16) : ($existing?->position_type ?? 'GPS'),
                        'event_time'    => $eventTime,
                        'received_at'   => $now,
                    ]
                );
            }
        }

        return 'processed';
    }

    private function normalizarUrlsExtData(array $extData): array
    {
        foreach ($extData as $k => $v) {
            if (is_string($v) && str_starts_with($v, '//')) {
                $extData[$k] = 'https:' . $v;
            } elseif (is_array($v)) {
                $extData[$k] = $this->normalizarUrlsExtData($v);
            }
        }

        return $extData;
    }

    private function inferirDataType(array $records): string
    {
        $first = $records[0] ?? null;
        if (!is_array($first)) {
            return 'gps';
        }
        if (array_key_exists('alarmCode', $first)) {
            return 'alarm';
        }
        if (array_key_exists('lat', $first) && array_key_exists('lng', $first)) {
            return 'gps';
        }

        return 'heartbeat';
    }

    private function registrarRechazo(string $sourceIp, int $httpStatus, string $motivo, string $dataTypeHeader = ''): void
    {
        try {
            GpsPushEvent::create([
                'gps_identifier' => self::GPS_IDENTIFIER,
                'data_type'      => 'rejected',
                'imei'           => null,
                'event_time'     => null,
                'alarm_code'     => '',
                'source_ip'      => substr($sourceIp, 0, 45),
                'http_status'    => $httpStatus,
                'status_detail'  => substr($motivo . ($dataTypeHeader !== '' ? " [dataType={$dataTypeHeader}]" : ''), 0, 255),
                'created_at'     => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning('No se pudo registrar rechazo HTTP Push', ['error' => $e->getMessage()]);
        }
    }

    private function incrementarContadorDiario(string $type, int $cantidad): void
    {
        if ($cantidad <= 0) {
            return;
        }
        $key = 'gps:push:count:' . now()->format('Y-m-d') . ':' . $type;
        $actual = (int) Cache::get($key, 0);
        Cache::put($key, $actual + $cantidad, now()->addHours(48));
    }

    private function actualizarUltimaRecepcion(string $sourceIp, string $type, Carbon $now): void
    {
        try {
            GpsPushConfig::where('gps_identifier', self::GPS_IDENTIFIER)->update([
                'last_received_at' => $now,
                'last_received_ip' => substr($sourceIp, 0, 45),
                'last_data_type'   => substr($type, 0, 20),
            ]);
            Cache::forget(self::CACHE_CONFIG_KEY);
        } catch (Throwable $e) {
            // No interrumpir respuesta 200 al proveedor
        }
    }
}
