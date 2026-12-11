<?php

namespace App\Services;

use App\Models\Asignaciones;
use App\Models\Cotizaciones;
use App\Models\ViajesCostos;

class ViajesCostosService
{
    public function syncDesdeRequest($viaje, $request)
    {
        $this->procesarCostosBase($viaje, $request);
        $this->procesarSobrepeso($viaje, $request);
    }

    public function eliminarCostos($viaje)
    {
        $viaje->costos()->get()->each->delete();
    }

    /**
     * Resetea a 0 exclusivamente los valores de costos capturados en /cotizaciones/edit/
     * (Tab Cotización: cotizaciones + viajes_costos, y Tab Proveedor: asignaciones)
     * cuando se deshace/anula una planeación, sin alterar pesos ni datos generales del viaje.
     */
    public function resetearCostosPorAnulacionPlaneacion(Cotizaciones $cotizacion, ?Asignaciones $asignacion = null): void
    {
        $referenciaFull = trim((string) ($cotizacion->referencia_full ?? ''));

        $cotizacionesAfectadas = $referenciaFull !== ''
            ? Cotizaciones::whereNotNull('referencia_full')
                ->whereRaw("TRIM(referencia_full) != ''")
                ->where('referencia_full', $referenciaFull)
                ->get()
            : collect([$cotizacion]);

        if (!$cotizacionesAfectadas->contains('id', $cotizacion->id)) {
            $cotizacionesAfectadas->push($cotizacion);
        }

        $camposCostosCotizacion = [
            'precio_viaje',
            'burreo',
            'maniobra',
            'estadia',
            'otro',
            'iva',
            'retencion',
            'base_factura',
            'base_taref',
            'precio_sobre_peso',
            'precio_tonelada',
            'total',
            'restante',
            'prove_restante',
        ];

        $viajesLimpiados = [];

        foreach ($cotizacionesAfectadas as $cot) {
            foreach ($cot->viajes()->get() as $viaje) {
                if (!in_array($viaje->id, $viajesLimpiados, true)) {
                    $this->eliminarCostos($viaje);
                    $viajesLimpiados[] = $viaje->id;
                }
            }

            $tieneCostosCot = false;
            foreach ($camposCostosCotizacion as $campo) {
                if ($this->limpiarMonto($cot->{$campo} ?? 0) != 0.0) {
                    $tieneCostosCot = true;
                    break;
                }
            }

            if ($tieneCostosCot) {
                foreach ($camposCostosCotizacion as $campo) {
                    $cot->{$campo} = 0;
                }
                $cot->save();
            }

            if ($cot->id === $cotizacion->id) {
                foreach ($camposCostosCotizacion as $campo) {
                    $cotizacion->{$campo} = 0;
                }
            }
        }

        if ($asignacion) {
            $camposCostosProveedor = [
                'precio',
                'burreo',
                'maniobra',
                'estadia',
                'otro',
                'sobrepeso_proveedor',
                'total_tonelada',
                'base1_proveedor',
                'base2_proveedor',
                'iva',
                'retencion',
                'total_proveedor',
            ];

            $tieneCostosProv = false;
            foreach ($camposCostosProveedor as $campo) {
                if ($this->limpiarMonto($asignacion->{$campo} ?? 0) != 0.0) {
                    $tieneCostosProv = true;
                    break;
                }
            }

            if ($tieneCostosProv) {
                foreach ($camposCostosProveedor as $campo) {
                    $asignacion->{$campo} = 0;
                }
                $asignacion->save();
            }
        }
    }

    public function recalcularTotales($viaje)
    {
        return $viaje->costos->sum(function ($costo) {
            return $costo->tipo_operacion === 'descuento'
                ? -$costo->monto
                : $costo->monto;
        });
    }

