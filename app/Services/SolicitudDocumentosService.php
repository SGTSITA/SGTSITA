<?php

namespace App\Services;

use App\Models\Cotizaciones;
use App\Models\DocumCotizacion;
use App\Traits\CommonTrait;
use Illuminate\Support\Facades\File;
use ZipArchive;

class SolicitudDocumentosService
{
    /**
     * Obtiene el resumen de la solicitud/cotización (incluyendo hermana Full si aplica)
     * y la lista completa de documentos físicos disponibles en disco.
     */
    public function obtenerResumenYDocumentos(int $cotizacionId): array
    {
        $cotizacion = $this->resolverCotizacion($cotizacionId);
        if (!$cotizacion) {
            abort(404, 'Solicitud o contenedor no encontrado.');
        }

        $cotizacionesGrupo = $this->obtenerGrupoCotizaciones($cotizacion);

        $contenedores = [];
        $documentos = [];

        foreach ($cotizacionesGrupo as $cot) {
            $doc = $cot->DocCotizacion;
            $numCont = trim((string) ($doc?->num_contenedor ?? ''));
            if ($numCont !== '') {
                $contenedores[] = $numCont;
            }

            $folderId = (int) $cot->id;
            $contLabel = $numCont !== '' ? $numCont : "COT-{$folderId}";

            $candidatos = [
                [
                    'archivo' => $doc?->boleta_liberacion,
                    'titulo'  => 'Boleta de Liberación',
                    'folio'   => $doc?->num_boleta_liberacion,
                ],
                [
                    'archivo' => $doc?->doda,
                    'titulo'  => 'DODA',
                    'folio'   => $doc?->num_doda,
                ],
                [
                    'archivo' => $doc?->doc_ccp,
                    'titulo'  => 'Formato para Carta Porte',
                    'folio'   => $doc?->num_carta_porte,
                ],
                [
                    'archivo' => $cot->carta_porte,
                    'titulo'  => 'Carta Porte (PDF)',
                    'folio'   => $doc?->num_carta_porte,
                ],
                [
                    'archivo' => $cot->carta_porte_xml,
                    'titulo'  => 'Carta Porte (XML)',
                    'folio'   => $doc?->num_carta_porte,
                ],
                [
                    'archivo' => $cot->img_boleta,
                    'titulo'  => 'Pre-Alta / Boleta',
                    'folio'   => $doc?->num_autorizacion,
                ],
                [
                    'archivo' => $doc?->boleta_patio,
                    'titulo'  => 'Boleta de Patio',
                    'folio'   => null,
                ],
                [
                    'archivo' => $doc?->boleta_vacio,
                    'titulo'  => 'Boleta de Vacío',
                    'folio'   => null,
                ],
                [
                    'archivo' => $doc?->doc_eir,
                    'titulo'  => 'EIR',
                    'folio'   => $doc?->eir,
                ],
                [
                    'archivo' => $doc?->evidencia_descarga,
                    'titulo'  => 'Evidencia de Descarga',
                    'folio'   => null,
                ],
                [
                    'archivo' => $doc?->comprobante_pago_pdf,
                    'titulo'  => 'Comprobante de Pago (PDF)',
                    'folio'   => null,
                ],
                [
                    'archivo' => $doc?->comprobante_pago_xml,
                    'titulo'  => 'Comprobante de Pago (XML)',
                    'folio'   => null,
                ],
            ];

            $vistos = [];
            foreach ($candidatos as $c) {
                $fileName = trim((string) ($c['archivo'] ?? ''));
                if ($fileName === '') {
                    continue;
                }

                $safeName = basename($fileName);
                $uniqueKey = $folderId . '|' . $safeName;
                if (isset($vistos[$uniqueKey])) {
                    continue;
                }

                $absPath = public_path("cotizaciones/cotizacion{$folderId}/{$safeName}");
                if (!File::exists($absPath) || !is_file($absPath)) {
                    continue;
                }

                $vistos[$uniqueKey] = true;
                $documentos[] = $this->construirMetadatosArchivo(
                    $cotizacion->id,
                    $folderId,
                    $safeName,
                    $absPath,
                    $c['titulo'],
                    trim((string) ($c['folio'] ?? '')),
                    $contLabel
                );
            }
        }

        $contenedores = array_values(array_unique($contenedores));
        $esFull = !empty($cotizacion->referencia_full) && count($cotizacionesGrupo) > 1;
        $pesoTotal = $cotizacionesGrupo->sum(fn ($c) => is_numeric($c->peso_contenedor) ? (float) $c->peso_contenedor : 0);

        return [
            'solicitud' => [
                'id'           => (int) $cotizacion->id,
                'contenedores' => !empty($contenedores) ? implode(' / ', $contenedores) : "Solicitud #{$cotizacion->id}",
                'es_full'      => $esFull,
                'cliente'      => $cotizacion->Cliente?->nombre ?? '-',
                'subcliente'   => $cotizacion->Subcliente?->nombre ?? '-',
                'origen'       => $cotizacion->origen ?: '-',
                'destino'      => $cotizacion->destino ?: '-',
                'estatus'      => $cotizacion->estatus ?: '-',
                'peso_total'   => $pesoTotal > 0 ? $pesoTotal : $cotizacion->peso_contenedor,
            ],
            'documentos' => $documentos,
        ];
    }

