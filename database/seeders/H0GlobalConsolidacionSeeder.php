<?php

namespace Database\Seeders;

use App\Models\EmpresaCuentaConfig;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Seeder idempotente de consolidación de empresas propias hacia "h0global".
 *
 * - Crea la empresa "h0global" (empresa_propia = 1, requiere_unidad_gasto = 1) con su configuración.
 * - Vincula "h0global" con el cliente ID 13 (JOSEPH) en client_empresa.
 * - Consolida y deduplica equipos activos, operadores activos y bancos (agrupados por cuenta real)
 *   de todas las empresas propias existentes sin alterar ni eliminar registros históricos.
 * - Inicializa los saldos bancarios y la contabilidad estrictamente en $0.00, clonando el mapeo
 *   contable base desde cat_empresa_cuentas_config (plantilla global).
 */
class H0GlobalConsolidacionSeeder extends Seeder
{
    private const NOMBRE_EMPRESA = 'SITA';
    private const CLIENTE_ID = 13;

    public function run(): void
    {
        $resumen = DB::transaction(function () {
            // 1. Obtener empresas propias origen (excluyendo h0global si ya existe)
            $empresasOrigen = DB::table('empresas')
                ->where('empresa_propia', 1)
                ->where('estatus', 1)
                ->whereRaw('LOWER(TRIM(nombre)) != ?', [strtolower(self::NOMBRE_EMPRESA)])
                ->orderBy('id')
                ->get();

            $empresasOrigenIds = $empresasOrigen->pluck('id')->toArray();

            // 2. Crear o recuperar empresa h0global + su fila en configuracion
            $h0GlobalId = $this->asegurarEmpresaH0Global();

            // 3. Vincular cliente 13 en client_empresa
            $clienteVinculado = $this->vincularCliente($h0GlobalId, self::CLIENTE_ID);

            // 4. Consolidar equipos activos deduplicados
            $equiposStats = $this->consolidarEquipos($empresasOrigenIds, $h0GlobalId);

            // 5. Consolidar operadores activos deduplicados
            $operadoresStats = $this->consolidarOperadores($empresasOrigenIds, $h0GlobalId);

            // 6. Consolidar bancos agrupados por cuenta real con saldo inicial = 0
            $bancosStats = $this->consolidarBancos($empresasOrigenIds, $h0GlobalId);

            // 7. Inicializar mapeo contable base (sin pólizas ni movimientos -> contabilidad en 0)
            $cuentasConfigCreadas = $this->inicializarConfiguracionContable($h0GlobalId);

            return [
                'h0global_id'            => $h0GlobalId,
                'empresas_origen'        => $empresasOrigen->pluck('nombre', 'id')->toArray(),
                'cliente_13_vinculado'   => $clienteVinculado,
                'equipos'                => $equiposStats,
                'operadores'             => $operadoresStats,
                'bancos'                 => $bancosStats,
                'cuentas_config_creadas' => $cuentasConfigCreadas,
            ];
        });

        if ($this->command) {
            $this->command->info('=== Consolidación ' . self::NOMBRE_EMPRESA . ' completada ===');
            $this->command->line('Empresa ' . self::NOMBRE_EMPRESA . " ID: {$resumen['h0global_id']}");
            $this->command->line('Empresas propias origen: ' . implode(', ', array_map(
                fn ($id, $nombre) => "[{$id}] {$nombre}",
                array_keys($resumen['empresas_origen']),
                array_values($resumen['empresas_origen'])
            )));
            $this->command->line('Cliente 13 vinculado: ' . ($resumen['cliente_13_vinculado'] ? 'SÍ' : 'NO (cliente 13 no encontrado)'));
            $this->command->line("Equipos -> Origen activos: {$resumen['equipos']['origen']}, Únicos: {$resumen['equipos']['unicos']}, Insertados: {$resumen['equipos']['insertados']}, Total " . self::NOMBRE_EMPRESA . ": {$resumen['equipos']['total_destino']}");
            $this->command->line("Operadores -> Origen activos: {$resumen['operadores']['origen']}, Únicos: {$resumen['operadores']['unicos']}, Insertados: {$resumen['operadores']['insertados']}, Total " . self::NOMBRE_EMPRESA . ": {$resumen['operadores']['total_destino']}");
            $this->command->line("Bancos -> Origen: {$resumen['bancos']['origen']}, Cuentas únicas: {$resumen['bancos']['unicos']}, Insertados (saldo $0.00): {$resumen['bancos']['insertados']}, Total " . self::NOMBRE_EMPRESA . ": {$resumen['bancos']['total_destino']}");
            $this->command->line("Mapeo contable (cat_empresa_cuentas_config): {$resumen['cuentas_config_creadas']} roles configurados | Pólizas: 0 | Movimientos bancarios: 0");
        }
    }

