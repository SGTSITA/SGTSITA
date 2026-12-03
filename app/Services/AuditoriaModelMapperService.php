<?php

namespace App\Services;

class AuditoriaModelMapperService
{
    /**
     * Catálogo estructurado de módulos funcionales y modelos de BD asociados en SGTSITA.
     * Excluye modelos externos de Scb.
     */
    protected array $catalogoModulos = [
        'planeacion' => [
            'etiqueta' => 'Planeación de Viajes (Asignaciones)',
            'categoria' => 'Operación y Tráfico',
            'modelos_bd' => ['Asignaciones'],
            'activo' => true
        ],
        'cotizaciones' => [
            'etiqueta' => 'Cotizaciones y Viajes (Cotizaciones)',
            'categoria' => 'Operación y Tráfico',
            'modelos_bd' => ['Cotizaciones'],
            'activo' => true
        ],
        'documentos' => [
            'etiqueta' => 'Documentación de Viajes (DocumCotizacion)',
            'categoria' => 'Operación y Tráfico',
            'modelos_bd' => ['DocumCotizacion', 'DocumCotizacionAcceso'],
            'activo' => true
        ],
        'costos' => [
            'etiqueta' => 'Costos de Viajes (ViajesCostos)',
            'categoria' => 'Operación y Tráfico',
            'modelos_bd' => ['ViajesCostos'],
            'activo' => true
        ],
        'bancos_v2' => [
            'etiqueta' => 'Bancos V2 (Movimientos Bancarios)',
            'categoria' => 'Finanzas y Tesorería',
            'modelos_bd' => ['CatBancoCuentasMovimientos'],
            'activo' => true
        ],
        'cxc_cxp' => [
            'etiqueta' => 'Cobros y Pagos de Viajes (CXC / CXP)',
            'categoria' => 'Finanzas y Tesorería',
            'modelos_bd' => ['CobroPago', 'CobroPagoCotizacion'],
            'activo' => true
        ],
        'gastos' => [
            'etiqueta' => 'Gastos Unificados (Gasto, Imputación, Pago)',
            'categoria' => 'Finanzas y Tesorería',
            'modelos_bd' => ['Gasto', 'GastoImputacion', 'GastoPago', 'GastoPartida'],
            'activo' => true
        ],
        'liquidaciones' => [
            'etiqueta' => 'Liquidaciones y Ajustes (Operadores)',
            'categoria' => 'Finanzas y Tesorería',
            'modelos_bd' => ['Liquidaciones', 'LiquidacionAjuste', 'LiquidacionAjusteDetalle'],
            'activo' => true
        ],
        'catalogos' => [
            'etiqueta' => 'Catálogos Base (Clientes, Proveedores, Operadores, Equipos)',
            'categoria' => 'Catálogos Base',
            'modelos_bd' => ['Client', 'ClientEmpresa', 'Subclientes', 'Proveedor', 'Operador', 'OperadorUsuario', 'Equipo', 'User'],
            'activo' => true
        ],
        'historicos' => [
            'etiqueta' => 'Históricos / Descontinuados (Bancos V1, Gastos V1, Planeación V1)',
            'categoria' => 'Histórico',
            'modelos_bd' => ['Bancos', 'BancoDinero', 'BancoDineroOpe', 'GastosOperadores', 'GastosGenerales', 'GastosExtras', 'Planeacion'],
            'activo' => false
        ]
    ];

