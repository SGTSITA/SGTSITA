<?php

namespace App\Services;

use App\Models\Poliza;
use App\Models\PolizaMovimiento;
use App\Models\CatCuentaContable;
use App\Models\GuiaContabilizadora;
use App\Models\Bancos;
use App\Services\CuentaContableResolverService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class PolizaService
{
    protected CuentaContableResolverService $cuentaResolver;
    protected array $cacheEquipoUnico = [];

    public function __construct(?CuentaContableResolverService $cuentaResolver = null)
    {
        $this->cuentaResolver = $cuentaResolver ?: app(CuentaContableResolverService::class);
    }

    /**
     * Limpia la caché en memoria de equipo único por empresa (útil en tests y procesos batch).
     */
    public function limpiarCacheEquipoUnico(): void
    {
        $this->cacheEquipoUnico = [];
    }

    /**
     * Retorna el ID del tractocamión único activo cuando la empresa es propia (empresa_propia = 1),
     * no está marcada como global multi-unidad (requiere_unidad_gasto = 0) y posee exactamente 1 tracto activo.
     * En empresas con 2+ tractos (ej. Oliva en producción, SITA) o no propias, retorna null.
     */
    public function resolverEquipoUnicoEmpresaPropia(int $idEmpresa): ?int
    {
        if (array_key_exists($idEmpresa, $this->cacheEquipoUnico)) {
            return $this->cacheEquipoUnico[$idEmpresa];
        }

        $empresa = DB::table('empresas')
            ->where('id', $idEmpresa)
            ->select('empresa_propia', 'requiere_unidad_gasto')
            ->first();

        if (!$empresa || (int) ($empresa->empresa_propia ?? 0) !== 1 || (int) ($empresa->requiere_unidad_gasto ?? 0) === 1) {
            return $this->cacheEquipoUnico[$idEmpresa] = null;
        }

        $tractos = DB::table('equipos')
            ->where('id_empresa', $idEmpresa)
            ->where('tipo', 'Tractos / Camiones')
            ->where('activo', 1)
            ->pluck('id');

        return $this->cacheEquipoUnico[$idEmpresa] = ($tractos->count() === 1) ? (int) $tractos->first() : null;
    }

    /**
     * Resuelve el id_equipo efectivo: usa el explícito si viene informado, o el tracto único de la empresa propia.
     */
    public function resolverEquipoPorDefecto(?int $idEquipoExplicito, int $idEmpresa): ?int
    {
        if ($idEquipoExplicito && $idEquipoExplicito > 0) {
            return $idEquipoExplicito;
        }

        return $this->resolverEquipoUnicoEmpresaPropia($idEmpresa);
    }
    /**
     * Crea una póliza contable con validación estricta de partida doble y cuentas afectables.
     *
     * @param array $data
     * @return Poliza
     * @throws InvalidArgumentException
     */
    public function crearPoliza(array $data): Poliza
    {
        return DB::transaction(function () use ($data) {
            $idEmpresa = $data['id_empresa'] ?? auth()->user()?->id_empresa;
            if (!$idEmpresa) {
                throw new InvalidArgumentException('El ID de la empresa es requerido para emitir una póliza.');
            }

            $tipo = $data['tipo'] ?? 'diario';
            $esApertura = !empty($data['es_apertura']) || $tipo === 'apertura';
            if ($tipo === 'apertura') {
                $tipo = 'diario';
            }

            if (!in_array($tipo, ['ingreso', 'egreso', 'diario'])) {
                throw new InvalidArgumentException("Tipo de póliza inválido: {$tipo}");
            }

            $fecha = !empty($data['fecha']) ? Carbon::parse($data['fecha'])->format('Y-m-d') : now()->format('Y-m-d');
            $concepto = trim($data['concepto'] ?? '');
            if (empty($concepto)) {
                throw new InvalidArgumentException('El concepto de la póliza es requerido.');
            }

            $movimientos = $data['movimientos'] ?? [];
            if (!is_array($movimientos) || count($movimientos) < 2) {
                throw new InvalidArgumentException('Una póliza requiere al menos 2 asientos (cargos y abonos por partida doble).');
            }

            // 1. Validar cuentas afectables y calcular totales
            $totalDebe = 0.00;
            $totalHaber = 0.00;
            $cuentasIds = array_unique(array_filter(array_column($movimientos, 'cuenta_contable_id')));

            $cuentas = CatCuentaContable::whereIn('id', $cuentasIds)
                ->get()
                ->keyBy('id');

            foreach ($movimientos as $index => $mov) {
                $cuentaId = $mov['cuenta_contable_id'] ?? null;
                if (!$cuentaId || !isset($cuentas[$cuentaId])) {
                    throw new InvalidArgumentException("La cuenta contable en el asiento #" . ($index + 1) . " no existe.");
                }

                $cuenta = $cuentas[$cuentaId];
                if (!$cuenta->es_afectable) {
                    throw new InvalidArgumentException("La cuenta {$cuenta->codigo} - {$cuenta->nombre} es de título/mayor acumulativa y NO permite movimientos directos (debe ser afectable).");
                }

                $debe = round((float) ($mov['debe'] ?? 0.00), 2);
                $haber = round((float) ($mov['haber'] ?? 0.00), 2);

                if ($debe < 0 || $haber < 0) {
                    throw new InvalidArgumentException("Los montos de debe y haber deben ser positivos o cero en el asiento #" . ($index + 1));
                }

                if ($debe == 0 && $haber == 0) {
                    throw new InvalidArgumentException("El asiento #" . ($index + 1) . " debe tener un monto en el Debe o en el Haber.");
                }

                $totalDebe += $debe;
                $totalHaber += $haber;
            }

            // 2. Validar Partida Doble estricta
            $totalDebe = round($totalDebe, 2);
            $totalHaber = round($totalHaber, 2);
            if (round(abs($totalDebe - $totalHaber), 2) !== 0.00) {
                throw new InvalidArgumentException("Póliza descuadrada: El total del Debe (\${$totalDebe}) no coincide con el total del Haber (\${$totalHaber}).");
            }

            // 3. Generar número consecutivo mensual
            $numeroFolio = $data['numero'] ?? $this->generarNumeroFolio($idEmpresa, $tipo, $fecha, $esApertura);

            // 4. Crear cabecera de póliza
            $idEquipoPoliza = $this->resolverEquipoPorDefecto(
                !empty($data['id_equipo']) ? (int) $data['id_equipo'] : null,
                (int) $idEmpresa
            );

            $poliza = Poliza::create([
                'id_empresa'   => $idEmpresa,
                'id_equipo'    => $idEquipoPoliza,
                'tipo'         => $tipo,
                'es_apertura'  => $esApertura,
                'numero'       => $numeroFolio,
                'fecha'        => $fecha,
                'concepto'     => $concepto,
                'origen_tipo'  => $data['origen_tipo'] ?? null,
                'origen_id'    => $data['origen_id'] ?? null,
                'estatus'      => $data['estatus'] ?? 'aplicada',
                'total_debe'   => $totalDebe,
                'total_haber'  => $totalHaber,
                'creado_por'   => $data['creado_por'] ?? auth()->id(),
            ]);

            // 5. Crear asientos
            foreach ($movimientos as $index => $mov) {
                PolizaMovimiento::create([
                    'poliza_id'          => $poliza->id,
                    'cuenta_contable_id' => $mov['cuenta_contable_id'],
                    'id_equipo'          => !empty($mov['id_equipo']) ? (int) $mov['id_equipo'] : $idEquipoPoliza,
                    'linea'              => $index + 1,
                    'referencia'         => $mov['referencia'] ?? null,
                    'concepto_detalle'   => $mov['concepto_detalle'] ?? null,
                    'debe'               => round((float) ($mov['debe'] ?? 0.00), 2),
                    'haber'              => round((float) ($mov['haber'] ?? 0.00), 2),
                ]);
            }

            return $poliza->load('movimientos.cuentaContable');
        });
    }

    /**
     * Resuelve los asientos de una póliza consultando la Guía Contabilizadora (Matriz de Conversión).
     *
     * @param string $evento
     * @param string|null $subtipo
     * @param int $idEmpresa
     * @param array $contexto
     * @return array
     */
    public function resolverAsientoPorEvento(string $evento, ?string $subtipo, int $idEmpresa, array $contexto = []): array
    {
        $reglaQuery = GuiaContabilizadora::paraEvento($evento, $idEmpresa);
        if ($subtipo) {
            $reglaQuery->where(function ($q) use ($subtipo) {
                $q->where('subtipo', $subtipo)->orWhereNull('subtipo');
            });
        }
        $regla = $reglaQuery->first();

        if (!$regla) {
            throw new InvalidArgumentException("No se encontró una regla en la Guía Contabilizadora para el evento '{$evento}'.");
        }

        $monto = round((float) ($contexto['monto'] ?? 0.00), 2);
        if ($monto <= 0) {
            throw new InvalidArgumentException("El monto de la transacción debe ser mayor a 0 para generar la póliza.");
        }

        if ($regla->regla_dinamica === 'sueldo_operador_devengado') {
            $cuentaGasto = $this->cuentaResolver->resolverIdPorRol(CuentaContableResolverService::ROL_GASTOS_SUELDOS_OPERADORES, $idEmpresa);
            $cuentaPasivo = $this->cuentaResolver->resolverIdPorRol(CuentaContableResolverService::ROL_SUELDOS_POR_PAGAR, $idEmpresa);
            $concepto = $contexto['concepto'] ?? $regla->descripcion_asiento;
            $referencia = $contexto['referencia'] ?? null;

            return [
                'id_empresa' => $idEmpresa,
                'id_equipo' => $contexto['id_equipo'] ?? null,
                'tipo' => 'diario',
                'fecha' => $contexto['fecha'] ?? now()->format('Y-m-d'),
                'concepto' => $concepto,
                'origen_tipo' => $contexto['origen_tipo'] ?? null,
                'origen_id' => $contexto['origen_id'] ?? null,
                'movimientos' => [
                    ['cuenta_contable_id' => $cuentaGasto, 'id_equipo' => $contexto['id_equipo'] ?? null, 'debe' => $monto, 'haber' => 0, 'referencia' => $referencia, 'concepto_detalle' => $concepto],
                    ['cuenta_contable_id' => $cuentaPasivo, 'id_equipo' => $contexto['id_equipo'] ?? null, 'debe' => 0, 'haber' => $monto, 'referencia' => $referencia, 'concepto_detalle' => 'Sueldo de operador por pagar'],
                ],
            ];
        }

        if ($regla->regla_dinamica === 'gasto_operador_comprobado') {
            $cuentaGasto = $this->cuentaResolver->resolverIdPorRol(CuentaContableResolverService::ROL_GASTOS_VIATICOS_OPERADORES, $idEmpresa);
            $cuentaAnticipo = $this->cuentaResolver->resolverIdPorRol(CuentaContableResolverService::ROL_DEUDORES_DIVERSOS, $idEmpresa);
            $concepto = $contexto['concepto'] ?? $regla->descripcion_asiento;

            return [
                'id_empresa' => $idEmpresa,
                'id_equipo' => $contexto['id_equipo'] ?? null,
                'tipo' => 'diario',
                'fecha' => $contexto['fecha'] ?? now()->format('Y-m-d'),
                'concepto' => $concepto,
                'origen_tipo' => $contexto['origen_tipo'] ?? null,
                'origen_id' => $contexto['origen_id'] ?? null,
                'movimientos' => [
                    ['cuenta_contable_id' => $cuentaGasto, 'id_equipo' => $contexto['id_equipo'] ?? null, 'debe' => $monto, 'haber' => 0, 'referencia' => $contexto['referencia'] ?? null, 'concepto_detalle' => $concepto],
                    ['cuenta_contable_id' => $cuentaAnticipo, 'id_equipo' => $contexto['id_equipo'] ?? null, 'debe' => 0, 'haber' => $monto, 'referencia' => 'APLICACION_ANTICIPO', 'concepto_detalle' => 'Aplicación de anticipo de viaje comprobado'],
                ],
            ];
        }

        if ($regla->regla_dinamica === 'gasto_operador_excedente') {
            $cuentaGasto = $this->cuentaResolver->resolverIdPorRol(CuentaContableResolverService::ROL_GASTOS_VIATICOS_OPERADORES, $idEmpresa);
            $cuentaCxp = $this->cuentaResolver->resolverCuentaPorRol(CuentaContableResolverService::ROL_PROVEEDORES_CXP, $idEmpresa);
            $concepto = $contexto['concepto'] ?? $regla->descripcion_asiento;

            return [
                'id_empresa' => $idEmpresa,
                'id_equipo' => $contexto['id_equipo'] ?? null,
                'tipo' => 'diario',
                'fecha' => $contexto['fecha'] ?? now()->format('Y-m-d'),
                'concepto' => $concepto,
                'origen_tipo' => $contexto['origen_tipo'] ?? null,
                'origen_id' => $contexto['origen_id'] ?? null,
                'movimientos' => [
                    ['cuenta_contable_id' => $cuentaGasto, 'id_equipo' => $contexto['id_equipo'] ?? null, 'debe' => $monto, 'haber' => 0, 'referencia' => $contexto['referencia'] ?? null, 'concepto_detalle' => $concepto],
                    ['cuenta_contable_id' => $cuentaCxp->id, 'id_equipo' => $contexto['id_equipo'] ?? null, 'debe' => 0, 'haber' => $monto, 'referencia' => 'CXP_OPERADOR', 'concepto_detalle' => 'Gasto excedente por pagar al operador'],
                ],
            ];
        }

        if ($regla->regla_dinamica === 'anticipo_operador') {
            $cuentaAnticipo = $this->cuentaResolver->resolverIdPorRol(CuentaContableResolverService::ROL_DEUDORES_DIVERSOS, $idEmpresa);
            $cuentaBanco = $this->resolverCuentaBanco($contexto['cuenta_bancaria_id'] ?? null, $idEmpresa);
            $concepto = $contexto['concepto'] ?? $regla->descripcion_asiento;

            return [
                'id_empresa' => $idEmpresa,
                'tipo' => 'egreso',
                'fecha' => $contexto['fecha'] ?? now()->format('Y-m-d'),
                'concepto' => $concepto,
                'origen_tipo' => $contexto['origen_tipo'] ?? null,
                'origen_id' => $contexto['origen_id'] ?? null,
                'movimientos' => [
                    ['cuenta_contable_id' => $cuentaAnticipo, 'debe' => $monto, 'haber' => 0, 'referencia' => $contexto['referencia'] ?? 'ANTICIPO_VIAJE', 'concepto_detalle' => 'Anticipo de viaje por comprobar'],
                    ['cuenta_contable_id' => $cuentaBanco, 'debe' => 0, 'haber' => $monto, 'referencia' => $contexto['referencia'] ?? null, 'concepto_detalle' => $concepto],
                ],
            ];
        }

        if ($regla->regla_dinamica === 'liquidacion_operador') {
            $montoBanco = round((float) ($contexto['monto_banco'] ?? 0), 2);
            $montoSueldo = round((float) ($contexto['monto_sueldo'] ?? 0), 2);
            $montoExcedentes = round((float) ($contexto['monto_excedentes'] ?? 0), 2);
            $anticipoAplicado = round((float) ($contexto['anticipo_aplicado'] ?? 0), 2);
            $deducciones = round((float) ($contexto['deducciones'] ?? 0), 2);
            $cuentaSueldo = $this->cuentaResolver->resolverIdPorRol(CuentaContableResolverService::ROL_SUELDOS_POR_PAGAR, $idEmpresa);
            $cuentaBanco = $this->resolverCuentaBanco($contexto['cuenta_bancaria_id'] ?? null, $idEmpresa);
            $lineas = [];
            if ($montoSueldo > 0) {
                $lineas[] = ['cuenta_contable_id' => $cuentaSueldo, 'debe' => $montoSueldo, 'haber' => 0, 'referencia' => 'PAGO_SUELDO_OPERADOR', 'concepto_detalle' => 'Liquidación del sueldo bruto de operador'];
            }
            if ($montoExcedentes > 0) {
                $cuentaCxp = $this->cuentaResolver->resolverCuentaPorRol(CuentaContableResolverService::ROL_PROVEEDORES_CXP, $idEmpresa);
                $lineas[] = ['cuenta_contable_id' => $cuentaCxp->id, 'debe' => $montoExcedentes, 'haber' => 0, 'referencia' => 'PAGO_GASTO_VIAJE_EXCEDENTE', 'concepto_detalle' => 'Liquidación de gastos de viaje excedentes'];
            }
            if ($anticipoAplicado > 0) {
                $cuentaAnticipo = $this->cuentaResolver->resolverIdPorRol(CuentaContableResolverService::ROL_DEUDORES_DIVERSOS, $idEmpresa);
                $lineas[] = ['cuenta_contable_id' => $cuentaAnticipo, 'debe' => 0, 'haber' => $anticipoAplicado, 'referencia' => 'ANTICIPO_NO_COMPROBADO', 'concepto_detalle' => 'Aplicación del anticipo no comprobado contra sueldo'];
            }
            if ($deducciones > 0) {
                $cuentaPrestamo = $this->cuentaResolver->resolverIdPorRol(CuentaContableResolverService::ROL_PRESTAMOS_OPERADORES, $idEmpresa);
                $lineas[] = ['cuenta_contable_id' => $cuentaPrestamo, 'debe' => 0, 'haber' => $deducciones, 'referencia' => 'DESCUENTO_PRESTAMOS_OPERADOR', 'concepto_detalle' => 'Amortización de préstamos/adelantos del operador'];
            }
            $lineas[] = ['cuenta_contable_id' => $cuentaBanco, 'debe' => 0, 'haber' => $montoBanco, 'referencia' => 'SALIDA_BANCO', 'concepto_detalle' => $contexto['concepto'] ?? 'Pago de liquidación de operador'];

            return [
                'id_empresa' => $idEmpresa,
                'tipo' => 'egreso',
                'fecha' => $contexto['fecha'] ?? now()->format('Y-m-d'),
                'concepto' => $contexto['concepto'] ?? $regla->descripcion_asiento,
                'origen_tipo' => $contexto['origen_tipo'] ?? null,
                'origen_id' => $contexto['origen_id'] ?? null,
                'movimientos' => $lineas,
            ];
        }

        // Resolver cuenta de cargo
        $cuentaCargoId = $regla->cuenta_cargo_id;
        // Resolver cuenta de abono
        $cuentaAbonoId = $regla->cuenta_abono_id;

        // Reglas dinámicas (ej. cuenta asignada a un banco específico)
        if ($regla->regla_dinamica === 'liquidacion_con_anticipo_y_banco') {
            $montoTotal = round((float) ($contexto['monto_total_utilidad'] ?? $monto), 2);
            $montoAnticipo = round((float) ($contexto['monto_anticipo_amortizado'] ?? 0.00), 2);
            $montoBanco = round((float) ($contexto['monto_pago_banco'] ?? max(0, $montoTotal - $montoAnticipo)), 2);

            $cuentaPasivoSocios = $regla->cuenta_cargo_id ?: $this->cuentaResolver->resolverIdPorRol(CuentaContableResolverService::ROL_PASIVO_SOCIOS, $idEmpresa);
            $cuentaAnticipo = $regla->cuenta_abono_id ?: $this->cuentaResolver->resolverIdPorRol(CuentaContableResolverService::ROL_ANTICIPOS_SOCIOS, $idEmpresa);
            $cuentaBanco = $this->resolverCuentaBanco($contexto['cuenta_bancaria_id'] ?? null, $idEmpresa);

            if (!$cuentaPasivoSocios || !$cuentaAnticipo || !$cuentaBanco) {
                throw new InvalidArgumentException("No se pudieron resolver las cuentas contables para liquidación y amortización de anticipos.");
            }

            $concepto = $contexto['concepto'] ?? ($regla->descripcion_asiento ?: "Liquidación de socio con anticipos");
            $movimientos = [
                [
                    'cuenta_contable_id' => $cuentaPasivoSocios,
                    'referencia'         => $contexto['referencia'] ?? null,
                    'concepto_detalle'   => $concepto,
                    'debe'               => $montoTotal,
                    'haber'              => 0.00,
                    'id_equipo'          => $contexto['id_equipo'] ?? null,
                ]
            ];

            if ($montoAnticipo > 0) {
                $movimientos[] = [
                    'cuenta_contable_id' => $cuentaAnticipo,
                    'referencia'         => 'AMORTIZACION',
                    'concepto_detalle'   => 'Compensación de anticipo a socio',
                    'debe'               => 0.00,
                    'haber'              => $montoAnticipo,
                    'id_equipo'          => $contexto['id_equipo'] ?? null,
                ];
            }

            if ($montoBanco > 0) {
                $movimientos[] = [
                    'cuenta_contable_id' => $cuentaBanco,
                    'referencia'         => $contexto['referencia'] ?? null,
                    'concepto_detalle'   => 'Pago bancario remanente liquidación socio',
                    'debe'               => 0.00,
                    'haber'              => $montoBanco,
                    'id_equipo'          => $contexto['id_equipo'] ?? null,
                ];
            }

            return [
                'id_empresa'   => $idEmpresa,
                'id_equipo'    => $contexto['id_equipo'] ?? null,
                'tipo'         => 'egreso',
                'fecha'        => $contexto['fecha'] ?? now()->format('Y-m-d'),
                'concepto'     => $concepto,
                'origen_tipo'  => $contexto['origen_tipo'] ?? null,
                'origen_id'    => $contexto['origen_id'] ?? null,
                'movimientos'  => $movimientos,
            ];
        } elseif ($regla->regla_dinamica === 'cuenta_banco') {
            $cuentaBanco = $this->resolverCuentaBanco($contexto['cuenta_bancaria_id'] ?? null, $idEmpresa);
            if ($regla->tipo_poliza === 'ingreso') {
                $cuentaCargoId = $cuentaCargoId ?: $cuentaBanco;
            } elseif ($regla->tipo_poliza === 'egreso') {
                $cuentaAbonoId = $cuentaAbonoId ?: $cuentaBanco;
            }
        } elseif ($regla->regla_dinamica === 'cuenta_categoria_gasto_y_banco') {
            $cuentaCargoId = $this->resolverCuentaGasto($contexto['categoria_gasto_id'] ?? null, $idEmpresa, $contexto['concepto'] ?? null);
            $cuentaAbonoId = $this->resolverCuentaBanco($contexto['cuenta_bancaria_id'] ?? null, $idEmpresa);
        }

        if ($evento === 'PROVISION_VIAJE') {
            $clienteId = $contexto['id_cliente'] ?? ($contexto['cliente_id'] ?? null);
            $cuentaCargoId = $this->cuentaResolver->resolverCuentaCliente($clienteId, $idEmpresa)->id;
        }

        if (!$cuentaCargoId || !$cuentaAbonoId) {
            throw new InvalidArgumentException("No fue posible resolver las cuentas de cargo y abono para el evento '{$evento}'.");
        }

        $concepto = $contexto['concepto'] ?? ($regla->descripcion_asiento ?: "Póliza automática: {$evento}");

        return [
            'id_empresa'   => $idEmpresa,
            'id_equipo'    => $contexto['id_equipo'] ?? null,
            'tipo'         => $regla->tipo_poliza,
            'fecha'        => $contexto['fecha'] ?? now()->format('Y-m-d'),
            'concepto'     => $concepto,
            'origen_tipo'  => $contexto['origen_tipo'] ?? null,
            'origen_id'    => $contexto['origen_id'] ?? null,
            'movimientos'  => [
                [
                    'cuenta_contable_id' => $cuentaCargoId,
                    'referencia'         => $contexto['referencia'] ?? null,
                    'concepto_detalle'   => $concepto,
                    'debe'               => $monto,
                    'haber'              => 0.00,
                    'id_equipo'          => $contexto['id_equipo'] ?? null,
                ],
                [
                    'cuenta_contable_id' => $cuentaAbonoId,
                    'referencia'         => $contexto['referencia'] ?? null,
                    'concepto_detalle'   => $concepto,
                    'debe'               => 0.00,
                    'haber'              => $monto,
                    'id_equipo'          => $contexto['id_equipo'] ?? null,
                ],
            ],
        ];
    }

    /**
     * Resuelve la subcuenta analítica de un banco por su ID o asigna una default de bancos.
     */
    public function resolverCuentaBanco(?int $bancoId, int $idEmpresa): int
    {
        return $this->cuentaResolver->resolverCuentaBanco($bancoId, $idEmpresa);
    }

    /**
     * Resuelve la subcuenta analítica de gasto operativo.
     */
    public function resolverCuentaGasto(?int $categoriaGastoId, int $idEmpresa, ?string $concepto = null): int
    {
        return $this->cuentaResolver->resolverCuentaGasto($categoriaGastoId, $idEmpresa, $concepto);
    }

    /**
     * Genera el siguiente folio consecutivo mensual para una póliza.
     */
    public function generarNumeroFolio(int $idEmpresa, string $tipo, string $fecha, bool $esApertura = false): string
    {
        $dt = Carbon::parse($fecha);
        $periodo = $dt->format('Ym');
        $prefijo = $esApertura ? 'APE' : match ($tipo) {
            'ingreso' => 'ING',
            'egreso'  => 'EGR',
            default   => 'DIA',
        };

        $query = Poliza::where('id_empresa', $idEmpresa)
            ->whereYear('fecha', $dt->year);

        if ($esApertura) {
            $query->where('es_apertura', true);
        } else {
            $query->where('tipo', $tipo)
                  ->where('es_apertura', false)
                  ->whereMonth('fecha', $dt->month);
        }

        $ultimoNumero = $query->orderBy('id', 'desc')->value('numero');

        $consecutivo = 1;
        if ($ultimoNumero && preg_match('/-(\d+)$/', $ultimoNumero, $matches)) {
            $consecutivo = ((int) $matches[1]) + 1;
        }

        return sprintf('%s-%s-%04d', $prefijo, $periodo, $consecutivo);
    }

    /**
     * Guarda o actualiza la Póliza Inicial / Saldos Iniciales de una empresa a una fecha de corte.
     *
     * @param array $data ['id_empresa', 'fecha', 'concepto', 'movimientos' => [...]]
     * @return Poliza
     * @throws InvalidArgumentException
     */
    public function guardarPolizaApertura(array $data): Poliza
    {
        return DB::transaction(function () use ($data) {
            $idEmpresa = $data['id_empresa'] ?? auth()->user()?->id_empresa;
            if (!$idEmpresa) {
                throw new InvalidArgumentException('El ID de la empresa es requerido para la póliza de apertura.');
            }

            $fecha = !empty($data['fecha']) ? Carbon::parse($data['fecha'])->format('Y-m-d') : now()->format('Y-m-d');
            $anio = Carbon::parse($fecha)->year;
            $concepto = !empty($data['concepto']) ? trim($data['concepto']) : "Póliza de Apertura / Saldos Iniciales Ejercicio {$anio}";

            $polizaExistente = Poliza::where('id_empresa', $idEmpresa)
                ->where('es_apertura', true)
                ->whereYear('fecha', $anio)
                ->first();

            $data['id_empresa'] = $idEmpresa;
            $data['tipo'] = 'diario';
            $data['es_apertura'] = true;
            $data['fecha'] = $fecha;
            $data['concepto'] = $concepto;
            $data['origen_tipo'] = 'poliza_apertura';
            $data['origen_id'] = null;

            if ($polizaExistente) {
                $movimientos = $data['movimientos'] ?? [];
                if (!is_array($movimientos) || count($movimientos) < 2) {
                    throw new InvalidArgumentException('Una póliza requiere al menos 2 asientos (partida doble).');
                }

                $totalDebe = 0.00;
                $totalHaber = 0.00;
                $cuentasIds = array_unique(array_filter(array_column($movimientos, 'cuenta_contable_id')));
                $cuentas = CatCuentaContable::whereIn('id', $cuentasIds)->get()->keyBy('id');

                foreach ($movimientos as $index => $mov) {
                    $cuentaId = $mov['cuenta_contable_id'] ?? null;
                    if (!$cuentaId || !isset($cuentas[$cuentaId])) {
                        throw new InvalidArgumentException("La cuenta contable en el asiento #" . ($index + 1) . " no existe.");
                    }
                    $cuenta = $cuentas[$cuentaId];
                    if (!$cuenta->es_afectable) {
                        throw new InvalidArgumentException("La cuenta {$cuenta->codigo} - {$cuenta->nombre} debe ser afectable.");
                    }
                    $debe = round((float) ($mov['debe'] ?? 0.00), 2);
                    $haber = round((float) ($mov['haber'] ?? 0.00), 2);
                    $totalDebe += $debe;
                    $totalHaber += $haber;
                }

                $totalDebe = round($totalDebe, 2);
                $totalHaber = round($totalHaber, 2);
                if (round(abs($totalDebe - $totalHaber), 2) !== 0.00) {
                    throw new InvalidArgumentException("Póliza descuadrada: El total del Debe (\${$totalDebe}) no coincide con el total del Haber (\${$totalHaber}).");
                }

                $polizaExistente->movimientos()->delete();
                $polizaExistente->update([
                    'fecha' => $fecha,
                    'concepto' => $concepto,
                    'estatus' => 'aplicada',
                    'total_debe' => $totalDebe,
                    'total_haber' => $totalHaber,
                ]);

                foreach ($movimientos as $index => $mov) {
                    PolizaMovimiento::create([
                        'poliza_id' => $polizaExistente->id,
                        'cuenta_contable_id' => $mov['cuenta_contable_id'],
                        'id_equipo' => $mov['id_equipo'] ?? null,
                        'linea' => $index + 1,
                        'referencia' => $mov['referencia'] ?? 'SALDO_INICIAL',
                        'concepto_detalle' => $mov['concepto_detalle'] ?? $concepto,
                        'debe' => round((float) ($mov['debe'] ?? 0.00), 2),
                        'haber' => round((float) ($mov['haber'] ?? 0.00), 2),
                    ]);
                }

                return $polizaExistente->load('movimientos.cuentaContable');
            }

            return $this->crearPoliza($data);
        });
    }

    /**
     * Cancela una póliza contable.
     */
    public function cancelarPoliza(int $polizaId, ?string $motivo = null): Poliza
    {
        return DB::transaction(function () use ($polizaId, $motivo) {
            $poliza = Poliza::findOrFail($polizaId);
            $poliza->update([
                'estatus'  => 'cancelada',
                'concepto' => trim($poliza->concepto . ($motivo ? " (CANCELADA: {$motivo})" : " (CANCELADA)")),
            ]);
            return $poliza;
        });
    }

    public function contabilizarSueldoOperadorDevengado(\App\Models\Gasto $gasto): ?Poliza
    {
        return DB::transaction(function () use ($gasto) {
            $monto = round((float) $gasto->monto_total, 2);
            if ($monto <= 0 || $gasto->estatus === 'cancelado') {
                return null;
            }

            $origenTipo = 'sueldo_operador_devengado';
            $existente = Poliza::where('origen_tipo', $origenTipo)->where('origen_id', $gasto->id)->first();
            if ($existente && abs((float) $existente->total_debe - $monto) < 0.01) {
                return $existente;
            }
            $existente?->delete();

            $asiento = $this->resolverAsientoPorEvento('SUELDO_OPERADOR_DEVENGADO', null, (int) $gasto->id_empresa, [
                'monto' => $monto,
                'id_equipo' => $gasto->id_equipo,
                'fecha' => $gasto->fecha_gasto,
                'concepto' => 'Devengo de sueldo de operador: ' . $gasto->concepto,
                'referencia' => $gasto->folio ?: ('GASTO_' . $gasto->id),
                'origen_tipo' => $origenTipo,
                'origen_id' => $gasto->id,
            ]);

            return $this->crearPoliza($asiento);
        });
    }

    public function contabilizarGastoComprobadoOperador(\App\Models\Gasto $gasto): ?Poliza
    {
        return DB::transaction(function () use ($gasto) {
            $monto = round((float) $gasto->monto_total, 2);
            if ($monto <= 0 || $gasto->estatus === 'cancelado') {
                return null;
            }

            $origenTipo = 'gasto_comprobacion_operador';
            Poliza::where('origen_tipo', 'gasto_devengado')->where('origen_id', $gasto->id)->delete();
            $existente = Poliza::where('origen_tipo', $origenTipo)->where('origen_id', $gasto->id)->first();
            if ($existente && abs((float) $existente->total_debe - $monto) < 0.01) {
                return $existente;
            }
            $existente?->delete();

            $asiento = $this->resolverAsientoPorEvento('GASTO_COMPROBADO_OPERADOR', null, (int) $gasto->id_empresa, [
                'monto' => $monto,
                'id_equipo' => $gasto->id_equipo,
                'fecha' => $gasto->fecha_gasto,
                'concepto' => 'Gasto de viaje comprobado: ' . $gasto->concepto,
                'referencia' => $gasto->folio ?: ('COMPROBACION_' . $gasto->id),
                'origen_tipo' => $origenTipo,
                'origen_id' => $gasto->id,
            ]);

            return $this->crearPoliza($asiento);
        });
    }

    public function contabilizarGastoExcedenteOperador(\App\Models\Gasto $gasto): ?Poliza
    {
        return DB::transaction(function () use ($gasto) {
            $monto = round((float) $gasto->monto_total, 2);
            if ($monto <= 0 || $gasto->estatus === 'cancelado') {
                return null;
            }
            $origenTipo = 'gasto_comprobacion_excedente_operador';
            Poliza::where('origen_tipo', 'gasto_devengado')->where('origen_id', $gasto->id)->delete();
            $existente = Poliza::where('origen_tipo', $origenTipo)->where('origen_id', $gasto->id)->first();
            if ($existente && abs((float) $existente->total_debe - $monto) < 0.01) {
                return $existente;
            }
            $existente?->delete();
            $asiento = $this->resolverAsientoPorEvento('GASTO_EXCEDENTE_OPERADOR', null, (int) $gasto->id_empresa, [
                'monto' => $monto,
                'id_equipo' => $gasto->id_equipo,
                'fecha' => $gasto->fecha_gasto,
                'concepto' => 'Gasto excedente comprobado de operador: ' . $gasto->concepto,
                'referencia' => 'EXCEDENTE_' . $gasto->id,
                'origen_tipo' => $origenTipo,
                'origen_id' => $gasto->id,
            ]);
            return $this->crearPoliza($asiento);
        });
    }

    /**
     * Contabiliza un gasto devengado (Cargo a Cuenta de Gasto, Abono a Proveedores CXP).
     */
    public function contabilizarGastoDevengado(\App\Models\Gasto $gasto): ?Poliza
    {
        return DB::transaction(function () use ($gasto) {
            $monto = round((float) ($gasto->monto_total ?? 0), 2);
            if ($monto <= 0 || $gasto->estatus === 'cancelado') {
                return null;
            }

            // Eliminar previa si existía para evitar duplicidad
            $polizaPrevia = Poliza::where('origen_tipo', 'gasto_devengado')
                ->where('origen_id', $gasto->id)
                ->first();
            if ($polizaPrevia) {
                $polizaPrevia->delete();
            }

            $idEmpresa = $gasto->id_empresa ?? 1;
            $cuentaGastoId = $this->resolverCuentaGasto($gasto->categoria_gasto_id, $idEmpresa, $gasto->concepto);

            $cuentaProveedores = $this->cuentaResolver->resolverCuentaPorRol(CuentaContableResolverService::ROL_PROVEEDORES_CXP, $idEmpresa);

            if (!$cuentaProveedores) {
                return null;
            }

            $fecha = !empty($gasto->fecha_gasto)
                ? Carbon::parse($gasto->fecha_gasto)->format('Y-m-d')
                : now()->format('Y-m-d');

            return $this->crearPoliza([
                'id_empresa'   => $idEmpresa,
                'id_equipo'    => $gasto->id_equipo,
                'tipo'         => 'diario',
                'es_apertura'  => false,
                'fecha'        => $fecha,
                'concepto'     => 'Provisión Gasto #' . $gasto->id . ' - ' . ($gasto->concepto ?? 'Gasto Operativo'),
                'origen_tipo'  => 'gasto_devengado',
                'origen_id'    => $gasto->id,
                'movimientos'  => [
                    [
                        'cuenta_contable_id' => $cuentaGastoId,
                        'id_equipo'          => $gasto->id_equipo,
                        'debe'               => $monto,
                        'haber'              => 0.00,
                        'referencia'         => 'GASTO_' . $gasto->id,
                        'concepto_detalle'   => $gasto->concepto ?? 'Gasto Devengado',
                    ],
                    [
                        'cuenta_contable_id' => $cuentaProveedores->id,
                        'id_equipo'          => $gasto->id_equipo,
                        'debe'               => 0.00,
                        'haber'              => $monto,
                        'referencia'         => 'CXP_PROV',
                        'concepto_detalle'   => 'Pasivo Proveedores / Gasto #' . $gasto->id,
                    ],
                ],
            ]);
        });
    }

    /**
     * Contabiliza el pago de un gasto (Cargo a Proveedores CXP, Abono a Bancos).
     */
    public function contabilizarGastoPago(\App\Models\GastoPago $pago): ?Poliza
    {
        return DB::transaction(function () use ($pago) {
            $monto = round((float) ($pago->monto ?? 0), 2);
            if ($monto <= 0) {
                return null;
            }

            $pago->loadMissing('gasto');
            $idEmpresa = $pago->gasto?->id_empresa ?? 1;

            // Eliminar previa si existía
            $polizaPrevia = Poliza::where('origen_tipo', 'gasto_pago')
                ->where('origen_id', $pago->id)
                ->first();
            if ($polizaPrevia) {
                $polizaPrevia->delete();
            }

            $cuentaProveedores = $this->cuentaResolver->resolverCuentaPorRol(CuentaContableResolverService::ROL_PROVEEDORES_CXP, $idEmpresa);

            $cuentaBancoId = $this->resolverCuentaBanco($pago->cuenta_bancaria_id, $idEmpresa);

            if (!$cuentaProveedores) {
                return null;
            }

            $fecha = !empty($pago->fecha_pago)
                ? Carbon::parse($pago->fecha_pago)->format('Y-m-d')
                : now()->format('Y-m-d');

            return $this->crearPoliza([
                'id_empresa'   => $idEmpresa,
                'id_equipo'    => $pago->gasto?->id_equipo,
                'tipo'         => 'egreso',
                'es_apertura'  => false,
                'fecha'        => $fecha,
                'concepto'     => 'Pago de Gasto #' . ($pago->gasto_id ?? 'N/A') . ' - Ref: ' . ($pago->referencia ?? 'Pago Bancario'),
                'origen_tipo'  => 'gasto_pago',
                'origen_id'    => $pago->id,
                'movimientos'  => [
                    [
                        'cuenta_contable_id' => $cuentaProveedores->id,
                        'id_equipo'          => $pago->gasto?->id_equipo,
                        'debe'               => $monto,
                        'haber'              => 0.00,
                        'referencia'         => 'CANC_CXP',
                        'concepto_detalle'   => 'Cancelación Pasivo Proveedor Gasto #' . $pago->gasto_id,
                    ],
                    [
                        'cuenta_contable_id' => $cuentaBancoId,
                        'id_equipo'          => $pago->gasto?->id_equipo,
                        'debe'               => 0.00,
                        'haber'              => $monto,
                        'referencia'         => 'PAGO_BANCO',
                        'concepto_detalle'   => 'Salida de Bancos por Pago Gasto #' . $pago->gasto_id,
                    ],
                ],
            ]);
        });
    }

    /**
     * Contabiliza un cobro a cliente de CxC (Cargo a Bancos, Abono a Clientes CXC).
     */
    public function contabilizarCobroCxc(\App\Models\CobroPagoCotizacion $cpc): ?Poliza
    {
        return DB::transaction(function () use ($cpc) {
            $monto = round((float) ($cpc->monto ?? 0), 2);
            if ($monto <= 0) {
                return null;
            }

            $cpc->loadMissing(['cotizacion.cliente', 'cotizacion.DocCotizacion.Asignaciones', 'cobroPago']);
            $cotizacion = $cpc->cotizacion;
            $cobroPago = $cpc->cobroPago;

            $idEmpresa = $cotizacion?->id_empresa ?? 1;
            $idEquipoCobro = $cotizacion?->DocCotizacion?->Asignaciones?->id_camion ?: null;

            // Eliminar previa si existía
            $polizaPrevia = Poliza::where('origen_tipo', 'cobro_cxc')
                ->where('origen_id', $cpc->id)
                ->first();
            if ($polizaPrevia) {
                $polizaPrevia->delete();
            }

            $cuentaClientes = $this->cuentaResolver->resolverCuentaPorRol(CuentaContableResolverService::ROL_CLIENTES_CXC, $idEmpresa);

            $bancoId = $cobroPago?->bancoA_id ?: ($cobroPago?->bancoB_id ?: ($cobroPago?->id_banco ?? null));
            $cuentaBancoId = $this->resolverCuentaBanco($bancoId, $idEmpresa);

            if (!$cuentaClientes) {
                return null;
            }

            $rawFecha = $cobroPago?->fechaAplicacion1 
                ?: ($cobroPago?->fechaAplicacion2 
                ?: ($cobroPago?->fecha_pago 
                ?: ($cpc->created_at ?? now())));
            $fecha = Carbon::parse($rawFecha)->format('Y-m-d');

            return $this->crearPoliza([
                'id_empresa'   => $idEmpresa,
                'id_equipo'    => $idEquipoCobro,
                'tipo'         => 'ingreso',
                'es_apertura'  => false,
                'fecha'        => $fecha,
                'concepto'     => 'Cobro CXC Cotización #' . ($cotizacion?->id ?? 'N/A') . ' Cliente: ' . ($cotizacion?->cliente?->nombre ?? 'N/A'),
                'origen_tipo'  => 'cobro_cxc',
                'origen_id'    => $cpc->id,
                'movimientos'  => [
                    [
                        'cuenta_contable_id' => $cuentaBancoId,
                        'debe'               => $monto,
                        'haber'              => 0.00,
                        'referencia'         => 'DEP_BANCO',
                        'concepto_detalle'   => 'Ingreso en Bancos Cobro CXC Viaje #' . ($cotizacion?->id ?? ''),
                    ],
                    [
                        'cuenta_contable_id' => $cuentaClientes->id,
                        'debe'               => 0.00,
                        'haber'              => $monto,
                        'referencia'         => 'AMORT_CXC',
                        'concepto_detalle'   => 'Abono a CXC Cliente Viaje #' . ($cotizacion?->id ?? ''),
                    ],
                ],
            ]);
        });
    }

    /**
     * Contabiliza un préstamo u adelanto otorgado a un operador (Cargo a Préstamos Activo, Abono a Bancos).
     */
    public function contabilizarPrestamoOperador(\App\Models\Prestamo $prestamo): ?Poliza
    {
        return DB::transaction(function () use ($prestamo) {
            $monto = round((float) ($prestamo->cantidad ?? 0), 2);
            if ($monto <= 0) {
                return null;
            }

            $prestamo->loadMissing('operador');
            $idEmpresa = $prestamo->operador?->id_empresa ?: (auth()->user()?->id_empresa ?? 1);

            // Eliminar previa si existía
            $polizaPrevia = Poliza::where('origen_tipo', 'prestamo_operador')
                ->where('origen_id', $prestamo->id)
                ->first();
            if ($polizaPrevia) {
                $polizaPrevia->delete();
            }

            $cuentaPrestamos = $this->cuentaResolver->resolverCuentaPorRol(CuentaContableResolverService::ROL_PRESTAMOS_OPERADORES, $idEmpresa);
            $cuentaContra = $this->cuentaResolver->resolverIdPorRol(CuentaContableResolverService::ROL_CAJA_OPERATIVA, $idEmpresa);

            if (!$cuentaPrestamos) {
                return null;
            }

            $fecha = !empty($prestamo->fecha_prestamo)
                ? Carbon::parse($prestamo->fecha_prestamo)->format('Y-m-d')
                : ($prestamo->created_at ? Carbon::parse($prestamo->created_at)->format('Y-m-d') : now()->format('Y-m-d'));

            $tipoDesc = ($prestamo->tipo === \App\Models\Prestamo::TIPO_ADELANTO) ? 'Adelanto' : 'Préstamo';

            return $this->crearPoliza([
                'id_empresa'   => $idEmpresa,
                'id_equipo'    => null,
                'tipo'         => 'egreso',
                'es_apertura'  => false,
                'fecha'        => $fecha,
                'concepto'     => "{$tipoDesc} Otorgado a Operador: " . ($prestamo->operador?->nombre ?? 'N/A') . " (#{$prestamo->id})",
                'origen_tipo'  => 'prestamo_operador',
                'origen_id'    => $prestamo->id,
                'movimientos'  => [
                    [
                        'cuenta_contable_id' => $cuentaPrestamos->id,
                        'debe'               => $monto,
                        'haber'              => 0.00,
                        'referencia'         => 'DEUDOR_OPE',
                        'concepto_detalle'   => "{$tipoDesc} Operador " . ($prestamo->operador?->nombre ?? ''),
                    ],
                    [
                        'cuenta_contable_id' => $cuentaContra,
                        'debe'               => 0.00,
                        'haber'              => $monto,
                        'referencia'         => 'SALIDA_FONDOS',
                        'concepto_detalle'   => "Salida de Fondos / Caja por {$tipoDesc} #" . $prestamo->id,
                    ],
                ],
            ]);
        });
    }

    /**
     * SDD-041: Cuando una planeación se anula y el dinero de viaje se convierte en Préstamo,
     * elimina la póliza previa de anticipo (Deudores Diversos vs Banco) y genera la póliza
     * única de Préstamo contra la cuenta bancaria real, sin dejar anticipos colgados ni duplicar salidas.
     */
    public function reclasificarAnticipoAPrestamo(\App\Models\Prestamo $prestamo, \App\Models\CatBancoCuentasMovimientos $movimientoBanco): ?Poliza
    {
        return DB::transaction(function () use ($prestamo, $movimientoBanco) {
            $monto = round((float) ($prestamo->cantidad ?? $movimientoBanco->monto ?? 0), 2);
            if ($monto <= 0) {
                return null;
            }

            $prestamo->loadMissing('operador');
            $idEmpresa = $prestamo->operador?->id_empresa ?: (auth()->user()?->id_empresa ?? 1);

            // 1. Eliminar póliza previa de anticipo asociada al movimiento bancario
            if ($movimientoBanco->poliza_id) {
                Poliza::where('id', $movimientoBanco->poliza_id)->delete();
            }
            Poliza::where('origen_tipo', 'banco_movimiento')
                ->where('origen_id', $movimientoBanco->id)
                ->delete();
            Poliza::where('origen_tipo', 'prestamo_operador')
                ->where('origen_id', $prestamo->id)
                ->delete();

            $cuentaPrestamos = $this->cuentaResolver->resolverCuentaPorRol(CuentaContableResolverService::ROL_PRESTAMOS_OPERADORES, $idEmpresa);
            if (!$cuentaPrestamos) {
                $movimientoBanco->update(['poliza_id' => null]);
                return null;
            }

            $cuentaBanco = $this->resolverCuentaBanco($movimientoBanco->cuenta_bancaria_id ?: $prestamo->id_banco, $idEmpresa);
            $fecha = !empty($movimientoBanco->fecha_movimiento)
                ? Carbon::parse($movimientoBanco->fecha_movimiento)->format('Y-m-d')
                : (!empty($prestamo->fecha_prestamo) ? Carbon::parse($prestamo->fecha_prestamo)->format('Y-m-d') : now()->format('Y-m-d'));

            $poliza = $this->crearPoliza([
                'id_empresa'  => $idEmpresa,
                'id_equipo'   => null,
                'tipo'        => 'egreso',
                'es_apertura' => false,
                'fecha'       => $fecha,
                'concepto'    => 'Préstamo Operador (Dinero viaje cancelado): ' . ($prestamo->operador?->nombre ?? 'N/A') . ' (#' . $prestamo->id . ')',
                'origen_tipo' => 'prestamo_operador',
                'origen_id'   => $prestamo->id,
                'movimientos' => [
                    [
                        'cuenta_contable_id' => $cuentaPrestamos->id,
                        'debe'               => $monto,
                        'haber'              => 0.00,
                        'referencia'         => 'DEUDOR_OPE',
                        'concepto_detalle'   => 'Préstamo Operador (viaje cancelado) ' . ($prestamo->operador?->nombre ?? ''),
                    ],
                    [
                        'cuenta_contable_id' => $cuentaBanco,
                        'debe'               => 0.00,
                        'haber'              => $monto,
                        'referencia'         => 'SALIDA_BANCO',
                        'concepto_detalle'   => $movimientoBanco->concepto ?: ('Salida bancaria por Préstamo #' . $prestamo->id),
                    ],
                ],
            ]);

            $movimientoBanco->update(['poliza_id' => $poliza->id]);

            return $poliza;
        });
    }

    /**
     * Contabiliza un abono / amortización de préstamo u adelanto de operador (Deducción en liquidación de viaje).
     */
    public function contabilizarPagoPrestamoOperador(\App\Models\PagoPrestamo $pago): ?Poliza
    {
        return DB::transaction(function () use ($pago) {
            $monto = round((float) ($pago->monto_pago ?? 0), 2);
            if ($monto <= 0) {
                return null;
            }

            $pago->loadMissing('prestamo.operador');
            $idEmpresa = $pago->prestamo?->operador?->id_empresa ?: (auth()->user()?->id_empresa ?? 1);

            $polizaPrevia = Poliza::where('origen_tipo', 'pago_prestamo_operador')
                ->where('origen_id', $pago->id)
                ->first();
            if ($polizaPrevia) {
                $polizaPrevia->delete();
            }

            $cuentaPrestamos = $this->cuentaResolver->resolverCuentaPorRol(CuentaContableResolverService::ROL_PRESTAMOS_OPERADORES, $idEmpresa);
            $cuentaContra = $this->cuentaResolver->resolverCuentaPorRol(CuentaContableResolverService::ROL_PROVEEDORES_CXP, $idEmpresa);
            $cuentaContraId = $cuentaContra->id;

            if (!$cuentaPrestamos) {
                return null;
            }

            $fecha = $pago->created_at ? Carbon::parse($pago->created_at)->format('Y-m-d') : now()->format('Y-m-d');
            $nombreOp = $pago->prestamo?->operador?->nombre ?? 'N/A';

            return $this->crearPoliza([
                'id_empresa'   => $idEmpresa,
                'id_equipo'    => null,
                'tipo'         => 'diario',
                'es_apertura'  => false,
                'fecha'        => $fecha,
                'concepto'     => "Descuento / Amortización Préstamo #{$pago->id_prestamo} de Operador: {$nombreOp} (Pago #{$pago->id})",
                'origen_tipo'  => 'pago_prestamo_operador',
                'origen_id'    => $pago->id,
                'movimientos'  => [
                    [
                        'cuenta_contable_id' => $cuentaContraId,
                        'debe'               => $monto,
                        'haber'              => 0.00,
                        'referencia'         => 'RET_LIQUIDACION',
                        'concepto_detalle'   => "Retención en Liquidación / Sueldos por Préstamo #{$pago->id_prestamo}",
                    ],
                    [
                        'cuenta_contable_id' => $cuentaPrestamos->id,
                        'debe'               => 0.00,
                        'haber'              => $monto,
                        'referencia'         => 'AMORT_PRESTAMO',
                        'concepto_detalle'   => "Amortización de Préstamo Operador {$nombreOp}",
                    ],
                ],
            ]);
        });
    }

    /**
     * Contabiliza una transferencia entre dos cuentas bancarias de la misma empresa
     * en una sola póliza de diario cuadrada (DEBE Banco Destino / HABER Banco Origen)
     * y enlaza poliza_id en ambos movimientos bancarios.
     */
    public function contabilizarTransferenciaBancaria(
        \App\Models\CatBancoCuentasMovimientos $movOrigen,
        \App\Models\CatBancoCuentasMovimientos $movDestino
    ): ?Poliza {
        return DB::transaction(function () use ($movOrigen, $movDestino) {
            $monto = round((float) ($movOrigen->monto ?? 0), 2);
            if ($monto <= 0) {
                return null;
            }

            $movOrigen->loadMissing('cuentaBancaria');
            $movDestino->loadMissing('cuentaBancaria');

            $idEmpresa = $movOrigen->cuentaBancaria?->id_empresa
                ?? $movDestino->cuentaBancaria?->id_empresa
                ?? auth()->user()?->id_empresa
                ?? 1;

            $cuentaOrigenContableId = $this->resolverCuentaBanco($movOrigen->cuenta_bancaria_id, (int) $idEmpresa);
            $cuentaDestinoContableId = $this->resolverCuentaBanco($movDestino->cuenta_bancaria_id, (int) $idEmpresa);

            $fecha = $movOrigen->fecha_movimiento
                ? Carbon::parse($movOrigen->fecha_movimiento)->format('Y-m-d')
                : now()->format('Y-m-d');

            $conceptoBase = trim((string) ($movOrigen->concepto ?: 'Traspaso entre cuentas bancarias'));
            $nombreOrigen = $movOrigen->cuentaBancaria?->nombre_beneficiario
                ?? ('Cuenta #' . $movOrigen->cuenta_bancaria_id);
            $nombreDestino = $movDestino->cuentaBancaria?->nombre_beneficiario
                ?? ('Cuenta #' . $movDestino->cuenta_bancaria_id);

            $idEquipoTransf = (is_array($movOrigen->detalles) && !empty($movOrigen->detalles['id_equipo']))
                ? (int) $movOrigen->detalles['id_equipo']
                : null;

            $poliza = $this->crearPoliza([
                'id_empresa'  => (int) $idEmpresa,
                'id_equipo'   => $idEquipoTransf,
                'tipo'        => 'diario',
                'fecha'       => $fecha,
                'concepto'    => "Transferencia bancaria: {$conceptoBase}",
                'origen_tipo' => 'transferencia_bancaria',
                'origen_id'   => $movOrigen->id,
                'movimientos' => [
                    [
                        'cuenta_contable_id' => $cuentaDestinoContableId,
                        'debe'               => $monto,
                        'haber'              => 0,
                        'referencia'         => 'TRASPASO',
                        'concepto'           => "Ingreso por traspaso a {$nombreDestino} — {$conceptoBase}",
                    ],
                    [
                        'cuenta_contable_id' => $cuentaOrigenContableId,
                        'debe'               => 0,
                        'haber'              => $monto,
                        'referencia'         => 'TRASPASO',
                        'concepto'           => "Salida por traspaso desde {$nombreOrigen} — {$conceptoBase}",
                    ],
                ],
            ]);

            $movOrigen->update(['poliza_id' => $poliza->id]);
            $movDestino->update(['poliza_id' => $poliza->id]);

            return $poliza;
        });
    }

    /**
     * Contabiliza un movimiento bancario real de CatBancoCuentasMovimientos.
     */
    public function contabilizarMovimientoBancario(\App\Models\CatBancoCuentasMovimientos $mov): ?Poliza
    {
        return DB::transaction(function () use ($mov) {
            $monto = round((float) ($mov->monto ?? 0), 2);
            if ($monto <= 0) {
                return null;
            }

            $mov->loadMissing('cuentaBancaria');
            $cuentaBanco = $mov->cuentaBancaria;
            $idEmpresa = $cuentaBanco?->id_empresa ?? 1;

            if ($mov->referenciaable_type === \App\Models\Liquidaciones::class) {
                return $this->contabilizarLiquidacionOperadorBancaria($mov, $idEmpresa);
            }

            if ($mov->tipo === 'cargo' && $mov->referenciaable_type === \App\Models\Asignaciones::class) {
                $dineroViaje = \App\Models\DineroContenedor::where('id_movimiento_bancario', $mov->id)->first();
                $esAnticipoViaje = $dineroViaje || str_starts_with(mb_strtolower(trim((string) $mov->concepto)), 'dinero para viaje');
                if ($esAnticipoViaje) {
                    $polizaAnterior = Poliza::where('origen_tipo', 'banco_movimiento')->where('origen_id', $mov->id)->first();
                    if ($polizaAnterior && abs((float) $polizaAnterior->total_debe - $monto) < 0.01) {
                        $cuentaAnticipo = $this->cuentaResolver->resolverIdPorRol(CuentaContableResolverService::ROL_DEUDORES_DIVERSOS, $idEmpresa);
                        $tieneContrapartidaCorrecta = $polizaAnterior->movimientos()->where('cuenta_contable_id', $cuentaAnticipo)->where('debe', '>', 0)->exists();
                        if ($tieneContrapartidaCorrecta) {
                            return $polizaAnterior;
                        }
                    }
                    if ($polizaAnterior) {
                        $polizaAnterior->delete();
                    }
                    $idEquipoAnticipo = \App\Models\Asignaciones::where('id', $mov->referenciaable_id)->value('id_camion');
                    $asiento = $this->resolverAsientoPorEvento('ANTICIPO_OPERADOR', null, $idEmpresa, [
                        'id_equipo' => $idEquipoAnticipo ?: null,
                        'monto' => $monto,
                        'cuenta_bancaria_id' => $mov->cuenta_bancaria_id,
                        'fecha' => $mov->fecha_movimiento,
                        'concepto' => $mov->concepto ?: 'Anticipo de viaje por comprobar',
                        'referencia' => $mov->referencia,
                        'origen_tipo' => 'banco_movimiento',
                        'origen_id' => $mov->id,
                    ]);
                    $poliza = $this->crearPoliza($asiento);
                    $mov->update(['poliza_id' => $poliza->id]);
                    return $poliza;
                }
            }

            $polizaPrevia = Poliza::where('origen_tipo', 'banco_movimiento')
                ->where('origen_id', $mov->id)
                ->first();
            if ($polizaPrevia) {
                $polizaPrevia->delete();
            }

            $cuentaBancoContableId = $this->resolverCuentaBanco($mov->cuenta_bancaria_id, $idEmpresa);

            $tipoPoliza = ($mov->tipo === 'abono') ? 'ingreso' : 'egreso';
            $fecha = $mov->fecha_movimiento ? Carbon::parse($mov->fecha_movimiento)->format('Y-m-d') : now()->format('Y-m-d');

            $cuentaContraId = null;
            $refContra = 'MOV_BANCO';
            $conceptoContra = $mov->concepto ?? 'Movimiento Bancario';
            $conceptoUpper = strtoupper(trim($mov->concepto ?? ''));

            if ($mov->tipo === 'abono') {
                if (str_contains($conceptoUpper, 'SALDO INICIAL')) {
                    $cuentaPatrimonio = $this->cuentaResolver->resolverCuentaPorRol(CuentaContableResolverService::ROL_CAJA_OPERATIVA, $idEmpresa);
                    $cuentaContraId = $cuentaPatrimonio->id;
                    $refContra = 'APERTURA_BANCO';
                } elseif (in_array($mov->referenciaable_type, ['App\Models\Asignaciones', 'App\Models\GastosOperadores', 'App\Models\GastosGenerales', 'App\Models\Gasto'])
                    || str_contains($conceptoUpper, 'DEVOLUCIÓN') || str_contains($conceptoUpper, 'DEV GASTOS') || str_contains($conceptoUpper, 'DEV.')) {
                    $cuentaProveedores = $this->cuentaResolver->resolverCuentaPorRol(CuentaContableResolverService::ROL_PROVEEDORES_CXP, $idEmpresa);
                    $cuentaContraId = $cuentaProveedores->id;
                    $refContra = 'DEV_GASTO_CXP';
                } elseif ($mov->origen === 'transferencia') {
                    $cuentaContraId = $this->resolverCuentaBanco(null, $idEmpresa);
                    $refContra = 'TRASPASO';
                } else {
                    $cuentaClientes = $this->cuentaResolver->resolverCuentaPorRol(CuentaContableResolverService::ROL_CLIENTES_CXC, $idEmpresa);
                    $cuentaContraId = $cuentaClientes->id;
                    $refContra = 'COBRO_CXC';
                }

                $lineasHaber = [];
                $equiposCobro = [];
                if ($mov->referenciaable_type === 'App\Models\CobroPago' && $mov->referenciaable_id && $cuentaContraId) {
                    $cobroPago = \App\Models\CobroPago::find($mov->referenciaable_id);
                    $origen = null;
                    if ($cobroPago) {
                        if ((int)$cobroPago->bancoA_id === (int)$mov->cuenta_bancaria_id && (int)$cobroPago->bancoB_id !== (int)$mov->cuenta_bancaria_id) {
                            $origen = 'A';
                        } elseif ((int)$cobroPago->bancoB_id === (int)$mov->cuenta_bancaria_id && (int)$cobroPago->bancoA_id !== (int)$mov->cuenta_bancaria_id) {
                            $origen = 'B';
                        } elseif (str_ends_with(trim($mov->referencia ?? ''), 'A')) {
                            $origen = 'A';
                        } elseif (str_ends_with(trim($mov->referencia ?? ''), 'B')) {
                            $origen = 'B';
                        }
                    }

                    $cpcQuery = \App\Models\CobroPagoCotizacion::where('cobro_pago_id', $mov->referenciaable_id)
                        ->where('monto', '>', 0);
                    if ($origen) {
                        $cpcQuery->where('origen', $origen);
                    }
                    $cpcs = $cpcQuery->with(['cotizacion.cliente', 'cotizacion.DocCotizacion.Asignaciones'])->get();

                    if ($cpcs->isNotEmpty() && abs($cpcs->sum('monto') - $monto) < 0.05) {
                        foreach ($cpcs as $cpc) {
                            $cot = $cpc->cotizacion;
                            $cont = $cot?->DocCotizacion?->num_contenedor;
                            $eqViaje = $cot?->DocCotizacion?->Asignaciones?->id_camion ?: null;
                            if ($eqViaje) {
                                $equiposCobro[(int) $eqViaje] = (int) $eqViaje;
                            }
                            if ($cot && !empty($cot->referencia_full)) {
                                $sec = \App\Models\Cotizaciones::where('referencia_full', $cot->referencia_full)
                                    ->where('id', '!=', $cot->id)
                                    ->with('DocCotizacion')
                                    ->first();
                                $contSec = $sec?->DocCotizacion?->num_contenedor;
                                if ($contSec && $cont) {
                                    $cont = "{$cont} / {$contSec}";
                                } elseif ($contSec) {
                                    $cont = $contSec;
                                }
                            }

                            $conceptoDetalle = "Cobro viaje #" . ($cot?->id ?? '') . ($cont ? " [{$cont}]" : '') . " Cliente: " . ($cot?->cliente?->nombre ?? 'N/A');

                            $cuentaCxcDestino = $this->cuentaResolver->resolverCuentaCliente($cot?->id_cliente, $idEmpresa)->id;

                            $lineasHaber[] = [
                                'cuenta_contable_id' => $cuentaCxcDestino,
                                'id_equipo'          => $eqViaje,
                                'debe'               => 0.00,
                                'haber'              => round((float)$cpc->monto, 2),
                                'referencia'         => $cont ?: 'COBRO_CXC',
                                'concepto_detalle'   => $conceptoDetalle,
                            ];
                        }
                    }
                }

                if (empty($lineasHaber)) {
                    $lineasHaber[] = [
                        'cuenta_contable_id' => $cuentaContraId,
                        'debe'               => 0.00,
                        'haber'              => $monto,
                        'referencia'         => $refContra,
                        'concepto_detalle'   => $conceptoContra,
                    ];
                }

                if (count($equiposCobro) > 1) {
                    $totalesPorEquipo = [];
                    foreach ($lineasHaber as $lh) {
                        $eqKey = !empty($lh['id_equipo']) ? (int) $lh['id_equipo'] : 0;
                        $totalesPorEquipo[$eqKey] = round(($totalesPorEquipo[$eqKey] ?? 0.00) + (float) $lh['haber'], 2);
                    }
                    $lineasDebe = [];
                    foreach ($totalesPorEquipo as $eqKey => $montoEq) {
                        if ($montoEq <= 0) {
                            continue;
                        }
                        $lineasDebe[] = [
                            'cuenta_contable_id' => $cuentaBancoContableId,
                            'id_equipo'          => $eqKey > 0 ? $eqKey : null,
                            'debe'               => $montoEq,
                            'haber'              => 0.00,
                            'referencia'         => 'DEP_BANCO',
                            'concepto_detalle'   => $mov->concepto ?? 'Depósito Bancario',
                        ];
                    }
                    $movimientos = array_merge($lineasDebe, $lineasHaber);
                } else {
                    $movimientos = array_merge([
                        [
                            'cuenta_contable_id' => $cuentaBancoContableId,
                            'debe'               => $monto,
                            'haber'              => 0.00,
                            'referencia'         => 'DEP_BANCO',
                            'concepto_detalle'   => $mov->concepto ?? 'Depósito Bancario',
                        ],
                    ], $lineasHaber);
                }
            } else {
                if ($mov->referenciaable_type === 'App\Models\SocioPago'
                    || str_contains($conceptoUpper, 'UTILIDADES GABRIEL') || str_contains($conceptoUpper, 'SOCIO')) {
                    $cuentaSocios = $this->cuentaResolver->resolverCuentaPorRol(CuentaContableResolverService::ROL_ANTICIPOS_SOCIOS, $idEmpresa);
                    $cuentaContraId = $cuentaSocios->id;
                    $refContra = 'ANTICIPO_SOCIO';
                } elseif ($mov->referenciaable_type === 'App\Models\Prestamo') {
                    $cuentaPrestamos = $this->cuentaResolver->resolverCuentaPorRol(CuentaContableResolverService::ROL_PRESTAMOS_OPERADORES, $idEmpresa);
                    $cuentaContraId = $cuentaPrestamos->id;
                    $refContra = 'PRESTAMO_OPE';
                } elseif ($mov->origen === 'transferencia') {
                    $cuentaContraId = $this->resolverCuentaBanco(null, $idEmpresa);
                    $refContra = 'TRASPASO';
                } else {
                    // Todos los pagos operativos cancelan el pasivo devengado en Proveedores CXP
                    $cuentaProveedores = $this->cuentaResolver->resolverCuentaPorRol(CuentaContableResolverService::ROL_PROVEEDORES_CXP, $idEmpresa);
                    $cuentaContraId = $cuentaProveedores->id;
                    $refContra = 'PAGO_CXP';
                }

                $movimientos = [
                    [
                        'cuenta_contable_id' => $cuentaContraId,
                        'debe'               => $monto,
                        'haber'              => 0.00,
                        'referencia'         => $refContra,
                        'concepto_detalle'   => $conceptoContra,
                    ],
                    [
                        'cuenta_contable_id' => $cuentaBancoContableId,
                        'debe'               => 0.00,
                        'haber'              => $monto,
                        'referencia'         => 'SALIDA_BANCO',
                        'concepto_detalle'   => $mov->concepto ?? 'Retiro / Cargo Bancario',
                    ],
                ];
            }

            $idEquipoMov = null;
            if (is_array($mov->detalles)) {
                if (!empty($mov->detalles['id_equipo'])) {
                    $idEquipoMov = (int) $mov->detalles['id_equipo'];
                } else {
                    foreach ($mov->detalles as $detItem) {
                        if (is_array($detItem) && !empty($detItem['id_equipo'])) {
                            $idEquipoMov = (int) $detItem['id_equipo'];
                            break;
                        }
                    }
                }
            }

            if (!$idEquipoMov && !empty($equiposCobro) && count($equiposCobro) === 1) {
                $idEquipoMov = (int) reset($equiposCobro);
            }

            if (!$idEquipoMov && $mov->referenciaable_id) {
                if ($mov->referenciaable_type === \App\Models\Gasto::class) {
                    $idEquipoMov = \App\Models\Gasto::where('id', $mov->referenciaable_id)->value('id_equipo') ?: null;
                } elseif ($mov->referenciaable_type === \App\Models\Asignaciones::class) {
                    $idEquipoMov = \App\Models\Asignaciones::where('id', $mov->referenciaable_id)->value('id_camion') ?: null;
                }
            }

            $poliza = $this->crearPoliza([
                'id_empresa'   => $idEmpresa,
                'id_equipo'    => $idEquipoMov,
                'tipo'         => $tipoPoliza,
                'es_apertura'  => false,
                'fecha'        => $fecha,
                'concepto'     => ($mov->tipo === 'abono' ? 'Depósito en Banco: ' : 'Cargo / Pago Bancario: ') . ($mov->concepto ?? ('Movimiento #' . $mov->id)),
                'origen_tipo'  => 'banco_movimiento',
                'origen_id'    => $mov->id,
                'movimientos'  => $movimientos,
            ]);

            $mov->update(['poliza_id' => $poliza->id]);

            return $poliza;
        });
    }

    private function contabilizarLiquidacionOperadorBancaria(\App\Models\CatBancoCuentasMovimientos $mov, int $idEmpresa): ?Poliza
    {
        return DB::transaction(function () use ($mov, $idEmpresa) {
            $liquidacion = \App\Models\Liquidaciones::with('viajes.Contenedores')->find($mov->referenciaable_id);
            if (!$liquidacion || $mov->tipo !== 'cargo') {
                return null;
            }

            $polizaAnterior = Poliza::where('origen_tipo', 'banco_movimiento')->where('origen_id', $mov->id)->first();
            if ($polizaAnterior && $polizaAnterior->movimientos()->where('referencia', 'PAGO_SUELDO_OPERADOR')->exists()) {
                return $polizaAnterior;
            }
            $polizaAnterior?->delete();

            $asignaciones = \App\Models\Asignaciones::whereIn('id_contenedor', $liquidacion->viajes->pluck('id_contenedor'))->get()->keyBy('id_contenedor');
            $anticipoPorAplicar = 0.0;
            $excedenteViaticos = 0.0;
            foreach ($liquidacion->viajes as $detalle) {
                $asignacion = $asignaciones->get($detalle->id_contenedor);
                if (!$asignacion) {
                    continue;
                }
                if ($asignacion->estatus_pagado === 'Pagado') {
                    $anticipoPorAplicar += max(0, round((float) $detalle->dinero_viaje - (float) $detalle->dinero_justificado, 2));
                }
                $excedenteViaticos += (float) \App\Models\Gasto::where('origen_legacy', 'viaticos_operadores_excedente')
                    ->where('estatus', '!=', 'cancelado')
                    ->whereHas('pagos', fn ($q) => $q->where('referencia', 'LIQUIDACION_' . $liquidacion->id)->where('estatus', 'aplicado'))
                    ->whereHas('vinculos', function ($q) use ($asignacion) {
                        $q->where('tipo_vinculo', 'asignacion')->where('vinculable_id', $asignacion->id);
                    })
                    ->sum('monto_total');
            }

            $pagosDeduccion = round((float) \App\Models\PagoPrestamo::where('id_liquidacion', $liquidacion->id)->sum('monto_pago'), 2);
            $montoBanco = round((float) $mov->monto, 2);
            $montoSueldo = round($montoBanco + $anticipoPorAplicar + $pagosDeduccion - $excedenteViaticos, 2);
            if ($montoSueldo < 0) {
                throw new InvalidArgumentException('El pago de liquidación no permite conciliar sueldo, anticipo y gastos excedentes.');
            }

            $camionesLiq = $asignaciones->pluck('id_camion')->filter()->unique()->values();
            $idEquipoLiq = ($camionesLiq->count() === 1) ? (int) $camionesLiq->first() : null;

            $asiento = $this->resolverAsientoPorEvento('LIQUIDACION_OPERADOR', null, $idEmpresa, [
                'id_equipo' => $idEquipoLiq,
                'monto' => $montoBanco,
                'monto_banco' => $montoBanco,
                'monto_sueldo' => $montoSueldo,
                'monto_excedentes' => $excedenteViaticos,
                'anticipo_aplicado' => $anticipoPorAplicar,
                'deducciones' => $pagosDeduccion,
                'cuenta_bancaria_id' => $mov->cuenta_bancaria_id,
                'fecha' => $mov->fecha_movimiento,
                'concepto' => 'Liquidación de sueldo operador #' . $liquidacion->id . ' - ' . ($liquidacion->Operadores?->nombre ?? ''),
                'origen_tipo' => 'banco_movimiento',
                'origen_id' => $mov->id,
            ]);
            $poliza = $this->crearPoliza($asiento);
            $mov->update(['poliza_id' => $poliza->id]);
            return $poliza;
        });
    }

    /**
     * Contabiliza la provisión de CXP a proveedores de fletes subcontratados (exclusivo GC).
     */
    public function contabilizarProvisionCxpProveedor(\App\Models\Cotizaciones $cotizacion): ?Poliza
    {
        return DB::transaction(function () use ($cotizacion) {
            $cotizacion->loadMissing(['DocCotizacion.Asignaciones.Proveedor']);
            $asignacion = $cotizacion->DocCotizacion?->Asignaciones;

            if (!$asignacion || $asignacion->tipo_contrato !== 'Subcontratado') {
                return null;
            }

            $monto = round((float) ($asignacion->total_proveedor ?? 0), 2);
            if ($monto <= 0) {
                return null;
            }

            $idEmpresa = $cotizacion->id_empresa ?? 7;

            // Eliminar previa si existía
            $polizaPrevia = Poliza::where('origen_tipo', 'cotizacion_cxp')
                ->where('origen_id', $cotizacion->id)
                ->first();
            if ($polizaPrevia) {
                $polizaPrevia->delete();
            }

            $cuentaGasto = $this->cuentaResolver->resolverCuentaPorRol(CuentaContableResolverService::ROL_GASTOS_MANIOBRAS, $idEmpresa);
            $cuentaProveedores = $this->cuentaResolver->resolverCuentaPorRol(CuentaContableResolverService::ROL_PROVEEDORES_CXP, $idEmpresa);

            if (!$cuentaGasto || !$cuentaProveedores) {
                return null;
            }

            $fecha = !empty($cotizacion->fecha_entrega)
                ? Carbon::parse($cotizacion->fecha_entrega)->format('Y-m-d')
                : now()->format('Y-m-d');

            return $this->crearPoliza([
                'id_empresa'   => $idEmpresa,
                'id_equipo'    => null,
                'tipo'         => 'diario',
                'es_apertura'  => false,
                'fecha'        => $fecha,
                'concepto'     => 'Provisión CXP Flete Subcontratado Viaje #' . $cotizacion->id . ' Prov: ' . ($asignacion->Proveedor?->nombre ?? 'N/A'),
                'origen_tipo'  => 'cotizacion_cxp',
                'origen_id'    => $cotizacion->id,
                'movimientos'  => [
                    [
                        'cuenta_contable_id' => $cuentaGasto->id,
                        'debe'               => $monto,
                        'haber'              => 0.00,
                        'referencia'         => 'COSTO_SUBCONTRATO',
                        'concepto_detalle'   => 'Costo Flete Subcontratado Viaje #' . $cotizacion->id,
                    ],
                    [
                        'cuenta_contable_id' => $cuentaProveedores->id,
                        'debe'               => 0.00,
                        'haber'              => $monto,
                        'referencia'         => 'CXP_PROV_FLETE',
                        'concepto_detalle'   => 'Pasivo Proveedor Flete Viaje #' . $cotizacion->id,
                    ],
                ],
            ]);
        });
    }

    /**
     * Contabiliza el pago bancario a un proveedor de flete subcontratado (exclusivo GC).
     */
    public function contabilizarPagoCxpProveedor(\App\Models\CobroPagoCotizacion $cpc): ?Poliza
    {
        return DB::transaction(function () use ($cpc) {
            $monto = round((float) ($cpc->monto ?? 0), 2);
            if ($monto <= 0) {
                return null;
            }

            $cpc->loadMissing(['cotizacion', 'cobroPago']);
            $cotizacion = $cpc->cotizacion;
            $cobroPago = $cpc->cobroPago;

            $idEmpresa = $cotizacion?->id_empresa ?? 7;

            // Eliminar previa si existía
            $polizaPrevia = Poliza::where('origen_tipo', 'cxp_proveedor_pago')
                ->where('origen_id', $cpc->id)
                ->first();
            if ($polizaPrevia) {
                $polizaPrevia->delete();
            }

            $cuentaProveedores = $this->cuentaResolver->resolverCuentaPorRol(CuentaContableResolverService::ROL_PROVEEDORES_CXP, $idEmpresa);

            $bancoId = $cobroPago?->bancoA_id ?: ($cobroPago?->bancoB_id ?: ($cobroPago?->id_banco ?? null));
            $cuentaBancoId = $this->resolverCuentaBanco($bancoId, $idEmpresa);

            if (!$cuentaProveedores) {
                return null;
            }

            $rawFecha = $cobroPago?->fechaAplicacion1 
                ?: ($cobroPago?->fechaAplicacion2 
                ?: ($cobroPago?->fecha_pago 
                ?: ($cpc->created_at ?? now())));
            $fecha = Carbon::parse($rawFecha)->format('Y-m-d');

            return $this->crearPoliza([
                'id_empresa'   => $idEmpresa,
                'id_equipo'    => null,
                'tipo'         => 'egreso',
                'es_apertura'  => false,
                'fecha'        => $fecha,
                'concepto'     => 'Pago CXP Proveedor Flete Viaje #' . ($cotizacion?->id ?? 'N/A'),
                'origen_tipo'  => 'cxp_proveedor_pago',
                'origen_id'    => $cpc->id,
                'movimientos'  => [
                    [
                        'cuenta_contable_id' => $cuentaProveedores->id,
                        'debe'               => $monto,
                        'haber'              => 0.00,
                        'referencia'         => 'CANC_CXP_FLETE',
                        'concepto_detalle'   => 'Cancelación CXP Proveedor Flete Viaje #' . ($cotizacion?->id ?? ''),
                    ],
                    [
                        'cuenta_contable_id' => $cuentaBancoId,
                        'debe'               => 0.00,
                        'haber'              => $monto,
                        'referencia'         => 'SALIDA_BANCO',
                        'concepto_detalle'   => 'Pago Bancario a Proveedor Flete Viaje #' . ($cotizacion?->id ?? ''),
                    ],
                ],
            ]);
        });
    }

    /**
     * Contabiliza un anticipo o retiro a cuenta de utilidades a socio (Egreso).
     *
     * @param \App\Models\SocioPago $socioPago
     * @return Poliza|null
     */
    public function contabilizarSocioPago(\App\Models\SocioPago $socioPago): ?Poliza
    {
        $idEmpresa = $socioPago->id_empresa ?: $socioPago->socio?->id_empresa;
        $monto = round((float) $socioPago->monto, 2);

        if (!$idEmpresa || $monto <= 0) {
            return null;
        }

        return DB::transaction(function () use ($socioPago, $idEmpresa, $monto) {
            $polizaPrevia = Poliza::where('origen_tipo', 'socio_pago')
                ->where('origen_id', $socioPago->id)
                ->first();

            if ($polizaPrevia) {
                $polizaPrevia->delete();
            }

            $cuentaAnticipo = $this->cuentaResolver->resolverCuentaPorRol(CuentaContableResolverService::ROL_ANTICIPOS_SOCIOS, $idEmpresa);

            $cuentaBancoId = $this->resolverCuentaBanco($socioPago->banco_id, $idEmpresa);

            if (!$cuentaAnticipo || !$cuentaBancoId) {
                return null;
            }

            $fecha = !empty($socioPago->fecha_aplicacion)
                ? Carbon::parse($socioPago->fecha_aplicacion)->format('Y-m-d')
                : now()->format('Y-m-d');

            $socioNombre = $socioPago->socio?->nombre ?? 'Socio';
            $concepto = !empty($socioPago->concepto) 
                ? $socioPago->concepto 
                : "Pago a cuenta de utilidades socio: {$socioNombre}";

            return $this->crearPoliza([
                'id_empresa'   => $idEmpresa,
                'id_equipo'    => null,
                'tipo'         => 'egreso',
                'es_apertura'  => false,
                'fecha'        => $fecha,
                'concepto'     => $concepto,
                'origen_tipo'  => 'socio_pago',
                'origen_id'    => $socioPago->id,
                'movimientos'  => [
                    [
                        'cuenta_contable_id' => $cuentaAnticipo->id,
                        'debe'               => $monto,
                        'haber'              => 0.00,
                        'referencia'         => 'ANTICIPO_SOCIO_' . $socioPago->id,
                        'concepto_detalle'   => $concepto,
                    ],
                    [
                        'cuenta_contable_id' => $cuentaBancoId,
                        'debe'               => 0.00,
                        'haber'              => $monto,
                        'referencia'         => 'SALIDA_BANCO_SOCIO',
                        'concepto_detalle'   => "Salida Bancaria Anticipo Socio {$socioNombre}",
                    ],
                ],
            ]);
        });
    }
}

