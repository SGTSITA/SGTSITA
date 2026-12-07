<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\Cotizaciones;
use App\Models\DocumCotizacion;
use App\Services\CotizacionesService;
use Illuminate\Console\Command;

class AuditoriaTipoViajeCommand extends Command
{
    private const DEFAULT_CONTENEDORES = [
        'ISZ24', 'ISZ25', 'IS491', 'S508', 'ZVD30',
        'EH201', 'ECA70', 'JCH1', 'IS538', 'ISZ32',
        'TU588', 'YHL3', 'MCH60',
    ];

    protected $signature = 'auditoria:tipo-viaje
        {--contenedores= : Lista separada por comas de contenedores o sufijos a buscar por LIKE (por defecto usa la lista reportada)}
        {--campo=tipo_viaje_seleccion : Campo a buscar en campos_modificados}
        {--csv= : (Opcional) Ruta de archivo CSV donde exportar el reporte}
        {--revertir-local : Regresar a modalidad local los contenedores encontrados en local_to_foraneo (solo los no planeados)}
        {--dry-run : Simular --revertir-local sin modificar la base de datos}';

    protected $description = 'Busca en activity_log modificaciones del campo tipo_viaje_seleccion para una lista de contenedores (LIKE) y opcionalmente los revierte de local_to_foraneo a local.';

