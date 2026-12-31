<?php

namespace App\Services;

use App\Exceptions\ConcurrenciaCostosException;
use App\Models\DocumCotizacion;
use App\Models\Asignaciones;
use App\Models\BitacoraViajeOperador;
use App\Models\Cotizaciones;
use App\Models\User;
use App\Models\Client;
use App\Models\Subclientes;
use App\Models\Viajes;
use App\Models\ViajesCostos;
use App\Models\Empresas;
use App\Models\Proveedor;
use App\Models\BitacoraCotizacionesEstatus;
use App\Traits\CommonTrait as Common;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Carbon\Carbon;

class CotizacionesService
{
    public const MAX_PESO_CONTENEDOR_TON = 60;

    /**
     * Normaliza y valida que el peso del contenedor esté en toneladas (0 < peso <= 60)
     * y calcula el sobrepeso real sobre el peso reglamentario.
     *
     * @throws \InvalidArgumentException
     */
    public function validarYCalcularPesoSobrepeso($pesoContenedorRaw, $pesoReglamentarioRaw = 22): array
    {
        if (is_null($pesoContenedorRaw) || trim((string) $pesoContenedorRaw) === '') {
            throw new \InvalidArgumentException(
                'El Peso de Contenedor es obligatorio y debe expresarse en toneladas (máximo ' . self::MAX_PESO_CONTENEDOR_TON . ' toneladas).'
            );
        }

        $pesoLimpio = str_replace(',', '', trim((string) $pesoContenedorRaw));
        if (!is_numeric($pesoLimpio)) {
            throw new \InvalidArgumentException(
                'El Peso de Contenedor debe ser un valor numérico válido en toneladas.'
            );
        }

        $pesoContenedor = round((float) $pesoLimpio, 2);
        if ($pesoContenedor <= 0 || $pesoContenedor > self::MAX_PESO_CONTENEDOR_TON) {
            throw new \InvalidArgumentException(
                'El Peso de Contenedor debe expresarse en toneladas (mayor a 0 y máximo ' . self::MAX_PESO_CONTENEDOR_TON . ' toneladas). Verifique que no esté capturando kilogramos.'
            );
        }

        $reglamentarioLimpio = str_replace(',', '', trim((string) ($pesoReglamentarioRaw ?? 22)));
        $pesoReglamentario = (is_numeric($reglamentarioLimpio) && (float) $reglamentarioLimpio > 0)
            ? (float) $reglamentarioLimpio
            : 22.0;

        $sobrepeso = $pesoContenedor > $pesoReglamentario
            ? round($pesoContenedor - $pesoReglamentario, 2)
            : 0.0;

        return [
            'peso_contenedor' => $pesoContenedor,
            'peso_reglamentario' => $pesoReglamentario,
            'sobrepeso' => $sobrepeso,
        ];
    }
    /**
     * Consulta unificada de cotizaciones / viajes.
     * Soporta filtrado por empresa (internos), id_cliente (externos), estatus, estatus_planeacion, rango de fechas y exclusión de locales.
     *
     * @param string|null $estatusSearch
     * @param int|null $estatus_planeacion
     * @param int|null $validarNoplaneadas
     * @param int|null $idCliente
     * @param string|null $fechaInicio
     * @param string|null $fechaFin
     * @param bool $excluirLocales
     * @return \Illuminate\Support\Collection
     */
    public function obtenerCotizacionesparametros(
        $estatusSearch = 'Aprobada',
        $estatus_planeacion = null,
        $validarNoplaneadas = null,
        $idCliente = null,
        $fechaInicio = null,
        $fechaFin = null,
        $excluirLocales = false
    ) {
        $cotizacionesQuery = Cotizaciones::query();

        // 1. Filtrado de Cliente vs Empresa
        if (!is_null($idCliente)) {
            // Si viene idCliente (modo cliente externo / mis-viajes), se filtra por id_cliente y NO por id_empresa
            $cotizacionesQuery->where('id_cliente', $idCliente);
        } else {
            // Modo interno (cotizaciones/index): se filtra por empresa del usuario autenticado si aplica
            if (auth()->check()) {
                $ID_EMPRESA = auth()->user()->id_empresa ?? 0;
                if ($ID_EMPRESA != 0) {
                    $cotizacionesQuery->where('id_empresa', $ID_EMPRESA);
                }
            }
        }

        // 2. Filtro de estatus (si no es nulo ni 'all')
        if (!is_null($estatusSearch) && $estatusSearch !== 'all') {
            $cotizacionesQuery->where('estatus', $estatusSearch);
        }

        // 3. Filtros de planeación
        if (!is_null($estatus_planeacion) && is_null($validarNoplaneadas)) {
            $cotizacionesQuery->where('estatus_planeacion', $estatus_planeacion);
        }

        if ($validarNoplaneadas == 1) {
            $cotizacionesQuery->where(function ($q) {
                $q->where('estatus_planeacion', 0)
                  ->orWhereNull('estatus_planeacion');
            });
        }

        // 4. Exclusión de viajes locales si se requiere
        if ($excluirLocales) {
            $cotizacionesQuery->whereIn('tipo_viaje_seleccion', ['foraneo', 'local_to_foraneo']);
        }

        // 4b. En modo empresa interna, ocultar viajes local_to_foraneo que aún no tienen transportista foráneo asignado
        // (clientes autónomos con permiso mec-elegir-proveedor que aún no asignan empresa/transportista foráneo)
        if (is_null($idCliente)) {
            $cotizacionesQuery->where(function ($q) {
                $q->where('tipo_viaje_seleccion', '!=', 'local_to_foraneo')
                  ->orWhereNull('tipo_viaje_seleccion')
                  ->orWhere(function ($q2) {
                      $q2->whereNotNull('id_proveedor')
                         ->where('id_proveedor', '>', 0);
                  });
            });
        }

        // 5. Excluir siempre contenedores secundarios directos
        $cotizacionesQuery->where(function ($q) {
            $q->where('jerarquia', '!=', 'Secundario')
              ->orWhereNull('jerarquia');
        });

        // 6. Filtro opcional por rango de fechas en fecha_entrega
        if (!empty($fechaInicio) && !empty($fechaFin)) {
            $cotizacionesQuery->whereBetween('fecha_entrega', [$fechaInicio, $fechaFin]);
        }

        // 7. Filtro por proveedor si el usuario interno pertenece a proveedores
        if (is_null($idCliente) && auth()->check()) {
            $userProveedores = User::find(auth()->user()->id);
            if ($userProveedores && $userProveedores->proveedores()->exists()) {
                $cotizacionesQuery->whereIn(
                    'id_proveedor',
                    $userProveedores->proveedores()->pluck('proveedor_id')
                );
            }
        }

        // 8. Eager loading
        $cotizacionesQuery->orderBy('created_at', 'desc')
            ->with([
                'cliente',
                'subcliente',
                'DocCotizacion.Asignaciones',
                'Empresa',
                'Proveedor'
            ])
            ->withExists([
                'costosViajes as tiene_costos' => fn ($q) => $q->tieneValores()
            ]);

        $cotizaciones = $cotizacionesQuery->get();

        return $cotizaciones->map(function ($cotizacion) {
            $doc = $cotizacion->DocCotizacion;
            $contenedor = $doc ? $doc->num_contenedor : 'N/A';

            // Flags de documentos
            $docCCP = $doc ? !empty($doc->doc_ccp) : false;
            $doda = $doc ? !empty($doc->doda) : false;
            $boletaLiberacion = $doc ? !empty($doc->boleta_liberacion) : false;
            $boletaVacio = !empty($cotizacion->img_boleta) || ($doc && !empty($doc->boleta_vacio) && $doc->boleta_vacio === 'si');
            $docEir = $doc ? !empty($doc->doc_eir) : false;
            $fotoPatio = $doc ? !empty($doc->foto_patio) : false;
            $boletaPatio = $doc ? !empty($doc->boleta_patio) : false;
            $cartaPortepdf = !empty($cotizacion->carta_porte);
            $carta_porte_xml = !empty($cotizacion->carta_porte_xml);

            $tipo = "Sencillo";
            $numAutorizacion = $doc ? ($doc->num_autorizacion ?? '') : '';
            $pesoContenedor = $cotizacion->peso_contenedor;

            // Si es tipo Full, concatenar contenedor secundario
            if (!is_null($cotizacion->referencia_full)) {
                $secundaria = Cotizaciones::where('referencia_full', $cotizacion->referencia_full)
                    ->where('jerarquia', 'Secundario')
                    ->with('DocCotizacion.Asignaciones')
                    ->first();

                if ($secundaria && $secundaria->DocCotizacion) {
                    $docCCP = ($docCCP && !empty($secundaria->DocCotizacion->doc_ccp));
                    $doda = ($doda && !empty($secundaria->DocCotizacion->doda));
                    $docEir = ($docEir && !empty($secundaria->DocCotizacion->doc_eir));
                    $boletaLiberacion = ($boletaLiberacion && !empty($secundaria->DocCotizacion->boleta_liberacion));
                    $cartaPortepdf = ($cartaPortepdf && !empty($secundaria->carta_porte));
                    $carta_porte_xml = ($carta_porte_xml && !empty($secundaria->carta_porte_xml));
                    $boletaVacio = ($boletaVacio && (!empty($secundaria->img_boleta) || ($secundaria->DocCotizacion && !empty($secundaria->DocCotizacion->boleta_vacio) && $secundaria->DocCotizacion->boleta_vacio === 'si')));
                    $fotoPatio = ($fotoPatio && !empty($secundaria->foto_patio));
                    $contenedor .= ' ' . $secundaria->DocCotizacion->num_contenedor;
                    if (!empty($secundaria->DocCotizacion->num_autorizacion)) {
                        $numAutorizacion = trim($numAutorizacion . ' ' . $secundaria->DocCotizacion->num_autorizacion);
                    }
                    if (!empty($secundaria->peso_contenedor)) {
                        $pesoContenedor .= ' / ' . $secundaria->peso_contenedor;
                    }
                }

                $tipo = "Full";
            }

            // Estatus mapeado
            $estatusMapeado = $cotizacion->estatus;
            if ($cotizacion->estatus == "NO ASIGNADA" || $cotizacion->estatus == "Pendiente") {
                $esPorAsignar = false;
                if (empty($cotizacion->id_proveedor)) {
                    $esPorAsignar = true;
                } elseif ($cotizacion->Proveedor) {
                    $provNombre = strtolower($cotizacion->Proveedor->nombre ?? $cotizacion->Proveedor->razon_social ?? '');
                    $tipoViajeProv = strtolower($cotizacion->Proveedor->tipo_viaje ?? '');
                    if ($tipoViajeProv === 'local' || str_contains($provNombre, 'xyz') || str_contains($provNombre, 'sin asignacion')) {
                        $esPorAsignar = true;
                    }
                }

                if ($esPorAsignar) {
                    $estatusMapeado = "Por Asignar";
                } else {
                    $estatusMapeado = "Viaje solicitado";
                }
            } elseif ($cotizacion->estatus == "Aprobada" && $cotizacion->estatus_planeacion == 1) {
                $estatusMapeado = "Planeado";
            }

            // Nombre transportista
            $transportistaNombre = 'N/A';
            if ($cotizacion->Proveedor) {
                $transportistaNombre = $cotizacion->Proveedor->razon_social ?? $cotizacion->Proveedor->nombre ?? 'Proveedor';
            } elseif ($cotizacion->Empresa) {
                $transportistaNombre = $cotizacion->Empresa->nombre ?? 'Empresa';
            }

            return [
                'id' => $cotizacion->id,
                'cliente' => optional($cotizacion->cliente)->nombre ?? 'N/A',
                'subcliente' => optional($cotizacion->subcliente)->nombre ?? 'N/A',
                'origen' => $cotizacion->origen,
                'Origen' => $cotizacion->origen,
                'destino' => $cotizacion->destino,
                'Destino' => $cotizacion->destino,
                'proveedor' => optional($cotizacion->Proveedor)->nombre ?? optional($cotizacion->Proveedor)->razon_social ?? 'N/A',
                'id_proveedor' => $cotizacion->id_proveedor,
                'contenedor' => $contenedor,
                'NumContenedor' => $contenedor,
                'labelContenedor' => $doc ? $doc->num_contenedor : 'N/A',
                'estatus' => $cotizacion->estatus,
                'Estatus' => $estatusMapeado,
                'coordenadas' => optional($doc?->Asignaciones)->id ? 'Ver' : '',
                'id_asignacion' => optional($doc?->Asignaciones)->id,
                'edit_url' => route('edit.cotizaciones', $cotizacion->id),
                'tipo' => $tipo,
                'referencia_full' => $cotizacion->referencia_full,
                'peso_contenedor' => $pesoContenedor,
                'Peso' => $pesoContenedor,
                'fecha_entrega' => !empty($cotizacion->fecha_entrega) ? Carbon::parse($cotizacion->fecha_entrega)->format('Y-m-d') : '',
                'bloque_hora_i' => $cotizacion->bloque_hora_i ?? '',
                'bloque_hora_f' => $cotizacion->bloque_hora_f ?? '',
                'bloque_hora_i_local' => $cotizacion->bloque_hora_i_local ?? '',
                'bloque_hora_f_local' => $cotizacion->bloque_hora_f_local ?? '',
                'terminal' => $doc ? ($doc->terminal ?? '') : '',
                'confirmacion_sello' => (bool)$cotizacion->confirmacion_sello,
                'observaciones' => $cotizacion->observaciones ?? '',
                'num_autorizacion' => $numAutorizacion,
                'tipo_viaje_seleccion' => $cotizacion->tipo_viaje_seleccion,
                'tamano' => $cotizacion->tamano,
                'precio_viaje' => $cotizacion->precio_viaje,
                'direccion_entrega' => $cotizacion->direccion_entrega,
                'total' => $cotizacion->total,
                'estatus_planeacion' => $cotizacion->estatus_planeacion,
                'valores' => $cotizacion->tiene_costos,
                // Campos requeridos por módulo de cliente / documentación
                'BoletaLiberacion' => $boletaLiberacion,
                'DODA' => $doda,
                'foto_patio' => $fotoPatio,
                'FormatoCartaPorte' => $docCCP,
                'PreAlta' => $boletaVacio,
                'BoletaPatio' => $boletaPatio,
                'docEir' => $docEir,
                'cartaPortepdf' => $cartaPortepdf,
                'carta_porte_xml' => $carta_porte_xml,
                'FechaSolicitud' => Carbon::parse($cotizacion->created_at)->format('Y-m-d'),
                'transportista' => $transportistaNombre,
                'convertido_local' => $cotizacion->tipo_viaje_seleccion === 'local',
            ];
        });
    }

    /**
     * Reutilizador específico para clientes externos (mis-viajes / documentacion).
     */
    public function getContenedoresCliente($idCliente, $fechaInicio = null, $fechaFin = null, $estatusSearch = null)
    {
        return $this->obtenerCotizacionesparametros(
            $estatusSearch = $estatusSearch,
            $estatus_planeacion = null,
            $validarNoplaneadas = null,
            $idCliente = $idCliente,
            $fechaInicio = $fechaInicio,
            $fechaFin = $fechaFin,
            true // $excluirLocales
        );
    }





    /**
     * Get operator files by container number(s).
     *
     * @param string $numContenedor
     * @return array
     */
    public function getOperatorFilesByContenedor($numContenedor)
    {
        $numContenedor = preg_replace('/\s+/', '*', $numContenedor);
        $contenedores = explode('*', $numContenedor);
        $filesList = [];
        $uniquePaths = [];

        foreach ($contenedores as $cont) {
            $contenedor = DocumCotizacion::where('num_contenedor', $cont)->first();
            if ($contenedor) {
                $asignacion = Asignaciones::where('id_contenedor', $contenedor->id)->first();
                if ($asignacion) {
                    $idAsignacion = $asignacion->id;

                    // Retrieve operator files from BitacoraViajeOperador
                    $bitacoras = BitacoraViajeOperador::where('id_asignacion', $idAsignacion)->get();
                    foreach ($bitacoras as $bitacora) {
                        // 1. Start trip / loading photos
                        if (!empty($bitacora->fotos_carga)) {
                            $decodedCarga = json_decode($bitacora->fotos_carga, true);
                            if (is_string($decodedCarga)) {
                                $decodedCarga = [$decodedCarga];
                            } elseif (!is_array($decodedCarga)) {
                                $decodedCarga = [$bitacora->fotos_carga];
                            }
                            foreach ($decodedCarga as $path) {
                                if (is_string($path) && !empty(trim($path)) && !isset($uniquePaths[$path])) {
                                    $uniquePaths[$path] = 'Evidencia de Carga';
                                }
                            }
                        }
                        // 2. Container opening photos
                        if (!empty($bitacora->fotos_apertura)) {
                            $decodedApertura = json_decode($bitacora->fotos_apertura, true);
                            if (is_string($decodedApertura)) {
                                $decodedApertura = [$decodedApertura];
                            } elseif (!is_array($decodedApertura)) {
                                $decodedApertura = [$bitacora->fotos_apertura];
                            }
                            foreach ($decodedApertura as $path) {
                                if (is_string($path) && !empty(trim($path)) && !isset($uniquePaths[$path])) {
                                    $uniquePaths[$path] = 'Apertura de Contenedor';
                                }
                            }
                        }
                        // 3. End trip / delivery photos
                        if (!empty($bitacora->fotos_fin)) {
                            $decodedFin = json_decode($bitacora->fotos_fin, true);
                            if (is_string($decodedFin)) {
                                $decodedFin = [$decodedFin];
                            } elseif (!is_array($decodedFin)) {
                                $decodedFin = [$bitacora->fotos_fin];
                            }
                            foreach ($decodedFin as $path) {
                                if (is_string($path) && !empty(trim($path)) && !isset($uniquePaths[$path])) {
                                    $uniquePaths[$path] = 'Conclusión de Viaje';
                                }
                            }
                        }
                    }
                }
            }
        }

        foreach ($uniquePaths as $relativePath => $labelTipo) {
            $relativePath = ltrim($relativePath, '/');
            $fullPath = public_path($relativePath);
            if (file_exists($fullPath)) {
                $filesList[] = [
                    'name' => basename($relativePath),
                    'url' => asset($relativePath),
                    'size' => round(filesize($fullPath) / 1024, 2) . ' KB',
                    'date' => date("d/m/Y H:i:s", filemtime($fullPath)),
                    'tipo' => $labelTipo
                ];
            }
        }

        return $filesList;
    }

