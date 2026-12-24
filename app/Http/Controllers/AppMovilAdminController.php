<?php

namespace App\Http\Controllers;

use App\Models\BitacoraViajeOperador;
use App\Models\Asignaciones;
use App\Models\coordenadashistorial;
use App\Models\Gasto;
use App\Models\GastosOperadores;
use App\Models\Cotizaciones;
use App\Models\DocumCotizacion;
use App\Http\Requests\VincularOperadorAppRequest;
use App\Services\GastosService;
use App\Services\OperadorService;
use App\Models\Configuracion;
use App\Models\GlobalConfig;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use Carbon\Carbon;

class AppMovilAdminController extends Controller
{
    protected $gastosService;
    protected OperadorService $operadorService;

    public function __construct(GastosService $gastosService, OperadorService $operadorService)
    {
        $this->middleware('auth');
        $this->middleware(function ($request, $next) {
            $user = auth()->user();
            if (!$user || ((int) $user->es_admin !== 1 && !$user->can('app-admin-movil'))) {
                abort(403, 'No autorizado para administrar la App Móvil.');
            }

            return $next($request);
        });
        $this->gastosService = $gastosService;
        $this->operadorService = $operadorService;
    }

    public function index(Request $request)
    {
        $query = BitacoraViajeOperador::with(['Asignacion.Operador', 'Asignacion.Contenedor.Cotizacion']);

        if (auth()->user()->es_admin !== 1) {
            $idEmpresa = auth()->user()->id_empresa;
            $query->whereHas('Asignacion', function($q) use ($idEmpresa) {
                $q->where('id_empresa', $idEmpresa);
            });
        }

        if ($request->filled('buscar')) {
            $buscar = $request->input('buscar');
            $query->where(function($q) use ($buscar) {
                $q->whereHas('Asignacion.Operador', function($q2) use ($buscar) {
                    $q2->where('nombre', 'like', "%{$buscar}%");
                })->orWhereHas('Asignacion.Contenedor', function($q2) use ($buscar) {
                    $q2->where('num_contenedor', 'like', "%{$buscar}%");
                });
            });
        }

        $bitacoras = $query->orderBy('created_at', 'desc')->paginate(15);
        $configuracion = auth()->user()->Empresa->Configuracion ?? Configuracion::first();

        // 1. Configuración de Documentos del Operador
        $configDocs = GlobalConfig::where('key', 'documentos_operador')->first();
        $documentosSeleccionados = [];
        if ($configDocs && !empty($configDocs->value)) {
            $decoded = json_decode($configDocs->value, true);
            if (is_array($decoded)) {
                $documentosSeleccionados = $decoded;
            }
        } else {
            $documentosSeleccionados = ['doda', 'boleta_liberacion', 'carta_porte'];
        }

        // Catálogo de Documentos disponibles (Sección Documentación de Cotizaciones)
        $documentosDisponibles = [
            'doc_ccp' => [
                'label' => 'Formato CCP',
                'descripcion' => 'Complemento Carta Porte del contenedor',
                'icono' => 'fa-file-alt'
            ],
            'boleta_liberacion' => [
                'label' => 'Boleta de Liberación',
                'descripcion' => 'Boleta que autoriza la liberación del contenedor',
                'icono' => 'fa-file-signature'
            ],
            'doda' => [
                'label' => 'DODA',
                'descripcion' => 'Documento de Operación para Despacho Aduanero',
                'icono' => 'fa-file-invoice'
            ],
            'carta_porte' => [
                'label' => 'Carta Porte (PDF)',
                'descripcion' => 'Comprobante y carta de porte en formato PDF',
                'icono' => 'fa-file-pdf'
            ],
            'carta_porte_xml' => [
                'label' => 'Carta Porte (XML)',
                'descripcion' => 'Archivo XML fiscal de la carta de porte',
                'icono' => 'fa-file-code'
            ],
            'boleta_vacio' => [
                'label' => 'Prealta - Boleta de Vacío',
                'descripcion' => 'Comprobante de devolución o recepción de vacío',
                'icono' => 'fa-box-open'
            ],
            'doc_eir' => [
                'label' => 'EIR - Comprobante de Vacío',
                'descripcion' => 'Equipment Interchange Receipt / Comprobante de vacío',
                'icono' => 'fa-clipboard-check'
            ],
            'evidencia_descarga' => [
                'label' => 'Evidencia de Descarga',
                'descripcion' => 'Comprobante / foto de entrega en destino',
                'icono' => 'fa-check-circle'
            ],
            'comprobante_pago_pdf' => [
                'label' => 'Complemento de Pago (PDF)',
                'descripcion' => 'Comprobante fiscal de complemento de pago en PDF',
                'icono' => 'fa-file-invoice-dollar'
            ],
            'comprobante_pago_xml' => [
                'label' => 'Complemento de Pago (XML)',
                'descripcion' => 'Archivo XML fiscal del complemento de pago',
                'icono' => 'fa-file-code'
            ],
            'boleta_patio' => [
                'label' => 'Boleta de Patio',
                'descripcion' => 'Documento / evidencia de ingreso o maniobra en patio',
                'icono' => 'fa-warehouse'
            ],
            'cima' => [
                'label' => 'Documento CIMA',
                'descripcion' => 'Documento de maniobra o autorización CIMA',
                'icono' => 'fa-file-contract'
            ],
        ];

        // 2. Configuración de Tiempo de Notificación de Captura de Gastos
        $configNotif = GlobalConfig::where('key', 'tiempo_notificacion_captura_gastos')->first();
        $notifDia = '6'; // Default: Sábado
        $notifHora = '10:00'; // Default: 10:00 AM
        if ($configNotif && !empty($configNotif->value)) {
            $parts = explode(' ', trim($configNotif->value));
            if (count($parts) >= 2) {
                $notifDia = $parts[0];
                $notifHora = $parts[1];
            } elseif (count($parts) == 1) {
                if (str_contains($parts[0], ':')) {
                    $notifHora = $parts[0];
                } else {
                    $notifDia = $parts[0];
                }
            }
        }

        $diasSemana = [
            '1' => 'Lunes',
            '2' => 'Martes',
            '3' => 'Miércoles',
            '4' => 'Jueves',
            '5' => 'Viernes',
            '6' => 'Sábado',
            '7' => 'Domingo',
        ];

        // 3. Todas las configuraciones globales
        $todasLasConfigs = GlobalConfig::orderBy('key', 'asc')->get();

        // 4. Logs de la App Móvil (almacenados en storage/logs/app_movil/)
        $logDir = storage_path('logs/app_movil');
        $availableDates = [];
        if (file_exists($logDir)) {
            $files = glob($logDir . '/app_logs_*.json');
            foreach ($files as $f) {
                if (preg_match('/app_logs_(\d{4}-\d{2}-\d{2})\.json$/', $f, $matches)) {
                    $availableDates[] = $matches[1];
                }
            }
            rsort($availableDates);
        }

        $selectedLogDate = $request->input('log_fecha', !empty($availableDates) ? $availableDates[0] : Carbon::now()->format('Y-m-d'));
        $logBusqueda = $request->input('log_buscar', '');
        $logNivel = $request->input('log_nivel', '');

        $appLogs = [];
        $totalLogsDia = 0;
        $totalErrorsDia = 0;
        $totalHttpDia = 0;

        $logFilePath = $logDir . "/app_logs_{$selectedLogDate}.json";
        if (file_exists($logFilePath)) {
            $rawLogs = json_decode(file_get_contents($logFilePath), true) ?: [];
            $totalLogsDia = count($rawLogs);

            foreach ($rawLogs as $l) {
                if (($l['level'] ?? '') === 'ERROR' || !empty($l['error'])) {
                    $totalErrorsDia++;
                }
                if (($l['level'] ?? '') === 'HTTP') {
                    $totalHttpDia++;
                }
            }

            // Mostrar los más recientes primero
            $rawLogs = array_reverse($rawLogs);

            // Filtrar
            foreach ($rawLogs as $logItem) {
                if ($logNivel && ($logItem['level'] ?? '') !== $logNivel) {
                    continue;
                }
                if ($logBusqueda) {
                    $haystack = strtolower(json_encode($logItem));
                    if (!str_contains($haystack, strtolower($logBusqueda))) {
                        continue;
                    }
                }
                $appLogs[] = $logItem;
            }
        }

        // 5. Vinculación de Operadores Multi-Empresa con Usuarios App Móvil
        $buscarVinculo = $request->input('buscar_vinculo', '');
        $datosVinculacion = $this->operadorService->getDatosVinculacionAppMovil(auth()->user(), $buscarVinculo);
        $operadoresSinVincular = $datosVinculacion['operadoresSinVincular'];
        $usuariosAppMovil = $datosVinculacion['usuariosAppMovil'];
        $vinculosOperadores = $datosVinculacion['vinculosOperadores'];
        $totalOperadoresSinVincular = $datosVinculacion['totalOperadoresSinVincular'];

        return view('app_movil_admin.index', compact(
            'bitacoras',
            'configuracion',
            'documentosSeleccionados',
            'documentosDisponibles',
            'notifDia',
            'notifHora',
            'diasSemana',
            'todasLasConfigs',
            'availableDates',
            'selectedLogDate',
            'logBusqueda',
            'logNivel',
            'appLogs',
            'totalLogsDia',
            'totalErrorsDia',
            'totalHttpDia',
            'buscarVinculo',
            'operadoresSinVincular',
            'usuariosAppMovil',
            'vinculosOperadores',
            'totalOperadoresSinVincular'
        ));
    }