    /**
     * Diccionario específico de etiquetas amigables por modelo exacto.
     */
    protected array $etiquetasEspecificas = [
        'Asignaciones' => 'Planeación de Viaje (Asignaciones)',
        'Cotizaciones' => 'Cotizaciones y Viajes (Cotizaciones)',
        'DocumCotizacion' => 'Documentos de Viaje (DocumCotizacion)',
        'DocumCotizacionAcceso' => 'Acceso a Documentos de Viaje (DocumCotizacionAcceso)',
        'ViajesCostos' => 'Costos de Viajes (ViajesCostos)',
        'CatBancoCuentasMovimientos' => 'Movimiento Bancario (V2) (CatBancoCuentasMovimientos)',
        'CobroPago' => 'Cobro / Pago (CXC / CXP) (CobroPago)',
        'CobroPagoCotizacion' => 'Cobro / Pago (CXC / CXP) (CobroPagoCotizacion)',
        'Gasto' => 'Gasto Unificado (Gasto)',
        'GastoImputacion' => 'Gasto Imputación (GastoImputacion)',
        'GastoPago' => 'Gasto Pago (GastoPago)',
        'GastoPartida' => 'Gasto Partida (GastoPartida)',
        'Liquidaciones' => 'Liquidación (Liquidaciones)',
        'LiquidacionAjuste' => 'Ajuste Liquidación (LiquidacionAjuste)',
        'LiquidacionAjusteDetalle' => 'Detalle Ajuste Liquidación (LiquidacionAjusteDetalle)',
        'Client' => 'Cliente (Client)',
        'ClientEmpresa' => 'Cliente Empresa (ClientEmpresa)',
        'Subclientes' => 'Subcliente (Subclientes)',
        'Proveedor' => 'Proveedor (Proveedor)',
        'Operador' => 'Operador (Operador)',
        'OperadorUsuario' => 'Vínculo Operador App Móvil (OperadorUsuario)',
        'Equipo' => 'Equipo / Unidad (Equipo)',
        'User' => 'Usuario del Sistema (User)',
        'Bancos' => 'Bancos Legacy (Bancos)',
        'BancoDinero' => 'Dinero Banco Legacy (BancoDinero)',
        'BancoDineroOpe' => 'Dinero Operador Legacy (BancoDineroOpe)',
        'GastosOperadores' => 'Gasto Operador Legacy (GastosOperadores)',
        'GastosGenerales' => 'Gasto General Legacy (GastosGenerales)',
        'GastosExtras' => 'Gasto Extra Legacy (GastosExtras)',
        'Planeacion' => 'Planeación Legacy (Planeacion)',
    ];

    /**
     * Retorna los módulos agrupados por categoría funcional para renderizar <optgroup> en Blade.
     */
    public function getModulosAgrupados(): array
    {
        $agrupados = [];

        foreach ($this->catalogoModulos as $clave => $info) {
            $categoria = $info['categoria'];
            if (!isset($agrupados[$categoria])) {
                $agrupados[$categoria] = [];
            }
            $agrupados[$categoria][$clave] = $info['etiqueta'];
        }

        return $agrupados;
    }

    /**
     * Resuelve los modelos técnicos de BD según una clave o lista de claves de módulo seleccionadas.
     * Soporta tanto string individual como array múltiple (select2 múltiple).
     *
     * @param string|array|null $claves
     * @return array
     */
    public function getModelosPorClaves(string|array|null $claves): array
    {
        if (empty($claves)) {
            return [];
        }

        if (is_string($claves)) {
            $claves = array_filter(array_map('trim', explode(',', $claves)));
        }

        $modelosEncontrados = [];

        foreach ($claves as $clave) {
            if (isset($this->catalogoModulos[$clave])) {
                foreach ($this->catalogoModulos[$clave]['modelos_bd'] as $m) {
                    $modelosEncontrados[] = $m;
                    $modelosEncontrados[] = 'App\\Models\\' . $m;
                }
            } else {
                // Si pasaron directamente el nombre técnico del modelo
                $modelosEncontrados[] = $clave;
                $modelosEncontrados[] = 'App\\Models\\' . $clave;
            }
        }

        return array_values(array_unique($modelosEncontrados));
    }

    /**
     * Alias de compatibilidad hacia getModelosPorClaves.
     */
    public function getModelosPorClave(?string $clave): array
    {
        return $this->getModelosPorClaves($clave);
    }

    /**
     * Traduce el nombre técnico de un modelo (ej. 'Asignaciones') a su etiqueta funcional enriquecida.
     */
    public function getEtiquetaAmigable(?string $modelName): string
    {
        if (empty($modelName)) {
            return '—';
        }

        $baseName = class_basename($modelName);

        if (isset($this->etiquetasEspecificas[$baseName])) {
            return $this->etiquetasEspecificas[$baseName];
        }

        foreach ($this->catalogoModulos as $info) {
            if (in_array($baseName, $info['modelos_bd'], true)) {
                return $info['etiqueta'];
            }
        }

        return $baseName;
    }
}
