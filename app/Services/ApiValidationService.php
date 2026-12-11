<?php

namespace App\Services;

use App\Models\User;
use App\Models\Operador;
use App\Models\Equipo;
use App\Models\DocumCotizacion;
use App\Models\Asignaciones;
use App\Models\Cotizaciones;
use App\Models\Client;
use App\Models\Proveedor;
use App\Models\Coordenadas;
use App\Models\coordenadashistorial;
use App\Models\GastosOperadores;
use App\Models\BitacoraViajeOperador;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;

class ApiValidationService
{
    public function login(array $credentials)
    {
        $login = $credentials['email'] ?? $credentials['usuario'] ?? '';
        $password = $credentials['password'] ?? $credentials['contrasena'] ?? '';

        $fieldType = filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'name';

        if (!Auth::attempt([$fieldType => $login, 'password' => $password]) && !Auth::attempt(['email' => $login, 'password' => $password])) {
            return ['success' => false, 'message' => 'Las credenciales de acceso son incorrectas.', 'data' => [], 'status' => 401];
        }

        $user = Auth::user();
        $token = $user->createToken('sgt-api-token')->plainTextToken;

        // Resolver datos de operador si aplican
        $operador = null;
        try {
            if (!empty($user->id_operador)) {
                $operador = Operador::find($user->id_operador);
            }
            if (!$operador) {
                $operador = Operador::where('email', $user->email)->orWhere('correo', $user->email)->first();
            }
            if (!$operador) {
                $operadorIds = DB::table('operador_usuario')->where('user_id', $user->id)->pluck('id_operador');
                if (!$operadorIds->isEmpty()) {
                    $operador = Operador::whereIn('id', $operadorIds)->first();
                }
            }
        } catch (\Exception $e) {}

        $asignacionActiva = null;
        $numContenedor = 'N/A';
        $unidad = 'N/A';
        $idEquipo = 'N/A';
        $idAsignacion = null;

        if ($operador) {
            try {
                $asignacionActiva = Asignaciones::with(['Camion', 'DocumCotizacion'])
                    ->where('id_operador', $operador->id)
                    ->where(function($q) {
                        $q->where('estatus', 1)
                          ->orWhere('estatus_viaje', 'Aceptado');
                    })
                    ->where(function($q) {
                        $q->whereNull('estatus_viaje')
                          ->orWhere('estatus_viaje', '!=', 'Finalizado');
                    })
                    ->orderBy('id', 'desc')
                    ->first();

                if ($asignacionActiva) {
                    $idAsignacion = $asignacionActiva->id;
                    $numContenedor = $asignacionActiva->DocumCotizacion?->num_contenedor ?? 'N/A';
                    $unidad = $asignacionActiva->Camion?->no_economico ?? $asignacionActiva->Camion?->placas ?? 'N/A';
                    $idEquipo = $asignacionActiva->Camion?->id_equipo ?? $unidad;
                } elseif ($operador->Camion) {
                    $unidad = $operador->Camion->id_equipo ?? 'N/A';
                    $idEquipo = $unidad;
                }
            } catch (\Exception $e) {}
        }

        $cliente = null;
        try {
            if (!empty($user->id_cliente)) {
                $cliente = Client::find($user->id_cliente);
            }
        } catch (\Exception $e) {}

        $userData = [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'id_empresa' => $user->id_empresa,
            'id_cliente' => $user->id_cliente,
            'id_operador' => $operador?->id,
            'nombre' => $operador ? $operador->nombre : $user->name,
            'unidad' => $unidad,
            'id_equipo' => $idEquipo,
            'id_asignacion' => $idAsignacion,
            'num_contenedor' => $numContenedor,
            'cliente_nombre' => $cliente?->nombre ?? null,
            'roles' => $user->roles()->pluck('name')->toArray(),
            'permissions' => $user->getAllPermissions()->pluck('name')->toArray(),
        ];

        return [
            'success' => true,
            'message' => 'Inicio de sesión exitoso.',
            'data' => array_merge($userData, [
                'token' => $token,
                'user' => $userData,
            ]),
            'status' => 200
        ];
    }

    public function getOperacionActiva($user, $empresaId)
    {
        $query = Cotizaciones::where('id_empresa', $empresaId)
            ->where('jerarquia', '!=', 'Secundario')
            ->wherein('tipo_viaje_seleccion', ['foraneo','local_to_foraneo'])
            ->where(function($q) {
                $q->where('estatus', '!=', 'Finalizado')
                  ->orWhere('updated_at', '>=', now('America/Mexico_City')->subDays(15));
            });

        $userProveedores = User::find($user->id);
        if ($userProveedores && $userProveedores->proveedores()->exists()) {
            $query->whereIn(
                'id_proveedor',
                $userProveedores->proveedores()->pluck('proveedor_id')
            );
        }

        $cotizaciones = $query->with(['Cliente', 'DocCotizacion.Asignaciones.Operador', 'DocCotizacion.Asignaciones.Camion', 'DocCotizacion.naviera', 'viajes.costos'])
            ->orderBy('created_at', 'desc')
            ->get();

        $mapaCostos = config('CatAuxiliares.costosViajes') ?? [];

        $data = $cotizaciones->map(function ($cotizacion) use ($mapaCostos, $empresaId) {
            $viaje = $cotizacion->viajes->firstWhere('estado', 'activo');
            $costosForm = [];
            $totalCostosViaje = 0;

            if ($viaje) {
                foreach ($mapaCostos as $input => $config) {
                    $concepto = $config['concepto'];
                    $conceptoBuscado = trim(strtolower($concepto));
                    $conceptoBuscado = str_replace(['á', 'é', 'í', 'ó', 'ú'], ['a', 'e', 'i', 'o', 'u'], $conceptoBuscado);

                    $costo = $viaje->costos->first(function ($c) use ($conceptoBuscado) {
                        $cNorm = trim(strtolower($c->concepto));
                        $cNorm = str_replace(['á', 'é', 'í', 'ó', 'ú'], ['a', 'e', 'i', 'o', 'u'], $cNorm);
                        return $cNorm === $conceptoBuscado;
                    });

                    $montoCosto = $costo?->monto ?? 0;
                    $costosForm[$input] = $montoCosto;
                }

                $sobrepeso = $viaje->costos->first(function ($c) {
                    $cNorm = trim(strtolower($c->concepto));
                    $cNorm = str_replace(['á', 'é', 'í', 'ó', 'ú'], ['a', 'e', 'i', 'o', 'u'], $cNorm);
                    return $cNorm === 'sobrepeso';
                });
                if ($sobrepeso) {
                    $costosForm['precio_sobre_peso'] = $sobrepeso->meta['precio_sobre_peso'] ?? 0;
                    $costosForm['sobrepeso_viaje'] = $sobrepeso->meta['peso'] ?? 0;
                    $costosForm['precio_tonelada'] = $sobrepeso->meta['precio_tonelada'] ?? 0;
                    $costosForm['total_sobrepeso_viaje'] = $sobrepeso->monto;
                }

                $tieneRetencionCost = false;
                foreach ($viaje->costos as $costo) {
                    $conceptoNorm = trim(strtolower($costo->concepto));
                    $conceptoNorm = str_replace(['á', 'é', 'í', 'ó', 'ú'], ['a', 'e', 'i', 'o', 'u'], $conceptoNorm);

                    if (in_array($conceptoNorm, ['base_factura', 'base_taref', 'iva', 'retencion'])) {
                        $monto = (float) $costo->monto;
                        if (str_contains($conceptoNorm, 'retencion')) {
                            $totalCostosViaje -= $monto;
                            $tieneRetencionCost = true;
                        } elseif ($costo->tipo_operacion === 'descuento') {
                            $totalCostosViaje -= $monto;
                        } else {
                            $totalCostosViaje += $monto;
                        }
                    }
                }

                $retMonto = 0;
                if (!empty($cotizacion->retencion) && (float) $cotizacion->retencion > 0) {
                    $retMonto = (float) $cotizacion->retencion;
                } elseif ($cotizacion->retencion_automatica == 1 && !empty($cotizacion->base_factura)) {
                    $retMonto = (float) $cotizacion->base_factura * 0.04;
                }

                if (!$tieneRetencionCost && $retMonto > 0) {
                    $totalCostosViaje -= $retMonto;
                    $costosForm['retencion'] = $retMonto;
                }
            } else {
                $retMonto = 0;
                if (!empty($cotizacion->retencion) && (float) $cotizacion->retencion > 0) {
                    $retMonto = (float) $cotizacion->retencion;
                } elseif ($cotizacion->retencion_automatica == 1 && !empty($cotizacion->base_factura)) {
                    $retMonto = (float) $cotizacion->base_factura * 0.04;
                }
                if ($retMonto > 0) {
                    $costosForm['retencion'] = $retMonto;
                }
            }

            $gastosTotal = 0;
            $gastosDetalle = [];
            try {
                $gastosService = app(\App\Services\GastosService::class);
                $gastosList = $gastosService->listar([
                    'id_empresa' => $empresaId,
                    'cotizacion_id' => $cotizacion->id,
                    'tipo_gasto' => 'cotizacion'
                ]);
                foreach ($gastosList as $gasto) {
                    $montoG = (float) $gasto['monto_total'];
                    $gastosTotal += $montoG;
                    $gastosDetalle[] = [
                        'folio' => $gasto['folio'] ?? 'S/F',
                        'concepto' => $gasto['concepto'] ?? 'Gastos Extra',
                        'categoria' => $gasto['categoria'] ?? 'N/A',
                        'monto' => $montoG,
                        'fecha' => $gasto['fecha_gasto'] ?? ''
                    ];
                }
            } catch (\Exception $e) {
                // Ignore errors
            }

            $costoTotalCalculado = $totalCostosViaje + $gastosTotal;

            $contenedor = $cotizacion->DocCotizacion ? $cotizacion->DocCotizacion->num_contenedor : 'N/A';
            if (!is_null($cotizacion->referencia_full)) {
                $secundaria = Cotizaciones::where('referencia_full', $cotizacion->referencia_full)
                    ->where('jerarquia', 'Secundario')
                    ->with('DocCotizacion')
                    ->first();

                if ($secundaria && $secundaria->DocCotizacion) {
                    $contenedor .= ' / ' . $secundaria->DocCotizacion->num_contenedor;
                }
            }

            $asignacion = $cotizacion->DocCotizacion?->Asignaciones;
            $estatus = $cotizacion->estatus;

            if ($cotizacion->estatus_planeacion == 1 && $estatus == 'Aprobada') {
                 $estatus = 'Planeada';
            }

            $url_llegada = $cotizacion->latitud . $cotizacion->longitud;

            Log::info("Debug Operacion ID {$cotizacion->id}:", [
                'retencion_col' => $cotizacion->retencion,
                'viaje_costos' => $viaje ? $viaje->costos->map(fn($c) => [$c->concepto => $c->monto])->toArray() : 'sin viaje'
            ]);

            return [
                'id' => $cotizacion->id,
                'contenedor_id' => $cotizacion->DocCotizacion?->id,
                'cliente' => $cotizacion->Cliente ? $cotizacion->Cliente->nombre : 'N/A',
                'contenedor' => $contenedor,
                'origen' => $cotizacion->origen,
                'destino' => $cotizacion->destino,
                'url_llegada' => $url_llegada,
                'estatus' => $estatus,
                'est_plane'=> $cotizacion->estatus_planeacion ?? null,
                'total' => $cotizacion->total,
                'total_costos_viaje' => $totalCostosViaje,
                'gastos_total' => $gastosTotal,
                'gastos_detalle' => $gastosDetalle,
                'costo_total_calculado' => $costoTotalCalculado,
                'debug_viaje_costos' => $viaje ? $viaje->costos->map(fn($c) => ['concepto' => $c->concepto, 'monto' => $c->monto, 'tipo_operacion' => $c->tipo_operacion]) : [],
                'debug_cotizacion_retencion' => $cotizacion->retencion,
                'operador' => $asignacion?->Operador?->nombre ?? 'Sin Asignar',
                'container_num' => $cotizacion->DocCotizacion?->num_contenedor ?? '',
                'unidad' => $asignacion?->Camion?->id_equipo ?? 'Ninguna',
                'terminal' => $cotizacion->DocCotizacion?->terminal ?? 'N/A',
                'naviera' => $cotizacion->DocCotizacion?->naviera?->naviera ?? 'N/A',
                'boleta_liberacion' => $cotizacion->DocCotizacion?->boleta_liberacion ?? '',
                'num_boleta_liberacion' => $cotizacion->DocCotizacion?->num_boleta_liberacion ?? '',
                'costos_detalle' => empty($costosForm) ? (object)[] : $costosForm
            ];
        });

        return [
            'success' => true,
            'message' => 'Operaciones activas de la empresa obtenidas con éxito.',
            'data' => $data,
            'status' => 200
        ];
    }

    public function getCotizaciones($empresaId, $idCliente = null)
    {
        if ($idCliente === null) {
            $idCliente = auth()->user()->id_cliente ?? 0;
        }

        $query = DB::table('cotizaciones')
            ->leftJoin('clients', 'cotizaciones.id_cliente', '=', 'clients.id')
            ->leftJoin('docum_cotizacion', 'docum_cotizacion.id_cotizacion', '=', 'cotizaciones.id')
            ->where('cotizaciones.jerarquia', '!=', 'Secundario');

        if ($idCliente != 0) {
            $query->where('cotizaciones.id_cliente', $idCliente);
        } else {
            $query->where('cotizaciones.id_empresa', $empresaId);
        }

        $cotizaciones = $query->select(
                'cotizaciones.id',
                'clients.nombre as cliente',
                'docum_cotizacion.num_contenedor as contenedor',
                'cotizaciones.total',
                'cotizaciones.estatus'
            )
            ->orderBy('cotizaciones.created_at', 'desc')
            ->limit(100)
            ->get();

        return [
            'success' => true,
            'message' => 'Cotizaciones obtenidas con éxito.',
            'data' => $cotizaciones,
            'status' => 200
        ];
    }