    public function create()
    {
        // Solo asignaciones que no tengan bitacora registrada
        $queryAsignaciones = Asignaciones::whereNotExists(function($query) {
            $query->select(DB::raw(1))
                  ->from('bitacora_viajes_operadores')
                  ->whereRaw('bitacora_viajes_operadores.id_asignacion = asignaciones.id');
        });

        if (auth()->user()->es_admin !== 1) {
            $queryAsignaciones->where('id_empresa', auth()->user()->id_empresa);
        }

        $asignaciones = $queryAsignaciones->with(['Operador', 'Contenedor'])
        ->orderBy('created_at', 'desc')
        ->limit(100)
        ->get();

        $configuracion = auth()->user()->Empresa->Configuracion ?? Configuracion::first();
        return view('app_movil_admin.create', compact('asignaciones', 'configuracion'));
    }

    public function store(Request $request)
    {
        $request->validate([
            'id_asignacion' => 'required|exists:asignaciones,id'
        ]);

        $asignacion = Asignaciones::find($request->id_asignacion);

        $bitacora = BitacoraViajeOperador::create([
            'id_asignacion' => $asignacion->id,
            'id_operador'   => $asignacion->id_operador,
            'viaje_iniciado' => Carbon::now()
        ]);

        Session::flash('success', 'Registro de Bitácora creado con éxito.');
        return redirect()->route('app-movil-admin.edit', $bitacora->id);
    }

