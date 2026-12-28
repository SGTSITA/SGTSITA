<?php

namespace App\Services;

use App\Models\Asignaciones;
use App\Models\Bancos;
use App\Models\Client;
use App\Models\Coordenadas;
use App\Models\Cotizaciones;
use App\Models\DineroContenedor;
use App\Models\DocumCotizacion;
use App\Models\Equipo;
use App\Models\Gasto;
use App\Models\GastosOperadores;
use App\Models\Operador;
use App\Models\User;
use App\Models\ViaticosOperador;
use App\Traits\CommonTrait as Common;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PlaneacionService
{
    public const CAMPOS_COTIZACION_WHATSAPP = [
        'origen',
        'direccion_entrega',
        'direccion_mapa',
        'latitud',
        'longitud',
        'cp_contacto_entrega',
        'observaciones',
        'cp_comentarios',
        'fecha_entrega',
        'cp_fecha_tentativa_entrega',
        'cp_hora_tentativa_entrega',
        'referencia_full',
    ];

    public const CAMPOS_ASIGNACION_WHATSAPP = [
        'id_operador',
        'id_camion',
    ];

    protected BancosService $bancosService;
    protected GastosService $gastosService;
    protected OperadorGastosContabilidadService $operadorGastosContabilidadService;
    protected ViajesCostosService $viajesCostosService;

    public function __construct(
        BancosService $bancosService,
        GastosService $gastosService,
        OperadorGastosContabilidadService $operadorGastosContabilidadService,
        ?ViajesCostosService $viajesCostosService = null
    ) {
        $this->bancosService = $bancosService;
        $this->gastosService = $gastosService;
        $this->operadorGastosContabilidadService = $operadorGastosContabilidadService;
        $this->viajesCostosService = $viajesCostosService ?? app(ViajesCostosService::class);
    }

    /**
     * Carga datos para el tablero interactivo de planeación (Bryntum/Gantt/Board).
     */
    public function initBoard(array $filters, int $idEmpresa, $user): array
    {
        $userProveedores = User::find($user->id);
        $proveedorIds = $userProveedores?->proveedores()->pluck('proveedor_id') ?? collect();
        $isAdmin = (bool) $user->es_admin;

        $fromDate = $filters['fromDate'] ?? now()->format('Y-m-d');
        $toDate = $filters['toDate'] ?? now()->addDays(7)->format('Y-m-d');

        $planeaciones = Asignaciones::join('docum_cotizacion', 'asignaciones.id_contenedor', '=', 'docum_cotizacion.id')
            ->join('cotizaciones', 'docum_cotizacion.id_cotizacion', '=', 'cotizaciones.id')
            ->where(function ($q) use ($fromDate, $toDate) {
                $q->whereBetween('asignaciones.fecha_inicio', [$fromDate, $toDate])
                    ->orWhereBetween('asignaciones.fecha_fin', [$fromDate, $toDate])
                    ->orWhere(function ($q2) use ($fromDate, $toDate) {
                        $q2->where('asignaciones.fecha_inicio', '<=', $fromDate)
                            ->where('asignaciones.fecha_fin', '>=', $toDate);
                    });
            })
            ->when(!$isAdmin, function ($q) use ($idEmpresa) {
                $q->when($idEmpresa != 0, function ($q2) use ($idEmpresa) {
                    $q2->whereRaw(
                        "COALESCE(NULLIF(asignaciones.id_empresa, 0), cotizaciones.id_empresa) = ?",
                        [$idEmpresa]
                    );
                });
            })
            ->where('cotizaciones.estatus', 'Aprobada')
            ->where('estatus_planeacion', '=', 1)
            ->when($userProveedores && $userProveedores->proveedores()->exists(), function ($query) use ($proveedorIds) {
                $query->whereIn('cotizaciones.id_proveedor', $proveedorIds);
            })
            ->select('asignaciones.*', 'docum_cotizacion.num_contenedor', 'cotizaciones.id_cliente', 'cotizaciones.referencia_full', 'cotizaciones.tipo_viaje')
            ->orderBy('fecha_inicio')
            ->get();

        $extractor = $planeaciones->map(function ($p) {
            $itemNumContenedor = $p->num_contenedor;
            if (!is_null($p->referencia_full)) {
                $cotizacionFull = Cotizaciones::where('referencia_full', $p->referencia_full)->where('jerarquia', 'Secundario')->first();
                if ($cotizacionFull) {
                    $contenedorSecundario = DocumCotizacion::where("id_cotizacion", $cotizacionFull->id)->first();
                    if ($contenedorSecundario) {
                        $itemNumContenedor .= " / " . $contenedorSecundario->num_contenedor;
                    }
                }
            }
            return [
                "fecha_inicio" => $p->fecha_inicio,
                "fecha_fin" => $p->fecha_fin,
                "id_contenedor" => $p->id_contenedor,
                "id_cliente" => $p->id_cliente,
                "num_contenedor" => $itemNumContenedor
            ];
        });

        $clientes = $planeaciones->unique('id_cliente')->pluck('id_cliente');
        $clientesData = Client::whereIn('id', $clientes)->selectRaw("id, nombre as name, 'true' as expanded")->get();

        $board = [
            ["name" => "Clientes", "id" => "S", "expanded" => true, "children" => $clientesData]
        ];

        return [
            "boardCentros" => $board,
            "extractor" => $extractor,
            "scrollDate" => $fromDate,
            "TMensaje" => "success",
            "planeaciones" => $planeaciones,
        ];
    }

    /**
     * Anula la planeación de un viaje/contenedor, revirtiendo asignación, anticipos y gastos.
     * Consumido tanto por el panel web como por la API móvil (ApiValidationController::anularPlaneacionMobile).
     */
    public function anularPlaneacion(int|string $idContenedor, ?string $numContenedor, int $idEmpresa, $user, array $options = []): array
    {
        return DB::transaction(function () use ($idContenedor, $numContenedor, $options) {
            $documenCotizacion = DocumCotizacion::findOrFail($idContenedor);
            $cotizaciones = Cotizaciones::findOrFail($documenCotizacion->id_cotizacion);
            $asignaciones = Asignaciones::where('id_contenedor', '=', $documenCotizacion->id)->first();

            $dineroViajeAccion = $options['dinero_viaje_accion'] ?? 'prestamo';
            $dieselAccion = $options['diesel_accion'] ?? 'precarga';

            if ($asignaciones && !is_null($asignaciones->id_operador) && !is_null($asignaciones->id_banco1_dinero_viaje) && floatval($asignaciones->dinero_viaje) > 0) {
                $movimientoBanco = $this->bancosService->findMovimiento(
                    $asignaciones->id,
                    Asignaciones::class,
                    $asignaciones->id_banco1_dinero_viaje
                );

                if ($movimientoBanco) {
                    if ($dineroViajeAccion === 'prestamo') {
                        // Preservar movimiento bancario y convertirlo a Préstamo a Operador
                        $prestamo = new \App\Models\Prestamo();
                        $prestamo->id_operador = $asignaciones->id_operador;
                        $prestamo->id_banco = $asignaciones->id_banco1_dinero_viaje;
                        $prestamo->cantidad = $asignaciones->dinero_viaje;
                        $prestamo->pagos = 0;
                        $prestamo->saldo_actual = $asignaciones->dinero_viaje;
                        $prestamo->tipo = \App\Models\Prestamo::TIPO_PRESTAMO;
                        $prestamo->fecha_prestamo = now()->format('Y-m-d');
                        $prestamo->origen_asignacion_id = $asignaciones->id;
                        $prestamo->origen_tipo = 'planeacion_cancelada';
                        $prestamo->save();

                        $movimientoBanco->referenciaable_type = \App\Models\Prestamo::class;
                        $movimientoBanco->referenciaable_id = $prestamo->id;
                        $movimientoBanco->concepto = 'Préstamo operador (Dinero viaje cancelado ' . $documenCotizacion->num_contenedor . ')';
                        $movimientoBanco->save();

                        try {
                            app(\App\Services\PolizaService::class)->reclasificarAnticipoAPrestamo($prestamo, $movimientoBanco);
                        } catch (\Throwable $tPol) {
                            Log::warning('No se pudo reclasificar póliza de anticipo a préstamo al anular planeación: ' . $tPol->getMessage());
                        }
                    } else {
                        // Se devolvió el dinero al banco: cancelamos movimiento bancario
                        $cancelarMovimientoBanco = $this->bancosService->cancelarMovimiento(
                            $asignaciones->id_banco1_dinero_viaje,
                            $movimientoBanco->id,
                            $movimientoBanco->fecha_movimiento
                        );

                        if (!$cancelarMovimientoBanco) {
                            throw new \Exception('No se pudo cancelar el movimiento bancario, dinero para viaje.');
                        }
                    }
                }
            }

            // Dejar en 0 los valores de costos capturados en /cotizaciones/edit/ (Tab Cotización y Tab Proveedor)
            $this->viajesCostosService->resetearCostosPorAnulacionPlaneacion($cotizaciones, $asignaciones);

            $referenciaFull = trim((string) ($cotizaciones->referencia_full ?? ''));
            if ($referenciaFull !== '') {
                Cotizaciones::whereNotNull('referencia_full')
                    ->whereRaw("TRIM(referencia_full) != ''")
                    ->where('referencia_full', $referenciaFull)
                    ->update(["estatus_planeacion" => 0]);
            }

            $cotizaciones->estatus = 'Aprobada';
            $cotizaciones->estatus_planeacion = 0;
            $cotizaciones->update();

            // Validar gastos asociados a la asignación
            if ($asignaciones) {
                $idTracto = $asignaciones->id_camion ?: $asignaciones->id_equipo;
                $gastosUnified = Gasto::where(function ($query) use ($asignaciones) {
                    $query->where(function ($q) use ($asignaciones) {
                        $q->where('origen_legacy', 'like', 'asignacion_planeacion%')
                          ->where('origen_legacy_id', $asignaciones->id);
                    })->orWhere(function ($q) use ($asignaciones) {
                        $q->whereIn('origen_legacy', ['asignacion_sueldo_operador', 'asignacion_anticipo_operador'])
                          ->where('origen_legacy_id', $asignaciones->id);
                    })->orWhereHas('vinculos', function ($q) use ($asignaciones) {
                        $q->where('vinculable_type', Asignaciones::class)
                          ->where('vinculable_id', $asignaciones->id);
                    });
                })
                ->get();

                // Snapshot de litros y evidencia por gasto de diésel (trazabilidad multi-viaje)
                $gastosDiesel = $gastosUnified->filter(fn ($g) => $this->esGastoDiesel($g));
                $litrosHeredados = 0.0;
                $montoPropios = 0.0;
                foreach ($gastosDiesel as $gd) {
                    if ($gd->esPrecargaHeredada($cotizaciones->id)) {
                        $litrosHeredados += $this->resolverLitrosPrecarga($gd);
                    } else {
                        $montoPropios += (float) $gd->monto_total;
                    }
                }
                $litrosPropiosTotal = max(0, round((float) ($cotizaciones->litros_diesel ?? 0) - $litrosHeredados, 3));
                $evidenciaViaje = $gastosDiesel->isNotEmpty() ? $this->obtenerEvidenciaDieselAsignacion($asignaciones->id) : [];

                foreach ($gastosUnified as $g) {
                    $esDiesel = $this->esGastoDiesel($g);

                    if ($esDiesel) {
                        if ($dieselAccion === 'precarga') {
                            $esHeredado = $g->esPrecargaHeredada($cotizaciones->id);
                            $litrosGasto = $esHeredado
                                ? $this->resolverLitrosPrecarga($g)
                                : ($montoPropios > 0 ? round($litrosPropiosTotal * ((float) $g->monto_total / $montoPropios), 3) : $litrosPropiosTotal);

                            $g->vinculos()->whereIn('tipo_vinculo', ['cotizacion', 'contenedor', 'asignacion'])->delete();
                            $g->imputaciones()->where('imputable_type', Asignaciones::class)->delete();

                            $historial = $g->historial_reasignaciones ?? [];
                            $historial[] = [
                                'fecha' => now()->toDateTimeString(),
                                'contenedor' => $documenCotizacion->num_contenedor,
                                'cotizacion_id' => $cotizaciones->id,
                                'asignacion_id' => $asignaciones->id,
                                'operador_id' => $asignaciones->id_operador,
                                'equipo_id' => $idTracto,
                                'accion' => 'deshecho_a_tanque',
                                'monto' => (float) $g->monto_total,
                                'litros' => $litrosGasto,
                                'evidencia' => $esHeredado ? null : $evidenciaViaje,
                                'usuario_id' => auth()->id(),
                            ];

                            $g->update([
                                'es_precarga_combustible' => true,
                                'id_equipo_precarga' => $idTracto,
                                'origen_contenedor_num' => $g->origen_contenedor_num ?: $documenCotizacion->num_contenedor,
                                'origen_cotizacion_id' => $g->origen_cotizacion_id ?: $cotizaciones->id,
                                'historial_reasignaciones' => $historial,
                            ]);
                            continue;
                        } elseif ($dieselAccion === 'gasto_unidad') {
                            $g->vinculos()->whereIn('tipo_vinculo', ['cotizacion', 'contenedor', 'asignacion'])->delete();
                            $g->imputaciones()->where('imputable_type', Asignaciones::class)->delete();
                            $g->update([
                                'tipo_gasto' => 'unidad',
                                'id_equipo' => $idTracto,
                                'es_precarga_combustible' => false,
                            ]);
                            continue;
                        }
                    }

                    // Cancelar pagos y movimientos para otros gastos
                    foreach ($g->pagos as $pago) {
                        if ($pago->estatus !== 'cancelado') {
                            $movimientoBancoGasto = $this->bancosService->findMovimiento(
                                $g->id,
                                Gasto::class,
                                $pago->cuenta_bancaria_id
                            );
                            if ($movimientoBancoGasto) {
                                $this->bancosService->cancelarMovimiento(
                                    $pago->cuenta_bancaria_id,
                                    $movimientoBancoGasto->id,
                                    $movimientoBancoGasto->fecha_movimiento
                                );
                            }
                            $pago->update(['estatus' => 'cancelado']);
                        }
                    }
                    // Cancelar pólizas contables asociadas al gasto de sueldo o viáticos comprobados del viaje anulado
                    if (in_array($g->origen_legacy, ['asignacion_sueldo_operador', 'viaticos_operadores', 'viaticos_operadores_excedente'], true)) {
                        \App\Models\Poliza::whereIn('origen_tipo', [
                            'sueldo_operador_devengado',
                            'gasto_comprobacion_operador',
                            'gasto_comprobacion_excedente_operador',
                        ])->where('origen_id', $g->id)->delete();
                    }

                    $g->update(['estatus' => 'cancelado']);
                    $g->vinculos()->delete();
                    $g->imputaciones()->delete();
                    $g->delete();
                }

                GastosOperadores::withoutGlobalScope('no_eliminados')->where('id_asignacion', $asignaciones->id)->delete();
                Coordenadas::where('id_asignacion', $asignaciones->id)->delete();
                $asignaciones->delete();
            }

            DineroContenedor::where('id_contenedor', $documenCotizacion->id)->delete();
            ViaticosOperador::where('id_cotizacion', $cotizaciones->id)->delete();

            return [
                "Titulo" => "Programa cancelado",
                "Mensaje" => "Se canceló el programa del viaje correctamente",
                "TMensaje" => "success",
            ];
        });
    }

    

    /**
     * Valida y finaliza un viaje/contenedor, verificando documentación obligatoria y planeación elemental.
     */
    public function finalizarViaje(int|string $idContenedor, int $idEmpresa): array
    {
        $contenedor = DocumCotizacion::find($idContenedor);
        if (!$contenedor) {
            return ["Titulo" => "Error", "Mensaje" => "Contenedor no encontrado", "TMensaje" => "error", "code" => 404];
        }

        $cotizaciones = Cotizaciones::find($contenedor->id_cotizacion);
        if (!$cotizaciones) {
            return ["Titulo" => "Error", "Mensaje" => "Cotización no encontrada", "TMensaje" => "error", "code" => 404];
        }

        // Validación de Planeación Elemental para viajes propios
        $asignacion = Asignaciones::where('id_contenedor', '=', $contenedor->id)->first();
        if ($asignacion && $asignacion->tipo_contrato === 'Propio') {
            $erroresElemental = [];
            if (empty($asignacion->dinero_viaje) || $asignacion->dinero_viaje == 0) {
                $erroresElemental[] = "Dinero para viaje";
            }
            if (empty($asignacion->id_banco1_dinero_viaje) || $asignacion->id_banco1_dinero_viaje == 0) {
                $erroresElemental[] = "Banco seleccionado";
            }
            if (empty($asignacion->fecha_inicio)) {
                $erroresElemental[] = "Fecha de inicio";
            }
            if (empty($asignacion->sueldo_viaje) || $asignacion->sueldo_viaje == 0) {
                $erroresElemental[] = "Sueldo operador";
            }

            $tieneGastosUnified = Gasto::where('origen_legacy_id', $asignacion->id)
                ->where('origen_legacy', 'like', 'asignacion_planeacion%')
                ->exists();
            $tieneGastosVinculo = \App\Models\GastoVinculo::where('vinculable_id', $asignacion->id)
                ->where('vinculable_type', '=', 'App\\Models\\Asignaciones')
                ->exists();

            if (!($tieneGastosUnified || $tieneGastosVinculo)) {
                $erroresElemental[] = "Gastos capturados";
            } else {
                $tieneDieselUnified = Gasto::where('origen_legacy_id', $asignacion->id)
                    ->where('origen_legacy', 'like', 'asignacion_planeacion%')
                    ->where(function ($q) {
                        $q->where('concepto', 'like', '%GDI02%')
                          ->orWhere('tipo_gasto', 'like', '%GDI02%');
                    })
                    ->exists();
                $tieneDieselVinculo = \App\Models\GastoVinculo::where('vinculable_id', $asignacion->id)
                    ->where('vinculable_type', '=', 'App\\Models\\Asignaciones')
                    ->whereHas('gasto', fn ($q) => $q->where('concepto', 'like', '%GDI02%'))
                    ->exists();

                if (!($tieneDieselUnified || $tieneDieselVinculo)) {
                    $erroresElemental[] = "Gasto Diésel GDI02";
                }
            }

            if (!empty($erroresElemental)) {
                return [
                    "Titulo" => "Planeación Elemental Activa",
                    "Mensaje" => "El viaje tiene una planeación elemental activa y tiene que completarla para poder finalizarla. Faltan: " . implode(", ", $erroresElemental),
                    "TMensaje" => "warning",
                ];
            }
        }

        // Validación de documentos (reutilizando resolverDocumentosViaje)
        $docsViaje = $this->resolverDocumentosViaje($cotizaciones, $contenedor);
        $isCima = !empty($docsViaje['cima']);
        $missingDocs = [];

        if (empty($docsViaje['doc_ccp'])) {
            $missingDocs[] = "Carta Porte (CCP)";
        }
        if (empty($docsViaje['doda'])) {
            $missingDocs[] = "DODA";
        }
        if (empty($docsViaje['boleta_liberacion'])) {
            $missingDocs[] = "Boleta de Liberación";
        }
        if (!$isCima && empty($docsViaje['doc_eir'])) {
            $missingDocs[] = "EIR";
        }
        if (empty($docsViaje['carta_porte'])) {
            $missingDocs[] = "Carta Porte PDF";
        }
        if (empty($docsViaje['carta_porte_xml'])) {
            $missingDocs[] = "Carta Porte XML";
        }
        if (empty($docsViaje['boleta_vacio'])) {
            $missingDocs[] = "Boleta de Vacío";
        }

        if (!empty($missingDocs)) {
            return [
                "Titulo" => "Documentos faltantes",
                "Mensaje" => "No se puede finalizar el viaje. Faltan documentos requeridos: " . implode(", ", $missingDocs),
                "TMensaje" => "error",
            ];
        }

        $cotizaciones->estatus = 'Finalizado';
        $cotizaciones->save();

        return [
            "Titulo" => "Viaje finalizado",
            "Mensaje" => "Has finalizado correctamente el viaje",
            "TMensaje" => "success",
        ];
    }

    /**
     * Registra o actualiza la asignación de recursos y fechas para un viaje.
     */
    public function asignacion(array $data, int $idEmpresa, $user): array
    {
        $cantineroViaje = !empty($data['txtDineroViaje']) ? floatval(preg_replace('/[^0-9.]/', '', strval($data['txtDineroViaje']))) : 0.0;
        $idBancoViaje = !empty($data['cmbBanco']) ? intval($data['cmbBanco']) : null;
        $fechaAplicacionDinero = $data['FechaAplicacionDinero'] ?? now()->format('d/m/Y');

        // Validar saldo para anticipo de viaje
        if ($cantineroViaje > 0 && $idBancoViaje) {
            $validarSaldos = $this->bancosService->validarsaldoparacargo($idEmpresa, $idBancoViaje, $fechaAplicacionDinero, $cantineroViaje);
            if (isset($validarSaldos["saldodisponible"]) && $validarSaldos["saldodisponible"] === false) {
                return [
                    "TMensaje" => "error",
                    "Titulo" => "Saldo bancos",
                    "Mensaje" => $validarSaldos["message"],
                    'success' => false,
                    'cotizacion_data' => []
                ];
            }
        }

        // Validar saldo para otros gastos
        $otrosGastos = !empty($data['filasOtrosGastos']) ? (is_array($data['filasOtrosGastos']) ? $data['filasOtrosGastos'] : json_decode($data['filasOtrosGastos'], true)) : [];
        if ($otrosGastos && is_array($otrosGastos)) {
            $gastosPorBanco = [];
            foreach ($otrosGastos as $gasto) {
                $monto = floatval($gasto['monto'] ?? 0);
                $esPagoInmediato = !empty($gasto['pagoInmediato']);
                $idBanco = !empty($gasto['banco']) ? intval($gasto['banco']) : null;

                if ($esPagoInmediato && $idBanco) {
                    $fechaGasto = !empty($gasto['fechaAplicacion']) ? Carbon::createFromFormat('d/m/Y', $gasto['fechaAplicacion'])->format('Y-m-d') : now()->format('Y-m-d');
                    $gastosPorBanco[$idBanco][] = [
                        'monto' => $monto,
                        'fecha' => $fechaGasto,
                    ];
                }
            }

            foreach ($gastosPorBanco as $idcuenta => $gastosBanco) {
                $banco = Bancos::where('id_empresa', $idEmpresa)->where('id', $idcuenta)->first();
                if (!$banco) {
                    return [
                        "Titulo" => "Banco no encontrado",
                        "Mensaje" => "El banco seleccionado no existe o no pertenece a la empresa.",
                        "TMensaje" => "error",
                        'success' => false,
                    ];
                }

                usort($gastosBanco, fn ($a, $b) => strtotime($a['fecha']) <=> strtotime($b['fecha']));
                $fechaInicial = $gastosBanco[0]['fecha'];
                $movimientos = $this->bancosService->validarsaldoparacargo($idEmpresa, $idcuenta, $fechaInicial, 0);
                $permiteNegativoCuenta = (bool) ($movimientos['permite_negativo'] ?? false);
                $saldoSimulado = $movimientos["saldoActual"] ?? 0;

                if (!$permiteNegativoCuenta) {
                    foreach ($gastosBanco as $gasto) {
                        $saldoSimulado -= $gasto['monto'];
                        if ($saldoSimulado < 0) {
                            return [
                                "Titulo" => "Saldo para gastos",
                                "Mensaje" => "Saldo insuficiente para fecha " . $gasto['fecha'] . ". Faltan $" . number_format(abs($saldoSimulado), 2),
                                "TMensaje" => "error",
                                'success' => false,
                            ];
                        }
                    }
                }
            }
        }

        // Procesar asignación dentro de transacción
        return DB::transaction(function () use ($data, $idEmpresa, $user, $cantineroViaje, $idBancoViaje, $fechaAplicacionDinero, $otrosGastos) {
            $numContenedoresRaw = $data['num_contenedor'] ?? null;
            $numContenedores = is_string($numContenedoresRaw) ? json_decode($numContenedoresRaw, true) : $numContenedoresRaw;
            if (!is_array($numContenedores)) {
                $numContenedores = !empty($numContenedoresRaw) ? [$numContenedoresRaw] : [];
            }
            $numContenedor = !empty($numContenedores) ? $numContenedores[0] : '';

            $fechaInicio = Common::TransformaFecha($data['txtFechaInicio'] ?? now()->format('Y-m-d'));
            $fechaFinal = Common::TransformaFecha($data['txtFechaFinal'] ?? now()->format('Y-m-d'));

            $contenedor = DocumCotizacion::where('num_contenedor', $numContenedor)->firstOrFail();
            $cotizacion = Cotizaciones::where('id', '=', $contenedor->id_cotizacion)->firstOrFail();

            $asignaciones = Asignaciones::where('id_contenedor', $contenedor->id)->first() ?? new Asignaciones();
            $asignaciones->id_contenedor = $contenedor->id;
            $asignaciones->id_empresa = $cotizacion->id_empresa;
            $asignaciones->fecha_inicio = $fechaInicio;
            $asignaciones->fecha_fin = $fechaFinal . ' 23:00:00';
            $asignaciones->fehca_inicio_guard = $fechaInicio;
            $asignaciones->fehca_fin_guard = $fechaFinal . ' 23:00:00';
            $asignaciones->save();

            $viajePropio = 0;
            $tipoViaje = $data['tipoViaje'] ?? 'propio';

            if ($tipoViaje === "propio") {
                $viajePropio = 1;
                $asignaciones->id_chasis = $data['cmbChasis'] ?? null;
                $asignaciones->id_chasis2 = $data['cmbChasis2'] ?? null;
                $asignaciones->id_dolys = $data['cmbDoly'] ?? null;
                $asignaciones->id_camion = $data['cmbCamion'] ?? null;
                $asignaciones->id_operador = $data['cmbOperador'] ?? null;
                $sueldoOperador = !empty($data['txtSueldoOperador']) ? floatval(preg_replace('/[^0-9.]/', '', strval($data['txtSueldoOperador']))) : 0.0;
                $asignaciones->sueldo_viaje = $sueldoOperador;
                $asignaciones->estatus_pagado = 'Pendiente Pago';
                $asignaciones->dinero_viaje = $cantineroViaje;
                $asignaciones->id_banco1_dinero_viaje = $idBancoViaje;
                $asignaciones->cantidad_banco1_dinero_viaje = $cantineroViaje;

                $resta = $sueldoOperador - $cantineroViaje;
                $asignaciones->pago_operador = $resta;
                $asignaciones->restante_pago_operador = $resta;
                $asignaciones->tipo_contrato = 'Propio';

                if (empty($data['cmbProveedor']) && $cantineroViaje > 0) {
                    $dineroViaje = new DineroContenedor();
                    $dineroViaje->id_contenedor = $asignaciones->id_contenedor;
                    $dineroViaje->id_banco = $idBancoViaje;
                    $dineroViaje->motivo = 'Dinero para viaje';
                    $dineroViaje->monto = $cantineroViaje;
                    $dineroViaje->es_principal = 1;
                    $dineroViaje->fecha_entrega_monto = Carbon::createFromFormat('d/m/Y', $fechaAplicacionDinero)->format('Y-m-d');
                    $dineroViaje->save();

                    $operadorN = Operador::find($data['cmbOperador'] ?? null);
                    $dataBanco = [
                        'cuenta_bancaria_id' => $idBancoViaje,
                        'tipo' => 'cargo',
                        'monto' => $cantineroViaje,
                        'concepto' => 'Dinero para viaje ' . $contenedor->num_contenedor . ' ' . ($operadorN?->nombre ?? ''),
                        'fecha_movimiento' => Carbon::createFromFormat('d/m/Y', $fechaAplicacionDinero)->format('Y-m-d'),
                        'origen' => 'sistema',
                        'referencia' => 'del ' . Carbon::parse($fechaInicio)->format('d/m/Y') . ' al ' . Carbon::parse($fechaFinal)->format('d/m/Y'),
                        'detalles' => json_encode([['num_contenedor' => $contenedor->num_contenedor, 'abono' => $cantineroViaje]]),
                        'referenciaable_id' => $asignaciones->id,
                        'referenciaable_type' => Asignaciones::class,
                    ];

                    $movimientoCrear = $this->bancosService->registrarMovimiento($dataBanco);
                    if (!$movimientoCrear) {
                        throw new \Exception('No se pudo crear el movimiento bancario, dinero para viaje.');
                    }
                    $dineroViaje->id_movimiento_bancario = $movimientoCrear->id;
                    $dineroViaje->save();
                }
            } else {
                $asignaciones->id_proveedor = $data['cmbProveedor'] ?? null;
                $asignaciones->precio = $data['precio_proveedor'] ?? 0;
                $asignaciones->burreo = $data['burreo_proveedor'] ?? 0;
                $asignaciones->maniobra = $data['maniobra_proveedor'] ?? 0;
                $asignaciones->estadia = $data['estadia_proveedor'] ?? 0;
                $asignaciones->otro = $data['otro_proveedor'] ?? 0;
                $asignaciones->iva = $data['iva_proveedor'] ?? 0;
                $asignaciones->retencion = $data['retencion_proveedor'] ?? 0;
                $asignaciones->total_proveedor = $data['total_proveedor'] ?? 0;
                $asignaciones->sobrepeso_proveedor = $data['sobrepeso_proveedor'] ?? 0;
                $asignaciones->base1_proveedor = $data['base_factura'] ?? 0;
                $asignaciones->base2_proveedor = $data['base_taref'] ?? 0;
                $asignaciones->total_tonelada = $data['cantidad_sobrepeso_proveedor'] ?? 0;
                $asignaciones->tipo_contrato = $data['tipoViaje'] ?? 'Subcontratado';
                $asignaciones->prove_restante = $asignaciones->total_proveedor;
            }

            $passwordTemporal = (string) mt_rand(100000, 999999);
            $asignaciones->password_temporal = $passwordTemporal;
            $asignaciones->save();

            $this->operadorGastosContabilidadService->sincronizarPlaneacion($asignaciones);

            $litrosDiesel = $data['litros_diesel'] ?? $data['gasto_litros_diesel'] ?? 0;
            $litrosUrea = $data['litros_urea'] ?? $data['gasto_litros_urea'] ?? 0;
            $cotizacion->litros_diesel = $litrosDiesel;
            $cotizacion->litros_urea = $litrosUrea;
            $cotizacion->estatus_planeacion = 1;
            $cotizacion->tipo_viaje = 'Sencillo';
            $cotizacion->save();

            if (count($numContenedores) >= 2) {
                $fullUUID = Common::generarUuidV4();
                foreach ($numContenedores as $i => $cont) {
                    $cDoc = DocumCotizacion::where('num_contenedor', $cont)->first();
                    if ($cDoc) {
                        $cot = Cotizaciones::find($cDoc->id_cotizacion);
                        if ($cot) {
                            $cot->referencia_full = $fullUUID;
                            $cot->jerarquia = ($i == 0) ? 'Principal' : 'Secundario';
                            $cot->estatus_planeacion = 1;
                            $cot->tipo_viaje = 'Full';
                            $cot->save();
                        }
                    }
                }
            }

            if ($viajePropio && !empty($otrosGastos)) {
                $this->guardarOtrosGastosPlaneacion($otrosGastos, $contenedor->num_contenedor, $data['cmbOperador'] ?? null, $idEmpresa, $user);
            }

            $operadorN = !empty($data['cmbOperador']) ? Operador::find($data['cmbOperador']) : null;
            $camionN = !empty($data['cmbCamion']) ? Equipo::find($data['cmbCamion']) : null;
            $chasisN = !empty($data['cmbChasis']) ? Equipo::find($data['cmbChasis']) : null;

            $waText = $this->construirMensajeWhatsApp($cotizacion, $asignaciones, $passwordTemporal);

            return [
                "TMensaje" => "success",
                "Titulo" => "Planeado correctamente",
                "Mensaje" => "Se ha programado correctamente el viaje del contenedor",
                "success" => true,
                "cotizacion_data" => ["tipo_viaje" => $cotizacion->tipo_viaje],
                "password_temporal" => $passwordTemporal,
                "wa_text" => $waText,
                "id_asignacion" => $asignaciones->id,
            ];
        });
    }

    /**
     * Construye el texto estandarizado para compartir la salida del viaje por WhatsApp.
     */
    public function construirMensajeWhatsApp(
        Cotizaciones $cotizacion,
        Asignaciones $asignaciones,
        $passwordTemporal = null,
        ?string $horaSalidaPersonalizada = null
    ): string {
        $hora = Carbon::now()->hour;
        if ($hora >= 6 && $hora < 12) {
            $saludo = "Buenos días";
        } elseif ($hora >= 12 && $hora < 19) {
            $saludo = "Buenas tardes";
        } else {
            $saludo = "Buenas noches";
        }

        $nombreOp = $asignaciones->Operador?->nombre ?? '';

        $contenedorStr = '';
        if (!empty($cotizacion->referencia_full)) {
            $contenedoresFull = DocumCotizacion::join('cotizaciones', 'cotizaciones.id', '=', 'docum_cotizacion.id_cotizacion')
                ->where('cotizaciones.referencia_full', $cotizacion->referencia_full)
                ->pluck('docum_cotizacion.num_contenedor')
                ->toArray();

            if (!empty($contenedoresFull)) {
                $contenedorStr = implode(' - ', $contenedoresFull);
            }
        }
        if (empty($contenedorStr)) {
            $contenedorStr = $cotizacion->DocCotizacion?->num_contenedor ?? '';
        }

        $camion = $asignaciones->Camion ?? ($asignaciones->id_camion ? Equipo::find($asignaciones->id_camion) : null);
        $unidadEco = $camion ? $camion->id_equipo : '';

        $origen = $cotizacion->origen;
        $direccion = trim((string) ($cotizacion->direccion_entrega ?: $cotizacion->direccion_mapa));
        $mapLink = $cotizacion->latitud && $cotizacion->longitud
            ? "https://maps.google.com/?q={$cotizacion->latitud},{$cotizacion->longitud}"
            : "";
        $contacto = $cotizacion->cp_contacto_entrega ?? "";
        $comentarios = $cotizacion->observaciones ?: ($cotizacion->cp_comentarios ?? "");
        $fechaEntregaRaw = $cotizacion->fecha_entrega ?: $cotizacion->cp_fecha_tentativa_entrega;
        $fechaEntrega = $fechaEntregaRaw ? Carbon::parse($fechaEntregaRaw)->format('d/m/Y') : "";
        $horaLlegada = $cotizacion->cp_hora_tentativa_entrega ?? "";
        $horaSalidaStr = trim((string) ($horaSalidaPersonalizada ?? ''));

        $waText = "{$saludo}" . ($nombreOp ? " " . trim($nombreOp) : "") . ",\n\n";
        $waText .= "Comparto los datos de salida del día de hoy:\n\n";
        $waText .= "{$contenedorStr}" . ($unidadEco ? "-{$unidadEco}" : "") . "\n";
        $waText .= "Puerto / Lugar de salida:\n" . ($origen ?: "") . "\n";
        $waText .= "Domicilio de entrega: " . ($direccion ?: "") . "\n";
        $waText .= "Mapa: " . ($mapLink ?: "") . "\n";
        $waText .= "Contacto: " . ($contacto ?: "") . "\n";
        $waText .= "Fecha de entrega:\n" . ($fechaEntrega ?: "") . "\n";
        $waText .= "Hora de llegada a bodega:\n" . ($horaLlegada ?: "") . "\n";
        $waText .= "Hora de salida: " . $horaSalidaStr . "\n";
        $waText .= "Comentarios:\n" . ($comentarios ?: "") . "\n\n";

        return $waText;
    }

    /**
     * Regenera el texto guardado en asignaciones.mensaje_compartido cuando cambian
     * datos de la cotización (dirección, mapa, origen, fecha, contacto, etc.) o del contenedor.
     */
    public function sincronizarMensajeWhatsAppPorCotizacion(Cotizaciones $cotizacion): void
    {
        try {
            $cotizacionIds = [(int) $cotizacion->id];
            $referenciaFull = trim((string) ($cotizacion->referencia_full ?? ''));
            if ($referenciaFull !== '') {
                $idsFull = Cotizaciones::where('referencia_full', $referenciaFull)
                    ->pluck('id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
                $cotizacionIds = array_values(array_unique(array_merge($cotizacionIds, $idsFull)));
            }

            $docIds = DocumCotizacion::whereIn('id_cotizacion', $cotizacionIds)
                ->pluck('id')
                ->all();

            if (empty($docIds)) {
                return;
            }

            $asignaciones = Asignaciones::whereIn('id_contenedor', $docIds)
                ->whereNotNull('mensaje_compartido')
                ->where('mensaje_compartido', '!=', '')
                ->get();

            foreach ($asignaciones as $asignacion) {
                $this->sincronizarMensajeWhatsAppAsignacion($asignacion);
            }
        } catch (\Throwable $e) {
            Log::warning('Error sincronizando mensaje_compartido WhatsApp por cotización', [
                'cotizacion_id' => $cotizacion->id ?? null,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Regenera asignaciones.mensaje_compartido manteniendo la Hora de salida personalizada si existía.
     */
    public function sincronizarMensajeWhatsAppAsignacion(Asignaciones $asignacion): void
    {
        if (empty($asignacion->mensaje_compartido)) {
            return;
        }

        try {
            $doc = DocumCotizacion::find($asignacion->id_contenedor);
            $cotizacion = $doc ? Cotizaciones::find($doc->id_cotizacion) : null;
            if (!$cotizacion) {
                return;
            }

            $asignacion->unsetRelation('Operador');
            $asignacion->unsetRelation('Camion');
            $cotizacion->unsetRelation('DocCotizacion');

            $horaSalida = null;
            if (preg_match('/^Hora de salida:[ \t]*(.+)$/mi', (string) $asignacion->mensaje_compartido, $m)) {
                $valor = trim((string) ($m[1] ?? ''));
                if ($valor !== '') {
                    $horaSalida = $valor;
                }
            }

            $nuevoMensaje = $this->construirMensajeWhatsApp($cotizacion, $asignacion, null, $horaSalida);
            if ($nuevoMensaje !== $asignacion->mensaje_compartido) {
                $asignacion->mensaje_compartido = $nuevoMensaje;
                $asignacion->saveQuietly();
            }
        } catch (\Throwable $e) {
            Log::warning('Error sincronizando mensaje_compartido WhatsApp en asignación', [
                'asignacion_id' => $asignacion->id ?? null,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Guarda gastos asociados al viaje durante la planeación.
     */
    public function guardarOtrosGastosPlaneacion(array $filas, string $numContenedor, $idOperadorViaje, int $idEmpresa, $user): array
    {
        $respuesta = null;
        $descripcionGastosPermitidos = [
            'GCM01' => 'GCM01 - Comisión',
            'GDI02' => 'GDI02 - Diésel',
            'GBV01' => 'GBV01 - Burrero Vacío',
            'GU001' => 'GU001 - Urea',
            'OTR01' => 'Otros'
        ];

        $contenedor = DocumCotizacion::where('num_contenedor', $numContenedor)
            ->where('id_empresa', $idEmpresa)
            ->first() ?? DocumCotizacion::where('num_contenedor', $numContenedor)->first();

        if (!$contenedor) {
            return [];
        }

        $asignacion = Asignaciones::where('id_contenedor', $contenedor->id)->first();
        if (!$asignacion) {
            return [];
        }

        foreach ($filas as $gastoItem) {
            // La precarga solo se absorbe cuando se aplica explícitamente (id / id_precarga).
            // Una fila nueva de diésel sin id es una carga propia del viaje y se registra como gasto independiente.
            $gastoId = !empty($gastoItem['id']) ? intval($gastoItem['id']) : (!empty($gastoItem['id_precarga']) ? intval($gastoItem['id_precarga']) : null);
            if ($gastoId) {
                $gastoPrecarga = Gasto::where('id', $gastoId)->where('es_precarga_combustible', true)->first();
                if ($gastoPrecarga) {
                    $this->aplicarPrecargaAViaje($gastoPrecarga, $asignacion, $contenedor, 'aplicado_a_viaje');
                    continue;
                }
            }
            $motivo = $gastoItem['motivo'] ?? null;
            $monto = floatval($gastoItem['monto'] ?? 0);
            $esPagoInmediato = !empty($gastoItem['pagoInmediato']);
            $idBanco = !empty($gastoItem['banco']) ? intval($gastoItem['banco']) : null;
            $fechaAplicacionInput = $gastoItem['fechaAplicacion'] ?? null;

            $fechaAplicacion = null;
            if (!empty($fechaAplicacionInput)) {
                try {
                    $fechaAplicacion = Carbon::createFromFormat('d/m/Y', trim($fechaAplicacionInput))->format('Y-m-d');
                } catch (\Throwable $e) {
                    $fechaAplicacion = Carbon::parse($fechaAplicacionInput)->format('Y-m-d');
                }
            }

            if (!$motivo || !isset($descripcionGastosPermitidos[$motivo])) {
                continue;
            }
            if ($monto <= 0) {
                continue;
            }

            if ($esPagoInmediato && empty($idBanco)) {
                $respuesta = [
                    "Titulo" => "Debe seleccionar banco",
                    "Mensaje" => "Ha seleccionado pago inmediato. Por favor, indique el banco desde el cual se realizará el retiro.",
                    "TMensaje" => "warning"
                ];
                continue;
            }

            $tipoGasto = $motivo === 'OTR01' ? ($gastoItem['conceptoOtro'] ?? 'Otros') : $descripcionGastosPermitidos[$motivo];

            $categoriaId = null;
            $conceptoId = null;

            if ($motivo === 'GDI02') {
                $cat = DB::table('categorias_gastos')->where('categoria', 'like', '%Combustible%')->first();
                $categoriaId = $cat?->id ?? 1;
                $con = DB::table('gasto_conceptos')->where('clave', 'DSL')->first();
                $conceptoId = $con?->id;
            } elseif ($motivo === 'GCM01') {
                $cat = DB::table('categorias_gastos')->where('categoria', 'like', '%Comisiones de venta%')->first();
                $categoriaId = $cat?->id ?? 5;
                $con = DB::table('gasto_conceptos')->where('clave', 'COM_VTA')->first();
                $conceptoId = $con?->id;
            } else {
                $cat = DB::table('categorias_gastos')->where('categoria', 'like', '%Otros%')->first();
                $categoriaId = $cat?->id ?? 12;

                $claveConcepto = $motivo === 'GBV01' ? 'OTR_BV' : ($motivo === 'GU001' ? 'OTR_UR' : 'OTR_GEN');
                $nombreConcepto = $motivo === 'GBV01' ? 'GBV01 - Burrero Vacío' : ($motivo === 'GU001' ? 'GU001 - Urea' : 'Otros');

                $con = \App\Models\GastoConcepto::where('clave', $claveConcepto)->first();
                if (!$con) {
                    $con = new \App\Models\GastoConcepto();
                    $con->categoria_gasto_id = $categoriaId;
                    $con->clave = $claveConcepto;
                    $con->nombre = $nombreConcepto;
                    $con->tipo_default = 'viaje';
                    $con->afecta_utilidad = true;
                    $con->is_active = true;
                    $con->save();
                }
                $conceptoId = $con->id;
            }

            $vinculosData = [
                [
                    'tipo_vinculo' => 'cotizacion',
                    'vinculable_type' => Cotizaciones::class,
                    'vinculable_id' => $contenedor->id_cotizacion,
                ],
                [
                    'tipo_vinculo' => 'contenedor',
                    'vinculable_type' => DocumCotizacion::class,
                    'vinculable_id' => $contenedor->id,
                ],
                [
                    'tipo_vinculo' => 'asignacion',
                    'vinculable_type' => Asignaciones::class,
                    'vinculable_id' => $asignacion->id,
                ],
            ];
            if ($asignacion->id_operador) {
                $vinculosData[] = [
                    'tipo_vinculo' => 'operador',
                    'vinculable_type' => Operador::class,
                    'vinculable_id' => $asignacion->id_operador,
                ];
            }
            if ($asignacion->id_camion) {
                $vinculosData[] = [
                    'tipo_vinculo' => 'unidad',
                    'vinculable_type' => Equipo::class,
                    'vinculable_id' => $asignacion->id_camion,
                ];
            }

            $gasto = $this->gastosService->registrar([
                'id_empresa' => $idEmpresa,
                'id_equipo' => $asignacion->id_camion,
                'categoria_gasto_id' => $categoriaId,
                'gasto_concepto_id' => $conceptoId,
                'concepto' => $tipoGasto,
                'monto_total' => $monto,
                'tipo_gasto' => 'viaje',
                'estatus' => $esPagoInmediato ? 'pagado' : 'pendiente_pago',
                'fecha_gasto' => Carbon::now(),
                'origen_legacy' => 'asignacion_planeacion' . $tipoGasto,
                'origen_legacy_id' => $asignacion->id,
                'user_id' => $user->id,
                'vinculos' => $vinculosData,
                'imputaciones' => [
                    [
                        'fecha_imputacion' => Carbon::now(),
                        'tipo_imputacion' => 'viaje',
                        'imputable_type' => Asignaciones::class,
                        'imputable_id' => $asignacion->id,
                        'monto_imputado' => $monto,
                        'origen' => 'directo',
                    ]
                ]
            ]);

            if ($esPagoInmediato && $idBanco && $gasto) {
                $this->gastosService->pagar($gasto, [
                    'cuenta_bancaria_id' => $idBanco,
                    'monto' => $monto,
                    'fecha_pago' => $fechaAplicacion ?? now()->format('Y-m-d'),
                    'concepto_banco' => BancosService::generarConcepto('gop', $tipoGasto, $numContenedor, $asignacion->Operador?->nombre ?? ($asignacion->id_operador ? Operador::find($asignacion->id_operador)?->nombre : null)),
                    'referencia_banco' => 'GASTO_PLANEACION_VIAJE',
                ]);
            }
        }

        return $respuesta ?? [
            "Titulo" => "Gasto agregado",
            "Mensaje" => "Se agregaron los gastos correctamente.",
            "TMensaje" => "success"
        ];
    }

    /**
     * Reprograma fechas de viajes en lote.
     */
    public function reprogramarViajes(array $viajes, $user): array
    {
        return DB::transaction(function () use ($viajes) {
            foreach ($viajes as $v) {
                $idContenedor = is_object($v) ? $v->id : $v['id'];
                $asignacion = Asignaciones::where('id_contenedor', $idContenedor)->first();
                if ($asignacion) {
                    $start = is_object($v) ? $v->start : $v['start'];
                    $end = is_object($v) ? $v->end : $v['end'];
                    $fechaInicio = str_replace('T', ' ', $start);
                    $fechaFinal = str_replace('T', ' ', $end);

                    $asignacion->fecha_inicio = $fechaInicio;
                    $asignacion->fecha_fin = $fechaFinal;
                    $asignacion->fehca_inicio_guard = $fechaInicio;
                    $asignacion->fehca_fin_guard = $fechaFinal;
                    $asignacion->save();
                }
            }

            return [
                "TMensaje" => "success",
                "Titulo" => "Reprogramación exitosa",
                "Mensaje" => "Se ha realizado la reprogramación de fechas exitosamente",
                "success" => true,
            ];
        });
    }

    /**
     * Cambia fechas de un viaje específico.
     */
    public function cambioFechas(int $idAsignacion, string $fechaInicioRaw, string $fechaFinRaw): array
    {
        $fechaInicio = Common::TransformaFecha($fechaInicioRaw);
        $fechaFinal = Common::TransformaFecha($fechaFinRaw);

        $asignaciones = Asignaciones::findOrFail($idAsignacion);
        $asignaciones->fecha_inicio = $fechaInicio;
        $asignaciones->fecha_fin = $fechaFinal . ' 23:00:00';
        $asignaciones->fehca_inicio_guard = $fechaInicio;
        $asignaciones->fehca_fin_guard = $fechaFinal . ' 23:00:00';
        $asignaciones->save();

        return [
            "TMensaje" => "success",
            "Titulo" => "Fechas cambiadas",
            "Mensaje" => "Se han cambiado las fechas del viaje exitosamente",
            "success" => true,
        ];
    }

    /**
     * Actualiza la planeación de un viaje/cotización existente, sincronizando asignación, anticipos y gastos.
     */
    public function updatePlaneacion(int $idCotizacion, array $data, int $idEmpresa, $user): array
    {
        return DB::transaction(function () use ($idCotizacion, $data, $idEmpresa, $user) {
            $cotizacion = Cotizaciones::findOrFail($idCotizacion);
            $contenedor = $cotizacion->DocCotizacion;

            $fechaInicio = Common::TransformaFecha($data['txtFechaInicio'] ?? now()->format('Y-m-d'));
            $fechaFinal = Common::TransformaFecha($data['txtFechaFinal'] ?? now()->format('Y-m-d'));

            $asignaciones = Asignaciones::where('id_contenedor', $contenedor->id)->first() ?? new Asignaciones();
            $asignaciones->id_contenedor = $contenedor->id;
            $asignaciones->id_empresa = $cotizacion->id_empresa;
            $asignaciones->fecha_inicio = $fechaInicio;
            $asignaciones->fecha_fin = $fechaFinal . ' 23:00:00';
            $asignaciones->fehca_inicio_guard = $fechaInicio;
            $asignaciones->fehca_fin_guard = $fechaFinal . ' 23:00:00';

            $asignaciones->id_chasis = $data['cmbChasis'] ?? null;
            $asignaciones->id_chasis2 = $data['cmbChasis2'] ?? null;
            $asignaciones->id_dolys = $data['cmbDoly'] ?? null;
            $asignaciones->id_camion = $data['cmbCamion'] ?? null;
            $asignaciones->id_operador = $data['cmbOperador'] ?? null;

            $isElemental = !empty($data['elemental']);

            if (!$isElemental) {
                $sueldoOperador = !empty($data['txtSueldoOperador']) ? floatval(preg_replace('/[^0-9.]/', '', strval($data['txtSueldoOperador']))) : 0.0;
                $dineroViaje = !empty($data['txtDineroViaje']) ? floatval(preg_replace('/[^0-9.]/', '', strval($data['txtDineroViaje']))) : 0.0;
                $nuevoBancoDinero = !empty($data['cmbBanco']) ? intval($data['cmbBanco']) : null;

                $nuevaFechaAppDinero = null;
                if (!empty($data['FechaAplicacionDinero'])) {
                    try {
                        $nuevaFechaAppDinero = Carbon::createFromFormat('d/m/Y', trim($data['FechaAplicacionDinero']))->format('Y-m-d');
                    } catch (\Throwable $e) {
                        $nuevaFechaAppDinero = Carbon::parse($data['FechaAplicacionDinero'])->format('Y-m-d');
                    }
                }

                // Gestionar DineroContenedor principal
                $dineroViajeModel = DineroContenedor::where('id_contenedor', $contenedor->id)
                    ->where(fn ($q) => $q->where('es_principal', 1)->orWhere('motivo', 'Dinero para viaje'))
                    ->orderByDesc('es_principal')
                    ->first();

                if (!$dineroViajeModel && $dineroViaje > 0) {
                    $dineroViajeModel = new DineroContenedor();
                    $dineroViajeModel->id_contenedor = $contenedor->id;
                    $dineroViajeModel->motivo = 'Dinero para viaje';
                    $dineroViajeModel->es_principal = 1;
                }

                // Movimiento bancario asociado
                $movimientoBancoExistente = null;
                if ($dineroViajeModel && $dineroViajeModel->id_movimiento_bancario) {
                    $movimientoBancoExistente = \App\Models\CatBancoCuentasMovimientos::where('id', $dineroViajeModel->id_movimiento_bancario)
                        ->where('cancelado', 0)
                        ->first();
                }

                if (!$movimientoBancoExistente && $asignaciones->id) {
                    $movimientoBancoExistente = \App\Models\CatBancoCuentasMovimientos::where('referenciaable_id', $asignaciones->id)
                        ->where(fn ($q) => $q->where('referenciaable_type', Asignaciones::class)->orWhere('referenciaable_type', 'like', '%Asignaciones%'))
                        ->where('cancelado', 0)
                        ->where('tipo', 'cargo')
                        ->where('concepto', 'not like', 'Devolución%')
                        ->where('concepto', 'not like', 'Dinero para viaje: %')
                        ->latest('id')
                        ->first();
                }

                if ($movimientoBancoExistente) {
                    $montoMismo = abs(floatval($movimientoBancoExistente->monto) - $dineroViaje) < 0.01;
                    $bancoMismo = ($movimientoBancoExistente->cuenta_bancaria_id == $nuevoBancoDinero);
                    $fechaMovStr = $movimientoBancoExistente->fecha_movimiento ? Carbon::parse($movimientoBancoExistente->fecha_movimiento)->format('Y-m-d') : null;
                    $fechaMisma = ($fechaMovStr === $nuevaFechaAppDinero);

                    if ($montoMismo && $bancoMismo && $fechaMisma && $dineroViaje > 0) {
                        if ($dineroViajeModel) {
                            $dineroViajeModel->es_principal = 1;
                            if (!$dineroViajeModel->id_movimiento_bancario) {
                                $dineroViajeModel->id_movimiento_bancario = $movimientoBancoExistente->id;
                                $dineroViajeModel->save();
                            }
                        }
                    } else {
                        $fechaCancelacionMov = $fechaMovStr ?: now()->format('Y-m-d');
                        $this->bancosService->cancelarMovimiento($movimientoBancoExistente->cuenta_bancaria_id, $movimientoBancoExistente->id, $fechaCancelacionMov);

                        $nuevoMovId = null;
                        if ($dineroViaje > 0 && $nuevoBancoDinero && $nuevaFechaAppDinero) {
                            $operadorN = Operador::find($data['cmbOperador'] ?? null);
                            $dataBanco = [
                                'cuenta_bancaria_id' => $nuevoBancoDinero,
                                'tipo' => 'cargo',
                                'monto' => $dineroViaje,
                                'concepto' => 'Dinero para viaje ' . $contenedor->num_contenedor . ' ' . ($operadorN?->nombre ?? ''),
                                'fecha_movimiento' => $nuevaFechaAppDinero,
                                'origen' => 'sistema',
                                'referencia' => 'del ' . Carbon::parse($fechaInicio)->format('d/m/Y') . ' al ' . Carbon::parse($fechaFinal)->format('d/m/Y'),
                                'detalles' => json_encode([['num_contenedor' => $contenedor->num_contenedor, 'abono' => $dineroViaje]]),
                                'referenciaable_id' => $asignaciones->id,
                                'referenciaable_type' => Asignaciones::class,
                            ];
                            $movCrear = $this->bancosService->registrarMovimiento($dataBanco);
                            $nuevoMovId = $movCrear?->id;
                        }

                        if ($dineroViajeModel) {
                            if ($dineroViaje > 0) {
                                $dineroViajeModel->id_banco = $nuevoBancoDinero;
                                $dineroViajeModel->monto = $dineroViaje;
                                $dineroViajeModel->fecha_entrega_monto = $nuevaFechaAppDinero;
                                $dineroViajeModel->id_movimiento_bancario = $nuevoMovId;
                                $dineroViajeModel->save();
                            } else {
                                $dineroViajeModel->delete();
                            }
                        }
                    }
                } elseif ($dineroViaje > 0 && $nuevoBancoDinero && $nuevaFechaAppDinero) {
                    $operadorN = Operador::find($data['cmbOperador'] ?? null);
                    $dataBanco = [
                        'cuenta_bancaria_id' => $nuevoBancoDinero,
                        'tipo' => 'cargo',
                        'monto' => $dineroViaje,
                        'concepto' => 'Dinero para viaje ' . $contenedor->num_contenedor . ' ' . ($operadorN?->nombre ?? ''),
                        'fecha_movimiento' => $nuevaFechaAppDinero,
                        'origen' => 'sistema',
                        'referencia' => 'del ' . Carbon::parse($fechaInicio)->format('d/m/Y') . ' al ' . Carbon::parse($fechaFinal)->format('d/m/Y'),
                        'detalles' => json_encode([['num_contenedor' => $contenedor->num_contenedor, 'abono' => $dineroViaje]]),
                        'referenciaable_id' => $asignaciones->id,
                        'referenciaable_type' => Asignaciones::class,
                    ];
                    $movCrear = $this->bancosService->registrarMovimiento($dataBanco);
                    if ($dineroViajeModel) {
                        $dineroViajeModel->id_banco = $nuevoBancoDinero;
                        $dineroViajeModel->monto = $dineroViaje;
                        $dineroViajeModel->fecha_entrega_monto = $nuevaFechaAppDinero;
                        $dineroViajeModel->id_movimiento_bancario = $movCrear?->id;
                        $dineroViajeModel->save();
                    }
                }

                $asignaciones->sueldo_viaje = $sueldoOperador;
                $asignaciones->dinero_viaje = $dineroViaje;
                $asignaciones->id_banco1_dinero_viaje = $nuevoBancoDinero;
                $asignaciones->cantidad_banco1_dinero_viaje = $dineroViaje;
                $resta = $sueldoOperador - $dineroViaje;
                $asignaciones->pago_operador = $resta;
                $asignaciones->restante_pago_operador = $resta;
                $asignaciones->tipo_contrato = 'Propio';
                $asignaciones->estatus_pagado = 'Pendiente Pago';
            }

            $asignaciones->save();

            if (!$isElemental) {
                $this->operadorGastosContabilidadService->sincronizarPlaneacion($asignaciones);
            }

            $cotizacion->estatus_planeacion = 1;
            if (!$isElemental) {
                $cotizacion->litros_diesel = $data['litros_diesel'] ?? $data['gasto_litros_diesel'] ?? 0;
                $cotizacion->litros_urea = $data['litros_urea'] ?? $data['gasto_litros_urea'] ?? 0;
            }
            $cotizacion->save();

            if (!$isElemental && !empty($data['filasOtrosGastos'])) {
                $filas = is_array($data['filasOtrosGastos']) ? $data['filasOtrosGastos'] : json_decode($data['filasOtrosGastos'], true);
                if (is_array($filas)) {
                    $this->sincronizarOtrosGastosPlaneacion($filas, $asignaciones, $contenedor, $data['cmbOperador'] ?? null, $idEmpresa, $user);
                }
            }

            return [
                "TMensaje" => "success",
                "Titulo" => "Actualizado correctamente",
                "Mensaje" => "Se ha actualizado correctamente la planeación del viaje",
                'success' => true
            ];
        });
    }

    /**
     * Sincroniza otros gastos en edición de planeación.
     */
    public function sincronizarOtrosGastosPlaneacion(array $otrosGastos, Asignaciones $asignacion, DocumCotizacion $contenedor, $idOperadorViaje, int $idEmpresa, $user): array
    {
        $descripcionGastosPermitidos = [
            'GCM01' => 'GCM01 - Comisión',
            'GDI02' => 'GDI02 - Diésel',
            'GBV01' => 'GBV01 - Burrero Vacío',
            'GU001' => 'GU001 - Urea',
            'OTR01' => 'Otros'
        ];

        $gastosExistentes = Gasto::with(['pagos.movimientoBancario', 'imputaciones'])
            ->where(function ($query) use ($asignacion) {
                $query->where(function ($q) use ($asignacion) {
                    $q->where('origen_legacy_id', $asignacion->id)
                      ->where('origen_legacy', 'like', 'asignacion_planeacion%');
                })->orWhereHas('vinculos', function ($q) use ($asignacion) {
                    $q->where('vinculable_type', Asignaciones::class)
                      ->where('vinculable_id', $asignacion->id);
                });
            })
            ->where('tipo_gasto', '!=', 'sueldo')
            ->where(function ($q) {
                $q->whereNull('origen_legacy')->orWhereNotIn('origen_legacy', [
                    'asignacion_sueldo_operador',
                    'asignacion_anticipo_operador',
                    'dinero_contenedor_anticipo',
                ]);
            })
            ->get();

        $gastosProcesadosIds = [];

        foreach ($otrosGastos as $gasto) {
            // La precarga solo se absorbe cuando se aplica explícitamente (id / id_precarga).
            $gastoId = !empty($gasto['id']) ? intval($gasto['id']) : (!empty($gasto['id_precarga']) ? intval($gasto['id_precarga']) : null);
            if ($gastoId) {
                $gastoPrecarga = Gasto::where('id', $gastoId)->where('es_precarga_combustible', true)->first();
                if ($gastoPrecarga) {
                    $this->aplicarPrecargaAViaje($gastoPrecarga, $asignacion, $contenedor, 'aplicado_a_viaje_edit');
                    $gastosProcesadosIds[] = $gastoPrecarga->id;
                    continue;
                }
            }
            $motivo = $gasto['motivo'] ?? null;
            $monto = floatval($gasto['monto'] ?? 0);
            $esPagoInmediato = !empty($gasto['pagoInmediato']);
            $idBanco = !empty($gasto['banco']) ? intval($gasto['banco']) : null;
            $fechaAplicacionInput = $gasto['fechaAplicacion'] ?? null;
            $conceptoOtro = $gasto['conceptoOtro'] ?? null;

            if (!$motivo || !isset($descripcionGastosPermitidos[$motivo])) {
                continue;
            }
            if ($monto <= 0) {
                continue;
            }

            $fechaAplicacion = null;
            if (!empty($fechaAplicacionInput)) {
                try {
                    $fechaAplicacion = Carbon::createFromFormat('d/m/Y', trim($fechaAplicacionInput))->format('Y-m-d');
                } catch (\Throwable $e) {
                    $fechaAplicacion = Carbon::parse($fechaAplicacionInput)->format('Y-m-d');
                }
            }

            $tipoGasto = $motivo === 'OTR01' ? ($conceptoOtro ?: 'Otros') : $descripcionGastosPermitidos[$motivo];

            $gastoExistente = null;
            if ($gastoId) {
                $gastoExistente = $gastosExistentes->firstWhere('id', $gastoId);
            }
            if (!$gastoExistente && $motivo) {
                $gastoExistente = $gastosExistentes->first(function ($g) use ($motivo, $gastosProcesadosIds, $contenedor) {
                    if (in_array($g->id, $gastosProcesadosIds)) {
                        return false;
                    }
                    // Nunca reutilizar una precarga heredada como si fuera la carga propia del viaje
                    if ($g->esPrecargaHeredada($contenedor->id_cotizacion)) {
                        return false;
                    }
                    return str_starts_with($g->concepto, $motivo);
                });
            }

            // Precarga heredada ya aplicada: su monto y pago pertenecen al viaje origen; no se modifican desde aquí
            if ($gastoExistente && $gastoExistente->esPrecargaHeredada($contenedor->id_cotizacion)) {
                $gastosProcesadosIds[] = $gastoExistente->id;
                continue;
            }

            $categoriaId = null;
            $conceptoId = null;

            if ($motivo === 'GDI02') {
                $cat = DB::table('categorias_gastos')->where('categoria', 'like', '%Combustible%')->first();
                $categoriaId = $cat?->id ?? 1;
                $con = DB::table('gasto_conceptos')->where('clave', 'DSL')->first();
                $conceptoId = $con?->id;
            } elseif ($motivo === 'GCM01') {
                $cat = DB::table('categorias_gastos')->where('categoria', 'like', '%Comisiones de venta%')->first();
                $categoriaId = $cat?->id ?? 5;
                $con = DB::table('gasto_conceptos')->where('clave', 'COM_VTA')->first();
                $conceptoId = $con?->id;
            } else {
                $cat = DB::table('categorias_gastos')->where('categoria', 'like', '%Otros%')->first();
                $categoriaId = $cat?->id ?? 12;

                $claveConcepto = $motivo === 'GBV01' ? 'OTR_BV' : ($motivo === 'GU001' ? 'OTR_UR' : 'OTR_GEN');
                $nombreConcepto = $motivo === 'GBV01' ? 'GBV01 - Burrero Vacío' : ($motivo === 'GU001' ? 'GU001 - Urea' : 'Otros');

                $con = \App\Models\GastoConcepto::where('clave', $claveConcepto)->first();
                if (!$con) {
                    $con = new \App\Models\GastoConcepto();
                    $con->categoria_gasto_id = $categoriaId;
                    $con->clave = $claveConcepto;
                    $con->nombre = $nombreConcepto;
                    $con->tipo_default = 'viaje';
                    $con->afecta_utilidad = true;
                    $con->is_active = true;
                    $con->save();
                }
                $conceptoId = $con->id;
            }

            if ($gastoExistente) {
                $gastosProcesadosIds[] = $gastoExistente->id;

                $gastoExistente->concepto = $tipoGasto;
                $gastoExistente->categoria_gasto_id = $categoriaId;
                $gastoExistente->gasto_concepto_id = $conceptoId;
                $gastoExistente->monto_total = $monto;
                if ($asignacion->id_camion) {
                    $gastoExistente->id_equipo = $asignacion->id_camion;
                    if (!$gastoExistente->vinculos()->where('tipo_vinculo', 'unidad')->exists()) {
                        $gastoExistente->vinculos()->create([
                            'tipo_vinculo' => 'unidad',
                            'vinculable_type' => Equipo::class,
                            'vinculable_id' => $asignacion->id_camion,
                        ]);
                    }
                }
                $gastoExistente->save();

                foreach ($gastoExistente->imputaciones as $imp) {
                    $imp->monto_imputado = $monto;
                    $imp->save();
                }

                $pagosActivos = $gastoExistente->pagos()->where('estatus', '!=', 'cancelado')->get();
                $estabaPagado = $pagosActivos->isNotEmpty();

                if ($estabaPagado) {
                    $pagoPrincipal = $pagosActivos->first();
                    $montoPagoIgual = abs(floatval($pagoPrincipal->monto) - $monto) < 0.01 && $pagosActivos->count() === 1;
                    $bancoPagoIgual = ($pagoPrincipal->cuenta_bancaria_id == $idBanco);
                    $fechaPagoActual = $pagoPrincipal->movimientoBancario?->fecha_movimiento
                        ? Carbon::parse($pagoPrincipal->movimientoBancario->fecha_movimiento)->format('Y-m-d')
                        : ($pagoPrincipal->fecha_pago ? Carbon::parse($pagoPrincipal->fecha_pago)->format('Y-m-d') : null);
                    $fechaPagoEsperada = $fechaAplicacion ?? now()->format('Y-m-d');
                    $fechaPagoIgual = ($fechaPagoActual === $fechaPagoEsperada);

                    if (!$esPagoInmediato || empty($idBanco)) {
                        foreach ($pagosActivos as $p) {
                            $fechaCancelacion = $p->movimientoBancario?->fecha_movimiento
                                ? Carbon::parse($p->movimientoBancario->fecha_movimiento)->format('Y-m-d')
                                : ($p->fecha_pago ? Carbon::parse($p->fecha_pago)->format('Y-m-d') : now()->format('Y-m-d'));
                            $this->gastosService->cancelarPago($p, $fechaCancelacion);
                        }
                        $gastoExistente->estatus = 'pendiente_pago';
                        $gastoExistente->save();
                    } elseif (!$montoPagoIgual || !$bancoPagoIgual || !$fechaPagoIgual) {
                        foreach ($pagosActivos as $p) {
                            $fechaCancelacion = $p->movimientoBancario?->fecha_movimiento
                                ? Carbon::parse($p->movimientoBancario->fecha_movimiento)->format('Y-m-d')
                                : ($p->fecha_pago ? Carbon::parse($p->fecha_pago)->format('Y-m-d') : now()->format('Y-m-d'));
                            $this->gastosService->cancelarPago($p, $fechaCancelacion);
                        }

                        $this->gastosService->pagar($gastoExistente, [
                            'cuenta_bancaria_id' => $idBanco,
                            'monto' => $monto,
                            'fecha_pago' => $fechaAplicacion ?? now()->format('Y-m-d'),
                            'concepto_banco' => BancosService::generarConcepto('gop', $tipoGasto, $contenedor->num_contenedor, $asignacion->Operador?->nombre ?? ($asignacion->id_operador ? Operador::find($asignacion->id_operador)?->nombre : null)),
                            'referencia_banco' => 'GASTO_PLANEACION_VIAJE',
                        ]);
                    }
                } else {
                    if ($esPagoInmediato && $idBanco) {
                        $this->gastosService->pagar($gastoExistente, [
                            'cuenta_bancaria_id' => $idBanco,
                            'monto' => $monto,
                            'fecha_pago' => $fechaAplicacion ?? now()->format('Y-m-d'),
                            'concepto_banco' => BancosService::generarConcepto('gop', $tipoGasto, $contenedor->num_contenedor, $asignacion->Operador?->nombre ?? ($asignacion->id_operador ? Operador::find($asignacion->id_operador)?->nombre : null)),
                            'referencia_banco' => 'GASTO_PLANEACION_VIAJE',
                        ]);
                    }
                }

                $goTipo = match ($motivo) {
                    'GDI02' => 'Diesel',
                    'GU001' => 'Urea',
                    default => $tipoGasto,
                };
                $goExistente = GastosOperadores::withoutGlobalScope('no_eliminados')
                    ->where('id_asignacion', $asignacion->id)
                    ->where(function ($q) use ($goTipo, $tipoGasto) {
                        $q->where('tipo', $goTipo)->orWhere('tipo', $tipoGasto);
                    })->first();

                if ($goExistente) {
                    $goExistente->update([
                        'cantidad' => $monto,
                        'id_banco' => ($esPagoInmediato && $idBanco) ? $idBanco : null,
                        'fecha_pago' => ($esPagoInmediato && $idBanco) ? ($fechaAplicacion ?? now()->format('Y-m-d')) : null,
                        'pago_inmediato' => ($esPagoInmediato && $idBanco) ? 1 : 0,
                        'estatus' => ($esPagoInmediato && $idBanco) ? 'Pagado' : 'Pago Pendiente',
                    ]);
                }
            } else {
                $vinculosData = [
                    [
                        'tipo_vinculo' => 'cotizacion',
                        'vinculable_type' => Cotizaciones::class,
                        'vinculable_id' => $contenedor->id_cotizacion,
                    ],
                    [
                        'tipo_vinculo' => 'contenedor',
                        'vinculable_type' => DocumCotizacion::class,
                        'vinculable_id' => $contenedor->id,
                    ],
                    [
                        'tipo_vinculo' => 'asignacion',
                        'vinculable_type' => Asignaciones::class,
                        'vinculable_id' => $asignacion->id,
                    ],
                ];
                if ($asignacion->id_operador) {
                    $vinculosData[] = [
                        'tipo_vinculo' => 'operador',
                        'vinculable_type' => Operador::class,
                        'vinculable_id' => $asignacion->id_operador,
                    ];
                }
                if ($asignacion->id_camion) {
                    $vinculosData[] = [
                        'tipo_vinculo' => 'unidad',
                        'vinculable_type' => Equipo::class,
                        'vinculable_id' => $asignacion->id_camion,
                    ];
                }

                $nuevoGasto = $this->gastosService->registrar([
                    'id_empresa' => $idEmpresa,
                    'id_equipo' => $asignacion->id_camion,
                    'categoria_gasto_id' => $categoriaId,
                    'gasto_concepto_id' => $conceptoId,
                    'concepto' => $tipoGasto,
                    'monto_total' => $monto,
                    'tipo_gasto' => 'viaje',
                    'estatus' => $esPagoInmediato ? 'pagado' : 'pendiente_pago',
                    'fecha_gasto' => Carbon::now(),
                    'origen_legacy' => 'asignacion_planeacion' . $tipoGasto,
                    'origen_legacy_id' => $asignacion->id,
                    'user_id' => $user->id,
                    'vinculos' => $vinculosData,
                    'imputaciones' => [
                        [
                            'fecha_imputacion' => Carbon::now(),
                            'tipo_imputacion' => 'viaje',
                            'imputable_type' => Asignaciones::class,
                            'imputable_id' => $asignacion->id,
                            'monto_imputado' => $monto,
                            'origen' => 'directo',
                        ]
                    ]
                ]);

                $gastosProcesadosIds[] = $nuevoGasto->id;

                if ($esPagoInmediato && $idBanco) {
                    $this->gastosService->pagar($nuevoGasto, [
                        'cuenta_bancaria_id' => $idBanco,
                        'monto' => $monto,
                        'fecha_pago' => $fechaAplicacion ?? now()->format('Y-m-d'),
                        'concepto_banco' => BancosService::generarConcepto('gop', $tipoGasto, $contenedor->num_contenedor, $asignacion->Operador?->nombre ?? ($asignacion->id_operador ? Operador::find($asignacion->id_operador)?->nombre : null)),
                        'referencia_banco' => 'GASTO_PLANEACION_VIAJE',
                    ]);
                }

                $goTipo = match ($motivo) {
                    'GDI02' => 'Diesel',
                    'GU001' => 'Urea',
                    default => $tipoGasto,
                };
                GastosOperadores::updateOrCreate(
                    [
                        'id_asignacion' => $asignacion->id,
                        'tipo' => $goTipo,
                    ],
                    [
                        'id_operador' => $asignacion->id_operador,
                        'id_cotizacion' => $contenedor->id_cotizacion,
                        'cantidad' => $monto,
                        'id_banco' => ($esPagoInmediato && $idBanco) ? $idBanco : null,
                        'fecha_pago' => ($esPagoInmediato && $idBanco) ? ($fechaAplicacion ?? now()->format('Y-m-d')) : null,
                        'pago_inmediato' => ($esPagoInmediato && $idBanco) ? 1 : 0,
                        'estatus' => ($esPagoInmediato && $idBanco) ? 'Pagado' : 'Pago Pendiente',
                    ]
                );
            }
        }

        // Eliminar gastos que ya no vienen en la solicitud
        foreach ($gastosExistentes as $gastoBorrado) {
            if (!in_array($gastoBorrado->id, $gastosProcesadosIds)) {
                // Precarga heredada retirada del viaje: regresa al tanque sin cancelar su pago original
                if ($this->esGastoDiesel($gastoBorrado) && $gastoBorrado->esPrecargaHeredada($contenedor->id_cotizacion)) {
                    $this->regresarPrecargaATanque($gastoBorrado, $asignacion, $contenedor);
                    continue;
                }
                foreach ($gastoBorrado->pagos()->where('estatus', '!=', 'cancelado')->get() as $pago) {
                    $fechaCancelacion = $pago->movimientoBancario?->fecha_movimiento
                        ? Carbon::parse($pago->movimientoBancario->fecha_movimiento)->format('Y-m-d')
                        : ($pago->fecha_pago ? Carbon::parse($pago->fecha_pago)->format('Y-m-d') : now()->format('Y-m-d'));
                    $this->gastosService->cancelarPago($pago, $fechaCancelacion);
                }

                $goId = ($gastoBorrado->origen_legacy === 'gastos_operadores') ? $gastoBorrado->origen_legacy_id : null;
                if ($goId) {
                    $goLegacy = GastosOperadores::withoutGlobalScope('no_eliminados')->find($goId);
                    if ($goLegacy) {
                        $goLegacy->update(['estatus' => 'eliminado']);
                    }
                }

                $tipoGastoBorrado = $gastoBorrado->concepto;
                $goAsignados = GastosOperadores::withoutGlobalScope('no_eliminados')
                    ->where('id_asignacion', $asignacion->id)
                    ->where(function ($q) use ($tipoGastoBorrado) {
                        $conceptoB = strtolower($tipoGastoBorrado);
                        if (str_contains($conceptoB, 'diesel') || str_contains($conceptoB, 'diésel') || str_contains($tipoGastoBorrado, 'GDI02')) {
                            $q->where('tipo', 'like', '%Diesel%')->orWhere('tipo', 'like', '%diésel%')->orWhere('tipo', 'like', '%GDI02%');
                        } elseif (str_contains($conceptoB, 'urea') || str_contains($tipoGastoBorrado, 'GU001')) {
                            $q->where('tipo', 'like', '%Urea%')->orWhere('tipo', 'like', '%GU001%');
                        } elseif (str_contains($conceptoB, 'burrero') || str_contains($tipoGastoBorrado, 'GBV01')) {
                            $q->where('tipo', 'like', '%Burrero%')->orWhere('tipo', 'like', '%GBV01%');
                        } elseif (str_contains($conceptoB, 'comisi') || str_contains($tipoGastoBorrado, 'GCM01')) {
                            $q->where('tipo', 'like', '%Comisi%')->orWhere('tipo', 'like', '%GCM01%');
                        } else {
                            $q->where('tipo', $tipoGastoBorrado);
                        }
                    })
                    ->get();

                foreach ($goAsignados as $itemGo) {
                    $itemGo->update(['estatus' => 'eliminado']);
                }

                $cotizacionModel = $contenedor->id_cotizacion ? Cotizaciones::find($contenedor->id_cotizacion) : null;
                $conceptoB = strtolower($tipoGastoBorrado);
                if (str_contains($conceptoB, 'diesel') || str_contains($conceptoB, 'diésel') || str_contains($tipoGastoBorrado, 'GDI02')) {
                    \App\Models\BitacoraViajeOperador::where('id_asignacion', $asignacion->id)
                        ->update(['costo' => 0, 'litros' => 0]);
                    if ($cotizacionModel) {
                        $cotizacionModel->litros_diesel = 0;
                        $cotizacionModel->save();
                    }
                } elseif (str_contains($conceptoB, 'urea') || str_contains($tipoGastoBorrado, 'GU001')) {
                    \App\Models\BitacoraViajeOperador::where('id_asignacion', $asignacion->id)
                        ->update(['costo_urea' => 0, 'litros_urea' => 0]);
                    if ($cotizacionModel) {
                        $cotizacionModel->litros_urea = 0;
                        $cotizacionModel->save();
                    }
                }

                $gastoBorrado->vinculos()->delete();
                $gastoBorrado->imputaciones()->delete();
                $gastoBorrado->update(['estatus' => 'cancelado']);
                $gastoBorrado->delete();
            }
        }

        return [
            "Titulo" => "Gastos actualizados",
            "Mensaje" => "Se sincronizaron los gastos correctamente.",
            "TMensaje" => "success"
        ];
    }

    /**
     * Registra una planeación elemental (simplificada, sin impacto bancario directo).
     */
    public function asignacionElemental(array $data, int $idEmpresa, $user): array
    {
        return DB::transaction(function () use ($data, $idEmpresa) {
            $numContenedoresRaw = $data['num_contenedor'] ?? null;
            $numContenedores = is_string($numContenedoresRaw) ? json_decode($numContenedoresRaw, true) : $numContenedoresRaw;
            if (!is_array($numContenedores)) {
                $numContenedores = !empty($numContenedoresRaw) ? [$numContenedoresRaw] : [];
            }
            $numContenedor = !empty($numContenedores) ? $numContenedores[0] : '';

            $fechaInicio = Common::TransformaFecha($data['txtFechaInicio'] ?? now()->format('Y-m-d'));
            $fechaFinal = Common::TransformaFecha($data['txtFechaFinal'] ?? now()->format('Y-m-d'));

            $contenedor = DocumCotizacion::where('num_contenedor', $numContenedor)->firstOrFail();
            $cotizacion = Cotizaciones::where('id', '=', $contenedor->id_cotizacion)->firstOrFail();

            $asignaciones = Asignaciones::where('id_contenedor', $contenedor->id)->first() ?? new Asignaciones();
            $asignaciones->id_contenedor = $contenedor->id;
            $asignaciones->id_empresa = $cotizacion->id_empresa;
            $asignaciones->fecha_inicio = $fechaInicio;
            $asignaciones->fecha_fin = $fechaFinal . ' 23:00:00';
            $asignaciones->fehca_inicio_guard = $fechaInicio;
            $asignaciones->fehca_fin_guard = $fechaFinal . ' 23:00:00';
            $asignaciones->id_chasis = $data['cmbChasis'] ?? null;
            $asignaciones->id_chasis2 = null;
            $asignaciones->id_dolys = null;
            $asignaciones->id_camion = $data['cmbCamion'] ?? null;
            $asignaciones->id_operador = $data['cmbOperador'] ?? null;
            $asignaciones->sueldo_viaje = 0;
            $asignaciones->estatus_pagado = 'Pendiente Pago';
            $asignaciones->dinero_viaje = 0;
            $asignaciones->pago_operador = 0;
            $asignaciones->restante_pago_operador = 0;
            $asignaciones->tipo_contrato = 'Propio';

            $passwordTemporal = (string) mt_rand(100000, 999999);
            $asignaciones->password_temporal = $passwordTemporal;
            $asignaciones->save();

            $litrosDiesel = $data['litros_diesel'] ?? $data['gasto_litros_diesel'] ?? 0;
            $litrosUrea = $data['litros_urea'] ?? $data['gasto_litros_urea'] ?? 0;
            $cotizacion->litros_diesel = $litrosDiesel;
            $cotizacion->litros_urea = $litrosUrea;
            $cotizacion->estatus_planeacion = 1;
            $cotizacion->tipo_viaje = 'Sencillo';
            $cotizacion->save();

            if (count($numContenedores) == 2) {
                $fullUUID = Common::generarUuidV4();
                foreach ($numContenedores as $i => $cont) {
                    $cDoc = DocumCotizacion::where('num_contenedor', $cont)->first();
                    if ($cDoc) {
                        $cot = Cotizaciones::find($cDoc->id_cotizacion);
                        if ($cot) {
                            $cot->referencia_full = $fullUUID;
                            $cot->jerarquia = ($i == 0) ? 'Principal' : 'Secundario';
                            $cot->estatus_planeacion = 1;
                            $cot->tipo_viaje = 'Full';
                            $cot->save();
                        }
                    }
                }
            }

            $waText = $this->construirMensajeWhatsApp($cotizacion, $asignaciones, $passwordTemporal);

            return [
                "TMensaje" => "success",
                "Titulo" => "Planeado correctamente",
                "Mensaje" => "Se ha programado correctamente el viaje del contenedor (Elemental)",
                'success' => true,
                'cotizacion_data' => ["tipo_viaje" => $cotizacion->tipo_viaje],
                'password_temporal' => null,
                'wa_text' => $waText,
                'id_asignacion' => $asignaciones->id,
            ];
        });
    }

    /**
     * Consolida los documentos de un contenedor combinando docum_cotizacion y cotizaciones
     * (donde residen carta_porte, carta_porte_xml e img_boleta).
     */
    public function resolverDocumentosViaje(?Cotizaciones $cotizacion, ?DocumCotizacion $docCotizacion): array
    {
        $normalizarValor = static function ($valor) {
            if ($valor === null || $valor === false) {
                return null;
            }
            $texto = trim((string) $valor);
            if ($texto === '' || strtolower($texto) === 'no' || $texto === '0') {
                return null;
            }

            return $texto;
        };

        $docs = $docCotizacion ? $docCotizacion->toArray() : [];

        $cartaPorte = $normalizarValor($cotizacion?->carta_porte ?? null);
        $cartaPorteXml = $normalizarValor($cotizacion?->carta_porte_xml ?? null);
        $boletaVacio = $normalizarValor($cotizacion?->img_boleta ?? null)
            ?? $normalizarValor($docCotizacion?->boleta_vacio ?? null);

        $docs['boleta_liberacion'] = $normalizarValor($docCotizacion?->boleta_liberacion ?? null);
        $docs['doc_ccp'] = $normalizarValor($docCotizacion?->doc_ccp ?? null);
        $docs['doda'] = $normalizarValor($docCotizacion?->doda ?? null);
        $docs['doc_eir'] = $normalizarValor($docCotizacion?->doc_eir ?? null);
        $docs['cima'] = $docCotizacion?->cima ?? 0;
        $docs['boleta_vacio'] = $boletaVacio;
        $docs['carta_porte'] = $cartaPorte;
        $docs['carta_porte_xml'] = $cartaPorteXml;

        return $docs;
    }

    /**
     * Obtiene la información detallada de un viaje para el modal de los tableros
     * de planeación (/planeaciones y MEC board-viajes), consolidando documentos
     * desde docum_cotizacion y cotizaciones.
     */
    public function obtenerInfoViaje(int $idContenedor): array
    {
        $asignaciones = Asignaciones::where('id_contenedor', '=', $idContenedor)->first();
        $docCotizacion = DocumCotizacion::where('id', '=', $idContenedor)->first();
        $cotizacion = $docCotizacion ? Cotizaciones::where('id', '=', $docCotizacion->id_cotizacion)->first() : null;

        if (
            auth()->check()
            && (int) auth()->user()->id_cliente > 0
            && (int) auth()->user()->es_admin !== 1
            && (!$cotizacion || (int) $cotizacion->id_cliente !== (int) auth()->user()->id_cliente)
        ) {
            abort(403, 'No autorizado para consultar información de este viaje.');
        }

        $documentos = Cotizaciones::query()
            ->where('docum_cotizacion.id', $idContenedor)
            ->join('docum_cotizacion', 'cotizaciones.id', '=', 'docum_cotizacion.id_cotizacion')
            ->leftJoin('asignaciones', 'docum_cotizacion.id', '=', 'asignaciones.id_contenedor')
            ->leftJoin('empresas as em', 'em.id', '=', 'asignaciones.id_empresa')
            ->leftJoin('empresas as emc', 'emc.id', '=', 'cotizaciones.id_empresa')
            ->leftJoin('clients', 'cotizaciones.id_cliente', '=', 'clients.id')
            ->leftJoin('equipos', 'asignaciones.id_camion', '=', 'equipos.id')
            ->leftJoin('equipos as chasis', 'asignaciones.id_chasis', '=', 'chasis.id')
            ->leftJoin('operadores', 'operadores.id', '=', 'asignaciones.id_operador')
            ->leftJoin('proveedores', 'proveedores.id', '=', 'asignaciones.id_proveedor')
            ->select(
                'asignaciones.id as asignacionId',
                'asignaciones.password_temporal',
                'cotizaciones.id',
                'clients.nombre as cliente',
                'docum_cotizacion.num_contenedor',
                'docum_cotizacion.doc_ccp',
                'docum_cotizacion.cima',
                'docum_cotizacion.boleta_liberacion',
                'docum_cotizacion.doda',
                'cotizaciones.referencia_full',
                'cotizaciones.carta_porte',
                'cotizaciones.carta_porte_xml',
                'cotizaciones.img_boleta AS boleta_vacio',
                'docum_cotizacion.doc_eir',
                'asignaciones.id_proveedor',
                'asignaciones.fecha_inicio',
                'asignaciones.fecha_fin',
                'equipos.placas as placas_camion',
                'equipos.id_equipo as id_equipo_camion',
                'equipos.marca as marca_camion',
                'equipos.imei as imei_camion',
                'chasis.id_equipo as id_equipo_chasis',
                'chasis.placas as placas_chasis',
                'chasis.imei as imei_chasis',
                'operadores.nombre as operador',
                'operadores.nombre as nombre_operador',
                'proveedores.nombre as nombre_proveedor',
                'operadores.telefono as beneficiario_telefono',
                'operadores.telefono as telefono_operador',
                'cotizaciones.tipo_viaje',
                'cotizaciones.cp_contacto_entrega',
                'em.nombre as nombre_empresa_asignacion',
                'emc.nombre as nombre_empresa_cotizacion',
                DB::raw("COALESCE(em.nombre, emc.nombre, 'Transporte Propio') as Empresa"),
                DB::raw("CASE WHEN asignaciones.id_proveedor IS NULL THEN COALESCE(em.nombre, emc.nombre, 'Transporte Propio') ELSE proveedores.nombre END as transportista_nombre"),
                DB::raw("CASE WHEN asignaciones.id_proveedor IS NULL THEN 'Propio' ELSE 'Subcontratado' END as tipo_contrato"),
                'cotizaciones.estatus',
                'asignaciones.ruta_coordenadas'
            )
            ->get();

        $docFirst = $documentos->first();
        if ($docFirst && $asignaciones) {
            if (empty($docFirst->operador) && $asignaciones->Operador) {
                $docFirst->operador = $asignaciones->Operador->nombre;
                $docFirst->nombre_operador = $asignaciones->Operador->nombre;
            }
            if (empty($docFirst->beneficiario_telefono) && $asignaciones->Operador) {
                $docFirst->beneficiario_telefono = $asignaciones->Operador->telefono;
                $docFirst->telefono_operador = $asignaciones->Operador->telefono;
            }
            if (empty($docFirst->marca_camion) && $asignaciones->Camion) {
                $docFirst->marca_camion = $asignaciones->Camion->marca;
            }
            if (empty($docFirst->imei_camion) && $asignaciones->Camion) {
                $docFirst->imei_camion = $asignaciones->Camion->imei;
            }
            if (empty($docFirst->imei_chasis) && $asignaciones->Chasis) {
                $docFirst->imei_chasis = $asignaciones->Chasis->imei;
            }
            if (empty($docFirst->nombre_proveedor) && $asignaciones->Proveedor) {
                $docFirst->nombre_proveedor = $asignaciones->Proveedor->nombre;
            }
        }

        $documentosConsolidados = $this->resolverDocumentosViaje($cotizacion, $docCotizacion);

        if ($docFirst) {
            $docFirst->boleta_vacio = $documentosConsolidados['boleta_vacio'];
            $docFirst->carta_porte = $documentosConsolidados['carta_porte'];
            $docFirst->carta_porte_xml = $documentosConsolidados['carta_porte_xml'];
        }

        $waText = '';
        if ($asignaciones) {
            if (!empty($asignaciones->mensaje_compartido)) {
                $waText = $asignaciones->mensaje_compartido;
            } elseif ($cotizacion) {
                $waText = $this->construirMensajeWhatsApp($cotizacion, $asignaciones);
            }
        }

        $dieselPrecarga = null;
        if ($asignaciones || $docCotizacion || $cotizacion) {
            $idAsig = $asignaciones?->id;
            $idDoc = $docCotizacion?->id;
            $idCot = $cotizacion?->id;

            $gastosDieselPrecarga = Gasto::where(function ($q) use ($idAsig, $idDoc, $idCot) {
                if ($idAsig) {
                    $q->where('origen_legacy_id', $idAsig)
                        ->orWhereHas('imputaciones', function ($imp) use ($idAsig) {
                            $imp->where('imputable_type', Asignaciones::class)
                                ->where('imputable_id', $idAsig);
                        });
                }
                if ($idCot) {
                    $q->orWhere('origen_cotizacion_id', $idCot);
                }
                $q->orWhereHas('vinculos', function ($v) use ($idAsig, $idDoc, $idCot) {
                    $v->where(function ($vQ) use ($idAsig, $idDoc, $idCot) {
                        if ($idAsig) {
                            $vQ->where(function ($sq) use ($idAsig) {
                                $sq->where('vinculable_type', Asignaciones::class)
                                    ->where('vinculable_id', $idAsig);
                            });
                        }
                        if ($idDoc) {
                            $vQ->orWhere(function ($sq) use ($idDoc) {
                                $sq->where('vinculable_type', DocumCotizacion::class)
                                    ->where('vinculable_id', $idDoc);
                            });
                        }
                        if ($idCot) {
                            $vQ->orWhere(function ($sq) use ($idCot) {
                                $sq->where('vinculable_type', Cotizaciones::class)
                                    ->where('vinculable_id', $idCot);
                            });
                        }
                    });
                });
            })
            ->where(function ($q) {
                $q->where('concepto', 'like', '%diesel%')
                    ->orWhere('concepto', 'like', '%diésel%')
                    ->orWhere('concepto', 'like', '%GDI02%')
                    ->orWhere('origen_legacy', 'like', '%Diesel%')
                    ->orWhere('origen_legacy', 'like', '%GDI02%');
            })
            ->where(function ($q) {
                $q->where('es_precarga_combustible', true)
                    ->orWhereNotNull('origen_contenedor_num')
                    ->orWhereNotNull('historial_reasignaciones');
            })
            ->orderBy('id')
            ->get();

            $dieselPrecargas = [];
            foreach ($gastosDieselPrecarga as $gastoDiesel) {
                $historial = is_array($gastoDiesel->historial_reasignaciones)
                    ? $gastoDiesel->historial_reasignaciones
                    : (json_decode($gastoDiesel->historial_reasignaciones, true) ?? []);

                $origenContenedor = $gastoDiesel->origen_contenedor_num;
                if (empty($origenContenedor) && !empty($historial)) {
                    $origenContenedor = $historial[0]['contenedor'] ?? null;
                }

                $dieselPrecargas[] = [
                    'id' => $gastoDiesel->id,
                    'monto' => (float) $gastoDiesel->monto_total,
                    'monto_formateado' => '$' . number_format($gastoDiesel->monto_total, 2),
                    'litros' => $this->resolverLitrosPrecarga($gastoDiesel),
                    'historial' => $historial,
                    'origen_contenedor' => $origenContenedor ?: 'Viaje previo',
                    'origen_contenedor_num' => $origenContenedor ?: 'Viaje previo',
                    'es_activa' => (bool) $gastoDiesel->es_precarga_combustible,
                ];
            }

            if (!empty($dieselPrecargas)) {
                $montoTotalPrecarga = array_sum(array_column($dieselPrecargas, 'monto'));
                $litrosTotalPrecarga = round(array_sum(array_column($dieselPrecargas, 'litros')), 3);
                $origenesUnidos = implode(', ', array_unique(array_column($dieselPrecargas, 'origen_contenedor')));
                $historialCombinado = [];
                foreach ($dieselPrecargas as $dp) {
                    $historialCombinado = array_merge($historialCombinado, $dp['historial']);
                }

                $dieselPrecarga = [
                    'monto' => $montoTotalPrecarga,
                    'monto_formateado' => '$' . number_format($montoTotalPrecarga, 2),
                    'litros' => $litrosTotalPrecarga,
                    'historial' => $historialCombinado,
                    'origen_contenedor' => $origenesUnidos ?: 'Viaje previo',
                    'origen_contenedor_num' => $origenesUnidos ?: 'Viaje previo',
                    'es_activa' => collect($dieselPrecargas)->contains('es_activa', true),
                    'items' => $dieselPrecargas,
                ];
            }
        }

        return [
            'nombre' => ($asignaciones?->id_proveedor == null) ? $asignaciones?->Operador?->nombre : $asignaciones?->Proveedor?->nombre,
            'tipo' => 'Viaje ' . ($docFirst?->tipo_contrato ?? ''),
            'cotizacion' => $cotizacion,
            'cliente' => $cotizacion?->Cliente,
            'subcliente' => $cotizacion?->Subcliente,
            'documentos' => $docFirst,
            'documents' => $documentosConsolidados,
            'password_temporal' => null,
            'data' => $docFirst,
            'wa_text' => $waText,
            'asignacion_id' => $asignaciones?->id,
            'diesel_precarga' => $dieselPrecarga,
            'diesel_precargas' => $dieselPrecargas ?? [],
        ];
    }

    /* ======================================================================
     |  Precarga de diésel: trazabilidad multi-viaje (monto, litros, evidencia)
     * ====================================================================== */

    /**
     * Determina si un gasto corresponde a diésel (GDI02).
     */
    public function esGastoDiesel(Gasto $g): bool
    {
        $concepto = strtolower($g->concepto ?? '');
        return str_contains($concepto, 'diesel')
            || str_contains($concepto, 'diésel')
            || str_contains($g->concepto ?? '', 'GDI02')
            || str_contains($g->origen_legacy ?? '', 'GDI02');
    }

    /**
     * Litros que viajan con un gasto de precarga: último snapshot del historial o, para precargas
     * legacy sin snapshot, los litros capturados en la cotización origen.
     */
    public function resolverLitrosPrecarga(Gasto $g): float
    {
        $historial = is_array($g->historial_reasignaciones) ? $g->historial_reasignaciones : [];
        for ($i = count($historial) - 1; $i >= 0; $i--) {
            if (isset($historial[$i]['litros']) && $historial[$i]['litros'] !== null) {
                return round((float) $historial[$i]['litros'], 3);
            }
        }

        if ($g->origen_cotizacion_id) {
            return round((float) (Cotizaciones::where('id', $g->origen_cotizacion_id)->value('litros_diesel') ?? 0), 3);
        }

        return 0.0;
    }

    /**
     * Suma los litros de todas las precargas de diésel heredadas de otros viajes aplicadas a una asignación.
     */
    public function obtenerLitrosPrecargasHeredadasAsignacion(int $idAsignacion, ?int $idCotizacion): float
    {
        if (!$idCotizacion) {
            return 0.0;
        }

        $gastosHeredados = Gasto::where(function ($query) use ($idAsignacion) {
            $query->where(function ($q) use ($idAsignacion) {
                $q->where('origen_legacy_id', $idAsignacion)
                    ->where('origen_legacy', 'like', 'asignacion_planeacion%');
            })->orWhereHas('vinculos', function ($q) use ($idAsignacion) {
                $q->where('vinculable_type', Asignaciones::class)
                    ->where('vinculable_id', $idAsignacion);
            });
        })
            ->whereNotNull('origen_cotizacion_id')
            ->where('origen_cotizacion_id', '!=', $idCotizacion)
            ->where('estatus', '!=', 'cancelado')
            ->get();

        $total = 0.0;
        foreach ($gastosHeredados as $g) {
            if ($this->esGastoDiesel($g)) {
                $total += $this->resolverLitrosPrecarga($g);
            }
        }

        return round($total, 3);
    }

    /**
     * Extrae las rutas de comprobantes (tickets) de una precarga desde su historial JSON.
     */
    public function extraerComprobantesPrecarga(Gasto $gasto): array
    {
        $historial = is_array($gasto->historial_reasignaciones) ? $gasto->historial_reasignaciones : [];
        $rutas = [];

        foreach ($historial as $h) {
            foreach (['evidencia', 'evidencia_origen'] as $clave) {
                $ev = $h[$clave] ?? null;
                if (is_array($ev) && !empty($ev['comprobantes']) && is_array($ev['comprobantes'])) {
                    $rutas = array_merge($rutas, $ev['comprobantes']);
                }
            }
        }

        // Fallback para precargas legacy sin evidencia en el JSON: buscar en la cotización origen
        if (empty($rutas) && $gasto->origen_cotizacion_id) {
            $idContOrigen = DocumCotizacion::where('id_cotizacion', $gasto->origen_cotizacion_id)->value('id');
            if ($idContOrigen) {
                $idAsigOrigen = Asignaciones::where('id_contenedor', $idContOrigen)->value('id');
                if ($idAsigOrigen) {
                    $evOrigen = $this->obtenerEvidenciaDieselAsignacion((int) $idAsigOrigen);
                    $rutas = array_merge($rutas, $evOrigen['comprobantes'] ?? []);
                }
            }
        }

        return array_values(array_unique(array_filter($rutas)));
    }

    /**
     * Construye el desglose de litros, monto y evidencias de diésel de un viaje.
     * Solo activa `tiene_desglose = true` cuando existe al menos una precarga heredada (2+ orígenes o precarga).
     */
    public function obtenerDesgloseDieselViaje(?Asignaciones $asignacion, ?Cotizaciones $cotizacion, ?string $numContenedor = null, $gastosAsignados = null): array
    {
        $totalLitrosCot = round((float) ($cotizacion?->litros_diesel ?? 0), 3);

        if (!$asignacion || !$cotizacion) {
            return [
                'tiene_desglose' => false,
                'total_litros' => $totalLitrosCot,
                'total_monto' => 0.0,
                'items' => [],
            ];
        }

        if ($gastosAsignados === null) {
            $gastosAsignados = Gasto::where(function ($query) use ($asignacion) {
                $query->where(function ($q) use ($asignacion) {
                    $q->where('origen_legacy_id', $asignacion->id)
                        ->where('origen_legacy', 'like', 'asignacion_planeacion%');
                })->orWhereHas('vinculos', function ($q) use ($asignacion) {
                    $q->where('vinculable_type', Asignaciones::class)
                        ->where('vinculable_id', $asignacion->id);
                });
            })
                ->where('estatus', '!=', 'cancelado')
                ->orderBy('id')
                ->get();
        }

        $gastosDiesel = collect($gastosAsignados)->filter(fn ($g) => $this->esGastoDiesel($g))->values();
        $precargas = $gastosDiesel->filter(fn ($g) => $g->esPrecargaHeredada($cotizacion->id))->values();

        // Si no hay precargas heredadas, no mostrar información extra
        if ($precargas->isEmpty()) {
            return [
                'tiene_desglose' => false,
                'total_litros' => $totalLitrosCot,
                'total_monto' => round((float) $gastosDiesel->sum('monto_total'), 2),
                'items' => [],
            ];
        }

        $propios = $gastosDiesel->filter(fn ($g) => !$g->esPrecargaHeredada($cotizacion->id))->values();
        $litrosHeredadosTotal = 0.0;
        $itemsPrecarga = [];

        foreach ($precargas as $p) {
            $litrosP = $this->resolverLitrosPrecarga($p);
            $litrosHeredadosTotal += $litrosP;
            $itemsPrecarga[] = [
                'gasto_id' => $p->id,
                'contenedor' => $p->origen_contenedor_num ?: 'Viaje previo',
                'es_precarga' => true,
                'litros' => $litrosP,
                'monto' => round((float) $p->monto_total, 2),
                'comprobantes' => $this->extraerComprobantesPrecarga($p),
            ];
        }

        $items = [];
        $litrosPropios = max(0, round($totalLitrosCot - $litrosHeredadosTotal, 3));
        $montoPropio = round((float) $propios->sum('monto_total'), 2);

        if ($propios->isNotEmpty() || $litrosPropios > 0) {
            $evPropia = $this->obtenerEvidenciaDieselAsignacion((int) $asignacion->id);
            $items[] = [
                'gasto_id' => $propios->first()?->id,
                'contenedor' => $numContenedor ?: ($cotizacion->DocCotizacion?->num_contenedor ?: 'Viaje actual'),
                'es_precarga' => false,
                'litros' => $litrosPropios,
                'monto' => $montoPropio,
                'comprobantes' => $evPropia['comprobantes'] ?? [],
            ];
        }

        $items = array_merge($items, $itemsPrecarga);

        return [
            'tiene_desglose' => true,
            'total_litros' => $totalLitrosCot,
            'total_monto' => round(array_sum(array_column($items, 'monto')), 2),
            'items' => $items,
        ];
    }

    /**
     * Evidencia de carga de diésel registrada para una asignación (app móvil / bitácora / gastos operador).
     */
    public function obtenerEvidenciaDieselAsignacion(?int $idAsignacion): array
    {
        if (!$idAsignacion) {
            return [];
        }

        $rutas = [];
        $gastosOp = GastosOperadores::withoutGlobalScope('no_eliminados')
            ->where('id_asignacion', $idAsignacion)
            ->where(function ($q) {
                $q->where('tipo', 'like', '%Diesel%')->orWhere('tipo', 'like', '%diésel%')->orWhere('tipo', 'like', '%GDI02%');
            })
            ->get();
        foreach ($gastosOp as $go) {
            $rutas = array_merge($rutas, $this->normalizarRutasComprobante($go->comprobante));
        }

        $bitacora = \App\Models\BitacoraViajeOperador::where('id_asignacion', $idAsignacion)->latest('id')->first();
        if ($bitacora) {
            $rutas = array_merge($rutas, $this->normalizarRutasComprobante($bitacora->comprobante));
        }

        $rutas = array_values(array_unique(array_filter($rutas)));
        if (empty($rutas) && !$bitacora) {
            return [];
        }

        return [
            'comprobantes' => $rutas,
            'litros_bitacora' => $bitacora ? (float) $bitacora->litros : null,
            'costo_bitacora' => $bitacora ? (float) $bitacora->costo : null,
            'fecha_carga' => $bitacora && $bitacora->fecha_carga_diesel ? (string) $bitacora->fecha_carga_diesel : null,
            'odometro' => $bitacora?->odometro,
        ];
    }

    private function normalizarRutasComprobante($valor): array
    {
        if (empty($valor)) {
            return [];
        }
        if (is_array($valor)) {
            return $valor;
        }
        $decoded = json_decode($valor, true);
        return is_array($decoded) ? $decoded : [$valor];
    }

    /**
     * Aplica una precarga de diésel a un viaje, conservando los demás gastos de diésel propios del viaje.
     * Registra en el historial el monto, litros y (para precargas legacy) la evidencia del viaje origen.
     */
    public function aplicarPrecargaAViaje(Gasto $gastoPrecarga, Asignaciones $asignacion, DocumCotizacion $contenedor, string $accion = 'aplicado_a_viaje'): void
    {
        $historial = is_array($gastoPrecarga->historial_reasignaciones) ? $gastoPrecarga->historial_reasignaciones : [];
        $litros = $this->resolverLitrosPrecarga($gastoPrecarga);

        // Precargas legacy (sin snapshot): rescatar evidencia del viaje origen antes de reasignar origen_legacy_id
        $evidenciaOrigen = null;
        $tieneEvidencia = collect($historial)->contains(fn ($h) => !empty($h['evidencia']));
        if (!$tieneEvidencia && str_starts_with($gastoPrecarga->origen_legacy ?? '', 'asignacion_planeacion') && $gastoPrecarga->origen_legacy_id) {
            $evidenciaOrigen = $this->obtenerEvidenciaDieselAsignacion((int) $gastoPrecarga->origen_legacy_id) ?: null;
        }

        $historial[] = [
            'fecha' => now()->toDateTimeString(),
            'contenedor' => $contenedor->num_contenedor,
            'cotizacion_id' => $contenedor->id_cotizacion,
            'asignacion_id' => $asignacion->id,
            'operador_id' => $asignacion->id_operador,
            'equipo_id' => $asignacion->id_camion ?: $asignacion->id_equipo,
            'accion' => $accion,
            'monto' => (float) $gastoPrecarga->monto_total,
            'litros' => $litros,
            'evidencia_origen' => $evidenciaOrigen,
            'usuario_id' => auth()->id(),
        ];

        $gastoPrecarga->es_precarga_combustible = false;
        $gastoPrecarga->origen_legacy_id = $asignacion->id;
        // Sufijo único por gasto para evitar colisión con gastos_legacy_unique cuando el viaje destino
        // ya cuenta con su propia carga de diésel o recibe múltiples precargas heredadas.
        $gastoPrecarga->origen_legacy = 'asignacion_planeacionGDI02 - Diesel [precarga#' . $gastoPrecarga->id . ']';
        $gastoPrecarga->historial_reasignaciones = $historial;
        $gastoPrecarga->save();

        $vinculos = [
            ['cotizacion', Cotizaciones::class, $contenedor->id_cotizacion],
            ['contenedor', DocumCotizacion::class, $contenedor->id],
            ['asignacion', Asignaciones::class, $asignacion->id],
        ];
        foreach ($vinculos as [$tipo, $clase, $id]) {
            if ($id && !$gastoPrecarga->vinculos()->where('tipo_vinculo', $tipo)->where('vinculable_id', $id)->exists()) {
                $gastoPrecarga->vinculos()->create(['tipo_vinculo' => $tipo, 'vinculable_type' => $clase, 'vinculable_id' => $id]);
            }
        }

        if (!$gastoPrecarga->imputaciones()->where('imputable_type', Asignaciones::class)->where('imputable_id', $asignacion->id)->exists()) {
            $gastoPrecarga->imputaciones()->create([
                'fecha_imputacion' => Carbon::now()->format('Y-m-d'),
                'tipo_imputacion' => 'viaje',
                'imputable_type' => Asignaciones::class,
                'imputable_id' => $asignacion->id,
                'monto_imputado' => $gastoPrecarga->monto_total,
                'origen' => 'directo',
            ]);
        }
    }

    /**
     * Regresa al tanque una precarga heredada que se retiró del viaje en edición (sin tocar su pago original).
     */
    public function regresarPrecargaATanque(Gasto $gasto, Asignaciones $asignacion, DocumCotizacion $contenedor): void
    {
        $idTracto = $asignacion->id_camion ?: $asignacion->id_equipo;

        $gasto->vinculos()->whereIn('tipo_vinculo', ['cotizacion', 'contenedor', 'asignacion'])
            ->whereIn('vinculable_id', array_filter([$contenedor->id_cotizacion, $contenedor->id, $asignacion->id]))
            ->delete();
        $gasto->imputaciones()->where('imputable_type', Asignaciones::class)->where('imputable_id', $asignacion->id)->delete();

        $historial = is_array($gasto->historial_reasignaciones) ? $gasto->historial_reasignaciones : [];
        $historial[] = [
            'fecha' => now()->toDateTimeString(),
            'contenedor' => $contenedor->num_contenedor,
            'cotizacion_id' => $contenedor->id_cotizacion,
            'asignacion_id' => $asignacion->id,
            'equipo_id' => $idTracto,
            'accion' => 'retirado_a_tanque',
            'monto' => (float) $gasto->monto_total,
            'litros' => $this->resolverLitrosPrecarga($gasto),
            'usuario_id' => auth()->id(),
        ];

        $gasto->update([
            'es_precarga_combustible' => true,
            'id_equipo_precarga' => $idTracto,
            'historial_reasignaciones' => $historial,
        ]);
    }

    /**
     * Precargas de diésel disponibles en el tanque de una unidad (todas, no solo la última).
     */
    public function obtenerPrecargasCombustibleEquipo($idEquipo): array
    {
        $gastos = Gasto::with(['pagos.cuentaBancaria'])
            ->precargasDisponibles($idEquipo)
            ->where('estatus', '!=', 'cancelado')
            ->orderBy('id')
            ->get();

        $items = $gastos->map(function (Gasto $gasto) {
            $primerPago = $gasto->pagos->first();
            $bancoNombre = $primerPago?->cuentaBancaria?->nombre_banco ?? 'Banco';
            $cuentaNum = $primerPago?->cuentaBancaria?->cuenta ? ' •••• ' . substr($primerPago->cuentaBancaria->cuenta, -4) : '';

            return [
                'id' => $gasto->id,
                'concepto' => $gasto->concepto,
                'monto' => floatval($gasto->monto_total),
                'monto_formateado' => '$' . number_format($gasto->monto_total, 2),
                'litros' => $this->resolverLitrosPrecarga($gasto),
                'origen_contenedor' => $gasto->origen_contenedor_num,
                'origen_contenedor_num' => $gasto->origen_contenedor_num,
                'origen_cotizacion_id' => $gasto->origen_cotizacion_id,
                'banco' => $primerPago ? ($bancoNombre . $cuentaNum) : 'Pre-pagado en banco',
                'banco_id' => $primerPago?->cuenta_bancaria_id,
                'fecha_aplicacion' => $primerPago?->fecha_pago ? Carbon::parse($primerPago->fecha_pago)->format('d/m/Y') : null,
                'historial' => $gasto->historial_reasignaciones ?? [],
            ];
        })->values()->all();

        $total = array_sum(array_column($items, 'monto'));

        return [
            'success' => true,
            'tiene_precarga' => !empty($items),
            'gasto' => $items[0] ?? null,
            'items' => $items,
            'total_monto' => $total,
            'total_monto_formateado' => '$' . number_format($total, 2),
            'total_litros' => round(array_sum(array_column($items, 'litros')), 3),
        ];
    }
}