    public function handle(CotizacionesService $cotizacionesService): int
    {
        $campo = trim((string) $this->option('campo')) ?: 'tipo_viaje_seleccion';
        $rawList = trim((string) $this->option('contenedores'));

        $terminos = $rawList !== ''
            ? array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', $rawList))))
            : self::DEFAULT_CONTENEDORES;

        if (empty($terminos)) {
            $this->error('No se especificaron contenedores a buscar.');
            return self::FAILURE;
        }

        $this->info("=== Auditoría de '{$campo}' para " . count($terminos) . " referencia(s) ===");
        $this->line('Términos: ' . implode(', ', $terminos));
        $this->newLine();

        // 1. Buscar contenedores en docum_cotizacion por LIKE (incluyendo formato XXX-SUFIJO)
        $docs = DocumCotizacion::where(function ($q) use ($terminos) {
            foreach ($terminos as $t) {
                $q->orWhere('num_contenedor', 'like', "%{$t}%");
            }
        })
            ->select(['id', 'id_cotizacion', 'num_contenedor'])
            ->get();

        $cotIds = $docs->pluck('id_cotizacion')->filter()->unique()->values()->all();
        $cotizacionesMap = Cotizaciones::whereIn('id', $cotIds)
            ->select(['id', 'tipo_viaje_seleccion', 'estatus', 'estatus_maniobra_id', 'en_patio', 'estatus_planeacion'])
            ->get()
            ->keyBy('id');

        $docPorCot = $docs->keyBy('id_cotizacion');

        // 2. Consultar activity_log por campos_modificados LIKE %campo% y cruce por model_id o referencia
        $logs = ActivityLog::with('user')
            ->where('campos_modificados', 'like', "%{$campo}%")
            ->where(function ($q) use ($cotIds, $terminos) {
                if (!empty($cotIds)) {
                    $q->where(function ($q2) use ($cotIds) {
                        $q2->where('model', 'Cotizaciones')
                            ->whereIn('model_id', $cotIds);
                    });
                }
                foreach ($terminos as $t) {
                    $q->orWhere('referencia', 'like', "%{$t}%");
                }
            })
            ->orderBy('model_id')
            ->orderBy('created_at')
            ->get();

        // Agrupar logs por model_id para ver también qué términos no tuvieron cambio o no se encontraron
        $filas = [];
        $cotsConLog = [];

        foreach ($logs as $log) {
            $old = $this->normalizarValores($log->old_values);
            $new = $this->normalizarValores($log->new_values);

            $cotId = $log->model_id;
            $cotsConLog[$cotId] = true;
            $doc = $docPorCot->get($cotId);
            $cotActual = $cotizacionesMap->get($cotId);

            $numContenedor = $doc?->num_contenedor ?: ($log->referencia ?: "Cot #{$cotId}");
            $terminoMatch = $this->resolverTermino($numContenedor, $terminos);

            $valorAnterior = $old[$campo] ?? '(N/D)';
            $valorNuevo = $new[$campo] ?? '(N/D)';
            $estatusCambio = (isset($old['estatus']) || isset($new['estatus']))
                ? (($old['estatus'] ?? '-') . ' -> ' . ($new['estatus'] ?? '-'))
                : '-';

            $usuario = $log->user
                ? trim(($log->user->name ?? '') . ' (' . ($log->user->email ?? 'ID:' . $log->user_id) . ')')
                : ($log->user_id ? "User #{$log->user_id}" : 'Sistema');

            $filas[] = [
                'termino' => $terminoMatch,
                'cotizacion_id' => $cotId,
                'contenedor' => $numContenedor,
                'fecha' => $log->created_at_local ?? (string) $log->created_at,
                'accion' => $log->action,
                'antes' => is_scalar($valorAnterior) ? (string) $valorAnterior : json_encode($valorAnterior),
                'despues' => is_scalar($valorNuevo) ? (string) $valorNuevo : json_encode($valorNuevo),
                'cambio_estatus' => $estatusCambio,
                'usuario' => $usuario,
                'ip' => $log->ip ?? '-',
                'estado_actual' => $cotActual
                    ? "{$cotActual->tipo_viaje_seleccion} | {$cotActual->estatus} (maniobra:{$cotActual->estatus_maniobra_id})"
                    : '-',
            ];
        }

        if (empty($filas)) {
            $this->warn("No se encontraron registros en activity_log con modificación en '{$campo}' para los términos indicados.");
        } else {
            $this->table(
                ['Término', 'Cot ID', 'Contenedor', 'Fecha (CDMX)', 'Acción', 'Antes', 'Después', 'Cambio Estatus', 'Usuario', 'IP', 'Estado Actual BD'],
                array_map('array_values', $filas)
            );
            $this->info('Total de modificaciones encontradas: ' . count($filas));
        }

        // 3. Resumen de contenedores encontrados en docum_cotizacion SIN cambio en auditoría (y términos no hallados)
        $sinCambio = [];
        foreach ($docs as $d) {
            if (!isset($cotsConLog[$d->id_cotizacion])) {
                $cotActual = $cotizacionesMap->get($d->id_cotizacion);
                $sinCambio[] = [
                    $this->resolverTermino($d->num_contenedor, $terminos),
                    $d->id_cotizacion,
                    $d->num_contenedor,
                    $cotActual?->tipo_viaje_seleccion ?? 'N/D',
                    $cotActual?->estatus ?? 'N/D',
                    $cotActual?->estatus_maniobra_id ?? 'N/D',
                ];
            }
        }

        if (!empty($sinCambio)) {
            $this->newLine();
            $this->comment("Contenedores hallados en BD SIN registro de cambio en '{$campo}' dentro de activity_log:");
            $this->table(['Término', 'Cot ID', 'Contenedor', 'Tipo Actual', 'Estatus Actual', 'Maniobra ID'], $sinCambio);
        }

        $noHallados = [];
        foreach ($terminos as $t) {
            $existe = $docs->contains(fn ($d) => stripos((string) $d->num_contenedor, $t) !== false)
                || $logs->contains(fn ($l) => stripos((string) $l->referencia, $t) !== false);
            if (!$existe) {
                $noHallados[] = $t;
            }
        }
        if (!empty($noHallados)) {
            $this->newLine();
            $this->warn('Términos sin coincidencias en docum_cotizacion ni activity_log: ' . implode(', ', $noHallados));
        }

        // 4. Exportación opcional a CSV
        $csvPath = $this->option('csv');
        if (!empty($csvPath) && !empty($filas)) {
            $fp = fopen($csvPath, 'w');
            if ($fp !== false) {
                // BOM UTF-8 para abrir limpio en Excel
                fwrite($fp, "\xEF\xBB\xBF");
                fputcsv($fp, ['Termino', 'Cotizacion ID', 'Contenedor', 'Fecha (CDMX)', 'Accion', 'Antes', 'Despues', 'Cambio Estatus', 'Usuario', 'IP', 'Estado Actual BD']);
                foreach ($filas as $f) {
                    fputcsv($fp, array_values($f));
                }
                fclose($fp);
                $this->info("Reporte exportado a CSV: {$csvPath}");
            } else {
                $this->error("No se pudo escribir el archivo CSV en: {$csvPath}");
            }
        }

        // 5. Reversión opcional de local_to_foraneo -> local
        if ($this->option('revertir-local')) {
            $dryRun = (bool) $this->option('dry-run');
            $this->newLine();
            $this->info('=== Reversión a modalidad LOCAL ===');
            if ($dryRun) {
                $this->warn('MODO DRY-RUN: No se modificará ningún registro en la base de datos.');
            }

            $candidatos = [];
            $omitidos = [];

            foreach ($docs as $d) {
                $cot = $cotizacionesMap->get($d->id_cotizacion);
                if (!$cot) {
                    continue;
                }

                if ($cot->tipo_viaje_seleccion !== 'local_to_foraneo') {
                    $omitidos[] = [$d->id_cotizacion, $d->num_contenedor, $cot->tipo_viaje_seleccion, $cot->estatus, 'Ya no es local_to_foraneo'];
                    continue;
                }

                if (!empty($cot->estatus_planeacion) && (int) $cot->estatus_planeacion === 1) {
                    $omitidos[] = [$d->id_cotizacion, $d->num_contenedor, $cot->tipo_viaje_seleccion, $cot->estatus, 'Ya está planeado en foráneo'];
                    continue;
                }

                if (!in_array($cot->estatus, ['Documentos Faltantes', 'Pendiente'], true)) {
                    $omitidos[] = [$d->id_cotizacion, $d->num_contenedor, $cot->tipo_viaje_seleccion, $cot->estatus, "Estatus '{$cot->estatus}' no reversible automáticamente"];
                    continue;
                }

                $candidatos[] = [
                    'id' => $cot->id,
                    'contenedor' => $d->num_contenedor,
                    'tipo_actual' => $cot->tipo_viaje_seleccion,
                    'estatus_actual' => $cot->estatus,
                    'maniobra_id' => $cot->estatus_maniobra_id,
                ];
            }

            if (!empty($omitidos)) {
                $this->comment('Omitidos (no se tocarán):');
                $this->table(['Cot ID', 'Contenedor', 'Tipo Actual', 'Estatus Actual', 'Motivo'], $omitidos);
            }

            if (empty($candidatos)) {
                $this->warn('No hay contenedores elegibles para revertir a local.');
                return self::SUCCESS;
            }

            $this->info('Contenedores a revertir a LOCAL (tipo_viaje_seleccion=local, en_patio=1, estatus=Documentos Faltantes, fecha_entrega=null):');
            $this->table(
                ['Cot ID', 'Contenedor', 'Tipo Actual', 'Estatus Actual', 'Maniobra ID'],
                array_map('array_values', $candidatos)
            );

            if ($dryRun) {
                $this->comment('Simulación finalizada sin cambios. Para aplicar realmente, ejecute sin --dry-run.');
                return self::SUCCESS;
            }

            if (!$this->confirm('¿Confirma revertir ' . count($candidatos) . ' contenedor(es) a modalidad LOCAL?', false)) {
                $this->warn('Reversión cancelada por el usuario.');
                return self::SUCCESS;
            }

            $idsRevertir = array_column($candidatos, 'id');
            $res = $cotizacionesService->revertirForaneo($idsRevertir, null);
            $this->info(($res['Mensaje'] ?? 'Reversión completada.') . ' Total revertidos: ' . count($idsRevertir));
        }

        return self::SUCCESS;
    }

    private function normalizarValores($raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (is_string($raw) && $raw !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return [];
    }

    private function resolverTermino(string $texto, array $terminos): string
    {
        foreach ($terminos as $t) {
            if (stripos($texto, $t) !== false) {
                return $t;
            }
        }
        return '-';
    }
}