    public function edit($id)
    {
        $bitacora = BitacoraViajeOperador::with(['Asignacion.Operador', 'Asignacion.Contenedor.Cotizacion'])->findOrFail($id);
        $configuracion = auth()->user()->Empresa->Configuracion ?? Configuracion::first();

        // Verificar si existen gastos pagados o pagados parcialmente asociados a esta asignación
        $idAsignacion = $bitacora->id_asignacion;
        $dieselPagado = $this->verificarGastoPagado($idAsignacion, 'Diesel');
        $ureaPagada = $this->verificarGastoPagado($idAsignacion, 'Urea');

        return view('app_movil_admin.edit', compact('bitacora', 'configuracion', 'dieselPagado', 'ureaPagada'));
    }

    private function verificarGastoPagado(int $idAsignacion, string $tipoConcepto): bool
    {
        $idContenedor = Asignaciones::where('id', $idAsignacion)->value('id_contenedor');
        $idCotizacion = $idContenedor ? DocumCotizacion::where('id', $idContenedor)->value('id_cotizacion') : null;

        return Gasto::withTrashed()->where(function($q) use ($idAsignacion, $tipoConcepto) {
                $q->where(function($q2) use ($idAsignacion, $tipoConcepto) {
                    $q2->where('origen_legacy_id', $idAsignacion)
                       ->where('origen_legacy', 'like', 'asignacion_planeacion%')
                       ->where('concepto', 'like', "%{$tipoConcepto}%");
                })->orWhereHas('vinculos', function($q2) use ($idAsignacion) {
                    $q2->where('tipo_vinculo', 'asignacion')
                       ->where('vinculable_type', Asignaciones::class)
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

    public function update(Request $request, $id)
    {
        $bitacora = BitacoraViajeOperador::findOrFail($id);
        $asignacion = Asignaciones::find($bitacora->id_asignacion);
        
        $request->validate([
            'latitud'             => 'nullable|numeric',
            'longitud'            => 'nullable|numeric',
            'fecha_carga_diesel'  => 'nullable|date',
            'fecha_carga_urea'    => 'nullable|date',
            'viaje_iniciado'      => 'nullable|date',
            'latitud_carga'       => 'nullable|numeric',
            'longitud_carga'      => 'nullable|numeric',
            'latitud_apertura'    => 'nullable|numeric',
            'longitud_apertura'   => 'nullable|numeric',
            'apertura_contenedor' => 'nullable|date',
            'viaje_finalizado'    => 'nullable|date',
            'latitud_fin'         => 'nullable|numeric',
            'longitud_fin'        => 'nullable|numeric',
            'litros'              => 'nullable|numeric|min:0|max:5000',
            'costo'               => 'nullable|numeric|min:0|max:100000',
            'litros_urea'         => 'nullable|numeric|min:0|max:1000',
            'costo_urea'          => 'nullable|numeric|min:0|max:50000',
            'odometro'            => 'nullable|numeric|min:0',
        ], [
            'costo.max'           => 'El costo total de diésel no puede exceder $100,000.00 MXN.',
            'costo.min'           => 'El costo de diésel no puede ser negativo.',
            'costo_urea.max'      => 'El costo total de urea no puede exceder $50,000.00 MXN.',
            'costo_urea.min'      => 'El costo de urea no puede ser negativo.',
            'litros.max'          => 'Los litros de diésel no pueden exceder 5,000 L.',
            'litros.min'          => 'Los litros de diésel no pueden ser negativos.',
            'litros_urea.max'     => 'Los litros de urea no pueden exceder 1,000 L.',
            'litros_urea.min'     => 'Los litros de urea no pueden ser negativos.',
        ]);

        $litrosDieselCheck = $request->filled('litros') ? floatval($request->litros) : floatval($bitacora->litros);
        $costoDieselCheck = $request->filled('costo') ? floatval($request->costo) : floatval($bitacora->costo);

        if ($litrosDieselCheck > 0 && $costoDieselCheck > 0) {
            $precioPorLitroDiesel = $costoDieselCheck / $litrosDieselCheck;
            if ($precioPorLitroDiesel > 60 || $precioPorLitroDiesel < 5) {
                return redirect()->back()
                    ->withInput()
                    ->withErrors(['costo' => "El costo por litro de diésel (\$" . number_format($precioPorLitroDiesel, 2) . "/L) está fuera del rango permitido (\$5.00 a \$60.00 por litro). Verifique los litros y el costo ingresado."]);
            }
        }

        $litrosUreaCheck = $request->filled('litros_urea') ? floatval($request->litros_urea) : floatval($bitacora->litros_urea);
        $costoUreaCheck = $request->filled('costo_urea') ? floatval($request->costo_urea) : floatval($bitacora->costo_urea);

        if ($litrosUreaCheck > 0 && $costoUreaCheck > 0) {
            $precioPorLitroUrea = $costoUreaCheck / $litrosUreaCheck;
            if ($precioPorLitroUrea > 60 || $precioPorLitroUrea < 2) {
                return redirect()->back()
                    ->withInput()
                    ->withErrors(['costo_urea' => "El costo por litro de urea (\$" . number_format($precioPorLitroUrea, 2) . "/L) está fuera del rango permitido (\$2.00 a \$60.00 por litro). Verifique los litros y el costo ingresado."]);
            }
        }

        $idAsignacion = $bitacora->id_asignacion;

        // Comprobación de gastos pagados
        $dieselPagadoExistente = $this->verificarGastoPagado($idAsignacion, 'Diesel');
        $ureaPagadaExistente = $this->verificarGastoPagado($idAsignacion, 'Urea');

        // Guardar coordenadas de historial si cambiaron y fueron especificadas
        if ($request->filled('latitud') && $request->filled('longitud')) {
            if ($bitacora->latitud != $request->latitud || $bitacora->longitud != $request->longitud) {
                coordenadashistorial::create([
                    'latitud' => $request->latitud,
                    'longitud' => $request->longitud,
                    'registrado_en' => Carbon::now(),
                    'ubicacionable_id' => $asignacion->id_camion,
                    'ubicacionable_type' => 'App\Models\Equipo',
                    'tipo' => 'OperadorMovil'
                ]);
            }
        }

        if ($request->filled('latitud_carga') && $request->filled('longitud_carga')) {
            if ($bitacora->latitud_carga != $request->latitud_carga || $bitacora->longitud_carga != $request->longitud_carga) {
                coordenadashistorial::create([
                    'latitud' => $request->latitud_carga,
                    'longitud' => $request->longitud_carga,
                    'registrado_en' => Carbon::now(),
                    'ubicacionable_id' => $asignacion->id_camion,
                    'ubicacionable_type' => 'App\Models\Equipo',
                    'tipo' => 'OperadorMovil'
                ]);
            }
        }

        if ($request->filled('latitud_apertura') && $request->filled('longitud_apertura')) {
            if ($bitacora->latitud_apertura != $request->latitud_apertura || $bitacora->longitud_apertura != $request->longitud_apertura) {
                coordenadashistorial::create([
                    'latitud' => $request->latitud_apertura,
                    'longitud' => $request->longitud_apertura,
                    'registrado_en' => Carbon::now(),
                    'ubicacionable_id' => $asignacion->id_camion,
                    'ubicacionable_type' => 'App\Models\Equipo',
                    'tipo' => 'OperadorMovil'
                ]);
            }
        }

        // Lógica de imágenes
        $path = public_path('/uploads/diesel/' . $idAsignacion);
        if (!file_exists($path)) {
            mkdir($path, 0777, true);
        }

        // Helper para decodificar evidencias existentes (JSON array o string simple)
        $decodificarEvidencias = static function ($valor): array {
            if (empty($valor)) {
                return [];
            }
            if (is_array($valor)) {
                return array_values(array_filter($valor));
            }
            $decoded = json_decode((string) $valor, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return array_values(array_filter($decoded));
            }

            return [trim((string) $valor)];
        };

        // Anexar / Eliminar Comprobantes Diésel (soporta selección múltiple y conserva los existentes)
        $comprobantesDiesel = $decodificarEvidencias($bitacora->comprobante);
        $eliminoDiesel = false;
        if ($request->filled('eliminar_comprobante_diesel')) {
            if ($dieselPagadoExistente && !$request->filled('forzar_pago_diesel')) {
                return redirect()->back()->withInput()->withErrors(['costo' => 'El gasto de Diesel ya se encuentra pagado y no se pueden eliminar tickets a menos que se fuerce la acción.']);
            }
            $eliminar = (array) $request->input('eliminar_comprobante_diesel', []);
            $comprobantesDiesel = array_values(array_filter($comprobantesDiesel, fn ($f) => !in_array($f, $eliminar, true)));
            $eliminoDiesel = true;
        }
        if ($request->hasFile('comprobante_diesel_file')) {
            $filesDiesel = $request->file('comprobante_diesel_file');
            $filesDiesel = is_array($filesDiesel) ? $filesDiesel : [$filesDiesel];
            foreach ($filesDiesel as $file) {
                if (!$file || !$file->isValid()) {
                    continue;
                }
                $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
                $fileSuffix = uniqid() . '_diesel_admin.' . $ext;
                $file->move($path, $fileSuffix);
                $comprobantesDiesel[] = 'uploads/diesel/' . $idAsignacion . '/' . $fileSuffix;
            }
        }
        $fileName = !empty($comprobantesDiesel) ? json_encode(array_values($comprobantesDiesel), JSON_UNESCAPED_SLASHES) : null;

        // Anexar / Eliminar Comprobantes Urea (soporta selección múltiple y conserva los existentes)
        $comprobantesUrea = $decodificarEvidencias($bitacora->comprobante_urea);
        $eliminoUrea = false;
        if ($request->filled('eliminar_comprobante_urea')) {
            if ($ureaPagadaExistente && !$request->filled('forzar_pago_urea')) {
                return redirect()->back()->withInput()->withErrors(['costo_urea' => 'El gasto de Urea ya se encuentra pagado y no se pueden eliminar tickets a menos que se fuerce la acción.']);
            }
            $eliminar = (array) $request->input('eliminar_comprobante_urea', []);
            $comprobantesUrea = array_values(array_filter($comprobantesUrea, fn ($f) => !in_array($f, $eliminar, true)));
            $eliminoUrea = true;
        }
        if ($request->hasFile('comprobante_urea_file')) {
            $filesUrea = $request->file('comprobante_urea_file');
            $filesUrea = is_array($filesUrea) ? $filesUrea : [$filesUrea];
            foreach ($filesUrea as $file) {
                if (!$file || !$file->isValid()) {
                    continue;
                }
                $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
                $fileSuffix = uniqid() . '_urea_admin.' . $ext;
                $file->move($path, $fileSuffix);
                $comprobantesUrea[] = 'uploads/diesel/' . $idAsignacion . '/' . $fileSuffix;
            }
        }
        $ureaFileName = !empty($comprobantesUrea) ? json_encode(array_values($comprobantesUrea), JSON_UNESCAPED_SLASHES) : null;

        // Reemplazar / Agregar Fotos de Carga
        $fotosCarga = json_decode($bitacora->fotos_carga, true) ?: [];
        if ($request->hasFile('fotos_carga_files')) {
            $pathCarga = public_path('/uploads/carga_contenedor/' . $idAsignacion);
            if (!file_exists($pathCarga)) {
                mkdir($pathCarga, 0777, true);
            }
            foreach ($request->file('fotos_carga_files') as $file) {
                $fileSuffix = uniqid() . '_carga_admin.jpg';
                $file->move($pathCarga, $fileSuffix);
                $fotosCarga[] = 'uploads/carga_contenedor/' . $idAsignacion . '/' . $fileSuffix;
            }
        }
        if ($request->filled('eliminar_fotos_carga')) {
            $eliminar = $request->input('eliminar_fotos_carga');
            $fotosCarga = array_values(array_filter($fotosCarga, function($f) use ($eliminar) {
                return !in_array($f, $eliminar);
            }));
        }

        // Reemplazar / Agregar Fotos de Apertura
        $fotosApertura = json_decode($bitacora->fotos_apertura, true) ?: [];
        if ($request->hasFile('fotos_apertura_files')) {
            $pathApertura = public_path('/uploads/apertura_contenedor/' . $idAsignacion);
            if (!file_exists($pathApertura)) {
                mkdir($pathApertura, 0777, true);
            }
            foreach ($request->file('fotos_apertura_files') as $file) {
                $fileSuffix = uniqid() . '_apertura_admin.jpg';
                $file->move($pathApertura, $fileSuffix);
                $fotosApertura[] = 'uploads/apertura_contenedor/' . $idAsignacion . '/' . $fileSuffix;
            }
        }
        if ($request->filled('eliminar_fotos_apertura')) {
            $eliminar = $request->input('eliminar_fotos_apertura');
            $fotosApertura = array_values(array_filter($fotosApertura, function($f) use ($eliminar) {
                return !in_array($f, $eliminar);
            }));
        }

        // Reemplazar / Agregar Fotos de Entrega
        $fotosFin = json_decode($bitacora->fotos_fin, true) ?: [];
        if ($request->hasFile('fotos_fin_files')) {
            $pathFin = public_path('/uploads/entrega_contenedor/' . $idAsignacion);
            if (!file_exists($pathFin)) {
                mkdir($pathFin, 0777, true);
            }
            foreach ($request->file('fotos_fin_files') as $file) {
                $fileSuffix = uniqid() . '_entrega_admin.jpg';
                $file->move($pathFin, $fileSuffix);
                $fotosFin[] = 'uploads/entrega_contenedor/' . $idAsignacion . '/' . $fileSuffix;
            }
        }
        if ($request->filled('eliminar_fotos_fin')) {
            $eliminar = $request->input('eliminar_fotos_fin');
            $fotosFin = array_values(array_filter($fotosFin, function($f) use ($eliminar) {
                return !in_array($f, $eliminar);
            }));
        }

        // Si cambia costo o foto de diésel, o si el gasto pagado está desincronizado
        $costoDieselVal = $request->filled('costo') ? floatval($request->costo) : floatval($bitacora->costo);
        $costoDieselModificado = ($request->filled('costo') && floatval($request->costo) != floatval($bitacora->costo));
        $comprobanteDieselModificado = $request->hasFile('comprobante_diesel_file') || $eliminoDiesel;

        $idCotizacionActual = $asignacion?->id_contenedor
            ? DocumCotizacion::where('id', $asignacion->id_contenedor)->value('id_cotizacion')
            : null;

        $gastoDieselExistente = Gasto::withTrashed()->where(function($q) use ($idAsignacion) {
            $q->where(function($q2) use ($idAsignacion) {
                $q2->where('origen_legacy_id', $idAsignacion)
                   ->where('origen_legacy', 'like', 'asignacion_planeacion%')
                   ->where('concepto', 'like', '%Diesel%');
            })->orWhereHas('vinculos', function($q2) use ($idAsignacion) {
                $q2->where('tipo_vinculo', 'asignacion')
                   ->where('vinculable_id', $idAsignacion);
            })->where('concepto', 'like', '%Diesel%');
        })
        ->sinPrecargaHeredada($idCotizacionActual)
        ->first();

        $pagoDieselDesincronizado = $gastoDieselExistente
            && $gastoDieselExistente->pagos()->where('estatus', 'aplicado')->where('monto', '!=', $costoDieselVal)->exists();

        if ($costoDieselModificado || $eliminoDiesel || ($costoDieselVal > 0 && $pagoDieselDesincronizado)) {
            if ($dieselPagadoExistente && !$request->filled('forzar_pago_diesel') && !$pagoDieselDesincronizado) {
                return redirect()->back()
                    ->withInput()
                    ->withErrors(['costo' => 'El gasto de Diesel ya está pagado. Debe confirmar la casilla "Forzar sobrescritura del costo" para realizar cambios sobre una entidad pagada.']);
            }
        }

        // Si cambia costo o foto de urea, o si el gasto pagado está desincronizado
        $costoUreaVal = $request->filled('costo_urea') ? floatval($request->costo_urea) : floatval($bitacora->costo_urea);
        $costoUreaModificado = ($request->filled('costo_urea') && floatval($request->costo_urea) != floatval($bitacora->costo_urea));
        $comprobanteUreaModificado = $request->hasFile('comprobante_urea_file') || $eliminoUrea;

        $gastoUreaExistente = Gasto::withTrashed()->where(function($q) use ($idAsignacion) {
            $q->where(function($q2) use ($idAsignacion) {
                $q2->where('origen_legacy_id', $idAsignacion)
                   ->where('origen_legacy', 'like', 'asignacion_planeacion%')
                   ->where('concepto', 'like', '%Urea%');
            })->orWhereHas('vinculos', function($q2) use ($idAsignacion) {
                $q2->where('tipo_vinculo', 'asignacion')
                   ->where('vinculable_id', $idAsignacion);
            })->where('concepto', 'like', '%Urea%');
        })->first();

        $pagoUreaDesincronizado = $gastoUreaExistente
            && $gastoUreaExistente->pagos()->where('estatus', 'aplicado')->where('monto', '!=', $costoUreaVal)->exists();

        if ($costoUreaModificado || $eliminoUrea || ($costoUreaVal > 0 && $pagoUreaDesincronizado)) {
            if ($ureaPagadaExistente && !$request->filled('forzar_pago_urea') && !$pagoUreaDesincronizado) {
                return redirect()->back()
                    ->withInput()
                    ->withErrors(['costo_urea' => 'El gasto de Urea ya está pagado. Debe confirmar la casilla "Forzar sobrescritura del costo" para realizar cambios sobre una entidad pagada.']);
            }
        }

        try {
            DB::transaction(function () use (
                $request, $bitacora, $asignacion, $idAsignacion, $fileName, $ureaFileName,
                $fotosCarga, $fotosApertura, $fotosFin,
                $costoDieselVal, $costoDieselModificado, $comprobanteDieselModificado, $dieselPagadoExistente, $pagoDieselDesincronizado, $gastoDieselExistente,
                $costoUreaVal, $costoUreaModificado, $comprobanteUreaModificado, $ureaPagadaExistente, $pagoUreaDesincronizado, $gastoUreaExistente
            ) {
                $doc = DocumCotizacion::find($asignacion->id_contenedor);
                $idCotizacion = $doc ? $doc->id_cotizacion : null;

                // 1. Manejo de Diésel
                if ($costoDieselModificado || $comprobanteDieselModificado || ($costoDieselVal > 0 && $pagoDieselDesincronizado)) {
                    if ($costoDieselVal > 0 || $request->hasFile('comprobante_diesel_file')) {
                        $gastoOperador = GastosOperadores::updateOrCreate(
                            ['id_asignacion' => $idAsignacion, 'tipo' => 'Diesel'],
                            [
                                'id_operador'   => $asignacion->id_operador,
                                'id_cotizacion' => $idCotizacion,
                                'cantidad'      => $costoDieselVal,
                                'comprobante'   => $fileName,
                                'estatus'       => 'pendiente',
                                'fecha_pago'    => Carbon::now()
                            ]
                        );

                        $gastoObj = $this->gastosService->registrarDesdeGastoOperador($gastoOperador, $gastoDieselExistente);
                        if ($dieselPagadoExistente && $gastoObj) {
                            $this->gastosService->sincronizarGastoConBancos($gastoObj, $costoDieselVal);
                        }
                    }
                }

                // 2. Manejo de Urea
                if ($costoUreaModificado || $comprobanteUreaModificado || ($costoUreaVal > 0 && $pagoUreaDesincronizado)) {
                    if ($costoUreaVal > 0 || $comprobanteUreaModificado) {
                        $gastoOperadorUrea = GastosOperadores::updateOrCreate(
                            ['id_asignacion' => $idAsignacion, 'tipo' => 'Urea'],
                            [
                                'id_operador'   => $asignacion->id_operador,
                                'id_cotizacion' => $idCotizacion,
                                'cantidad'      => $costoUreaVal,
                                'comprobante'   => $ureaFileName,
                                'estatus'       => 'pendiente',
                                'fecha_pago'    => Carbon::now()
                            ]
                        );

                        $gastoUreaObj = $this->gastosService->registrarDesdeGastoOperador($gastoOperadorUrea, $gastoUreaExistente);
                        if ($ureaPagadaExistente && $gastoUreaObj) {
                            $this->gastosService->sincronizarGastoConBancos($gastoUreaObj, $costoUreaVal);
                        }
                    }
                }

                // 3. Actualizar litros de diesel o urea en cotizacion (sumando precargas heredadas si existen)
                $cotizacion = Cotizaciones::find($idCotizacion);
                if ($cotizacion) {
                    if ($request->filled('litros')) {
                        $litrosHeredados = app(\App\Services\PlaneacionService::class)
                            ->obtenerLitrosPrecargasHeredadasAsignacion($idAsignacion, $cotizacion->id);
                        $cotizacion->litros_diesel = round(floatval($request->litros) + $litrosHeredados, 3);
                    }
                    if ($request->filled('litros_urea')) {
                        $cotizacion->litros_urea = $request->litros_urea;
                    }
                    $cotizacion->save();
                }

                // 4. Actualizar Bitácora
                $bitacora->update([
                    'latitud'             => $request->latitud,
                    'longitud'            => $request->longitud,
                    'fecha_carga_diesel'  => $request->filled('fecha_carga_diesel') ? $request->fecha_carga_diesel : null,
                    'fecha_carga_urea'    => $request->filled('fecha_carga_urea') ? $request->fecha_carga_urea : null,
                    'viaje_iniciado'      => $request->filled('viaje_iniciado') ? $request->viaje_iniciado : null,
                    'latitud_carga'       => $request->latitud_carga,
                    'longitud_carga'      => $request->longitud_carga,
                    'apertura_contenedor' => $request->filled('apertura_contenedor') ? $request->apertura_contenedor : null,
                    'latitud_apertura'    => $request->latitud_apertura,
                    'longitud_apertura'   => $request->longitud_apertura,
                    'viaje_finalizado'    => $request->filled('viaje_finalizado') ? $request->viaje_finalizado : null,
                    'latitud_fin'         => $request->latitud_fin,
                    'longitud_fin'        => $request->longitud_fin,
                    'litros'              => $request->litros,
                    'costo'               => $request->costo,
                    'litros_urea'         => $request->litros_urea,
                    'costo_urea'          => $request->costo_urea,
                    'odometro'            => $request->odometro,
                    'comprobante'         => $fileName,
                    'comprobante_urea'    => $ureaFileName,
                    'fotos_carga'         => json_encode($fotosCarga),
                    'fotos_apertura'      => json_encode($fotosApertura),
                    'fotos_fin'           => json_encode($fotosFin),
                ]);
            });
        } catch (\Exception $e) {
            \Log::error("Error actualizando bitacora y sincronizando gastos en admin panel: " . $e->getMessage(), [
                'id_bitacora' => $bitacora->id,
                'exception' => $e
            ]);
            return redirect()->back()
                ->withInput()
                ->withErrors(['costo' => 'Error al guardar o sincronizar con bancos: ' . $e->getMessage()]);
        }

        Session::flash('edit', 'La bitácora de viaje se ha actualizado con éxito.');
        return redirect()->route('app-movil-admin.index');
    }

    public function destroy($id)
    {
        $bitacora = BitacoraViajeOperador::findOrFail($id);
        $bitacora->delete();

        Session::flash('success', 'Registro de bitácora eliminado con éxito.');
        return redirect()->route('app-movil-admin.index');
    }

    /**
     * Actualizar configuraciones principales de la App Móvil (Documentos y Notificaciones).
     */
    public function updateConfigs(Request $request)
    {
        // 1. Documentos del operador
        $docs = $request->input('documentos_operador', []);
        if (!is_array($docs)) {
            $docs = [];
        }
        GlobalConfig::setVal(
            'documentos_operador',
            json_encode(array_values($docs)),
            'Documentos permitidos para visualización y descarga por el operador en la App Móvil'
        );

        // 2. Tiempo de notificación de recordatorio de captura de gastos
        $dia = $request->input('notif_dia', '6');
        $hora = $request->input('notif_hora', '10:00');
        $valorTiempo = trim("{$dia} {$hora}");

        GlobalConfig::setVal(
            'tiempo_notificacion_captura_gastos',
            $valorTiempo,
            'Día de la semana (1-7) y hora (HH:mm) para enviar recordatorio de captura de gastos al operador'
        );

        // 3. Gestión de Versión de App Móvil y Archivo APK
        if ($request->has('app_movil_version')) {
            GlobalConfig::setVal('app_movil_version', trim($request->input('app_movil_version')), 'Versión visible del APK de la App Móvil');
        }
        if ($request->has('app_movil_build')) {
            GlobalConfig::setVal('app_movil_build', trim($request->input('app_movil_build')), 'Número de build/compilación del APK');
        }
        GlobalConfig::setVal('app_movil_force_update', $request->has('app_movil_force_update') ? '1' : '0', 'Indica si la actualización es obligatoria');
        if ($request->has('app_movil_release_notes')) {
            GlobalConfig::setVal('app_movil_release_notes', trim($request->input('app_movil_release_notes')), 'Novedades y notas de la versión del APK');
        }
        if ($request->filled('app_movil_apk_url')) {
            GlobalConfig::setVal('app_movil_apk_url', trim($request->input('app_movil_apk_url')), 'URL pública para la descarga directa del archivo APK de la App Móvil');
        }

        if ($request->hasFile('apk_file')) {
            $file = $request->file('apk_file');
            $destinationPath = public_path('downloads');
            if (!file_exists($destinationPath)) {
                mkdir($destinationPath, 0755, true);
            }
            $fileName = 'operador_app.apk';
            $file->move($destinationPath, $fileName);
            $apkUrl = asset('downloads/' . $fileName);
            GlobalConfig::setVal('app_movil_apk_url', $apkUrl, 'URL pública para la descarga directa del archivo APK de la App Móvil');
        }

        Session::flash('success', 'Configuraciones de la App Móvil actualizadas con éxito.');
        return redirect()->route('app-movil-admin.index', ['tab' => 'config']);
    }

    /**
     * Guardar una nueva configuración personalizada o editar una existente en global_configs.
     */
    public function storeCustomConfig(Request $request)
    {
        $request->validate([
            'key' => 'required|string|max:191',
            'value' => 'nullable|string',
            'description' => 'nullable|string|max:255',
        ]);

        GlobalConfig::setVal(
            trim($request->key),
            $request->value,
            $request->description
        );

        Session::flash('success', 'Parámetro de configuración guardado con éxito.');
        return redirect()->route('app-movil-admin.index', ['tab' => 'config']);
    }

    /**
     * Eliminar un registro de global_configs.
     */
    public function destroyConfig($id)
    {
        $config = GlobalConfig::findOrFail($id);
        $config->delete();

        Session::flash('success', 'Parámetro de configuración eliminado con éxito.');
        return redirect()->route('app-movil-admin.index', ['tab' => 'config']);
    }

    /**
     * Limpiar logs de la app móvil.
     */
    public function limpiarLogs(Request $request)
    {
        $fecha = $request->input('fecha');
        $logDir = storage_path('logs/app_movil');

        if ($fecha === 'all') {
            if (file_exists($logDir)) {
                $files = glob($logDir . '/app_logs_*.json');
                foreach ($files as $f) {
                    @unlink($f);
                }
            }
            Session::flash('success', 'Todos los logs de la app móvil fueron eliminados correctamente.');
        } elseif ($fecha) {
            $file = $logDir . "/app_logs_{$fecha}.json";
            if (file_exists($file)) {
                @unlink($file);
                Session::flash('success', "Los logs del día {$fecha} fueron eliminados.");
            }
        }

        return redirect()->route('app-movil-admin.index', ['tab' => 'logs_app', 'log_fecha' => Carbon::now()->format('Y-m-d')]);
    }

    /**
     * Descargar archivo JSON de logs de la app móvil para una fecha.
     */
    public function descargarLogs(Request $request)
    {
        $fecha = $request->input('fecha', Carbon::now()->format('Y-m-d'));
        $logFile = storage_path("logs/app_movil/app_logs_{$fecha}.json");

        if (file_exists($logFile)) {
            return response()->download($logFile, "app_logs_{$fecha}.json", [
                'Content-Type' => 'application/json',
            ]);
        }

        Session::flash('error', 'No se encontró el archivo de logs para la fecha seleccionada.');
        return redirect()->route('app-movil-admin.index', ['tab' => 'logs_app', 'log_fecha' => $fecha]);
    }

    /**
     * Generar reporte de viáticos en PDF para una asignación u operador desde la administración web.
     */
    public function reporteViaticos(Request $request, $id_asignacion = null)
    {
        $idAsignacion = $id_asignacion ?: $request->input('id_asignacion');
        $idOperador = $request->input('id_operador');

        $query = Asignaciones::with([
            'Operador',
            'Contenedor',
            'Contenedor.Cotizacion'
        ]);

        if (!empty($idAsignacion)) {
            $query->where('id', $idAsignacion);
        } elseif (!empty($idOperador)) {
            $query->where('id_operador', $idOperador);
        } else {
            $query->whereIn('id', BitacoraViajeOperador::pluck('id_asignacion'));
        }

        if (auth()->user()->es_admin !== 1) {
            $query->where('id_empresa', auth()->user()->id_empresa);
        }

        $asignaciones = $query->orderBy('created_at', 'desc')->get();

        if ($asignaciones->isEmpty()) {
            return redirect()->back()->with('error', 'No se encontraron viajes o asignaciones para generar el reporte de viáticos.');
        }

        $primeraAsignacion = $asignaciones->first();
        $operadorNombre = $primeraAsignacion->Operador?->nombre ?? 'N/A';

        $empresaNombre = 'SGT Logistics';
        if ($primeraAsignacion->id_empresa) {
            $empresa = \App\Models\Empresas::find($primeraAsignacion->id_empresa);
            if ($empresa) {
                $empresaNombre = $empresa->nombre;
            }
        }
        if ($empresaNombre === 'SGT Logistics' && auth()->user()->Empresa) {
            $empresaNombre = auth()->user()->Empresa->nombre;
        }

        $reporteData = [];
        $totalGeneral = 0.0;

        foreach ($asignaciones as $asignacion) {
            $doc = $asignacion->Contenedor;
            $numContenedor = $doc?->num_contenedor ?? 'Sin Contenedor';
            $referencia = $doc?->Cotizacion?->referencia_full ?? '';
            $fechaInicio = $asignacion->fecha_inicio ? Carbon::parse($asignacion->fecha_inicio)->format('d/m/Y') : 'N/A';
            
            $gastos = [];
            if ($doc && $doc->id_cotizacion) {
                $viaticos = \App\Models\ViaticosOperador::where('id_cotizacion', $doc->id_cotizacion)
                    ->select('descripcion_gasto as concepto', 'monto')
                    ->get();

                foreach ($viaticos as $v) {
                    $montoFloat = (float) $v->monto;
                    $gastos[] = [
                        'concepto' => $v->concepto ?? 'Sin Concepto',
                        'monto'    => $montoFloat
                    ];
                    $totalGeneral += $montoFloat;
                }
            }

            $reporteData[] = [
                'id_asignacion'  => $asignacion->id,
                'num_contenedor' => $numContenedor,
                'referencia'     => $referencia,
                'fecha_inicio'   => $fechaInicio,
                'gastos'         => $gastos
            ];
        }

        $fechaGeneracion = Carbon::now()->format('d/m/Y H:i');

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('app_movil_admin.pdf_viaticos', compact(
            'operadorNombre',
            'empresaNombre',
            'reporteData',
            'totalGeneral',
            'fechaGeneracion'
        ));

        return $pdf->stream("reporte_viaticos_" . ($idAsignacion ?? 'general') . ".pdf");
    }

    /**
     * Vincula uno o varios operadores sin asignar a un usuario con rol de App Móvil.
     */
    public function vincularOperadorUsuario(VincularOperadorAppRequest $request)
    {
        try {
            $vinculados = $this->operadorService->vincularOperadoresAUsuarioApp(
                (int) $request->validated('user_id'),
                $request->validated('operadores_ids'),
                auth()->user()
            );

            $texto = $vinculados === 1
                ? 'Operador vinculado correctamente al usuario de la App Móvil.'
                : "{$vinculados} operadores vinculados correctamente al usuario de la App Móvil.";

            return redirect()
                ->route('app-movil-admin.index', ['tab' => 'operadores_app'])
                ->with('success', $texto);
        } catch (\DomainException $e) {
            return redirect()
                ->route('app-movil-admin.index', ['tab' => 'operadores_app'])
                ->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            return redirect()
                ->route('app-movil-admin.index', ['tab' => 'operadores_app'])
                ->with('error', 'No se pudo completar la vinculación: ' . $e->getMessage());
        }
    }

    /**
     * Desvincula un operador de su usuario en la App Móvil.
     */
    public function desvincularOperadorUsuario($id)
    {
        try {
            $this->operadorService->desvincularOperadorUsuarioApp((int) $id, auth()->user());

            return redirect()
                ->route('app-movil-admin.index', ['tab' => 'operadores_app'])
                ->with('success', 'Operador desvinculado correctamente. Vuelve a estar disponible para asignación.');
        } catch (\DomainException $e) {
            return redirect()
                ->route('app-movil-admin.index', ['tab' => 'operadores_app'])
                ->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            return redirect()
                ->route('app-movil-admin.index', ['tab' => 'operadores_app'])
                ->with('error', 'No se pudo desvincular al operador: ' . $e->getMessage());
        }
    }
}