    private function asegurarEmpresaH0Global(): int
    {
        $empresa = DB::table('empresas')
            ->whereRaw('LOWER(TRIM(nombre)) = ?', [strtolower(self::NOMBRE_EMPRESA)])
            ->first();

        if ($empresa) {
            DB::table('empresas')
                ->where('id', $empresa->id)
                ->update([
                    'empresa_propia'        => 1,
                    'requiere_unidad_gasto' => 1,
                    'id_tipo_empresa'       => 1,
                    'estatus'               => 1,
                    'updated_at'            => now(),
                ]);

            return (int) $empresa->id;
        }

        $configId = 0;
        if (Schema::hasTable('configuracion')) {
            // Crear siempre una fila dedicada en configuracion para no compartir id_configuracion
            // con otra empresa existente (ej. configuracion.id = 1 puede tener nombre_sistema = 'SITA').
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

        return (int) DB::table('empresas')->insertGetId([
            'nombre'                => self::NOMBRE_EMPRESA,
            'id_configuracion'      => $configId,
            'empresa_propia'        => 1,
            'direccion'             => 'ESTRELLA 8',
            'rfc'                   => 'SITA0000',
            'correo'                => strtolower(self::NOMBRE_EMPRESA) . '@gologi.local',
            'telefono'              => '0000000000',
            'regimen_fiscal'        => 'REGIMEN DE LEY',
            'fecha'                 => now()->toDateString(),
            'id_tipo_empresa'       => 1,
            'requiere_unidad_gasto' => 1,
            'estatus'               => 1,
            'created_at'            => now(),
            'updated_at'            => now(),
        ]);
    }

    private function vincularCliente(int $h0GlobalId, int $clientId): bool
    {
        $existeCliente = DB::table('clients')->where('id', $clientId)->exists();
        if (!$existeCliente || !Schema::hasTable('client_empresa')) {
            return false;
        }

        $yaVinculado = DB::table('client_empresa')
            ->where('id_client', $clientId)
            ->where('id_empresa', $h0GlobalId)
            ->exists();

        if (!$yaVinculado) {
            DB::table('client_empresa')->insert([
                'id_client'  => $clientId,
                'id_empresa' => $h0GlobalId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return true;
    }

    private function consolidarEquipos(array $empresasOrigenIds, int $h0GlobalId): array
    {
        if (empty($empresasOrigenIds)) {
            return ['origen' => 0, 'unicos' => 0, 'insertados' => 0, 'total_destino' => 0];
        }

        $equiposOrigen = DB::table('equipos')
            ->whereIn('id_empresa', $empresasOrigenIds)
            ->where('activo', 1)
            ->orderBy('id')
            ->get();

        // Agrupar por IMEI (si existe) o por id_equipo + tipo
        $grupos = [];
        foreach ($equiposOrigen as $eq) {
            $imei = trim((string) ($eq->imei ?? ''));
            $idEquipoNorm = strtoupper(trim((string) ($eq->id_equipo ?? '')));
            $tipoNorm = strtoupper(trim((string) ($eq->tipo ?? '')));

            $key = $imei !== ''
                ? 'IMEI:' . $imei
                : 'EQ:' . $idEquipoNorm . '|' . $tipoNorm;

            if (!isset($grupos[$key])) {
                $grupos[$key] = $eq;
            } else {
                if ($this->puntajeEquipo($eq) > $this->puntajeEquipo($grupos[$key])) {
                    $grupos[$key] = $eq;
                }
            }
        }

        // Existentes en h0global para idempotencia
        $existentes = DB::table('equipos')
            ->where('id_empresa', $h0GlobalId)
            ->get();

        $existentesImei = [];
        $existentesClave = [];
        foreach ($existentes as $ex) {
            $imeiEx = trim((string) ($ex->imei ?? ''));
            if ($imeiEx !== '') {
                $existentesImei[$imeiEx] = true;
            }
            $existentesClave[strtoupper(trim((string) ($ex->id_equipo ?? ''))) . '|' . strtoupper(trim((string) ($ex->tipo ?? '')))] = true;
        }

        $insertados = 0;
        foreach ($grupos as $eq) {
            $imei = trim((string) ($eq->imei ?? ''));
            $clave = strtoupper(trim((string) ($eq->id_equipo ?? ''))) . '|' . strtoupper(trim((string) ($eq->tipo ?? '')));

            if (($imei !== '' && isset($existentesImei[$imei])) || isset($existentesClave[$clave])) {
                continue;
            }

            DB::table('equipos')->insert([
                'tipo'                  => $eq->tipo,
                'activo'                => 1,
                'pies'                  => $eq->pies,
                'marca'                 => $eq->marca,
                'year'                  => $eq->year,
                'motor'                 => $eq->motor,
                'num_serie'             => $eq->num_serie,
                'modelo'                => $eq->modelo,
                'acceso'                => $eq->acceso,
                'tarjeta_circulacion'   => $eq->tarjeta_circulacion,
                'poliza_seguro'         => $eq->poliza_seguro,
                'folio'                 => $eq->folio,
                'fecha'                 => $eq->fecha,
                'id_equipo'             => $eq->id_equipo,
                'placas'                => $eq->placas,
                'imei'                  => $eq->imei,
                'id_empresa'            => $h0GlobalId,
                'gps_company_id'        => $eq->gps_company_id,
                'usar_config_global'    => $eq->usar_config_global ?? 1,
                'carga_diesel_al_final' => $eq->carga_diesel_al_final ?? 0,
                'credenciales_gps'      => $eq->credenciales_gps,
                'user_id'               => $eq->user_id,
                'created_at'            => now(),
                'updated_at'            => now(),
            ]);

            if ($imei !== '') {
                $existentesImei[$imei] = true;
            }
            $existentesClave[$clave] = true;
            $insertados++;
        }

        $totalDestino = DB::table('equipos')->where('id_empresa', $h0GlobalId)->count();

        return [
            'origen'        => $equiposOrigen->count(),
            'unicos'        => count($grupos),
            'insertados'    => $insertados,
            'total_destino' => $totalDestino,
        ];
    }

    private function puntajeEquipo(object $eq): int
    {
        $score = 0;
        foreach (['placas', 'imei', 'gps_company_id', 'marca', 'modelo', 'num_serie', 'year', 'motor', 'tarjeta_circulacion', 'poliza_seguro'] as $col) {
            if (!empty($eq->{$col})) {
                $score++;
            }
        }
        return $score;
    }

    private function consolidarOperadores(array $empresasOrigenIds, int $h0GlobalId): array
    {
        if (empty($empresasOrigenIds)) {
            return ['origen' => 0, 'unicos' => 0, 'insertados' => 0, 'total_destino' => 0];
        }

        $operadoresOrigen = DB::table('operadores')
            ->whereIn('id_empresa', $empresasOrigenIds)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get();

        // Primero agrupar por nombre normalizado y luego fusionar por CURP válida
        $porNombre = [];
        foreach ($operadoresOrigen as $op) {
            $nomNorm = $this->normalizarTexto((string) ($op->nombre ?? ''));
            if ($nomNorm === '') {
                continue;
            }

            if (!isset($porNombre[$nomNorm])) {
                $porNombre[$nomNorm] = $op;
            } else {
                if ($this->puntajeOperador($op) > $this->puntajeOperador($porNombre[$nomNorm])) {
                    $porNombre[$nomNorm] = $op;
                }
            }
        }

        $unicos = [];
        $porCurp = [];
        foreach ($porNombre as $nomNorm => $op) {
            $curp = strtoupper(trim((string) ($op->curp ?? '')));
            if (strlen($curp) >= 10) {
                if (isset($porCurp[$curp])) {
                    $idxPrev = $porCurp[$curp];
                    if ($this->puntajeOperador($op) > $this->puntajeOperador($unicos[$idxPrev])) {
                        $unicos[$idxPrev] = $op;
                    }
                    continue;
                }
                $porCurp[$curp] = count($unicos);
            }
            $unicos[] = $op;
        }

        // Existentes en h0global para idempotencia
        $existentes = DB::table('operadores')
            ->where('id_empresa', $h0GlobalId)
            ->whereNull('deleted_at')
            ->get();

        $existentesCurp = [];
        $existentesNom = [];
        foreach ($existentes as $ex) {
            $c = strtoupper(trim((string) ($ex->curp ?? '')));
            if (strlen($c) >= 10) {
                $existentesCurp[$c] = true;
            }
            $existentesNom[$this->normalizarTexto((string) ($ex->nombre ?? ''))] = true;
        }

        $insertados = 0;
        foreach ($unicos as $op) {
            $curp = strtoupper(trim((string) ($op->curp ?? '')));
            $nomNorm = $this->normalizarTexto((string) ($op->nombre ?? ''));

            if ((strlen($curp) >= 10 && isset($existentesCurp[$curp])) || isset($existentesNom[$nomNorm])) {
                continue;
            }

            DB::table('operadores')->insert([
                'nombre'                => trim((string) $op->nombre),
                'domicilio'             => $op->domicilio,
                'fecha_nacimiento'      => $op->fecha_nacimiento,
                'comprobante_domicilio' => $op->comprobante_domicilio,
                'ine'                   => $op->ine,
                'cedula_fiscal'         => $op->cedula_fiscal,
                'licencia_conducir'     => $op->licencia_conducir,
                'acceso'                => $op->acceso,
                'correo'                => $op->correo,
                'telefono'              => $op->telefono,
                'tipo_sangre'           => $op->tipo_sangre,
                'nss'                   => $op->nss,
                'recomendacion'         => $op->recomendacion,
                'foto'                  => $op->foto,
                'curp'                  => $op->curp,
                'id_empresa'            => $h0GlobalId,
                'created_at'            => now(),
                'updated_at'            => now(),
            ]);

            if (strlen($curp) >= 10) {
                $existentesCurp[$curp] = true;
            }
            $existentesNom[$nomNorm] = true;
            $insertados++;
        }

        $totalDestino = DB::table('operadores')
            ->where('id_empresa', $h0GlobalId)
            ->whereNull('deleted_at')
            ->count();

        return [
            'origen'        => $operadoresOrigen->count(),
            'unicos'        => count($unicos),
            'insertados'    => $insertados,
            'total_destino' => $totalDestino,
        ];
    }

    private function puntajeOperador(object $op): int
    {
        $score = 0;
        if (!empty($op->curp) && strlen(trim((string) $op->curp)) >= 10) {
            $score += 5;
        }
        foreach (['nss', 'telefono', 'domicilio', 'fecha_nacimiento', 'ine', 'licencia_conducir', 'cedula_fiscal', 'comprobante_domicilio', 'foto', 'correo'] as $col) {
            if (!empty($op->{$col})) {
                $score++;
            }
        }
        return $score;
    }

    private function consolidarBancos(array $empresasOrigenIds, int $h0GlobalId): array
    {
        if (empty($empresasOrigenIds)) {
            return ['origen' => 0, 'unicos' => 0, 'insertados' => 0, 'total_destino' => 0];
        }

        $bancosOrigen = DB::table('bancos')
            ->whereIn('id_empresa', $empresasOrigenIds)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get();

        $grupos = [];
        foreach ($bancosOrigen as $banco) {
            $clave = $this->resolverClaveCuentaBancaria($banco);

            if (!isset($grupos[$clave])) {
                $grupos[$clave] = $banco;
            } else {
                if ($this->puntajeBanco($banco) > $this->puntajeBanco($grupos[$clave])) {
                    $grupos[$clave] = $banco;
                }
            }
        }

        // Existentes en h0global para idempotencia
        $existentes = DB::table('bancos')
            ->where('id_empresa', $h0GlobalId)
            ->whereNull('deleted_at')
            ->get();

        $existentesClaves = [];
        foreach ($existentes as $ex) {
            $existentesClaves[$this->resolverClaveCuentaBancaria($ex)] = $ex;
        }

        $insertados = 0;
        foreach ($grupos as $clave => $banco) {
            $esCata = ($clave === 'CATA_1238469344');
            $nombreBanco = $esCata ? 'BANORTE' : trim((string) $banco->nombre_banco);
            $catBancoDestinoId = $this->asegurarCatBancoEnEmpresa($banco->cat_banco_id, $nombreBanco, $h0GlobalId);

            if (isset($existentesClaves[$clave])) {
                $existente = $existentesClaves[$clave];
                if ($catBancoDestinoId && (int) ($existente->cat_banco_id ?? 0) !== $catBancoDestinoId) {
                    DB::table('bancos')
                        ->where('id', $existente->id)
                        ->update([
                            'cat_banco_id' => $catBancoDestinoId,
                            'updated_at'   => now(),
                        ]);
                }
                continue;
            }

            DB::table('bancos')->insert([
                'cat_banco_id'        => $catBancoDestinoId,
                'nombre_banco'        => $nombreBanco,
                'nombre_beneficiario' => $esCata ? 'CATALINA CASTAÑEDA REYES' : trim((string) $banco->nombre_beneficiario),
                'cuenta_bancaria'     => $esCata ? '1238469344' : trim((string) $banco->cuenta_bancaria),
                'clabe'               => $esCata ? '072180012384693448' : trim((string) $banco->clabe),
                'saldo_inicial'       => 0,
                'saldo'               => 0,
                'inicial_saldo'       => 0,
                'moneda'              => $banco->moneda ?: 'MXN',
                'tipo'                => $banco->tipo,
                'id_empresa'          => $h0GlobalId,
                'estado'              => 1,
                'banco_1'             => $banco->banco_1 ?? 0,
                'cuenta_global'       => $esCata ? 1 : (int) ($banco->cuenta_global ?? 0),
                'created_at'          => now(),
                'updated_at'          => now(),
            ]);

            $existentesClaves[$clave] = (object) ['cat_banco_id' => $catBancoDestinoId];
            $insertados++;
        }

        // Asegurar que cualquier cuenta restante de la empresa destino también tenga su cat_banco propio
        $cuentasDestino = DB::table('bancos')
            ->where('id_empresa', $h0GlobalId)
            ->whereNull('deleted_at')
            ->get();

        foreach ($cuentasDestino as $cuentaDest) {
            $catDestino = $this->asegurarCatBancoEnEmpresa($cuentaDest->cat_banco_id, (string) $cuentaDest->nombre_banco, $h0GlobalId);
            if ($catDestino && (int) ($cuentaDest->cat_banco_id ?? 0) !== $catDestino) {
                DB::table('bancos')
                    ->where('id', $cuentaDest->id)
                    ->update([
                        'cat_banco_id' => $catDestino,
                        'updated_at'   => now(),
                    ]);
            }
        }

        $totalDestino = $cuentasDestino->count();

        return [
            'origen'        => $bancosOrigen->count(),
            'unicos'        => count($grupos),
            'insertados'    => $insertados,
            'total_destino' => $totalDestino,
        ];
    }

    /**
     * Clona o reutiliza de forma idempotente el registro en cat_bancos para la empresa destino.
     */
    private function asegurarCatBancoEnEmpresa($catBancoOrigenId, string $nombreFallback, int $h0GlobalId): ?int
    {
        $origen = !empty($catBancoOrigenId)
            ? DB::table('cat_bancos')->where('id', $catBancoOrigenId)->first()
            : null;

        if ($origen && (int) ($origen->id_empresa ?? 0) === $h0GlobalId) {
            return (int) $origen->id;
        }

        $nombre = trim((string) ($origen->nombre ?? $nombreFallback));
        if ($nombre === '') {
            return $catBancoOrigenId ? (int) $catBancoOrigenId : null;
        }

        $existente = DB::table('cat_bancos')
            ->where('id_empresa', $h0GlobalId)
            ->whereRaw('UPPER(TRIM(nombre)) = ?', [mb_strtoupper($nombre)])
            ->first();

        if ($existente) {
            return (int) $existente->id;
        }

        $codigoBase = strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string) ($origen->codigo ?? substr($nombre, 0, 6))));
        if ($codigoBase === '') {
            $codigoBase = 'BCO';
        }
        $sufijoEmpresa = '-' . $h0GlobalId;
        $codigoCandidato = substr($codigoBase, 0, 20 - strlen($sufijoEmpresa)) . $sufijoEmpresa;
        $contadorCodigo = 2;
        while (DB::table('cat_bancos')->where('codigo', $codigoCandidato)->exists()) {
            $sufijoExtra = '-' . $h0GlobalId . '-' . $contadorCodigo;
            $codigoCandidato = substr($codigoBase, 0, 20 - strlen($sufijoExtra)) . $sufijoExtra;
            $contadorCodigo++;
        }

        return (int) DB::table('cat_bancos')->insertGetId([
            'nombre'           => $nombre,
            'codigo'           => $codigoCandidato,
            'razon_social'     => $origen->razon_social ?? $nombre,
            'logo'             => $origen->logo ?? null,
            'color'            => $origen->color ?? '#1e293b',
            'color_secundario' => $origen->color_secundario ?? '#334155',
            'moneda'           => $origen->moneda ?? 'MXN',
            'pais'             => $origen->pais ?? 'MX',
            'activo'           => 1,
            'orden'            => $origen->orden ?? 0,
            'id_empresa'       => $h0GlobalId,
            'created_at'       => now(),
            'updated_at'       => now(),
        ]);
    }

    private function resolverClaveCuentaBancaria(object $banco): string
    {
        $cuentaDig = preg_replace('/\D+/', '', (string) ($banco->cuenta_bancaria ?? ''));
        $clabeDig = preg_replace('/\D+/', '', (string) ($banco->clabe ?? ''));
        $benefNorm = $this->normalizarTexto((string) ($banco->nombre_beneficiario ?? ''));
        $bancoNorm = $this->normalizarTexto((string) ($banco->nombre_banco ?? ''));

        // Unificación de la cuenta real de Catalina Castañeda (Banorte Cata)
        if (
            str_starts_with($cuentaDig, '1238469344')
            || str_contains($clabeDig, '1238469344')
            || str_contains($clabeDig, '123844693448')
            || (str_contains($bancoNorm, 'BANORTE') && str_contains($benefNorm, 'CATA'))
        ) {
            return 'CATA_1238469344';
        }

        if ($cuentaDig !== '') {
            return 'CTA:' . $cuentaDig;
        }

        if ($clabeDig !== '') {
            return 'CLABE:' . $clabeDig;
        }

        return 'NOM:' . $bancoNorm . '|' . $benefNorm;
    }

    private function puntajeBanco(object $banco): int
    {
        $score = 0;
        $clabeDig = preg_replace('/\D+/', '', (string) ($banco->clabe ?? ''));
        if (strlen($clabeDig) === 18) {
            $score += 4;
        }
        if (!empty($banco->tipo)) {
            $score += 2;
        }
        if (!empty($banco->cat_banco_id)) {
            $score += 2;
        }
        if ((int) ($banco->cuenta_global ?? 0) === 1) {
            $score += 1;
        }
        return $score;
    }

    private function inicializarConfiguracionContable(int $h0GlobalId): int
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
                    'id_empresa' => $h0GlobalId,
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

    private function normalizarTexto(string $texto): string
    {
        $sinAcentos = Str::ascii($texto);
        $limpio = preg_replace('/\s+/', ' ', strtoupper(trim($sinAcentos)));
        return $limpio ?? '';
    }
}