    public function getViajes($empresaId, $idCliente = null)
    {
        if ($idCliente === null) {
            $idCliente = auth()->user()->id_cliente ?? 0;
        }

        $query = DB::table('asignaciones')
            ->leftJoin('docum_cotizacion', 'asignaciones.id_contenedor', '=', 'docum_cotizacion.id')
            ->leftJoin('cotizaciones', 'docum_cotizacion.id_cotizacion', '=', 'cotizaciones.id')
            ->leftJoin('operadores', 'asignaciones.id_operador', '=', 'operadores.id');

        if ($idCliente != 0) {
            $query->where('cotizaciones.id_cliente', $idCliente);
        } else {
            $query->where('asignaciones.id_empresa', $empresaId);
        }

        $viajes = $query->select(
                'asignaciones.id',
                'cotizaciones.origen',
                'cotizaciones.destino',
                'operadores.nombre as operador',
                'asignaciones.total_viaje as costo',
                'asignaciones.estatus_viaje as estatus'
            )
            ->orderBy('asignaciones.created_at', 'desc')
            ->limit(100)
            ->get();

        return [
            'success' => true,
            'message' => 'Viajes obtenidos con éxito.',
            'data' => $viajes,
            'status' => 200
        ];
    }

    public function getContenedores($empresaId, $idCliente = null)
    {
        if ($idCliente === null) {
            $idCliente = auth()->user()->id_cliente ?? 0;
        }

        $query = DB::table('docum_cotizacion')
            ->leftJoin('cotizaciones', 'docum_cotizacion.id_cotizacion', '=', 'cotizaciones.id');

        if ($idCliente != 0) {
            $query->where('cotizaciones.id_cliente', $idCliente);
        } else {
            $query->where('docum_cotizacion.id_empresa', $empresaId);
        }

        $contenedores = $query->select(
                'docum_cotizacion.id',
                'docum_cotizacion.num_contenedor as numero',
                'cotizaciones.referencia_full as tipo',
                'cotizaciones.tamano',
                'docum_cotizacion.terminal as ubicacion',
                'cotizaciones.estatus'
            )
            ->orderBy('docum_cotizacion.created_at', 'desc')
            ->limit(100)
            ->get();

        return [
            'success' => true,
            'message' => 'Contenedores obtenidos con éxito.',
            'data' => $contenedores,
            'status' => 200
        ];
    }

    public function getPlaneacion($empresaId, $fechaInicio = null, $fechaFin = null)
    {
        $startDate = $fechaInicio ? \Carbon\Carbon::parse($fechaInicio)->toDateString() : \Carbon\Carbon::now()->subDays(15)->toDateString();
        $endDate = $fechaFin ? \Carbon\Carbon::parse($fechaFin)->toDateString() : \Carbon\Carbon::now()->addDays(15)->toDateString();

        $query = DB::table('asignaciones')
            ->leftJoin('docum_cotizacion', 'asignaciones.id_contenedor', '=', 'docum_cotizacion.id')
            ->leftJoin('cotizaciones', 'docum_cotizacion.id_cotizacion', '=', 'cotizaciones.id')
            ->leftJoin('operadores', 'asignaciones.id_operador', '=', 'operadores.id')
            ->leftJoin('equipos', 'asignaciones.id_camion', '=', 'equipos.id')
            ->leftJoin('proveedores', function($join) {
                $join->on('proveedores.id', '=', DB::raw('COALESCE(NULLIF(asignaciones.id_proveedor, 0), NULLIF(cotizaciones.id_proveedor, 0))'));
            })
            ->leftJoin('empresas as em', 'em.id', '=', 'asignaciones.id_empresa')
            ->leftJoin('empresas as emc', 'emc.id', '=', 'cotizaciones.id_empresa')
            ->where('asignaciones.id_empresa', $empresaId)
            ->where('cotizaciones.estatus_planeacion', 1)
            ->whereBetween('asignaciones.fecha_inicio', [$startDate, $endDate])
            ->select(
                'asignaciones.id',
                'docum_cotizacion.num_contenedor as contenedor',
                'asignaciones.fecha_inicio',
                'asignaciones.fecha_fin',
                'operadores.nombre as operador',
                'equipos.id_equipo as id_equipo_camion',
                'equipos.placas as placas_camion',
                DB::raw("COALESCE(NULLIF(em.nombre, ''), emc.nombre) as proveedor"),
                'proveedores.nombre as transportista',
                'cotizaciones.origen',
                'cotizaciones.destino',
                'cotizaciones.id as cotizacion_id',
                'docum_cotizacion.id as contenedor_id',
                'docum_cotizacion.doc_ccp',
                'docum_cotizacion.doda',
                'docum_cotizacion.boleta_liberacion',
                'docum_cotizacion.doc_eir',
                'docum_cotizacion.cima',
                'docum_cotizacion.boleta_patio',
                'docum_cotizacion.evidencia_descarga',
                'docum_cotizacion.comprobante_pago_pdf',
                'docum_cotizacion.comprobante_pago_xml',
                'cotizaciones.carta_porte',
                'cotizaciones.carta_porte_xml',
                'cotizaciones.img_boleta AS boleta_vacio',
                'cotizaciones.referencia_full',
                DB::raw("'Planeada' as estatus")
            )
            ->orderBy('asignaciones.fecha_inicio', 'asc')
            ->get();

        $planeaciones = $query->map(function ($cot) {
            $checkFile = function($file, $id) {
                if (empty($file)) return null;
                $path = public_path('cotizaciones/cotizacion' . $id . '/' . $file);
                return \File::exists($path) ? $file : $file;
            };

            $docCCP = $checkFile($cot->doc_ccp, $cot->cotizacion_id);
            $doda = $checkFile($cot->doda, $cot->cotizacion_id);
            $boletaLiberacion = $checkFile($cot->boleta_liberacion, $cot->cotizacion_id);
            $cartaPorte = $checkFile($cot->carta_porte, $cot->cotizacion_id);
            $cartaPorteXml = $checkFile($cot->carta_porte_xml, $cot->cotizacion_id);
            $boletaVacio = $checkFile($cot->boleta_vacio, $cot->cotizacion_id);
            $docEir = $checkFile($cot->doc_eir, $cot->cotizacion_id);
            $evidenciaDescarga = $checkFile($cot->evidencia_descarga, $cot->cotizacion_id);
            $comprobantePagoPdf = $checkFile($cot->comprobante_pago_pdf, $cot->cotizacion_id);
            $comprobantePagoXml = $checkFile($cot->comprobante_pago_xml, $cot->cotizacion_id);
            $boletaPatio = $checkFile($cot->boleta_patio, $cot->cotizacion_id);
            $cima = $cot->cima;

            $numContenedor = $cot->contenedor;

            if (!is_null($cot->referencia_full)) {
                $secundaria = Cotizaciones::where('referencia_full', $cot->referencia_full)
                    ->where('jerarquia', 'Secundario')
                    ->with('DocCotizacion')
                    ->first();

                if ($secundaria && $secundaria->DocCotizacion) {
                    $secCCP = $checkFile($secundaria->DocCotizacion->doc_ccp, $secundaria->id);
                    $secDoda = $checkFile($secundaria->DocCotizacion->doda, $secundaria->id);
                    $secEir = $checkFile($secundaria->DocCotizacion->doc_eir, $secundaria->id);
                    $secBoletaLiberacion = $checkFile($secundaria->DocCotizacion->boleta_liberacion, $secundaria->id);
                    $secCartaPorte = $checkFile($secundaria->carta_porte, $secundaria->id);
                    $secCartaPorteXml = $checkFile($secundaria->carta_porte_xml, $secundaria->id);
                    $secBoletaVacio = $checkFile($secundaria->img_boleta, $secundaria->id);
                    $secEvidenciaDescarga = $checkFile($secundaria->DocCotizacion->evidencia_descarga, $secundaria->id);
                    $secComprobantePagoPdf = $checkFile($secundaria->DocCotizacion->comprobante_pago_pdf, $secundaria->id);
                    $secComprobantePagoXml = $checkFile($secundaria->DocCotizacion->comprobante_pago_xml, $secundaria->id);
                    $secBoletaPatio = $checkFile($secundaria->DocCotizacion->boleta_patio, $secundaria->id);

                    $docCCP = $docCCP ?: $secCCP;
                    $doda = $doda ?: $secDoda;
                    $docEir = $docEir ?: $secEir;
                    $boletaLiberacion = $boletaLiberacion ?: $secBoletaLiberacion;
                    $cartaPorte = $cartaPorte ?: $secCartaPorte;
                    $cartaPorteXml = $cartaPorteXml ?: $secCartaPorteXml;
                    $boletaVacio = $boletaVacio ?: $secBoletaVacio;
                    $evidenciaDescarga = $evidenciaDescarga ?: $secEvidenciaDescarga;
                    $comprobantePagoPdf = $comprobantePagoPdf ?: $secComprobantePagoPdf;
                    $comprobantePagoXml = $comprobantePagoXml ?: $secComprobantePagoXml;
                    $boletaPatio = $boletaPatio ?: $secBoletaPatio;

                    if (!str_contains($numContenedor, $secundaria->DocCotizacion->num_contenedor)) {
                        $numContenedor .= ' / ' . $secundaria->DocCotizacion->num_contenedor;
                    }
                }
            }

            return [
                'id' => $cot->id,
                'contenedor' => $numContenedor,
                'fecha_inicio' => $cot->fecha_inicio,
                'fecha_fin' => $cot->fecha_fin,
                'operador' => $cot->operador ?? 'Sin Asignar',
                'unidad' => $cot->id_equipo_camion ?? 'N/A',
                'placas' => $cot->placas_camion ?? 'N/A',
                'proveedor' => $cot->proveedor,
                'transportista' => $cot->transportista ?? $cot->proveedor,
                'origen' => $cot->origen,
                'destino' => $cot->destino,
                'cotizacion_id' => $cot->cotizacion_id,
                'contenedor_id' => $cot->contenedor_id,
                'estatus' => $cot->estatus,
                'doc_ccp' => $docCCP,
                'doda' => $doda,
                'boleta_liberacion' => $boletaLiberacion,
                'doc_eir' => $docEir,
                'cima' => $cima,
                'carta_porte' => $cartaPorte,
                'carta_porte_xml' => $cartaPorteXml,
                'boleta_vacio' => $boletaVacio,
                'evidencia_descarga' => $evidenciaDescarga,
                'comprobante_pago_pdf' => $comprobantePagoPdf,
                'comprobante_pago_xml' => $comprobantePagoXml,
                'boleta_patio' => $boletaPatio,
            ];
        });

        return [
            'success' => true,
            'message' => 'Planeaciones obtenidas con éxito.',
            'data' => $planeaciones,
            'status' => 200
        ];
    }

    public function getReportes($empresaId)
    {
        $totales = [
            'total_cotizaciones' => DB::table('cotizaciones')->where('id_empresa', $empresaId)->count(),
            'total_viajes_activos' => DB::table('asignaciones')->where('id_empresa', $empresaId)->count(),
            'total_contenedores' => DB::table('docum_cotizacion')->where('id_empresa', $empresaId)->count(),
            'cotizaciones_aprobadas' => DB::table('cotizaciones')
                ->where('id_empresa', $empresaId)
                ->where('estatus', 'Aprobada')
                ->count(),
            'cotizaciones_pendientes' => DB::table('cotizaciones')
                ->where('id_empresa', $empresaId)
                ->where('estatus', 'Pendiente')
                ->count(),
        ];

        return [
            'success' => true,
            'message' => 'Estadísticas y reportes de operación por empresa.',
            'data' => $totales,
            'status' => 200
        ];
    }

    public function finalizarViaje($idContenedor)
    {
        if (empty($idContenedor)) {
            return ['success' => false, 'message' => 'El ID de contenedor es requerido.', 'data' => [], 'status' => 400];
        }

        $contenedor = DocumCotizacion::find($idContenedor);
        if (!$contenedor) {
            return ['success' => false, 'message' => 'Contenedor no encontrado.', 'data' => [], 'status' => 404];
        }

        $cotizacion = Cotizaciones::find($contenedor->id_cotizacion);
        if ($cotizacion) {
            $cotizacion->estatus = 'Finalizado';
            $cotizacion->update();
        }

        return [
            'success' => true,
            'message' => 'Viaje finalizado con éxito.',
            'data' => [
                'titulo' => 'Viaje finalizado',
                'mensaje' => 'Has finalizado correctamente el viaje'
            ],
            'status' => 200
        ];
    }