    /**
     * Valida y resuelve un archivo individual perteneciente estrictamente a esta solicitud (anti path-traversal).
     */
    public function resolverArchivoSeguro(int $cotizacionId, string $archivo, ?int $folderId = null): array
    {
        $resumen = $this->obtenerResumenYDocumentos($cotizacionId);
        $safeRequested = basename($archivo);

        foreach ($resumen['documentos'] as $doc) {
            if ($doc['nombre_archivo'] !== $safeRequested) {
                continue;
            }
            if ($folderId !== null && (int) $doc['folder_id'] !== $folderId) {
                continue;
            }
            if (File::exists($doc['abs_path']) && is_file($doc['abs_path'])) {
                return $doc;
            }
        }

        abort(404, 'El documento solicitado no existe o no pertenece a este contenedor.');
    }

    /**
     * Empaqueta todos los documentos existentes de la solicitud en un archivo ZIP temporal.
     */
    public function generarZipDocumentos(int $cotizacionId): array
    {
        $resumen = $this->obtenerResumenYDocumentos($cotizacionId);
        $documentos = $resumen['documentos'];

        if (empty($documentos)) {
            abort(404, 'Este contenedor no cuenta con documentos físicos disponibles para descargar.');
        }

        $tempDir = storage_path('app/temp');
        if (!File::exists($tempDir)) {
            File::makeDirectory($tempDir, 0755, true);
        }

        $slugCont = preg_replace('/[^A-Za-z0-9_-]+/', '_', $resumen['solicitud']['contenedores']);
        $slugCont = trim($slugCont, '_') ?: "solicitud_{$cotizacionId}";
        $downloadName = "documentos_{$slugCont}.zip";
        $zipPath = $tempDir . DIRECTORY_SEPARATOR . "solicitud_{$cotizacionId}_" . uniqid('', true) . '.zip';

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            abort(500, 'No se pudo crear el archivo ZIP de documentos.');
        }

        $nombresEnZip = [];
        $esFull = (bool) $resumen['solicitud']['es_full'];

        foreach ($documentos as $doc) {
            if (!File::exists($doc['abs_path'])) {
                continue;
            }

            $baseName = $esFull
                ? "{$doc['contenedor']}_{$doc['nombre_archivo']}"
                : $doc['nombre_archivo'];

            $entryName = $baseName;
            $contador = 2;
            while (isset($nombresEnZip[strtolower($entryName)])) {
                $ext = pathinfo($baseName, PATHINFO_EXTENSION);
                $sinExt = pathinfo($baseName, PATHINFO_FILENAME);
                $entryName = $ext !== '' ? "{$sinExt}_{$contador}.{$ext}" : "{$sinExt}_{$contador}";
                $contador++;
            }
            $nombresEnZip[strtolower($entryName)] = true;

            $zip->addFile($doc['abs_path'], $entryName);
        }

        $zip->close();

        return [
            'path'          => $zipPath,
            'download_name' => $downloadName,
        ];
    }

    private function resolverCotizacion(int $id): ?Cotizaciones
    {
        $cot = Cotizaciones::with(['DocCotizacion', 'Cliente', 'Subcliente'])->find($id);
        if ($cot) {
            return $cot;
        }

        $doc = DocumCotizacion::find($id);
        if ($doc && $doc->id_cotizacion) {
            return Cotizaciones::with(['DocCotizacion', 'Cliente', 'Subcliente'])->find($doc->id_cotizacion);
        }

        return null;
    }

    private function obtenerGrupoCotizaciones(Cotizaciones $cotizacion)
    {
        $refFull = trim((string) ($cotizacion->referencia_full ?? ''));
        if ($refFull !== '') {
            $grupo = Cotizaciones::with(['DocCotizacion', 'Cliente', 'Subcliente'])
                ->where('referencia_full', $refFull)
                ->orderByRaw("CASE WHEN jerarquia = 'Principal' THEN 0 ELSE 1 END")
                ->orderBy('id')
                ->get();

            if ($grupo->isNotEmpty()) {
                return $grupo;
            }
        }

        return collect([$cotizacion]);
    }

    private function construirMetadatosArchivo(
        int $solicitudId,
        int $folderId,
        string $safeName,
        string $absPath,
        string $titulo,
        string $folio,
        string $contenedor
    ): array {
        $ext = strtolower(pathinfo($absPath, PATHINFO_EXTENSION));
        $sizeBytes = (int) @filesize($absPath);
        $mtime = (int) @filemtime($absPath);

        $mime = 'application/octet-stream';
        if (function_exists('finfo_open')) {
            $finfo = @finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $detected = @finfo_file($finfo, $absPath);
                if (is_string($detected) && $detected !== '') {
                    $mime = $detected;
                }
                @finfo_close($finfo);
            }
        }

        $esPdf = $ext === 'pdf' || $mime === 'application/pdf';
        $esImagen = in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp'], true) || str_starts_with($mime, 'image/');

        return [
            'solicitud_id'    => $solicitudId,
            'folder_id'       => $folderId,
            'contenedor'      => $contenedor,
            'titulo'          => $titulo,
            'folio'           => $folio !== '' ? $folio : null,
            'nombre_archivo'  => $safeName,
            'abs_path'        => $absPath,
            'tipo'            => strtoupper($ext ?: 'ARCHIVO'),
            'mime_type'       => $mime,
            'es_pdf'          => $esPdf,
            'es_imagen'       => $esImagen,
            'previsualizable' => $esPdf || $esImagen,
            'fecha'           => $mtime > 0 ? date('Y-m-d H:i', $mtime) : '-',
            'fecha_letra'     => $mtime > 0 ? CommonTrait::obtenerFechaEnLetra(date('Y-m-d', $mtime)) : '-',
            'peso'            => CommonTrait::calculateFileSize($sizeBytes),
            'peso_bytes'      => $sizeBytes,
        ];
    }
}
