<?php

namespace App\Http\Controllers;

use App\Exports\ReporteComparativoExport;
use App\Http\Requests\ReporteComparativoRequest;
use App\Services\ReporteriaComparativoService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;
use Maatwebsite\Excel\Facades\Excel;

class ReporteriaComparativoController extends Controller
{
    public function __construct(protected ReporteriaComparativoService $comparativoService)
    {
        $this->middleware(function ($request, $next) {
            $user = Auth::user();
            if (!$user || ((int) ($user->es_admin ?? 0) !== 1 && !$user->can('compartivo-costos'))) {
                abort(403, 'No tienes permiso para acceder al Reporte Comparativo.');
            }

            return $next($request);
        });
    }

    public function index()
    {
        $idEmpresa = (int) Auth::user()->id_empresa;
        $catalogos = $this->comparativoService->getCatalogosFiltros($idEmpresa);

        return view('reporteria.comparativo.index', $catalogos);
    }

    public function data(ReporteComparativoRequest $request)
    {
        $idEmpresa = (int) Auth::user()->id_empresa;
        $resultado = $this->comparativoService->obtenerComparativo($idEmpresa, $request->validated());

        return response()->json([
            'ok' => true,
            'data' => $resultado['filas'],
            'resumen' => $resultado['resumen'],
            'periodo' => $resultado['periodo'],
            'catalogos_periodo' => $resultado['catalogos_periodo'] ?? null,
        ]);
    }

    public function export(ReporteComparativoRequest $request)
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);

        $validated = $request->validated();
        $idEmpresa = (int) Auth::user()->id_empresa;
        $empresaNombre = Auth::user()?->Empresa?->nombre ?? 'SGTSITA';
        $mostrarDiferencia = (bool) ($validated['mostrar_diferencia'] ?? false);
        $tipoExport = $validated['tipo_export'] ?? 'pdf';
        $preview = (bool) ($validated['preview'] ?? false);

        $resultado = $this->comparativoService->obtenerComparativo($idEmpresa, $validated);
        $timestamp = now()->format('Ymd_His');

        if ($tipoExport === 'excel') {
            return Excel::download(
                new ReporteComparativoExport($resultado, $empresaNombre, $mostrarDiferencia),
                "Reporte_Comparativo_{$timestamp}.xlsx"
            );
        }

        $pdf = Pdf::loadView('reporteria.comparativo.pdf', [
            'filas' => $resultado['filas'],
            'resumen' => $resultado['resumen'],
            'periodo' => $resultado['periodo'],
            'empresaNombre' => $empresaNombre,
            'mostrarDiferencia' => $mostrarDiferencia,
        ])
            ->setOptions([
                'isRemoteEnabled' => false,
                'enable_font_subsetting' => true,
            ])
            ->setPaper('letter', 'landscape');

        if ($preview) {
            return response($pdf->output(), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="Reporte_Comparativo_Preview.pdf"',
            ]);
        }

        return $pdf->download("Reporte_Comparativo_{$timestamp}.pdf");
    }
}