    public function infoViaje($idContenedor)
    {
        $docCotizacion = DocumCotizacion::where('id', '=', $idContenedor)->first();
        if (!$docCotizacion) {
            return ['success' => false, 'message' => 'Contenedor no encontrado.', 'data' => [], 'status' => 404];
        }

        $asignaciones = Asignaciones::where('id_contenedor', '=', $idContenedor)->first();
        $cotizacion = Cotizaciones::where('id', '=', $docCotizacion->id_cotizacion)->first();

        $documentos = Cotizaciones::query()
            ->where('cotizaciones.id', $cotizacion->id)
            ->join('docum_cotizacion', 'cotizaciones.id', '=', 'docum_cotizacion.id_cotizacion')
            ->leftJoin('asignaciones', 'docum_cotizacion.id', '=', 'asignaciones.id_contenedor')
            ->leftJoin('empresas as em', 'em.id', '=', 'asignaciones.id_empresa')
            ->leftJoin('empresas as emc', 'emc.id', '=', 'cotizaciones.id_empresa')
            ->leftJoin('clients', 'cotizaciones.id_cliente', '=', 'clients.id')
            ->leftjoin('equipos', 'asignaciones.id_camion', '=', 'equipos.id')
            ->leftjoin('equipos as chasis', 'asignaciones.id_chasis', '=', 'chasis.id')
            ->leftjoin('operadores', 'operadores.id', '=', 'asignaciones.id_operador')
            ->leftJoin('proveedores', function($join) {
                $join->on('proveedores.id', '=', DB::raw('COALESCE(NULLIF(asignaciones.id_proveedor, 0), NULLIF(cotizaciones.id_proveedor, 0))'));
            })
            ->select(
                'asignaciones.id as asignacionId',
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
                'docum_cotizacion.evidencia_descarga',
                'docum_cotizacion.comprobante_pago_pdf',
                'docum_cotizacion.comprobante_pago_xml',
                'docum_cotizacion.boleta_patio',
                'asignaciones.id_proveedor',
                'asignaciones.fecha_inicio',
                'asignaciones.fecha_fin',
                'equipos.placas as placas_camion',
                'equipos.id_equipo as id_equipo_camion',
                'equipos.marca as marca_camion',
                'equipos.imei as imei_camion',
                'chasis.id_equipo as id_equipo_chasis',
                'chasis.imei as imei_chasis',
                'asignaciones.tipo_contrato',
                DB::raw("COALESCE(NULLIF(em.nombre, ''), emc.nombre) as Empresa"),
                'operadores.nombre as operador',
                'proveedores.nombre as transportista_nombre',
                'cotizaciones.cp_contacto_entrega',
                DB::raw('COALESCE(operadores.telefono, proveedores.telefono) as beneficiario_telefono')
            )
            ->get();

        $misDocumentos = $documentos->map(function ($cot) {
            $numContenedor = $cot->num_contenedor;

            $checkFile = function($file, $id) {
                if (empty($file)) return null;
                $path = public_path('cotizaciones/cotizacion' . $id . '/' . $file);
                return \File::exists($path) ? $file : null;
            };

            $docCCP = $checkFile($cot->doc_ccp, $cot->id);
            $doda = $checkFile($cot->doda, $cot->id);
            $boletaLiberacion = $checkFile($cot->boleta_liberacion, $cot->id);
            $cartaPorte = $checkFile($cot->carta_porte, $cot->id);
            $cartaPorteXml = $checkFile($cot->carta_porte_xml, $cot->id);
            $boletaVacio = $checkFile($cot->boleta_vacio, $cot->id);
            $docEir = $checkFile($cot->doc_eir, $cot->id);
            $evidenciaDescarga = $checkFile($cot->evidencia_descarga, $cot->id);
            $comprobantePagoPdf = $checkFile($cot->comprobante_pago_pdf, $cot->id);
            $comprobantePagoXml = $checkFile($cot->comprobante_pago_xml, $cot->id);
            $boletaPatio = $checkFile($cot->boleta_patio, $cot->id);
            $tipo = "--";

            if (!is_null($cot->referencia_full)) {
                $secundaria = Cotizaciones::where('referencia_full', $cot->referencia_full)
                    ->where('jerarquia', 'Secundario')
                    ->with('DocCotizacion.Asignaciones')
                    ->first();

                if ($secundaria && $secundaria->DocCotizacion) {
                    $secCCP = $checkFile($secundaria->DocCotizacion->doc_ccp, $secundaria->id);
                    $secDoda = $checkFile($secundaria->DocCotizacion->doda, $secundaria->id);
                    $secEir = $checkFile($secundaria->DocCotizacion->doc_eir, $secundaria->id);
                    $secBoletaLiberacion = $checkFile($secundaria->DocCotizacion->boleta_liberacion, $secundaria->id);
                    $secCartaPorte = $checkFile($secundaria->carta_porte, $secundaria->id);
                    $secCartaPorteXml = $checkFile($secundaria->carta_porte_xml, $secundaria->id);
                    $secBoletaVacio = $checkFile($secundaria->img_boleta, $secundaria->id);
                    $secEvidenciaDescarga = $checkFile($secundaria->DocCotizacion->evidencia_descarga, $secundaria->id);
                    $secComprobantePagoPdf = $checkFile($secundaria->DocCotizacion->comprobante_pago_pdf, $secundaria->id);
                    $secComprobantePagoXml = $checkFile($secundaria->DocCotizacion->comprobante_pago_xml, $secundaria->id);
                    $secBoletaPatio = $checkFile($secundaria->DocCotizacion->boleta_patio, $secundaria->id);

                    $docCCP = ($docCCP && $secCCP) ? $docCCP : ($docCCP ?: $secCCP);
                    $doda = ($doda && $secDoda) ? $doda : ($doda ?: $secDoda);
                    $docEir = ($docEir !== null && $secEir !== null) ? $docEir : ($docEir ?: $secEir);
                    $boletaLiberacion = ($boletaLiberacion && $secBoletaLiberacion) ? $boletaLiberacion : ($boletaLiberacion ?: $secBoletaLiberacion);
                    $cartaPorte = ($cartaPorte && $secCartaPorte) ? $cartaPorte : ($cartaPorte ?: $secCartaPorte);
                    $cartaPorteXml = ($cartaPorteXml && $secCartaPorteXml) ? $cartaPorteXml : ($cartaPorteXml ?: $secCartaPorteXml);
                    $boletaVacio = ($boletaVacio && $secBoletaVacio) ? $boletaVacio : ($boletaVacio ?: $secBoletaVacio);
                    $evidenciaDescarga = ($evidenciaDescarga && $secEvidenciaDescarga) ? $evidenciaDescarga : ($evidenciaDescarga ?: $secEvidenciaDescarga);
                    $comprobantePagoPdf = ($comprobantePagoPdf && $secComprobantePagoPdf) ? $comprobantePagoPdf : ($comprobantePagoPdf ?: $secComprobantePagoPdf);
                    $comprobantePagoXml = ($comprobantePagoXml && $secComprobantePagoXml) ? $comprobantePagoXml : ($comprobantePagoXml ?: $secComprobantePagoXml);
                    $boletaPatio = ($boletaPatio && $secBoletaPatio) ? $boletaPatio : ($boletaPatio ?: $secBoletaPatio);

                    $numContenedor .= ' / ' . $secundaria->DocCotizacion->num_contenedor;
                }
                $tipo = "Full";
            }

            return [
                "id" => $cot->id,
                "cliente" => $cot->cliente,
                "num_contenedor" => $numContenedor,
                "doc_ccp" => $docCCP,
                "boleta_liberacion" => $boletaLiberacion,
                "doda" => $doda,
                "cima" => $cot->cima,
                "carta_porte" => $cartaPorte,
                "carta_porte_xml" => $cartaPorteXml,
                "boleta_vacio" => $boletaVacio,
                "doc_eir" => $docEir,
                "evidencia_descarga" => $evidenciaDescarga,
                "comprobante_pago_pdf" => $comprobantePagoPdf,
                "comprobante_pago_xml" => $comprobantePagoXml,
                "boleta_patio" => $boletaPatio,
                "id_proveedor" => $cot->id_proveedor,
                "fecha_inicio" => $cot->fecha_inicio,
                "fecha_fin" => $cot->fecha_fin,
                "tipo" => $tipo
            ];
        });

        $documentosFirst = $documentos->first();
        $firstChecked = $misDocumentos->first();

        if ($documentosFirst && $firstChecked) {
            $documentosFirst->doc_ccp = $firstChecked['doc_ccp'];
            $documentosFirst->doda = $firstChecked['doda'];
            $documentosFirst->boleta_liberacion = $firstChecked['boleta_liberacion'];
            $documentosFirst->carta_porte = $firstChecked['carta_porte'];
            $documentosFirst->carta_porte_xml = $firstChecked['carta_porte_xml'];
            $documentosFirst->boleta_vacio = $firstChecked['boleta_vacio'];
            $documentosFirst->doc_eir = $firstChecked['doc_eir'];
            $documentosFirst->evidencia_descarga = $firstChecked['evidencia_descarga'];
            $documentosFirst->comprobante_pago_pdf = $firstChecked['comprobante_pago_pdf'];
            $documentosFirst->comprobante_pago_xml = $firstChecked['comprobante_pago_xml'];
            $documentosFirst->boleta_patio = $firstChecked['boleta_patio'];
        }

        // Construct the WhatsApp text for resending:
        $contenedorStr = $firstChecked['num_contenedor'] ?? '';
        $camion = $asignaciones ? \App\Models\Equipo::find($asignaciones->id_camion) : null;
        $unidadEco = $camion ? $camion->id_equipo : '';
        $origen = $cotizacion->origen ?? '';
        $direccion = $cotizacion->direccion_entrega ?? '';
        $lat = $cotizacion->latitud ?? '';
        $lng = $cotizacion->longitud ?? '';
        $contacto = $cotizacion->cp_contacto_entrega ?? '';
        $fechaEntregaRaw = $cotizacion->cp_fecha_tentativa_entrega ?: $cotizacion->fecha_entrega;
        $fechaEntrega = $fechaEntregaRaw ? \Carbon\Carbon::parse($fechaEntregaRaw)->format('d/m/Y') : '';
        $horaLlegada = $cotizacion->cp_hora_tentativa_entrega ?? '';
        $comentarios = $cotizacion->cp_comentarios ?? '';
        $mapLink = ($lat && $lng) ? "https://maps.google.com/?q={$lat},{$lng}" : '';

        if ($asignaciones && !empty($asignaciones->mensaje_compartido)) {
            $waText = $asignaciones->mensaje_compartido;
        } else {
            $hora = \Carbon\Carbon::now()->hour;
            if ($hora >= 6 && $hora < 12) {
                $saludo = "Buenos días";
            } elseif ($hora >= 12 && $hora < 19) {
                $saludo = "Buenas tardes";
            } else {
                $saludo = "Buenas noches";
            }
            $nombreOp = ($asignaciones && $asignaciones->Operador) ? $asignaciones->Operador->nombre : '';
            $clienteObj = $cotizacion->Cliente;
            $capturaFcpp = $clienteObj ? (bool) $clienteObj->captura_fcpp : false;

            if ($capturaFcpp) {
                $waText = "{$saludo} " . ($nombreOp ? trim($nombreOp) : "Operador") . ",\n\n";
                $waText .= "Comparto los datos de salida del día de hoy:\n\n";
                $waText .= "{$contenedorStr}" . ($unidadEco ? "-{$unidadEco}" : "") . "\n";
                $waText .= "Puerto / Lugar de salida:\n" . ($origen ?: "") . "\n";
                $waText .= "Domicilio de entrega: " . ($direccion ?: "") . "\n";
                $waText .= "Mapa: " . ($mapLink ?: "") . "\n";
                $waText .= "Contacto: " . ($contacto ?: "") . "\n";
                $waText .= "Fecha de entrega:\n" . ($fechaEntrega ?: "") . "\n";
                $waText .= "Hora de llegada a bodega:\n" . ($horaLlegada ?: "") . "\n";
                $waText .= "Hora de salida: \n";
                $waText .= "Comentarios:\n" . ($comentarios ?: "");
            } else {
                $waText = "{$saludo} " . ($nombreOp ? trim($nombreOp) : "Operador") . ",\n\n";
                $waText .= "Comparto los datos de salida del día de hoy:\n\n";
                $waText .= "{$contenedorStr}" . ($unidadEco ? "-{$unidadEco}" : "") . "\n";
                $waText .= "Puerto / Lugar de salida:\n" . ($origen ?: "") . "\n";
                $waText .= "Domicilio de entrega: " . ($direccion ?: "") . "\n";
                $waText .= "Mapa: " . ($mapLink ?: "") . "\n";
                $waText .= "Contacto: \n" . ($contacto ?: "") . "\n";
                $waText .= "Fecha de entrega:\n" . ($fechaEntrega ?: "") . "\n";
                $waText .= "Hora de llegada a bodega:\n\n" . ($horaLlegada ?: "") . "\n";
                $waText .= "Hora de salida: \n";
                $waText .= "Comentarios:\n" . ($comentarios ?: "") . "\n";
            }
        }

        return [
            'success' => true,
            'message' => 'Información del viaje obtenida con éxito.',
            'data' => [
                "nombre" => $asignaciones?->Operador?->nombre ?? $documentosFirst?->transportista_nombre ?? '',
                "tipo" => "Viaje " . ($documentosFirst?->tipo_contrato ?? ''),
                "cotizacion" => $cotizacion,
                "cliente" => $cotizacion->Cliente,
                "subcliente" => $cotizacion->Subcliente,
                "documentos" => $documentosFirst,
                "documents" => $firstChecked,
                "documentos_configurados" => $this->getDocumentosConfiguradosParaContenedor($docCotizacion, $cotizacion),
                "wa_text" => $waText
            ],
            'status' => 200
        ];
    }