    /**
     * Construye el arreglo de costos para la vista de edición de cotización.
     * Prioriza viajes_costos del viaje activo y aplica fallback a las columnas de cotizaciones
     * únicamente cuando el viaje aún no cuenta con registros sincronizados en viajes_costos.
     */
    public function obtenerCostosFormulario(Cotizaciones $cotizacion): array
    {
        $mapaCostos = config('CatAuxiliares.costosViajes', []);

        $viaje = $cotizacion->viajes()
            ->orderByRaw("CASE WHEN estado = 'activo' THEN 0 ELSE 1 END")
            ->with('costos')
            ->first();

        $tieneCostosEnViaje = $viaje && $viaje->costos->isNotEmpty();
        $costosForm = [];

        foreach ($mapaCostos as $input => $config) {
            $concepto = $config['concepto'];
            $costo = $viaje?->costos->firstWhere('concepto', $concepto);

            if ($tieneCostosEnViaje) {
                $costosForm[$input] = (float) ($costo?->monto ?? 0);
            } else {
                $costosForm[$input] = $this->limpiarMonto($cotizacion->{$input} ?? 0);
            }
        }

        $sobrepeso = $viaje?->costos->firstWhere('concepto', 'sobrepeso');

        if ($tieneCostosEnViaje) {
            $costosForm['precio_sobre_peso'] = (float) ($sobrepeso?->meta['precio_sobre_peso'] ?? 0);
            $costosForm['sobrepeso_viaje'] = (float) ($sobrepeso?->meta['peso'] ?? 0);
            $costosForm['precio_tonelada'] = (float) ($sobrepeso?->meta['precio_tonelada'] ?? 0);
            $costosForm['total_sobrepeso_viaje'] = (float) ($sobrepeso?->monto ?? 0);
        } else {
            $pesoSobrepeso = $this->limpiarMonto($cotizacion->sobrepeso ?? 0);
            $precioSobrepeso = $this->limpiarMonto($cotizacion->precio_sobre_peso ?? 0);
            $totalSobrepeso = $this->limpiarMonto($cotizacion->precio_tonelada ?? round($pesoSobrepeso * $precioSobrepeso, 2));

            $costosForm['precio_sobre_peso'] = $precioSobrepeso;
            $costosForm['sobrepeso_viaje'] = $pesoSobrepeso;
            $costosForm['precio_tonelada'] = $totalSobrepeso;
            $costosForm['total_sobrepeso_viaje'] = $totalSobrepeso;
        }

        $totalCalculado = round(
            ($costosForm['precio_viaje'] ?? 0)
            + ($costosForm['burreo'] ?? 0)
            + ($costosForm['maniobra'] ?? 0)
            + ($costosForm['estadia'] ?? 0)
            + ($costosForm['otro'] ?? 0)
            + ($costosForm['total_sobrepeso_viaje'] ?? 0)
            + ($costosForm['iva'] ?? 0)
            - ($costosForm['retencion'] ?? 0),
            2
        );

        $costosForm['total'] = $totalCalculado > 0
            ? $totalCalculado
            : $this->limpiarMonto($cotizacion->total ?? 0);

        return $costosForm;
    }

    /**
     * Limpia y convierte valores monetarios/numéricos a float seguro.
     */
    public function limpiarMonto($valor): float
    {
        if ($valor === null || $valor === '') {
            return 0.0;
        }
        $limpio = preg_replace('/[^\d.\-]/', '', str_replace(',', '', (string) $valor));

        return is_numeric($limpio) ? round((float) $limpio, 2) : 0.0;
    }

    private function procesarCostosBase($viaje, $request)
    {
        $mapaCostos = config('CatAuxiliares.costosViajes', []);

        foreach ($mapaCostos as $input => $configCosto) {
            if (!empty($configCosto['usa_meta'])) {
                continue;
            }

            $rawVal = is_object($request) ? ($request->$input ?? 0) : ($request[$input] ?? 0);
            $monto = $this->limpiarMonto($rawVal);

            if ($monto > 0) {
                ViajesCostos::updateOrCreate(
                    [
                        'viaje_id' => $viaje->id,
                        'concepto' => $configCosto['concepto'],
                    ],
                    [
                        'monto' => $monto,
                        'tipo_operacion' => $configCosto['tipo_operacion'],
                    ]
                );
            } else {
                // Eliminación por instancia Eloquent para disparar AuditObserver::deleted()
                ViajesCostos::where('viaje_id', $viaje->id)
                    ->where('concepto', $configCosto['concepto'])
                    ->get()
                    ->each->delete();
            }
        }
    }

    private function procesarSobrepeso($viaje, $request)
    {
        $rawPrecio = is_object($request)
            ? ($request->precio_sobre_peso ?? $request->precioSobrePeso ?? 0)
            : ($request['precio_sobre_peso'] ?? $request['precioSobrePeso'] ?? 0);
        $precio = $this->limpiarMonto($rawPrecio);

        // Calcular la diferencia exacta con los decimales reales de peso_contenedor
        $pesoExacto = 0;
        if ($viaje) {
            $viaje->loadMissing('cotizaciones');
            if ($viaje->cotizaciones && $viaje->cotizaciones->isNotEmpty()) {
                foreach ($viaje->cotizaciones as $c) {
                    $pCont = floatval($c->peso_contenedor ?? 0);
                    $pReg = floatval($c->peso_reglamentario ?: 22);
                    if ($pCont > $pReg) {
                        $pesoExacto += ($pCont - $pReg);
                    }
                }
            }
        }

        $rawSobrepeso = is_object($request)
            ? ($request->sobrePeso ?? $request->sobrepeso ?? 0)
            : ($request['sobrePeso'] ?? $request['sobrepeso'] ?? 0);
        $peso = $pesoExacto > 0 ? $pesoExacto : $this->limpiarMonto($rawSobrepeso);
        $monto = round($precio * $peso, 2);

        if ($monto > 0) {
            ViajesCostos::updateOrCreate(
                [
                    'viaje_id' => $viaje->id,
                    'concepto' => 'sobrepeso',
                ],
                [
                    'monto' => $monto,
                    'tipo_operacion' => 'cargo',
                    'meta' => [
                        'precio_sobre_peso' => $precio,
                        'peso' => $peso,
                        'precio_tonelada' => $monto,
                    ],
                ]
            );
        } else {
            // Eliminación por instancia Eloquent para disparar AuditObserver::deleted()
            ViajesCostos::where('viaje_id', $viaje->id)
                ->where('concepto', 'sobrepeso')
                ->get()
                ->each->delete();
        }
    }
}
