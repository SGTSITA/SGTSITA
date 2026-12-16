<?php

namespace App\Traits;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Exceptions\HttpResponseException;
use App\Dto\ApiResponse;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

trait GlobalGpsTrait
{
    public static function generateSignature($secretKey, $timestamp)
    {
        $step1 = md5($secretKey);                  // md5(secret_key)
        $step2 = $step1 . $timestamp;              // md5(secret_key) + time
        $signature = md5($step2);                  // md5(md5(secret_key) + time)
        return $signature;
    }
    /**
     * Resuelve appkey y appid tolerando llaves alternativas (appkey/key, account/apiid) y cadenas vacías.
     */
    private static function resolveGlobalCredentials(array $credenciales): array
    {
        $rawKey = trim((string) ($credenciales['appkey'] ?? ($credenciales['key'] ?? '')));
        $rawAppId = trim((string) ($credenciales['account'] ?? ($credenciales['apiid'] ?? '')));

        return [
            'key'   => $rawKey !== '' ? $rawKey : (string) config('services.globalGps.appkey'),
            'apiid' => $rawAppId !== '' ? $rawAppId : (string) config('services.globalGps.appid'),
        ];
    }

    /**
     * Detecta si la respuesta de open.iopgps.com indica token expirado o inválido.
     */
    private static function isInvalidTokenResponse(?array $json, int $httpStatus): bool
    {
        if (in_array($httpStatus, [401, 403], true)) {
            return true;
        }

        if (!is_array($json)) {
            return false;
        }

        $code = (string) ($json['code'] ?? '');
        if (in_array($code, ['10002', '10003', '10005', '10006', '401', '403'], true)) {
            return true;
        }

        $msg = strtolower((string) ($json['result'] ?? ($json['msg'] ?? ($json['message'] ?? ''))));

        return str_contains($msg, 'token')
            || str_contains($msg, 'unauth')
            || str_contains($msg, 'expired');
    }

    /**
     * Elimina un token vencido/inválido de Cache y de storage/app/gps_tokens.json.
     */
    private static function forgetStoredToken(string $cacheKey): void
    {
        Cache::forget($cacheKey);

        $filePath = storage_path('app/gps_tokens.json');
        if (file_exists($filePath)) {
            $data = json_decode(@file_get_contents($filePath), true);
            if (is_array($data) && array_key_exists($cacheKey, $data)) {
                unset($data[$cacheKey]);
                @file_put_contents($filePath, json_encode($data));
            }
        }
    }

    /**
     * Respeta el límite oficial de IOPGPS/Global GPS por IP: máximo 2 llamadas/min a /api/auth.
     * Devuelve null si se concedió cupo, o un mensaje descriptivo si debe evitar golpear /api/auth.
     */
    private static function acquireGlobalAuthSlot(): ?string
    {
        $cooldownKey = 'gps:globalgps:auth_cooldown';
        if (Cache::has($cooldownKey)) {
            return 'Global GPS en enfriamiento temporal tras timeout previo; reintente en unos segundos.';
        }

        $rateKey = 'gps:globalgps:auth_timestamps';
        $lockKey = 'gps:globalgps:auth_rate_lock';

        $checkAndReserve = function () use ($rateKey): ?string {
            $now = time();
            $windowSeconds = 65;
            $maxPerMinute = 2;

            $timestamps = Cache::get($rateKey, []);
            if (!is_array($timestamps)) {
                $timestamps = [];
            }

            $timestamps = array_values(array_filter(
                $timestamps,
                static fn ($ts) => is_numeric($ts) && ($now - (int) $ts) < $windowSeconds
            ));

            if (count($timestamps) >= $maxPerMinute) {
                Log::warning('GLOBAL GPS AUTH RATE LIMIT LOCAL GUARD', [
                    'hits_in_window' => count($timestamps),
                    'window_seconds' => $windowSeconds,
                ]);

                return 'Límite de autenticación Global GPS alcanzado (máx. 2/min por IP); reintente en unos segundos.';
            }

            $timestamps[] = $now;
            Cache::put($rateKey, $timestamps, now()->addSeconds($windowSeconds + 10));

            return null;
        };

        try {
            return Cache::lock($lockKey, 5)->block(3, $checkAndReserve);
        } catch (\Throwable $e) {
            return $checkAndReserve();
        }
    }