    /**
     * Contabiliza automáticamente la provisión del flete por viaje concluido (PROVISION_VIAJE).
     */
    public function contabilizarProvisionViaje(Cotizaciones $cotizacion): ?\App\Models\Poliza
    {
        return DB::transaction(function () use ($cotizacion) {
            // Bloqueo pesimista sobre la cotización para evitar pólizas duplicadas por doble clic / concurrencia
            Cotizaciones::where('id', $cotizacion->id)->lockForUpdate()->first();

            // Regla de Negocio para viajes Full:
            // La cotización Secundaria comparte tracto y viaja en conjunto; la deuda y facturación
            // comercial se centraliza en la cotización Principal. La secundaria no se provisiona para evitar doble ingreso y saldo falso en CxC.
            if ($cotizacion->jerarquia === 'Secundario') {
                \App\Models\Poliza::where('origen_tipo', 'cotizacion')
                    ->where('origen_id', $cotizacion->id)
                    ->delete();
                return null;
            }

            $cotizacion->loadMissing(['cliente', 'DocCotizacion.Asignaciones']);

            $precioViaje = (float) ($cotizacion->total ?? 0);
            if ($precioViaje <= 0) {
                $precioViaje = (float) ($cotizacion->precio_viaje ?? 0)
                    + (float) ($cotizacion->burreo ?? 0)
                    + (float) ($cotizacion->maniobra ?? 0)
                    + (float) ($cotizacion->estadia ?? 0)
                    + (float) ($cotizacion->otro ?? 0);
            }

            // Si es Principal de un viaje Full, sumarle el importe de la cotización secundaria
            if (!empty($cotizacion->referencia_full) && $cotizacion->jerarquia === 'Principal') {
                $secundarias = Cotizaciones::where('referencia_full', $cotizacion->referencia_full)
                    ->where('jerarquia', 'Secundario')
                    ->where('id', '!=', $cotizacion->id)
                    ->get();
                foreach ($secundarias as $sec) {
                    $montoSec = (float) ($sec->total ?? 0);
                    if ($montoSec <= 0) {
                        $montoSec = (float) ($sec->precio_viaje ?? 0)
                            + (float) ($sec->burreo ?? 0)
                            + (float) ($sec->maniobra ?? 0)
                            + (float) ($sec->estadia ?? 0)
                            + (float) ($sec->otro ?? 0);
                    }
                    $precioViaje += $montoSec;
                }
            }

            if ($precioViaje <= 0) {
                return null;
            }

            // Buscar tractocamión imputado
            $camionId = null;
            $doc = $cotizacion->DocCotizacion;
            if ($doc && $doc->Asignaciones && $doc->Asignaciones->id_camion) {
                $camionId = $doc->Asignaciones->id_camion;
            }

            // Resolver referencia de contenedor(es) incluyendo pareja de Full si aplica
            $contenedor = $doc?->num_contenedor;
            if (!empty($cotizacion->referencia_full)) {
                $secundaria = Cotizaciones::where('referencia_full', $cotizacion->referencia_full)
                    ->where('jerarquia', 'Secundario')
                    ->with('DocCotizacion')
                    ->first();
                $contSec = $secundaria?->DocCotizacion?->num_contenedor;
                if ($contSec && $contenedor) {
                    $contenedor = "{$contenedor} / {$contSec}";
                } elseif ($contSec) {
                    $contenedor = $contSec;
                }
            }

            $polizaService = app(\App\Services\PolizaService::class);

            // Eliminar previas si existían para evitar duplicidad
            \App\Models\Poliza::where('origen_tipo', 'cotizacion')
                ->where('origen_id', $cotizacion->id)
                ->get()
                ->each(function ($pol) {
                    $pol->delete();
                });

            $fecha = !empty($cotizacion->fecha_entrega)
                ? Carbon::parse($cotizacion->fecha_entrega)->format('Y-m-d')
                : (!empty($doc?->Asignaciones?->fehca_inicio_guard)
                    ? Carbon::parse($doc->Asignaciones->fehca_inicio_guard)->format('Y-m-d')
                    : ($cotizacion->created_at ? $cotizacion->created_at->format('Y-m-d') : now()->format('Y-m-d')));

            $conceptoDetalle = 'Provisión viaje #' . $cotizacion->id . ($contenedor ? " [{$contenedor}]" : '') . ' Cliente: ' . ($cotizacion->cliente?->nombre ?? 'N/A');

            $asientoData = $polizaService->resolverAsientoPorEvento('PROVISION_VIAJE', null, $cotizacion->id_empresa ?? 1, [
                'id_cliente'  => $cotizacion->id_cliente,
                'id_equipo'   => $camionId,
                'monto'       => $precioViaje,
                'fecha'       => $fecha,
                'concepto'    => $conceptoDetalle,
                'referencia'  => $contenedor ?: ('VIAJE_' . $cotizacion->id),
                'origen_tipo' => 'cotizacion',
                'origen_id'   => $cotizacion->id,
            ]);

            return $polizaService->crearPoliza($asientoData);
        });
    }

    /**
     * Contabiliza el cobro al cliente por el flete del viaje (COBRO_CXC).
     */
    public function contabilizarCobroCliente(Cotizaciones $cotizacion, float $monto, int $bancoId, string $fecha): ?\App\Models\Poliza
    {
        return DB::transaction(function () use ($cotizacion, $monto, $bancoId, $fecha) {
            if ($monto <= 0) {
                return null;
            }

            $cotizacion->loadMissing(['cliente', 'DocCotizacion.Asignaciones']);
            $camionId = null;
            $doc = $cotizacion->DocCotizacion;
            if ($doc && $doc->Asignaciones && $doc->Asignaciones->id_camion) {
                $camionId = $doc->Asignaciones->id_camion;
            }

            $polizaService = app(\App\Services\PolizaService::class);

            // Resolver referencia de contenedor(es) incluyendo pareja de Full si aplica
            $contenedor = $doc?->num_contenedor;
            if (!empty($cotizacion->referencia_full)) {
                $secundaria = Cotizaciones::where('referencia_full', $cotizacion->referencia_full)
                    ->where('jerarquia', 'Secundario')
                    ->with('DocCotizacion')
                    ->first();
                $contSec = $secundaria?->DocCotizacion?->num_contenedor;
                if ($contSec && $contenedor) {
                    $contenedor = "{$contenedor} / {$contSec}";
                } elseif ($contSec) {
                    $contenedor = $contSec;
                }
            }

            $conceptoDetalle = 'Cobro CXC viaje #' . $cotizacion->id . ($contenedor ? " [{$contenedor}]" : '') . ' Cliente: ' . ($cotizacion->cliente?->nombre ?? 'N/A');

            $asientoData = $polizaService->resolverAsientoPorEvento('COBRO_CXC', null, $cotizacion->id_empresa ?? 1, [
                'id_equipo'          => $camionId,
                'monto'              => $monto,
                'fecha'              => $fecha,
                'concepto'           => $conceptoDetalle,
                'referencia'         => $contenedor ?: ('COBRO_' . $cotizacion->id),
                'cuenta_bancaria_id' => $bancoId,
                'origen_tipo'        => 'cotizacion_cobro',
                'origen_id'          => $cotizacion->id,
            ]);

            return $polizaService->crearPoliza($asientoData);
        });
    }

    /**
     * Obtiene los ejercicios / años disponibles a partir de cotizaciones en la base de datos,
     * garantizando cubrir dinámicamente hasta el año actual + 1 sin requerir ajustes manuales futuros.
     *
     * @return array
     */
    public function getPeriodosCotizaciones(): array
    {
        try {
            return Cache::remember('sgt_periodos_cotizaciones', 3600, function () {
                return $this->calcularPeriodosCotizaciones();
            });
        } catch (\Throwable $e) {
            return $this->calcularPeriodosCotizaciones();
        }
    }

    /**
     * Calcula los rangos de años y fechas basados en cotizaciones en BD.
     *
     * @return array
     */
    protected function calcularPeriodosCotizaciones(): array
    {
        $minYear = (int) (DB::table('cotizaciones')->min(DB::raw('YEAR(created_at)')) ?? 2024);
        $maxBd = (int) (DB::table('cotizaciones')->max(DB::raw('YEAR(created_at)')) ?? date('Y'));
        $maxYear = max($maxBd, (int) date('Y') + 1);

        $anios = [];
        for ($y = $maxYear; $y >= $minYear; $y--) {
            $anios[] = $y;
        }

        return [
            'ejercicio_ini_bd' => $minYear,
            'ejercicio_fin_bd' => $maxYear,
            'anios'            => $anios,
            'min_date'         => "{$minYear}-01-01",
            'max_date'         => "{$maxYear}-12-31",
        ];
    }

    /**
     * Resuelve o asocia el viaje (sencillo o full) a partir de una cotización,
     * garantizando que una cotización nunca tenga más de un id_viaje asignado.
     */
    public function resolverViajeDesdeRequest(string $tipoCotizacion, int $idCotizacion): Viajes
    {
        if (strcasecmp($tipoCotizacion, 'Full') === 0) {
            $referencia = Cotizaciones::find($idCotizacion)?->referencia_full;
            $cotizaciones = Cotizaciones::where('referencia_full', $referencia)
                ->orderByRaw("CASE WHEN jerarquia = 'Principal' THEN 0 ELSE 1 END")
                ->get();

            if ($cotizaciones->count() < 2) {
                throw new \DomainException('No es un viaje FULL válido (requiere al menos 2 contenedores vinculados).');
            }

            $cotizacionesIds = $cotizaciones->pluck('id')->toArray();
            $principal = $cotizaciones->firstWhere('jerarquia', 'Principal') ?? $cotizaciones->first();

            // 1. Reutilizar el viaje existente de la cotización Principal (o de cualquiera del grupo Full)
            $viajeExistente = $principal->viajes()
                ->orderByRaw("CASE WHEN estado = 'activo' THEN 0 ELSE 1 END")
                ->orderByRaw("CASE WHEN tipo = 'full' THEN 0 ELSE 1 END")
                ->first();

            if (!$viajeExistente) {
                $viajeExistente = Viajes::whereHas('cotizaciones', function ($q) use ($cotizacionesIds) {
                        $q->whereIn('cotizacion_id', $cotizacionesIds);
                    })
                    ->orderByRaw("CASE WHEN estado = 'activo' THEN 0 ELSE 1 END")
                    ->orderByRaw("CASE WHEN tipo = 'full' THEN 0 ELSE 1 END")
                    ->first();
            }

            if ($viajeExistente) {
                if ($viajeExistente->tipo !== 'full' || $viajeExistente->estado !== 'activo') {
                    $viajeExistente->update([
                        'tipo' => 'full',
                        'estado' => 'activo',
                    ]);
                }

                // Si alguna cotización del Full tenía otro viaje_id distinto (ej. de cuando era sencilla), limpiarlo
                $otrosViajesIds = DB::table('viajes_cotizacion')
                    ->whereIn('cotizacion_id', $cotizacionesIds)
                    ->where('viaje_id', '!=', $viajeExistente->id)
                    ->pluck('viaje_id')
                    ->unique();

                if ($otrosViajesIds->isNotEmpty()) {
                    DB::table('viajes_cotizacion')
                        ->whereIn('cotizacion_id', $cotizacionesIds)
                        ->whereIn('viaje_id', $otrosViajesIds)
                        ->delete();

                    Viajes::whereIn('id', $otrosViajesIds)
                        ->whereDoesntHave('cotizaciones')
                        ->update(['estado' => 'cancelado']);
                }

                $viajeExistente->cotizaciones()->syncWithoutDetaching($cotizacionesIds);

                return $viajeExistente;
            }

            $viaje = Viajes::create([
                'tipo' => 'full',
                'estado' => 'activo',
            ]);

            $viaje->cotizaciones()->syncWithoutDetaching($cotizacionesIds);

            return $viaje;
        }

        $cotizacion = Cotizaciones::findOrFail($idCotizacion);
        $viaje = $cotizacion->viajes()
            ->orderByRaw("CASE WHEN estado = 'activo' THEN 0 ELSE 1 END")
            ->first();

        if ($viaje) {
            // Si el viaje estaba compartido con otra cotización (ej. ex-Full separado),
            // verificar si otra cotización sigue usándolo
            $compartidoConOtra = DB::table('viajes_cotizacion')
                ->where('viaje_id', $viaje->id)
                ->where('cotizacion_id', '!=', $cotizacion->id)
                ->exists();

            if (!$compartidoConOtra) {
                if ($viaje->tipo !== 'sencillo' || $viaje->estado !== 'activo') {
                    $viaje->update([
                        'tipo' => 'sencillo',
                        'estado' => 'activo',
                    ]);
                }

                // Limpiar cualquier otro registro duplicado en viajes_cotizacion para esta cotización
                DB::table('viajes_cotizacion')
                    ->where('cotizacion_id', $cotizacion->id)
                    ->where('viaje_id', '!=', $viaje->id)
                    ->delete();

                return $viaje;
            }

            // Si estaba compartido con otra cotización tras separar un Full, desvincular esta antes de crear su viaje individual
            DB::table('viajes_cotizacion')
                ->where('cotizacion_id', $cotizacion->id)
                ->delete();
        }

        $viaje = Viajes::create([
            'tipo' => 'sencillo',
            'estado' => 'activo',
        ]);

        $viaje->cotizaciones()->syncWithoutDetaching([$cotizacion->id]);

        return $viaje;
    }

    /**
     * Registra una cotización individual tradicional.
     */
    public function storeCotizacion(array $data, int $idEmpresa, $user): Cotizaciones
    {
        $datosPeso = $this->validarYCalcularPesoSobrepeso(
            $data['peso_contenedor'] ?? null,
            $data['peso_reglamentario'] ?? 22
        );

        return DB::transaction(function () use ($data, $idEmpresa, $user, $datosPeso) {
            if (!empty($data['num_contenedor'])) {
                $numContenedor = str_replace(' ', '', $data['num_contenedor']);
                $contenedorExistente = DocumCotizacion::where('num_contenedor', $numContenedor)->first();
                if ($contenedorExistente) {
                    throw new \DomainException("El contenedor {$numContenedor} ya existe en el sistema.");
                }
            } else {
                $numContenedor = '';
            }

            $total = !empty($data['total']) ? floatval(str_replace(',', '', $data['total'])) : 0.0;
            $empresaFinal = !empty($data['id_proveedor']) ? (int) $data['id_proveedor'] : $idEmpresa;

            $cotizacion = new Cotizaciones();
            $cotizacion->id_cliente = $data['id_cliente'] ?? null;
            $cotizacion->id_subcliente = $data['id_subcliente'] ?? null;
            $cotizacion->origen = $data['origen'] ?? null;
            $cotizacion->destino = $data['destino'] ?? null;
            $cotizacion->tamano = $data['tamano'] ?? null;
            $cotizacion->peso_contenedor = $datosPeso['peso_contenedor'];
            $cotizacion->otro = $data['otro'] ?? null;
            $cotizacion->fecha_modulacion = $data['fecha_modulacion'] ?? null;
            $cotizacion->fecha_entrega = $data['fecha_entrega'] ?? null;
            $cotizacion->iva = $data['iva'] ?? null;
            $cotizacion->retencion = $data['retencion'] ?? null;
            $cotizacion->peso_reglamentario = $data['peso_reglamentario'] ?? $datosPeso['peso_reglamentario'];
            $cotizacion->precio_sobre_peso = $data['precio_sobre_peso'] ?? null;
            $cotizacion->sobrepeso = $datosPeso['sobrepeso'];
            $cotizacion->estatus = !empty($data['uuid']) ? 'Documentos Faltantes' : 'Pendiente';
            $cotizacion->precio_viaje = $data['precio_viaje'] ?? 0;
            $cotizacion->burreo = $data['burreo'] ?? 0;
            $cotizacion->maniobra = $data['maniobra'] ?? 0;
            $cotizacion->estadia = $data['estadia'] ?? 0;
            $cotizacion->base_factura = $data['base_factura'] ?? null;
            $cotizacion->base_taref = $data['base_taref'] ?? null;
            $cotizacion->recinto_clientes = $data['recinto_clientes'] ?? null;
            $cotizacion->precio_tonelada = 0;
            $cotizacion->total = $total;
            $cotizacion->restante = $total;
            $cotizacion->estatus_pago = '0';
            $cotizacion->origen_captura = $data['origen_captura'] ?? null;
            $cotizacion->user_id = $user->id;
            $cotizacion->direccion_entrega = $data['direccion_entrega'] ?? null;
            $cotizacion->latitud = $data['latitud'] ?? null;
            $cotizacion->longitud = $data['longitud'] ?? null;
            $cotizacion->direccion_mapa = $data['direccion_mapa'] ?? null;
            if (array_key_exists('id_proveedor', $data) && !empty($data['id_transportista'])) {
                $cotizacion->id_proveedor = $data['id_transportista'];
            }
            $cotizacion->id_empresa = $empresaFinal;
            $cotizacion->save();

            $docCot = new DocumCotizacion();
            $docCot->id_cotizacion = $cotizacion->id;
            $docCot->num_contenedor = $numContenedor;
            $docCot->id_empresa = $empresaFinal;
            $docCot->save();

            // Generar carta porte PDF si procede
            if (!$user->can('mec-ocultar_datos_facturacion')) {
                $cotizacion->sat_uso_cfdi_id = $data['id_uso_cfdi'] ?? null;
                $cotizacion->sat_forma_pago_id = $data['id_forma_pago'] ?? null;
                $cotizacion->sat_metodo_pago_id = $data['id_metodo_pago'] ?? null;
                $cotizacion->direccion_recinto = $data['direccion_recinto'] ?? null;
                $cotizacion->uso_recinto = ($data['text_recinto'] ?? '') === 'recinto-si' ? 1 : 0;
                $cotizacion->cp_fraccion = $data['cp_fraccion'] ?? null;
                $cotizacion->cp_clave_sat = $data['cp_clave_sat'] ?? null;
                $cotizacion->cp_pedimento = $data['cp_pedimento'] ?? null;
                $cotizacion->cp_clase_ped = $data['cp_clase_pedimento'] ?? null;
                $cotizacion->cp_cantidad = $data['cp_cantidad'] ?? null;
                $cotizacion->cp_valor = $data['cp_valor'] ?? null;
                $cotizacion->cp_moneda = $data['cp_moneda_valor'] ?? null;
                $cotizacion->cp_contacto_entrega = $data['cp_contacto_entrega'] ?? null;
                $cotizacion->cp_fecha_tentativa_entrega = $data['cp_fecha_tentativa_entrega'] ?? null;
                $cotizacion->cp_hora_tentativa_entrega = $data['cp_hora_tentativa_entrega'] ?? null;
                $cotizacion->cp_comentarios = $data['cp_comentarios'] ?? null;
                $cotizacion->save();

                if (!empty($numContenedor)) {
                    $subCliente = Subclientes::find($cotizacion->id_subcliente);
                    $pathDir = public_path("cotizaciones/cotizacion{$cotizacion->id}");
                    if (!File::exists($pathDir)) {
                        File::makeDirectory($pathDir, 0755, true);
                    }
                    $filePath = "{$pathDir}/formato_carta_porte_{$numContenedor}.pdf";
                    try {
                        $pdf = Pdf::loadView('cotizaciones.carta_porte_pdf', [
                            'cotizaciones' => $cotizacion,
                            'cotizacion' => $cotizacion,
                            'numContenedor' => $numContenedor,
                            'subCliente' => $subCliente,
                        ]);
                        $pdf->save($filePath);

                        if (File::exists($filePath)) {
                            $docCot->ccp = 'si';
                            $docCot->doc_ccp = "formato_carta_porte_{$numContenedor}.pdf";
                            $docCot->save();
                        }
                    } catch (\Throwable $ePdf) {
                        Log::channel('daily')->warning('No se pudo generar formato carta porte PDF al guardar cotización: ' . $ePdf->getMessage());
                    }
                }
            }

            return $cotizacion;
        });
    }

