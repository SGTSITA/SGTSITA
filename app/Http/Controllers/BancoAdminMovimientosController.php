<?php

namespace App\Http\Controllers;

use App\Http\Requests\EliminarMovimientoBancarioRequest;
use App\Http\Requests\ToggleSaldoNegativoCuentaRequest;
use App\Services\BancosAdminService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BancoAdminMovimientosController extends Controller
{
    public function __construct(
        private readonly BancosAdminService $bancosAdminService
    ) {
        $this->middleware(function ($request, $next) {
            $user = auth()->user();
            if (!$user || (int) $user->es_admin !== 1) {
                abort(403, 'Acceso exclusivo para administradores del sistema.');
            }

            return $next($request);
        });
    }

    public function index(): View
    {
        $catalogos = $this->bancosAdminService->obtenerCatalogosFiltros();
        $empresaActualId = (int) (auth()->user()?->id_empresa ?? 0);

        return view('bancos.admin-movimientos', [
            'empresas'        => $catalogos['empresas'],
            'cuentas'         => $catalogos['cuentas'],
            'empresaActualId' => $empresaActualId,
        ]);
    }

    public function data(Request $request): JsonResponse
    {
        $payload = $this->bancosAdminService->listarMovimientos([
            'empresa_id'         => $request->query('empresa_id'),
            'cuenta_bancaria_id' => $request->query('cuenta_bancaria_id'),
            'fecha_inicio'       => $request->query('fecha_inicio'),
            'fecha_fin'          => $request->query('fecha_fin'),
            'solo_eliminables'   => $request->query('solo_eliminables', '1'),
            'q'                  => $request->query('q'),
        ]);

        return response()->json($payload);
    }

    public function impacto(int $id): JsonResponse
    {
        $impacto = $this->bancosAdminService->obtenerImpactoEliminacion($id);

        return response()->json($impacto);
    }

    public function destroy(EliminarMovimientoBancarioRequest $request, int $id): JsonResponse
    {
        $validated = $request->validated();

        $resultado = $this->bancosAdminService->eliminarMovimientoAuditado(
            movimientoId: $id,
            motivo: $validated['motivo'],
            user: $request->user(),
            ip: $request->ip(),
            userAgent: $request->userAgent()
        );

        return response()->json($resultado);
    }

    public function toggleSaldoNegativo(ToggleSaldoNegativoCuentaRequest $request, int $id): JsonResponse
    {
        $validated = $request->validated();

        $resultado = $this->bancosAdminService->actualizarPermiteSaldoNegativo(
            cuentaId: $id,
            permite: (bool) $validated['permite_saldo_negativo'],
            adminUserId: (int) auth()->id()
        );

        return response()->json($resultado);
    }
}
