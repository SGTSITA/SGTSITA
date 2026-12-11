<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProbarConexionGpsRequest;
use App\Services\GpsAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GpsAdminController extends Controller
{
    public function __construct(
        private readonly GpsAdminService $gpsAdminService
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
}