    /**
     * Modifica el estatus de una cotización respetando la jerarquía de avance de operaciones.
     */
    public function updateEstatusCotizacion(int $id, string $newEstatus, $user): array
    {
        $cotizacion = Cotizaciones::findOrFail($id);

        $statusWeights = [
            'Pendiente' => 1,
            'Documentos Faltantes' => 1,
            'Aprobada' => 2,
            'Planeada' => 3,
            'Cancelada' => 4,
        ];

        $currentEstatusName = $cotizacion->estatus;
        if ($currentEstatusName == 'Aprobada' && $cotizacion->estatus_planeacion == 1) {
            $currentEstatusName = 'Planeada';
        }

        if ($currentEstatusName === 'Planeada') {
            throw new \DomainException('No se puede cambiar el estatus de una cotización ya planeada. Debe anular la planeación primero desde el tablero.');
        }

        if ($currentEstatusName === 'Cancelada' && !in_array($newEstatus, ['Cancelada', 'Aprobada'])) {
            throw new \DomainException('De una cotización cancelada solo se puede cambiar el estatus a Aprobada.');
        }

        $currentWeight = $statusWeights[$currentEstatusName] ?? 0;
        $newWeight = $statusWeights[$newEstatus] ?? 0;
        $isCancelledToApproved = ($currentEstatusName === 'Cancelada' && $newEstatus === 'Aprobada');

        if ($newWeight < $currentWeight && !$isCancelledToApproved) {
            throw new \DomainException("No se puede cambiar el estatus hacia atrás (de {$currentEstatusName} a {$newEstatus}).");
        }

        $cotizacion->estatus = $newEstatus;
        $cotizacion->estatus_planeacion = null;
        $cotizacion->save();

        if (in_array($newEstatus, ['Cancelada', 'Pendiente'])) {
            if ($cotizacion->DocCotizacion && $cotizacion->DocCotizacion->Asignaciones) {
                $asignacion = $cotizacion->DocCotizacion->Asignaciones;
                $asignacion->fecha_inicio = null;
                $asignacion->fecha_fin = null;
                $asignacion->save();
            }
        }

        return ['success' => true, 'message' => 'Estatus actualizado correctamente.'];
    }

    /**
     * Normaliza los IDs de viajes asegurando compatibilidad con arrays simples o estructurados.
     */
    private function normalizarIdsViajes(array $viajes): array
    {
        return collect($viajes)->map(function ($item) {
            if (is_array($item)) {
                return $item['id'] ?? null;
            }
            if (is_object($item)) {
                return $item->id ?? null;
            }
            return $item;
        })->filter()->values()->toArray();
    }

    /**
     * Convierte dos o más cotizaciones en un viaje FULL unificado.
     */
    public function convertirFull(array $viajes, $user): array
    {
        $ids = $this->normalizarIdsViajes($viajes);

        $estatus = Cotizaciones::whereIn('id', $ids)->pluck('estatus')->unique();
        if ($estatus->count() > 1) {
            throw new \DomainException('Los viajes seleccionados deben tener el mismo estatus para poder convertirlos a Full.');
        }

        $viajesExistentes = Cotizaciones::whereIn('id', $ids)
            ->whereNotNull('referencia_full')
            ->pluck('id')
            ->toArray();

        if (count($viajesExistentes) > 0) {
            throw new \DomainException('Los siguientes viajes ya pertenecen a un viaje Full: ' . implode(', ', $viajesExistentes));
        }

        $fullUUID = Common::generarUuidV4();

        DB::transaction(function () use ($ids, $fullUUID) {
            for ($x = 0; $x < sizeof($ids); $x++) {
                $jerarquia = ($x == 0) ? 'Principal' : 'Secundario';
                Cotizaciones::where('id', $ids[$x])->update([
                    'tipo_viaje' => 'Full',
                    'referencia_full' => $fullUUID,
                    'jerarquia' => $jerarquia,
                ]);
            }
        });

        return [
            "Titulo" => "Proceso satisfactorio",
            "Mensaje" => "Se ha realizado la fusión de viajes a tipo Full",
            "TMensaje" => "success",
        ];
    }

    /**
     * Cancela la fusión de viajes Full y los regresa a modalidad sencilla.
     */
    public function cancelarFull(array $viajes, $user): array
    {
        $ids = $this->normalizarIdsViajes($viajes);
        $estatus = Cotizaciones::whereIn('id', $ids)->whereIn('estatus', ['Finalizado', 'Cancelada'])->pluck('estatus')->unique();

        if ($estatus->count() > 0) {
            throw new \DomainException('Los viajes seleccionados no pueden ser cancelados de tipo Full porque ya están Finalizados o Cancelados.');
        }

        DB::transaction(function () use ($ids) {
            for ($x = 0; $x < sizeof($ids); $x++) {
                Cotizaciones::where('id', $ids[$x])->update([
                    'tipo_viaje' => 'Sencillo',
                    'referencia_full' => null,
                    'jerarquia' => 'Principal',
                ]);
            }
        });

        return [
            "Titulo" => "Proceso satisfactorio",
            "Mensaje" => "Se ha cancelado la fusión de viajes Full",
            "TMensaje" => "success",
        ];
    }

    /**
     * Obtiene cotizaciones vinculadas por el UUID de referencia Full.
     */
    public function getCotizacionesFull(string $uuid): array
    {
        $uuid = trim($uuid);
        if (empty($uuid)) {
            return [];
        }

        return Cotizaciones::leftJoin('docum_cotizacion as d', 'cotizaciones.id', '=', 'd.id_cotizacion')
            ->where('referencia_full', '=', $uuid)
            ->orderBy('jerarquia')
            ->get()
            ->toArray();
    }

    /**
     * Convierte viajes locales en viajes foráneos.
     * Requiere que cada contenedor cuente con Boleta de Liberación y DODA para evitar que caiga a Documentos Faltantes.
     */
    public function convertirLocalForaneo(array $viajes, $user): array
    {
        $ids = $this->normalizarIdsViajes($viajes);

        if (empty($ids)) {
            return [
                "Titulo" => "Sin selección",
                "Mensaje" => "Seleccione al menos un contenedor para convertir a viaje foráneo.",
                "TMensaje" => "warning",
            ];
        }

        // Validar documentación obligatoria (Boleta de Liberación y DODA) antes de convertir
        $sinDocumentos = [];
        foreach ($ids as $id) {
            $cot = Cotizaciones::find($id);
            $doc = DocumCotizacion::where('id_cotizacion', $id)->first();
            $faltan = !$doc || blank($doc->boleta_liberacion) || blank($doc->doda);

            if (!$faltan && $cot && !empty($cot->referencia_full)) {
                $secundaria = Cotizaciones::where('referencia_full', $cot->referencia_full)
                    ->where('jerarquia', 'Secundario')
                    ->with('DocCotizacion')
                    ->first();
                $docSec = $secundaria?->DocCotizacion;
                if ($docSec && (blank($docSec->boleta_liberacion) || blank($docSec->doda))) {
                    $faltan = true;
                }
            }

            if ($faltan) {
                $sinDocumentos[] = $doc?->num_contenedor ?: "ID #{$id}";
            }
        }

        if (!empty($sinDocumentos)) {
            return [
                "Titulo" => "Documentos faltantes",
                "Mensaje" => "No es posible convertir a viaje foráneo sin DODA y Boleta de Liberación. Contenedores incompletos: " . implode(', ', $sinDocumentos),
                "TMensaje" => "warning",
            ];
        }

        $esClienteAutonomo = $user && method_exists($user, 'can') && $user->can('mec-elegir-proveedor');

        DB::transaction(function () use ($ids, $esClienteAutonomo) {
            foreach ($ids as $id) {
                $cotizacion = Cotizaciones::find($id);
                if ($cotizacion) {
                    $cotizacion->tipo_viaje_seleccion = "local_to_foraneo";
                    $cotizacion->en_patio = 0;
                    $cotizacion->estatus = "Pendiente";
                    $cotizacion->fecha_entrega = Carbon::now();

                    // Cliente autónomo: queda "Por Asignar" en Mis Viajes y oculto en Seguimiento → En Espera
                    // hasta que el cliente elija expresamente su empresa y transportista foráneo.
                    // Las columnas locales (empresa_local, transportista_local) se conservan intactas.
                    if ($esClienteAutonomo) {
                        $cotizacion->id_proveedor = null;
                    }

                    $cotizacion->save();

                    if ($esClienteAutonomo && !empty($cotizacion->referencia_full)) {
                        Cotizaciones::where('referencia_full', $cotizacion->referencia_full)
                            ->where('jerarquia', 'Secundario')
                            ->update(['id_proveedor' => null]);
                    }
                }
            }
        });

        return [
            "Titulo" => "Proceso satisfactorio",
            "Mensaje" => "Se ha realizado el proceso de conversión a viaje foráneo",
            "TMensaje" => "success",
        ];
    }

    /**
     * Revierte viajes convertidos a foráneo de regreso a modalidad local.
     */
    public function revertirForaneo(array $viajes, $user): array
    {
        $ids = $this->normalizarIdsViajes($viajes);

        DB::transaction(function () use ($ids) {
            foreach ($ids as $id) {
                $cotizacion = Cotizaciones::find($id);
                if ($cotizacion) {
                    $cotizacion->tipo_viaje_seleccion = "local";
                    $cotizacion->en_patio = 1;
                    $cotizacion->estatus = "Documentos Faltantes";
                    $cotizacion->fecha_entrega = null;
                    $cotizacion->save();
                }
            }
        });

        return [
            "Titulo" => "Proceso satisfactorio",
            "Mensaje" => "Se ha revertido el proceso a viaje local",
            "TMensaje" => "success",
        ];
    }

    /**
     * Asigna o cambia la empresa responsable de una cotización.
     */
    public function cambiarEmpresa(int $idCotizacion, int $idEmpresaNueva, $user): void
    {
        DB::transaction(function () use ($idCotizacion, $idEmpresaNueva) {
            Cotizaciones::where('id', $idCotizacion)->update(['id_empresa' => $idEmpresaNueva]);
            DocumCotizacion::where('id_cotizacion', $idCotizacion)->update(['id_empresa' => $idEmpresaNueva]);
            Asignaciones::whereHas('contenedor', fn ($q) => $q->where('id_cotizacion', $idCotizacion))
                ->update(['id_empresa' => $idEmpresaNueva]);
        });
    }

    /**
     * Registra una cotización local.
     */
    public function storeLocal(array $data, int $idEmpresa, $user): array
    {
        return DB::transaction(function () use ($data, $idEmpresa, $user) {
            $numContenedor = preg_replace('/\s+/', '', (string) ($data['num_contenedor'] ?? ''));
            if ($numContenedor === '') {
                throw new \DomainException('Debe indicar el número de contenedor.');
            }

            if (DocumCotizacion::where('num_contenedor', $numContenedor)->exists()) {
                throw new \DomainException('El contenedor ya existe en la empresa.');
            }

            $datosPesoLocal = $this->validarYCalcularPesoSobrepeso($data['peso_contenedor'] ?? null, 22);

            $idEmpresaFinal = !empty($data['id_proveedor']) ? (int) $data['id_proveedor'] : $idEmpresa;
            $idTransportista = !empty($data['id_transportista']) ? (int) $data['id_transportista'] : null;
            $normalizarFecha = static function ($valor) {
                if ($valor === null) return null;
                $valor = trim((string) $valor);
                return $valor === '' || strtolower($valor) === 'null' ? null : $valor;
            };

            $cotizacion = Cotizaciones::create([
                'id_cliente' => $data['id_cliente'] ?? null,
                'id_empresa' => $idEmpresaFinal,
                'id_subcliente' => $data['id_subcliente'] ?? null,
                'id_proveedor' => $idTransportista,
                'cp_pedimento' => $data['num_pedimento'] ?? null,
                'cp_clase_ped' => $data['cp_clase_ped'] ?? null,
                'bloque' => $data['bloque'] ?? null,
                'bloque_hora_i' => $data['bloque_hora_i'] ?? null,
                'bloque_hora_f' => $data['bloque_hora_f'] ?? null,
                'bloque_local' => $data['bloque'] ?? null,
                'bloque_hora_i_local' => $data['bloque_hora_i'] ?? null,
                'bloque_hora_f_local' => $data['bloque_hora_f'] ?? null,
                'peso_reglamentario' => 22,
                'sobrepeso' => $datosPesoLocal['sobrepeso'],
                'origen' => $data['origen'] ?? null,
                'tamano' => $data['tamano'] ?? null,
                'peso_contenedor' => $datosPesoLocal['peso_contenedor'],
                'fecha_modulacion' => $data['fecha_modulacion'] ?? null,
                'origen_local' => $data['origen'] ?? null,
                'destino_local' => $data['destino'] ?? null,
                'costo_maniobra_local' => (float) ($data['Costomaniobra'] ?? 0),
                'estado_contenedor' => $data['estado_contenedor'] ?? '',
                'fecha_modulacion_local' => $data['fecha_modulacion'] ?? null,
                'empresa_local' => $idEmpresaFinal,
                'sub_cliente_local' => $data['id_subcliente'] ?? null,
                'transportista_local' => $idTransportista,
                'en_patio' => 1,
                'estatus' => 'Documentos Faltantes',
                'tipo_viaje_seleccion' => 'local',
                'puerto' => $data['puerto'] ?? '',
                'fecha_ingreso_puerto' => $data['fecha_ingreso_puerto'] ?? null,
                'fecha_salida_puerto' => $data['fecha_salida_puerto'] ?? null,
                'dias_estadia' => (int) ($data['dias_estadia'] ?? 0),
                'tarifa_estadia' => (float) ($data['tarifa_estadia'] ?? 0),
                'total_estadia' => (float) ($data['total_estadia'] ?? 0),
                'dias_pernocta' => (int) ($data['dias_pernocta'] ?? 0),
                'tarifa_pernocta' => (float) ($data['tarifa_pernocta'] ?? 0),
                'total_pernocta' => (float) ($data['total_pernocta'] ?? 0),
                'total_general' => (float) ($data['total_general'] ?? 0),
                'motivo_demora' => $data['motivo_demora'] ?? null,
                'liberado' => $data['liberado'] ?? 0,
                'fecha_liberacion' => $data['fecha_liberacion'] ?? null,
                'responsable' => 'Viaje local',
                'observaciones' => $data['observaciones'] ?? null,
                'nuevo_sello' => array_key_exists('nuevo_sello', $data) ? filter_var($data['nuevo_sello'], FILTER_VALIDATE_BOOLEAN) : null,
                'confirmacion_sello' => array_key_exists('confirmacion_sello', $data) ? filter_var($data['confirmacion_sello'], FILTER_VALIDATE_BOOLEAN) : null,
                'estatus_maniobra_id' => 4,
                'origen_captura' => $data['origen_captura'] ?? null,
                'user_id' => $user->id,
                'agente_aduanal' => $data['agente_aduanal'] ?? '',
                'estatus_pago' => '0',
            ]);

            BitacoraCotizacionesEstatus::create([
                'cotizaciones_id' => $cotizacion->id,
                'estatus_id' => 4,
                'user_id' => $user->id,
                'nota' => 'Creación de cotización local',
            ]);

            $naviera = $data['naviera_id'] ?? $data['naviera'] ?? null;
            $doc = DocumCotizacion::create([
                'id_cotizacion' => $cotizacion->id,
                'id_empresa' => $idEmpresaFinal,
                'num_contenedor' => $numContenedor,
                'terminal' => $data['terminal_local'] ?? null,
                'num_autorizacion' => $data['num_autorizacion'] ?? null,
                'boleta_liberacion' => $data['boleta_liberacion'] ?? null,
                'doda' => $data['doda'] ?? null,
                'num_boleta_liberacion' => $data['num_boleta_liberacion'] ?? null,
                'num_doda' => $data['num_doda'] ?? null,
                'num_carta_porte' => $data['num_carta_porte'] ?? null,
                'boleta_vacio' => $data['boleta_vacio'] ?? null,
                'fecha_boleta_vacio' => $data['fecha_boleta_vacio'] ?? null,
                'eir' => $data['eir'] ?? null,
                'doc_eir' => $data['doc_eir'] ?? null,
                'ccp' => $data['ccp'] ?? null,
                'doc_ccp' => $data['doc_ccp'] ?? null,
                'foto_patio' => $data['foto_patio'] ?? null,
                'boleta_patio' => $data['boleta_patio'] ?? null,
                'fecha_boleta_patio' => $data['fecha_boleta_patio'] ?? null,
                'cima' => $data['cima'] ?? 0,
                'cita_at' => $normalizarFecha($data['cita_at'] ?? null),
                'eta' => $normalizarFecha($data['eta'] ?? null),
                'pedimento_recibido_at' => $normalizarFecha($data['pedimento_recibido_at'] ?? null),
                'naviera_id' => ($naviera === null || $naviera === '' || strtolower(trim((string) $naviera)) === 'null' || (int) $naviera <= 0) ? null : (int) $naviera,
            ]);

            return [
                'cotizacion_id' => $cotizacion->id,
                'docum_cotizacion_id' => $doc->id,
                'num_contenedor' => $numContenedor,
            ];
        });
    }