    public function getDocumentosConfiguradosParaContenedor($docCotizacion, $cotizacion)
    {
        $idCotizacion = $cotizacion->id;
        $allowedFields = null;
        try {
            $config = DB::table('global_configs')->where('key', 'documentos_operador')->first();
            if ($config && !empty($config->value)) {
                $decoded = json_decode($config->value, true);
                if (is_array($decoded)) {
                    $allowedFields = array_map(function($val) {
                        return strtolower(trim($val));
                    }, $decoded);
                }
            }
        } catch (\Exception $e) {
            Log::warning("No se pudo consultar global_configs o decodificar su valor: " . $e->getMessage());
        }

        $fields = [
            'doc_ccp' => 'Formato CCP',
            'boleta_liberacion' => 'Boleta de Liberación',
            'doda' => 'DODA',
            'carta_porte' => 'Carta Porte (PDF)',
            'carta_porte_xml' => 'Carta Porte (XML)',
            'boleta_vacio' => 'Prealta - Boleta de Vacío',
            'doc_eir' => 'EIR - Comprobante de Vacío',
            'evidencia_descarga' => 'Evidencia de Descarga',
            'comprobante_pago_pdf' => 'Complemento de Pago (PDF)',
            'comprobante_pago_xml' => 'Complemento de Pago (XML)',
            'boleta_patio' => 'Boleta de Patio',
            'cima' => 'Documento CIMA',
        ];

        $documentos = [];

        foreach ($fields as $field => $label) {
            if ($allowedFields !== null) {
                $fieldLower = strtolower($field);
                $labelLower = strtolower($label);
                $isAllowed = in_array($fieldLower, $allowedFields) || in_array($labelLower, $allowedFields);
                if (!$isAllowed) {
                    continue;
                }
            }

            $fileName = null;
            if (in_array($field, ['carta_porte', 'carta_porte_xml'])) {
                if ($cotizacion && !empty($cotizacion->$field)) {
                    $fileName = $cotizacion->$field;
                }
            } elseif ($field === 'boleta_vacio') {
                if (!empty($docCotizacion->boleta_vacio)) {
                    $fileName = $docCotizacion->boleta_vacio;
                } elseif ($cotizacion && !empty($cotizacion->img_boleta)) {
                    $fileName = $cotizacion->img_boleta;
                }
            } else {
                if (!empty($docCotizacion->$field)) {
                    $fileName = $docCotizacion->$field;
                }
            }

            $hasFile = false;
            $url = null;
            if ($fileName) {
                $path = public_path('cotizaciones/cotizacion' . $idCotizacion . '/' . $fileName);
                if (\File::exists($path)) {
                    $hasFile = true;
                    $url = asset('cotizaciones/cotizacion' . $idCotizacion . '/' . $fileName);
                }
            }

            $documentos[] = [
                'clave' => $field,
                'nombre' => $label,
                'filename' => $fileName,
                'disponible' => $hasFile,
                'url' => $url
            ];
        }

        return $documentos;
    }

    public function guardarCoordenadas(array $data)
    {
        $idAsignacion = $data['id_asignacion'];
        $asignacion = Asignaciones::find($idAsignacion);

        if (!$asignacion) {
            return ['success' => false, 'message' => 'Asignación no encontrada.', 'data' => [], 'status' => 404];
        }

        // Validación de cordura para costo de combustible (prevenir omisión de punto decimal)
        if (isset($data['costo']) && !empty($data['costo'])) {
            $costoNum = floatval($data['costo']);
            $litrosNum = isset($data['litros']) ? floatval($data['litros']) : 0;

            if ($costoNum > 100000) {
                return [
                    'success' => false,
                    'message' => 'El costo de diésel ($' . number_format($costoNum, 2) . ') excede el límite permitido. Verifique si omitió el punto decimal.',
                    'data'    => [],
                    'status'  => 422
                ];
            }

            if ($litrosNum > 0 && ($costoNum / $litrosNum) > 60) {
                return [
                    'success' => false,
                    'message' => 'El precio por litro de diésel ($' . number_format($costoNum / $litrosNum, 2) . '/L) excede el rango válido. Verifique el importe.',
                    'data'    => [],
                    'status'  => 422
                ];
            }
        }

        if (isset($data['costo_urea']) && !empty($data['costo_urea'])) {
            $costoUreaNum = floatval($data['costo_urea']);
            if ($costoUreaNum > 50000) {
                return [
                    'success' => false,
                    'message' => 'El costo de urea ($' . number_format($costoUreaNum, 2) . ') excede el límite permitido. Verifique si omitió el punto decimal.',
                    'data'    => [],
                    'status'  => 422
                ];
            }
        }

        if (isset($data['latitud']) && isset($data['longitud'])) {
            coordenadashistorial::create([
                'latitud' => $data['latitud'],
                'longitud' => $data['longitud'],
                'registrado_en' => Carbon::now(),
                'ubicacionable_id' => $asignacion->id_camion,
                'ubicacionable_type' => 'App\Models\Equipo',
                'tipo' => 'OperadorMovil'
            ]);
        }

        // Verificar si ya existe un gasto de diésel o urea pagado o parcialmente pagado en esta asignación
        $dieselPagadoExistente = $this->verificarGastoPagado($idAsignacion, 'Diesel');
        $ureaPagadaExistente = $this->verificarGastoPagado($idAsignacion, 'Urea');

        $savedFilePaths = [];
        $path = public_path('/uploads/diesel/' . $idAsignacion);
        try {
            if (!file_exists($path)) {
                @mkdir($path, 0777, true);
            }
        } catch (\Throwable $e) {
            Log::warning("No se pudo crear carpeta {$path}: " . $e->getMessage());
        }

        if (isset($data['ticket_foto_base64']) && !empty($data['ticket_foto_base64'])) {
            $rawFotos = $data['ticket_foto_base64'];
            if (is_string($rawFotos)) {
                $decoded = json_decode($rawFotos, true);
                if (is_array($decoded)) {
                    $rawFotos = $decoded;
                } else {
                    $rawFotos = [$rawFotos];
                }
            }
            if (is_array($rawFotos)) {
                $rawFotos = array_slice($rawFotos, 0, 3);
                foreach ($rawFotos as $index => $base64Str) {
                    if (empty($base64Str)) continue;
                    try {
                        $cleanDieselBase64 = $base64Str;
                        if (preg_match('/^data:image\/(\w+);base64,/', $cleanDieselBase64, $type)) {
                            $cleanDieselBase64 = substr($cleanDieselBase64, strpos($cleanDieselBase64, ',') + 1);
                        }
                        $fileSuffix = uniqid() . '_diesel_ticket_' . ($index + 1) . '.jpg';
                        if (file_exists($path) || @mkdir($path, 0777, true)) {
                            file_put_contents($path . '/' . $fileSuffix, base64_decode($cleanDieselBase64));
                            $savedFilePaths[] = 'uploads/diesel/' . $idAsignacion . '/' . $fileSuffix;
                        }
                    } catch (\Throwable $e) {
                        Log::error("Error guardando foto diesel: " . $e->getMessage());
                    }
                }
            }
        }
        $fileName = !empty($savedFilePaths) ? json_encode($savedFilePaths) : null;

        if ($fileName) {
            if (!$dieselPagadoExistente) {
                $doc = DocumCotizacion::find($asignacion->id_contenedor);
                $idCotizacion = $doc ? $doc->id_cotizacion : null;

                $gastoOperador = GastosOperadores::create([
                    'id_asignacion' => $idAsignacion,
                    'id_operador' => $asignacion->id_operador,
                    'id_cotizacion' => $idCotizacion,
                    'cantidad' => $data['costo'] ?? 0.0,
                    'tipo' => 'Diesel',
                    'estatus' => 'pendiente',
                    'comprobante' => $fileName,
                    'fecha_pago' => Carbon::now()
                ]);

                try {
                    app(\App\Services\GastosService::class)->registrarDesdeGastoOperador($gastoOperador);
                } catch (\Exception $e) {
                    Log::error("Error registrando gasto de diesel en gastos: " . $e->getMessage());
                }
            } else {
                Log::info("El diésel para la asignación ID {$idAsignacion} ya se encuentra pagado. Se omitió la sobrescritura del gasto.");
            }
        }

        $savedUreaFilePaths = [];
        if (isset($data['ticket_foto_urea_base64']) && !empty($data['ticket_foto_urea_base64'])) {
            $rawUreaFotos = $data['ticket_foto_urea_base64'];
            if (is_string($rawUreaFotos)) {
                $decoded = json_decode($rawUreaFotos, true);
                if (is_array($decoded)) {
                    $rawUreaFotos = $decoded;
                } else {
                    $rawUreaFotos = [$rawUreaFotos];
                }
            }
            if (is_array($rawUreaFotos)) {
                $rawUreaFotos = array_slice($rawUreaFotos, 0, 3);
                foreach ($rawUreaFotos as $index => $base64Str) {
                    if (empty($base64Str)) continue;
                    try {
                        $cleanUreaBase64 = $base64Str;
                        if (preg_match('/^data:image\/(\w+);base64,/', $cleanUreaBase64, $type)) {
                            $cleanUreaBase64 = substr($cleanUreaBase64, strpos($cleanUreaBase64, ',') + 1);
                        }
                        $ureaFileSuffix = uniqid() . '_urea_ticket_' . ($index + 1) . '.jpg';
                        if (file_exists($path) || @mkdir($path, 0777, true)) {
                            file_put_contents($path . '/' . $ureaFileSuffix, base64_decode($cleanUreaBase64));
                            $savedUreaFilePaths[] = 'uploads/diesel/' . $idAsignacion . '/' . $ureaFileSuffix;
                        }
                    } catch (\Throwable $e) {
                        Log::error("Error guardando foto urea: " . $e->getMessage());
                    }
                }
            }
        }
        $ureaFileName = !empty($savedUreaFilePaths) ? json_encode($savedUreaFilePaths) : null;

        if (isset($data['costo_urea']) && floatval($data['costo_urea']) > 0) {
            if (!$ureaPagadaExistente) {
                $this->registrarGastoUreaDesdeApp(intval($idAsignacion), floatval($data['costo_urea']));
            } else {
                Log::info("La urea para la asignación ID {$idAsignacion} ya se encuentra pagada. Se omitió la sobrescritura del gasto.");
            }
        }

        $flowRecord = BitacoraViajeOperador::firstOrCreate([
            'id_asignacion' => $idAsignacion
        ]);

        $updateFields = [
            'id_operador' => $asignacion->id_operador,
            'latitud' => $data['latitud'] ?? null,
            'longitud' => $data['longitud'] ?? null,
            'litros' => $data['litros'] ?? null,
            'costo' => $data['costo'] ?? null,
            'odometro' => $data['odometro'] ?? null,
            'comprobante' => $fileName ? $fileName : $flowRecord->comprobante,
            'litros_urea' => $data['litros_urea'] ?? null,
            'costo_urea' => $data['costo_urea'] ?? null,
            'comprobante_urea' => $ureaFileName ? $ureaFileName : $flowRecord->comprobante_urea,
        ];

        if (isset($data['litros']) || isset($data['costo']) || $fileName) {
            $updateFields['fecha_carga_diesel'] = Carbon::now();
        }

        if (isset($data['litros_urea']) || isset($data['costo_urea']) || $ureaFileName) {
            $updateFields['fecha_carga_urea'] = Carbon::now();
        }

        $flowRecord->update($updateFields);

        try {
            $this->actualizarKmRecorridosPorCoordenadas($asignacion);
        } catch (\Exception $e) {
            Log::error("Error actualizando kilometraje por coordenadas: " . $e->getMessage());
        }

        if (isset($data['odometro']) && floatval($data['odometro']) > 0) {
            $this->actualizarKmRecorridosPorOdometro($asignacion, floatval($data['odometro']));
        }

        // Actualizar cotización si no están pagados
        $doc = DocumCotizacion::find($asignacion->id_contenedor);
        $idCotizacion = $doc ? $doc->id_cotizacion : null;
        $cotizacion = Cotizaciones::find($idCotizacion);

        if ($cotizacion) {
            if (!$dieselPagadoExistente && isset($data['litros'])) {
                $litrosHeredados = app(\App\Services\PlaneacionService::class)
                    ->obtenerLitrosPrecargasHeredadasAsignacion($idAsignacion, $cotizacion->id);
                $cotizacion->litros_diesel = round(floatval($data['litros']) + $litrosHeredados, 3);
            }
            if (!$ureaPagadaExistente && isset($data['litros_urea'])) {
                $cotizacion->litros_urea = $data['litros_urea'];
            }
            $cotizacion->update();
        }

        // Si el equipo carga diésel al final y el viaje ya se había marcado como concluido en bitácora, finalizar la asignación
        $camion = $asignacion->Camion ?? ($asignacion->id_camion ? Equipo::find($asignacion->id_camion) : null);
        if ($camion && $camion->carga_diesel_al_final) {
            $viajeFinalizadoEnBitacora = ($flowRecord->viaje_finalizado !== null && $flowRecord->viaje_finalizado !== '' && $flowRecord->viaje_finalizado !== '0000-00-00 00:00:00')
                || !empty(self::parsePhotoUrls($flowRecord->fotos_fin));

            if ($viajeFinalizadoEnBitacora) {
                $asignacion->estatus_viaje = 'Finalizado';
                $asignacion->save();
            }
        }

        return ['success' => true, 'message' => 'Coordenadas y registro de diésel guardados con éxito.', 'data' => [], 'status' => 200];
    }

    public function iniciarViaje(array $data)
    {
        $idAsignacion = $data['id_asignacion'];
        $asignacion = Asignaciones::find($idAsignacion);

        if (!$asignacion) {
            return ['success' => false, 'message' => 'Asignación no encontrada.', 'data' => [], 'status' => 404];
        }

        if (isset($data['latitud']) && isset($data['longitud'])) {
            coordenadashistorial::create([
                'latitud' => $data['latitud'],
                'longitud' => $data['longitud'],
                'registrado_en' => Carbon::now(),
                'ubicacionable_id' => $asignacion->id_camion,
                'ubicacionable_type' => 'App\Models\Equipo',
                'tipo' => 'OperadorMovil'
            ]);
        }

        $savedFilePaths = [];
        $rawFotos = $data['fotos_base64'] ?? [];
        if (is_string($rawFotos)) {
            $decoded = json_decode($rawFotos, true);
            if (is_array($decoded)) {
                $rawFotos = $decoded;
            } else {
                $rawFotos = [$rawFotos];
            }
        }

        if (is_array($rawFotos) && !empty($rawFotos)) {
            $path = public_path('/uploads/carga_contenedor/' . $idAsignacion);
            try {
                if (!file_exists($path)) {
                    @mkdir($path, 0777, true);
                }
            } catch (\Throwable $e) {
                Log::warning("No se pudo crear carpeta {$path}: " . $e->getMessage());
            }

            foreach ($rawFotos as $index => $base64Str) {
                if (empty($base64Str)) continue;
                try {
                    $cleanBase64 = $base64Str;
                    if (preg_match('/^data:image\/(\w+);base64,/', $cleanBase64, $type)) {
                        $cleanBase64 = substr($cleanBase64, strpos($cleanBase64, ',') + 1);
                    }
                    $fileName = uniqid() . '_carga_' . ($index + 1) . '.jpg';
                    if (file_exists($path) || @mkdir($path, 0777, true)) {
                        file_put_contents($path . '/' . $fileName, base64_decode($cleanBase64));
                        $relativeUrl = 'uploads/carga_contenedor/' . $idAsignacion . '/' . $fileName;
                        $savedFilePaths[] = $relativeUrl;
                    }
                } catch (\Throwable $e) {
                    Log::error("Error guardando foto carga: " . $e->getMessage());
                }
            }
        }

        $doc = DocumCotizacion::find($asignacion->id_contenedor);
        $idCotizacion = $doc ? $doc->id_cotizacion : null;

        $coordenada = Coordenadas::firstOrCreate([
            'id_asignacion' => $idAsignacion,
            'id_cotizacion' => $idCotizacion
        ]);
        $coordenada->update([
            'cargado_contenedor' => 'Cargado - Inicio Viaje',
            'cargado_contenedor_datatime' => Carbon::now()
        ]);

        $flowRecord = BitacoraViajeOperador::firstOrCreate([
            'id_asignacion' => $idAsignacion
        ]);
        $flowRecord->update([
            'id_operador' => $asignacion->id_operador,
            'viaje_iniciado' => Carbon::now(),
            'fotos_carga' => json_encode($savedFilePaths),
            'latitud_carga' => $data['latitud'] ?? null,
            'longitud_carga' => $data['longitud'] ?? null,
        ]);

        return ['success' => true, 'message' => 'Viaje iniciado y fotos guardadas correctamente.', 'data' => [], 'status' => 200];
    }

