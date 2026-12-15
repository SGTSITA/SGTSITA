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

    /**
     * Construye las filas legibles (con old_values y new_values descifrados) para exportar a Excel.
     * Reutiliza buscarLogs() para garantizar 100% sincronización con los filtros en pantalla.
     */
    public function construirFilasExportacion(array $filtros): Collection
    {
        $logs = $this->buscarLogs($filtros);

        return $logs->map(function (ActivityLog $log) {
            $old = AuditoriaCifrado::safeDecrypt($log->old_values);
            $new = AuditoriaCifrado::safeDecrypt($log->new_values);
            $old = is_array($old) ? $old : [];
            $new = is_array($new) ? $new : [];

            $campos = [];
            if (!empty($log->campos_modificados)) {
                $decoded = json_decode($log->campos_modificados, true);
                $campos = is_array($decoded) ? $decoded : [$log->campos_modificados];
            }

            $keys = !empty($campos)
                ? collect($campos)
                : collect(array_keys($old))->merge(array_keys($new))->unique();

            $lineasCambio = [];
            foreach ($keys as $key) {
                $vOld = $old[$key] ?? null;
                $vNew = $new[$key] ?? null;
                if ($vOld !== $vNew) {
                    $strOld = is_scalar($vOld) ? (string) $vOld : ($vOld === null ? '—' : json_encode($vOld, JSON_UNESCAPED_UNICODE));
                    $strNew = is_scalar($vNew) ? (string) $vNew : ($vNew === null ? '—' : json_encode($vNew, JSON_UNESCAPED_UNICODE));
                    $lineasCambio[] = "{$key}: {$strOld} -> {$strNew}";
                }
            }

            return [
                'fecha' => $log->created_at_local ?? (string) $log->created_at,
                'usuario' => $log->user?->name ?? 'Sistema',
                'correo' => $log->user?->email ?? '',
                'empresa' => $log->empresa?->nombre ?? 'Sistema',
                'modelo' => $log->modelo_label ?: $log->model,
                'model_id' => $log->model_id,
                'referencia' => $log->referencia ?? '',
                'accion' => strtoupper((string) $log->action),
                'campos_modificados' => implode(', ', $campos),
                'detalle_cambios' => implode("\n", $lineasCambio),
                'ip' => $log->ip ?? '',
            ];
        })->values();
    }
}