    /**
     * Activa un enfriamiento de 6 minutos cuando /api/auth sufre timeout para permitir
     * que se restablezca automáticamente la ventana de restricción de 5 min de IOPGPS.
     */
    private static function markGlobalAuthTimeoutCooldown(string $message): void
    {
        $lower = strtolower($message);
        if (str_contains($lower, 'timed out') || str_contains($lower, 'curl error 28')) {
            Cache::put('gps:globalgps:auth_cooldown', true, now()->addSeconds(360));
        }
    }

    private static function resolvePushLocationsForImeis(array $imeis): array
    {
        try {
            return app(\App\Services\GlobalGpsPushService::class)->obtenerUbicacionesPorImeis($imeis);
        } catch (\Throwable $e) {
            return [
                'enabled'               => false,
                'fallback_rest_enabled' => true,
                'freshness_ttl_minutes' => 15,
                'locations'             => [],
            ];
        }
    }

public static function getManyByCredentialGroups(array $gruposGlobal): array
{
    $endpointAuth = config('services.globalGps.url_base') . '/api/auth';
    $endpointLocation = config('services.globalGps.url_base') . '/api/device/location';

    $tokens = [];
    $authPendientes = [];
    $authBlockedMessage = [];
    $resultados = [];
    $imeisPendientesPorGrupo = [];

    // 0. Push-First: consultar ubicaciones frescas en BD local (HTTP Push v1.1) antes de tocar caché/REST
    $todosImeis = [];
    foreach ($gruposGlobal as $grupo) {
        foreach ($grupo['items'] ?? [] as $item) {
            $imeiItem = trim((string) ($item['imei'] ?? ''));
            if ($imeiItem !== '') {
                $todosImeis[] = $imeiItem;
            }
        }
    }
    $pushLookup = self::resolvePushLocationsForImeis($todosImeis);
    $pushLocations = $pushLookup['locations'] ?? [];
    $pushSoloSinFallback = !empty($pushLookup['enabled']) && empty($pushLookup['fallback_rest_enabled']);

    // 1. Revisar ubicaciones Push y caché de ubicaciones ANTES de pedir /api/auth:
    // si todos los IMEIs de un grupo ya están resueltos, no se consume cuota de autenticación.
    foreach ($gruposGlobal as $index => $grupo) {
        $resolved = self::resolveGlobalCredentials($grupo['credenciales'] ?? []);
        $key = $resolved['key'];
        $apiid = $resolved['apiid'];

        $sinCache = [];
        foreach ($grupo['items'] as $item) {
            $imei = trim((string) ($item['imei'] ?? ''));
            if ($imei === '') {
                continue;
            }

            if (isset($pushLocations[$imei])) {
                $resultados[$index][$imei] = new ApiResponse(
                    success: true,
                    data: $pushLocations[$imei],
                    message: 'Consulta exitosa (HTTP Push)',
                    status: 200
                );
                continue;
            }

            if ($pushSoloSinFallback) {
                $resultados[$index][$imei] = new ApiResponse(
                    success: false,
                    data: null,
                    message: 'Sin posición HTTP Push reciente (fallback REST desactivado)',
                    status: 404
                );
                continue;
            }

            $locationCacheKey = 'gps:globalgps:location:' . md5($apiid . '|' . $key . '|' . $imei);
            if (Cache::has($locationCacheKey)) {
                $resultados[$index][$imei] = Cache::get($locationCacheKey);
            } else {
                $sinCache[$imei] = $locationCacheKey;
            }
        }

        if (empty($sinCache)) {
            continue;
        }

        $imeisPendientesPorGrupo[$index] = [
            'key'      => $key,
            'apiid'    => $apiid,
            'sinCache' => $sinCache,
        ];

        $tokenCacheKey = 'gps:globalgps:token:' . md5($apiid . '|' . $key);
        $cachedToken = self::getStoredToken($tokenCacheKey);
        if ($cachedToken) {
            $tokens[$index] = $cachedToken;
        } else {
            $authPendientes[$index] = [
                'key'      => $key,
                'apiid'    => $apiid,
                'cacheKey' => $tokenCacheKey,
            ];
        }
    }

    // 2. Autenticar solo los grupos que realmente necesitan consultar ubicaciones (respetando máx. 2/min por IP)
    if (!empty($authPendientes)) {
        foreach ($authPendientes as $index => $auth) {
            $lockKey = 'gps:globalgps:lock:' . md5($auth['apiid'] . '|' . $auth['key']);

            $attempts = 0;
            while (\Cache::has($lockKey) && $attempts < 10) {
                usleep(500000);
                $attempts++;
            }

            $cachedToken = self::getStoredToken($auth['cacheKey']);
            if ($cachedToken) {
                $tokens[$index] = $cachedToken;
                continue;
            }

            $rateLimitMsg = self::acquireGlobalAuthSlot();
            if ($rateLimitMsg !== null) {
                $tokens[$index] = null;
                $authBlockedMessage[$index] = $rateLimitMsg;
                continue;
            }

            \Cache::put($lockKey, true, 20);

            try {
                $timestamp = time();
                $signature = self::generateSignature($auth['key'], $timestamp);

                $response = Http::withOptions([
                        'curl' => [
                            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4
                        ]
                    ])
                    ->asJson()
                    ->acceptJson()
                    ->connectTimeout(15)
                    ->timeout(25)
                    ->post($endpointAuth, [
                        'appid'     => $auth['apiid'],
                        'time'      => $timestamp,
                        'signature' => $signature,
                    ]);

                if ($response->successful() && $response->json('accessToken')) {
                    $token = $response->json('accessToken');
                    self::storeToken($auth['cacheKey'], $token);
                    $tokens[$index] = $token;

                    Log::info('GLOBAL GPS AUTH ok', [
                        'grupo' => $index,
                        'appid' => $auth['apiid'],
                        'status' => $response->status(),
                        'token_length' => is_string($token) ? strlen($token) : null,
                    ]);
                } else {
                    Log::error('GLOBAL GPS AUTH ERROR', [
                        'grupo' => $index,
                        'appid' => $auth['apiid'],
                        'status' => $response->status(),
                        'body' => $response->body(),
                    ]);
                    $tokens[$index] = null;
                }
            } catch (\Throwable $e) {
                self::markGlobalAuthTimeoutCooldown($e->getMessage());
                Log::error('GLOBAL GPS AUTH EXCEPTION', [
                    'grupo' => $index,
                    'appid' => $auth['apiid'],
                    'message' => $e->getMessage(),
                ]);
                $tokens[$index] = null;
            } finally {
                \Cache::forget($lockKey);
            }

            usleep(250000);
        }
    }

    $locationPendientes = [];

    foreach ($imeisPendientesPorGrupo as $index => $infoGrupo) {
        $token = $tokens[$index] ?? null;
        $key = $infoGrupo['key'];
        $apiid = $infoGrupo['apiid'];
        $tokenCacheKey = 'gps:globalgps:token:' . md5($apiid . '|' . $key);

        foreach ($infoGrupo['sinCache'] as $imei => $locationCacheKey) {
            if (!$token) {
                $resultados[$index][$imei] = new ApiResponse(
                    success: false,
                    data: null,
                    message: $authBlockedMessage[$index] ?? 'No se pudo obtener token Global GPS',
                    status: 429
                );
                continue;
            }

            $locationPendientes[$index . '|' . $imei] = [
                'grupo' => $index,
                'imei' => $imei,
                'token' => $token,
                'key' => $key,
                'apiid' => $apiid,
                'tokenCacheKey' => $tokenCacheKey,
                'cacheKey' => $locationCacheKey,
            ];
        }
    }

    // 3. Consultar /api/device/location en bloques de máximo 7 IMEIs por segundo (límite IOPGPS: 10 req/s por IP)
    if (!empty($locationPendientes)) {
        $chunks = array_chunk($locationPendientes, 7, true);
        $locationResponses = [];

        foreach ($chunks as $chunkIdx => $chunk) {
            if ($chunkIdx > 0) {
                usleep(1100000); // 1.1s entre bloques para garantizar < 10 req/s
            }

            $chunkResponses = Http::pool(function ($pool) use ($chunk, $endpointLocation) {
                $requests = [];

                foreach ($chunk as $requestKey => $info) {
                    $requests[$requestKey] = $pool
                        ->as($requestKey)
                        ->withOptions([
                            'curl' => [
                                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4
                            ]
                        ])
                        ->withHeaders([
                            'accessToken' => $info['token'],
                            'Accept' => 'application/json',
                        ])
                        ->connectTimeout(12)
                        ->timeout(25)
                        ->get($endpointLocation, [
                            'imei' => $info['imei'],
                        ]);
                }

                return $requests;
            });

            foreach ($chunkResponses as $k => $resp) {
                $locationResponses[$k] = $resp;
            }
        }

        $reintentosPorToken = [];

        foreach ($locationPendientes as $requestKey => $info) {
            $response = $locationResponses[$requestKey] ?? null;

            if (!$response instanceof \Illuminate\Http\Client\Response) {
                Log::error('GLOBAL GPS LOCATION POOL EXCEPTION', [
                    'grupo' => $info['grupo'],
                    'imei' => $info['imei'],
                    'message' => $response?->getMessage(),
                ]);

                $resultados[$info['grupo']][$info['imei']] = new ApiResponse(
                    success: false,
                    data: null,
                    message: 'Tiempo de espera agotado al consultar Global GPS',
                    status: 504
                );

                continue;
            }

            $json = $response->json();

            $esExitosa = $response->successful()
                && isset($json['lat'], $json['lng'])
                && (string)($json['code'] ?? '0') === '0';

            if (!$esExitosa && self::isInvalidTokenResponse(is_array($json) ? $json : null, $response->status())) {
                $reintentosPorToken[$requestKey] = $info;
                continue;
            }

            if (!$esExitosa) {
                Log::error('GLOBAL GPS LOCATION POOL ERROR', [
                    'grupo' => $info['grupo'],
                    'imei' => $info['imei'],
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                $detalleApi = is_array($json) ? ($json['result'] ?? ($json['msg'] ?? ($json['message'] ?? null))) : null;

                $resultados[$info['grupo']][$info['imei']] = new ApiResponse(
                    success: false,
                    data: $json,
                    message: $detalleApi ? "Global GPS: {$detalleApi}" : 'Error al consultar ubicación Global GPS',
                    status: $response->status()
                );

                continue;
            }

            $apiResponse = new ApiResponse(
                success: true,
                data: $json,
                message: 'Consulta exitosa',
                status: $response->status()
            );

            Cache::put($info['cacheKey'], $apiResponse, now()->addSeconds(60));

            $resultados[$info['grupo']][$info['imei']] = $apiResponse;
        }

        // Reintento único automático si el accessToken en caché había expirado o fue invalidado
        if (!empty($reintentosPorToken)) {
            $tokensRenovados = [];
            foreach ($reintentosPorToken as $requestKey => $info) {
                $tkKey = $info['tokenCacheKey'];
                if (!array_key_exists($tkKey, $tokensRenovados)) {
                    self::forgetStoredToken($tkKey);
                    try {
                        $tokensRenovados[$tkKey] = self::getAccessToken($info['key'], $info['apiid'], true);
                    } catch (\Throwable $e) {
                        $tokensRenovados[$tkKey] = null;
                    }
                }

                $nuevoToken = $tokensRenovados[$tkKey];
                if (!$nuevoToken) {
                    $resultados[$info['grupo']][$info['imei']] = new ApiResponse(
                        success: false,
                        data: null,
                        message: 'No se pudo renovar token Global GPS',
                        status: 401
                    );
                    continue;
                }

                try {
                    $retryResp = Http::withOptions([
                            'curl' => [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4],
                        ])
                        ->withHeaders([
                            'accessToken' => $nuevoToken,
                            'Accept' => 'application/json',
                        ])
                        ->connectTimeout(12)
                        ->timeout(25)
                        ->get($endpointLocation, ['imei' => $info['imei']]);

                    $retryJson = $retryResp->json();
                    $retryOk = $retryResp->successful()
                        && isset($retryJson['lat'], $retryJson['lng'])
                        && (string)($retryJson['code'] ?? '0') === '0';

                    if ($retryOk) {
                        $apiResponse = new ApiResponse(
                            success: true,
                            data: $retryJson,
                            message: 'Consulta exitosa',
                            status: $retryResp->status()
                        );
                        Cache::put($info['cacheKey'], $apiResponse, now()->addSeconds(60));
                        $resultados[$info['grupo']][$info['imei']] = $apiResponse;
                    } else {
                        Log::error('GLOBAL GPS LOCATION RETRY ERROR', [
                            'grupo' => $info['grupo'],
                            'imei' => $info['imei'],
                            'status' => $retryResp->status(),
                            'body' => $retryResp->body(),
                        ]);
                        $detalleApi = is_array($retryJson) ? ($retryJson['result'] ?? ($retryJson['msg'] ?? null)) : null;
                        $resultados[$info['grupo']][$info['imei']] = new ApiResponse(
                            success: false,
                            data: $retryJson,
                            message: $detalleApi ? "Global GPS: {$detalleApi}" : 'Error al consultar ubicación Global GPS',
                            status: $retryResp->status()
                        );
                    }
                } catch (\Throwable $e) {
                    Log::error('GLOBAL GPS LOCATION RETRY EXCEPTION', [
                        'grupo' => $info['grupo'],
                        'imei' => $info['imei'],
                        'message' => $e->getMessage(),
                    ]);
                    $resultados[$info['grupo']][$info['imei']] = new ApiResponse(
                        success: false,
                        data: null,
                        message: 'Excepción al consultar ubicación Global GPS',
                        status: 500
                    );
                }
            }
        }
    }

    return $resultados;
}


    public static function getManyDeviceRealTimeLocations(array $imeis, $apikey, $idUs): array
{
    $key   = $apikey ?: config('services.globalGps.appkey');
    $apiid = $idUs ?: config('services.globalGps.appid');

    $resultados = [];
    $pendientes = [];

    $pushLookup = self::resolvePushLocationsForImeis($imeis);
    $pushLocations = $pushLookup['locations'] ?? [];
    $pushSoloSinFallback = !empty($pushLookup['enabled']) && empty($pushLookup['fallback_rest_enabled']);

    foreach ($imeis as $imei) {
        $imei = trim($imei);

        if (!$imei) {
            continue;
        }

        if (isset($pushLocations[$imei])) {
            $resultados[$imei] = new ApiResponse(
                success: true,
                data: $pushLocations[$imei],
                message: 'Consulta exitosa (HTTP Push)',
                status: 200
            );
            continue;
        }

        if ($pushSoloSinFallback) {
            $resultados[$imei] = new ApiResponse(
                success: false,
                data: null,
                message: 'Sin posición HTTP Push reciente (fallback REST desactivado)',
                status: 404
            );
            continue;
        }

        $cacheKey = 'gps:globalgps:location:' . md5($apiid . '|' . $key . '|' . $imei);

        if (Cache::has($cacheKey)) {
            $resultados[$imei] = Cache::get($cacheKey);
        } else {
            $pendientes[$imei] = $cacheKey;
        }
    }

    if (empty($pendientes)) {
        return $resultados;
    }

    $accessToken = self::getAccessToken($key, $apiid);

    if (!$accessToken) {
        foreach ($pendientes as $imei => $cacheKey) {
            $resultados[$imei] = new ApiResponse(
                success: false,
                data: null,
                message: 'No se pudo obtener token Global GPS',
                status: 401
            );
        }

        return $resultados;
    }

    $endpoint = config('services.globalGps.url_base') . '/api/device/location';

    $responses = [];
    foreach (array_chunk($pendientes, 7, true) as $chunkIdx => $chunk) {
        if ($chunkIdx > 0) {
            usleep(1100000);
        }

        $chunkResponses = Http::pool(function ($pool) use ($chunk, $endpoint, $accessToken) {
            $requests = [];

            foreach ($chunk as $imei => $cacheKey) {
                $requests[$imei] = $pool
                    ->as($imei)
                    ->withOptions([
                        'curl' => [
                            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4
                        ]
                    ])
                    ->withHeaders([
                        'accessToken' => $accessToken,
                        'Accept' => 'application/json',
                    ])
                    ->connectTimeout(12)
                    ->timeout(25)
                    ->get($endpoint, [
                        'imei' => $imei,
                    ]);
            }

            return $requests;
        });

        foreach ($chunkResponses as $imeiKey => $resp) {
            $responses[$imeiKey] = $resp;
        }
    }

    foreach ($pendientes as $imei => $cacheKey) {
        $response = $responses[$imei] ?? null;

        if (!$response || $response->failed()) {
            $apiResponse = new ApiResponse(
                success: false,
                data: $response?->json(),
                message: 'Error al consultar ubicación Global GPS',
                status: $response?->status() ?? 500
            );
        } else {
            $apiResponse = new ApiResponse(
                success: true,
                data: $response->json(),
                message: 'Consulta exitosa',
                status: $response->status()
            );



            Cache::put($cacheKey, $apiResponse, now()->addSeconds(60));
        }

        if (!$response || $response->failed()) {
    Log::error('GLOBAL GPS POOL LOCATION ERROR', [
        'imei' => $imei,
        'has_response' => !is_null($response),
        'status' => $response?->status(),
        'body' => $response?->body(),
    ]);
}

        $resultados[$imei] = $apiResponse;
    }

    return $resultados;
}
public static function getAccessToken($apikey, $idUs, bool $forceRefresh = false)
{
    $key   = $apikey ?: config('services.globalGps.appkey');
    $apiid = $idUs ?: config('services.globalGps.appid');

    $cacheKey = 'gps:globalgps:token:' . md5($apiid . '|' . $key);

    try {
        if ($forceRefresh) {
            Cache::forget($cacheKey);
            $filePath = storage_path('app/gps_tokens.json');
            if (file_exists($filePath)) {
                $data = json_decode(file_get_contents($filePath), true);
                if (is_array($data)) {
                    unset($data[$cacheKey]);
                    file_put_contents($filePath, json_encode($data));
                }
            }
        } else {
            $cachedToken = self::getStoredToken($cacheKey);
            if ($cachedToken) {
                return $cachedToken;
            }
        }

        // Semáforo (Lock/Mutex) para evitar tormenta de peticiones concurrentes
        $lockKey = 'gps:globalgps:lock:' . md5($apiid . '|' . $key);
        $attempts = 0;
        while (Cache::has($lockKey) && $attempts < 10) {
            usleep(500000); // Esperar 0.5 segundos
            $attempts++;
        }

        // Validar si otra petición concurrente ya guardó el token
        $cachedToken = self::getStoredToken($cacheKey);
        if ($cachedToken) {
            return $cachedToken;
        }

        Cache::put($lockKey, true, 15);

        try {
            $token = self::fetchAccessToken($key, $apiid);
            self::storeToken($cacheKey, $token);
            return $token;
        } finally {
            Cache::forget($lockKey);
        }

    } catch (\Throwable $e) {
        Cache::forget($cacheKey);

        Log::error('GLOBAL GPS AUTH ERROR', [
            'message' => $e->getMessage(),
            'appid'   => $apiid,
        ]);

        throw $e;
    }
}
   private static function fetchAccessToken($key, $apiid)
{
    $rateLimitMsg = self::acquireGlobalAuthSlot();
    if ($rateLimitMsg !== null) {
        throw new \Exception($rateLimitMsg);
    }

    Log::warning('GLOBAL GPS AUTH REAL API HIT', [
        'appid' => $apiid,
    ]);

    $endpoint = config('services.globalGps.url_base') . '/api/auth';

    $timestamp = time();
    $signature = self::generateSignature($key, $timestamp);

    try {
        $response = Http::withOptions([
                'curl' => [
                    CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4
                ]
            ])
            ->asJson()
            ->acceptJson()
            ->connectTimeout(15)
            ->timeout(25)
            ->post($endpoint, [
                'appid'     => $apiid,
                'time'      => $timestamp,
                'signature' => $signature,
            ]);
    } catch (\Throwable $e) {
        self::markGlobalAuthTimeoutCooldown($e->getMessage());
        throw $e;
    }

    if ($response->successful() && $response->json('accessToken')) {
        return $response->json('accessToken');
    }

    $errorBody = $response->json();
    $errorCode = is_array($errorBody) ? ($errorBody['code'] ?? null) : null;
    $errorDetail = is_array($errorBody)
        ? ($errorBody['result'] ?? ($errorBody['msg'] ?? ($errorBody['message'] ?? null)))
        : null;

    $errorMessage = 'No se pudo obtener el token Global GPS';
    if ((string) $errorCode === '10004') {
        $errorMessage = 'Credenciales de GPS inválidas (AppID o AppKey incorrectos)';
    } elseif ($errorCode !== null || $errorDetail) {
        $partes = array_filter([
            $errorCode !== null ? "Código: {$errorCode}" : null,
            $errorDetail ? (string) $errorDetail : null,
        ]);
        $errorMessage .= ' (' . implode(' - ', $partes) . ')';
    } elseif (!$response->successful()) {
        $errorMessage .= ' (HTTP ' . $response->status() . ')';
    }

    Log::error('GLOBAL GPS AUTH ERROR', [
        'status' => $response->status(),
        'body'   => $response->body(),
        'appid'  => $apiid,
    ]);

    throw new \Exception($errorMessage);
}
public static function getDeviceRealTimeLocation($imei, $apikey, $idUs)
{
    $imeiLimpio = trim((string) $imei);
    if ($imeiLimpio !== '') {
        $pushLookup = self::resolvePushLocationsForImeis([$imeiLimpio]);
        if (isset($pushLookup['locations'][$imeiLimpio])) {
            return new ApiResponse(
                success: true,
                data: $pushLookup['locations'][$imeiLimpio],
                message: 'Consulta exitosa (HTTP Push)',
                status: 200
            );
        }
        if (!empty($pushLookup['enabled']) && empty($pushLookup['fallback_rest_enabled'])) {
            return new ApiResponse(
                success: false,
                data: null,
                message: 'Sin posición HTTP Push reciente (fallback REST desactivado)',
                status: 404
            );
        }
    }

    $key   = $apikey ?: config('services.globalGps.appkey');
    $apiid = $idUs ?: config('services.globalGps.appid');

    $cacheKey = 'gps:globalgps:location:' . md5($apiid . '|' . $key . '|' . $imei);
    $lockKey = 'lock:' . $cacheKey;

    Log::info('GLOBAL GPS LOCATION CACHE', [
        'imei' => $imei,
        'exists' => Cache::has($cacheKey),
    ]);

    if (Cache::has($cacheKey)) {
        return Cache::get($cacheKey);
    }

    return Cache::lock($lockKey, 10)->block(5, function () use ($cacheKey, $imei, $apikey, $idUs) {

        if (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        Log::warning('GLOBAL GPS LOCATION REAL API HIT', [
            'imei' => $imei,
        ]);

        $response = self::fetchDeviceRealTimeLocation($imei, $apikey, $idUs);

        if ($response->success) {
            Cache::put($cacheKey, $response, now()->addSeconds(60));
        }

        return $response;
    });
}
 private static function fetchDeviceRealTimeLocation(
    $imei,
    $apikey,
    $idUs
)
{
    $endpoint = config('services.globalGps.url_base') . '/api/device/location';

    try {

        $accessToken = self::getAccessToken($apikey, $idUs);

        $response = Http::withOptions([
                'curl' => [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4],
            ])
            ->withHeaders([
                'accessToken' => $accessToken,
                'Accept' => 'application/json',
            ])
            ->connectTimeout(12)
            ->timeout(25)
            ->retry(1, 300)
            ->get($endpoint, [
                'imei' => $imei,
            ]);

        $json = $response->json();
        if (($response->failed() || (string)($json['code'] ?? '0') !== '0') && self::isInvalidTokenResponse(is_array($json) ? $json : null, $response->status())) {
            $accessToken = self::getAccessToken($apikey, $idUs, true);
            $response = Http::withOptions([
                    'curl' => [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4],
                ])
                ->withHeaders([
                    'accessToken' => $accessToken,
                    'Accept' => 'application/json',
                ])
                ->connectTimeout(12)
                ->timeout(25)
                ->get($endpoint, [
                    'imei' => $imei,
                ]);
            $json = $response->json();
        }

        if ($response->failed() || (string)($json['code'] ?? '0') !== '0' || !isset($json['lat'], $json['lng'])) {

            Log::error('GLOBAL GPS LOCATION ERROR', [
                'endpoint' => $endpoint,
                'imei' => $imei,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            $detalleApi = is_array($json) ? ($json['result'] ?? ($json['msg'] ?? null)) : null;

            return new ApiResponse(
                success: false,
                data: $json,
                message: $detalleApi ? "Global GPS: {$detalleApi}" : 'Error al consultar ubicación Global GPS',
                status: $response->status()
            );
        }

        return new ApiResponse(
            success: true,
            data: $json,
            message: 'Consulta exitosa',
            status: $response->status()
        );

    } catch (\Throwable $e) {

        Log::error('GLOBAL GPS HTTP EXCEPTION', [
            'endpoint' => $endpoint,
            'imei' => $imei,
            'message' => $e->getMessage(),
        ]);

        return new ApiResponse(
            success: false,
            data: null,
            message: 'Excepción HTTP: ' . $e->getMessage(),
            status: 500
        );
    }
}

private static function getStoredToken(string $cacheKey): ?string
{
    if (\Cache::has($cacheKey)) {
        return \Cache::get($cacheKey);
    }

    $filePath = storage_path('app/gps_tokens.json');
    if (file_exists($filePath)) {
        $data = json_decode(file_get_contents($filePath), true);
        if (is_array($data) && isset($data[$cacheKey])) {
            $item = $data[$cacheKey];
            if (isset($item['token'], $item['expires_at']) && time() < $item['expires_at']) {
                \Cache::put($cacheKey, $item['token'], now()->addMinutes(115));
                return $item['token'];
            }
        }
    }
    return null;
}

private static function storeToken(string $cacheKey, string $token): void
{
    \Cache::put($cacheKey, $token, now()->addMinutes(115));

    $filePath = storage_path('app/gps_tokens.json');
    $data = [];
    if (file_exists($filePath)) {
        $data = json_decode(file_get_contents($filePath), true);
        if (!is_array($data)) {
            $data = [];
        }
    }

    $data[$cacheKey] = [
        'token' => $token,
        'expires_at' => time() + (115 * 60)
    ];

    file_put_contents($filePath, json_encode($data));
    @chmod($filePath, 0666);
}
}