    public function aperturaContenedor(array $data)
    {
        $idAsignacion = $data['id_asignacion'];
        $asignacion = Asignaciones::find($idAsignacion);

        if (!$asignacion) {
            return ['success' => false, 'message' => 'Asignación no encontrada.', 'data' => [], 'status' => 404];
        }

        if (isset($data['latitud']) && isset($data['longitud'])) {
            coordenadashistorial::create([
                'latitud' => $data['latitud'],
                'longitud' => $data['longitud'],
                'registrado_en' => Carbon::now(),
                'ubicacionable_id' => $asignacion->id_camion,
                'ubicacionable_type' => 'App\Models\Equipo',
                'tipo' => 'OperadorMovil'
            ]);
        }

        $savedFilePaths = [];
        $rawFotos = $data['fotos_base64'] ?? [];
        if (is_string($rawFotos)) {
            $decoded = json_decode($rawFotos, true);
            if (is_array($decoded)) {
                $rawFotos = $decoded;
            } else {
                $rawFotos = [$rawFotos];
            }
        }

        if (is_array($rawFotos) && !empty($rawFotos)) {
            $path = public_path('/uploads/apertura_contenedor/' . $idAsignacion);
            try {
                if (!file_exists($path)) {
                    @mkdir($path, 0777, true);
                }
            } catch (\Throwable $e) {
                Log::warning("No se pudo crear carpeta {$path}: " . $e->getMessage());
            }

            foreach ($rawFotos as $index => $base64Str) {
                if (empty($base64Str)) continue;
                try {
                    $cleanBase64 = $base64Str;
                    if (preg_match('/^data:image\/(\w+);base64,/', $cleanBase64, $type)) {
                        $cleanBase64 = substr($cleanBase64, strpos($cleanBase64, ',') + 1);
                    }
                    $fileName = uniqid() . '_apertura_' . ($index + 1) . '.jpg';
                    if (file_exists($path) || @mkdir($path, 0777, true)) {
                        file_put_contents($path . '/' . $fileName, base64_decode($cleanBase64));
                        $relativeUrl = 'uploads/apertura_contenedor/' . $idAsignacion . '/' . $fileName;
                        $savedFilePaths[] = $relativeUrl;
                    }
                } catch (\Throwable $e) {
                    Log::error("Error guardando foto apertura: " . $e->getMessage());
                }
            }
        }

        $flowRecord = BitacoraViajeOperador::firstOrCreate([
            'id_asignacion' => $idAsignacion
        ]);
        $flowRecord->update([
            'id_operador' => $asignacion->id_operador,
            'apertura_contenedor' => Carbon::now(),
            'fotos_apertura' => json_encode($savedFilePaths),
            'latitud_apertura' => $data['latitud'] ?? null,
            'longitud_apertura' => $data['longitud'] ?? null,
        ]);

        return ['success' => true, 'message' => 'Apertura de contenedor registrada correctamente.', 'data' => [], 'status' => 200];
    }

    public function finalizarViajeOperador(array $data)
    {
        $idAsignacion = $data['id_asignacion'];
        $asignacion = Asignaciones::find($idAsignacion);

        if (!$asignacion) {
            return ['success' => false, 'message' => 'Asignación no encontrada.', 'data' => [], 'status' => 404];
        }

        if (isset($data['latitud']) && isset($data['longitud'])) {
            coordenadashistorial::create([
                'latitud' => $data['latitud'],
                'longitud' => $data['longitud'],
                'registrado_en' => Carbon::now(),
                'ubicacionable_id' => $asignacion->id_camion,
                'ubicacionable_type' => 'App\Models\Equipo',
                'tipo' => 'OperadorMovil'
            ]);
        }

        $savedFilePaths = [];
        $rawFotos = $data['fotos_base64'] ?? [];
        if (is_string($rawFotos)) {
            $decoded = json_decode($rawFotos, true);
            if (is_array($decoded)) {
                $rawFotos = $decoded;
            } else {
                $rawFotos = !empty($rawFotos) ? [$rawFotos] : [];
            }
        }

        $validFotosFin = is_array($rawFotos) ? array_filter($rawFotos, fn($f) => !empty($f)) : [];
        if (empty($validFotosFin)) {
            return [
                'success' => false,
                'message' => 'Debes adjuntar al menos una fotografía de evidencia para concluir el viaje.',
                'data' => [],
                'status' => 400
            ];
        }

        if (is_array($rawFotos) && !empty($rawFotos)) {
            $path = public_path('/uploads/entrega_contenedor/' . $idAsignacion);
            try {
                if (!file_exists($path)) {
                    @mkdir($path, 0777, true);
                }
            } catch (\Throwable $e) {
                Log::warning("No se pudo crear carpeta {$path}: " . $e->getMessage());
            }

            foreach ($rawFotos as $index => $base64Str) {
                if (empty($base64Str)) continue;
                try {
                    $cleanBase64 = $base64Str;
                    if (preg_match('/^data:image\/(\w+);base64,/', $cleanBase64, $type)) {
                        $cleanBase64 = substr($cleanBase64, strpos($cleanBase64, ',') + 1);
                    }
                    $fileName = uniqid() . '_entrega_' . ($index + 1) . '.jpg';
                    if (file_exists($path) || @mkdir($path, 0777, true)) {
                        file_put_contents($path . '/' . $fileName, base64_decode($cleanBase64));
                        $relativeUrl = 'uploads/entrega_contenedor/' . $idAsignacion . '/' . $fileName;
                        $savedFilePaths[] = $relativeUrl;
                    }
                } catch (\Throwable $e) {
                    Log::error("Error guardando foto entrega: " . $e->getMessage());
                }
            }
        }

        $flowRecord = BitacoraViajeOperador::firstOrCreate([
            'id_asignacion' => $idAsignacion
        ]);
        $flowRecord->update([
            'id_operador' => $asignacion->id_operador,
            'viaje_finalizado' => Carbon::now(),
            'fotos_fin' => json_encode($savedFilePaths),
            'latitud_fin' => $data['latitud'] ?? null,
            'longitud_fin' => $data['longitud'] ?? null,
        ]);

        $camion = $asignacion->Camion ?? ($asignacion->id_camion ? Equipo::find($asignacion->id_camion) : null);
        $cargaDieselAlFinal = $camion ? (bool)$camion->carga_diesel_al_final : false;

        if ($cargaDieselAlFinal) {
            $dieselRegistrado = (
                ($flowRecord->fecha_carga_diesel !== null && $flowRecord->fecha_carga_diesel !== '' && $flowRecord->fecha_carga_diesel !== '0000-00-00 00:00:00') ||
                (!empty($flowRecord->comprobante) && $flowRecord->comprobante !== '[]' && $flowRecord->comprobante !== '""' && $flowRecord->comprobante !== 'null') ||
                ((float) $flowRecord->litros > 0) ||
                ((float) $flowRecord->costo > 0)
            );

            if ($dieselRegistrado) {
                $asignacion->estatus_viaje = 'Finalizado';
                $asignacion->save();
            }
        } else {
            $asignacion->estatus_viaje = 'Finalizado';
            $asignacion->save();
        }

        return ['success' => true, 'message' => 'Viaje finalizado correctamente.', 'data' => [], 'status' => 200];
    }

    public function obtenerEstatusFlujo($idAsignacion)
    {
        if (!$idAsignacion) {
            return ['success' => false, 'message' => 'Falta id_asignacion', 'data' => [], 'status' => 400];
        }

        $flowRecord = BitacoraViajeOperador::where('id_asignacion', $idAsignacion)->first();

        $dieselRegistrado = $flowRecord && (
            ($flowRecord->fecha_carga_diesel !== null && $flowRecord->fecha_carga_diesel !== '' && $flowRecord->fecha_carga_diesel !== '0000-00-00 00:00:00') ||
            (!empty($flowRecord->comprobante) && $flowRecord->comprobante !== '[]' && $flowRecord->comprobante !== '""' && $flowRecord->comprobante !== 'null') ||
            ((float) $flowRecord->litros > 0) ||
            ((float) $flowRecord->costo > 0)
        );

        $fotos = self::parsePhotoUrls($flowRecord ? $flowRecord->fotos_carga : null);
        $fotosApertura = self::parsePhotoUrls($flowRecord ? $flowRecord->fotos_apertura : null);
        $fotosFin = self::parsePhotoUrls($flowRecord ? $flowRecord->fotos_fin : null);

        $viajeIniciado = $flowRecord && (
            ($flowRecord->viaje_iniciado !== null && $flowRecord->viaje_iniciado !== '' && $flowRecord->viaje_iniciado !== '0000-00-00 00:00:00') ||
            !empty($fotos)
        );

        $aperturaRegistrada = ($flowRecord && ($flowRecord->apertura_contenedor !== null || !empty($fotosApertura)));
        $viajeFinalizado = ($flowRecord && ($flowRecord->viaje_finalizado !== null || !empty($fotosFin)));

        $documentos = [];
        $asignacion = Asignaciones::with('Contenedor')->find($idAsignacion);
        if ($asignacion && $asignacion->Contenedor) {
            $contenedor = $asignacion->Contenedor;
            $idCotizacion = $contenedor->id_cotizacion;

            // Consultar la configuración global de documentos permitidos para el operador
            $allowedFields = null;
            try {
                $config = DB::table('global_configs')->where('key', 'documentos_operador')->first();
                if ($config && !empty($config->value)) {
                    $decoded = json_decode($config->value, true);
                    if (is_array($decoded)) {
                        $allowedFields = array_map(function($val) {
                            return strtolower(trim($val));
                        }, $decoded);
                    }
                }
            } catch (\Exception $e) {
                Log::warning("No se pudo consultar global_configs o decodificar su valor: " . $e->getMessage());
            }

            $cotizacion = DB::table('cotizaciones')->where('id', $idCotizacion)->first();

            $fields = [
                'doc_ccp' => 'Formato CCP',
                'boleta_liberacion' => 'Boleta de Liberación',
                'doda' => 'DODA',
                'carta_porte' => 'Carta Porte (PDF)',
                'carta_porte_xml' => 'Carta Porte (XML)',
                'boleta_vacio' => 'Prealta - Boleta de Vacío',
                'doc_eir' => 'EIR - Comprobante de Vacío',
                'evidencia_descarga' => 'Evidencia de Descarga',
                'comprobante_pago_pdf' => 'Complemento de Pago (PDF)',
                'comprobante_pago_xml' => 'Complemento de Pago (XML)',
                'boleta_patio' => 'Boleta de Patio',
                'cima' => 'Documento CIMA',
            ];

            foreach ($fields as $field => $label) {
                // Si la configuración especifica qué documentos mostrar, filtrar
                if ($allowedFields !== null) {
                    $fieldLower = strtolower($field);
                    $labelLower = strtolower($label);
                    $isAllowed = in_array($fieldLower, $allowedFields) || in_array($labelLower, $allowedFields);
                    if (!$isAllowed) {
                        continue;
                    }
                }

                $fileName = null;
                if (in_array($field, ['carta_porte', 'carta_porte_xml'])) {
                    if ($cotizacion && !empty($cotizacion->$field)) {
                        $fileName = $cotizacion->$field;
                    }
                } elseif ($field === 'boleta_vacio') {
                    if (!empty($contenedor->boleta_vacio)) {
                        $fileName = $contenedor->boleta_vacio;
                    } elseif ($cotizacion && !empty($cotizacion->img_boleta)) {
                        $fileName = $cotizacion->img_boleta;
                    }
                } else {
                    if (!empty($contenedor->$field)) {
                        $fileName = $contenedor->$field;
                    }
                }

                if ($fileName) {
                    $url = str_starts_with($fileName, 'http')
                        ? $fileName
                        : asset('cotizaciones/cotizacion' . $idCotizacion . '/' . $fileName);

                    $documentos[] = [
                        'nombre' => $label,
                        'clave' => $field,
                        'url' => $url
                    ];
                }
            }
        }

        return [
            'success' => true,
            'message' => 'Estatus obtenido con éxito.',
            'data' => [
                'diesel_registrado' => $dieselRegistrado,
                'diesel_datos' => $dieselRegistrado ? [
                    'costo' => $flowRecord->costo,
                    'fecha' => ($flowRecord && $flowRecord->created_at) ? (is_string($flowRecord->created_at) ? $flowRecord->created_at : $flowRecord->created_at->toDateString()) : Carbon::now()->toDateString(),
                    'comprobante' => self::formatAssetUrls($flowRecord->comprobante),
                    'litros' => $flowRecord->litros,
                    'odometro' => $flowRecord->odometro,
                    'latitud' => $flowRecord->latitud,
                    'longitud' => $flowRecord->longitud,
                    'litros_urea' => $flowRecord->litros_urea,
                    'costo_urea' => $flowRecord->costo_urea,
                    'comprobante_urea' => self::formatAssetUrls($flowRecord->comprobante_urea),
                ] : null,
                'viaje_iniciado' => $viajeIniciado,
                'fotos' => $fotos,
                'apertura_registrada' => $aperturaRegistrada,
                'fotos_apertura' => $fotosApertura,
                'fecha_apertura' => ($flowRecord && $flowRecord->apertura_contenedor) ? (is_string($flowRecord->apertura_contenedor) ? $flowRecord->apertura_contenedor : $flowRecord->apertura_contenedor->toDateTimeString()) : null,
                'viaje_finalizado' => $viajeFinalizado,
                'fotos_fin' => $fotosFin,
                'id_cotizacion' => $asignacion->Contenedor->id_cotizacion ?? null,
                'documentos_viaje' => $documentos
            ],
            'status' => 200
        ];
    }

