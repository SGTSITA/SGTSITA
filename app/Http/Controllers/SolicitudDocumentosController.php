<?php

namespace App\Http\Controllers;

use App\Services\SolicitudDocumentosService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SolicitudDocumentosController extends Controller
{
    public function __construct(
        private readonly SolicitudDocumentosService $documentosService
    ) {
        $this->middleware(function ($request, $next) {
            $user = auth()->user();
            if (!$user || !$user->can('documentos-solic-entrantes')) {
                abort(403, 'No cuenta con el permiso documentos-solic-entrantes.');
            }

            return $next($request);
        });
    }

    public function index(int $id): View
    {
        $data = $this->documentosService->obtenerResumenYDocumentos($id);

        return view('cotizaciones.solicitudes_documentos', [
            'solicitud'  => $data['solicitud'],
            'documentos' => $data['documentos'],
        ]);
    }

    public function ver(Request $request, int $id, string $archivo): BinaryFileResponse
    {
        $folderId = $request->filled('folder') ? (int) $request->query('folder') : null;
        $doc = $this->documentosService->resolverArchivoSeguro($id, $archivo, $folderId);

        return response()->file($doc['abs_path'], [
            'Content-Type'        => $doc['mime_type'],
            'Content-Disposition' => 'inline; filename="' . $doc['nombre_archivo'] . '"',
        ]);
    }

    public function descargar(Request $request, int $id, string $archivo): BinaryFileResponse
    {
        $folderId = $request->filled('folder') ? (int) $request->query('folder') : null;
        $doc = $this->documentosService->resolverArchivoSeguro($id, $archivo, $folderId);

        return response()->download($doc['abs_path'], $doc['nombre_archivo']);
    }

    public function descargarZip(int $id): BinaryFileResponse
    {
        $zipInfo = $this->documentosService->generarZipDocumentos($id);

        return response()->download($zipInfo['path'], $zipInfo['download_name'])->deleteFileAfterSend(true);
    }
}
