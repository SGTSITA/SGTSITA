<?php

namespace App\Traits;

use App\Dto\ApiResponse;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Trait TelcelGpsTrait
 *
 * Implementa la integración con el servicio REST/JSON de Telcel / Tecnologistik
 * sobre la plataforma 3dtracking API v2 (https://apiv2.3dtracking.net/api/v1.0/).
 */
trait TelcelGpsTrait
{
    /**
     * Obtiene la URL base normalizada del API de Telcel / Tecnologistik (<host>/api/v1.0).
     * Evita duplicar u omitir el prefijo /api/v1.0 independientemente de cómo se configure TELCEL_GPS_URL.
     */
    protected static function getTelcelBaseUrl(): string
    {
        $configured = rtrim(
            (string) config('services.TelcelGps.url_base', 'https://apiv2.3dtracking.net'),
            '/'
        );

        if ($configured === '') {
            $configured = 'https://apiv2.3dtracking.net';
        }

        if (str_ends_with(strtolower($configured), '/api/v1.0')) {
            return $configured;
        }

        return $configured . '/api/v1.0';
    }

    /**
     * Obtiene el timeout HTTP en segundos.
     */
    protected static function getTelcelTimeout(): int
    {
        return (int) config('services.TelcelGps.timeout', 15);
    }

    /**
     * Determina si se verifica el certificado SSL en las peticiones.
     */
    protected static function getTelcelVerifySsl(): bool
    {
        return (bool) config('services.TelcelGps.verify_ssl', true);
    }

    /**
     * Minutos por defecto para el filtro LastDateReceivedUtc en LatestPositionsList.
     */
    protected static function getTelcelDefaultLastMinutes(): int
    {
        return (int) config('services.TelcelGps.last_minutes', 30);
    }

    /**
     * Construye el cliente HTTP configurado para Telcel / 3dtracking.
     */
    protected static function buildTelcelHttpClient(): PendingRequest
    {
        $client = Http::connectTimeout(10)
            ->timeout(self::getTelcelTimeout())
            ->acceptJson();

        if (!self::getTelcelVerifySsl()) {
            $client = $client->withoutVerifying();
        }

        return $client;
    }

    /**
     * Genera la llave de caché de sesión para un par de credenciales.
     */
    protected static function getTelcelSessionCacheKey(string $username, string $password): string
    {
        return 'gps:telcel:session:' . md5(strtolower(trim($username)) . '|' . md5($password));
    }

    /**
     * Formatea una fecha/hora a UTC-0 en el formato requerido por 3dtracking:
     * dd MMM yyyy HH:mm:ss (ej. 08 Jul 2024 20:30:00).
     */
    public static function formatUtcDate(DateTimeInterface|string $dateTime): string
    {
        return Carbon::parse($dateTime)
            ->setTimezone('UTC')
            ->locale('en')
            ->format('d M Y H:i:s');
    }

    /**
     * Verifica si el nodo Status de la respuesta 3dtracking indica éxito.
     */
    protected static function isTelcelStatusOk(array $body): bool
    {
        if (!isset($body['Status']) || !is_array($body['Status'])) {
            return isset($body['Result'])
                || isset($body['UserIdGuid'])
                || isset($body['userIdGuid'])
                || array_is_list($body);
        }

        $status = $body['Status'];
        $result = strtolower(trim((string) ($status['Result'] ?? '')));
        $errorCode = trim((string) ($status['ErrorCode'] ?? ''));

        if (in_array($result, ['error', 'failed', 'fail', 'false'], true)) {
            return false;
        }

        if ($errorCode !== '' && !in_array(strtolower($errorCode), ['0', 'none', 'ok', 'success'], true)) {
            return false;
        }

        return true;
    }

    /**
     * Extrae el mensaje de error del nodo Status de 3dtracking.
     */
    protected static function extractTelcelErrorMessage(array $body, string $fallback = 'Error en API Telcel GPS'): string
    {
        $status = is_array($body['Status'] ?? null) ? $body['Status'] : [];
        $code = trim((string) ($status['ErrorCode'] ?? ''));
        $msg = trim((string) ($status['Message'] ?? ''));

        if ($code === '51112' || str_contains(strtolower($msg), 'tandcnotaccepted')) {
            return 'La cuenta aún no ha aceptado los Términos y Condiciones en el portal web de Telcel/Tecnologistik. Inicia sesión en su plataforma web para aceptarlos e intenta nuevamente. (Código: 51112)';
        }

        if ($msg !== '' && $code !== '' && $code !== '0') {
            return "{$msg} (Código: {$code})";
        }

        if ($msg !== '') {
            return $msg;
        }

        if ($code !== '' && $code !== '0') {
            return "{$fallback} (Código: {$code})";
        }

        return $fallback;
    }

    /**
     * Detecta si la respuesta del API corresponde a una sesión expirada o inválida.
     */
    protected static function isTelcelSessionExpired(array $body, int $httpStatus = 200): bool
    {
        if (in_array($httpStatus, [401, 403], true)) {
            return true;
        }

        $status = is_array($body['Status'] ?? null) ? $body['Status'] : [];
        $text = strtolower(
            (string) ($status['ErrorCode'] ?? '') . ' ' .
            (string) ($status['Message'] ?? '') . ' ' .
            (string) ($status['Result'] ?? '')
        );

        return str_contains($text, 'session')
            || str_contains($text, 'unauth')
            || str_contains($text, 'expired')
            || str_contains($text, 'invaliduser');
    }

    /**
     * Autentica contra GET /Authentication/UserAuthenticate y obtiene UserIdGuid + SessionId.
     * Cachea la sesión por 25 minutos para evitar bloqueos por exceso de intentos.
     */
    public static function authenticate(?string $username, ?string $password, bool $forceRefresh = false): ApiResponse
    {
        $username = trim((string) $username);
        $password = (string) $password;

        if ($username === '' || $password === '') {
            return new ApiResponse(
                success: false,
                data: [],
                message: 'Usuario y contraseña de Telcel GPS son obligatorios.',
                status: 400
            );
        }

        $cacheKey = self::getTelcelSessionCacheKey($username, $password);

        if ($forceRefresh) {
            Cache::forget($cacheKey);
        } elseif (Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            if (!empty($cached['UserIdGuid']) && !empty($cached['SessionId'])) {
                return new ApiResponse(
                    success: true,
                    data: $cached,
                    message: 'Sesión Telcel GPS obtenida de caché.',
                    status: 200
                );
            }
        }

        $url = self::getTelcelBaseUrl() . '/authentication/userauthenticate';

        try {
            $response = self::buildTelcelHttpClient()->get($url, [
                'username' => $username,
                'password' => $password,
            ]);

            $body = $response->json();
            if (!is_array($body)) {
                $body = [];
            }

            if (!$response->successful()) {
                Log::error('Telcel GPS UserAuthenticate error HTTP', [
                    'user'   => $username,
                    'status' => $response->status(),
                    'body'   => $response->body(),
                ]);

                return new ApiResponse(
                    success: false,
                    data: ['raw' => $body],
                    message: self::extractTelcelErrorMessage($body, 'Error HTTP ' . $response->status() . ' al autenticar con Telcel GPS'),
                    status: $response->status()
                );
            }

            $result = is_array($body['Result'] ?? null) ? $body['Result'] : $body;
            $userIdGuid = $result['UserIdGuid'] ?? $result['userIdGuid'] ?? null;
            $sessionId = $result['SessionId'] ?? $result['sessionId'] ?? null;

            if (!self::isTelcelStatusOk($body) || empty($userIdGuid) || empty($sessionId)) {
                Log::warning('Telcel GPS UserAuthenticate rechazado', [
                    'user'   => $username,
                    'status' => $body['Status'] ?? null,
                ]);

                return new ApiResponse(
                    success: false,
                    data: ['raw' => $body],
                    message: self::extractTelcelErrorMessage($body, 'Credenciales inválidas en Telcel GPS.'),
                    status: 401
                );
            }

            $sessionData = [
                'UserIdGuid' => (string) $userIdGuid,
                'SessionId'  => (string) $sessionId,
            ];

            Cache::put($cacheKey, $sessionData, now()->addMinutes(25));

            return new ApiResponse(
                success: true,
                data: $sessionData,
                message: 'Autenticación exitosa con Telcel GPS.',
                status: 200
            );
        } catch (Throwable $e) {
            Log::error('Excepción en Telcel GPS UserAuthenticate', [
                'user'  => $username,
                'error' => $e->getMessage(),
            ]);

            return new ApiResponse(
                success: false,
                data: [],
                message: 'No fue posible conectar con Telcel GPS: ' . $e->getMessage(),
                status: 500
            );
        }
    }

    /**
     * Valida credenciales en vivo contra Telcel GPS (sin usar caché).
     */
    public static function validarCredenciales(?string $username, ?string $password): ApiResponse
    {
        return self::authenticate($username, $password, true);
    }

    /**
     * Obtiene el catálogo de unidades registradas en Telcel GPS (GET /Units/Unit/List).
     * Incluye mapas indexados por IMEI, Uid y Name para emparejamiento rápido.
     */
    public static function getUnitList(?string $username, ?string $password, bool $forceRefresh = false): ApiResponse
    {
        $username = trim((string) $username);
        $password = (string) $password;

        $cacheKey = 'gps:telcel:units:' . md5(strtolower($username));

        if (!$forceRefresh && Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && isset($cached['units'])) {
                return new ApiResponse(
                    success: true,
                    data: $cached,
                    message: 'Catálogo de unidades Telcel obtenido de caché.',
                    status: 200
                );
            }
        }

        $auth = self::authenticate($username, $password, $forceRefresh);
        if (!$auth->success) {
            return $auth;
        }

        $url = self::getTelcelBaseUrl() . '/units/unit/list';

        try {
            $response = self::buildTelcelHttpClient()->get($url, [
                'UserIdGuid' => $auth->data['UserIdGuid'],
                'SessionId'  => $auth->data['SessionId'],
            ]);

            $body = $response->json();
            if (!is_array($body)) {
                $body = [];
            }

            // Reintento único si la sesión expiró
            if (!$forceRefresh && (!$response->successful() || !self::isTelcelStatusOk($body)) && self::isTelcelSessionExpired($body, $response->status())) {
                $auth = self::authenticate($username, $password, true);
                if (!$auth->success) {
                    return $auth;
                }

                $response = self::buildTelcelHttpClient()->get($url, [
                    'UserIdGuid' => $auth->data['UserIdGuid'],
                    'SessionId'  => $auth->data['SessionId'],
                ]);

                $body = $response->json();
                if (!is_array($body)) {
                    $body = [];
                }
            }

            if (!$response->successful() || !self::isTelcelStatusOk($body)) {
                return new ApiResponse(
                    success: false,
                    data: ['raw' => $body],
                    message: self::extractTelcelErrorMessage($body, 'Error al consultar unidades en Telcel GPS.'),
                    status: $response->status() ?: 400
                );
            }

            $units = is_array($body['Result'] ?? null)
                ? $body['Result']
                : (array_is_list($body) ? $body : []);
            $mapPorImei = [];
            $mapPorUid = [];
            $mapPorName = [];

            foreach ($units as $unit) {
                if (!is_array($unit)) {
                    continue;
                }

                $imei = trim((string) ($unit['IMEI'] ?? $unit['Imei'] ?? $unit['imei'] ?? ''));
                $uid = trim((string) ($unit['Uid'] ?? $unit['uid'] ?? ''));
                $name = self::normalizeTelcelKey((string) ($unit['Name'] ?? $unit['name'] ?? ''));

                if ($imei !== '') {
                    $mapPorImei[$imei] = $unit;
                }
                if ($uid !== '') {
                    $mapPorUid[strtoupper($uid)] = $unit;
                }
                if ($name !== '') {
                    $mapPorName[$name] = $unit;
                }
            }

            $payload = [
                'units'        => $units,
                'map_por_imei' => $mapPorImei,
                'map_por_uid'  => $mapPorUid,
                'map_por_name' => $mapPorName,
            ];

            Cache::put($cacheKey, $payload, now()->addMinutes(30));

            return new ApiResponse(
                success: true,
                data: $payload,
                message: 'Unidades obtenidas correctamente de Telcel GPS.',
                status: 200
            );
        } catch (Throwable $e) {
            Log::error('Excepción en Telcel GPS Unit/List', [
                'user'  => $username,
                'error' => $e->getMessage(),
            ]);

            return new ApiResponse(
                success: false,
                data: [],
                message: 'Error al consultar unidades en Telcel GPS: ' . $e->getMessage(),
                status: 500
            );
        }
    }

    /**
     * Obtiene la última posición de una o todas las unidades (GET /Units/LatestPositionsList).
     *
     * @param string|null $username
     * @param string|null $password
     * @param string      $unitUid     '*' para todas las unidades o un Uid específico.
     * @param int|null    $lastMinutes Ventana en minutos para LastDateReceivedUtc (null para omitir filtro).
     * @param bool        $forceRefresh
     */
    public static function getLatestPositions(
        ?string $username,
        ?string $password,
        string $unitUid = '*',
        ?int $lastMinutes = null,
        bool $forceRefresh = false
    ): ApiResponse {
        $username = trim((string) $username);
        $password = (string) $password;
        $unitUid = trim($unitUid) !== '' ? trim($unitUid) : '*';

        $cacheKey = 'gps:telcel:positions:' . md5(strtolower($username) . '|' . $unitUid . '|' . ($lastMinutes === null ? 'all' : (string) $lastMinutes));

        if (!$forceRefresh && Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);
            if ($cached instanceof ApiResponse) {
                return $cached;
            }
        }

        $lockKey = 'lock:' . $cacheKey;

        $execute = function () use ($username, $password, $unitUid, $lastMinutes, $forceRefresh, $cacheKey): ApiResponse {
            if (!$forceRefresh && Cache::has($cacheKey)) {
                $cached = Cache::get($cacheKey);
                if ($cached instanceof ApiResponse) {
                    return $cached;
                }
            }

            $auth = self::authenticate($username, $password, false);
            if (!$auth->success) {
                return $auth;
            }

            $url = self::getTelcelBaseUrl() . '/units/latestpositionslist';
            $query = [
                'UserIdGuid' => $auth->data['UserIdGuid'],
                'SessionId'  => $auth->data['SessionId'],
                'UnitUid'    => $unitUid,
            ];

            if ($lastMinutes !== null && $lastMinutes > 0) {
                $query['LastDateReceivedUtc'] = self::formatUtcDate(Carbon::now('UTC')->subMinutes($lastMinutes));
            }

            try {
                $response = self::buildTelcelHttpClient()->get($url, $query);
                $body = $response->json();
                if (!is_array($body)) {
                    $body = [];
                }

                // Reintento único si la sesión expiró
                if ((!$response->successful() || !self::isTelcelStatusOk($body)) && self::isTelcelSessionExpired($body, $response->status())) {
                    $auth = self::authenticate($username, $password, true);
                    if (!$auth->success) {
                        return $auth;
                    }

                    $query['UserIdGuid'] = $auth->data['UserIdGuid'];
                    $query['SessionId'] = $auth->data['SessionId'];

                    $response = self::buildTelcelHttpClient()->get($url, $query);
                    $body = $response->json();
                    if (!is_array($body)) {
                        $body = [];
                    }
                }

                if (!$response->successful() || !self::isTelcelStatusOk($body)) {
                    return new ApiResponse(
                        success: false,
                        data: ['raw' => $body],
                        message: self::extractTelcelErrorMessage($body, 'Error al consultar posiciones en Telcel GPS.'),
                        status: $response->status() ?: 400
                    );
                }

                $result = $body['Result'] ?? (array_is_list($body) ? $body : []);
                $positions = is_array($result) ? $result : [];

                $apiResponse = new ApiResponse(
                    success: true,
                    data: $positions,
                    message: 'Posiciones obtenidas correctamente de Telcel GPS.',
                    status: 200
                );

                Cache::put($cacheKey, $apiResponse, now()->addSeconds(20));

                return $apiResponse;
            } catch (Throwable $e) {
                Log::error('Excepción en Telcel GPS LatestPositionsList', [
                    'user'    => $username,
                    'unitUid' => $unitUid,
                    'error'   => $e->getMessage(),
                ]);

                return new ApiResponse(
                    success: false,
                    data: [],
                    message: 'Error al consultar posiciones en Telcel GPS: ' . $e->getMessage(),
                    status: 500
                );
            }
        };

        try {
            return Cache::lock($lockKey, 10)->block(5, $execute);
        } catch (Throwable $e) {
            return $execute();
        }
    }

    /**
     * Consulta la posición histórica de una unidad en una fecha/hora específica
     * (GET /Units/{Uid}/PositionAtTime).
     */
    public static function getPositionAtTime(
        ?string $username,
        ?string $password,
        string $uid,
        DateTimeInterface|string $dateTimeUtc
    ): ApiResponse {
        $username = trim((string) $username);
        $password = (string) $password;
        $uid = trim($uid);

        if ($uid === '') {
            return new ApiResponse(
                success: false,
                data: [],
                message: 'El Uid de la unidad es obligatorio.',
                status: 400
            );
        }

        $auth = self::authenticate($username, $password, false);
        if (!$auth->success) {
            return $auth;
        }

        $url = self::getTelcelBaseUrl() . '/units/' . rawurlencode($uid) . '/positionattime';
        $query = [
            'UserIdGuid'             => $auth->data['UserIdGuid'],
            'SessionId'              => $auth->data['SessionId'],
            'PointInTimeDateTimeUTC' => self::formatUtcDate($dateTimeUtc),
        ];

        try {
            $response = self::buildTelcelHttpClient()->get($url, $query);
            $body = $response->json();
            if (!is_array($body)) {
                $body = [];
            }

            if ((!$response->successful() || !self::isTelcelStatusOk($body)) && self::isTelcelSessionExpired($body, $response->status())) {
                $auth = self::authenticate($username, $password, true);
                if (!$auth->success) {
                    return $auth;
                }

                $query['UserIdGuid'] = $auth->data['UserIdGuid'];
                $query['SessionId'] = $auth->data['SessionId'];

                $response = self::buildTelcelHttpClient()->get($url, $query);
                $body = $response->json();
                if (!is_array($body)) {
                    $body = [];
                }
            }

            if (!$response->successful() || !self::isTelcelStatusOk($body)) {
                return new ApiResponse(
                    success: false,
                    data: ['raw' => $body],
                    message: self::extractTelcelErrorMessage($body, 'Error al consultar posición histórica en Telcel GPS.'),
                    status: $response->status() ?: 400
                );
            }

            return new ApiResponse(
                success: true,
                data: is_array($body['Result'] ?? null) ? $body['Result'] : $body,
                message: 'Posición histórica obtenida correctamente de Telcel GPS.',
                status: 200
            );
        } catch (Throwable $e) {
            Log::error('Excepción en Telcel GPS PositionAtTime', [
                'user'  => $username,
                'uid'   => $uid,
                'error' => $e->getMessage(),
            ]);

            return new ApiResponse(
                success: false,
                data: [],
                message: 'Error al consultar posición histórica en Telcel GPS: ' . $e->getMessage(),
                status: 500
            );
        }
    }

    /**
     * Extrae y normaliza los campos de telemetría de un elemento retornado por
     * LatestPositionsList o PositionAtTime.
     */
    public static function extractPositionData(array $entry): array
    {
        $pos = is_array($entry['Position'] ?? null) ? $entry['Position'] : $entry;

        $lat = $pos['Latitude'] ?? $pos['latitude'] ?? $pos['Lat'] ?? $entry['Latitude'] ?? 0;
        $lng = $pos['Longitude'] ?? $pos['longitude'] ?? $pos['Lon'] ?? $pos['Lng'] ?? $entry['Longitude'] ?? 0;
        $speed = $pos['Speed'] ?? $pos['speed'] ?? $entry['Speed'] ?? 0;
        $heading = $pos['Heading'] ?? $pos['heading'] ?? $pos['Direction'] ?? $pos['Course'] ?? $entry['Heading'] ?? null;
        $address = $pos['Address'] ?? $pos['address'] ?? $pos['Location'] ?? $entry['Address'] ?? null;
        $timestamp = $entry['LastReportedTimeLocal']
            ?? $entry['LastReportedTimeUTC']
            ?? $pos['LastReportedTimeLocal']
            ?? $pos['LastReportedTimeUtc']
            ?? $pos['LastReportedTimeUTC']
            ?? null;

        return [
            'uid'        => trim((string) ($entry['Uid'] ?? $entry['uid'] ?? '')),
            'imei'       => trim((string) ($entry['Imei'] ?? $entry['IMEI'] ?? $entry['imei'] ?? '')),
            'deviceName' => $entry['Name'] ?? $entry['name'] ?? null,
            'lat'        => is_numeric($lat) ? (float) $lat : 0.0,
            'lng'        => is_numeric($lng) ? (float) $lng : 0.0,
            'velocidad'  => is_numeric($speed) ? (float) $speed : 0.0,
            'heading'    => $heading,
            'address'    => $address,
            'timestamp'  => $timestamp,
        ];
    }

    /**
     * Normaliza un identificador textual (placas/económico/nombre) para comparaciones tolerantes.
     */
    public static function normalizeTelcelKey(string $value): string
    {
        return strtoupper(str_replace(['-', ' '], '', trim($value)));
    }
}