    public function getEmpresasPropias()
    {
        $empresas = DB::table('empresas')
            ->where('id_tipo_empresa', 1)
            ->where('estatus', 1)
            ->select('id', 'nombre')
            ->get();

        return [
            'success' => true,
            'message' => 'Empresas propias obtenidas con éxito.',
            'data' => $empresas,
            'status' => 200
        ];
    }

    /**
     * Registra el gasto de urea como tipo periodo, al inicio del mes y pendiente de pago.
     *
     * @param int $idAsignacion
     * @param float $montoUrea
     * @return void
     */
    public function registrarGastoUreaDesdeApp(int $idAsignacion, float $montoUrea)
    {
        if ($montoUrea <= 0) {
            return;
        }

        try {
            $asignacion = Asignaciones::find($idAsignacion);
            if (!$asignacion) {
                Log::warning("No se encontró la asignación ID {$idAsignacion} al registrar gasto de urea.");
                return;
            }

            $doc = DocumCotizacion::find($asignacion->id_contenedor);
            $idCotizacion = $doc ? $doc->id_cotizacion : null;

            $gastoOperadorUrea = GastosOperadores::updateOrCreate(
                ['id_asignacion' => $idAsignacion, 'tipo' => 'Urea'],
                [
                    'id_operador'   => $asignacion->id_operador,
                    'id_cotizacion' => $idCotizacion,
                    'cantidad'      => $montoUrea,
                    'fecha_pago'    => Carbon::now(),
                    'estatus'       => 'pendiente'
                ]
            );

            app(\App\Services\GastosService::class)->registrarDesdeGastoOperador($gastoOperadorUrea);
        } catch (\Throwable $e) {
            Log::error("Error registrando gasto de urea desde app: " . $e->getMessage());
        }
    }

    public function getCatalogsProgramarViaje($empresaId)
    {
        // 1. Contenedores aprobados no planeados
        $contenedores = DB::table('docum_cotizacion')
            ->join('cotizaciones', 'docum_cotizacion.id_cotizacion', '=', 'cotizaciones.id')
            ->where('cotizaciones.id_empresa', $empresaId)
            ->where('cotizaciones.estatus', 'Aprobada')
            ->where(function($q) {
                $q->where('cotizaciones.estatus_planeacion', 0)
                  ->orWhereNull('cotizaciones.estatus_planeacion');
            })
            ->select('docum_cotizacion.num_contenedor as nombre', 'docum_cotizacion.num_contenedor as id', 'cotizaciones.referencia_full as referencia_full')
            ->get();

        // 2. Operadores
        $operadores = DB::table('operadores')
            ->where('id_empresa', $empresaId)
            ->whereNull('deleted_at')
            ->select('nombre', 'id')
            ->get();

        // 3. Camiones / Tractos (Equipos tipo camion/tracto)
        $camiones = DB::table('equipos')
            ->where('id_empresa', $empresaId)
            ->where('tipo', 'Tractos / Camiones')
            ->where('activo', 1)
            ->select('id_equipo as nombre', 'id')
            ->get();

        // 4. Chasis / Plataformas (Equipos tipo chasis/plataforma)
        $chasis = DB::table('equipos')
            ->where('id_empresa', $empresaId)
            ->where('tipo', 'Chasis / Plataforma')
            ->where('activo', 1)
            ->select('id_equipo as nombre', 'id')
            ->get();

        return [
            'success' => true,
            'message' => 'Catálogos cargados con éxito.',
            'data' => [
                'contenedores' => $contenedores,
                'operadores' => $operadores,
                'camiones' => $camiones,
                'chasis' => $chasis
            ],
            'status' => 200
        ];
    }

    public function programarViajeMobile(array $data)
    {
        $request = new \Illuminate\Http\Request($data);
        $planeacionController = app(\App\Http\Controllers\PlaneacionController::class);
        $response = $planeacionController->asignacionElemental($request);

        $resData = json_decode($response->getContent(), true) ?? [];
        $resData['status'] = $response->getStatusCode();

        return $resData;
    }

    private static function formatAssetUrls($value)
    {
        if (empty($value)) {
            return null;
        }

        $formatSingle = function($path) {
            $p = trim((string)$path, "\" '[]");
            if (empty($p)) return null;
            if (str_starts_with($p, 'http://') || str_starts_with($p, 'https://')) {
                return $p;
            }
            return asset(ltrim($p, '/'));
        };

        // Check if JSON array
        if (str_starts_with($value, '[') && str_ends_with($value, ']')) {
            $decoded = json_decode($value, true);
            if (is_array($decoded)) {
                $formatted = array_filter(array_map($formatSingle, $decoded));
                return implode(',', $formatted);
            }
        }

        // Check if comma separated
        if (str_contains($value, ',')) {
            $parts = explode(',', $value);
            $formatted = array_filter(array_map($formatSingle, $parts));
            return implode(',', $formatted);
        }

        return $formatSingle($value);
    }

    private static function parsePhotoUrls($value)
    {
        if (empty($value)) {
            return [];
        }

        $paths = [];
        if (is_array($value)) {
            $paths = $value;
        } elseif (is_string($value)) {
            $value = trim($value);
            if ((str_starts_with($value, '[') && str_ends_with($value, ']')) || (str_starts_with($value, '{') && str_ends_with($value, '}'))) {
                $decoded = json_decode($value, true);
                if (is_array($decoded)) {
                    $paths = $decoded;
                } else {
                    $paths = [$value];
                }
            } elseif (str_contains($value, ',')) {
                $paths = array_map('trim', explode(',', $value));
            } else {
                $paths = [$value];
            }
        }

        $urls = [];
        foreach ($paths as $p) {
            if (empty($p)) continue;
            $pStr = trim((string)$p);
            $pStr = trim($pStr, "\" '[]");
            if (empty($pStr)) continue;

            if (str_starts_with($pStr, 'http://') || str_starts_with($pStr, 'https://')) {
                $urls[] = $pStr;
            } else {
                $cleanPath = ltrim($pStr, '/');
                $urls[] = asset($cleanPath);
            }
        }

        return array_values(array_unique($urls));
    }

    private function actualizarKmRecorridosPorOdometro(Asignaciones $asignacion, float $odometroActual)
    {
        if ($odometroActual <= 0) {
            return;
        }

        // 1. UPDATE PREVIOUS TRIP'S KM
        // Find the previous trip for the same truck
        $prevAsignacion = Asignaciones::where('id_camion', $asignacion->id_camion)
            ->where('id', '!=', $asignacion->id)
            ->where(function ($query) use ($asignacion) {
                $query->where('fecha_inicio', '<', $asignacion->fecha_inicio)
                      ->orWhere(function ($q) use ($asignacion) {
                          $q->where('fecha_inicio', '=', $asignacion->fecha_inicio)
                            ->where('id', '<', $asignacion->id);
                      });
            })
            ->orderBy('fecha_inicio', 'desc')
            ->orderBy('id', 'desc')
            ->first();

        if ($prevAsignacion) {
            $prevBitacora = $prevAsignacion->bitacoraViaje;
            if ($prevBitacora && $prevBitacora->odometro > 0) {
                $km = $odometroActual - floatval($prevBitacora->odometro);
                if ($km > 0) {
                    $prevDoc = DocumCotizacion::find($prevAsignacion->id_contenedor);
                    $prevIdCoti = $prevDoc ? $prevDoc->id_cotizacion : null;
                    $prevCotizacion = Cotizaciones::find($prevIdCoti);
                    if ($prevCotizacion) {
                        $prevCotizacion->km_recorridos = $km;
                        $prevCotizacion->save();
                        Log::info("Auto-calculo de KM: Asignación ID {$prevAsignacion->id} actualizada a {$km} km.");
                    }
                }
            }
        }

        // 2. UPDATE CURRENT TRIP'S KM (If next trip already has odometer)
        // Find the next trip for the same truck
        $nextAsignacion = Asignaciones::where('id_camion', $asignacion->id_camion)
            ->where('id', '!=', $asignacion->id)
            ->where(function ($query) use ($asignacion) {
                $query->where('fecha_inicio', '>', $asignacion->fecha_inicio)
                      ->orWhere(function ($q) use ($asignacion) {
                          $q->where('fecha_inicio', '=', $asignacion->fecha_inicio)
                            ->where('id', '>', $asignacion->id);
                      });
            })
            ->orderBy('fecha_inicio', 'asc')
            ->orderBy('id', 'asc')
            ->first();

        if ($nextAsignacion) {
            $nextBitacora = $nextAsignacion->bitacoraViaje;
            if ($nextBitacora && $nextBitacora->odometro > 0) {
                $km = floatval($nextBitacora->odometro) - $odometroActual;
                if ($km > 0) {
                    $currDoc = DocumCotizacion::find($asignacion->id_contenedor);
                    $currIdCoti = $currDoc ? $currDoc->id_cotizacion : null;
                    $currCotizacion = Cotizaciones::find($currIdCoti);
                    if ($currCotizacion) {
                        $currCotizacion->km_recorridos = $km;
                        $currCotizacion->save();
                        Log::info("Auto-calculo de KM: Asignación ID {$asignacion->id} actualizada a {$km} km.");
                    }
                }
            }
        }
    }

    private function actualizarKmRecorridosPorCoordenadas(Asignaciones $asignacion)
    {
        $bitacora = $asignacion->bitacoraViaje;
        if (!$bitacora || !$bitacora->latitud || !$bitacora->longitud) {
            return;
        }

        // 1. UPDATE PREVIOUS TRIP'S KM
        $prevAsignacion = Asignaciones::where('id_camion', $asignacion->id_camion)
            ->where('id', '!=', $asignacion->id)
            ->where(function ($query) use ($asignacion) {
                $query->where('fecha_inicio', '<', $asignacion->fecha_inicio)
                      ->orWhere(function ($q) use ($asignacion) {
                          $q->where('fecha_inicio', '=', $asignacion->fecha_inicio)
                            ->where('id', '<', $asignacion->id);
                      });
            })
            ->orderBy('fecha_inicio', 'desc')
            ->orderBy('id', 'desc')
            ->first();

        if ($prevAsignacion) {
            $prevBitacora = $prevAsignacion->bitacoraViaje;
            if ($prevBitacora && $prevBitacora->latitud && $prevBitacora->longitud) {
                $km = $this->obtenerDistanciaPorCarretera(
                    floatval($prevBitacora->latitud),
                    floatval($prevBitacora->longitud),
                    floatval($bitacora->latitud),
                    floatval($bitacora->longitud)
                );
                if ($km > 0) {
                    $prevDoc = DocumCotizacion::find($prevAsignacion->id_contenedor);
                    $prevIdCoti = $prevDoc ? $prevDoc->id_cotizacion : null;
                    $prevCotizacion = Cotizaciones::find($prevIdCoti);
                    if ($prevCotizacion) {
                        $prevCotizacion->km_recorridos = $km;
                        $prevCotizacion->save();
                        Log::info("Auto-calculo de KM por Coordenadas Diésel: Asignación ID {$prevAsignacion->id} actualizada a {$km} km.");
                    }
                }
            }
        }

        // 2. UPDATE CURRENT TRIP'S KM
        $nextAsignacion = Asignaciones::where('id_camion', $asignacion->id_camion)
            ->where('id', '!=', $asignacion->id)
            ->where(function ($query) use ($asignacion) {
                $query->where('fecha_inicio', '>', $asignacion->fecha_inicio)
                      ->orWhere(function ($q) use ($asignacion) {
                          $q->where('fecha_inicio', '=', $asignacion->fecha_inicio)
                            ->where('id', '>', $asignacion->id);
                      });
            })
            ->orderBy('fecha_inicio', 'asc')
            ->orderBy('id', 'asc')
            ->first();

        if ($nextAsignacion) {
            $nextBitacora = $nextAsignacion->bitacoraViaje;
            if ($nextBitacora && $nextBitacora->latitud && $nextBitacora->longitud) {
                $km = $this->obtenerDistanciaPorCarretera(
                    floatval($bitacora->latitud),
                    floatval($bitacora->longitud),
                    floatval($nextBitacora->latitud),
                    floatval($nextBitacora->longitud)
                );
                if ($km > 0) {
                    $currDoc = DocumCotizacion::find($asignacion->id_contenedor);
                    $currIdCoti = $currDoc ? $currDoc->id_cotizacion : null;
                    $currCotizacion = Cotizaciones::find($currIdCoti);
                    if ($currCotizacion) {
                        $currCotizacion->km_recorridos = $km;
                        $currCotizacion->save();
                        Log::info("Auto-calculo de KM por Coordenadas Diésel: Asignación ID {$asignacion->id} actualizada a {$km} km.");
                    }
                }
            }
        }
    }

