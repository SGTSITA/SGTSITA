<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\DocumCotizacion;
use Illuminate\Support\Collection;

class AuditoriaConsultaService
{
    public function __construct(
        protected AuditoriaModelMapperService $mapperService
    ) {
    }

    /**
     * Normaliza un texto con uno o varios contenedores/referencias separados por comas,
     * punto y coma, espacios o saltos de línea.
     *
     * @return array<int, string>
     */
    public function parsearReferencias(?string $raw): array
    {
        if ($raw === null || trim($raw) === '') {
            return [];
        }

        $partes = preg_split('/[\s,;]+/', trim($raw)) ?: [];

        return array_values(array_unique(array_filter(
            array_map(static fn ($t) => trim((string) $t, " \t\n\r\0\x0B.,;"), $partes),
            static fn ($t) => $t !== ''
        )));
    }

    /**
     * Consulta los registros de auditoría aplicando filtros.
     * Cuando se proporcionan una o más referencias/contenedores, se ignora el filtro de fechas
     * y se busca por LIKE tanto en activity_log.referencia como en docum_cotizacion.num_contenedor.
     */
    public function buscarLogs(array $filtros): Collection
    {
        $query = ActivityLog::with(['user', 'empresa'])
            ->orderByDesc('created_at');

        $terminos = $this->parsearReferencias($filtros['referencia'] ?? null);

        // Si hay búsqueda por referencia(s)/contenedor(es), ignorar el rango de fechas
        if (empty($terminos) && !empty($filtros['fecha_inicio']) && !empty($filtros['fecha_fin'])) {
            $query->whereBetween('created_at', [
                $filtros['fecha_inicio'] . ' 00:00:00',
                $filtros['fecha_fin'] . ' 23:59:59',
            ]);
        }

        if (!empty($terminos)) {
            $cotIds = DocumCotizacion::where(function ($q) use ($terminos) {
                foreach ($terminos as $t) {
                    $q->orWhere('num_contenedor', 'like', "%{$t}%");
                }
            })
                ->pluck('id_cotizacion')
                ->filter()
                ->unique()
                ->values()
                ->all();

            $query->where(function ($q) use ($terminos, $cotIds) {
                foreach ($terminos as $t) {
                    $q->orWhere('referencia', 'like', "%{$t}%");
                }
                if (!empty($cotIds)) {
                    $q->orWhere(function ($q2) use ($cotIds) {
                        $q2->where('model', 'Cotizaciones')
                            ->whereIn('model_id', $cotIds);
                    });
                }
            });
        }

        $campoModificado = trim((string) ($filtros['campo_modificado'] ?? ''));
        if ($campoModificado !== '') {
            $query->where('campos_modificados', 'like', "%{$campoModificado}%");
        }

        $modulosInput = $filtros['modulos'] ?? $filtros['modulo'] ?? $filtros['model'] ?? null;
        if (!empty($modulosInput)) {
            $modelos = $this->mapperService->getModelosPorClaves($modulosInput);
            if (!empty($modelos)) {
                $query->whereIn('model', $modelos);
            }
        }

        if (!empty($filtros['empresa_id'])) {
            $query->where('empresa_id', $filtros['empresa_id']);
        }

        $logs = $query->limit(5000)->get();

        $logs->each(function ($log) {
            $log->modelo_label = $this->mapperService->getEtiquetaAmigable($log->model);
        });

        return $logs;
    }
}
