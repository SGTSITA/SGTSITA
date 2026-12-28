<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Bancos;
use App\Models\CatBancoCuentasMovimientos;
use App\Models\Empresas;
use App\Models\Poliza;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BancosAdminService
{
    public const ORIGENES_ELIMINABLES = ['manual', 'ajuste'];

    /**
     * Retorna empresas y cuentas bancarias para poblar los filtros del panel admin.
     */
    public function obtenerCatalogosFiltros(): array
    {
        $empresas = Empresas::withoutGlobalScopes()
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'estatus'])
            ->map(fn ($e) => [
                'id'      => (int) $e->id,
                'nombre'  => (string) $e->nombre,
                'estatus' => (int) ($e->estatus ?? 1),
            ])
            ->values()
            ->all();

        $tieneColNegativo = \Illuminate\Support\Facades\Schema::hasColumn('bancos', 'permite_saldo_negativo');

        $cuentas = DB::table('bancos as b')
            ->leftJoin('cat_bancos as cb', 'cb.id', '=', 'b.cat_banco_id')
            ->leftJoin('empresas as e', 'e.id', '=', 'b.id_empresa')
            ->whereNull('b.deleted_at')
            ->select(
                'b.id',
                'b.id_empresa',
                'b.nombre_beneficiario',
                'b.cuenta_bancaria',
                'b.moneda',
                'b.estado',
                $tieneColNegativo ? 'b.permite_saldo_negativo' : DB::raw('0 as permite_saldo_negativo'),
                'cb.nombre as banco_nombre',
                'e.nombre as empresa_nombre'
            )
            ->orderBy('e.nombre')
            ->orderBy('b.nombre_beneficiario')
            ->get()
            ->map(function ($c) {
                $banco = $c->banco_nombre ?: 'Banco';
                $cta = $c->cuenta_bancaria ? " ({$c->cuenta_bancaria})" : '';
                $moneda = $c->moneda ? " · {$c->moneda}" : '';
                return [
                    'id'                     => (int) $c->id,
                    'id_empresa'             => (int) $c->id_empresa,
                    'empresa'                => $c->empresa_nombre ?: "Empresa #{$c->id_empresa}",
                    'label'                  => trim("{$banco} - {$c->nombre_beneficiario}{$cta}{$moneda}"),
                    'estado'                 => (int) ($c->estado ?? 1),
                    'permite_saldo_negativo' => (bool) ($c->permite_saldo_negativo ?? false),
                ];
            })
            ->values()
            ->all();

        return [
            'empresas' => $empresas,
            'cuentas'  => $cuentas,
        ];
    }

    /**
     * Lista movimientos bancarios filtrados por empresa (opcional/todas), rango de fechas,
     * cuenta bancaria (opcional), elegibilidad y búsqueda de texto.
     */
    public function listarMovimientos(array $filtros = []): array
    {
        $empresaId = isset($filtros['empresa_id']) && $filtros['empresa_id'] !== '' && $filtros['empresa_id'] !== 'all'
            ? (int) $filtros['empresa_id']
            : null;
        $cuentaId = !empty($filtros['cuenta_bancaria_id']) ? (int) $filtros['cuenta_bancaria_id'] : null;
        $fechaInicio = !empty($filtros['fecha_inicio'])
            ? Carbon::parse($filtros['fecha_inicio'])->toDateString()
            : now()->subDays(30)->toDateString();
        $fechaFin = !empty($filtros['fecha_fin'])
            ? Carbon::parse($filtros['fecha_fin'])->toDateString()
            : now()->toDateString();
        $soloEliminables = filter_var($filtros['solo_eliminables'] ?? true, FILTER_VALIDATE_BOOLEAN);
        $busqueda = trim((string) ($filtros['q'] ?? ''));

        $query = DB::table('cat_bancos_cuentas_movimientos as m')
            ->join('bancos as b', 'b.id', '=', 'm.cuenta_bancaria_id')
            ->leftJoin('cat_bancos as cb', 'cb.id', '=', 'b.cat_banco_id')
            ->leftJoin('empresas as emp', 'emp.id', '=', 'b.id_empresa')
            ->leftJoin('users as u', 'u.id', '=', 'm.user_id')
            ->leftJoin('polizas as p', 'p.id', '=', 'm.poliza_id')
            ->select(
                'm.id',
                'm.cuenta_bancaria_id',
                'm.fecha_movimiento',
                'm.concepto',
                'm.referencia',
                'm.tipo',
                'm.monto',
                'm.origen',
                'm.tipo_concepto',
                'm.referenciaable_type',
                'm.referenciaable_id',
                'm.cancelado',
                'm.poliza_id',
                'm.created_at',
                'b.id_empresa',
                'b.nombre_beneficiario',
                'b.cuenta_bancaria',
                'b.moneda',
                'cb.nombre as banco_nombre',
                'emp.nombre as empresa_nombre',
                'u.name as usuario_nombre',
                'p.folio as poliza_folio',
                'p.tipo as poliza_tipo'
            )
            ->whereDate('m.fecha_movimiento', '>=', $fechaInicio)
            ->whereDate('m.fecha_movimiento', '<=', $fechaFin)
            ->when($empresaId, fn ($q) => $q->where('b.id_empresa', $empresaId))
            ->when($cuentaId, fn ($q) => $q->where('m.cuenta_bancaria_id', $cuentaId))
            ->when($soloEliminables, function ($q) {
                $q->whereIn(DB::raw('LOWER(COALESCE(m.origen, ""))'), self::ORIGENES_ELIMINABLES)
                    ->where(function ($sub) {
                        $sub->whereNull('m.referenciaable_type')->orWhere('m.referenciaable_type', '');
                    })
                    ->where(function ($sub) {
                        $sub->whereNull('m.referenciaable_id')->orWhere('m.referenciaable_id', 0);
                    });
            })
            ->when($busqueda !== '', function ($q) use ($busqueda) {
                $like = '%' . $busqueda . '%';
                $q->where(function ($sub) use ($like) {
                    $sub->where('m.concepto', 'like', $like)
                        ->orWhere('m.referencia', 'like', $like)
                        ->orWhere('b.nombre_beneficiario', 'like', $like)
                        ->orWhere('b.cuenta_bancaria', 'like', $like)
                        ->orWhere('emp.nombre', 'like', $like)
                        ->orWhere('p.folio', 'like', $like)
                        ->orWhere('m.id', 'like', $like);
                });
            })
            ->orderByDesc('m.fecha_movimiento')
            ->orderByDesc('m.id')
            ->limit(500);

        $rows = $query->get();
        $ids = $rows->pluck('id')->all();

        $idsEnGastoPagos = !empty($ids)
            ? DB::table('gasto_pagos')->whereIn('movimiento_bancario_id', $ids)->pluck('movimiento_bancario_id')->flip()->all()
            : [];
        $idsEnDineroContenedor = !empty($ids)
            ? DB::table('dinero_contenedor')->whereIn('id_movimiento_bancario', $ids)->pluck('id_movimiento_bancario')->flip()->all()
            : [];

        $movimientos = [];
        $totalEliminables = 0;
        $totalProtegidos = 0;

        foreach ($rows as $r) {
            $eval = $this->evaluarFilaElegibilidad($r, isset($idsEnGastoPagos[$r->id]), isset($idsEnDineroContenedor[$r->id]));
            if ($soloEliminables && !$eval['eliminable']) {
                continue;
            }
            if ($eval['eliminable']) {
                $totalEliminables++;
            } else {
                $totalProtegidos++;
            }

            $movimientos[] = [
                'id'              => (int) $r->id,
                'id_empresa'      => (int) $r->id_empresa,
                'empresa'         => $r->empresa_nombre ?: "Empresa #{$r->id_empresa}",
                'fecha'           => $r->fecha_movimiento ? Carbon::parse($r->fecha_movimiento)->format('Y-m-d') : '-',
                'cuenta_id'       => (int) $r->cuenta_bancaria_id,
                'cuenta_label'    => trim(($r->banco_nombre ?: 'Banco') . ' · ' . ($r->nombre_beneficiario ?: '') . ($r->cuenta_bancaria ? " ({$r->cuenta_bancaria})" : '')),
                'moneda'          => $r->moneda ?: 'MXN',
                'tipo'            => (string) $r->tipo,
                'monto'           => round((float) $r->monto, 2),
                'concepto'        => (string) ($r->concepto ?? ''),
                'referencia'      => (string) ($r->referencia ?? ''),
                'origen'          => (string) ($r->origen ?? ''),
                'tipo_concepto'   => (string) ($r->tipo_concepto ?? ''),
                'poliza_id'       => $r->poliza_id ? (int) $r->poliza_id : null,
                'poliza_folio'    => $r->poliza_folio ?: null,
                'poliza_tipo'     => $r->poliza_tipo ?: null,
                'usuario'         => $r->usuario_nombre ?: '-',
                'cancelado'       => (bool) $r->cancelado,
                'eliminable'      => $eval['eliminable'],
                'motivo_bloqueo'  => $eval['motivo_bloqueo'],
            ];
        }

        return [
            'kpis' => [
                'total'       => count($movimientos),
                'eliminables' => $totalEliminables,
                'protegidos'  => $totalProtegidos,
                'fecha_inicio' => $fechaInicio,
                'fecha_fin'    => $fechaFin,
            ],
            'movimientos' => $movimientos,
        ];
    }

    /**
     * Obtiene la vista previa exacta del impacto (movimiento + póliza + asientos) antes de borrar.
     */
    public function obtenerImpactoEliminacion(int $movimientoId): array
    {
        $mov = CatBancoCuentasMovimientos::with(['cuentaBancaria.catBanco', 'usuario'])->findOrFail($movimientoId);
        $eval = $this->validarElegibilidadModelo($mov);

        if (!$eval['eliminable']) {
            throw ValidationException::withMessages([
                'movimiento' => [$eval['motivo_bloqueo']],
            ]);
        }

        $polizas = $this->resolverPolizasAsociadas($mov);
        $empresaNombre = Empresas::withoutGlobalScopes()
            ->where('id', $mov->cuentaBancaria?->id_empresa)
            ->value('nombre') ?: ('Empresa #' . ($mov->cuentaBancaria?->id_empresa ?? 0));

        $polizasDetalle = [];
        $totalAsientos = 0;
        foreach ($polizas as $pol) {
            $asientos = $pol->movimientos->map(function ($as) {
                return [
                    'id'     => (int) $as->id,
                    'codigo' => $as->cuentaContable?->codigo ?? '-',
                    'cuenta' => $as->cuentaContable?->nombre ?? ('Cuenta #' . $as->cuenta_contable_id),
                    'debe'   => round((float) $as->debe, 2),
                    'haber'  => round((float) $as->haber, 2),
                    'concepto' => (string) ($as->concepto ?? ''),
                ];
            })->values()->all();

            $totalAsientos += count($asientos);
            $polizasDetalle[] = [
                'id'          => (int) $pol->id,
                'folio'       => (string) ($pol->folio ?: "POL-{$pol->id}"),
                'tipo'        => (string) $pol->tipo,
                'fecha'       => $pol->fecha ? Carbon::parse($pol->fecha)->format('Y-m-d') : '-',
                'concepto'    => (string) ($pol->concepto ?? ''),
                'total_debe'  => round((float) $pol->total_debe, 2),
                'total_haber' => round((float) $pol->total_haber, 2),
                'asientos'    => $asientos,
            ];
        }

        $efectoSaldo = $mov->tipo === 'abono'
            ? 'Al eliminar este ABONO, el saldo de la cuenta bancaria disminuirá en $' . number_format((float) $mov->monto, 2) . '.'
            : 'Al eliminar este CARGO, el saldo de la cuenta bancaria aumentará en $' . number_format((float) $mov->monto, 2) . '.';

        return [
            'movimiento' => [
                'id'           => (int) $mov->id,
                'id_empresa'   => (int) ($mov->cuentaBancaria?->id_empresa ?? 0),
                'empresa'      => $empresaNombre,
                'cuenta_label' => trim(($mov->cuentaBancaria?->catBanco?->nombre ?: 'Banco') . ' · ' . ($mov->cuentaBancaria?->nombre_beneficiario ?: '') . ($mov->cuentaBancaria?->cuenta_bancaria ? " ({$mov->cuentaBancaria->cuenta_bancaria})" : '')),
                'fecha'        => $mov->fecha_movimiento ? $mov->fecha_movimiento->format('Y-m-d') : '-',
                'tipo'         => (string) $mov->tipo,
                'monto'        => round((float) $mov->monto, 2),
                'concepto'     => (string) ($mov->concepto ?? ''),
                'referencia'   => (string) ($mov->referencia ?? ''),
                'origen'       => (string) ($mov->origen ?? ''),
                'usuario'      => $mov->usuario?->name ?? '-',
                'efecto_saldo' => $efectoSaldo,
            ],
            'polizas'        => $polizasDetalle,
            'resumen_borrado' => [
                'movimientos_bancarios' => 1,
                'polizas_contables'     => count($polizasDetalle),
                'asientos_contables'    => $totalAsientos,
            ],
        ];
    }

    /**
     * Elimina atómicamente el movimiento bancario (manual/ajuste), su póliza y asientos contables,
     * registrando snapshot completo y motivo obligatorio en activity_log.
     */
    public function eliminarMovimientoAuditado(
        int $movimientoId,
        string $motivo,
        $user,
        ?string $ip = null,
        ?string $userAgent = null
    ): array {
        return DB::transaction(function () use ($movimientoId, $motivo, $user, $ip, $userAgent) {
            $mov = CatBancoCuentasMovimientos::with(['cuentaBancaria.catBanco', 'usuario'])
                ->lockForUpdate()
                ->findOrFail($movimientoId);

            $eval = $this->validarElegibilidadModelo($mov);
            if (!$eval['eliminable']) {
                throw ValidationException::withMessages([
                    'movimiento' => [$eval['motivo_bloqueo']],
                ]);
            }

            $polizas = $this->resolverPolizasAsociadas($mov);
            $empresaIdReal = (int) ($mov->cuentaBancaria?->id_empresa ?? ($user?->id_empresa ?? 0));

            $snapshotPolizas = [];
            $totalAsientosEliminados = 0;

            foreach ($polizas as $pol) {
                $asientosData = $pol->movimientos->map(fn ($a) => [
                    'id'                 => (int) $a->id,
                    'cuenta_contable_id' => (int) $a->cuenta_contable_id,
                    'codigo'             => $a->cuentaContable?->codigo,
                    'cuenta'             => $a->cuentaContable?->nombre,
                    'debe'               => round((float) $a->debe, 2),
                    'haber'              => round((float) $a->haber, 2),
                    'concepto'           => $a->concepto,
                ])->all();

                $snapshotPolizas[] = [
                    'id'          => (int) $pol->id,
                    'folio'       => $pol->folio,
                    'tipo'        => $pol->tipo,
                    'fecha'       => (string) $pol->fecha,
                    'total_debe'  => round((float) $pol->total_debe, 2),
                    'total_haber' => round((float) $pol->total_haber, 2),
                    'asientos'    => $asientosData,
                ];

                $totalAsientosEliminados += count($asientosData);
                $pol->movimientos()->delete();
                $pol->delete();
            }

            $snapshotMovimiento = [
                'id'                 => (int) $mov->id,
                'cuenta_bancaria_id' => (int) $mov->cuenta_bancaria_id,
                'cuenta_nombre'      => $mov->cuentaBancaria?->nombre_beneficiario,
                'cuenta_numero'      => $mov->cuentaBancaria?->cuenta_bancaria,
                'empresa_id'         => $empresaIdReal,
                'fecha_movimiento'   => $mov->fecha_movimiento ? $mov->fecha_movimiento->format('Y-m-d') : null,
                'tipo'               => $mov->tipo,
                'monto'              => round((float) $mov->monto, 2),
                'concepto'           => $mov->concepto,
                'referencia'         => $mov->referencia,
                'origen'             => $mov->origen,
                'tipo_concepto'      => $mov->tipo_concepto,
                'poliza_id'          => $mov->poliza_id,
                'user_id'            => $mov->user_id,
            ];

            $movId = (int) $mov->id;
            $mov->delete();

            $folios = array_values(array_filter(array_column($snapshotPolizas, 'folio')));
            $refLog = "MOV-BANCO #{$movId}" . (!empty($folios) ? ' | POL: ' . implode(', ', $folios) : '');

            ActivityLog::create([
                'model'              => CatBancoCuentasMovimientos::class,
                'model_id'           => $movId,
                'action'             => 'deleted',
                'old_values'         => [
                    'movimiento' => $snapshotMovimiento,
                    'polizas'    => $snapshotPolizas,
                ],
                'new_values'         => [
                    'motivo'              => trim($motivo),
                    'eliminado_por'       => $user?->name ?? ('User #' . ($user?->id ?? 0)),
                    'polizas_eliminadas'  => count($snapshotPolizas),
                    'asientos_eliminados' => $totalAsientosEliminados,
                ],
                'user_id'            => $user?->id,
                'ip'                 => $ip,
                'user_agent'         => $userAgent ? substr($userAgent, 0, 255) : null,
                'campos_modificados' => json_encode(['eliminacion_manual_ajuste', 'motivo', 'poliza_id']),
                'referencia'         => substr($refLog, 0, 255),
                'empresa_id'         => $empresaIdReal ?: null,
            ]);

            return [
                'success'             => true,
                'message'             => "Movimiento #{$movId} eliminado correctamente junto con su contabilidad asociada y auditado en activity_log.",
                'movimiento_id'       => $movId,
                'polizas_eliminadas'  => count($snapshotPolizas),
                'asientos_eliminados' => $totalAsientosEliminados,
            ];
        });
    }

    private function validarElegibilidadModelo(CatBancoCuentasMovimientos $mov): array
    {
        $tieneGastoPago = DB::table('gasto_pagos')->where('movimiento_bancario_id', $mov->id)->exists();
        $tieneDineroCont = DB::table('dinero_contenedor')->where('id_movimiento_bancario', $mov->id)->exists();

        return $this->evaluarFilaElegibilidad($mov, $tieneGastoPago, $tieneDineroCont);
    }

    private function evaluarFilaElegibilidad(object $row, bool $enGastoPagos, bool $enDineroContenedor): array
    {
        $origen = strtolower(trim((string) ($row->origen ?? '')));
        if (!in_array($origen, self::ORIGENES_ELIMINABLES, true)) {
            $etiqueta = $origen !== '' ? $origen : 'sistema';
            return [
                'eliminable'     => false,
                'motivo_bloqueo' => "Proceso de sistema (origen: {$etiqueta}) — solo se permiten movimientos manual o ajuste.",
            ];
        }

        if (!empty($row->referenciaable_type) || !empty($row->referenciaable_id)) {
            $modelo = class_basename((string) ($row->referenciaable_type ?: 'Proceso'));
            return [
                'eliminable'     => false,
                'motivo_bloqueo' => "Vinculado a proceso del sistema ({$modelo} #{$row->referenciaable_id}).",
            ];
        }

        if ($enGastoPagos) {
            return [
                'eliminable'     => false,
                'motivo_bloqueo' => 'Vinculado a pago de gasto en gasto_pagos.',
            ];
        }

        if ($enDineroContenedor) {
            return [
                'eliminable'     => false,
                'motivo_bloqueo' => 'Vinculado a anticipo de operador en dinero_contenedor.',
            ];
        }

        return [
            'eliminable'     => true,
            'motivo_bloqueo' => null,
        ];
    }

    /**
     * Resuelve la(s) póliza(s) asociadas al movimiento bancario por poliza_id o por origen_tipo/origen_id.
     */
    private function resolverPolizasAsociadas(CatBancoCuentasMovimientos $mov)
    {
        return Poliza::with(['movimientos.cuentaContable'])
            ->where(function ($q) use ($mov) {
                $q->where(function ($sub) use ($mov) {
                    $sub->where('origen_tipo', 'banco_movimiento')
                        ->where('origen_id', $mov->id);
                })->orWhere(function ($sub) use ($mov) {
                    $sub->where('origen_tipo', 'bancos')
                        ->where('origen_id', $mov->id);
                });

                if (!empty($mov->poliza_id)) {
                    $q->orWhere('id', (int) $mov->poliza_id);
                }
            })
            ->get()
            ->unique('id')
            ->values();
    }

    /**
     * SDD-042: Activa o desactiva el permiso de saldo negativo en una cuenta bancaria
     * de cualquier empresa (exclusivo es_admin === 1) preservando su id_empresa original
     * y registrando auditoría en activity_log.
     */
    public function actualizarPermiteSaldoNegativo(int $cuentaId, bool $permite, int $adminUserId): array
    {
        return DB::transaction(function () use ($cuentaId, $permite, $adminUserId) {
            $banco = Bancos::where('id', $cuentaId)->lockForUpdate()->firstOrFail();
            $valorAnterior = (bool) ($banco->permite_saldo_negativo ?? false);

            // updateQuietly evita que Bancos::boot() sobrescriba id_empresa con la empresa activa del admin
            $banco->updateQuietly(['permite_saldo_negativo' => $permite]);

            try {
                ActivityLog::create([
                    'user_id' => $adminUserId,
                    'empresa_id' => $banco->id_empresa,
                    'action' => 'updated',
                    'model' => Bancos::class,
                    'model_id' => $banco->id,
                    'referencia' => trim(($banco->nombre_banco ?: 'Banco') . ' ' . ($banco->cuenta_bancaria ?: '#' . $banco->id)),
                    'old_values' => ['permite_saldo_negativo' => $valorAnterior],
                    'new_values' => ['permite_saldo_negativo' => $permite],
                    'ip_address' => request()?->ip(),
                    'user_agent' => request()?->userAgent(),
                ]);
            } catch (\Throwable $e) {
                // No bloquear operación por esquema opcional de auditoría
            }

            return [
                'ok' => true,
                'id' => (int) $banco->id,
                'id_empresa' => (int) $banco->id_empresa,
                'permite_saldo_negativo' => $permite,
                'message' => $permite
                    ? 'Saldo negativo habilitado para la cuenta bancaria.'
                    : 'Saldo negativo deshabilitado para la cuenta bancaria.',
            ];
        });
    }
}