    private function obtenerDistanciaPorCarretera($lat1, $lon1, $lat2, $lon2): float
    {
        if (empty($lat1) || empty($lon1) || empty($lat2) || empty($lon2)) {
            return 0.0;
        }

        $apiKey = env('GOOLEAPIMAPS');
        if ($apiKey) {
            try {
                $url = "https://maps.googleapis.com/maps/api/directions/json?origin={$lat1},{$lon1}&destination={$lat2},{$lon2}&key={$apiKey}";
                $response = Http::timeout(5)->get($url);
                if ($response->successful()) {
                    $json = $response->json();
                    if (isset($json['routes'][0]['legs'][0]['distance']['value'])) {
                        $meters = (float) $json['routes'][0]['legs'][0]['distance']['value'];
                        return round($meters / 1000, 2);
                    }
                }
            } catch (\Exception $e) {
                Log::warning("Error al consultar Google Maps Directions: " . $e->getMessage());
            }
        }

        try {
            $url = "http://router.project-osrm.org/route/v1/driving/{$lon1},{$lat1};{$lon2},{$lat2}?overview=false";
            $response = Http::timeout(5)->get($url);
            if ($response->successful()) {
                $json = $response->json();
                if (isset($json['routes'][0]['distance'])) {
                    $meters = (float) $json['routes'][0]['distance'];
                    return round($meters / 1000, 2);
                }
            }
        } catch (\Exception $e) {
            Log::warning("Error al consultar OSRM API: " . $e->getMessage());
        }

        return $this->calcularDistanciaHaversine($lat1, $lon1, $lat2, $lon2);
    }

    private function calcularDistanciaHaversine($lat1, $lon1, $lat2, $lon2): float
    {
        if (empty($lat1) || empty($lon1) || empty($lat2) || empty($lon2)) {
            return 0.0;
        }

        $earthRadius = 6371; // km
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);

        $a = sin($dLat/2) * sin($dLat/2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLon/2) * sin($dLon/2);

        $c = 2 * atan2(sqrt($a), sqrt(1-$a));
        $distance = $earthRadius * $c;

