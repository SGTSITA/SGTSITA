<?php

namespace Database\Seeders;

use App\Models\EmpresaCuentaConfig;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

/**
 * Seeder idempotente para dar de alta la empresa FORJA:
 * 1. Crea la empresa "FORJA" con su propia fila en `configuracion` y mapeo contable base.
 * 2. Inserta un NUEVO registro en `operadores` para FORJA clonando los datos del operador
 *    ISAAC MENDEZ MENDOZA (ID 1085), sin modificar el registro histórico original.
 * 3. Crea el usuario administrador `forja@sgt.com` con contraseña temporal `123456` y rol `Admin`
 *    (si ya existe, conserva su contraseña actual sin sobrescribirla).
 */
class ForjaEmpresaSeeder extends Seeder
{
    private const NOMBRE_EMPRESA = 'FORJA';
    private const OPERADOR_ORIGEN_ID = 1085;
    private const OPERADOR_NOMBRE_FALLBACK = 'ISAAC MENDEZ MENDOZA';
    private const USER_EMAIL = 'forja@sgt.com';
    private const USER_PASSWORD_TEMPORAL = '123456';

    public function run(): void
    {
        $resumen = DB::transaction(function () {
            // 1. Crear o recuperar empresa FORJA con configuración dedicada
            [$forjaId, $empresaCreada] = $this->asegurarEmpresaForja();

            // 2. Inicializar mapeo contable base desde plantilla global
            $cuentasConfig = $this->inicializarConfiguracionContable($forjaId);

            // 3. Clonar operador ISAAC MENDEZ MENDOZA (ID 1085) como NUEVO registro en FORJA
            [$nuevoOperadorId, $operadorCreado, $origenId] = $this->migrarOperadorIsaac($forjaId);

            // 4. Crear usuario forja@sgt.com con rol Admin y contraseña temporal 123456
            [$userId, $userCreado] = $this->asegurarUsuarioAdmin($forjaId);

            return [
                'empresa_id'       => $forjaId,
                'empresa_creada'   => $empresaCreada,
                'cuentas_config'   => $cuentasConfig,
                'operador_origen'  => $origenId,
                'operador_nuevo'   => $nuevoOperadorId,
                'operador_creado'  => $operadorCreado,
                'user_id'          => $userId,
                'user_creado'      => $userCreado,
            ];
        });

        if ($this->command) {
            $this->command->info('=== Seeder Empresa ' . self::NOMBRE_EMPRESA . ' completado ===');
            $this->command->line("Empresa FORJA -> ID: {$resumen['empresa_id']} (" . ($resumen['empresa_creada'] ? 'CREADA' : 'EXISTENTE') . ')');
            $this->command->line("Mapeo contable base: {$resumen['cuentas_config']} roles configurados");
            $this->command->line("Operador ISAAC MENDEZ MENDOZA -> Origen ID: {$resumen['operador_origen']} | Nuevo ID en FORJA: {$resumen['operador_nuevo']} (" . ($resumen['operador_creado'] ? 'INSERTADO' : 'YA EXISTÍA EN FORJA') . ')');
            $this->command->line("Usuario Admin -> ID: {$resumen['user_id']} | Correo: " . self::USER_EMAIL . ' | Rol: Admin (' . ($resumen['user_creado'] ? 'CREADO con contraseña temporal' : 'EXISTENTE - contraseña preservada') . ')');
        }
    }