    /** Procesa un archivo adjunto de la solicitud del viaje. */
    public function procesarDocumento($file, int $cotizacionId, int $idDoc, string $tipo, ?string $folio = null): void
    {
        if (!$file || !$file->isValid()) {
            $detalle = ($file instanceof \Illuminate\Http\UploadedFile) ? $file->getErrorMessage() : 'Archivo inválido o incompleto.';
            throw new \RuntimeException("El archivo del documento ({$tipo}) no se recibió correctamente: {$detalle}");
        }

        $cotizacion = Cotizaciones::findOrFail($cotizacionId);
        $doc = DocumCotizacion::where('id', $idDoc)
            ->where('id_cotizacion', $cotizacionId)
            ->firstOrFail();

        $campoArchivo = match ($tipo) {
            'BoletaLib' => 'boleta_liberacion',
            'Doda' => 'doda',
            'BoletaPatio' => 'boleta_patio',
            'CCP' => 'doc_ccp',
            default => throw new \InvalidArgumentException("Tipo de documento no soportado: {$tipo}"),
        };

        $directorio = public_path("cotizaciones/cotizacion{$cotizacionId}");
        if (!File::isDirectory($directorio)) {
            File::makeDirectory($directorio, 0755, true);
        }

        $extensionOriginal = $file->getClientOriginalExtension() ?: ($file->guessExtension() ?? '');
        $extension = strtolower((string) preg_replace('/[^a-zA-Z0-9]/', '', $extensionOriginal));
        $nombreArchivo = bin2hex(random_bytes(12)) . ($extension !== '' ? ".{$extension}" : '');
        $file->move($directorio, $nombreArchivo);

        $doc->{$campoArchivo} = $nombreArchivo;
        if ($tipo === 'CCP') {
            $doc->ccp = 'si';
        }

        $usuario = auth()->user();
        $esCliente = $usuario && $usuario->id_cliente != 0;
        if ($esCliente && $tipo === 'BoletaLib' && filled($folio)) {
            $doc->num_boleta_liberacion = $folio;
        } elseif ($esCliente && $tipo === 'Doda' && filled($folio)) {
            $doc->num_doda = $folio;
        }
        $doc->save();

        try {
            if ($cotizacion->tipo_viaje_seleccion === 'local') {
                $this->confirmarDocumentosLocal($cotizacionId);
            } elseif ($esCliente) {
                if (!empty($cotizacion->cliente?->correo)) {
                    event(new \App\Events\GenericNotificationEvent(
                        [$cotizacion->cliente->correo],
                        "Se cargó {$tipo}: {$doc->num_contenedor}",
                        "Se cargó el documento {$tipo} del contenedor {$doc->num_contenedor}."
                    ));
                }
                event(new \App\Events\ConfirmarDocumentosEvent($cotizacionId));
                if ($cotizacion->estatus !== 'Documentos Faltantes') {
                    event(new \App\Events\NotificaNuevoDocumentoEvent($cotizacion, $tipo));
                }
            }

            $this->notificarDocumentoSubido($doc->id, $cotizacionId, $nombreArchivo, $esCliente, $folio, $tipo);
        } catch (\Throwable $e) {
            Log::channel('daily')->warning('Documento local guardado pero falló la notificación post-carga.', [
                'cotizacion_id' => $cotizacionId,
                'tipo' => $tipo,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function notificarDocumentoSubido(int $idDoc, int $cotizacionId, string $nombreArchivo, bool $esCliente, ?string $folio, string $tipo): void
    {
        $doc = DocumCotizacion::with('cotizacion')->find($idDoc);
        if (!$doc) {
            return;
        }

        app(\App\Services\NotificacionesService::class)->notificarDocumentoSubido(
            urlRepo: $tipo,
            empresaId: $doc->cotizacion->id_empresa ?? null,
            id_cliente: $doc->cotizacion->id_cliente ?? null,
            id_proveedor: $doc->cotizacion->id_proveedor ?? null,
            nombreArchivo: $nombreArchivo,
            modelo: $doc,
            url: asset("cotizaciones/cotizacion{$cotizacionId}/{$nombreArchivo}"),
            data: [
                'docum_cotizacion_id' => $doc->id,
                'cotizacion_id' => $doc->id_cotizacion,
                'contenedor' => $doc->num_contenedor ?? null,
                'folio' => $folio,
                'es_cliente' => $esCliente,
            ]
        );
    }

    public function confirmarDocumentosForaneo(int $cotizacionId, bool $enviarCorreo = true): bool
    {
        try {
            $contenedor = Cotizaciones::join('docum_cotizacion as d', 'cotizaciones.id', '=', 'd.id_cotizacion')
                ->where('cotizaciones.id', '=', $cotizacionId)
                ->whereIn('cotizaciones.estatus', ['Documentos Faltantes', 'NO ASIGNADA'])
                ->where(function ($q) {
                    $q->whereNull('cotizaciones.tipo_viaje_seleccion')
                      ->orWhere('cotizaciones.tipo_viaje_seleccion', '!=', 'local');
                })
                ->orderBy('cotizaciones.created_at', 'desc')
                ->selectRaw('cotizaciones.*, d.num_contenedor, d.doc_eir, d.doc_ccp, d.boleta_liberacion, d.doda')
                ->first();

            if (!$contenedor || !filled($contenedor->doda) || !filled($contenedor->boleta_liberacion)) {
                return false;
            }

            $cotizacion = Cotizaciones::find($cotizacionId);
            if (!$cotizacion) {
                return false;
            }

            $tieneTransportista = (int) ($cotizacion->id_proveedor ?? 0) > 0;
            $nuevoEstatus = $tieneTransportista ? 'Pendiente' : 'NO ASIGNADA';

            if ($cotizacion->estatus === $nuevoEstatus) {
                return false;
            }

            $cotizacion->estatus = $nuevoEstatus;
            $cotizacion->save();

            if ($enviarCorreo) {
                try {
                    $cliente = \App\Models\Client::find($cotizacion->id_cliente);
                    $cuentasCorreo = array_values(array_filter([
                        env('MAIL_NOTIFICATIONS'),
                        auth()->user()?->email,
                    ]));
                    if (!empty($cuentasCorreo) && $cliente) {
                        \Illuminate\Support\Facades\Mail::to($cuentasCorreo)
                            ->send(new \App\Mail\NotificaCotizacionMail($contenedor, $cliente));
                    }
                } catch (\Throwable $mailError) {
                    Log::channel('daily')->warning('Estatus actualizado pero falló envío de correo NotificaCotizacionMail', [
                        'cotizacion_id' => $cotizacionId,
                        'estatus' => $nuevoEstatus,
                        'error' => $mailError->getMessage(),
                    ]);
                }
            }

            return true;
        } catch (\Throwable $t) {
            Log::channel('daily')->warning('No fue posible confirmar documentos foráneos.', [
                'cotizacion_id' => $cotizacionId,
                'error' => $t->getMessage(),
            ]);

            return false;
        }
    }

    public function confirmarDocumentosLocal(int $cotizacionId): void
    {
        try {
            $doc = DocumCotizacion::where('id_cotizacion', $cotizacionId)->first();
            $cotizacion = Cotizaciones::where('id', $cotizacionId)
                ->where('estatus', 'Documentos Faltantes')
                ->where('tipo_viaje_seleccion', 'local')
                ->first();

            if ($cotizacion && $doc && $doc->doda && $doc->boleta_liberacion) {
                $cotizacion->estatus = 'Local';
                $cotizacion->estatus_maniobra_id = 1;
                $cotizacion->en_patio = 0;
                $cotizacion->save();
            }
        } catch (\Throwable $error) {
            Log::channel('daily')->warning('No fue posible confirmar documentos del viaje local.', [
                'cotizacion' => $cotizacionId,
                'error' => $error->getMessage(),
            ]);
        }
    }

    /** Actualiza una cotización local individual. */
    public function singleUpdateLocal(int $id, array $data, int $idEmpresa, $user): array
    {
        $resultado = DB::transaction(function () use ($id, $data, $idEmpresa) {
            $cot = Cotizaciones::findOrFail($id);
            $doc = DocumCotizacion::where('id_cotizacion', $id)->firstOrFail();

            $contenedorOriginal = strtoupper(trim(str_replace(' ', '', $doc->num_contenedor ?? '')));
            $contenedorupdate = strtoupper(trim(str_replace(' ', '', $data['num_contenedor'] ?? '')));

            if (!empty($contenedorupdate) && $contenedorupdate !== $contenedorOriginal) {
                $contenedorExistente = DocumCotizacion::where('id', '!=', $doc->id)
                    ->where(function ($query) use ($contenedorupdate) {
                        $query->whereRaw("UPPER(REPLACE(TRIM(num_contenedor), ' ', '')) = ?", [$contenedorupdate])
                              ->orWhere('num_contenedor', $contenedorupdate);
                    })
                    ->exists();

                if ($contenedorExistente) {
                    throw new \DomainException("El contenedor $contenedorupdate ya existe en el sistema y no puede duplicarse");
                }
            }

            $datosPesoLocalUpd = $this->validarYCalcularPesoSobrepeso($data['peso_contenedor'] ?? $cot->peso_contenedor, 22);

            $idEmpresaFinal = !empty($data['id_proveedor']) ? (int) $data['id_proveedor'] : $idEmpresa;
            $idTransportista = !empty($data['id_transportista']) ? (int) $data['id_transportista'] : null;
            $numero = static function ($valor, bool $entero = false) {
                if ($valor === null || trim((string) $valor) === '' || strtolower(trim((string) $valor)) === 'null') {
                    return 0;
                }

                if (!is_numeric($valor)) {
                    return 0;
                }

                return $entero ? (int) $valor : (float) $valor;
            };
            $fecha = static function ($valor) {
                if ($valor === null) return null;
                $valor = trim((string) $valor);
                return $valor === '' || strtolower($valor) === 'null' ? null : $valor;
            };

            $esLocalConvertidoForaneo = ($cot->tipo_viaje_seleccion === 'local_to_foraneo');

            // Al editar un viaje local NO se deben sobreescribir las columnas del viaje foráneo
            // (id_subcliente, id_empresa, id_proveedor ni docum_cotizacion.id_empresa);
            // la gestión local utiliza exclusivamente sus columnas dedicadas (*_local).
            $cot->empresa_local = $idEmpresaFinal;
            $cot->sub_cliente_local = $data['id_subcliente'] ?? null;
            $cot->transportista_local = $idTransportista;
            $cot->peso_reglamentario = 22;
            if (!$esLocalConvertidoForaneo) {
                $cot->origen = $data['origen'] ?? $cot->origen;
                $cot->fecha_modulacion = $fecha($data['fecha_modulacion'] ?? null);
            }
            $cot->tamano = $data['tamano'] ?? $cot->tamano;
            $cot->peso_contenedor = $datosPesoLocalUpd['peso_contenedor'];
            $cot->sobrepeso = $datosPesoLocalUpd['sobrepeso'];
            $cot->cp_pedimento = $data['num_pedimento'] ?? $cot->cp_pedimento;
            $cot->cp_clase_ped = $data['cp_clase_ped'] ?? $cot->cp_clase_ped;
            $cot->bloque_local = $data['bloque'] ?? $cot->bloque_local;
            $cot->bloque_hora_i_local = $data['bloque_hora_i'] ?? $cot->bloque_hora_i_local;
            $cot->bloque_hora_f_local = $data['bloque_hora_f'] ?? $cot->bloque_hora_f_local;
            $cot->origen_local = $data['origen'] ?? $cot->origen_local;
            $cot->destino_local = $data['destino'] ?? $cot->destino_local;
            $cot->costo_maniobra_local = $data['Costomaniobra'] ?? $cot->costo_maniobra_local;
            $cot->estado_contenedor = $data['estado_contenedor'] ?? $cot->estado_contenedor;
            $cot->fecha_modulacion_local = $fecha($data['fecha_modulacion'] ?? null) ?? $cot->fecha_modulacion_local;
            $cot->puerto = $data['puerto'] ?? '';
            $cot->fecha_ingreso_puerto = $fecha($data['fecha_ingreso_puerto'] ?? null);
            $cot->fecha_salida_puerto = $fecha($data['fecha_salida_puerto'] ?? null);
            $cot->dias_estadia = $numero($data['dias_estadia'] ?? null, true);
            $cot->tarifa_estadia = $numero($data['tarifa_estadia'] ?? null);
            $cot->total_estadia = $numero($data['total_estadia'] ?? null);
            $cot->dias_pernocta = $numero($data['dias_pernocta'] ?? null, true);
            $cot->tarifa_pernocta = $numero($data['tarifa_pernocta'] ?? null);
            $cot->total_pernocta = $numero($data['total_pernocta'] ?? null);
            $cot->total_general = $numero($data['total_general'] ?? null);
            $cot->motivo_demora = $data['motivo_demora'] ?? null;
            $cot->liberado = $numero($data['liberado'] ?? null, true);
            $cot->fecha_liberacion = $fecha($data['fecha_liberacion'] ?? null);
            $cot->responsable = ($data['responsable'] ?? null) === 'null' ? null : ($data['responsable'] ?? null);
            $cot->observaciones = ($data['observaciones'] ?? null) === 'null' ? null : ($data['observaciones'] ?? null);
            $cot->nuevo_sello = array_key_exists('nuevo_sello', $data) ? filter_var($data['confirmacion_sello'] ?? $data['nuevo_sello'], FILTER_VALIDATE_BOOLEAN) : null;
            $cot->confirmacion_sello = array_key_exists('confirmacion_sello', $data) ? filter_var($data['confirmacion_sello'], FILTER_VALIDATE_BOOLEAN) : null;
            $cot->agente_aduanal = $data['agente_aduanal'] ?? '';
            $cot->save();

            if (!empty($contenedorupdate) && $contenedorupdate !== $contenedorOriginal) {
                $doc->num_contenedor = $contenedorupdate;
            }

            $doc->num_boleta_liberacion = $fecha($data['numBoleta'] ?? $data['num_boleta_liberacion'] ?? null) ?? ($doc->num_boleta_liberacion ?? '');
            $doc->num_doda = $fecha($data['numDoda'] ?? $data['num_doda'] ?? null) ?? ($doc->num_doda ?? '');
            if (array_key_exists('terminal_local', $data)) {
                $doc->terminal = $data['terminal_local'];
            }
            if (array_key_exists('num_autorizacion', $data)) {
                $doc->num_autorizacion = $data['num_autorizacion'];
            }
            if (array_key_exists('cita_at', $data)) {
                $doc->cita_at = $fecha($data['cita_at']);
            }
            if (array_key_exists('eta', $data)) {
                $doc->eta = $fecha($data['eta']);
            }
            if (array_key_exists('naviera_id', $data) || array_key_exists('naviera', $data)) {
                $naviera = $data['naviera_id'] ?? $data['naviera'] ?? null;
                $doc->naviera_id = ($naviera === null || $naviera === '' || strtolower(trim((string) $naviera)) === 'null' || (int) $naviera <= 0) ? null : (int) $naviera;
            }
            if (array_key_exists('pedimento_recibido_at', $data)) {
                $doc->pedimento_recibido_at = $fecha($data['pedimento_recibido_at']);
            }
            $doc->save();

            return [
                'cotizacion_id' => $cot->id,
                'docum_cotizacion_id' => $doc->id,
                'num_contenedor' => $doc->num_contenedor,
            ];
        });

        $warnings = [];
        foreach ([
            'boleta_liberacion_file' => ['BoletaLib', $data['numBoleta'] ?? null],
            'doda_file' => ['Doda', $data['numDoda'] ?? null],
            'BoletaPatio' => ['BoletaPatio', null],
        ] as $campoArchivo => [$tipoDocumento, $folio]) {
            $archivo = $data[$campoArchivo] ?? null;
            if ($archivo instanceof \Illuminate\Http\UploadedFile) {
                try {
                    $this->procesarDocumento(
                        $archivo,
                        (int) $resultado['cotizacion_id'],
                        (int) $resultado['docum_cotizacion_id'],
                        $tipoDocumento,
                        $folio
                    );
                } catch (\Throwable $e) {
                    Log::channel('daily')->warning('Error procesando documento en singleUpdateLocal.', [
                        'cotizacion_id' => $resultado['cotizacion_id'],
                        'tipo' => $tipoDocumento,
                        'error' => $e->getMessage(),
                    ]);
                    $warnings[] = $e->getMessage();
                }
            }
        }

        $resultado['warnings'] = $warnings;

        return $resultado;
    }

    /**
     * Guarda cotizaciones en lote desde matriz de datos (Handsontable / Excel).
     */
    public function storeMultipleCotizaciones(array $contenedores, array $params, $user): array
    {
        $idEmpresa = $user->id_empresa;
        $row = 1;
        $sumarIndex = (!empty($params['permiso_proveedor']) && $params['permiso_proveedor'] == 1) ? 2 : 0;
        $mapsService = app(\App\Services\GoogleMapsService::class);

        // 1. Validaciones previas de todas las filas
        foreach ($contenedores as $cont) {
            $numContenedor = str_replace(' ', '', $cont[3 + $sumarIndex] ?? '');
            if (empty($numContenedor)) {
                throw new \DomainException("El número de contenedor en la fila {$row} es requerido.");
            }

            $contenedorExistente = DocumCotizacion::where('num_contenedor', $numContenedor)->first();
            if ($contenedorExistente) {
                throw new \DomainException("El contenedor {$numContenedor} en la fila {$row} ya existe en el sistema.");
            }

            $numSubCliente = substr($cont[0], 0, 5);
            if (!Subclientes::where('id', $numSubCliente)->exists()) {
                throw new \DomainException("El subcliente de la fila {$row} no es válido.");
            }

            if (!empty($params['permiso_proveedor']) && $params['permiso_proveedor'] == 1) {
                $numProveedor = substr($cont[1], 0, 5);
                if (!Empresas::where('id', $numProveedor)->exists()) {
                    throw new \DomainException("El proveedor de la fila {$row} no es válido.");
                }
                $numTransportista = substr($cont[2], 0, 5);
                if (!Proveedor::where('id', $numTransportista)->exists()) {
                    throw new \DomainException("El transportista de la fila {$row} no es válido.");
                }
            }

            $pesoCont = $cont[7 + $sumarIndex] ?? null;
            if (is_null($pesoCont) || $pesoCont === '' || !is_numeric($pesoCont) || floatval($pesoCont) <= 0 || floatval($pesoCont) > self::MAX_PESO_CONTENEDOR_TON) {
                throw new \InvalidArgumentException("El peso del contenedor de la fila {$row} debe expresarse en toneladas (mayor a 0 y máximo " . self::MAX_PESO_CONTENEDOR_TON . " toneladas).");
            }

            $row++;
        }

        // 2. Inserción dentro de transacción
        return DB::transaction(function () use ($contenedores, $params, $user, $sumarIndex, $mapsService) {
            $sumarIndexOriginal = $sumarIndex;
            foreach ($contenedores as $contenedor) {
                $pesocontenedor = (float) ($contenedor[7 + $sumarIndexOriginal] ?? 0);
                $numSubCliente = substr($contenedor[0], 0, 5);
                $pesoReglamentario = 22;
                $numContenedor = str_replace(' ', '', $contenedor[3 + $sumarIndexOriginal]);

                $url = $contenedor[18 + $sumarIndexOriginal] ?? null;
                $lat = null;
                $lng = null;
                if ($url) {
                    $coords = $mapsService->resolver($url);
                    $lat = $coords['lat'] ?? null;
                    $lng = $coords['lng'] ?? null;
                }

                $cotizacion = new Cotizaciones();
                $cotizacion->id_cliente = $user->id_cliente ?: ($params['id_cliente'] ?? null);
                $cotizacion->id_subcliente = $numSubCliente;
                if (!empty($params['permiso_proveedor']) && $params['permiso_proveedor'] == 1) {
                    $cotizacion->id_empresa = substr($contenedor[1], 0, 5);
                    $cotizacion->id_proveedor = substr($contenedor[2], 0, 5);
                } else {
                    $cotizacion->id_empresa = $user->id_empresa;
                }

                $cotizacion->origen = $contenedor[4 + $sumarIndexOriginal] ?? null;
                $cotizacion->destino = $contenedor[5 + $sumarIndexOriginal] ?? null;
                $cotizacion->tamano = $contenedor[6 + $sumarIndexOriginal] ?? null;
                $cotizacion->peso_contenedor = $pesocontenedor;
                $cotizacion->bloque = $contenedor[14 + $sumarIndexOriginal] ?? null;
                $cotizacion->bloque_hora_i = $contenedor[15 + $sumarIndexOriginal] ?? null;
                $cotizacion->bloque_hora_f = $contenedor[16 + $sumarIndexOriginal] ?? null;
                $cotizacion->direccion_entrega = $contenedor[17 + $sumarIndexOriginal] ?? null;
                $cotizacion->latitud = $lat;
                $cotizacion->longitud = $lng;
                $cotizacion->otro = 0;
                $cotizacion->fecha_modulacion = $contenedor[12 + $sumarIndexOriginal] ?? null;
                $cotizacion->fecha_entrega = $contenedor[13 + $sumarIndexOriginal] ?? Carbon::now();
                $cotizacion->iva = 0;
                $cotizacion->retencion = 0;
                $cotizacion->peso_reglamentario = $pesoReglamentario;
                $cotizacion->precio_sobre_peso = 0;
                $cotizacion->sobrepeso = ($pesocontenedor > $pesoReglamentario) ? ($pesocontenedor - $pesoReglamentario) : 0;
                $cotizacion->estatus = !empty($params['uuid']) ? 'Documentos Faltantes' : 'Pendiente';
                $cotizacion->precio_viaje = 0;
                $cotizacion->burreo = 0;
                $cotizacion->maniobra = 0;
                $cotizacion->estadia = 0;
                $cotizacion->base_factura = 0;
                $cotizacion->base_taref = 0;
                $cotizacion->total = 0;
                $cotizacion->restante = 0;
                $cotizacion->estatus_pago = '0';
                $cotizacion->origen_captura = $params['origen_captura'] ?? null;
                $cotizacion->user_id = $user->id;
                $cotizacion->save();

                $doc = new DocumCotizacion();
                $doc->id_cotizacion = $cotizacion->id;
                $doc->num_contenedor = $numContenedor;
                $doc->id_empresa = $cotizacion->id_empresa;
                $doc->save();
            }

            return [
                "Titulo" => "Proceso satisfactorio",
                "Mensaje" => "Se han guardado las cotizaciones con éxito",
                "TMensaje" => "success"
            ];
        });
    }

    /**
     * Guarda cotizaciones locales en lote desde matriz de datos.
     */
    public function storeMultipleLocal(array $contenedores, array $params, $user): array
    {
        $permisoProveedor = !empty($params['permiso_proveedor']) && (int) $params['permiso_proveedor'] === 1;
        $normalizarValor = static function ($valor): ?string {
            if ($valor === null) {
                return null;
            }
            $valor = trim((string) $valor);
            return ($valor === '' || strtolower($valor) === 'null') ? null : $valor;
        };

        // Handsontable (cotizacion-multiplelocal.js) siempre envía 15 columnas fijas (0..14),
        // estén ocultas o no las columnas 1 (Proveedor) y 2 (Transportista):
        // 0: Subcliente, 1: Proveedor/Empresa, 2: Transportista, 3: # Contenedor,
        // 4: Origen, 5: Destino, 6: Tamaño, 7: Peso, 8: Fecha Modulación,
        // 9: Fecha Entrega, 10: Núm Bloque, 11: Hora Inicio, 12: Hora Fin, 13: Dirección, 14: ID
        $row = 1;
        $vistosEnLote = [];

        foreach ($contenedores as $cont) {
            $numContenedor = strtoupper(preg_replace('/\s+/', '', (string) ($cont[3] ?? '')));
            if ($numContenedor === '') {
                throw new \DomainException("El contenedor en la fila {$row} es requerido.");
            }
            if (isset($vistosEnLote[$numContenedor])) {
                throw new \DomainException("El contenedor {$numContenedor} está repetido en las filas {$vistosEnLote[$numContenedor]} y {$row}.");
            }
            $vistosEnLote[$numContenedor] = $row;

            if (DocumCotizacion::where('num_contenedor', $numContenedor)->exists()) {
                throw new \DomainException("El contenedor {$numContenedor} ya existe en la empresa");
            }

            $numSubCliente = (int) substr((string) ($cont[0] ?? ''), 0, 5);
            if ($numSubCliente <= 0 || !Subclientes::where('id', $numSubCliente)->exists()) {
                throw new \DomainException("El subcliente de la fila {$row} no es un cliente registrado");
            }

            if ($permisoProveedor) {
                $numProveedor = (int) substr((string) ($cont[1] ?? ''), 0, 5);
                if ($numProveedor <= 0 || !Empresas::where('id', $numProveedor)->exists()) {
                    throw new \DomainException("El proveedor de la fila {$row} no es un proveedor registrado");
                }
                $numTransportista = (int) substr((string) ($cont[2] ?? ''), 0, 5);
                if ($numTransportista <= 0 || !Proveedor::where('id', $numTransportista)->exists()) {
                    throw new \DomainException("El transportista de la fila {$row} no es un transportista registrado");
                }
            }

            $pesoContenedorVal = $cont[7] ?? null;
            if (is_null($pesoContenedorVal) || $pesoContenedorVal === '' || !is_numeric($pesoContenedorVal) || floatval($pesoContenedorVal) <= 0 || floatval($pesoContenedorVal) > self::MAX_PESO_CONTENEDOR_TON) {
                throw new \InvalidArgumentException("El peso del contenedor de la fila {$row} debe expresarse en toneladas (mayor a 0 y máximo " . self::MAX_PESO_CONTENEDOR_TON . " toneladas).");
            }

            $row++;
        }

        return DB::transaction(function () use ($contenedores, $params, $user, $permisoProveedor, $normalizarValor) {
            $origenInicial = $params['origen_captura'] ?? 'MEC-Multiple-local';
            $pesoReglamentario = 22;

            foreach ($contenedores as $contenedor) {
                $datosPeso = $this->validarYCalcularPesoSobrepeso($contenedor[7] ?? null, $pesoReglamentario);
                $numSubCliente = (int) substr((string) ($contenedor[0] ?? ''), 0, 5);
                $numContenedor = strtoupper(preg_replace('/\s+/', '', (string) ($contenedor[3] ?? '')));

                $idEmpresaFinal = $permisoProveedor
                    ? (int) substr((string) ($contenedor[1] ?? ''), 0, 5)
                    : (int) $user->id_empresa;
                $idTransportista = $permisoProveedor
                    ? (int) substr((string) ($contenedor[2] ?? ''), 0, 5)
                    : (!empty($params['id_transportista']) ? (int) $params['id_transportista'] : null);

                $origen = $normalizarValor($contenedor[4] ?? null);
                $destino = $normalizarValor($contenedor[5] ?? null);
                $tamano = $normalizarValor($contenedor[6] ?? null);
                $fechaModulacion = $normalizarValor($contenedor[8] ?? null);
                $fechaEntrega = $normalizarValor($contenedor[9] ?? null);
                $bloque = $normalizarValor($contenedor[10] ?? null);
                $horaInicio = $normalizarValor($contenedor[11] ?? null);
                $horaFin = $normalizarValor($contenedor[12] ?? null);
                $direccion = $normalizarValor($contenedor[13] ?? null);

                $cotizaciones = new Cotizaciones();
                $cotizaciones->id_cliente = $user->id_cliente;
                $cotizaciones->id_subcliente = $numSubCliente;
                $cotizaciones->sub_cliente_local = $numSubCliente;
                $cotizaciones->id_empresa = $idEmpresaFinal;
                $cotizaciones->empresa_local = $idEmpresaFinal;
                $cotizaciones->id_proveedor = $idTransportista;
                $cotizaciones->transportista_local = $idTransportista;
                $cotizaciones->tipo_viaje_seleccion = 'local';
                $cotizaciones->jerarquia = 'Principal';
                $cotizaciones->en_patio = 1;
                $cotizaciones->estatus_maniobra_id = 4;
                $cotizaciones->origen = $origen;
                $cotizaciones->destino = $destino;
                $cotizaciones->origen_local = $origen;
                $cotizaciones->destino_local = $destino;
                $cotizaciones->tamano = $tamano;
                $cotizaciones->peso_contenedor = $datosPeso['peso_contenedor'];
                $cotizaciones->bloque = $bloque;
                $cotizaciones->bloque_hora_i = $horaInicio;
                $cotizaciones->bloque_hora_f = $horaFin;
                $cotizaciones->direccion_entrega = $direccion;
                $cotizaciones->otro = 0;
                $cotizaciones->fecha_modulacion = $fechaModulacion;
                $cotizaciones->fecha_entrega = $fechaEntrega;
                $cotizaciones->bloque_local = $bloque;
                $cotizaciones->bloque_hora_i_local = $horaInicio;
                $cotizaciones->bloque_hora_f_local = $horaFin;
                $cotizaciones->costo_maniobra_local = 0;
                $cotizaciones->estado_contenedor = 'AMARILLO';
                $cotizaciones->fecha_modulacion_local = $fechaModulacion;
                $cotizaciones->puerto = 'Lazaro';
                $cotizaciones->fecha_ingreso_puerto = null;
                $cotizaciones->fecha_salida_puerto = null;
                $cotizaciones->dias_estadia = 0;
                $cotizaciones->tarifa_estadia = 0;
                $cotizaciones->total_estadia = 0;
                $cotizaciones->dias_pernocta = 0;
                $cotizaciones->tarifa_pernocta = 0;
                $cotizaciones->total_pernocta = 0;
                $cotizaciones->total_general = 0;
                $cotizaciones->motivo_demora = null;
                $cotizaciones->liberado = 0;
                $cotizaciones->fecha_liberacion = null;
                $cotizaciones->responsable = 'Viaje local';
                $cotizaciones->observaciones = 'Contenedor cargado desde carga masiva local';
                $cotizaciones->iva = 0;
                $cotizaciones->retencion = 0;
                $cotizaciones->peso_reglamentario = $pesoReglamentario;
                $cotizaciones->precio_sobre_peso = 0;
                $cotizaciones->sobrepeso = $datosPeso['sobrepeso'];
                $cotizaciones->estatus = 'Documentos Faltantes';
                $cotizaciones->precio_viaje = 0;
                $cotizaciones->burreo = 0;
                $cotizaciones->maniobra = 0;
                $cotizaciones->estadia = 0;
                $cotizaciones->base_factura = 0;
                $cotizaciones->base_taref = 0;
                $cotizaciones->precio_tonelada = 0;
                $cotizaciones->total = 0;
                $cotizaciones->restante = 0;
                $cotizaciones->estatus_pago = '0';
                $cotizaciones->origen_captura = $origenInicial;
                $cotizaciones->user_id = $user->id;
                $cotizaciones->save();

                BitacoraCotizacionesEstatus::create([
                    'cotizaciones_id' => $cotizaciones->id,
                    'estatus_id' => 4,
                    'user_id' => $user->id,
                    'nota' => 'Creación de cotización local (carga múltiple)',
                ]);

                $docucotizaciones = new DocumCotizacion();
                $docucotizaciones->id_cotizacion = $cotizaciones->id;
                $docucotizaciones->num_contenedor = $numContenedor;
                $docucotizaciones->id_empresa = $idEmpresaFinal;
                $docucotizaciones->save();
            }

            return [
                "Titulo" => "Proceso satisfactorio",
                "Mensaje" => "Cotización creada con exito",
                "TMensaje" => "success"
            ];
        });
    }

    /**
     * Obtiene contenedores con estatus 'NO ASIGNADA' para asignación.
     */
    public function getContenedoresAsignables()
    {
        $contenedoresPendientes = Cotizaciones::join('docum_cotizacion as d', 'cotizaciones.id', '=', 'd.id_cotizacion')
            ->join('clients as cl', 'cotizaciones.id_cliente', '=', 'cl.id')
            ->join('subclientes as sc', 'cotizaciones.id_subcliente', '=', 'sc.id')
            ->where('estatus', '=', 'NO ASIGNADA')
            ->where(function ($q) {
                $q->where('jerarquia', '!=', 'Secundario')
                  ->orWhereNull('jerarquia');
            })
            ->orderBy('created_at', 'desc')
            ->selectRaw('cotizaciones.*, d.num_contenedor, d.doc_eir, d.doc_ccp, d.boleta_liberacion, d.doda, cl.nombre as cliente, sc.nombre as subcliente')
            ->get();

        return $contenedoresPendientes->map(function ($c) {
            $numContenedor = $c->num_contenedor;
            $tipo = "Sencillo";
            $docCCP = ($c->doc_ccp == null) ? false : true;
            $doda = ($c->doda == null) ? false : true;
            $boletaLiberacion = ($c->boleta_liberacion == null) ? false : true;

            if (!is_null($c->referencia_full)) {
                $secundaria = Cotizaciones::where('referencia_full', $c->referencia_full)
                    ->where('jerarquia', 'Secundario')
                    ->with('DocCotizacion.Asignaciones')
                    ->first();

                if ($secundaria && $secundaria->DocCotizacion) {
                    $docCCP = ($docCCP && $secundaria->DocCotizacion->doc_ccp) ? true : false;
                    $doda = ($doda && $secundaria->DocCotizacion->doda) ? true : false;
                    $boletaLiberacion = ($boletaLiberacion && $secundaria->DocCotizacion->boleta_liberacion) ? true : false;
                    $numContenedor .= '  ' . $secundaria->DocCotizacion->num_contenedor;
                }

                $tipo = "Full";
            }

            return [
                "IdContenedor" => $c->id,
                "Cliente" => $c->cliente,
                "SubCliente" => $c->subcliente,
                "NumContenedor" => $numContenedor,
                "Estatus" => $c->estatus,
                "Origen" => $c->origen,
                "Destino" => $c->destino,
                "Peso" => $c->peso_contenedor,
                "BoletaLiberacion" => $boletaLiberacion,
                "DODA" => $doda,
                "FormatoCartaPorte" => $docCCP,
                "IdCliente" => $c->id_cliente,
                "tipo" => $tipo,
            ];
        });
    }

    /**
     * Cancela un viaje solicitado por un cliente externo según número de contenedor.
     */
    public function cancelarViajeCliente(string $numContenedor, $user): array
    {
        $cotizacion = Cotizaciones::join('docum_cotizacion as d', 'cotizaciones.id', '=', 'd.id_cotizacion')
            ->where('d.num_contenedor', $numContenedor)
            ->first();

        if (!$cotizacion) {
            return [
                "Titulo" => "No encontrado",
                "Mensaje" => "No se encontró viaje con el contenedor $numContenedor",
                "TMensaje" => "warning"
            ];
        }

        if ($cotizacion->estatus === 'Cancelada') {
            return [
                "Titulo" => "Previamente Cancelado",
                "Mensaje" => "El contenedor $numContenedor fue cancelado previamente",
                "TMensaje" => "info"
            ];
        }

        $cotizacionModel = Cotizaciones::findOrFail($cotizacion->id);
        $cotizacionModel->estatus = 'Cancelada';
        $cotizacionModel->save();

        try {
            $emailList = array_filter([env('MAIL_NOTIFICATIONS'), $user?->email]);
            if (!empty($emailList)) {
                Mail::to($emailList)->send(new \App\Mail\NotificaCancelarViajeMail($cotizacionModel, $numContenedor));
            }
        } catch (\Throwable $e) {
            Log::channel('daily')->warning("No se pudo enviar correo de cancelación para {$numContenedor}: " . $e->getMessage());
        }

        return [
            "Titulo" => "Cancelado correctamente",
            "Mensaje" => "Se canceló el viaje con el Núm. Contenedor $numContenedor",
            "TMensaje" => "success"
        ];
    }

    /**
     * Actualiza el estatus de una maniobra local y registra la bitácora.
     */
    public function cambiarEstatusManiobra(int $idCotizacion, int $idEstatus, ?string $nota, $user): array
    {
        return DB::transaction(function () use ($idCotizacion, $idEstatus, $nota, $user) {
            $cotizacion = Cotizaciones::findOrFail($idCotizacion);
            $cotizacion->estatus_maniobra_id = $idEstatus;
            $cotizacion->save();

            $bitacora = new BitacoraCotizacionesEstatus();
            $bitacora->cotizaciones_id = $cotizacion->id;
            $bitacora->estatus_id = $idEstatus;
            $bitacora->user_id = $user->id;
            $bitacora->nota = $nota;
            $bitacora->save();

            return [
                "Titulo" => "Estatus actualizado",
                "Mensaje" => "El estatus de la maniobra se actualizó correctamente",
                "TMensaje" => "success"
            ];
        });
    }

    /**
     * Consulta el historial de cambios de estatus de una maniobra.
     */
    public function getHistorialEstatusManiobra(int $idCotizacion)
    {
        return BitacoraCotizacionesEstatus::with('estatus', 'usuario')
            ->where('cotizaciones_id', $idCotizacion)
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($h) {
                return [
                    'estatus' => $h->estatus?->nombre ?? 'N/A',
                    'nota' => $h->nota,
                    'usuario' => $h->usuario?->name ?? 'Sistema',
                    'created_at' => $h->created_at ? $h->created_at->format('d/m/Y H:i') : '',
                ];
            });
    }

    /**
     * Obtiene el listado de contenedores en patio para un cliente externo.
     */
    public function getListPatio(int $idCliente)
    {
        $contenedoresPendientes = Cotizaciones::join('docum_cotizacion as d', 'cotizaciones.id', '=', 'd.id_cotizacion')
            ->where('cotizaciones.id_cliente', '=', $idCliente)
            ->where('estatus', '=', 'local')
            ->whereIn('tipo_viaje_seleccion', ['local', 'local_to_foraneo'])
            ->where(function ($q) {
                $q->where('jerarquia', '!=', 'Secundario')
                  ->orWhereNull('jerarquia');
            })
            ->where('en_patio', '=', '1')
            ->orderBy('created_at', 'desc')
            ->selectRaw('cotizaciones.*, d.num_contenedor, d.doc_eir, d.doc_ccp, d.boleta_liberacion, d.doda, d.foto_patio, d.boleta_patio')
            ->get();

        return $contenedoresPendientes->map(function ($c) {
            $numContenedor = $c->num_contenedor;
            $docCCP = !is_null($c->doc_ccp);
            $doda = !is_null($c->doda);
            $boletaLiberacion = !is_null($c->boleta_liberacion);
            $cartaPorte = (bool) $c->carta_porte;
            $boletaVacio = !is_null($c->img_boleta);
            $docEir = $c->doc_eir;
            $fotoPatio = !is_null($c->foto_patio);
            $boleta_patio = !is_null($c->boleta_patio);
            $tipo = "Sencillo";

            if (!is_null($c->referencia_full)) {
                $secundaria = Cotizaciones::where('referencia_full', $c->referencia_full)
                    ->where('jerarquia', 'Secundario')
                    ->with('DocCotizacion.Asignaciones')
                    ->first();

                if ($secundaria && $secundaria->DocCotizacion) {
                    $docCCP = ($docCCP && $secundaria->DocCotizacion->doc_ccp);
                    $doda = ($doda && $secundaria->DocCotizacion->doda);
                    $docEir = ($docEir && $secundaria->DocCotizacion->doc_eir);
                    $boletaLiberacion = ($boletaLiberacion && $secundaria->DocCotizacion->boleta_liberacion);
                    $cartaPorte = ($cartaPorte && $secundaria->carta_porte);
                    $boletaVacio = ($boletaVacio && $secundaria->img_boleta);
                    $fotoPatio = ($fotoPatio && $secundaria->DocCotizacion->foto_patio);
                    $numContenedor .= '  ' . $secundaria->DocCotizacion->num_contenedor;
                }

                $tipo = "Full";
            }

            return [
                "NumContenedor" => $numContenedor,
                "Estatus" => ($c->estatus == "Local") ? "Patio" : $c->estatus,
                "Origen" => $c->origen_local ?? $c->origen,
                "Destino" => $c->destino_local ?? $c->destino,
                "Peso" => $c->peso_contenedor,
                "BoletaLiberacion" => $boletaLiberacion,
                "DODA" => $doda,
                "foto_patio" => $fotoPatio,
                "FormatoCartaPorte" => $docCCP,
                "PreAlta" => $boletaVacio,
                "BoletaPatio" => $boleta_patio,
                "FechaSolicitud" => Carbon::parse($c->created_at)->format('Y-m-d'),
                "tipo" => $tipo,
                "id" => $c->id
            ];
        });
    }

    /**
     * Obtiene contenedores locales pendientes para un cliente externo.
     */
    public function getContenedoresLocalesCliente(int $idCliente, $estatus, bool $ocultarForaneo = false)
    {
        $condicion = ($estatus != 'all') ? '=' : '!=';
        $contenedoresPendientes = Cotizaciones::join('docum_cotizacion as d', 'cotizaciones.id', '=', 'd.id_cotizacion')
            ->leftJoin('estatus_maniobras as estat', 'estat.id', '=', 'cotizaciones.estatus_maniobra_id')
            ->leftJoin('subclientes', 'subclientes.id', '=', 'cotizaciones.sub_cliente_local')
            ->leftJoin('clients', 'clients.id', '=', 'cotizaciones.id_cliente')
            ->leftJoin('empresas', 'empresas.id', '=', 'cotizaciones.empresa_local')
            ->leftJoin('proveedores', 'proveedores.id', '=', 'cotizaciones.transportista_local')
            ->leftJoin('navieras', 'navieras.id', '=', 'd.naviera_id')
            ->where('cotizaciones.id_cliente', $idCliente)
            ->where('cotizaciones.estatus_maniobra_id', $condicion, $estatus)
            ->when($ocultarForaneo, function ($query) {
                $query->where('tipo_viaje_seleccion', 'local');
            }, function ($query) {
                $query->whereIn('tipo_viaje_seleccion', ['local', 'local_to_foraneo']);
            })
            ->where(function ($q) {
                $q->where('jerarquia', '!=', 'Secundario')
                  ->orWhereNull('jerarquia');
            })
            ->orderBy('cotizaciones.created_at', 'desc')
            ->select([
                'cotizaciones.*',
                'd.num_contenedor',
                'd.doc_eir',
                'd.doc_ccp',
                'd.boleta_liberacion',
                'd.doda',
                'd.foto_patio',
                'd.boleta_patio',
                'd.terminal',
                'd.num_autorizacion',
                'navieras.naviera',
                'd.cita_at',
                'd.eta',
                'd.pedimento_recibido_at',
                'estat.nombre as estatus_maniobra',
                'empresas.nombre as empresa',
                'proveedores.nombre as proveedor',
                'clients.nombre as cliente',
                'subclientes.nombre as subcliente',
            ])
            ->get();

        return $contenedoresPendientes->map(function ($c) {
            $numContenedor = $c->num_contenedor;
            $docCCP = !is_null($c->doc_ccp);
            $doda = !is_null($c->doda);
            $boletaLiberacion = !is_null($c->boleta_liberacion);
            $boletaVacio = !is_null($c->img_boleta);
            $docEir = !is_null($c->doc_eir);
            $fotoPatio = !is_null($c->foto_patio);
            $boleta_patio = !is_null($c->boleta_patio);
            $tipo = "Sencillo";

            if (!is_null($c->referencia_full)) {
                $secundaria = Cotizaciones::where('referencia_full', $c->referencia_full)
                    ->where('jerarquia', 'Secundario')
                    ->with('DocCotizacion')
                    ->first();

                if ($secundaria && $secundaria->DocCotizacion) {
                    $docCCP &= (bool) $secundaria->DocCotizacion->doc_ccp;
                    $doda &= (bool) $secundaria->DocCotizacion->doda;
                    $docEir &= (bool) $secundaria->DocCotizacion->doc_eir;
                    $boletaLiberacion &= (bool) $secundaria->DocCotizacion->boleta_liberacion;
                    $boletaVacio &= (bool) $secundaria->img_boleta;
                    $fotoPatio &= (bool) $secundaria->DocCotizacion->foto_patio;
                    $numContenedor .= ' ' . $secundaria->DocCotizacion->num_contenedor;
                }

                $tipo = "Full";
            }

            $fechaModLocal = $c->fecha_modulacion_local ?: $c->fecha_modulacion;

            return [
                "NUM_CONTENEDOR_REFER" => $numContenedor,
                "NumContenedor" => self::limpiarNumContenedor($numContenedor),
                "Referencia" => self::obtenerReferencias($numContenedor),
                "EstatusManiobra" => $c->estatus_maniobra,
                "Origen" => $c->origen_local,
                "Destino" => $c->destino_local,
                "Peso" => $c->peso_contenedor,
                "Tamano" => $c->tamano,
                "BoletaLiberacion" => $boletaLiberacion,
                "FechaModulacion" => $fechaModLocal ? Carbon::parse($fechaModLocal)->format('Y-m-d') : '',
                "DODA" => $doda,
                "foto_patio" => $fotoPatio,
                "FormatoCartaPorte" => $docCCP,
                "PreAlta" => $boletaVacio,
                "BoletaPatio" => $boleta_patio,
                "FechaSolicitud" => Carbon::parse($c->created_at)->format('Y-m-d'),
                "naviera" => $c->naviera,
                "cita_at" => $c->cita_at,
                "eta" => $c->eta,
                "pedimento_recibido_at" => $c->pedimento_recibido_at,
                "tipo" => $tipo,
                "Observaciones" => (is_null($c->observaciones) || $c->observaciones === 'null' || trim($c->observaciones) === '') ? '' : $c->observaciones,
                "Terminal" => $c->terminal,
                "Puerto" => $c->puerto,
                "NAutorizacion" => $c->num_autorizacion,
                "cp_pedimento" => $c->cp_pedimento,
                "cp_clase_ped" => $c->cp_clase_ped,
                "dias_estadia" => $c->dias_estadia,
                "dias_pernocta" => $c->dias_pernocta,
                "tarifa_estadia" => $c->tarifa_estadia,
                "tarifa_pernocta" => $c->tarifa_pernocta,
                "total_estadia" => $c->total_estadia,
                "total_pernocta" => $c->total_pernocta,
                "total_general" => $c->total_general,
                "costo_maniobra_local" => $c->costo_maniobra_local,
                "estado_contenedor" => (is_null($c->estado_contenedor) || $c->estado_contenedor === 'null' || trim($c->estado_contenedor) === '') ? 'Ninguno' : $c->estado_contenedor,
                'agente_aduanal' => (is_null($c->agente_aduanal) || $c->agente_aduanal === 'null' || trim($c->agente_aduanal) === '') ? '' : $c->agente_aduanal,
                "Empresa" => $c->empresa,
                "Proveedor" => $c->proveedor,
                "Cliente" => $c->cliente,
                "Subcliente" => $c->subcliente,
                "id" => $c->id,
                "estatus_maniobra_id" => $c->estatus_maniobra_id,
                "convertido_foraneo" => str_contains($c->tipo_viaje_seleccion, 'foraneo'),
            ];
        });
    }

    public static function obtenerReferencias(string $texto): string
    {
        if (trim($texto) === '') {
            return '';
        }

        $elementos = preg_split('/\s+/', trim($texto));
        $referencias = [];

        foreach ($elementos as $elem) {
            $pos = strpos($elem, '-');
            if ($pos !== false) {
                $ref = trim(substr($elem, $pos + 1));
                if ($ref !== '') {
                    $referencias[] = $ref;
                }
            } elseif (preg_match('/\[(.*?)\]/', $elem, $m) && !empty($m[1])) {
                $referencias[] = trim($m[1]);
            }
        }

        return implode(' / ', $referencias);
    }

    public static function limpiarNumContenedor(string $texto): string
    {
        if (trim($texto) === '') {
            return '';
        }

        $elementos = preg_split('/\s+/', trim($texto));
        $contenedores = [];

        foreach ($elementos as $elem) {
            $pos = strpos($elem, '-');
            if ($pos !== false) {
                $cont = trim(substr($elem, 0, $pos));
                if ($cont !== '') {
                    $contenedores[] = $cont;
                }
            } else {
                $cont = trim(preg_replace('/\[.*?\]/', '', $elem));
                if ($cont !== '') {
                    $contenedores[] = $cont;
                }
            }
        }

        return implode(' ', $contenedores);
    }

    /**
     * Consulta las cotizaciones en seguimiento para el módulo de captura múltiple de costos.
     * Carga costos de cotización desde viajes->costos y costos de proveedor desde asignaciones.
     *
     * @param int $idEmpresa
     * @param int|null $idCliente
     * @param int|null $idCamion
     * @param string $estadoCosto 'no_capturados' | 'capturados' | 'todos'
     * @param string|null $fechaInicio Rango inicial de fecha_entrega (YYYY-MM-DD)
     * @param string|null $fechaFin Rango final de fecha_entrega (YYYY-MM-DD)
     * @return array
     */
    public function obtenerViajesParaCapturaCostos(
        int $idEmpresa,
        ?int $idCliente = null,
        ?int $idCamion = null,
        string $estadoCosto = 'todos',
        ?string $fechaInicio = null,
        ?string $fechaFin = null
    ): array
    {
        $query = Cotizaciones::query()
            ->select([
                'cotizaciones.id',
                'cotizaciones.id_empresa',
                'cotizaciones.id_cliente',
                'cotizaciones.id_proveedor',
                'cotizaciones.destino',
                'cotizaciones.peso_contenedor',
                'cotizaciones.peso_reglamentario',
                'cotizaciones.precio_viaje',
                'cotizaciones.burreo',
                'cotizaciones.maniobra',
                'cotizaciones.estadia',
                'cotizaciones.otro',
                'cotizaciones.precio_sobre_peso',
                'cotizaciones.precio_tonelada',
                'cotizaciones.base_factura',
                'cotizaciones.base_taref',
                'cotizaciones.iva',
                'cotizaciones.retencion',
                'cotizaciones.total',
                'cotizaciones.restante',
                'cotizaciones.prove_restante',
                'cotizaciones.retencion_automatica',
                'cotizaciones.latitud',
                'cotizaciones.longitud',
                'cotizaciones.direccion_mapa',
                'cotizaciones.direccion_entrega',
                'cotizaciones.estatus',
                'cotizaciones.fecha_entrega',
                'cotizaciones.fecha_modulacion',
                'cotizaciones.referencia_full',
                'cotizaciones.created_at',
            ])
            ->when($idEmpresa != 0, function ($q) use ($idEmpresa) {
                $q->where('cotizaciones.id_empresa', $idEmpresa);
            })
            ->where(function ($q) {
                $q->where('cotizaciones.jerarquia', '!=', 'Secundario')
                  ->orWhereNull('cotizaciones.jerarquia');
            })
            ->whereNotIn('cotizaciones.estatus', ['Cancelada', 'Pendiente'])
            ->where('cotizaciones.id_proveedor', '!=', 59); //tEMPORAL EXCLUI ESTE VAMOS A PONERLE ALGUN CANDADO "Transporte XYZ" (id_proveedor=59) from cost capture

        if (!empty($idCliente)) {
            $query->where('cotizaciones.id_cliente', $idCliente);
        }

        if (!empty($idCamion)) {
            $query->whereHas('DocCotizacion.Asignaciones', function ($q) use ($idCamion) {
                $q->where('id_camion', $idCamion);
            });
        }

        // Filtro por Periodo de Fecha de Entrega
        if (!empty($fechaInicio) && !empty($fechaFin)) {
            $query->whereBetween('cotizaciones.fecha_entrega', [$fechaInicio, $fechaFin]);
        } elseif (!empty($fechaInicio)) {
            $query->whereDate('cotizaciones.fecha_entrega', '>=', $fechaInicio);
        } elseif (!empty($fechaFin)) {
            $query->whereDate('cotizaciones.fecha_entrega', '<=', $fechaFin);
        }

        $cotizaciones = $query->with([
            'Cliente:id,nombre',
            'Empresa:id,nombre',
            'Proveedor:id,nombre,tipo_viaje',
            'DocCotizacion:id,id_cotizacion,num_contenedor',
            'DocCotizacion.Asignaciones:id,id_contenedor,id_proveedor,id_camion,id_operador,tipo_contrato,precio,burreo,maniobra,estadia,sobrepeso_proveedor,total_tonelada,base1_proveedor,base2_proveedor,otro,iva,retencion,total_proveedor',
            'DocCotizacion.Asignaciones.Camion:id,id_equipo,marca,placas',
            'DocCotizacion.Asignaciones.Operador:id,nombre',
            'DocCotizacion.Asignaciones.Proveedor:id,nombre,tipo_viaje',
            'viajes.costos',
            'movimientos' => function ($q) {
                $q->select('id', 'cobro_pago_id', 'cotizacion_id', 'monto')
                  ->with('cobroPago:id,tipo');
            },
        ])
        ->whereHas('Proveedor', function ($q) {
            $q->whereIn('tipo_viaje', ['foraneo', 'local_foraneo']);
        })
        ->orderBy('cotizaciones.created_at', 'desc')
        ->get();

        $rowsCotizacion = [];
        $rowsProveedor = [];

        foreach ($cotizaciones as $cot) {
            $doc = $cot->DocCotizacion;
            $asignacion = $doc?->Asignaciones;
            $viaje = $cot->viajes->sortByDesc('id')->first();
            $costos = $viaje?->costos ?? collect();

            // Link de mapas
            $mapaUrl = '';
            if (!empty($cot->latitud) && !empty($cot->longitud)) {
                $mapaUrl = "https://www.google.com/maps/search/?api=1&query={$cot->latitud},{$cot->longitud}";
            } elseif (!empty($cot->direccion_mapa)) {
                $mapaUrl = "https://www.google.com/maps/search/?api=1&query=" . urlencode($cot->direccion_mapa);
            } elseif (!empty($cot->direccion_entrega)) {
                $mapaUrl = "https://www.google.com/maps/search/?api=1&query=" . urlencode($cot->direccion_entrega);
            }

            $numContenedor = $doc?->num_contenedor ?? 'S/C';
            $destino = $cot->destino ?? '';
            $pesoContenedor = floatval($cot->peso_contenedor ?? 0);
            $pesoReglamentario = floatval($cot->peso_reglamentario ?: 22);
            $sobrepesoTon = max($pesoContenedor - $pesoReglamentario, 0);

            // Metadatos adicionales para reportería y Excel
            $clienteNombre = $cot->Cliente?->nombre ?? 'Sin cliente';
            $fechaEntrega = !empty($cot->fecha_entrega) ? date('Y-m-d', strtotime($cot->fecha_entrega)) : '';
            $fechaModulacion = !empty($cot->fecha_modulacion) ? date('Y-m-d', strtotime($cot->fecha_modulacion)) : '';
            $fechaCreacion = $cot->created_at ? $cot->created_at->format('Y-m-d') : '';
            $empresaNombre = $cot->Empresa?->nombre ?? '';
            $proveedorCot = $cot->Proveedor?->nombre ?? '';
            $transportistaNombre = $asignacion?->Proveedor?->nombre ?? ($cot->Proveedor?->nombre ?? 'N/A');
            $operadorNombre = $asignacion?->Operador?->nombre ?? 'Sin operador';
            $unidadCamion = $asignacion?->Camion ? ($asignacion->Camion->id_equipo . ' (' . ($asignacion->Camion->placas ?? 'S/P') . ')') : 'Sin unidad';
            $estatusViaje = $cot->estatus ?? 'N/A';

            // Cobros CXC (clientes) y Pagos CXP (proveedores) desde pagos_cobros / cobros_pagos_cotizaciones
            $cobrosCXC = floatval($cot->movimientos->filter(function ($m) {
                return $m->cobroPago && $m->cobroPago->tipo === 'cxc';
            })->sum('monto'));

            $pagosCXP = floatval($cot->movimientos->filter(function ($m) {
                return $m->cobroPago && $m->cobroPago->tipo === 'cxp';
            })->sum('monto'));

            // --- Costos Cotización (desde viajes->costos con fallback a cotizaciones) ---
            $costoViaje = floatval($costos->firstWhere('concepto', 'viaje')?->monto ?? $cot->precio_viaje ?? 0);
            $costoBurreo = floatval($costos->firstWhere('concepto', 'burreo')?->monto ?? $cot->burreo ?? 0);
            $costoManiobra = floatval($costos->firstWhere('concepto', 'maniobra')?->monto ?? $cot->maniobra ?? 0);
            $costoEstadia = floatval($costos->firstWhere('concepto', 'estadia')?->monto ?? $cot->estadia ?? 0);
            $costoOtro = floatval($costos->firstWhere('concepto', 'otro')?->monto ?? $cot->otro ?? 0);
            $costoBaseFactura = floatval($costos->firstWhere('concepto', 'base_factura')?->monto ?? $cot->base_factura ?? 0);
            $costoBaseTaref = floatval($costos->firstWhere('concepto', 'base_taref')?->monto ?? $cot->base_taref ?? 0);
            $costoIva = floatval($costos->firstWhere('concepto', 'iva')?->monto ?? $cot->iva ?? 0);
            $costoRetencion = floatval($costos->firstWhere('concepto', 'retencion')?->monto ?? $cot->retencion ?? 0);

            $costoSobrepesoObj = $costos->firstWhere('concepto', 'sobrepeso');
            $precioSobrepeso = floatval($costoSobrepesoObj?->meta['precio_sobre_peso'] ?? $cot->precio_sobre_peso ?? 0);
            $totalSobrepeso = floatval($costoSobrepesoObj?->monto ?? $cot->precio_tonelada ?? round($sobrepesoTon * $precioSobrepeso, 2));
            $totalCotizacion = floatval($cot->total ?? 0);

            // Validación de saldo pendiente por cobrar para Cotización (CXC):
            // Solo debe aparecer si el contenedor aún no ha sido cobrado completamente
            $tieneSaldoPendienteCot = ($totalCotizacion > 0)
                ? (round($totalCotizacion - $cobrosCXC, 2) > 0)
                : ($cobrosCXC == 0);

            if ($tieneSaldoPendienteCot) {
                $tieneCostoCotizacion = ($costoViaje > 0 || $totalCotizacion > 0 || $costoBaseFactura > 0);

                $incluirCot = match ($estadoCosto) {
                    'no_capturados' => !$tieneCostoCotizacion,
                    'capturados' => $tieneCostoCotizacion,
                    default => true,
                };

                if ($incluirCot) {
                    $rowsCotizacion[] = [
                        'id' => $cot->id,
                        'contenedor' => $numContenedor,
                        'estatus' => $estatusViaje,
                        'cliente' => $clienteNombre,
                        'fecha_entrega' => $fechaEntrega,
                        'fecha_modulacion' => $fechaModulacion,
                        'fecha_creacion' => $fechaCreacion,
                        'proveedor_empresa' => $empresaNombre ?: $proveedorCot,
                        'transportista' => $transportistaNombre,
                        'operador' => $operadorNombre,
                        'unidad' => $unidadCamion,
                        'destino' => $destino,
                        'mapas' => $mapaUrl,
                        'peso_contenedor' => $pesoContenedor,
                        'peso_reglamentario' => $pesoReglamentario,
                        'sobrepeso' => $sobrepesoTon,
                        'precio_viaje' => $costoViaje,
                        'burreo' => $costoBurreo,
                        'maniobra' => $costoManiobra,
                        'estadia' => $costoEstadia,
                        'otro' => $costoOtro,
                        'precio_sobre_peso' => $precioSobrepeso,
                        'total_sobrepeso' => $totalSobrepeso,
                        'base_factura' => $costoBaseFactura,
                        'base_taref' => $costoBaseTaref,
                        'iva' => $costoIva,
                        'retencion' => $costoRetencion,
                        'total' => $totalCotizacion,
                        'total_cobrado' => $cobrosCXC,
                        'saldo_pendiente' => round($totalCotizacion - $cobrosCXC, 2),
                        'estado_costo_label' => $tieneCostoCotizacion ? 'Capturado' : 'No capturado',
                        'retencion_automatica' => (bool) ($cot->retencion_automatica ?? true),
                        'updated_at' => $cot->updated_at?->toIso8601String(),
                        'asignacion_updated_at' => $asignacion?->updated_at?->toIso8601String(),
                    ];
                }
            }

            // --- Costos Proveedor (directo en asignaciones) ---
            $proveedorObj = $asignacion?->Proveedor ?? $cot->Proveedor;
            $tipoViajeProv = strtolower(trim((string) ($proveedorObj?->tipo_viaje ?? '')));
            $tipoContratoAsig = strtolower(trim((string) ($asignacion?->tipo_contrato ?? '')));

            // Regla de Negocio: En la pestaña Proveedor solo deben mostrarse viajes/contenedores
            // cuya asignación tenga tipo_contrato = 'Subcontratado' y proveedor foráneo o local_foráneo.
            $esSubcontratado = $asignacion && $tipoContratoAsig === 'subcontratado';
            $esProveedorValido = $esSubcontratado && $proveedorObj && in_array($tipoViajeProv, ['foraneo', 'local_foraneo']);

            if ($esProveedorValido) {
                $proveedorNombre = $proveedorObj->nombre ?? 'Sin proveedor';
                $precioProveedor = floatval($asignacion?->precio ?? 0);
                $burreoProveedor = floatval($asignacion?->burreo ?? 0);
                $maniobraProveedor = floatval($asignacion?->maniobra ?? 0);
                $estadiaProveedor = floatval($asignacion?->estadia ?? 0);
                $sobrepesoProveedor = floatval($asignacion?->sobrepeso_proveedor ?? 0);
                $totalTonelada = floatval($asignacion?->total_tonelada ?? round($sobrepesoTon * $sobrepesoProveedor, 2));
                $base1Proveedor = floatval($asignacion?->base1_proveedor ?? 0);
                $base2Proveedor = floatval($asignacion?->base2_proveedor ?? 0);
                $otroProveedor = floatval($asignacion?->otro ?? 0);
                $ivaProveedor = floatval($asignacion?->iva ?? 0);
                $retencionProveedor = floatval($asignacion?->retencion ?? 0);
                $totalProveedor = floatval($asignacion?->total_proveedor ?? 0);

                // Validación de saldo pendiente por pagar a Proveedor (CXP):
                // Solo debe aparecer si (total del proveedor - lo que ya se pagó) aún queda saldo pendiente
                $tieneSaldoPendienteProv = ($totalProveedor > 0)
                    ? (round($totalProveedor - $pagosCXP, 2) > 0)
                    : ($pagosCXP == 0);

                if ($tieneSaldoPendienteProv) {
                    $tieneCostoProveedor = ($precioProveedor > 0 || $totalProveedor > 0 || $base1Proveedor > 0);

                    $incluirProv = match ($estadoCosto) {
                        'no_capturados' => !$tieneCostoProveedor,
                        'capturados' => $tieneCostoProveedor,
                        default => true,
                    };

                    if ($incluirProv) {
                        $rowsProveedor[] = [
                            'id' => $cot->id,
                            'id_asignacion' => $asignacion?->id,
                            'id_proveedor' => $asignacion?->id_proveedor ?? $cot->id_proveedor,
                            'contenedor' => $numContenedor,
                            'estatus' => $estatusViaje,
                            'cliente' => $clienteNombre,
                            'fecha_entrega' => $fechaEntrega,
                            'fecha_creacion' => $fechaCreacion,
                            'destino' => $destino,
                            'mapas' => $mapaUrl,
                            'peso_contenedor' => $pesoContenedor,
                            'sobrepeso' => $sobrepesoTon,
                            'proveedor' => $proveedorNombre,
                            'tipo_proveedor' => $tipoViajeProv,
                            'transportista' => $transportistaNombre,
                            'operador' => $operadorNombre,
                            'unidad' => $unidadCamion,
                            'precio_proveedor' => $precioProveedor,
                            'burreo_proveedor' => $burreoProveedor,
                            'maniobra_proveedor' => $maniobraProveedor,
                            'estadia_proveedor' => $estadiaProveedor,
                            'sobrepeso_proveedor' => $sobrepesoProveedor,
                            'total_tonelada' => $totalTonelada,
                            'base1_proveedor' => $base1Proveedor,
                            'base2_proveedor' => $base2Proveedor,
                            'otro_proveedor' => $otroProveedor,
                            'iva_proveedor' => $ivaProveedor,
                            'retencion_proveedor' => $retencionProveedor,
                            'total_proveedor' => $totalProveedor,
                            'total_pagado' => $pagosCXP,
                            'saldo_pendiente' => round($totalProveedor - $pagosCXP, 2),
                            'estado_costo_label' => $tieneCostoProveedor ? 'Capturado' : 'No capturado',
                            'updated_at' => $cot->updated_at?->toIso8601String(),
                            'asignacion_updated_at' => $asignacion?->updated_at?->toIso8601String(),
                        ];
                    }
                }
            }
        }

        return [
            'cotizaciones' => $rowsCotizacion,
            'proveedores' => $rowsProveedor,
            'total_registros' => max(count($rowsCotizacion), count($rowsProveedor)),
        ];
    }

    /**
     * Verifica si una cotización (o su asignación de proveedor) fue modificada en BD
     * después de que el usuario cargó la pantalla (Optimistic Locking).
     * Retorna null si no hay conflicto, o un arreglo con el detalle comparativo si existe conflicto.
     */
    protected function verificarConcurrenciaCotizacion(
        Cotizaciones $cot,
        ?string $loadedUpdatedAt,
        array $datosEnviados,
        string $modo = 'cotizacion',
        ?Asignaciones $asignacion = null,
        ?string $loadedAsigUpdatedAt = null
    ): ?array {
        $conflictoCot = false;
        $conflictoAsig = false;

        if (!empty($loadedUpdatedAt) && $cot->updated_at) {
            try {
                $loadedCarbon = Carbon::parse($loadedUpdatedAt)->utc();
                $actualCarbon = $cot->updated_at->copy()->utc();
                $conflictoCot = $actualCarbon->gt($loadedCarbon);
            } catch (\Throwable) {
                $conflictoCot = false;
            }
        }

        if ($asignacion && !empty($loadedAsigUpdatedAt) && $asignacion->updated_at) {
            try {
                $loadedAsigCarbon = Carbon::parse($loadedAsigUpdatedAt)->utc();
                $actualAsigCarbon = $asignacion->updated_at->copy()->utc();
                $conflictoAsig = $actualAsigCarbon->gt($loadedAsigCarbon);
            } catch (\Throwable) {
                $conflictoAsig = false;
            }
        }

        if (!$conflictoCot && !$conflictoAsig) {
            return null;
        }

        $numContenedor = $cot->DocCotizacion?->num_contenedor ?: "Cotización #{$cot->id}";
        $costosService = app(ViajesCostosService::class);
        $diferencias = [];

        if ($modo === 'cotizacion' || $modo === 'ambos') {
            $camposCot = [
                'precio_viaje' => 'Precio Viaje',
                'burreo' => 'Burreo',
                'maniobra' => 'Maniobra',
                'estadia' => 'Estadía',
                'otro' => 'Otro',
                'precio_sobre_peso' => 'Precio Sobrepeso',
                'base_factura' => 'Base Factura',
                'base_taref' => 'Base Taref',
                'iva' => 'IVA',
                'retencion' => 'Retención',
                'total' => 'Total Cotización',
            ];

            foreach ($camposCot as $campo => $etiqueta) {
                if (!array_key_exists($campo, $datosEnviados)) {
                    continue;
                }
                $valorBd = round((float) ($cot->{$campo} ?? 0), 2);
                $valorEnv = $costosService->limpiarMonto($datosEnviados[$campo]);

                if ($valorBd !== $valorEnv) {
                    $diferencias[] = [
                        'campo' => $campo,
                        'etiqueta' => $etiqueta,
                        'actual_bd' => $valorBd,
                        'enviado' => $valorEnv,
                    ];
                }
            }
        }

        if ($asignacion && ($modo === 'proveedor' || $modo === 'ambos')) {
            $camposProv = [
                'precio_proveedor' => ['col' => 'precio', 'label' => 'Precio Proveedor'],
                'burreo_proveedor' => ['col' => 'burreo', 'label' => 'Burreo Proveedor'],
                'maniobra_proveedor' => ['col' => 'maniobra', 'label' => 'Maniobra Proveedor'],
                'estadia_proveedor' => ['col' => 'estadia', 'label' => 'Estadía Proveedor'],
                'otro_proveedor' => ['col' => 'otro', 'label' => 'Otro Proveedor'],
                'sobrepeso_proveedor' => ['col' => 'sobrepeso_proveedor', 'label' => 'Sobrepeso Proveedor'],
                'total_tonelada' => ['col' => 'total_tonelada', 'label' => 'Total Tonelada Prov.'],
                'base1_proveedor' => ['col' => 'base1_proveedor', 'label' => 'Base 1 Proveedor'],
                'base2_proveedor' => ['col' => 'base2_proveedor', 'label' => 'Base 2 Proveedor'],
                'iva_proveedor' => ['col' => 'iva', 'label' => 'IVA Proveedor'],
                'retencion_proveedor' => ['col' => 'retencion', 'label' => 'Retención Proveedor'],
                'total_proveedor' => ['col' => 'total_proveedor', 'label' => 'Total Proveedor'],
            ];

            foreach ($camposProv as $input => $cfg) {
                if (!array_key_exists($input, $datosEnviados)) {
                    continue;
                }
                $valorBd = round((float) ($asignacion->{$cfg['col']} ?? 0), 2);
                $valorEnv = $costosService->limpiarMonto($datosEnviados[$input]);

                if ($valorBd !== $valorEnv) {
                    $diferencias[] = [
                        'campo' => $input,
                        'etiqueta' => $cfg['label'],
                        'actual_bd' => $valorBd,
                        'enviado' => $valorEnv,
                    ];
                }
            }
        }

        $fechaActual = $cot->updated_at
            ? $cot->updated_at->copy()->setTimezone(config('app.timezone', 'America/Mexico_City'))->format('Y-m-d H:i:s')
            : null;

        return [
            'cotizacion_id' => $cot->id,
            'contenedor' => $numContenedor,
            'ultima_actualizacion' => $fechaActual,
            'diferencias' => $diferencias,
        ];
    }

    /**
     * Guarda en lote los costos de cotización en viajes->costos y actualiza cotizaciones bajo transacción.
     *
     * @param array $items
     * @param int $idEmpresa
     * @param array $updatedTimestamps
     * @return int Cantidad de registros actualizados
     * @throws ConcurrenciaCostosException
     */
    public function guardarCostosCotizacionMultiple(array $items, int $idEmpresa, array &$updatedTimestamps = []): int
    {
        return DB::transaction(function () use ($items, $idEmpresa, &$updatedTimestamps) {
            $costosService = app(ViajesCostosService::class);
            $actualizados = 0;
            $cotizacionesActualizadas = [];
            $conflictos = [];

            foreach ($items as $item) {
                if (empty($item['id'])) {
                    continue;
                }

                $cot = Cotizaciones::where('id_empresa', $idEmpresa)->lockForUpdate()->findOrFail($item['id']);
                $asignacion = $cot->DocCotizacion?->Asignaciones;

                $conflicto = $this->verificarConcurrenciaCotizacion(
                    $cot,
                    $item['loaded_updated_at'] ?? null,
                    $item,
                    'cotizacion',
                    $asignacion,
                    $item['loaded_asignacion_updated_at'] ?? null
                );

                if ($conflicto !== null) {
                    $conflictos[] = $conflicto;
                }
            }

            if (!empty($conflictos)) {
                throw new ConcurrenciaCostosException(
                    'Uno o más viajes fueron modificados por otra sesión después de cargar la pantalla. Recargue para evitar sobrescribir cambios.',
                    $conflictos
                );
            }

            foreach ($items as $item) {
                if (empty($item['id'])) {
                    continue;
                }

                $cot = Cotizaciones::where('id_empresa', $idEmpresa)->lockForUpdate()->findOrFail($item['id']);

                $pesoContenedor = floatval($item['peso_contenedor'] ?? $cot->peso_contenedor ?? 0);
                $pesoReglamentario = floatval($item['peso_reglamentario'] ?? $cot->peso_reglamentario ?: 22);
                $sobrepeso = max($pesoContenedor - $pesoReglamentario, 0);

                $precioSobrepeso = floatval(str_replace(',', '', (string) ($item['precio_sobre_peso'] ?? 0)));
                $totalSobrepeso = round($sobrepeso * $precioSobrepeso, 2);

                $precioViaje = floatval(str_replace(',', '', (string) ($item['precio_viaje'] ?? 0)));
                $burreo = floatval(str_replace(',', '', (string) ($item['burreo'] ?? 0)));
                $maniobra = floatval(str_replace(',', '', (string) ($item['maniobra'] ?? 0)));
                $estadia = floatval(str_replace(',', '', (string) ($item['estadia'] ?? 0)));
                $otro = floatval(str_replace(',', '', (string) ($item['otro'] ?? 0)));
                $baseFactura = floatval(str_replace(',', '', (string) ($item['base_factura'] ?? 0)));
                $baseTaref = floatval(str_replace(',', '', (string) ($item['base_taref'] ?? 0)));
                $iva = floatval(str_replace(',', '', (string) ($item['iva'] ?? 0)));
                $retencion = floatval(str_replace(',', '', (string) ($item['retencion'] ?? 0)));
                $total = floatval(str_replace(',', '', (string) ($item['total'] ?? 0)));

                // Actualizar cotización
                $cot->peso_contenedor = $pesoContenedor;
                $cot->peso_reglamentario = $pesoReglamentario;
                $cot->sobrepeso = $sobrepeso;
                $cot->precio_sobre_peso = $precioSobrepeso;
                $cot->precio_tonelada = $totalSobrepeso;
                $cot->precio_viaje = $precioViaje;
                $cot->burreo = $burreo;
                $cot->maniobra = $maniobra;
                $cot->estadia = $estadia;
                $cot->otro = $otro;
                $cot->base_factura = $baseFactura;
                $cot->base_taref = $baseTaref;
                $cot->iva = $iva;
                $cot->retencion = $retencion;
                $cot->total = $total;

                $totalCobrado = method_exists($cot, 'cobros') && $cot->cobros()->exists() ? floatval($cot->cobros()->sum('monto')) : 0;
                $nuevoRestante = max(round($total - $totalCobrado, 2), 0);
                $cot->restante = $nuevoRestante;
                $cot->estatus_pago = ($nuevoRestante <= 0) ? '1' : '0';
                $cot->save();

                // Resolver viaje y sincronizar en viajes->costos (viajes_costos)
                $viaje = $cot->viajes()->orderByRaw("CASE WHEN estado = 'activo' THEN 0 ELSE 1 END")->first();
                if (!$viaje) {
                    $esFull = (!empty($cot->referencia_full) || (isset($cot->tipo_viaje) && strcasecmp((string) $cot->tipo_viaje, 'Full') === 0));
                    $viaje = Viajes::create([
                        'tipo' => $esFull ? 'full' : 'sencillo',
                        'estado' => 'activo',
                    ]);
                    $viaje->cotizaciones()->syncWithoutDetaching([$cot->id]);
                }

                $costosService->syncDesdeRequest($viaje, [
                    'precio_viaje' => $precioViaje,
                    'burreo' => $burreo,
                    'maniobra' => $maniobra,
                    'estadia' => $estadia,
                    'otro' => $otro,
                    'base_factura' => $baseFactura,
                    'base_taref' => $baseTaref,
                    'iva' => $iva,
                    'retencion' => $retencion,
                    'precio_sobre_peso' => $precioSobrepeso,
                    'sobrePeso' => $sobrepeso,
                ]);

                $actualizados++;
                $cotizacionesActualizadas[] = $cot;
                $cot->refresh();
                $updatedTimestamps[$cot->id] = [
                    'updated_at' => $cot->updated_at?->toIso8601String(),
                    'asignacion_updated_at' => $cot->DocCotizacion?->Asignaciones?->updated_at?->toIso8601String(),
                ];
            }

            // Sincronizar pólizas contables de provisión (CxC vs Ingresos por fletes)
            $principalesProcesadas = [];
            foreach ($cotizacionesActualizadas as $cotActualizada) {
                try {
                    $cotActualizada = Cotizaciones::find($cotActualizada->id) ?? $cotActualizada;

                    if (!empty($cotActualizada->referencia_full)) {
                        $cotPrincipal = ($cotActualizada->jerarquia === 'Principal')
                            ? $cotActualizada
                            : Cotizaciones::where('referencia_full', $cotActualizada->referencia_full)
                                ->where('jerarquia', 'Principal')
                                ->first();

                        if ($cotPrincipal && !in_array($cotPrincipal->id, $principalesProcesadas)) {
                            $cotPrincipal = Cotizaciones::find($cotPrincipal->id) ?? $cotPrincipal;
                            $this->contabilizarProvisionViaje($cotPrincipal);
                            $principalesProcesadas[] = $cotPrincipal->id;
                        } elseif (!$cotPrincipal) {
                            $this->contabilizarProvisionViaje($cotActualizada);
                        }
                    } else {
                        $this->contabilizarProvisionViaje($cotActualizada);
                    }
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning("Error actualizando provisión contable de cotización #{$cotActualizada->id}: " . $e->getMessage());
                }
            }

            return $actualizados;
        });
    }

    /**
     * Guarda en lote los costos de proveedor directamente en la tabla asignaciones y recalcula prove_restante.
     *
     * @param array $items
     * @param int $idEmpresa
     * @param array $updatedTimestamps
     * @return int Cantidad de registros actualizados
     * @throws ConcurrenciaCostosException
     */
    public function guardarCostosProveedorMultiple(array $items, int $idEmpresa, array &$updatedTimestamps = []): int
    {
        return DB::transaction(function () use ($items, $idEmpresa, &$updatedTimestamps) {
            $actualizados = 0;
            $conflictos = [];

            foreach ($items as $item) {
                if (empty($item['id'])) {
                    continue;
                }

                $cot = Cotizaciones::where('id_empresa', $idEmpresa)->lockForUpdate()->findOrFail($item['id']);
                $asignacion = $cot->DocCotizacion?->Asignaciones;

                if ($asignacion) {
                    $asignacion = Asignaciones::where('id', $asignacion->id)->lockForUpdate()->first();
                }

                $conflicto = $this->verificarConcurrenciaCotizacion(
                    $cot,
                    $item['loaded_updated_at'] ?? null,
                    $item,
                    'proveedor',
                    $asignacion,
                    $item['loaded_asignacion_updated_at'] ?? null
                );

                if ($conflicto !== null) {
                    $conflictos[] = $conflicto;
                }
            }

            if (!empty($conflictos)) {
                throw new ConcurrenciaCostosException(
                    'Uno o más viajes fueron modificados por otra sesión después de cargar la pantalla. Recargue para evitar sobrescribir cambios.',
                    $conflictos
                );
            }

            foreach ($items as $item) {
                if (empty($item['id'])) {
                    continue;
                }

                $cot = Cotizaciones::where('id_empresa', $idEmpresa)->lockForUpdate()->findOrFail($item['id']);
                $asignacion = $cot->DocCotizacion?->Asignaciones;

                if (!$asignacion) {
                    continue;
                }

                $asignacion->precio = floatval(str_replace(',', '', (string) ($item['precio_proveedor'] ?? 0)));
                $asignacion->burreo = floatval(str_replace(',', '', (string) ($item['burreo_proveedor'] ?? 0)));
                $asignacion->maniobra = floatval(str_replace(',', '', (string) ($item['maniobra_proveedor'] ?? 0)));
                $asignacion->estadia = floatval(str_replace(',', '', (string) ($item['estadia_proveedor'] ?? 0)));
                $asignacion->otro = floatval(str_replace(',', '', (string) ($item['otro_proveedor'] ?? 0)));
                $asignacion->sobrepeso_proveedor = floatval(str_replace(',', '', (string) ($item['sobrepeso_proveedor'] ?? 0)));
                $asignacion->total_tonelada = floatval(str_replace(',', '', (string) ($item['total_tonelada'] ?? 0)));
                $asignacion->base1_proveedor = floatval(str_replace(',', '', (string) ($item['base1_proveedor'] ?? 0)));
                $asignacion->base2_proveedor = floatval(str_replace(',', '', (string) ($item['base2_proveedor'] ?? 0)));
                $asignacion->iva = floatval(str_replace(',', '', (string) ($item['iva_proveedor'] ?? 0)));
                $asignacion->retencion = floatval(str_replace(',', '', (string) ($item['retencion_proveedor'] ?? 0)));
                $asignacion->total_proveedor = floatval(str_replace(',', '', (string) ($item['total_proveedor'] ?? 0)));

                if (!empty($item['id_proveedor'])) {
                    $asignacion->id_proveedor = $item['id_proveedor'];
                    $cot->id_proveedor = $item['id_proveedor'];
                }

                $asignacion->save();

                // Recalcular saldo proveedor en cotización
                $totalPagadoProv = method_exists($cot, 'pagos') && $cot->pagos()->exists() ? floatval($cot->pagos()->sum('monto')) : 0;
                $cot->prove_restante = max(round($asignacion->total_proveedor - $totalPagadoProv, 2), 0);
                $cot->save();

                $actualizados++;
                $updatedTimestamps[$cot->id] = [
                    'updated_at' => $cot->updated_at?->toIso8601String(),
                    'asignacion_updated_at' => $asignacion->updated_at?->toIso8601String(),
                ];
            }

            return $actualizados;
        });
    }

    /**
     * Actualiza una cotización (Sencillo o Full), su documentación, costos en viajes_costos,
     * asignación de proveedor (si aplica) y póliza de provisión dentro de una transacción atómica.
     *
     * @throws \InvalidArgumentException|\DomainException
     */
    public function actualizarCotizacionDesdeEdit(int $id, array $data, bool $retencionAutomatica): array
    {
        $costosService = app(ViajesCostosService::class);
        $contenedores = $data['Contenedores'] ?? [];
        $tipoCotizacion = (string) ($data['TipoCotizacion'] ?? 'Sencillo');

        if (empty($contenedores) || !is_array($contenedores)) {
            throw new \DomainException('No se recibieron contenedores para actualizar.');
        }

        return DB::transaction(function () use ($id, $data, $retencionAutomatica, $costosService, $contenedores, $tipoCotizacion) {
            $referenciaFull = null;
            if ($tipoCotizacion === 'Full') {
                $cotBase = Cotizaciones::findOrFail($id);
                $referenciaFull = $cotBase->referencia_full;
            }

            $viaje = $this->resolverViajeDesdeRequest($tipoCotizacion, $id);

            $precioViaje = $costosService->limpiarMonto($data['precio_viaje'] ?? 0);
            $maniobra = $costosService->limpiarMonto($data['maniobra'] ?? 0);
            $otro = $costosService->limpiarMonto($data['otro'] ?? 0);
            $iva = $costosService->limpiarMonto($data['iva'] ?? 0);
            $retencion = $costosService->limpiarMonto($data['retencion'] ?? 0);
            $burreo = $costosService->limpiarMonto($data['burreo'] ?? 0);
            $estadia = $costosService->limpiarMonto($data['estadia'] ?? 0);
            $baseFactura = $costosService->limpiarMonto($data['base_factura'] ?? 0);
            $baseTaref = $costosService->limpiarMonto($data['base_taref'] ?? 0);
            $precioSobrePeso = $costosService->limpiarMonto($data['precio_sobre_peso'] ?? $data['precioSobrePeso'] ?? 0);

            $pesoReglamentarioRaw = $data['peso_reglamentario'] ?? 22;

            // Validar todos los contenedores y calcular sobrepeso acumulado del viaje
            $contenedoresPreparados = [];
            $sobrepesoTotalViaje = 0.0;

            foreach ($contenedores as $contenedor) {
                $numContenedor = str_replace(' ', '', (string) ($contenedor['num_contenedor'] ?? ''));

                if ($tipoCotizacion === 'Full') {
                    $cotizacion = Cotizaciones::where('referencia_full', $referenciaFull)
                        ->where('jerarquia', $contenedor['jerarquia'] ?? 'Principal')
                        ->lockForUpdate()
                        ->firstOrFail();
                    $cotId = $cotizacion->id;
                } else {
                    $cotId = $id;
                    $cotizacion = Cotizaciones::lockForUpdate()->findOrFail($cotId);
                }

                $docTemp = DocumCotizacion::where('id_cotizacion', $cotId)->first();
                $asigTemp = $docTemp ? Asignaciones::where('id_contenedor', $docTemp->id)->lockForUpdate()->first() : null;
                $conflicto = $this->verificarConcurrenciaCotizacion(
                    $cotizacion,
                    $data['loaded_updated_at'] ?? null,
                    $data,
                    'ambos',
                    $asigTemp,
                    $data['loaded_asignacion_updated_at'] ?? null
                );

                if ($conflicto !== null) {
                    throw new ConcurrenciaCostosException(
                        'Este viaje fue modificado en otra sesión después de que abriste esta pantalla. Recarga para ver los valores actuales antes de guardar.',
                        [$conflicto]
                    );
                }

                $contenedorExistente = DocumCotizacion::where('num_contenedor', $numContenedor)
                    ->where('id_cotizacion', '!=', $cotId)
                    ->first();

                if ($contenedorExistente) {
                    throw new \DomainException("Contenedor {$numContenedor} creado previamente. El contenedor ya existe en la empresa.");
                }

                $datosPeso = $this->validarYCalcularPesoSobrepeso(
                    $contenedor['peso_contenedor'] ?? null,
                    $pesoReglamentarioRaw
                );

                $sobrepesoTotalViaje += (float) $datosPeso['sobrepeso'];

                $contenedoresPreparados[] = [
                    'cotId' => $cotId,
                    'cotizacion' => $cotizacion,
                    'contenedor' => $contenedor,
                    'numContenedor' => $numContenedor,
                    'datosPeso' => $datosPeso,
                ];
            }

            $totalSobrepesoViaje = round($sobrepesoTotalViaje * $precioSobrePeso, 2);
            $totalCotizacion = round(
                $precioViaje
                + $burreo
                + $maniobra
                + $estadia
                + $otro
                + $totalSobrepesoViaje
                + $iva
                - $retencion,
                2
            );

            $tieneDatosProveedor = array_key_exists('precio_proveedor', $data)
                || array_key_exists('total_proveedor', $data);

            $cotizacionesActualizadas = [];

            foreach ($contenedoresPreparados as $item) {
                $cotId = $item['cotId'];
                $cotizaciones = $item['cotizacion'];
                $contenedor = $item['contenedor'];
                $numContenedor = $item['numContenedor'];
                $datosPeso = $item['datosPeso'];

                $docCotizaciones = DocumCotizacion::where('id_cotizacion', '=', $cotId)->first();
                if ($docCotizaciones) {
                    $docCotizaciones->num_contenedor = $numContenedor;
                    if (array_key_exists('terminal', $contenedor)) {
                        $docCotizaciones->terminal = $contenedor['terminal'];
                    }
                    if (array_key_exists('num_autorizacion', $contenedor)) {
                        $docCotizaciones->num_autorizacion = $contenedor['num_autorizacion'];
                    }
                    if (array_key_exists('num_boleta_liberacion', $contenedor)) {
                        $docCotizaciones->num_boleta_liberacion = $contenedor['num_boleta_liberacion'] ?? '';
                    }
                    if (array_key_exists('num_doda', $contenedor)) {
                        $docCotizaciones->num_doda = $contenedor['num_doda'];
                    }
                    if (array_key_exists('num_carta_porte', $contenedor)) {
                        $docCotizaciones->num_carta_porte = $contenedor['num_carta_porte'];
                    }
                    if (array_key_exists('fecha_boleta_vacio', $contenedor)) {
                        $docCotizaciones->fecha_boleta_vacio = $contenedor['fecha_boleta_vacio'];
                    }
                    if (array_key_exists('ccp', $contenedor)) {
                        $docCotizaciones->ccp = $contenedor['ccp'];
                    }
                    if (array_key_exists('cima', $contenedor)) {
                        $docCotizaciones->cima = $contenedor['cima'];
                    }
                    $docCotizaciones->save();
                }

                $verificarCobroAnterior = $cotizaciones->restante;

                $cotizaciones->id_cliente = $data['id_cliente'] ?? $cotizaciones->id_cliente;
                $cotizaciones->id_subcliente = $data['id_subcliente'] ?? $cotizaciones->id_subcliente;
                $cotizaciones->origen = $data['origen'] ?? $cotizaciones->origen;
                $cotizaciones->destino = $data['destino'] ?? $cotizaciones->destino;
                if (array_key_exists('direccion_entrega', $contenedor)) {
                    $cotizaciones->direccion_entrega = $contenedor['direccion_entrega'];
                }
                $cotizaciones->uso_recinto = (($data['text_recinto'] ?? null) === 'recinto-si') ? 1 : 0;
                if (array_key_exists('direccion_recinto', $data)) {
                    $cotizaciones->direccion_recinto = $data['direccion_recinto'];
                }

                if (array_key_exists('fecha_modulacion', $contenedor)) {
                    $cotizaciones->fecha_modulacion = $contenedor['fecha_modulacion'];
                }
                if (array_key_exists('fecha_entrega', $contenedor)) {
                    $cotizaciones->fecha_entrega = $contenedor['fecha_entrega'];
                }
                if (array_key_exists('tamano', $contenedor)) {
                    $cotizaciones->tamano = $contenedor['tamano'];
                }

                $cotizaciones->peso_contenedor = $datosPeso['peso_contenedor'];
                $cotizaciones->peso_reglamentario = $datosPeso['peso_reglamentario'];
                $cotizaciones->sobrepeso = $datosPeso['sobrepeso'];

                if (array_key_exists('bloque', $contenedor)) {
                    $cotizaciones->bloque = $contenedor['bloque'];
                }
                if (array_key_exists('bloque_hora_i', $contenedor)) {
                    $cotizaciones->bloque_hora_i = $contenedor['bloque_hora_i'];
                }
                if (array_key_exists('bloque_hora_f', $contenedor)) {
                    $cotizaciones->bloque_hora_f = $contenedor['bloque_hora_f'];
                }
                if (array_key_exists('fecha_eir', $contenedor)) {
                    $cotizaciones->fecha_eir = $contenedor['fecha_eir'];
                }

                $cotizaciones->precio_viaje = $precioViaje;
                $cotizaciones->maniobra = $maniobra;
                $cotizaciones->otro = $otro;
                $cotizaciones->iva = $iva;
                $cotizaciones->retencion = $retencion;
                $cotizaciones->burreo = $burreo;
                $cotizaciones->estadia = $estadia;
                $cotizaciones->base_factura = $baseFactura;
                $cotizaciones->base_taref = $baseTaref;
                $cotizaciones->precio_sobre_peso = $precioSobrePeso;
                $cotizaciones->precio_tonelada = round(((float) $datosPeso['sobrepeso']) * $precioSobrePeso, 2);
                $cotizaciones->total = $totalCotizacion;

                $cotizaciones->latitud = $data['latitud'] ?? $cotizaciones->latitud;
                $cotizaciones->longitud = $data['longitud'] ?? $cotizaciones->longitud;
                $cotizaciones->direccion_mapa = $data['direccion_mapa'] ?? $cotizaciones->direccion_mapa;
                $cotizaciones->retencion_automatica = $retencionAutomatica;

                if (array_key_exists('observaciones_edo_cuenta', $data)) {
                    $cotizaciones->observaciones_edo_cuenta = $data['observaciones_edo_cuenta'];
                }

                $cobrado = (float) $cotizaciones->cobros()->sum('monto');
                $cotizaciones->restante = round($totalCotizacion - $cobrado, 2);
                $cotizaciones->motivo_demora = $verificarCobroAnterior;

                // Solo actualizar costos de proveedor si el viaje tiene proveedor asignado y llegaron datos del tab Proveedor
                if ($docCotizaciones && $tieneDatosProveedor) {
                    $asignacion = Asignaciones::where('id_contenedor', $docCotizaciones->id)->first();
                    if (!is_null($asignacion) && !is_null($asignacion->id_proveedor)) {
                        $pagado = (float) $cotizaciones->pagos()->sum('monto');
                        $totalPagadoPro = $costosService->limpiarMonto($data['total_proveedor'] ?? 0);

                        $cotizaciones->prove_restante = round($totalPagadoPro - $pagado, 2);

                        $asignacion->precio = $costosService->limpiarMonto($data['precio_proveedor'] ?? 0);
                        $asignacion->burreo = $costosService->limpiarMonto($data['burreo_proveedor'] ?? 0);
                        $asignacion->maniobra = $costosService->limpiarMonto($data['maniobra_proveedor'] ?? 0);
                        $asignacion->estadia = $costosService->limpiarMonto($data['estadia_proveedor'] ?? 0);
                        $asignacion->otro = $costosService->limpiarMonto($data['otro_proveedor'] ?? 0);
                        $asignacion->sobrepeso_proveedor = $costosService->limpiarMonto($data['sobrepeso_proveedor'] ?? 0);
                        $asignacion->total_tonelada = $costosService->limpiarMonto($data['total_tonelada'] ?? 0);
                        $asignacion->base1_proveedor = $costosService->limpiarMonto($data['base1_proveedor'] ?? 0);
                        $asignacion->base2_proveedor = $costosService->limpiarMonto($data['base2_proveedor'] ?? 0);
                        $asignacion->iva = $costosService->limpiarMonto($data['iva_proveedor'] ?? 0);
                        $asignacion->retencion = $costosService->limpiarMonto($data['retencion_proveedor'] ?? 0);
                        $asignacion->total_proveedor = $totalPagadoPro;

                        if (!empty($data['id_proveedor'])) {
                            $asignacion->id_proveedor = $data['id_proveedor'];
                        }

                        $asignacion->save();
                    }
                }

                if (!empty($data['id_proveedor'])) {
                    $cotizaciones->id_proveedor = $data['id_proveedor'];
                }

                $cotizaciones->save();

                $viaje->cotizaciones()->syncWithoutDetaching([$cotizaciones->id]);
                $cotizacionesActualizadas[] = $cotizaciones;
            }

            // Sincronizar viajes_costos (disparando AuditObserver con num_contenedor en referencia)
            $costosService->syncDesdeRequest($viaje, [
                'precio_viaje' => $precioViaje,
                'maniobra' => $maniobra,
                'otro' => $otro,
                'iva' => $iva,
                'retencion' => $retencion,
                'burreo' => $burreo,
                'estadia' => $estadia,
                'base_factura' => $baseFactura,
                'base_taref' => $baseTaref,
                'precio_sobre_peso' => $precioSobrePeso,
                'sobrePeso' => $sobrepesoTotalViaje,
            ]);

            // Contabilizar provisión contable automática del viaje (CxC vs Ingresos por fletes)
            try {
                if ($tipoCotizacion === 'Full' && !empty($referenciaFull)) {
                    $cotizacionesFull = Cotizaciones::where('referencia_full', $referenciaFull)->get();
                    foreach ($cotizacionesFull as $cotFull) {
                        $this->contabilizarProvisionViaje($cotFull);
                    }
                } else {
                    $cotizacionSingle = $cotizacionesActualizadas[0] ?? Cotizaciones::find($id);
                    if ($cotizacionSingle) {
                        $this->contabilizarProvisionViaje($cotizacionSingle);
                    }
                }
            } catch (\Throwable $e) {
                Log::warning("No se pudo generar póliza contable para cotización #{$id}: " . $e->getMessage());
            }

            return [
                'Titulo' => 'Datos actualizados correctamente',
                'Mensaje' => 'Los datos del viaje se han actualizado correctamente',
                'TMensaje' => 'success',
            ];
        });
    }
}