        return round($distance * 1.18, 2);
    }

    public function getContenedoresEmpresas24h()
    {
        try {
            $now = Carbon::now();

            if (!\Illuminate\Support\Facades\Schema::hasTable('contenedor_visibilidad_24h')) {
                \Illuminate\Support\Facades\Schema::create('contenedor_visibilidad_24h', function ($table) {
                    $table->id();
                    $table->unsignedBigInteger('id_contenedor')->index();
                    $table->unsignedBigInteger('id_cotizacion')->nullable()->index();
                    $table->unsignedBigInteger('id_empresa')->nullable()->index();
                    $table->dateTime('fecha_inicio_visibilidad')->index();
                    $table->dateTime('fecha_fin_visibilidad')->index();
                    $table->boolean('visible')->default(true)->index();
                    $table->timestamps();
                });
            }

            $now = Carbon::now();
            $today = $now->toDateString();

            // 1. Expirar contenedores que ya superaron su ventana de 24 horas
            DB::table('contenedor_visibilidad_24h')
                ->where('visible', 1)
                ->where('fecha_fin_visibilidad', '<=', $now)
                ->update([
                    'visible' => 0,
                    'updated_at' => $now
                ]);

            // 2. Identificar contenedores de viajes de empresas propias activos que aún no han sido registrados
            // Condiciones: empresa_propia = 1, estatus_planeacion = 1, estatus = 'Aprobada' y now dentro del rango de viaje en asignaciones
            $registradosIds = DB::table('contenedor_visibilidad_24h')
                ->pluck('id_contenedor')
                ->toArray();

            $queryNuevos = DB::table('docum_cotizacion')
                ->join('cotizaciones', 'docum_cotizacion.id_cotizacion', '=', 'cotizaciones.id')
                ->join('empresas', 'cotizaciones.id_empresa', '=', 'empresas.id')
                ->join('asignaciones', 'docum_cotizacion.id', '=', 'asignaciones.id_contenedor')
                ->where('empresas.empresa_propia', 1)
                ->where('empresas.estatus', 1)
                ->where('cotizaciones.estatus_planeacion', 1)
                ->where('cotizaciones.estatus', 'Aprobada')
                ->whereDate('asignaciones.fecha_inicio', '<=', $today)
                ->where(function ($q) use ($today) {
                    $q->whereNull('asignaciones.fecha_fin')
                      ->orWhereDate('asignaciones.fecha_fin', '>=', $today);
                });

            if (!empty($registradosIds)) {
                $queryNuevos->whereNotIn('docum_cotizacion.id', $registradosIds);
            }

            $nuevos = $queryNuevos->select(
                'docum_cotizacion.id as id_contenedor',
                'cotizaciones.id as id_cotizacion',
                'cotizaciones.id_empresa'
            )->get();

            $fin = $now->copy()->addHours(24);
            $inserts = [];
            foreach ($nuevos as $item) {
                $inserts[] = [
                    'id_contenedor' => $item->id_contenedor,
                    'id_cotizacion' => $item->id_cotizacion,
                    'id_empresa' => $item->id_empresa,
                    'fecha_inicio_visibilidad' => $now,
                    'fecha_fin_visibilidad' => $fin,
                    'visible' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if (!empty($inserts)) {
                foreach (array_chunk($inserts, 100) as $chunk) {
                    DB::table('contenedor_visibilidad_24h')->insert($chunk);
                }
            }

            // 3. Consultar los contenedores activos en la ventana de 24h cruzando información relacional
            $contenedores = DB::table('contenedor_visibilidad_24h')
                ->join('docum_cotizacion', 'contenedor_visibilidad_24h.id_contenedor', '=', 'docum_cotizacion.id')
                ->join('cotizaciones', 'contenedor_visibilidad_24h.id_cotizacion', '=', 'cotizaciones.id')
                ->join('empresas', 'contenedor_visibilidad_24h.id_empresa', '=', 'empresas.id')
                ->join('asignaciones', 'docum_cotizacion.id', '=', 'asignaciones.id_contenedor')
                ->leftJoin('clients', 'cotizaciones.id_cliente', '=', 'clients.id')
                ->leftJoin('operadores', 'asignaciones.id_operador', '=', 'operadores.id')
                ->where('contenedor_visibilidad_24h.visible', 1)
                ->where('contenedor_visibilidad_24h.fecha_fin_visibilidad', '>', $now)
                ->where('empresas.empresa_propia', 1)
                ->where('cotizaciones.estatus_planeacion', 1)
                ->where('cotizaciones.estatus', 'Aprobada')
                ->whereDate('asignaciones.fecha_inicio', '<=', $today)
                ->where(function ($q) use ($today) {
                    $q->whereNull('asignaciones.fecha_fin')
                      ->orWhereDate('asignaciones.fecha_fin', '>=', $today);
                })
                ->select(
                    'docum_cotizacion.id as id_contenedor',
                    'docum_cotizacion.num_contenedor',
                    'cotizaciones.id as id_cotizacion',
                    'cotizaciones.origen',
                    'cotizaciones.destino',
                    'cotizaciones.estatus',
                    'cotizaciones.referencia_full',
                    'cotizaciones.tamano',
                    'empresas.id as id_empresa',
                    'empresas.nombre as empresa_nombre',
                    'clients.nombre as cliente_nombre',
                    'operadores.nombre as operador_nombre',
                    'asignaciones.fecha_inicio as asignacion_fecha_inicio',
                    'asignaciones.fecha_fin as asignacion_fecha_fin',
                    'contenedor_visibilidad_24h.fecha_inicio_visibilidad',
                    'contenedor_visibilidad_24h.fecha_fin_visibilidad'
                )
                ->orderBy('contenedor_visibilidad_24h.fecha_inicio_visibilidad', 'desc')
                ->get();

            $resultado = $contenedores->map(function ($row) use ($now) {
                $finDt = Carbon::parse($row->fecha_fin_visibilidad);
                $segundosRestantes = max(0, $now->diffInSeconds($finDt, false));
                $minutosRestantes = max(0, (int) round($segundosRestantes / 60));

                return [
                    'id_contenedor' => $row->id_contenedor,
                    'num_contenedor' => $row->num_contenedor,
                    'id_cotizacion' => $row->id_cotizacion,
                    'origen' => $row->origen ?? 'N/A',
                    'destino' => $row->destino ?? 'N/A',
                    'estatus' => $row->estatus ?? 'N/A',
                    'referencia_full' => $row->referencia_full,
                    'tamano' => $row->tamano,
                    'id_empresa' => $row->id_empresa,
                    'empresa_nombre' => $row->empresa_nombre ?? 'Empresa Propia',
                    'cliente_nombre' => $row->cliente_nombre ?? 'N/A',
                    'operador_nombre' => $row->operador_nombre ?? 'Sin Asignar',
                    'asignacion_fecha_inicio' => $row->asignacion_fecha_inicio,
                    'asignacion_fecha_fin' => $row->asignacion_fecha_fin,
                    'fecha_inicio_visibilidad' => $row->fecha_inicio_visibilidad,
                    'fecha_fin_visibilidad' => $row->fecha_fin_visibilidad,
                    'segundos_restantes' => $segundosRestantes,
                    'minutos_restantes' => $minutosRestantes,
                ];
            });

            return [
                'success' => true,
                'message' => 'Contenedores de empresas propias (24h) obtenidos con éxito.',
                'data' => $resultado,
                'status' => 200
            ];
        } catch (\Exception $e) {
            Log::error("Error en getContenedoresEmpresas24h: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al obtener contenedores: ' . $e->getMessage(),
                'data' => [],
                'status' => 500
            ];
        }
    }

    public function getClienteOperaciones($user, array $params = [])
    {
        try {
            $idCliente = $user->id_cliente ?? 0;

            $query = Cotizaciones::where('id_cliente', $idCliente)
                ->where('jerarquia', '!=', 'Secundario')
                ->with([
                    'Cliente',
                    'Empresa',
                    'Proveedor',
                    'DocCotizacion.Asignaciones.Operador',
                    'DocCotizacion.Asignaciones.Camion',
                    'DocCotizacion.Asignaciones.Proveedor',
                    'DocCotizacion.Asignaciones.Empresa',
                    'DocCotizacion.naviera',
                    'viajes'
                ])
                ->orderBy('created_at', 'desc');

            $cotizaciones = $query->get();

            $operaciones = $cotizaciones->map(function ($cotizacion) {
                $doc = $cotizacion->DocCotizacion;
                $asignacion = $doc?->Asignaciones;
                $operador = $asignacion?->Operador;
                $camion = $asignacion?->Camion;

                $estatus = $cotizacion->estatus;
                if ($cotizacion->estatus_planeacion == 1 && $estatus == 'Aprobada') {
                    $estatus = 'Planeada';
                }

                $numContenedor = $doc ? $doc->num_contenedor : 'N/A';
                if (!is_null($cotizacion->referencia_full)) {
                    $secundaria = Cotizaciones::where('referencia_full', $cotizacion->referencia_full)
                        ->where('jerarquia', 'Secundario')
                        ->with('DocCotizacion')
                        ->first();
                    if ($secundaria && $secundaria->DocCotizacion) {
                        $numContenedor .= ' / ' . $secundaria->DocCotizacion->num_contenedor;
                    }
                }

                // Resolucion de Fechas
                $rawFechaInicio = $asignacion?->fecha_inicio 
                    ?? $doc?->fecha_inicio 
                    ?? $cotizacion->fecha_seleccion_ubicacion 
                    ?? $cotizacion->fecha_seleccion 
                    ?? $cotizacion->fecha_ingreso_puerto;
                    
                $rawFechaFin = $asignacion?->fecha_fin 
                    ?? $doc?->fecha_fin 
                    ?? $cotizacion->fecha_salida_puerto 
                    ?? $cotizacion->fecha_entrega;

                $fechaInicioStr = $rawFechaInicio ? \Carbon\Carbon::parse($rawFechaInicio)->toDateString() : ($cotizacion->created_at ? $cotizacion->created_at->toDateString() : 'S/N');
                $fechaFinStr = $rawFechaFin ? \Carbon\Carbon::parse($rawFechaFin)->toDateString() : 'S/N';

                // Resolucion de Empresa y Transportista
                $empresaObj = $asignacion?->Empresa ?? $cotizacion->Empresa;
                $empresaNombre = $empresaObj?->nombre ?? $cotizacion->empresa_local ?? 'N/A';

                $proveedorObj = $asignacion?->Proveedor ?? $cotizacion->Proveedor;
                $transportistaNombre = $proveedorObj?->nombre ?? $cotizacion->transportista_local ?? ($empresaNombre !== 'N/A' ? $empresaNombre : 'N/A');

                return [
                    'id' => $cotizacion->id,
                    'contenedor_id' => $doc?->id,
                    'cliente' => $cotizacion->Cliente ? $cotizacion->Cliente->nombre : 'N/A',
                    'contenedor' => $numContenedor,
                    'origen' => $cotizacion->origen,
                    'destino' => $cotizacion->destino,
                    'estatus' => $estatus,
                    'est_plane' => $cotizacion->estatus_planeacion ?? null,
                    'operador' => $operador?->nombre ?? 'Sin Asignar',
                    'container_num' => $doc?->num_contenedor ?? '',
                    'unidad' => $camion?->no_economico ?? $camion?->placas ?? $camion?->id_equipo ?? 'Ninguna',
                    'placas' => $camion?->placas ?? '',
                    'terminal' => $doc?->terminal ?? 'N/A',
                    'naviera' => $doc?->naviera?->naviera ?? 'N/A',
                    'tamano' => $cotizacion->tamano ?? 'N/A',
                    'boleta_liberacion' => $doc?->boleta_liberacion ?? '',
                    'num_boleta_liberacion' => $doc?->num_boleta_liberacion ?? '',
                    'empresa' => $empresaNombre,
                    'Empresa' => $empresaNombre,
                    'transportista' => $transportistaNombre,
                    'transportista_nombre' => $transportistaNombre,
                    'fecha_inicio' => $fechaInicioStr,
                    'fecha_fin' => $fechaFinStr,
                    'fecha_registro' => $cotizacion->created_at ? $cotizacion->created_at->format('d/m/Y H:i') : ''
                ];
            });

            $total = $operaciones->count();
            $enTransito = $operaciones->filter(fn($o) => in_array(strtolower($o['estatus']), ['en tránsito', 'en transito', 'en ruta', 'en proceso', 'activo']))->count();
            $planeadas = $operaciones->filter(fn($o) => in_array(strtolower($o['estatus']), ['planeada', 'aprobada']) && $o['est_plane'] == 1)->count();
            $pendientes = $operaciones->filter(fn($o) => in_array(strtolower($o['estatus']), ['pendiente', 'cotizada']))->count();
            $finalizados = $operaciones->filter(fn($o) => strtolower($o['estatus']) === 'finalizado')->count();

            return [
                'success' => true,
                'message' => 'Operaciones del cliente obtenidas con éxito.',
                'data' => [
                    'operaciones' => $operaciones->values(),
                    'stats' => [
                        'total' => $total,
                        'en_transito' => $enTransito,
                        'planeadas' => $planeadas,
                        'pendientes' => $pendientes,
                        'finalizados' => $finalizados,
                    ]
                ],
                'status' => 200
            ];
        } catch (\Exception $e) {
            Log::error("Error en getClienteOperaciones: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al obtener operaciones del cliente: ' . $e->getMessage(),
                'data' => [],
                'status' => 500
            ];
        }
    }

    public function getClienteInfoViaje($user, array $params)
    {
        try {
            $idCliente = $user->id_cliente ?? 0;
            $cotizacionId = $params['id_cotizacion'] ?? $params['cotizacion_id'] ?? $params['id'] ?? null;

            if (!$cotizacionId) {
                return [
                    'success' => false,
                    'message' => 'El parámetro id_cotizacion es requerido.',
                    'data' => null,
                    'status' => 400
                ];
            }

            $cotizacion = Cotizaciones::where('id', $cotizacionId)
                ->where('id_cliente', $idCliente)
                ->with(['Cliente', 'Subcliente', 'DocCotizacion.Asignaciones.Operador', 'DocCotizacion.Asignaciones.Camion', 'DocCotizacion.naviera', 'Proveedor'])
                ->first();

            if (!$cotizacion) {
                return [
                    'success' => false,
                    'message' => 'El viaje no existe o no pertenece a este cliente.',
                    'data' => null,
                    'status' => 404
                ];
            }

            $doc = $cotizacion->DocCotizacion;
            $asignacion = $doc?->Asignaciones;
            $operador = $asignacion?->Operador;
            $camion = $asignacion?->Camion;
            $proveedor = $cotizacion->Proveedor;

            $estatus = $cotizacion->estatus;
            if ($cotizacion->estatus_planeacion == 1 && $estatus == 'Aprobada') {
                $estatus = 'Planeada';
            }

            // Informacion General
            $infoGeneral = [
                'id' => $cotizacion->id,
                'num_contenedor' => $doc?->num_contenedor ?? 'N/A',
                'origen' => $cotizacion->origen,
                'destino' => $cotizacion->destino,
                'estatus' => $estatus,
                'tamano' => $cotizacion->tamano,
                'peso' => $cotizacion->peso ?? 'N/A',
                'tipo_viaje' => $cotizacion->tipo_viaje_seleccion ?? 'N/A',
                'terminal' => $doc?->terminal ?? 'N/A',
                'naviera' => $doc?->naviera?->naviera ?? 'N/A',
                'boleta_liberacion' => $doc?->num_boleta_liberacion ?? $doc?->boleta_liberacion ?? 'N/A',
                'cliente' => $cotizacion->Cliente?->nombre ?? 'N/A',
                'subcliente' => $cotizacion->Subcliente?->nombre ?? null,
                'fecha_registro' => $cotizacion->created_at ? $cotizacion->created_at->format('d/m/Y H:i') : null,
            ];

            // Informacion de Equipo y Operador
            $infoEquipoOperador = null;
            if ($operador || $camion || $proveedor) {
                $infoEquipoOperador = [
                    'operador' => $operador?->nombre ?? null,
                    'telefono_operador' => $operador?->telefono ?? null,
                    'unidad' => $camion?->no_economico ?? $camion?->id_equipo ?? null,
                    'placas' => $camion?->placas ?? null,
                    'transportista' => $proveedor?->nombre ?? null,
                ];
            }

            // Evaluacion Seccion FCCP / Carta Porte
            $seccionFccp = null;
            $usuarioObj = User::find($user->id);
            $haceOcultarFacturacion = $usuarioObj && $usuarioObj->can('mec-ocultar_datos_facturacion');

            if (!$haceOcultarFacturacion) {
                $hasFccpData = !empty($cotizacion->sat_uso_cfdi_id) ||
                    !empty($cotizacion->sat_forma_pago_id) ||
                    !empty($cotizacion->sat_metodo_pago_id) ||
                    !empty($cotizacion->cp_fraccion) ||
                    !empty($cotizacion->cp_clave_sat) ||
                    !empty($cotizacion->cp_pedimento) ||
                    !empty($cotizacion->cp_clase_ped) ||
                    !empty($cotizacion->cp_cantidad) ||
                    !empty($cotizacion->cp_valor) ||
                    !empty($cotizacion->cp_contacto_entrega) ||
                    !empty($cotizacion->cp_fecha_tentativa_entrega) ||
                    !empty($cotizacion->cp_hora_tentativa_entrega) ||
                    !empty($cotizacion->cp_comentarios) ||
                    !empty($doc?->doc_ccp);

                if ($hasFccpData) {
                    $seccionFccp = [
                        'uso_cfdi' => $cotizacion->sat_uso_cfdi_id ?? null,
                        'forma_pago' => $cotizacion->sat_forma_pago_id ?? null,
                        'metodo_pago' => $cotizacion->sat_metodo_pago_id ?? null,
                        'direccion_recinto' => $cotizacion->direccion_recinto ?? null,
                        'cp_fraccion' => $cotizacion->cp_fraccion ?? null,
                        'cp_clave_sat' => $cotizacion->cp_clave_sat ?? null,
                        'cp_pedimento' => $cotizacion->cp_pedimento ?? null,
                        'cp_clase_ped' => $cotizacion->cp_clase_ped ?? null,
                        'cp_cantidad' => $cotizacion->cp_cantidad ?? null,
                        'cp_valor' => $cotizacion->cp_valor ?? null,
                        'cp_moneda' => $cotizacion->cp_moneda ?? null,
                        'cp_contacto_entrega' => $cotizacion->cp_contacto_entrega ?? null,
                        'cp_fecha_tentativa_entrega' => $cotizacion->cp_fecha_tentativa_entrega ?? null,
                        'cp_hora_tentativa_entrega' => $cotizacion->cp_hora_tentativa_entrega ?? null,
                        'cp_comentarios' => $cotizacion->cp_comentarios ?? null,
                        'doc_ccp_url' => !empty($doc?->doc_ccp) ? asset($doc->doc_ccp) : null,
                    ];
                }
            }

            return [
                'success' => true,
                'message' => 'Información del viaje obtenida con éxito.',
                'data' => [
                    'informacion_general' => $infoGeneral,
                    'informacion_equipo_operador' => $infoEquipoOperador,
                    'seccion_fccp' => $seccionFccp,
                ],
                'status' => 200
            ];
        } catch (\Exception $e) {
            Log::error("Error en getClienteInfoViaje: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al obtener información del viaje: ' . $e->getMessage(),
                'data' => null,
                'status' => 500
            ];
        }
    }

    public function getClienteEvidenciasDocumentos($user, $cotizacionId)
    {
        try {
            $idCliente = $user->id_cliente ?? 0;

            $cotizacion = Cotizaciones::where('id', $cotizacionId)
                ->where('id_cliente', $idCliente)
                ->with(['DocCotizacion.Asignaciones.BitacoraViaje'])
                ->first();

            if (!$cotizacion) {
                return [
                    'success' => false,
                    'message' => 'Viaje no encontrado o no pertenece a este cliente.',
                    'data' => ['documentos' => [], 'evidencias' => []],
                    'status' => 404
                ];
            }

            $doc = $cotizacion->DocCotizacion;
            $documentos = [];
            $evidencias = [];

            // 1. Recopilar documentos del viaje
            if (!empty($doc?->doc_ccp)) {
                $documentos[] = [
                    'nombre' => 'Carta Porte PDF',
                    'url' => asset($doc->doc_ccp),
                    'tipo' => 'PDF',
                ];
            }
            if (!empty($doc?->boleta_liberacion)) {
                $documentos[] = [
                    'nombre' => 'Boleta de Liberación',
                    'url' => asset($doc->boleta_liberacion),
                    'tipo' => 'Documento',
                ];
            }
            if (!empty($doc?->boleta_vacio)) {
                $documentos[] = [
                    'nombre' => 'Boleta de Vacío',
                    'url' => asset($doc->boleta_vacio),
                    'tipo' => 'Documento',
                ];
            }
            if (!empty($doc?->doda)) {
                $documentos[] = [
                    'nombre' => 'DODA',
                    'url' => asset($doc->doda),
                    'tipo' => 'Documento',
                ];
            }

            // 2. Recopilar evidencias subidas por el operador EXCLUYENDO diesel y urea
            $asignacion = $doc?->Asignaciones;
            if ($asignacion) {
                $bitacora = BitacoraViajeOperador::where('id_asignacion', $asignacion->id)->first();
                if ($bitacora) {
                    $uniquePaths = [];

                    // Fotos de Carga
                    if (!empty($bitacora->fotos_carga)) {
                        $decoded = json_decode($bitacora->fotos_carga, true);
                        $arr = is_array($decoded) ? $decoded : [$bitacora->fotos_carga];
                        foreach ($arr as $p) {
                            if (is_string($p) && !empty(trim($p))) {
                                $uniquePaths[$p] = 'Evidencia de Carga';
                            }
                        }
                    }

                    // Fotos de Apertura
                    if (!empty($bitacora->fotos_apertura)) {
                        $decoded = json_decode($bitacora->fotos_apertura, true);
                        $arr = is_array($decoded) ? $decoded : [$bitacora->fotos_apertura];
                        foreach ($arr as $p) {
                            if (is_string($p) && !empty(trim($p))) {
                                $uniquePaths[$p] = 'Apertura de Contenedor';
                            }
                        }
                    }

                    // Fotos de Conclusión / Fin de viaje
                    if (!empty($bitacora->fotos_fin)) {
                        $decoded = json_decode($bitacora->fotos_fin, true);
                        $arr = is_array($decoded) ? $decoded : [$bitacora->fotos_fin];
                        foreach ($arr as $p) {
                            if (is_string($p) && !empty(trim($p))) {
                                $uniquePaths[$p] = 'Conclusión de Viaje';
                            }
                        }
                    }

                    foreach ($uniquePaths as $relativePath => $labelTipo) {
                        $pClean = strtolower(ltrim($relativePath, '/'));
                        // Filtro estricto: EXCLUIR diesel y urea
                        if (str_contains($pClean, 'diesel') || str_contains($pClean, 'urea') || str_contains($pClean, 'uploads/diesel')) {
                            continue;
                        }

                        $fullPath = public_path(ltrim($relativePath, '/'));
                        $url = asset(ltrim($relativePath, '/'));

                        $size = file_exists($fullPath) ? round(filesize($fullPath) / 1024, 2) . ' KB' : 'N/A';
                        $date = file_exists($fullPath) ? date("d/m/Y H:i", filemtime($fullPath)) : '';

                        $evidencias[] = [
                            'name' => basename($relativePath),
                            'url' => $url,
                            'tipo' => $labelTipo,
                            'size' => $size,
                            'date' => $date
                        ];
                    }
                }
            }

            return [
                'success' => true,
                'message' => 'Evidencias y documentos obtenidos con éxito.',
                'data' => [
                    'documentos' => $documentos,
                    'evidencias' => $evidencias,
                ],
                'status' => 200
            ];
        } catch (\Exception $e) {
            Log::error("Error en getClienteEvidenciasDocumentos: " . $e->getMessage());
            return [
                'success' => false,
                'message' => 'Error al obtener evidencias: ' . $e->getMessage(),
                'data' => ['documentos' => [], 'evidencias' => []],
                'status' => 500
            ];
        }
    }

    private function verificarGastoPagado(int $idAsignacion, string $tipoConcepto): bool
    {
        $idContenedor = \App\Models\Asignaciones::where('id', $idAsignacion)->value('id_contenedor');
        $idCotizacion = $idContenedor ? DocumCotizacion::where('id', $idContenedor)->value('id_cotizacion') : null;

        return \App\Models\Gasto::where(function($q) use ($idAsignacion, $tipoConcepto) {
                $q->where(function($q2) use ($idAsignacion, $tipoConcepto) {
                    $q2->where('origen_legacy_id', $idAsignacion)
                       ->where('origen_legacy', 'like', 'asignacion_planeacion%')
                       ->where('concepto', 'like', "%{$tipoConcepto}%");
                })->orWhereHas('vinculos', function($q2) use ($idAsignacion) {
                    $q2->where('tipo_vinculo', 'asignacion')
                       ->where('vinculable_type', \App\Models\Asignaciones::class)
                       ->where('vinculable_id', $idAsignacion);
                })->where('concepto', 'like', "%{$tipoConcepto}%");
            })
            ->sinPrecargaHeredada($idCotizacion)
            ->where(function($q) {
                $q->whereIn('estatus', ['pagado', 'pagado_parcial'])
                  ->orWhereHas('pagos', function($q2) {
                      $q2->where('estatus', 'aplicado');
                  });
            })
            ->exists();
    }
}