    private function asegurarEmpresaForja(): array
    {
        $empresa = DB::table('empresas')
            ->whereRaw('LOWER(TRIM(nombre)) = ?', [strtolower(self::NOMBRE_EMPRESA)])
            ->first();

        if ($empresa) {
            return [(int) $empresa->id, false];
        }

        $configId = 0;
        if (Schema::hasTable('configuracion')) {
            $configId = (int) DB::table('configuracion')->insertGetId([
                'nombre_sistema'       => self::NOMBRE_EMPRESA,
                'color_principal'      => '#1e3a8a',
                'logo'                 => null,
                'favicon'              => null,
                'color_iconos_sidebar' => '#000000',
                'color_iconos_cards'   => '#000000',
                'color_boton_add'      => '#77bb41',
                'color_boton_save'     => '#77bb41',
                'color_boton_close'    => '#e32400',
            ]);
        }

        $forjaId = (int) DB::table('empresas')->insertGetId([
            'nombre'                => self::NOMBRE_EMPRESA,
            'id_configuracion'      => $configId,
            'empresa_propia'        => 1,
            'direccion'             => 'na',
            'rfc'                   => null,
            'correo'                => self::USER_EMAIL,
            'telefono'              => '0000000000',
            'regimen_fiscal'        => null,
            'email'                 => self::USER_EMAIL,
            'fecha'                 => now()->format('Y-m-d'),
            'id_tipo_empresa'       => 1,
            'requiere_unidad_gasto' => 0,
            'id_sat_regimen'        => null,
            'estatus'               => 1,
            'created_at'            => now(),
            'updated_at'            => now(),
        ]);

        return [$forjaId, true];
    }

    private function migrarOperadorIsaac(int $forjaId): array
    {
        $origen = DB::table('operadores')->where('id', self::OPERADOR_ORIGEN_ID)->first();
        if (!$origen) {
            $origen = DB::table('operadores')
                ->whereRaw('UPPER(TRIM(nombre)) = ?', [self::OPERADOR_NOMBRE_FALLBACK])
                ->whereNull('deleted_at')
                ->orderByDesc('id')
                ->first();
        }

        if (!$origen) {
            throw new \RuntimeException('No se encontró el operador origen ISAAC MENDEZ MENDOZA (ID ' . self::OPERADOR_ORIGEN_ID . ').');
        }

        $existente = DB::table('operadores')
            ->where('id_empresa', $forjaId)
            ->whereRaw('UPPER(TRIM(nombre)) = ?', [strtoupper(trim((string) $origen->nombre))])
            ->whereNull('deleted_at')
            ->first();

        if ($existente) {
            return [(int) $existente->id, false, (int) $origen->id];
        }

        $datos = (array) $origen;
        unset($datos['id'], $datos['deleted_at']);
        $datos['id_empresa'] = $forjaId;
        $datos['created_at'] = now();
        $datos['updated_at'] = now();

        $nuevoId = (int) DB::table('operadores')->insertGetId($datos);

        return [$nuevoId, true, (int) $origen->id];
    }

    private function asegurarUsuarioAdmin(int $forjaId): array
    {
        $user = User::where('email', self::USER_EMAIL)->first();
        $creado = false;

        if (!$user) {
            $user = new User();
            $user->name = 'Admin: ' . self::NOMBRE_EMPRESA;
            $user->email = self::USER_EMAIL;
            $user->password = Hash::make(self::USER_PASSWORD_TEMPORAL);
            $user->id_empresa = $forjaId;
            $user->id_cliente = 0;
            $user->es_admin = 0;
            $user->save();
            $creado = true;
        } else {
            $user->id_empresa = $forjaId;
            $user->save();
        }

        $rolAdmin = Role::where('name', 'Admin')->where('guard_name', 'web')->first();
        if ($rolAdmin && !$user->hasRole($rolAdmin)) {
            $user->assignRole($rolAdmin);
        }

        return [(int) $user->id, $creado];
    }

    private function inicializarConfiguracionContable(int $forjaId): int
    {
        if (!Schema::hasTable('cat_empresa_cuentas_config')) {
            return 0;
        }

        $plantillaGlobal = EmpresaCuentaConfig::whereNull('id_empresa')
            ->where('activo', true)
            ->get();

        $count = 0;
        foreach ($plantillaGlobal as $cfg) {
            EmpresaCuentaConfig::updateOrCreate(
                [
                    'id_empresa' => $forjaId,
                    'rol_clave'  => $cfg->rol_clave,
                ],
                [
                    'cuenta_contable_id' => $cfg->cuenta_contable_id,
                    'descripcion'        => str_replace('(Plantilla Global)', '(' . self::NOMBRE_EMPRESA . ')', (string) $cfg->descripcion),
                    'activo'             => true,
                ]
            );
            $count++;
        }

        return $count;
    }
}
