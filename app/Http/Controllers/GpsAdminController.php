<?php

namespace App\Http\Controllers;

use App\Http\Requests\GuardarConfigGlobalPushRequest;
use App\Http\Requests\ProbarConexionGpsRequest;
use App\Http\Requests\SimularGlobalPushRequest;
use App\Services\GlobalGpsPushService;
use App\Services\GpsAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GpsAdminController extends Controller
{
    public function __construct(
        private readonly GpsAdminService $gpsAdminService,
        private readonly GlobalGpsPushService $globalGpsPushService
    ) {
        $this->middleware(function ($request, $next) {
            $user = auth()->user();
            if (!$user || ((int) $user->es_admin !== 1 && !$user->can('monitor-gps-adm'))) {
                abort(403, 'Acceso exclusivo para administradores del sistema.');
            }

            return $next($request);
        });
    }

    public function index(): View
    {
        $companias = $this->gpsAdminService->obtenerCompaniasGps();

        return view('admin.gps_monitor.index', compact('companias'));
    }

    public function data(Request $request): JsonResponse
    {
        $payload = $this->gpsAdminService->obtenerResumenYListados([
            'gps_company_id' => $request->query('gps_company_id'),
            'estado'         => $request->query('estado'),
            'q'              => $request->query('q'),
        ]);

        return response()->json($payload);
    }

    public function probarConexion(ProbarConexionGpsRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $resultado = $this->gpsAdminService->probarConexion(
            origen: $validated['origen'],
            registroId: (int) $validated['id'],
            forzarRefresh: (bool) ($validated['forzar_refresh'] ?? false)
        );

        return response()->json($resultado);
    }

    public function logs(Request $request): JsonResponse
    {
        $logs = $this->gpsAdminService->leerLogsGps([
            'proveedor' => $request->query('proveedor'),
            'nivel'     => $request->query('nivel'),
            'q'         => $request->query('q'),
            'limite'    => $request->query('limite', 150),
        ]);

        return response()->json($logs);
    }

    public function limpiarCooldown(): JsonResponse
    {
        return response()->json($this->gpsAdminService->limpiarCooldownGlobalGps());
    }

    public function pushResumen(Request $request): JsonResponse
    {
        return response()->json($this->globalGpsPushService->obtenerResumenPanel([
            'q'           => $request->query('q'),
            'tipo_evento' => $request->query('tipo_evento'),
        ]));
    }

    public function guardarPushConfig(GuardarConfigGlobalPushRequest $request): JsonResponse
    {
        $config = $this->globalGpsPushService->guardarConfig(
            $request->validated(),
            auth()->id()
        );

        return response()->json([
            'success' => true,
            'message' => 'Configuración HTTP Push guardada correctamente.',
            'enabled' => (bool) $config->enabled,
        ]);
    }

    public function rotarPushToken(): JsonResponse
    {
        $res = $this->globalGpsPushService->rotarToken(auth()->id());

        return response()->json([
            'success'      => true,
            'message'      => 'Token permanente generado y guardado de forma cifrada.',
            'token'        => $res['token'],
            'token_masked' => $res['token_masked'],
            'header_name'  => $res['header_name'],
            'token_origen' => $res['token_origen'],
        ]);
    }

    public function revelarPushToken(): JsonResponse
    {
        $config = $this->globalGpsPushService->obtenerConfig(true);
        $token = $this->globalGpsPushService->obtenerTokenPlano($config);

        return response()->json([
            'success'     => $token !== '',
            'token'       => $token,
            'header_name' => $config?->header_name ?: 'accessToken',
            'webhook_url' => url('/api/webhooks/global-gps/push'),
            'message'     => $token !== '' ? 'Token obtenido.' : 'Aún no hay token configurado. Genera uno primero.',
        ]);
    }

    public function simularPush(SimularGlobalPushRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $res = $this->globalGpsPushService->simularPush(
            dataType: $validated['data_type'],
            imei: $validated['imei'],
            lat: isset($validated['lat']) ? (float) $validated['lat'] : null,
            lng: isset($validated['lng']) ? (float) $validated['lng'] : null,
            alarmCode: $validated['alarm_code'] ?? null,
            sourceIp: (string) $request->ip()
        );

        return response()->json($res);
    }
}
