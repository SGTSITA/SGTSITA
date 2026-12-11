<?php

namespace App\Services;

use App\Models\Asignaciones;
use App\Models\Bancos;
use App\Models\ComprobanteGastos;
use App\Models\GastosOperadores;
use App\Models\Operador;
use App\Models\OperadorUsuario;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class OperadorService
{
    public const MOBILE_OPERATOR_ROLES = [
        'operadres movil app',
        'operadores movil app',
    ];
    /**
     * Obtiene los operadores (incluyendo eliminados) y pagos pendientes para la vista index.
     */
    public function getOperadoresIndexData(?int $idEmpresa = null): array
    {
        $idEmpresa = $idEmpresa ?? auth()->user()?->id_empresa;

        $operadores = Operador::withTrashed()
            ->where('id_empresa', $idEmpresa)
            ->orderBy('id', 'asc')
            ->get();

        $pagos_pendientes = Asignaciones::where('id_empresa', $idEmpresa)
            ->where('estatus_pagado', 'Pendiente Pago')
            ->get();

        return [
            'operadores' => $operadores,
            'pagos_pendientes' => $pagos_pendientes
        ];
    }

    /**
     * Obtiene los datos detallados de un operador (historial de pagos y comprobantes clasificados).
     */
    public function getOperadorDetalleData(int $id, ?int $idEmpresa = null): ?array
    {
        $idEmpresa = $idEmpresa ?? auth()->user()?->id_empresa;

        $operador = Operador::where('id_empresa', $idEmpresa)
            ->where('id', $id)
            ->first();

        if (!$operador) {
            return null;
        }

        $pagos = Asignaciones::where('id_empresa', $idEmpresa)
            ->where('estatus_pagado', 'Pagado')
            ->where('id_operador', $id)
            ->get();

        $comprobantes_gasolina = ComprobanteGastos::join('asignaciones', 'comprobantes_gastos.id_asignacion', 'asignaciones.id')
            ->where('asignaciones.id_operador', $id)
            ->where('id_empresa', $idEmpresa)
            ->where('comprobantes_gastos.tipo', 'Gasolina')
            ->select('comprobantes_gastos.*')
            ->get();

        $comprobantes_casetas = ComprobanteGastos::join('asignaciones', 'comprobantes_gastos.id_asignacion', 'asignaciones.id')
            ->where('asignaciones.id_operador', $id)
            ->where('id_empresa', $idEmpresa)
            ->where('comprobantes_gastos.tipo', 'Casetas')
            ->select('comprobantes_gastos.*')
            ->get();

        $comprobantes_otros = ComprobanteGastos::join('asignaciones', 'comprobantes_gastos.id_asignacion', 'asignaciones.id')
            ->where('asignaciones.id_operador', $id)
            ->where('id_empresa', $idEmpresa)
            ->where('comprobantes_gastos.tipo', 'Otros')
            ->select('comprobantes_gastos.*')
            ->get();

        return [
            'operador' => $operador,
            'pagos' => $pagos,
            'comprobantes_gasolina' => $comprobantes_gasolina,
            'comprobantes_casetas' => $comprobantes_casetas,
            'comprobantes_otros' => $comprobantes_otros
        ];
    }

    /**
     * Registra un nuevo operador con carga de documentos de soporte.
     */
    public function storeOperador(array $data, array $files = [], ?int $idEmpresa = null): Operador
    {
        $idEmpresa = $idEmpresa ?? auth()->user()?->id_empresa;

        $operador = new Operador();
        $operador->id_empresa = $idEmpresa;
        $operador->curp = $data['curp'];
        $operador->nombre = $data['nombre'];
        $operador->correo = $data['correo'] ?? null;
        $operador->telefono = $data['telefono'] ?? null;
        $operador->domicilio = $data['domicilio'] ?? null;
        $operador->fecha_nacimiento = $data['fecha_nacimiento'] ?? null;
        $operador->acceso = $data['acceso'] ?? null;
        $operador->tipo_sangre = $data['tipo_sangre'] ?? null;
        $operador->nss = $data['nss'] ?? null;
        $operador->recomendacion = $data['recomendacion'] ?? null;

        $documentosKeys = ['comprobante_domicilio', 'ine', 'cedula_fiscal', 'licencia_conducir', 'foto'];
        $hasFiles = false;
        foreach ($documentosKeys as $key) {
            if (isset($files[$key]) && $files[$key] instanceof \Illuminate\Http\UploadedFile) {
                $hasFiles = true;
                break;
            }
        }

        if ($hasFiles) {
            $path = public_path('operador');
            if (!file_exists($path)) {
                @mkdir($path, 0777, true);
            }

            foreach ($documentosKeys as $key) {
                if (isset($files[$key]) && $files[$key] instanceof \Illuminate\Http\UploadedFile) {
                    $file = $files[$key];
                    $fileName = uniqid() . '_' . $file->getClientOriginalName();
                    $file->move($path, $fileName);
                    $operador->{$key} = $fileName;
                }
            }
        }

        $operador->save();

        return $operador;
    }

    /**
     * Actualiza los datos de un operador.
     */
    public function updateOperador(int $id, array $data): Operador
    {
        $operador = Operador::findOrFail($id);
        $operador->update($data);

        return $operador;
    }

    /**
     * Aplica el pago de sueldo al operador y registra gastos desglosados con comprobantes.
     */
    public function updatePagoOperador(int $idAsignacion, array $data, array $files = []): Asignaciones
    {
        return DB::transaction(function () use ($idAsignacion, $data, $files) {
            $asignacion = Asignaciones::findOrFail($idAsignacion);
            $asignacion->id_banco1_pago_operador = $data['id_banco1_pago_operador'] ?? null;
            $asignacion->cantidad_banco1_pago_operador = $data['cantidad_banco1_pago_operador'] ?? null;
            $asignacion->id_banco2_pago_operador = $data['id_banco2_pago_operador'] ?? null;
            $asignacion->cantidad_banco2_pago_operador = $data['cantidad_banco2_pago_operador'] ?? null;
            $asignacion->fecha_pago_operador = date('Y-m-d');
            $asignacion->estatus_pagado = 'Pagado';
            $asignacion->update();

            $idOperador = $data['id_operador'] ?? $asignacion->id_operador;

            $conceptos = [
                'gasolina' => $data['gasolina_' . $idAsignacion] ?? [],
                'casetas' => $data['casetas'] ?? [],
                'otros' => $data['otros'] ?? [],
            ];

            foreach ($conceptos as $campo => $valores) {
                if (is_array($valores)) {
                    foreach ($valores as $monto) {
                        GastosOperadores::create([
                            'id_asignacion' => $asignacion->id,
                            'id_operador' => $idOperador,
                            $campo => $monto,
                        ]);
                    }
                }
            }

            $comprobanteTipos = [
                'comprobante_gasolina' => 'Gasolina',
                'comprobante_casetas' => 'Casetas',
                'comprobante_otros' => 'Otros',
            ];

            $path = public_path('/comprobantes');
            if (!file_exists($path)) {
                mkdir($path, 0777, true);
            }

            foreach ($comprobanteTipos as $inputKey => $tipoGasto) {
                if (isset($files[$inputKey]) && is_array($files[$inputKey])) {
                    foreach ($files[$inputKey] as $image) {
                        if ($image instanceof UploadedFile) {
                            $fileName = uniqid() . $image->getClientOriginalName();
                            $image->move($path, $fileName);

                            ComprobanteGastos::create([
                                'imagen' => $fileName,
                                'id_asignacion' => $asignacion->id,
                                'tipo' => $tipoGasto,
                            ]);
                        }
                    }
                }
            }

            return $asignacion;
        });
    }

    /**
     * Obtiene los pagos pendientes y las cuentas bancarias para el operador.
     */
    public function getPagosPendientesOperador(int $idOperador, ?int $idEmpresa = null): array
    {
        $idEmpresa = $idEmpresa ?? auth()->user()?->id_empresa;
        $operador = Operador::findOrFail($idOperador);

        $pagos_pendientes = Asignaciones::where('id_empresa', $idEmpresa)
            ->where('estatus_pagado', 'Pendiente Pago')
            ->where('id_operador', $idOperador)
            ->get();

        $bancos = Bancos::where('id_empresa', $idEmpresa)->get();

        return [
            'operador' => $operador,
            'pagos_pendientes' => $pagos_pendientes,
            'bancos' => $bancos
        ];
    }

    /**
     * Da de baja lógica a un operador verificando que no tenga saldo pendiente de pago.
     */
    public function deleteOperador(int $id, ?int $idEmpresa = null): array
    {
        $idEmpresa = $idEmpresa ?? auth()->user()?->id_empresa;
        $operador = Operador::findOrFail($id);

        $tieneRestante = Asignaciones::where('id_operador', $id)
            ->where('id_empresa', $idEmpresa)
            ->where('restante_pago_operador', '>', 0)
            ->exists();

        if ($tieneRestante) {
            return [
                'success' => false,
                'message' => "El operador <strong>{$operador->nombre}</strong> tiene pagos pendientes y no puede ser dado de baja."
            ];
        }

        $operador->delete();

        return [
            'success' => true,
            'message' => 'Operador dado de baja correctamente.'
        ];
    }

    /**
     * Reactiva un operador dado de baja.
     */
    public function restoreOperador(int $id): bool
    {
        $operador = Operador::withTrashed()->findOrFail($id);
        return (bool) $operador->restore();
    }

    /**
     * Resuelve los IDs de empresas visibles para el usuario autenticado.
     * Si el usuario tiene es_admin = true retorna null (acceso a todas las empresas).
     * En caso contrario retorna únicamente la empresa activa con la que inició sesión (id_empresa).
     */
    protected function obtenerEmpresasVisibles($user): ?array
    {
        if (!$user || (bool) ($user->es_admin ?? false)) {
            return null;
        }

        return !empty($user->id_empresa) ? [(int) $user->id_empresa] : [];
    }

    /**
     * Obtiene los datos para el módulo de vinculación de Operadores Multi-Empresa con Usuarios App Móvil:
     * - Operadores activos que aún NO existen en operador_usuario.
     * - Usuarios activos con rol de operador móvil (Operadres Movil App / Operadores Movil App).
     * - Vínculos activos existentes con soporte de búsqueda.
     */
    public function getDatosVinculacionAppMovil($user, ?string $buscar = null): array
    {
        $empresasVisibles = $this->obtenerEmpresasVisibles($user);

        // 1. Operadores activos que NO están registrados en operador_usuario
        $operadoresSinVincularQuery = Operador::with('Empresa')
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('operador_usuario')
                    ->whereColumn('operador_usuario.id_operador', 'operadores.id');
            })
            ->orderBy('nombre', 'asc')
            ->orderBy('id_empresa', 'asc');

        if ($empresasVisibles !== null) {
            $operadoresSinVincularQuery->whereIn('operadores.id_empresa', $empresasVisibles);
        }

        $operadoresSinVincular = $operadoresSinVincularQuery->get();

        // 2. Usuarios activos que únicamente tengan el rol de Operadores App Móvil
        $usuariosAppMovil = User::with(['roles', 'operadoresVinculados.Empresa'])
            ->whereHas('roles', function ($q) {
                $q->whereIn(DB::raw('LOWER(TRIM(name))'), self::MOBILE_OPERATOR_ROLES);
            })
            ->orderBy('name', 'asc')
            ->get();

        // 3. Vínculos actuales en operador_usuario
        $vinculosQuery = OperadorUsuario::with(['user.roles', 'operador.Empresa'])
            ->whereHas('operador', function ($q) use ($empresasVisibles) {
                $q->whereNull('deleted_at');
                if ($empresasVisibles !== null) {
                    $q->whereIn('id_empresa', $empresasVisibles);
                }
            })
            ->whereHas('user', function ($q) {
                $q->whereNull('deleted_at');
            })
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc');

        $buscarLimpio = trim((string) ($buscar ?? ''));
        if ($buscarLimpio !== '') {
            $vinculosQuery->where(function ($q) use ($buscarLimpio) {
                $q->whereHas('operador', function ($qOp) use ($buscarLimpio) {
                    $qOp->where('nombre', 'like', "%{$buscarLimpio}%")
                        ->orWhere('curp', 'like', "%{$buscarLimpio}%")
                        ->orWhere('telefono', 'like', "%{$buscarLimpio}%")
                        ->orWhere('id', $buscarLimpio)
                        ->orWhereHas('Empresa', function ($qEmp) use ($buscarLimpio) {
                            $qEmp->where('nombre', 'like', "%{$buscarLimpio}%");
                        });
                })->orWhereHas('user', function ($qUsr) use ($buscarLimpio) {
                    $qUsr->where('name', 'like', "%{$buscarLimpio}%")
                        ->orWhere('email', 'like', "%{$buscarLimpio}%");
                });
            });
        }

        $vinculosOperadores = $vinculosQuery->get();

        return [
            'operadoresSinVincular' => $operadoresSinVincular,
            'usuariosAppMovil' => $usuariosAppMovil,
            'vinculosOperadores' => $vinculosOperadores,
            'totalOperadoresSinVincular' => $operadoresSinVincular->count(),
        ];
    }

    /**
     * Vincula uno o varios operadores sin asignar a un usuario con rol de Operador App Móvil.
     *
     * @throws \DomainException
     */
    public function vincularOperadoresAUsuarioApp(int $userId, array $operadorIds, $authUser = null): int
    {
        return DB::transaction(function () use ($userId, $operadorIds, $authUser) {
            $usuario = User::with('roles')->findOrFail($userId);

            $tieneRolMovil = $usuario->roles->contains(function ($role) {
                return in_array(strtolower(trim((string) $role->name)), self::MOBILE_OPERATOR_ROLES, true);
            });

            if (!$tieneRolMovil) {
                throw new \DomainException('El usuario seleccionado no tiene asignado el rol de Operador App Móvil.');
            }

            $empresasVisibles = $this->obtenerEmpresasVisibles($authUser);
            $idsNormalizados = collect($operadorIds)
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->unique()
                ->values();

            if ($idsNormalizados->isEmpty()) {
                throw new \DomainException('Debe seleccionar al menos un operador válido.');
            }

            $vinculados = 0;

            foreach ($idsNormalizados as $idOperador) {
                $operador = Operador::find($idOperador);
                if (!$operador) {
                    throw new \DomainException("El operador #{$idOperador} no existe o está dado de baja.");
                }

                if ($empresasVisibles !== null && !in_array((int) $operador->id_empresa, $empresasVisibles, true)) {
                    throw new \DomainException("No tiene permiso para vincular al operador {$operador->nombre} (Empresa #{$operador->id_empresa}).");
                }

                $yaVinculado = OperadorUsuario::where('id_operador', $idOperador)->exists();
                if ($yaVinculado) {
                    throw new \DomainException("El operador {$operador->nombre} (#{$idOperador}) ya se encuentra vinculado a un usuario de la App Móvil.");
                }

                OperadorUsuario::create([
                    'user_id' => $usuario->id,
                    'id_operador' => $operador->id,
                ]);

                $vinculados++;
            }

            return $vinculados;
        });
    }

    /**
     * Elimina el vínculo entre un operador y un usuario de App Móvil.
     *
     * @throws \DomainException
     */
    public function desvincularOperadorUsuarioApp(int $vinculoId, $authUser = null): void
    {
        DB::transaction(function () use ($vinculoId, $authUser) {
            $vinculo = OperadorUsuario::with('operador')->findOrFail($vinculoId);

            $empresasVisibles = $this->obtenerEmpresasVisibles($authUser);
            if ($empresasVisibles !== null && $vinculo->operador && !in_array((int) $vinculo->operador->id_empresa, $empresasVisibles, true)) {
                throw new \DomainException('No tiene permiso para desvincular un operador de otra empresa.');
            }

            $vinculo->delete();
        });
    }
}
