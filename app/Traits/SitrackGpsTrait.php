<?php

namespace App\Traits;

use App\Dto\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Trait SitrackGpsTrait
 *
 * Implementa la integración con el servicio REST/JSON de SITRACK:
 * - Autenticación mediante firma de sesión (StkAuth vía GET /session)
 * - Autenticación Basic HTTPS (configurable vía SITRACK_GPS_AUTH_MODE)
 * - Consulta de último reporte de unidades (GET /v2/report)
 */
trait SitrackGpsTrait
{
    protected static function getSitrackBaseUrl(): string
    {
        $configured = rtrim(
            (string) config('services.SitrackGps.url_base', 'https://externalappgw.mx.sitrack.com'),
            '/'
        );

        return $configured !== '' ? $configured : 'https://externalappgw.mx.sitrack.com';
    }

    protected static function getSitrackAuthMode(): string
    {
        $mode = strtolower(trim((string) config('services.SitrackGps.auth_mode', 'session')));

        return in_array($mode, ['session', 'basic'], true) ? $mode : 'session';
    }

    protected static function getSitrackTimeout(): int
    {
        return max(5, (int) config('services.SitrackGps.timeout', 10));
    }

    protected static function getSitrackVerifySsl(): bool
    {
        return (bool) config('services.SitrackGps.verify_ssl', true);
    }

    protected static function getSitrackCacheTtl(): int
    {
        return max(30, (int) config('services.SitrackGps.cache_ttl', 30));
    }

    protected static function buildSitrackHttpClient(): PendingRequest
    {
        $client = Http::connectTimeout(self::getSitrackTimeout())
            ->timeout(self::getSitrackTimeout())
            ->acceptJson();

        if (!self::getSitrackVerifySsl()) {
            $client = $client->withoutVerifying();
        }

        return $client;
    }

    protected static function getSitrackSessionCacheKey(string $username, string $password): string
    {
        return 'gps:sitrack:session:' . md5(strtolower(trim($username)) . '|' . md5($password));
    }

    protected static function getSitrackCooldownCacheKey(string $username): string
    {
        return 'gps:sitrack:cooldown:' . md5(strtolower(trim($username)));
    }

    /**
     * Genera el encabezado Authorization: StkAuth con firma MD5 binaria de 16 bytes codificada en Base64.
     * Garantiza timestamp Unix de 10 dígitos estrictamente creciente por sesión para evitar errorCode 116.
     */
    public static function buildStkAuthHeader(string $sessionId, string $secretKey, ?int $timestamp = null): array
    {
        if ($timestamp !== null) {
            $ts = $timestamp;
        } else {
            $now = time();
            $lastTsKey = 'gps:sitrack:last_ts:' . md5($sessionId);
            $lastTs = (int) Cache::get($lastTsKey, 0);
            $ts = ($now <= $lastTs) ? ($lastTs + 1) : $now;
            Cache::put($lastTsKey, $ts, now()->addMinutes(15));
        }

        $signature = base64_encode(md5($sessionId . $secretKey . $ts, true));

        return [
            'header'    => sprintf('StkAuth session="%s",signature="%s",timestamp="%d"', $sessionId, $signature, $ts),
            'signature' => $signature,
            'timestamp' => $ts,
        ];
    }

    /**
     * Obtiene o reutiliza la sesión de SITRACK (GET /session) mediante Basic Auth.
     * En modo 'basic' no invoca /session y retorna las credenciales listas para Basic HTTPS.
     */
    public static function authenticate(?string $username, ?string $password, bool $forceRefresh = false): ApiResponse
    {
        $username = trim((string) $username);
        $password = (string) $password;

        if ($username === '' || $password === '') {
            return new ApiResponse(
                success: false,
                data: [],
                message: 'Las credenciales de Sitrack GPS (Usuario API y Contraseña) son obligatorias.',
                status: 422
            );
        }

        if (self::getSitrackAuthMode() === 'basic') {
            return new ApiResponse(
                success: true,
                data: [
                    'mode'      => 'basic',
                    'sessionId' => null,
                    'secretKey' => null,
                ],
                message: 'Modo Basic HTTPS configurado para Sitrack GPS.',
                status: 200
            );
        }

        $cacheKey = self::getSitrackSessionCacheKey($username, $password);

        if (!$forceRefresh) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && !empty($cached['sessionId']) && !empty($cached['secretKey'])) {
                return new ApiResponse(
                    success: true,
                    data: $cached,
                    message: 'Sesión Sitrack GPS recuperada de caché.',
                    status: 200
                );
            }
        }

        $url = self::getSitrackBaseUrl() . '/session';
        $basicToken = base64_encode($username . ':' . $password);

        try {
            $response = self::buildSitrackHttpClient()
                ->withHeaders([
                    'Authorization' => 'Basic ' . $basicToken,
                ])
                ->get($url);

            $body = $response->json();
            if (!is_array($body)) {
                $body = [];
            }

            $sessionId = trim((string) ($body['sessionId'] ?? ''));
            $secretKey = trim((string) ($body['secretKey'] ?? ''));

            if (!$response->successful() || $sessionId === '' || $secretKey === '') {
                $errorMsg = self::extractSitrackErrorMessage($body, 'No se pudo iniciar sesión en Sitrack GPS.');
                Log::warning('Sitrack GPS /session falló', [
                    'user'   => $username,
                    'status' => $response->status(),
                    'error'  => $errorMsg,
                ]);

                return new ApiResponse(
                    success: false,
                    data: ['raw' => $body],
                    message: $errorMsg,
                    status: $response->status() ?: 401
                );
            }

            $sessionData = [
                'mode'      => 'session',
                'sessionId' => $sessionId,
                'secretKey' => $secretKey,
            ];

            Cache::put($cacheKey, $sessionData, now()->addHours(23));

            return new ApiResponse(
                success: true,
                data: $sessionData,
                message: 'Sesión Sitrack GPS iniciada correctamente.',
                status: 200
            );
        } catch (Throwable $e) {
            Log::error('Excepción al autenticar en Sitrack GPS', [
                'user'  => $username,
                'error' => $e->getMessage(),
            ]);

            return new ApiResponse(
                success: false,
                data: [],
                message: 'Error de conexión al autenticar con Sitrack GPS: ' . $e->getMessage(),
                status: 500
            );
        }
    }

    /**
     * Valida en vivo las credenciales del usuario contra Sitrack GPS (sesión + /v2/report).
     */
    public static function validarCredenciales(?string $username, ?string $password): ApiResponse
    {
        $auth = self::authenticate($username, $password, true);
        if (!$auth->success) {
            return $auth;
        }

        $reports = self::getLatestReports($username, $password, [], true);
        if (!$reports->success) {
            return $reports;
        }

        return new ApiResponse(
            success: true,
            data: [
                'mode'        => $auth->data['mode'] ?? self::getSitrackAuthMode(),
                'sessionId'   => $auth->data['sessionId'] ?? null,
                'totalUnits'  => is_array($reports->data) ? count($reports->data) : 0,
            ],
            message: 'Credenciales de Sitrack GPS validadas correctamente.',
            status: 200
        );
    }

    /**
     * Consulta el último reporte de unidades en GET /v2/report.
     * Soporta filtros opcionales: assetId, holderId, VIN, fleetId.
     */
    public static function getLatestReports(
        ?string $username,
        ?string $password,
        array $filters = [],
        bool $forceRefresh = false
    ): ApiResponse {
        $username = trim((string) $username);
        $password = (string) $password;

        if ($username === '' || $password === '') {
            return new ApiResponse(
                success: false,
                data: [],
                message: 'Credenciales de Sitrack GPS incompletas.',
                status: 422
            );
        }

        $allowedFilters = array_filter([
            'assetId'  => isset($filters['assetId']) ? trim((string) $filters['assetId']) : null,
            'holderId' => isset($filters['holderId']) ? trim((string) $filters['holderId']) : null,
            'VIN'      => isset($filters['VIN']) ? trim((string) $filters['VIN']) : null,
            'fleetId'  => isset($filters['fleetId']) ? trim((string) $filters['fleetId']) : null,
        ], fn ($v) => $v !== null && $v !== '');

        ksort($allowedFilters);

        $cacheKey = 'gps:sitrack:reports:' . md5(
            strtolower($username) . '|' . md5($password) . '|' . json_encode($allowedFilters)
        );

        if (!$forceRefresh) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                return new ApiResponse(
                    success: true,
                    data: $cached,
                    message: 'Últimos reportes Sitrack GPS obtenidos desde caché.',
                    status: 200
                );
            }
        }

        $cooldownKey = self::getSitrackCooldownCacheKey($username);
        if (!$forceRefresh && Cache::has($cooldownKey)) {
            return new ApiResponse(
                success: false,
                data: [],
                message: 'Sitrack GPS en pausa temporal por límite de peticiones (errorCode 117). Intente en unos segundos.',
                status: 429
            );
        }

        $lock = Cache::lock('lock:' . $cacheKey, 15);

        try {
            return $lock->block(10, function () use (
                $username,
                $password,
                $allowedFilters,
                $cacheKey,
                $cooldownKey,
                $forceRefresh
            ) {
                if (!$forceRefresh) {
                    $cachedAfterLock = Cache::get($cacheKey);
                    if (is_array($cachedAfterLock)) {
                        return new ApiResponse(
                            success: true,
                            data: $cachedAfterLock,
                            message: 'Últimos reportes Sitrack GPS obtenidos desde caché.',
                            status: 200
                        );
                    }
                }

                return self::executeLatestReportsRequest(
                    $username,
                    $password,
                    $allowedFilters,
                    $cacheKey,
                    $cooldownKey
                );
            });
        } catch (Throwable $e) {
            Log::warning('Lock fallido en SitrackGpsTrait::getLatestReports, ejecutando directo', [
                'error' => $e->getMessage(),
            ]);

            return self::executeLatestReportsRequest(
                $username,
                $password,
                $allowedFilters,
                $cacheKey,
                $cooldownKey
            );
        }
    }

    protected static function executeLatestReportsRequest(
        string $username,
        string $password,
        array $query,
        string $cacheKey,
        string $cooldownKey
    ): ApiResponse {
        $auth = self::authenticate($username, $password, false);
        if (!$auth->success) {
            return $auth;
        }

        $url = self::getSitrackBaseUrl() . '/v2/report';

        try {
            $response = self::sendAuthorizedGet($url, $query, $username, $password, $auth->data);
            $body = $response->json();

            if (!is_array($body)) {
                $body = [];
            }

            if (!$response->successful() && self::isSitrackSessionExpired($body, $response->status()) && self::getSitrackAuthMode() === 'session') {
                Cache::forget(self::getSitrackSessionCacheKey($username, $password));
                $auth = self::authenticate($username, $password, true);
                if (!$auth->success) {
                    return $auth;
                }

                $response = self::sendAuthorizedGet($url, $query, $username, $password, $auth->data);
                $body = $response->json();
                if (!is_array($body)) {
                    $body = [];
                }
            }

            if (!$response->successful()) {
                $errorCode = (int) ($body['errorCode'] ?? 0);
                if ($errorCode === 117) {
                    Cache::put($cooldownKey, true, now()->addSeconds(30));
                }

                $errorMsg = self::extractSitrackErrorMessage($body, 'Error al consultar reportes en Sitrack GPS.');
                Log::warning('Sitrack GPS /v2/report error', [
                    'user'      => $username,
                    'status'    => $response->status(),
                    'errorCode' => $errorCode,
                    'error'     => $errorMsg,
                ]);

                return new ApiResponse(
                    success: false,
                    data: ['raw' => $body],
                    message: $errorMsg,
                    status: $response->status() ?: 400
                );
            }

            $reports = self::parseReportsBody($response->body(), $response->json());
            Cache::put($cacheKey, $reports, now()->addSeconds(self::getSitrackCacheTtl()));

            return new ApiResponse(
                success: true,
                data: $reports,
                message: 'Reportes obtenidos correctamente de Sitrack GPS.',
                status: 200
            );
        } catch (Throwable $e) {
            Log::error('Excepción en Sitrack GPS /v2/report', [
                'user'  => $username,
                'error' => $e->getMessage(),
            ]);

            return new ApiResponse(
                success: false,
                data: [],
                message: 'Error al consultar Sitrack GPS: ' . $e->getMessage(),
                status: 500
            );
        }
    }

    protected static function sendAuthorizedGet(
        string $url,
        array $query,
        string $username,
        string $password,
        array $authData
    ) {
        if (($authData['mode'] ?? self::getSitrackAuthMode()) === 'basic') {
            $authHeader = 'Basic ' . base64_encode($username . ':' . $password);
        } else {
            $stk = self::buildStkAuthHeader(
                (string) ($authData['sessionId'] ?? ''),
                (string) ($authData['secretKey'] ?? '')
            );
            $authHeader = $stk['header'];
        }

        return self::buildSitrackHttpClient()
            ->withHeaders([
                'Authorization' => $authHeader,
            ])
            ->get($url, $query);
    }

    /**
     * Parsea respuestas JSON estándar ([...]), objeto único ({...}) o múltiples objetos separados por ",\n".
     */
    public static function parseReportsBody(string $rawBody, mixed $decodedJson): array
    {
        if (is_array($decodedJson)) {
            if (array_is_list($decodedJson)) {
                return $decodedJson;
            }

            if (isset($decodedJson['reportId']) || isset($decodedJson['deviceId']) || isset($decodedJson['assetId'])) {
                return [$decodedJson];
            }

            if (isset($decodedJson['data']) && is_array($decodedJson['data'])) {
                return array_is_list($decodedJson['data']) ? $decodedJson['data'] : [$decodedJson['data']];
            }

            return [];
        }

        $trimmed = trim($rawBody);
        if ($trimmed === '') {
            return [];
        }

        // Soporte defensivo para objetos JSON concatenados por ",\n" sin corchetes envolventes (según PDF Sitrack)
        $wrapped = '[' . trim($trimmed, " \t\n\r\0\x0B,") . ']';
        $decodedWrapped = json_decode($wrapped, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decodedWrapped)) {
            return array_values(array_filter($decodedWrapped, 'is_array'));
        }

        return [];
    }

    protected static function isSitrackSessionExpired(array $body, int $httpStatus): bool
    {
        if ($httpStatus !== 401) {
            return false;
        }

        $errorCode = (int) ($body['errorCode'] ?? 0);
        if ($errorCode === 111) {
            return true;
        }

        $detail = strtolower((string) ($body['detailedMessage'] ?? $body['userMessage'] ?? ''));

        return str_contains($detail, 'session') && (str_contains($detail, 'expired') || str_contains($detail, 'unknown'));
    }

    protected static function extractSitrackErrorMessage(array $body, string $fallback): string
    {
        $userMessage = trim((string) ($body['userMessage'] ?? ''));
        $detailedMessage = trim((string) ($body['detailedMessage'] ?? ''));
        $errorCode = $body['errorCode'] ?? null;

        $parts = array_filter([$userMessage, $detailedMessage]);
        if (!empty($parts)) {
            $msg = implode(' - ', array_unique($parts));
            return $errorCode !== null ? "{$msg} (Código {$errorCode})" : $msg;
        }

        return $fallback;
    }

    /**
     * Extrae y normaliza los campos de telemetría de un reporte Sitrack.
     * Respeta gpsValidity: si >= 90 los datos de posición no son confiables.
     */
    public static function extractPositionData(array $entry): array
    {
        $gpsValidity = isset($entry['gpsValidity']) && is_numeric($entry['gpsValidity'])
            ? (int) $entry['gpsValidity']
            : null;

        $positionReliable = $gpsValidity === null || $gpsValidity < 90;

        $lat = $entry['latitude'] ?? 0;
        $lng = $entry['longitude'] ?? 0;
        $speed = $entry['speed'] ?? 0;
        $heading = $entry['heading'] ?? null;
        $address = $entry['location'] ?? null;

        if (!$positionReliable) {
            $lat = 0.0;
            $lng = 0.0;
            $speed = 0.0;
            $heading = null;
        }

        $rawDate = $entry['reportDate'] ?? $entry['inputDate'] ?? null;
        $timestamp = null;
        if (!empty($rawDate)) {
            try {
                $timestamp = Carbon::parse((string) $rawDate)
                    ->setTimezone(config('app.timezone', 'America/Mexico_City'))
                    ->format('Y-m-d H:i:s');
            } catch (Throwable) {
                $timestamp = (string) $rawDate;
            }
        }

        return [
            'reportId'         => trim((string) ($entry['reportId'] ?? '')),
            'deviceId'         => trim((string) ($entry['deviceId'] ?? '')),
            'assetId'          => trim((string) ($entry['assetId'] ?? '')),
            'assetName'        => trim((string) ($entry['assetName'] ?? '')),
            'holderId'         => trim((string) ($entry['holderId'] ?? '')),
            'eventId'          => $entry['eventId'] ?? null,
            'eventName'        => $entry['eventName'] ?? null,
            'gpsValidity'      => $gpsValidity,
            'positionReliable' => $positionReliable,
            'lat'              => is_numeric($lat) ? (float) $lat : 0.0,
            'lng'              => is_numeric($lng) ? (float) $lng : 0.0,
            'velocidad'        => is_numeric($speed) ? (float) $speed : 0.0,
            'heading'          => $heading,
            'address'          => $address,
            'timestamp'        => $timestamp,
            'ignition'         => $entry['ignition'] ?? null,
            'odometer'         => $entry['odometer'] ?? null,
        ];
    }

    public static function normalizeSitrackKey(string $value): string
    {
        return strtoupper(str_replace(['-', ' '], '', trim($value)));
    }
}
