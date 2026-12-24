<?php

namespace App\Http\Controllers;

use App\Models\Asignaciones;
use App\Models\BancoDinero;
use App\Models\Bancos;
use App\Models\Client;
use App\Models\Cotizaciones;
use App\Models\DocumCotizacion;
use App\Models\Equipo;
use App\Models\GastosExtras;
use App\Models\GastosOperadores;
use App\Models\GastosGenerales;
use App\Models\Proveedor;
use App\Models\Subclientes;
use App\Models\User;
use App\Exports\CotizacionesCXC;
use App\Exports\GenericExport;
use App\Exports\CxcExport;
use App\Exports\CxcPersonalizadoExport;
use App\Exports\CxpExport;
use App\Models\GastosDiferidosDetalle;
use App\Models\DineroContenedor;
use App\Models\ViaticosOperador;
use App\Models\CuentaGlobal;
use App\Models\Estado_Cuenta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;
use App\Traits\CommonTrait as Common;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Barryvdh\DomPDF\Facade\Pdf;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use App\Traits\CommonTrait;
use Illuminate\Support\Facades\File;
use App\Services\CuentasCobrarService;
use App\Services\ReporteriaService;
use App\Services\EquipoService;


use App\Exports\ConsumoUnidadesExport;
use App\Services\ConsumoUnidadesService;
use App\Models\Gasto;



class ReporteriaController extends Controller
{
    protected $cuentasPorCobrarService;
    protected $reporteriaService;
    protected $equipoService;

    public function __construct(
        CuentasCobrarService $cuentasPorCobrarService,
        ReporteriaService $reporteriaService,
        EquipoService $equipoService
    ) {
        $this->cuentasPorCobrarService = $cuentasPorCobrarService;
        $this->reporteriaService = $reporteriaService;
        $this->equipoService = $equipoService;
    }

    /**
     * Amplía memoria y tiempo de ejecución para vistas previas y exportaciones PDF masivas (500+ registros).
     */
    private function prepararRecursosPdf(): void
    {
        @ini_set('memory_limit', '1024M');
        @set_time_limit(300);
    }

    public function index()
    {

        //$clientes = Client::where('id_empresa' ,'=',auth()->user()->id_empresa)->orderBy('created_at', 'desc')->get();
        $clientes = Client::join('client_empresa as ce', 'clients.id', '=', 'ce.id_client')
                            ->where('ce.id_empresa', Auth::User()->id_empresa)
                            ->where('is_active', 1)
                            ->orderBy('nombre')->get();

        $clientesIds = $clientes->pluck('id');

        $subclientes = Subclientes::whereIn('id_cliente', $clientesIds)->orderBy('created_at', 'desc')->get();
        $proveedores = Proveedor::where('id_empresa', '=', auth()->user()->id_empresa)->orderBy('created_at', 'desc')->get();

        Estado_Cuenta::where('id_empresa', auth()->user()->id_empresa)
            ->doesntHave('cotizaciones')
            ->delete();

        $estadosCuentas = Estado_Cuenta::where('id_empresa', '=', auth()->user()->id_empresa)
            ->has('cotizaciones')
            ->orderBy('numero', 'asc')
            ->get();
        $equipos = $this->equipoService->getTractocamiones();

        $documentos = config('CatAuxiliares.columnsbycode');

        return view('reporteria.cxc.index', compact('clientes', 'subclientes', 'proveedores', 'estadosCuentas', 'equipos', 'documentos'));
    }

    public function advance(Request $request)
    {
        // Obtener los datos de los filtros
        $id_client = $request->input('id_client');
        $id_subcliente = $request->input('id_subcliente');
        $id_proveedor = $request->input('id_proveedor');
        $numeroEdoCuenta = $request->numero_edo_cuenta ?? null;

        // Obtener los clientes, subclientes y proveedores para mostrarlos en el formulario
        //$clientes = Client::where('id_empresa', auth()->user()->id_empresa)->orderBy('created_at', 'desc')->get();
        $clientes = Client::join('client_empresa as ce', 'clients.id', '=', 'ce.id_client')
                            ->where('ce.id_empresa', Auth::User()->id_empresa)
                            ->where('is_active', 1)
                            ->orderBy('nombre')->get();

        $clientesIds = $clientes->pluck('id');

        $subclientes = Subclientes::whereIn('id_cliente', $clientesIds)->orderBy('created_at', 'desc')->get();
        $proveedores = Proveedor::where('id_empresa', auth()->user()->id_empresa)->orderBy('created_at', 'desc')->get();

        Estado_Cuenta::where('id_empresa', auth()->user()->id_empresa)
            ->doesntHave('cotizaciones')
            ->delete();

        $estadosCuentas = Estado_Cuenta::where('id_empresa', '=', auth()->user()->id_empresa)
            ->has('cotizaciones')
            ->orderBy('numero', 'asc')
            ->get();

        $documentos = config('CatAuxiliares.columnsbycode');

        /*    // Inicializar la consulta de cotizaciones
           $cotizaciones = Cotizaciones::query()
    ->select(
           'cotizaciones.*',
           'estado_cuenta.numero as numero_edo_cuenta',
           'estado_cuenta.id as id_numero_edo_cuenta'
    )
    ->leftJoin(
           'estado_cuenta_cotizaciones',
           'estado_cuenta_cotizaciones.cotizacion_id',
           '=',
           'cotizaciones.id'
    )
    ->leftJoin(
           'estado_cuenta',
           'estado_cuenta.id',
           '=',
           'estado_cuenta_cotizaciones.estado_cuenta_id'
    )->where('cotizaciones.id_empresa', auth()->user()->id_empresa)
               ->where(function ($query) {
                   $query->where('estatus', '=', 'Aprobada')
                       ->orWhere('estatus', '=', 'Finalizado');
               })
              ->where(function ($q) { //antes
                  $q->where('estatus_pago', 0)
                    ->orWhereNull('estatus_pago');
              })
              // ->where('restante', '>', 0)
                 //ahora
              ->whereRaw('
    cotizaciones.total - (
           SELECT COALESCE(SUM(cpc.monto),0)
           FROM cobros_pagos_cotizaciones cpc
           JOIN cobros_pagos cp
               ON cp.id = cpc.cobro_pago_id
           WHERE cpc.cotizacion_id = cotizaciones.id
           AND cp.tipo = "cxc"
    ) > 0
')

           ;  // Solo cotizaciones con saldo restante


           if ($id_client) {
               $cotizaciones->where('id_cliente', $id_client);
           }


           if ($id_subcliente) {
               $cotizaciones->where('id_subcliente', $id_subcliente);
           }


           if ($id_proveedor) {
               $cotizaciones->whereHas('DocCotizacion.Asignaciones', function ($query) use ($id_proveedor) {
                   $query->where('id_proveedor', $id_proveedor);
               });
           }

           if ($numeroEdoCuenta) {
               $cotizaciones->where('estado_cuenta.id', '=', $numeroEdoCuenta);
           }

           // Ejecutar la consulta
           $cotizaciones = $cotizaciones->get(); */

        $filtros = [
            'id_cliente' => $request->id_client,
            'id_subcliente' => $request->id_subcliente,
            'id_proveedor' => $request->id_proveedor,
            'numero_edo_cuenta' => $request->numero_edo_cuenta,
            'id_equipo' => $request->id_equipo,
        ];

        $equipos = $this->equipoService->getTractocamiones();

        $cotizaciones = $this->cuentasPorCobrarService->getCuentasPorCobrar($filtros);

        // Devolver la vista con los filtros y las cotizaciones
        return view('reporteria.cxc.index', compact('clientes', 'subclientes', 'proveedores', 'cotizaciones', 'estadosCuentas', 'equipos', 'documentos'));
    }


    public function getSubclientes($clienteId)
    {
        $user = auth()->user();
        if ($user && (int) $user->id_cliente > 0 && (int) $user->es_admin !== 1 && (int) $clienteId !== (int) $user->id_cliente) {
            abort(403, 'No autorizado para consultar subclientes de otro cliente.');
        }

        $subclientes = Subclientes::where('id_cliente', $clienteId)->get();
        return response()->json($subclientes);
    }

    public function export(Request $request)
    {

        $fecha = date('Y-m-d');
        $fechaEnvio = $fecha;
        $fechaCarbon = Carbon::parse($fecha);
        $modo = $request->input('modo');
        $empresaEsGlobal = (bool) (optional(auth()->user()?->Empresa)->requiere_unidad_gasto ?? false);
        $separarUnidades = $empresaEsGlobal
            ? ($request->has('separar_unidades') ? $request->boolean('separar_unidades') : true)
            : false;
        $adjuntar = filter_var($request->input('adjuntar_docs'), FILTER_VALIDATE_BOOLEAN);
        $documentos = $request->input('documentos', []);
        $tipoReporte = $request->input('tipo_reporte', 'predeterminado');

        $cotizacionIds = $request->input('selected_ids', []);

        if (empty($cotizacionIds)) {
            return redirect()->back()->with('error', 'No se seleccionaron cotizaciones.');
        }

        $cotizaciones = Cotizaciones::with([
            'estadoCuenta',
            'DocCotizacion.Asignaciones.Camion',
            'DocCotizacion.Asignaciones.Proveedor',
            'Cliente',
            'Subcliente',
            'Empresa',
            'Proveedor',
            'viajes.costos',
        ])
            ->whereIn('id', $cotizacionIds)
            ->get();

        $cotizacion = $cotizaciones->first();
        $empresaCuentaId = $cotizacion?->id_empresa;
        $nombreArchivoPersonalizado = static function ($items, string $extension) use ($fechaEnvio): string {
            $folio = $items->first()?->estadoCuenta?->numero ?? 'SIN-ESTADO';
            $folio = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $folio);

            return "{$fechaEnvio} GC TRANSPORTE {$folio}.{$extension}";
        };

        $user = auth()->user();
        $cuentaGlobal = CuentaGlobal::first();


        if (in_array($cotizacion->id_empresa, [2, 6])) {
            $bancos_oficiales = Bancos::where('id_empresa', $cotizacion->id_empresa)->get();
            $bancos_no_oficiales = Bancos::where('id_empresa', $cotizacion->id_empresa)->get();
        } else {
            $bancos_oficiales = Bancos::where('tipo', 'Oficial')->get();
            $bancos_no_oficiales = Bancos::where('tipo', 'No Oficial')->get();
        }


        if ($modo === 'preview' || !$adjuntar) {
            $this->prepararRecursosPdf();

            if ($tipoReporte === 'personalizado') {
                if ($request->fileType == "xlsx") {
                    $fileName = $nombreArchivoPersonalizado($cotizaciones, 'xlsx');
                    Excel::store(
                        new CxcPersonalizadoExport($cotizaciones, $user, $empresaCuentaId, $fechaEnvio),
                        $fileName,
                        'public'
                    );

                    return response()->download(storage_path('app/public/' . $fileName), $fileName)->deleteFileAfterSend(true);
                }

                $pdf = PDF::loadView('reporteria.cxc.pdf_personalizado', compact(
                    'cotizaciones',
                    'user',
                    'empresaCuentaId',
                    'fechaEnvio'
                ))->setPaper('letter', 'landscape');

                $fileName = $nombreArchivoPersonalizado($cotizaciones, 'pdf');
                $filePath = storage_path('app/public/' . $fileName);
                $pdf->save($filePath);

                return response()->download($filePath, $fileName)->deleteFileAfterSend(true);
            }

            if ($request->fileType == "xlsx") {

                Excel::store(
                    new CxcExport($cotizaciones, $fechaCarbon, $bancos_oficiales, $bancos_no_oficiales, $cotizacion, $user, $separarUnidades),
                    'cxc.xlsx',
                    'public'
                );

                return response()->download(storage_path('app/public/' . 'cxc.xlsx'))->deleteFileAfterSend(true);
            }

            $pdf = PDF::loadView('reporteria.cxc.pdf', compact(
                'cotizaciones',
                'fechaCarbon',
                'bancos_oficiales',
                'bancos_no_oficiales',
                'cotizacion',
                'user',
                'cuentaGlobal',
                'separarUnidades'
            ))->setPaper([0, 0, 595, 1200], 'landscape');

            $fileName = 'cxc.pdf';
            $filePath = storage_path('app/public/' . $fileName);
            $pdf->save($filePath);

            return response()->download($filePath, $fileName)->deleteFileAfterSend(true);
        }



        $columns = collect($documentos)
            ->map(fn ($doc) => ['fileCode' => $doc])
            ->toArray();


        $grupos = $cotizaciones->groupBy(function ($cot) {
            return optional($cot->estadoCuenta)->numero ?? 'SIN_ESTADO';
        });

        $this->prepararRecursosPdf();
        $zip = new \ZipArchive();
        $zipName = 'cxc_' . time() . '.zip';
        $zipPath = storage_path('app/public/' . $zipName);

        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {


            if ($grupos->count() === 1) {


                $numero = $grupos->keys()->first();
                $items = $grupos->first();

                $nombreGrupo =  preg_replace('/[^A-Za-z0-9_\-]/', '_', $numero);
                $nombreGrupoDocs = 'Docs_' . $nombreGrupo;

                $reporte = "Estado de cuenta: {$nombreGrupo}\n\n";
                if ($tipoReporte === 'personalizado') {
                    if ($request->fileType == "xlsx") {
                        $excelName = $nombreArchivoPersonalizado($items, 'xlsx');
                        Excel::store(
                            new CxcPersonalizadoExport($items, $user, $items->first()?->id_empresa, $fechaEnvio),
                            $excelName,
                            'public'
                        );

                        $zip->addFile(storage_path('app/public/' . $excelName), $excelName);
                    } else {
                        $pdfName = $nombreArchivoPersonalizado($items, 'pdf');
                        $pdfPath = storage_path('app/public/' . $pdfName);

                        $pdf = PDF::loadView('reporteria.cxc.pdf_personalizado', [
                            'cotizaciones' => $items,
                            'user' => $user,
                            'empresaCuentaId' => $items->first()?->id_empresa,
                            'fechaEnvio' => $fechaEnvio,
                        ])->setPaper('letter', 'landscape');

                        $pdf->save($pdfPath);

                        $zip->addFile($pdfPath, $pdfName);
                    }
                } else {
                    if ($request->fileType == "xlsx") {

                        $excelName = "cxc_{$nombreGrupo}.xlsx";
                        // dd($items, $fechaCarbon, $bancos_oficiales, $bancos_no_oficiales, $items->first(), $user);
                        Excel::store(
                            new CxcExport($items, $fechaCarbon, $bancos_oficiales, $bancos_no_oficiales, $items->first(), $user, $separarUnidades),
                            $excelName,
                            'public'
                        );

                        $zip->addFile(storage_path('app/public/' . $excelName), $excelName);

                    } else {

                        $pdfName = "cxc_{$nombreGrupo}.pdf";
                        $pdfPath = storage_path('app/public/' . $pdfName);

                        $pdf = PDF::loadView('reporteria.cxc.pdf', [
                            'cotizaciones' => $items,
                            'fechaCarbon' => $fechaCarbon,
                            'bancos_oficiales' => $bancos_oficiales,
                            'bancos_no_oficiales' => $bancos_no_oficiales,
                            'cotizacion' => $items->first(),
                            'user' => $user,
                            'cuentaGlobal' => $cuentaGlobal,
                            'separarUnidades' => $separarUnidades
                        ])->setPaper([0, 0, 595, 1200], 'landscape');

                        $pdf->save($pdfPath);

                        $zip->addFile($pdfPath, $pdfName);
                    }
                }


                foreach ($items as $cot) {
                    $contenedor = optional($cot->DocCotizacion)->num_contenedor ?? 'SIN_CONTENEDOR';

                    $reporte .= "Contenedor: {$contenedor}\n";

                    if (!$cot->DocCotizacion) {
                        $reporte .= "- Sin información de documentos\n\n";
                        continue;
                    }

                    $files = $this->getFilesByColumns($cot->DocCotizacion->id, $columns);

                    // indexar por fileCode para validar fácil
                    $filesMap = collect($files)->keyBy('fileCode');



                    foreach ($columns as $col) {

                        $code = $col['fileCode'];

                        if (isset($filesMap[$code])) {

                            $doc = $filesMap[$code];
                            $folderId = $doc['folder'];
                            // dd($doc);

                            $filePath = public_path("cotizaciones/cotizacion{$folderId}/{$doc['filePath']}");

                            if (file_exists($filePath)) {


                                $zip->addFile(
                                    $filePath,
                                    "{$nombreGrupoDocs}/Contenedor_{$contenedor}/" .
                                    $doc['secondaryFileName'] . '.' . $doc['fileType']
                                );

                                $reporte .= "- {$code}: OK\n";

                            } else {
                                $reporte .= "- {$code}: NO EXISTE (archivo no encontrado)\n";
                            }

                        } else {
                            $reporte .= "- {$code}: NO EXISTE (sin registro)\n";
                        }
                    }

                    $reporte .= "\n";
                }

            } else {



                foreach ($grupos as $numero => $items) {

                    $nombreGrupo = 'Docs_' . preg_replace('/[^A-Za-z0-9_\-]/', '_', $numero);
                    $reporte = "Estado de cuenta: {$numero}\n\n";


                    if ($tipoReporte === 'personalizado') {
                        if ($request->fileType == "xlsx") {
                            $excelName = $nombreArchivoPersonalizado($items, 'xlsx');

                            Excel::store(
                                new CxcPersonalizadoExport($items, $user, $items->first()?->id_empresa, $fechaEnvio),
                                $excelName,
                                'public'
                            );

                            $excelPath = storage_path('app/public/' . $excelName);

                            if (file_exists($excelPath)) {
                                $zip->addFile($excelPath, "{$nombreGrupo}/{$excelName}");
                            } else {
                                $reporte .= "❌ Excel no encontrado: {$excelName}\n";
                                Log::warning("Excel no encontrado: {$excelPath}");
                            }
                        } else {
                            $pdfName = $nombreArchivoPersonalizado($items, 'pdf');
                            $pdfPath = storage_path('app/public/' . $pdfName);

                            $pdf = PDF::loadView('reporteria.cxc.pdf_personalizado', [
                                'cotizaciones' => $items,
                                'user' => $user,
                                'empresaCuentaId' => $items->first()?->id_empresa,
                                'fechaEnvio' => $fechaEnvio,
                            ])->setPaper('letter', 'landscape');

                            $pdf->save($pdfPath);

                            if (file_exists($pdfPath)) {
                                $zip->addFile($pdfPath, "{$nombreGrupo}/{$pdfName}");
                            } else {
                                $reporte .= "❌ PDF no encontrado: {$pdfName}\n";
                                Log::warning("PDF no encontrado: {$pdfPath}");
                            }
                        }
                    } else {
                        if ($request->fileType == "xlsx") {

                            $excelName = "cxc_{$nombreGrupo}.xlsx";

                            Excel::store(
                                new CxcExport($items, $fechaCarbon, $bancos_oficiales, $bancos_no_oficiales, $items->first(), $user, $separarUnidades),
                                $excelName,
                                'public'
                            );

                            $excelPath = storage_path('app/public/' . $excelName);

                            if (file_exists($excelPath)) {
                                $zip->addFile($excelPath, "{$nombreGrupo}/{$excelName}");
                            } else {
                                $reporte .= "❌ Excel no encontrado: {$excelName}\n";
                                Log::warning("Excel no encontrado: {$excelPath}");
                            }

                        } else {

                            $pdfName = "cxc_{$nombreGrupo}.pdf";
                            $pdfPath = storage_path('app/public/' . $pdfName);

                            $pdf = PDF::loadView('reporteria.cxc.pdf', [
                                'cotizaciones' => $items,
                                'fechaCarbon' => $fechaCarbon,
                                'bancos_oficiales' => $bancos_oficiales,
                                'bancos_no_oficiales' => $bancos_no_oficiales,
                                'cotizacion' => $items->first(),
                                'user' => $user,
                                'cuentaGlobal' => $cuentaGlobal,
                                'separarUnidades' => $separarUnidades
                            ])->setPaper([0, 0, 595, 1200], 'landscape');

                            $pdf->save($pdfPath);

                            if (file_exists($pdfPath)) {
                                $zip->addFile($pdfPath, "{$nombreGrupo}/{$pdfName}");
                            } else {
                                $reporte .= "❌ PDF no encontrado: {$pdfName}\n";
                                Log::warning("PDF no encontrado: {$pdfPath}");
                            }
                        }
                    }


                    foreach ($items as $cot) {

                        $contenedor = optional($cot->DocCotizacion)->num_contenedor ?? 'SIN_CONTENEDOR';

                        $reporte .= "Contenedor: {$contenedor}\n";

                        if (!$cot->DocCotizacion) {
                            $reporte .= "- Sin DocCotizacion\n\n";
                            continue;
                        }

                        $files = $this->getFilesByColumns($cot->DocCotizacion->id, $columns);

                        if (empty($files)) {
                            $reporte .= "- Sin documentos configurados\n\n";
                            continue;
                        }

                        foreach ($columns as $col) {

                            $code = is_array($col) ? $col['fileCode'] : $col;

                            $doc = collect($files)->firstWhere('fileCode', $code);

                            if (!$doc) {
                                $reporte .= "- {$code}: NO EXISTE (sin registro)\n";
                                continue;
                            }

                            $filePath = public_path("cotizaciones/cotizacion{$doc['id_cotizacion']}/{$doc['filePath']}");

                            if (file_exists($filePath)) {

                                $zip->addFile(
                                    $filePath,
                                    "{$nombreGrupo}/cotizacion_{$doc['id_cotizacion']}/" .
                                    $doc['secondaryFileName'] . '.' . $doc['fileType']
                                );

                                $reporte .= "- {$code}: OK\n";

                            } else {

                                $reporte .= "- {$code}: NO EXISTE (archivo físico)\n";

                                Log::warning("Archivo faltante: {$filePath}");
                            }
                        }

                        $reporte .= "\n";
                    }


                    $zip->addFromString("{$nombreGrupo}/reporte.txt", $reporte);
                }
            }

            $txtName = "reporte_{$nombreGrupo}.txt";
            $txtPath = storage_path('app/public/' . $txtName);

            file_put_contents($txtPath, $reporte);
            $zip->addFile($txtPath, "{$nombreGrupoDocs}/{$txtName}");

            $zip->close();
        }

        // dd("Archivo ZIP generado: {$zipName}");
        return response()->download($zipPath)->deleteFileAfterSend(true);
    }
    public function getFilesByColumns(int $documentacionId, array $columns)
    {
        $documentList = [];


        $documentos = DocumCotizacion::where('id', $documentacionId)->first();
        $cotizacion  = Cotizaciones::find($documentos->id_cotizacion);

        //dd($documentos, $cotizacion);

        if (!$documentos || !$cotizacion) {
            return [];
        }

        $columnskey = config('CatAuxiliares.columnsbycode');

        foreach ($columns as $item) {
            $fileCode = is_array($item)
        ? ($item['fileCode'] ?? null)
        : $item;

            $column = $columnskey[$fileCode] ?? $fileCode;

            if (!$column) {
                $column = $item['fileCode'];
            }



            //dd($column);
            $num_contenendor = $documentos->num_contenedor;
            // buscar en DocumCotizacion
            if (isset($documentos->$column) && $documentos->$column) {
                $file = $documentos->$column;

                $doc = self::fileProperties(
                    $documentos->id_cotizacion,
                    $file,
                    $column,
                    $num_contenendor
                );

                if (!empty($doc)) {
                    $documentList[] = $doc;
                }
            }

            // buscar en Cotizaciones
            if (isset($cotizacion->$column) && $cotizacion->$column) {
                $file = $cotizacion->$column;

                $doc = self::fileProperties(
                    $documentos->id_cotizacion,
                    $file,
                    $column,
                    $num_contenendor
                );

                if (!empty($doc)) {
                    $documentList[] = $doc;
                }
            }
        }

        return $documentList;
    }

    public function fileProperties($id, $file, $title, $num_contenendor)
    {

        $columnsbycode = config('CatAuxiliares.columnsbycode');
        $clave = array_search($title, $columnsbycode, true);
        $path = public_path('cotizaciones/cotizacion'.$id.'/'.$file);

        if (File::exists($path)) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE); // Abrir la base de datos de tipos MIME
            $mimeType = finfo_file($finfo, $path);
            finfo_close($finfo);

            return [
                "filePath" => $file,
                'fileName' => $title,
                "folder" => $id,
                'secondaryFileName' => str_replace('-', ' ', $clave).' '. $num_contenendor ,
                "fileDate" => CommonTrait::obtenerFechaEnLetra(date("Y-m-d", filemtime($path))),
                "fileSize" => CommonTrait::calculateFileSize(filesize($path)),
                "fileSizeBytes" => (filesize($path)),
                "fileType" => pathinfo($path, PATHINFO_EXTENSION),
                "mimeType" => $mimeType,
                "identifier" => $id,
                "fileCode" => iconv('UTF-8', 'ASCII//TRANSLIT', str_replace(' ', '-', $title))
                ];
            //iconv('UTF-8', 'ASCII//TRANSLIT', $cadena);
        } else {
            return [];
        }
    }

    public function exportExcel(request $r)
    {
        $collection = Collect(json_decode($r->dataExport));
        $procesedData = $collection->map(function ($c) {
            $fecha = optional($c->doc_cotizacion->asignaciones)->fehca_inicio_guard;
            return ["id" => $c->id,
                    "fecha" => ($fecha != null) ? Carbon::parse($fecha)->format('d/m/Y') : "Sin Fecha",
                    "cliente" => $c->cliente->nombre,
                    "subcliente" => $c->subcliente->nombre ?? "-",
                    "origen" => $c->origen,
                    "dest" => $c->destino,
                    "contenedor" => $c->doc_cotizacion->num_contenedor,
                    "estatus" => $c->estatus
                ];
        });

        Excel::store(new CotizacionesCXC(json_decode($procesedData)), 'cotizaciones_cxc.xlsx', 'public');
        return Response::download(storage_path('app/public/cotizaciones_cxc.xlsx'), "cxc.xlsx")->deleteFileAfterSend(true);
    }

    public function buildExcelData($excelData, $report = 0)
    {
        $collection = Collect(json_decode($excelData));
        $procesedData = $collection->map(function ($c) use ($report) {
            switch ($report) {
                case 0:
                    return [
                        $c->id,
                        $c->origen,
                        $c->destino,
                        $c->num_contenedor,
                        $c->estatus
                   ];
                    break;
                case 1:
                    return [
                            $c->contenedor->cotizacion->cliente->nombre,
                            ($c->contenedor->cotizacion->id_subcliente != null) ? $c->contenedor->cotizacion->subcliente->nombre." / ".$c->contenedor->cotizacion->subcliente->telefono : '-',
                            $c->contenedor->cotizacion->origen,
                            $c->contenedor->cotizacion->destino,
                            $c->contenedor->num_contenedor,
                            Carbon::parse($c->fehca_inicio_guard)->format('d-m-Y') ,
                            Carbon::parse($c->fehca_fin_guard)->format('d-m-Y') ,
                            $c->contenedor->cotizacion->estatus
                         ];
                    break;
                case 2:
                    if ($c->total_proveedor == null) {
                        $utilidad = $c->total - $c->pago_operador;
                    } elseif ($c->total_proveedor != null) {
                        $utilidad = $c->total - $c->total_proveedor;
                    } else {
                        $utilidad = 0;
                    }
                    return [
                            $c->contenedor->cotizacion->cliente->nombre,
                            ($c->contenedor->cotizacion->id_subcliente != null) ? $c->contenedor->cotizacion->subcliente->nombre." / ".$c->contenedor->cotizacion->subcliente->telefono : '-',
                            $c->contenedor->cotizacion->origen,
                            $c->contenedor->cotizacion->destino,
                            $c->contenedor->num_contenedor,
                            $utilidad
                         ];
                    break;
                case 3: // Liquidados cxc

                    return [
                        $c->cliente->nombre,
                        ($c->subcliente != null) ? $c->subcliente->nombre." / ".$c->subcliente->telefono : '-',
                        $c->origen,
                        $c->destino,
                        $c->doc_cotizacion->num_contenedor,
                        $c->estatus
                     ];
                    break;
                case 4: // Liquidados cxp
                    return [
                        $c->origen,
                        $c->destino,
                        $c->num_contenedor,
                        $c->estatus
                     ];
                    break;

            }

        })->toArray();
        return $procesedData;
    }

    public function exportGenericExcel(Request $r)
    {
        $fileName = "generic_excel_".uniqid().".xlsx";
        $data = self::buildExcelData($r->dataExport, $r->reportNumber);
        $headers = json_decode($r->reportHeaders);

        Excel::store(new GenericExport($headers, $data), $fileName, 'public');
        return Response::download(storage_path('app/public/'.$fileName), "excel_export.xlsx")->deleteFileAfterSend(true);
    }

    // ==================== C U E N T A S  P O R  P A G A R ====================
    public function index_cxp()
    {
        $proveedores = Proveedor::where('id_empresa', '=', auth()->user()->id_empresa)
                                 ->orderBy('created_at', 'desc')
                                 ->get();

        /*$clientes = Client::where('id_empresa', '=', auth()->user()->id_empresa)
                            ->orderBy('nombre', 'asc')
                            ->get();*/
        $clientes = Client::join('client_empresa as ce', 'clients.id', '=', 'ce.id_client')
                                ->where('ce.id_empresa', Auth::User()->id_empresa)
                                ->where('is_active', 1)
                                ->orderBy('nombre')->get();

        Estado_Cuenta::where('id_empresa', auth()->user()->id_empresa)
            ->doesntHave('cotizaciones')
            ->delete();

        $estadosCuentas = Estado_Cuenta::where('id_empresa', '=', auth()->user()->id_empresa)
            ->has('cotizaciones')
            ->orderBy('numero', 'asc')
            ->get();
        $equipos = $this->equipoService->getTractocamiones();

        $clientesIds = $clientes->pluck('id');

        $subclientes = Subclientes::whereIn('id_cliente', $clientesIds)->orderBy('created_at', 'desc')->get();

        return view('reporteria.cxp.index', compact('proveedores', 'clientes', 'subclientes', 'estadosCuentas', 'equipos'));
    }
    public function advance_cxp(Request $request)
    {
        // Obtener proveedores y clientes de la empresa actual
        $proveedores = Proveedor::where('id_empresa', '=', auth()->user()->id_empresa)
                                 ->orderBy('created_at', 'desc')
                                 ->get();

        $clientes = Client::join('client_empresa as ce', 'clients.id', '=', 'ce.id_client')
                            ->where('ce.id_empresa', Auth::User()->id_empresa)
                            ->where('is_active', 1)
                            ->orderBy('nombre')->get();
        Estado_Cuenta::where('id_empresa', auth()->user()->id_empresa)
            ->doesntHave('cotizaciones')
            ->delete();

        $estadosCuentas = Estado_Cuenta::where('id_empresa', '=', auth()->user()->id_empresa)
            ->has('cotizaciones')
            ->orderBy('numero', 'asc')
            ->get();
        $equipos = $this->equipoService->getTractocamiones();

        $clientesIds = $clientes->pluck('id');

        $subclientes = Subclientes::whereIn('id_cliente', $clientesIds)->orderBy('created_at', 'desc')->get();

        // Obtener el ID del proveedor, equipo y del cliente desde la solicitud
        $id_proveedor = $request->input('id_proveedor');
        $id_equipo = $request->input('id_equipo');
        $numeroEdoCuenta = $request->numero_edo_cuenta ?? null;

        // Mostrar advertencia si no se seleccionó proveedor
        $showWarning = empty($id_proveedor);

        // Inicializar variables
        $cotizaciones = [];
        $proveedor_cxp = null;

        // Si se seleccionó un proveedor, filtrar las cotizaciones correspondientes
        //     if ($id_proveedor) {
        //         $cotizaciones = Cotizaciones::join('docum_cotizacion', 'cotizaciones.id', '=', 'docum_cotizacion.id_cotizacion')
        //             ->join('asignaciones', 'docum_cotizacion.id', '=', 'asignaciones.id_contenedor')
        //              ->leftJoin(
        //                  'estado_cuenta_cotizaciones',
        //                  'estado_cuenta_cotizaciones.cotizacion_id',
        //                  '=',
        //                  'cotizaciones.id'
        //              )
        // ->leftJoin(
        //     'estado_cuenta',
        //     'estado_cuenta.id',
        //     '=',
        //     'estado_cuenta_cotizaciones.estado_cuenta_id'
        // )
        //             ->where('cotizaciones.id_empresa', '=', auth()->user()->id_empresa)
        //           //  ->whereNull('asignaciones.id_camion') // Verificar que el camión sea NULL , se rompio la logica al agregar contratos de tipo propio
        //             ->where('asignaciones.tipo_contrato', 'Subcontratado')
        //             ->where(function ($query) {
        //                 $query->where('cotizaciones.estatus', '=', 'Aprobada')
        //                       ->orWhere('cotizaciones.estatus', '=', 'Finalizado');
        //             })
        //             ->where('asignaciones.id_proveedor', '=', $id_proveedor)
        //             ->where('cotizaciones.prove_restante', '>', 0)
        //             ->select(
        //                 'asignaciones.*',
        //                 'docum_cotizacion.num_contenedor',
        //                 'docum_cotizacion.id_cotizacion',
        //                 'cotizaciones.origen',
        //                 'cotizaciones.destino',
        //                 'cotizaciones.estatus',
        //                 'cotizaciones.prove_restante',
        //                 'estado_cuenta.numero as numero_edo_cuenta'
        //             )
        //             ->get();

        //         // Obtener datos del proveedor seleccionado
        //         $proveedor_cxp = Proveedor::find($id_proveedor);
        //     }



        $cotizacionesQuery = Cotizaciones::join('docum_cotizacion', 'cotizaciones.id', '=', 'docum_cotizacion.id_cotizacion')
        ->join('asignaciones', 'docum_cotizacion.id', '=', 'asignaciones.id_contenedor')
        ->leftJoin(
            'estado_cuenta_cotizaciones',
            'estado_cuenta_cotizaciones.cotizacion_id',
            '=',
            'cotizaciones.id'
        )
        ->leftJoin(
            'estado_cuenta',
            'estado_cuenta.id',
            '=',
            'estado_cuenta_cotizaciones.estado_cuenta_id'
        )
        ->where('cotizaciones.id_empresa', auth()->user()->id_empresa)
        ->where('asignaciones.tipo_contrato', 'Subcontratado')
        ->where(function ($query) {
            $query->where('cotizaciones.estatus', 'Aprobada')
                  ->orWhere('cotizaciones.estatus', 'Finalizado');
        })
        ->where('cotizaciones.prove_restante', '>', 0)
        ->whereRaw('
            asignaciones.total_proveedor - (
                SELECT COALESCE(SUM(cpc.monto),0)
                FROM cobros_pagos_cotizaciones cpc
                JOIN cobros_pagos cp
                    ON cp.id = cpc.cobro_pago_id
                WHERE cpc.cotizacion_id = cotizaciones.id
                AND cp.tipo = "cxp"
            ) > 0
        ');

        if (!empty($id_proveedor)) {
            $cotizacionesQuery->where('asignaciones.id_proveedor', $id_proveedor);
        }

        if (!empty($id_equipo)) {
            $cotizacionesQuery->where('asignaciones.id_camion', $id_equipo);
        }

        if (!empty($numeroEdoCuenta)) {
            $cotizacionesQuery->where('estado_cuenta.id', $numeroEdoCuenta);
        }

        $cotizaciones = $cotizacionesQuery
    ->select(
        'asignaciones.*',
        'docum_cotizacion.num_contenedor',
        'docum_cotizacion.id_cotizacion',
        'cotizaciones.origen',
        'cotizaciones.destino',
        'cotizaciones.estatus',
        'cotizaciones.prove_restante',
        'estado_cuenta.numero as numero_edo_cuenta',
        'estado_cuenta.id as id_numero_edo_cuenta'
    )
    ->get();


        if (!empty($id_proveedor)) {
            $proveedor_cxp = Proveedor::find($id_proveedor);
        }

        $advertenciasCuentas = [];
        $advertenciasPorProveedor = [];

        if ($cotizaciones->isNotEmpty()) {
            $provIds = $cotizaciones->pluck('id_proveedor')->filter()->unique();
            $provsInvolucrados = Proveedor::with('CuentasBancarias')->whereIn('id', $provIds)->get();

            foreach ($provsInvolucrados as $p) {
                if ($p->CuentasBancarias->isEmpty()) {
                    $advertenciasCuentas[] = "El proveedor \"{$p->nombre}\" no tiene cuentas bancarias registradas.";
                    $advertenciasPorProveedor[$p->id] = 'Sin Cuentas Bancarias';
                } else {
                    $hasC1 = $p->CuentasBancarias->contains('cuenta_1', true);
                    $hasC2 = $p->CuentasBancarias->contains('cuenta_2', true);

                    if (!$hasC1 && !$hasC2) {
                        $advertenciasCuentas[] = "El proveedor \"{$p->nombre}\" no tiene predeterminadas la Cuenta 1 ni la Cuenta 2.";
                        $advertenciasPorProveedor[$p->id] = 'Falta Cuenta 1 y 2';
                    } elseif (!$hasC1) {
                        $advertenciasCuentas[] = "El proveedor \"{$p->nombre}\" no tiene predeterminada la Cuenta 1.";
                        $advertenciasPorProveedor[$p->id] = 'Falta Cuenta 1';
                    } elseif (!$hasC2) {
                        $advertenciasCuentas[] = "El proveedor \"{$p->nombre}\" no tiene predeterminada la Cuenta 2.";
                        $advertenciasPorProveedor[$p->id] = 'Falta Cuenta 2';
                    }
                }
            }
        }

        // Retornar la vista con los datos necesarios
        return view('reporteria.cxp.index', compact(
            'proveedores',
            'clientes',
            'cotizaciones',
            'proveedor_cxp',
            'showWarning',
            'id_proveedor',
            'subclientes',
            'estadosCuentas',
            'equipos',
            'advertenciasCuentas',
            'advertenciasPorProveedor'
        ));
    }


    public function export_cxp(Request $request)
    {
        // Obtener la fecha actual
        $fecha = date('Y-m-d');
        $fechaCarbon = Carbon::parse($fecha);

        // Obtener los IDs de las cotizaciones seleccionadas
        $cotizacionIds = $request->input('selected_ids', []);
        if (empty($cotizacionIds)) {
            return redirect()->back()->with('error', 'No se seleccionaron cotizaciones.');
        }

        // Cargar las cotizaciones con sus proveedores y cuentas bancarias
        $cotizaciones = Asignaciones::with([
            'Proveedor.CuentasBancarias',
            'Contenedor.Cotizacion.Subcliente',
            'Contenedor.Cotizacion.estadoCuenta'
        ])->whereIn('id', $cotizacionIds)->get();

        $bancos_oficiales = Bancos::where('tipo', '=', 'Oficial')->get();
        $bancos_no_oficiales = Bancos::where('tipo', '=', 'No Oficial')->get();

        // Obtener la primera cotización (si es necesario)
        $cotizacion = Asignaciones::with('Contenedor.Cotizacion.estadoCuenta')->where('id', $cotizacionIds)->first();

        // Obtener los datos del usuario autenticado
        $user = User::where('id', '=', auth()->user()->id)->first();

        // Generar el archivo Excel o PDF según el tipo de archivo solicitado
        $this->prepararRecursosPdf();
        if ($request->fileType == "xlsx") {
            // Generar el archivo Excel y almacenarlo
            Excel::store(new CxpExport($cotizaciones, $fechaCarbon, $bancos_oficiales, $bancos_no_oficiales, $cotizacion, $user, true), 'cotizaciones_cxp.xlsx', 'public');

            // Devolver el archivo Excel como descarga
            return Response::download(storage_path('app/public/cotizaciones_cxp.xlsx'), "cxp.xlsx")->deleteFileAfterSend(true);
        } else {
            // Generar el archivo PDF
            $pdf = PDF::loadView('reporteria.cxp.pdf', compact('cotizaciones', 'fechaCarbon', 'bancos_oficiales', 'bancos_no_oficiales', 'cotizacion', 'user'))->setPaper('a4', 'landscape');

            // Crear un nombre para el archivo PDF
            $fileName = 'cxp_' . date('Ymd_His') . '.pdf';

            // Guardar el archivo PDF en la carpeta de almacenamiento
            $pdf->save(storage_path('app/public/' . $fileName));

            // Devolver el archivo PDF como descarga
            $filePath = storage_path('app/public/' . $fileName);
            return Response::download($filePath, $fileName)->deleteFileAfterSend(true);
        }
    }


    // ==================== V I A J E S ====================
    public function index_viajes()
    {

        /*   $clientes = Client::where('id_empresa', '=', auth()->user()->id_empresa)->orderBy('created_at', 'desc')->get();

          $subclientes = Subclientes::where('id_empresa', '=', auth()->user()->id_empresa)->orderBy('created_at', 'desc')->get();
          $proveedores = Proveedor::where('id_empresa', '=', auth()->user()->id_empresa)->orderBy('created_at', 'desc')->get();
          $estatus = DB::table('cotizaciones')
                      ->where('id_empresa', auth()->user()->id_empresa)
                      ->select('estatus')
                      ->distinct()
                      ->pluck('estatus');
          $asignaciones = Asignaciones::with([
              'Contenedor.Cotizacion.Cliente',
              'Contenedor.Cotizacion.Subcliente',
              'Proveedor',
              'Operador'
          ])
          ->where('id_empresa', auth()->user()->id_empresa)
          ->get();

          $viajesData = $asignaciones->map(function ($a) {
              $numContenedor = $a->Contenedor->num_contenedor;
              if (!is_null($a->Contenedor->Cotizacion->referencia_full)) {
                  $secundaria = Cotizaciones::where('referencia_full', $a->Contenedor->Cotizacion->referencia_full)
                  ->where('jerarquia', 'Secundario')
                  ->with('DocCotizacion.Asignaciones')
                  ->first();

                  if ($secundaria && $secundaria->DocCotizacion) {
                      $numContenedor .= ' / ' . $secundaria->DocCotizacion->num_contenedor;
                  }
              }
              return [
                  'id' => $a->id,
                  'cliente' => $a->Contenedor->Cotizacion->Cliente->nombre ?? '-',
                  'subcliente' => $a->Contenedor->Cotizacion->Subcliente->nombre ?? '-',
                  'origen' => $a->Contenedor->Cotizacion->origen ?? '',
                  'destino' => $a->Contenedor->Cotizacion->destino ?? '',
                  'contenedor' => $numContenedor ?? '',
                  'fecha_salida' => \Carbon\Carbon::parse($a->fecha_inicio)->format('d-m-Y'),
                  'fecha_llegada' => \Carbon\Carbon::parse($a->fecha_fin)->format('d-m-Y'),
                  'estatus' => $a->Contenedor->Cotizacion->estatus ?? '',
                  'proveedor' => $a->Proveedor->nombre ?? '-',
                  'operador' => $a->Operador->nombre ?? '-',
              ];
          })->toArray(); */

        $equipos = $this->equipoService->getTractocamiones();
        return view('reporteria.asignaciones.index', compact('equipos'));
    }

    public function getViajesFiltrados(Request $request)
    {
        $fechaInicio = $request->query('fecha_inicio');
        $fechaFin = $request->query('fecha_fin');
        $idEquipo = $request->query('id_equipo');

        $query = Asignaciones::with([
            'Contenedor.Cotizacion.Cliente',
            'Contenedor.Cotizacion.Subcliente',
            'Proveedor',
            'Operador',
            'Camion'
        ])
        ->whereHas('Contenedor.Cotizacion', function ($query) {
            $query->where('id_empresa', auth()->user()->id_empresa);
        })
        ->whereBetween('fecha_inicio', [
            Carbon::parse($fechaInicio)->startOfDay(),
            Carbon::parse($fechaFin)->endOfDay()
        ]);

        if (!empty($idEquipo)) {
            $query->where('id_camion', $idEquipo);
        }

        $asignaciones = $query->get();

        //  dd(Carbon::parse($fechaFin)->endOfDay(), $asignaciones);

        $viajesData = $asignaciones->map(function ($a) {
            $numContenedor = $a->Contenedor->num_contenedor ?? '';
            $pesoContenedor = $a->Contenedor?->Cotizacion?->peso_contenedor ?? '';
            if (!is_null($a->Contenedor?->Cotizacion?->referencia_full)) {
                $secundaria = Cotizaciones::where('referencia_full', $a->Contenedor->Cotizacion->referencia_full)
                ->where('jerarquia', 'Secundario')
                ->with('DocCotizacion.Asignaciones')
                ->first();

                if ($secundaria) {
                    if ($secundaria->DocCotizacion) {
                        $numContenedor .= ' / ' . $secundaria->DocCotizacion->num_contenedor;
                    }
                    if (!empty($secundaria->peso_contenedor)) {
                        $pesoContenedor = ($pesoContenedor ?: '-') . ' / ' . $secundaria->peso_contenedor;
                    }
                }
            }
            return [
                'id' => $a->id,
                'cliente' => $a->Contenedor->Cotizacion->Cliente->nombre ?? '-',
                'subcliente' => $a->Contenedor->Cotizacion->Subcliente->nombre ?? '-',
                'origen' => $a->Contenedor->Cotizacion->origen ?? '',
                'destino' => $a->Contenedor->Cotizacion->destino ?? '',
                'contenedor' => $numContenedor ?? '',
                'peso_contenedor' => $pesoContenedor ?: '-',
                'camion' => $a->Camion ? ($a->Camion->id_equipo ?: $a->Camion->placas) : '-',
                'fecha_salida' => optional($a->fehca_inicio_guard)->format('d-m-Y'),
                'fecha_llegada' => optional($a->fehca_fin_guard)->format('d-m-Y'),
                'estatus' => $a->Contenedor->Cotizacion->estatus ?? '',
                'proveedor' => $a->Proveedor->nombre ?? '-',
                'operador' => $a->Operador->nombre ?? '-',
            ];
        });

        return response()->json($viajesData);
    }

    public static function getContenedorSecundario($referencia_full)
    {
        if (!is_null($referencia_full)) {
            $secundaria = Cotizaciones::where('referencia_full', $referencia_full)
            ->where('jerarquia', 'Secundario')
            ->with('DocCotizacion.Asignaciones')
            ->first();

            if ($secundaria && $secundaria->DocCotizacion) {
                $numContenedor = ' / ' . $secundaria->DocCotizacion->num_contenedor;
                return $numContenedor;
            }

        }

    }

    public static function getPesoContenedorSecundario($referencia_full)
    {
        if (!is_null($referencia_full)) {
            $secundaria = Cotizaciones::where('referencia_full', $referencia_full)
                ->where('jerarquia', 'Secundario')
                ->first();

            if ($secundaria && !empty($secundaria->peso_contenedor)) {
                return ' / ' . $secundaria->peso_contenedor;
            }
        }
        return '';
    }

    public function advance_viajes(Request $request)
    {
        $clientes = Client::where('id_empresa', auth()->user()->id_empresa)->orderBy('created_at', 'desc')->get();
        $subclientes = Subclientes::where('id_empresa', auth()->user()->id_empresa)->orderBy('created_at', 'desc')->get();
        $proveedores = Proveedor::where('id_empresa', auth()->user()->id_empresa)->orderBy('created_at', 'desc')->get();
        $estatus = DB::table('cotizaciones')
            ->where('id_empresa', auth()->user()->id_empresa)
            ->select('estatus')
            ->distinct()
            ->pluck('estatus');

        $id_client = $request->id_client;
        $id_subcliente = $request->id_subcliente;
        $id_proveedor = $request->id_proveedor;

        $asignaciones = Asignaciones::join('docum_cotizacion', 'asignaciones.id_contenedor', '=', 'docum_cotizacion.id')
            ->join('cotizaciones', 'docum_cotizacion.id_cotizacion', '=', 'cotizaciones.id')
            ->where('asignaciones.id_empresa', auth()->user()->id_empresa)
            ->select('asignaciones.*');

        // ✅ Reemplazamos filtro por fechas anteriores por el nuevo daterange
        $fechaInicio = $request->query('fecha_inicio');
        $fechaFin = $request->query('fecha_fin');

        if ($fechaInicio && $fechaFin) {
            $inicio = Carbon::parse($fechaInicio)->startOfDay();
            $fin = Carbon::parse($fechaFin)->endOfDay();

            $asignaciones = $asignaciones->whereBetween('asignaciones.fehca_inicio_guard', [$inicio, $fin]);
        }

        if (!is_null($id_client)) {
            $asignaciones = $asignaciones->where('cotizaciones.id_cliente', $id_client);

            if (!is_null($id_subcliente) && $id_subcliente !== '') {
                $asignaciones = $asignaciones->where('cotizaciones.id_subcliente', $id_subcliente);
            }
        }

        if (!is_null($id_proveedor)) {
            $asignaciones = $asignaciones->where('asignaciones.id_proveedor', $id_proveedor);
        }

        if ($request->filled('estatus')) {
            $asignaciones = $asignaciones->where('cotizaciones.estatus', $request->estatus);
        }

        if ($request->filled('id_camion')) {
            $asignaciones = $asignaciones->where('asignaciones.id_camion', $request->id_camion);
        }

        $equipos = $this->equipoService->getTractocamiones();

        $asignaciones = $asignaciones->get();

        $viajesData = $asignaciones->map(function ($a) {
            $numContenedor = $a->Contenedor->num_contenedor ?? '';
            $pesoContenedor = $a->Contenedor?->Cotizacion?->peso_contenedor ?? '';
            if (!is_null($a->Contenedor?->Cotizacion?->referencia_full)) {
                $secundaria = Cotizaciones::where('referencia_full', $a->Contenedor->Cotizacion->referencia_full)
                ->where('jerarquia', 'Secundario')
                ->with('DocCotizacion.Asignaciones')
                ->first();

                if ($secundaria) {
                    if ($secundaria->DocCotizacion) {
                        $numContenedor .= ' / ' . $secundaria->DocCotizacion->num_contenedor;
                    }
                    if (!empty($secundaria->peso_contenedor)) {
                        $pesoContenedor = ($pesoContenedor ?: '-') . ' / ' . $secundaria->peso_contenedor;
                    }
                }
            }
            return [
                'id' => $a->id,
                'cliente' => $a->Contenedor->Cotizacion->Cliente->nombre ?? '-',
                'subcliente' => $a->Contenedor->Cotizacion->Subcliente->nombre ?? '-',
                'origen' => $a->Contenedor->Cotizacion->origen ?? '',
                'destino' => $a->Contenedor->Cotizacion->destino ?? '',
                'contenedor' => $numContenedor ?? '',
                'peso_contenedor' => $pesoContenedor ?: '-',
                'camion' => $a->Camion ? ($a->Camion->id_equipo ?: $a->Camion->placas) : '-',
                'fecha_salida' => \Carbon\Carbon::parse($a->fehca_inicio_guard)->format('d-m-Y'),
                'fecha_llegada' => \Carbon\Carbon::parse($a->fehca_fin_guard)->format('d-m-Y'),
                'estatus' => $a->Contenedor->Cotizacion->estatus ?? '',
                'proveedor' => $a->Proveedor->nombre ?? '-',
            ];
        })->toArray();

        return view('reporteria.asignaciones.index', compact(
            'asignaciones',
            'clientes',
            'subclientes',
            'proveedores',
            'estatus',
            'equipos',
            'viajesData'
        ));

    }


    public function export_viajes(Request $request)
    {
        $fecha = date('Y-m-d');
        $fechaCarbon = Carbon::parse($fecha);

        $fileType = $request->input('fileType');
        $exportAll = $request->input('exportAll') === 'true';
        $cotizacionIds = $request->input('cotizacion_ids', []);
        $idCamion = $request->input('id_camion');

        //  Detectar si se exporta todo o solo selección
        if ($exportAll) {
            $queryExport = Asignaciones::with(['Contenedor.Cotizacion.Cliente', 'Contenedor.Cotizacion.Subcliente', 'Camion'])
                ->where('id_empresa', auth()->user()->id_empresa);
            if (!empty($idCamion)) {
                $queryExport->where('id_camion', $idCamion);
            }
            $cotizaciones = $queryExport->get();
        } elseif (!empty($cotizacionIds)) {
            $cotizaciones = Asignaciones::with(['Contenedor.Cotizacion.Cliente', 'Contenedor.Cotizacion.Subcliente', 'Camion'])
                ->whereIn('id', $cotizacionIds)
                ->get();
        } else {
            return back()->with('error', 'No se seleccionaron viajes para exportar.');
        }

        $bancos_oficiales = Bancos::where('tipo', '=', 'Oficial')->get();
        $bancos_no_oficiales = Bancos::where('tipo', '=', 'No Oficial')->get();
        $cotizacion = $cotizaciones->first();
        $user = User::find(auth()->id());

        $empresaEsGlobal = (bool) (optional(auth()->user()?->Empresa)->requiere_unidad_gasto ?? false);
        $separarUnidades = $empresaEsGlobal
            ? ($request->has('separar_unidades') ? $request->boolean('separar_unidades') : true)
            : false;

        if ($fileType === "xlsx") {
            Excel::store(
                new \App\Exports\AsignacionesExport(
                    $cotizaciones,
                    $fechaCarbon,
                    $bancos_oficiales,
                    $bancos_no_oficiales,
                    $cotizacion,
                    $user,
                    $separarUnidades
                ),
                'viajes_' . $fecha . '.xlsx',
                'public'
            );

            return response()->download(
                storage_path('app/public/viajes_' . $fecha . '.xlsx'),
                'viajes_' . $fecha . '.xlsx',
                ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
            )->deleteFileAfterSend(true);
        }

        if ($fileType === "pdf") {
            $this->prepararRecursosPdf();
            $pdf = PDF::loadView('reporteria.asignaciones.pdf', [
                'cotizaciones' => $cotizaciones,
                'fechaCarbon' => $fechaCarbon,
                'bancos_oficiales' => $bancos_oficiales,
                'bancos_no_oficiales' => $bancos_no_oficiales,
                'cotizacion' => $cotizacion,
                'user' => $user,
                'separarUnidades' => $separarUnidades,
            ])->setPaper('a4', 'landscape');

            return $pdf->download('viajes_' . $fecha . '.pdf');
        }


        return back()->with('error', 'Formato no soportado.');
    }


    // ==================== U T I L I D A D E S ====================

    public function index_utilidad()
    {
        $proveedores = \App\Models\Proveedor::where('id_empresa', '=', auth()->user()->id_empresa)->orderBy('nombre', 'asc')->get();
        $equipos = $this->equipoService->getTractocamiones();
        $clientes = $this->reporteriaService->getClientesUtilidad(auth()->user()->id_empresa);
        return view('reporteria.utilidad.index', compact('proveedores', 'equipos', 'clientes'));
    }

    public function advance_utilidad(Request $request)
    {
        $clientes = Client::where('id_empresa', '=', auth()->user()->id_empresa)->orderBy('created_at', 'desc')->get();
        $subclientes = Subclientes::where('id_empresa', '=', auth()->user()->id_empresa)->orderBy('created_at', 'desc')->get();
        $contenedores = DocumCotizacion::join('cotizaciones', 'docum_cotizacion.id_cotizacion', '=', 'cotizaciones.id')
        ->where('docum_cotizacion.num_contenedor', '!=', null)
        ->where('docum_cotizacion.id_empresa', '=', auth()->user()->id_empresa)
        ->where('cotizaciones.estatus', '=', 'Aprobada')
        ->orderBy('docum_cotizacion.created_at', 'desc')->get();

        $id_client = $request->id_client;
        $id_subcliente = $request->id_subcliente;
        $contenedor = $request->contenedor;

        // Construir la consulta inicial
        $asignaciones = Asignaciones::join('docum_cotizacion', 'asignaciones.id_contenedor', '=', 'docum_cotizacion.id')
            ->join('cotizaciones', 'docum_cotizacion.id_cotizacion', '=', 'cotizaciones.id')
            ->where('cotizaciones.id_empresa', auth()->user()->id_empresa)
            ->where('cotizaciones.estatus', 'Aprobada')
            ->select('asignaciones.*', 'cotizaciones.total');

        // Agregar filtros opcionales
        if ($request->fecha_de && $request->fecha_hasta) {
            $inicio = $request->fecha_de;
            $fin = $request->fecha_hasta;
            $asignaciones = $asignaciones->whereBetween('asignaciones.fecha_inicio', [
        Carbon::parse($inicio)->startOfDay(),
        Carbon::parse($fin)->endOfDay()
    ]);
            // ->where('asignaciones.fecha_inicio', '>=', $inicio)
            //                                      ->where('asignaciones.fecha_inicio', '<=', $fin);
        }

        // Obtener los resultados
        $asignaciones = $asignaciones->get();

        $fechaDe = $request->query('fecha_de');
        $fechaHasta = $request->query('fecha_hasta');

        $proveedores = \App\Models\Proveedor::where('id_empresa', '=', auth()->user()->id_empresa)->orderBy('nombre', 'asc')->get();
        $equipos = $this->equipoService->getTractocamiones();

        return view('reporteria.utilidad.index', compact('asignaciones', 'clientes', 'subclientes', 'contenedores', 'fechaDe', 'fechaHasta', 'proveedores', 'equipos'));
    }

    public function getContenedorUtilidad(Request $r)
    {
        $idProveedor = $r->input('id_proveedor');
        $idEquipo = $r->input('id_equipo');
        $idCliente = $r->filled('id_cliente') ? (int) $r->input('id_cliente') : null;
        $info = $this->reporteriaService->getContenedorUtilidad($r->startDate, $r->endDate, auth()->user()->id_empresa, $idProveedor, $idEquipo, $idCliente);
        $contadorPeriodos = Common::contadorPeriodos($r->startDate, $r->endDate);

        $gastosGenerales = $this->reporteriaService->getGastosGeneralesPeriodo(
            $r->startDate,
            $r->endDate,
            auth()->user()->id_empresa,
            $idEquipo ? (int) $idEquipo : null
        );

        return json_encode([
            "Info" => $info,
            "contadorPeriodos" => $contadorPeriodos,
            "Diferidos" => [],
            "GastosGenerales" => $gastosGenerales
        ]);
    }
    public function export_utilidad(Request $request)
    {
        $fechaInicio = $request->input('fechaInicio');
        $fechaFin = $request->input('fechaFin');
        $fileType = $request->input('fileType');
        $idProveedor = $request->input('id_proveedor');
        $idEquipo = $request->input('id_equipo');
        $idCliente = $request->filled('id_cliente') ? (int) $request->input('id_cliente') : null;

        $fecha = date('Y-m-d');
        $fechaCarbon = Carbon::parse($fecha);

        $info = $this->reporteriaService->getContenedorUtilidad($fechaInicio, $fechaFin, auth()->user()->id_empresa, $idProveedor, $idEquipo, $idCliente);
        $cotizaciones = collect($info);

        if ($request->boolean('usarFilasVisibles')) {
            $selectedData = json_decode($request->input('rowData', '[]'), true);
            $selectedData = is_array($selectedData) ? $selectedData : [];
            $selectedIds = collect($selectedData)->pluck('idCotizacion')->filter()->map(fn ($id) => (int) $id)->all();
            $selectedContenedores = collect($selectedData)->pluck('numContenedor')->filter()->all();

            $cotizaciones = $cotizaciones->filter(function ($item) use ($selectedIds, $selectedContenedores) {
                if (!empty($item['idCotizacion'])) {
                    return in_array((int) $item['idCotizacion'], $selectedIds, true);
                }

                return in_array($item['numContenedor'] ?? null, $selectedContenedores, true);
            })->values();
        } elseif ($request->has('rowData') && !empty($request->input('rowData'))) {
            $selectedData = json_decode($request->input('rowData'), true);
            if (is_array($selectedData) && count($selectedData) > 0) {
                $selectedContenedores = collect($selectedData)->pluck('numContenedor')->toArray();
                $cotizaciones = $cotizaciones->filter(function ($item) use ($selectedContenedores) {
                    return in_array($item['numContenedor'], $selectedContenedores);
                })->values();
            }
        }

        $cotizacion = [];
        $user = User::where('id', '=', auth()->user()->id)->first();

        $gastosGenerales = $this->reporteriaService->getGastosGeneralesPeriodo(
            $fechaInicio,
            $fechaFin,
            auth()->user()->id_empresa,
            $idEquipo ? (int) $idEquipo : null
        );

        $gastos = $gastosGenerales->sum('monto_aplicado');
        $utilidad = $cotizaciones->sum('utilidad');

        $totalRows = max(0, (int) $request->input('totalRows', count($info)));
        $selectedRows = $cotizaciones->count();
        $empresaEsGlobal = (bool) (optional(auth()->user()?->Empresa)->requiere_unidad_gasto ?? false);
        $separarUnidades = $empresaEsGlobal
            ? ($request->has('separar_unidades') ? $request->boolean('separar_unidades') : true)
            : false;

        if ($fileType == "xlsx") {
            return Excel::download(
                new \App\Exports\UtilidadExport(
                    $cotizaciones,
                    $fechaCarbon,
                    $cotizacion,
                    $user,
                    $gastos,
                    $gastosGenerales,
                    $utilidad,
                    $fechaInicio,
                    $fechaFin,
                    $totalRows,
                    $selectedRows,
                    $separarUnidades
                ),
                'Resultados_' . now()->format('d-m-Y') . '.xlsx'
            );
        } else {
            $this->prepararRecursosPdf();
            $pdf = PDF::loadView('reporteria.utilidad.pdf', compact(
                'cotizaciones',
                'utilidad',
                'fechaInicio',
                'fechaFin',
                'cotizacion',
                'user',
                'gastos',
                'gastosGenerales',
                'totalRows',
                'selectedRows',
                'separarUnidades'
            ))->setPaper('a4', 'landscape');

            return $pdf->stream('Resultados_rpt.pdf');
        }
    }

    // ==================== D O C U M E N T O S ====================

    public function index_documentos(Request $request)
    {
        $clientes = Client::where('id_empresa', auth()->user()->id_empresa)
            ->orderBy('created_at', 'desc')
            ->get();

        $subclientes = Subclientes::where('id_empresa', auth()->user()->id_empresa)
            ->orderBy('created_at', 'desc')
            ->get();

        $proveedores = Proveedor::where('id_empresa', auth()->user()->id_empresa)
            ->orderBy('created_at', 'desc')
            ->get();

        $equipos = $this->equipoService->getTractocamiones();

        // Construir consulta base
        $cotizacionesQuery = Cotizaciones::query()

            ->where('cotizaciones.id_empresa', auth()->user()->id_empresa)
            ->where('cotizaciones.estatus', '!=', 'Cancelada')
            ->where('cotizaciones.jerarquia', "Principal")
            ->leftJoin('docum_cotizacion', 'cotizaciones.id', '=', 'docum_cotizacion.id_cotizacion')
            ->leftJoin('asignaciones', 'docum_cotizacion.id', '=', 'asignaciones.id_contenedor')
            ->leftJoin('clients', 'cotizaciones.id_cliente', '=', 'clients.id')
            ->select(
                'cotizaciones.id',
                'clients.nombre as cliente',
                'docum_cotizacion.num_contenedor',
                'docum_cotizacion.doc_ccp',
                'docum_cotizacion.boleta_liberacion',
                'docum_cotizacion.doda',
                'cotizaciones.carta_porte',
                'cotizaciones.img_boleta AS boleta_vacio',
                'docum_cotizacion.doc_eir',
                'docum_cotizacion.cima',
                'asignaciones.id_proveedor',
                'asignaciones.fecha_inicio',
                'asignaciones.fecha_fin',
                'cotizaciones.referencia_full',
            )
            ->distinct();


        // Aplicar filtro por fechas si vienen del request
        if ($request->filled('fecha_inicio') && $request->filled('fecha_fin')) {
            $cotizacionesQuery->whereBetween('asignaciones.fecha_inicio', [
                $request->fecha_inicio,
                $request->fecha_fin
            ]);
        }

        if ($request->filled('id_equipo')) {
            $cotizacionesQuery->where('asignaciones.id_camion', $request->id_equipo);
        }

        $cotizaciones = $cotizacionesQuery->get();

        $cotizaciones = $cotizaciones->map(function ($cot) {
            $numContenedor = $cot->num_contenedor;
            $docCCP = $cot->doc_ccp;
            $doda = $cot->doda;
            $boletaLiberacion = $cot->boleta_liberacion;
            $cartaPorte = $cot->carta_porte;
            $boletaVacio = $cot->boleta_vacio;
            $docEir = $cot->doc_eir;

            $tipo = "";
            $eirPrimario = $cot->doc_eir;
            $cimaPrimario = $cot->cima;
            $eirSecundario = null;
            $cimaSecundario = null;

            $proveedorNombre = null;
            if ($cot->id_proveedor) {
                $proveedor = \App\Models\Proveedor::find($cot->id_proveedor);
                $proveedorNombre = $proveedor ? $proveedor->nombre : null;
            }

            if (!is_null($cot->referencia_full)) {
                $secundaria = \App\Models\Cotizaciones::where('referencia_full', $cot->referencia_full)
                    ->where('jerarquia', 'Secundario')
                    ->with('DocCotizacion')
                    ->first();

                if ($secundaria && $secundaria->DocCotizacion) {
                    $eirSecundario = $secundaria->DocCotizacion->doc_eir;
                    $cimaSecundario = $secundaria->DocCotizacion->cima;

                    $docCCP = ($docCCP && $secundaria->DocCotizacion->doc_ccp) ? true : false;
                    $doda = ($doda && $secundaria->DocCotizacion->doda) ? true : false;
                    $docEir = ($docEir && $secundaria->DocCotizacion->doc_eir) ? true : false;
                    $boletaLiberacion = ($boletaLiberacion && $secundaria->DocCotizacion->boleta_liberacion) ? true : false;
                    $cartaPorte = ($cartaPorte && $secundaria->carta_porte) ? true : false;
                    $boletaVacio = ($boletaVacio && $secundaria->img_boleta) ? true : false;
                    $numContenedor .= '/' . $secundaria->DocCotizacion->num_contenedor;
                }

                $tipo = 'Full';
            }

            return [
             "id" => $cot->id,
             "cliente" => $cot->cliente,
             "num_contenedor" => $numContenedor,
             "doc_ccp" => $docCCP,
             "boleta_liberacion" => $boletaLiberacion,
             "doda" => $doda,
             "carta_porte" => $cartaPorte,
             "boleta_vacio" => $boletaVacio,
             "doc_eir" => $docEir,
             "proveedor" => $proveedorNombre,
             "fecha_inicio" => $cot->fecha_inicio,
             "fecha_fin" => $cot->fecha_fin,
             "tipo" => $tipo,
             "cima" => $cot->cima, //  agrega esta línea
             "eir_primario" => $eirPrimario,
                "eir_secundario" => $eirSecundario,
                "cima_primario" => $cimaPrimario,
                "cima_secundario" => $cimaSecundario,
                ];

        });


        return view('reporteria.documentos.index', compact('cotizaciones', 'clientes', 'subclientes', 'proveedores', 'equipos'));
    }

    public function index_validacion_documentos(Request $request)
    {
        abort_if(!auth()->user()->can('generar-pdf-validacion-docs'), 403, 'No autorizado.');

        $clientes = Client::join('client_empresa as ce', 'clients.id', '=', 'ce.id_client')
            ->where('ce.id_empresa', auth()->user()->id_empresa)
            ->where('is_active', 1)
            ->select('clients.*')
            ->orderBy('nombre', 'asc')
            ->get();

        $query = Cotizaciones::where('cotizaciones.id_empresa', auth()->user()->id_empresa)
            ->where('cotizaciones.estatus', '!=', 'Cancelada')
            ->where('cotizaciones.jerarquia', "Principal")
            ->join('docum_cotizacion', 'cotizaciones.id', '=', 'docum_cotizacion.id_cotizacion')
            ->leftJoin('clients', 'cotizaciones.id_cliente', '=', 'clients.id')
            ->leftJoin('asignaciones', 'docum_cotizacion.id', '=', 'asignaciones.id_contenedor')
            ->select(
                'cotizaciones.id',
                'clients.nombre as cliente',
                'docum_cotizacion.num_contenedor',
                'asignaciones.fecha_inicio',
                'cotizaciones.referencia_full'
            )
            ->distinct();

        if ($request->filled('fecha_inicio') && $request->filled('fecha_fin')) {
            $query->whereBetween('asignaciones.fecha_inicio', [
                $request->fecha_inicio,
                $request->fecha_fin
            ]);
        }

        if ($request->filled('num_contenedor')) {
            $numContenedor = trim($request->num_contenedor);
            $query->where('docum_cotizacion.num_contenedor', 'like', "%{$numContenedor}%");
        }

        if ($request->filled('id_cliente')) {
            $query->where('cotizaciones.id_cliente', $request->id_cliente);
        }

        $cotizaciones = $query->orderBy('cotizaciones.id', 'desc')->get();

        return view('reporteria.validacion_documentos.index', compact('cotizaciones', 'clientes'));
    }

    public function pdf_validacion_documentos_multi(Request $request)
    {
        abort_if(!auth()->user()->can('generar-pdf-validacion-docs'), 403, 'No autorizado.');

        $incluirAuditoria = $request->get('incluir_auditoria') == 1;

        $query = Cotizaciones::where('cotizaciones.id_empresa', auth()->user()->id_empresa)
            ->where('cotizaciones.estatus', '!=', 'Cancelada')
            ->where('cotizaciones.jerarquia', "Principal")
            ->join('docum_cotizacion', 'cotizaciones.id', '=', 'docum_cotizacion.id_cotizacion')
            ->leftJoin('asignaciones', 'docum_cotizacion.id', '=', 'asignaciones.id_contenedor');

        if ($request->filled('fecha_inicio') && $request->filled('fecha_fin')) {
            $query->whereBetween('asignaciones.fecha_inicio', [
                $request->fecha_inicio,
                $request->fecha_fin
            ]);
        }

        if ($request->filled('num_contenedor')) {
            $numContenedor = trim($request->num_contenedor);
            $query->where('docum_cotizacion.num_contenedor', 'like', "%{$numContenedor}%");
        }

        if ($request->filled('id_cliente')) {
            $query->where('cotizaciones.id_cliente', $request->id_cliente);
        }

        if ($request->filled('ids')) {
            $ids = is_array($request->ids) ? $request->ids : explode(',', $request->ids);
            $query->whereIn('cotizaciones.id', $ids);
        }

        $cotizaciones = $query->select('cotizaciones.*')->distinct()->get();

        if ($cotizaciones->isEmpty()) {
            return back()->with('error', 'No se encontraron contenedores para generar el reporte.');
        }

        $reporteData = [];
        $columnMap = [
            'carta_porte_xml' => 'Carta Porte XML',
            'carta_porte' => 'Carta Porte PDF',
            'doc_ccp' => 'Formato CCP',
            'ccp' => 'CCP (Folio)',
            'boleta_liberacion' => 'Boleta de liberación',
            'num_boleta_liberacion' => 'Boleta de liberación (Folio)',
            'doda' => 'Doda',
            'num_doda' => 'Doda (Folio)',
            'img_boleta' => 'Prealta - Boleta vacío (Imagen)',
            'fecha_boleta_vacio' => 'Prealta - Boleta vacío (Folio/Fecha)',
            'doc_eir' => 'EIR - Comprobante vacío',
            'fecha_eir' => 'EIR (Folio/Fecha)',
            'evidencia_descarga' => 'Evidencia Descarga',
            'fecha_evidencia_descarga' => 'Evidencia Descarga (Folio/Fecha)',
            'boleta_patio' => 'Boleta Patio',
            'fecha_boleta_patio' => 'Boleta Patio (Folio/Fecha)',
            'num_contenedor' => 'Número de Contenedor',
        ];

        foreach ($cotizaciones as $cotizacion) {
            $documentacion = DocumCotizacion::where('id_cotizacion', '=', $cotizacion->id)->first();
            if (!$documentacion) {
                continue;
            }

            $basePath = public_path("cotizaciones/cotizacion{$cotizacion->id}/");
            $docDefinitions = [
                ['tipo' => 'Carta Porte XML', 'archivo' => $cotizacion->carta_porte_xml ?? null, 'folio' => $documentacion->num_carta_porte ?? null],
                ['tipo' => 'Carta Porte PDF', 'archivo' => $cotizacion->carta_porte ?? null, 'folio' => $documentacion->num_carta_porte ?? null],
                ['tipo' => 'Formato CCP', 'archivo' => $documentacion->doc_ccp ?? null, 'folio' => $documentacion->ccp ?? null],
                ['tipo' => 'Boleta de liberación', 'archivo' => $documentacion->boleta_liberacion ?? null, 'folio' => $documentacion->num_boleta_liberacion ?? null],
                ['tipo' => 'Doda', 'archivo' => $documentacion->doda ?? null, 'folio' => $documentacion->num_doda ?? null],
                ['tipo' => 'Prealta - Boleta vacío', 'archivo' => $cotizacion->img_boleta ?? null, 'folio' => $documentacion->fecha_boleta_vacio ?? null],
                ['tipo' => 'EIR - Comprobante vacío', 'archivo' => $documentacion->doc_eir ?? null, 'folio' => $cotizacion->fecha_eir ?? null],
                ['tipo' => 'Evidencia Descarga', 'archivo' => $documentacion->evidencia_descarga ?? null, 'folio' => $documentacion->fecha_evidencia_descarga ?? null],
                ['tipo' => 'Boleta Patio', 'archivo' => $documentacion->boleta_patio ?? null, 'folio' => $documentacion->fecha_boleta_patio ?? null],
            ];

            $docs = [];
            foreach ($docDefinitions as $def) {
                $archivo = $def['archivo'];
                $exists = false;
                $size = 'N/A';
                $ext = 'N/A';
                $fecha_carga = 'N/A';

                if (!empty($archivo)) {
                    $filePath = $basePath . $archivo;
                    if (file_exists($filePath)) {
                        $exists = true;
                        $sizeBytes = filesize($filePath);
                        if ($sizeBytes >= 1048576) {
                            $size = round($sizeBytes / 1048576, 2) . ' MB';
                        } elseif ($sizeBytes >= 1024) {
                            $size = round($sizeBytes / 1024, 2) . ' KB';
                        } else {
                            $size = $sizeBytes . ' B';
                        }
                        $ext = strtoupper(pathinfo($filePath, PATHINFO_EXTENSION));
                        $fecha_carga = date('d-m-Y H:i:s', filemtime($filePath));
                    } else {
                        $ext = strtoupper(pathinfo($archivo, PATHINFO_EXTENSION));
                    }
                }

                $docs[] = [
                    'tipo' => $def['tipo'],
                    'archivo' => $archivo ?? 'No cargado',
                    'extension' => $ext,
                    'tamanio' => $size,
                    'fecha_carga' => $fecha_carga,
                    'folio' => $def['folio'] ?? 'No asignado',
                    'existe' => $exists,
                ];
            }

            $auditLogs = [];
            if ($incluirAuditoria) {
                $logsRaw = \App\Models\ActivityLog::where(function($query) use ($cotizacion, $documentacion) {
                    $query->where('model', 'Cotizaciones')->where('model_id', $cotizacion->id);
                    $query->orWhere(function($q) use ($documentacion) {
                        $q->where('model', 'DocumCotizacion')->where('model_id', $documentacion->id);
                    });
                })
                ->with('user')
                ->orderBy('created_at', 'desc')
                ->get();

                foreach ($logsRaw as $log) {
                    $old = $log->old_values ?? [];
                    $new = $log->new_values ?? [];
                    $details = [];

                    if ($log->action == 'created') {
                        foreach ($new as $key => $val) {
                            if (array_key_exists($key, $columnMap) && !empty($val)) {
                                $details[] = "Inicializó " . $columnMap[$key] . " con valor: " . $val;
                            }
                        }
                    } else {
                        foreach ($new as $key => $val) {
                            if (array_key_exists($key, $columnMap)) {
                                $oldVal = $old[$key] ?? 'N/A';
                                $details[] = "Modificó " . $columnMap[$key] . " de '" . (is_array($oldVal) ? json_encode($oldVal) : $oldVal) . "' a '" . (is_array($val) ? json_encode($val) : $val) . "'";
                            }
                        }
                    }

                    if (!empty($details)) {
                        $auditLogs[] = [
                            'fecha' => $log->created_at_local,
                            'usuario' => $log->user->name ?? 'Sistema',
                            'accion' => $log->action,
                            'detalles' => $details,
                        ];
                    }
                }
            }

            $reporteData[] = [
                'cotizacion' => $cotizacion,
                'documentacion' => $documentacion,
                'docs' => $docs,
                'auditLogs' => $auditLogs,
            ];
        }

        $configuracion = \App\Models\Configuracion::first();
        $fechaCarbon = \Carbon\Carbon::now('America/Mexico_City');

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('cotizaciones.pdf_validacion_docs_multi', compact('reporteData', 'incluirAuditoria', 'configuracion', 'fechaCarbon'));
        return $pdf->download('reporte_validacion_documentos_' . date('d_m_Y_H_i_s') . '.pdf');
    }




    public function advance_documentos(Request $request)
    {
        $clientes = Client::where('id_empresa', auth()->user()->id_empresa)
->where('is_active', 1 )
        ->orderBy('created_at', 'desc')->get();
        $subclientes = Subclientes::where('id_empresa', auth()->user()->id_empresa)->orderBy('created_at', 'desc')->get();
        $equipos = $this->equipoService->getTractocamiones();

        $id_client = $request->id_client;
        $id_subcliente = $request->id_subcliente;

        // Construir la consulta inicial
        $cotizaciones = Cotizaciones::join('docum_cotizacion', 'cotizaciones.id', '=', 'docum_cotizacion.id_cotizacion')
            ->where('cotizaciones.id_empresa', auth()->user()->id_empresa)
            ->where('cotizaciones.estatus', 'Aprobada')
            ->select(
                'cotizaciones.id',
                'docum_cotizacion.num_contenedor',
                'docum_cotizacion.doc_ccp',
                'docum_cotizacion.boleta_liberacion',
                'docum_cotizacion.doda',
                'cotizaciones.carta_porte',
                'cotizaciones.img_boleta AS boleta_vacio',
                'docum_cotizacion.doc_eir',
                DB::raw('EXISTS(SELECT 1 FROM docum_cotizacion WHERE docum_cotizacion.id_cotizacion = cotizaciones.id) as documentos_existen')
            );

        if ($id_client !== null) {
            $cotizaciones = $cotizaciones->where('cotizaciones.id_cliente', $id_client);

            if ($id_subcliente !== null && $id_subcliente !== '') {
                $cotizaciones = $cotizaciones->where('cotizaciones.id_subcliente', $id_subcliente);
            }
        }

        if ($request->filled('id_equipo')) {
            $cotizaciones = $cotizaciones->join('asignaciones', 'docum_cotizacion.id', '=', 'asignaciones.id_contenedor')
                ->where('asignaciones.id_camion', $request->id_equipo);
        }

        // Obtener los resultados
        $cotizaciones = $cotizaciones->get();

        $proveedores = Proveedor::where('id_empresa', auth()->user()->id_empresa)->orderBy('created_at', 'desc')->get();

        return view('reporteria.documentos.index', compact('cotizaciones', 'clientes', 'subclientes', 'equipos', 'proveedores'));
    }




    public function export_documentos(Request $request)
    {

        ini_set('memory_limit', '512M');
        ini_set('max_execution_time', 120);
        $fecha = date('Y-m-d');
        $fechaCarbon = Carbon::parse($fecha);
        $cotizacionIds = $request->input('selected_ids', []);

        if (empty($cotizacionIds)) {
            return response()->json([
                'success' => false,
                'message' => 'No se seleccionaron cotizaciones.'
            ], 400);
        }

        $cotizaciones1 = Cotizaciones::join('docum_cotizacion', 'cotizaciones.id', '=', 'docum_cotizacion.id_cotizacion')
            ->leftJoin('asignaciones', 'docum_cotizacion.id', '=', 'asignaciones.id_contenedor')
            ->leftJoin('equipos', 'asignaciones.id_camion', '=', 'equipos.id')
            ->whereIn('cotizaciones.id', $cotizacionIds)
            ->where('cotizaciones.jerarquia', "Principal")
            ->select(
                'docum_cotizacion.id as id_docum_cotizacion',
                'docum_cotizacion.num_contenedor',
                'docum_cotizacion.doc_ccp',
                'docum_cotizacion.boleta_liberacion',
                'docum_cotizacion.doda',
                'cotizaciones.carta_porte',
                'docum_cotizacion.boleta_vacio',
                'docum_cotizacion.doc_eir',
                'docum_cotizacion.cima',
                'cotizaciones.referencia_full',
                'asignaciones.id_camion',
                'equipos.id_equipo as camion_codigo',
                'equipos.marca as camion_marca',
                'equipos.placas as camion_placas'
            )
            ->get();

        $cotizacion = Cotizaciones::whereIn('id', $cotizacionIds)->get();

        $cotizaciones = $cotizaciones1->map(function ($cot) {
            $numContenedor = $cot->num_contenedor;
            $docCCP = $cot->doc_ccp;
            $doda = $cot->doda;
            $boletaLiberacion = $cot->boleta_liberacion;
            $cartaPorte = $cot->carta_porte;
            $boletaVacio = $cot->boleta_vacio;
            $docEir = $cot->doc_eir;
            $tipo = "";

            // Nuevos campos para EIR y CIMA individuales
            $eirPrimario = $docEir;
            $cimaPrimario = $cot->cima;
            $eirSecundario = null;
            $cimaSecundario = null;

            if (!is_null($cot->referencia_full)) {
                $secundaria = \App\Models\Cotizaciones::where('referencia_full', $cot->referencia_full)
                    ->where('jerarquia', 'Secundario')
                    ->with('DocCotizacion')
                    ->first();

                if ($secundaria && $secundaria->DocCotizacion) {
                    $eirSecundario = $secundaria->DocCotizacion->doc_eir;
                    $cimaSecundario = $secundaria->DocCotizacion->cima;

                    $docCCP = ($docCCP && $secundaria->DocCotizacion->doc_ccp) ? true : false;
                    $doda = ($doda && $secundaria->DocCotizacion->doda) ? true : false;
                    $docEir = ($docEir && $secundaria->DocCotizacion->doc_eir) ? true : false;
                    $boletaLiberacion = ($boletaLiberacion && $secundaria->DocCotizacion->boleta_liberacion) ? true : false;
                    $cartaPorte = ($cartaPorte && $secundaria->carta_porte) ? true : false;
                    $boletaVacio = ($boletaVacio && $secundaria->img_boleta) ? true : false;

                    $numContenedor .= ' / ' . $secundaria->DocCotizacion->num_contenedor;
                    $tipo = "Full";
                }
            }

            $textoUnidad = 'SIN UNIDAD ASIGNADA';
            if ($cot->id_camion) {
                $codigo = $cot->camion_codigo ?: ($cot->camion_placas ?: 'UNIDAD #' . $cot->id_camion);
                $textoUnidad = trim((string) $codigo);
            }

            return [
                "id" => $cot->id,
                "cliente" => $cot->cliente ?? null,
                "num_contenedor" => $numContenedor,
                "doc_ccp" => $docCCP,
                "boleta_liberacion" => $boletaLiberacion,
                "doda" => $doda,
                "carta_porte" => $cartaPorte,
                "boleta_vacio" => $boletaVacio,
                "doc_eir" => $docEir,
                "id_proveedor" => $cot->id_proveedor ?? null,
                "fecha_inicio" => $cot->fecha_inicio ?? null,
                "fecha_fin" => $cot->fecha_fin ?? null,
                "tipo" => $tipo,
                "cima" => $cot->cima,

                // 👇 Agregados para PDF dinámico
                "eir_primario" => $eirPrimario,
                "eir_secundario" => $eirSecundario,
                "cima_primario" => $cimaPrimario,
                "cima_secundario" => $cimaSecundario,
                "id_camion" => $cot->id_camion,
                "unidad" => $textoUnidad,
            ];
        });


        $user = auth()->user();
        $empresaEsGlobal = (bool) (optional(auth()->user()?->Empresa)->requiere_unidad_gasto ?? false);
        $separarUnidades = $empresaEsGlobal
            ? ($request->has('separar_unidades') ? $request->boolean('separar_unidades') : true)
            : false;

        if ($request->fileType === 'xlsx') {
            return Excel::download(
                new \App\Exports\DocumentosExport($cotizaciones, $fechaCarbon, $cotizacion, $user, $separarUnidades),
                'documentos.xlsx'
            );
        }

        if ($request->fileType === 'pdf') {
            $this->prepararRecursosPdf();
            $pdf = PDF::loadView('reporteria.documentos.pdf', compact('cotizaciones', 'fechaCarbon', 'cotizacion', 'user', 'separarUnidades'))
                ->setPaper('a4', 'landscape');
            return $pdf->download('documentos.pdf');
        }


        return response()->json([
            'success' => false,
            'message' => 'Tipo de archivo no soportado.'
        ], 400);
    }




    // ==================== L I Q U I D A D O S CXC ====================
    public function index_liquidados_cxc()
    {
        $idEmpresa = auth()->user()->id_empresa;
        $clientes = Client::where('id_empresa', '=', $idEmpresa)->orderBy('nombre', 'asc')->get();
        $subclientes = Subclientes::where('id_empresa', '=', $idEmpresa)->orderBy('nombre', 'asc')->get();
        $equipos = $this->equipoService->getTractocamiones($idEmpresa);

        $cotizaciones = collect();
        $registrosBanco = collect();

        return view('reporteria.liquidados.cxc.index', compact('clientes', 'subclientes', 'equipos', 'cotizaciones', 'registrosBanco'));
    }

    public function advance_liquidados_cxc(Request $request)
    {
        $idEmpresa = auth()->user()->id_empresa;
        $clientes = Client::where('id_empresa', '=', $idEmpresa)->orderBy('nombre', 'asc')->get();
        $subclientes = Subclientes::where('id_empresa', '=', $idEmpresa)->orderBy('nombre', 'asc')->get();
        $equipos = $this->equipoService->getTractocamiones($idEmpresa);

        $filters = $request->only(['id_client', 'id_subcliente', 'id_unidad', 'fecha_inicio', 'fecha_fin']);

        $cotizaciones = $this->reporteriaService->getLiquidadosCxc($filters, $idEmpresa);
        $registrosBanco = $this->reporteriaService->getRegistrosBancoEntrada($cotizaciones);

        return view('reporteria.liquidados.cxc.index', compact('clientes', 'subclientes', 'equipos', 'cotizaciones', 'registrosBanco'));
    }

    public function export_liquidados_cxc(Request $request)
    {
        $cotizacionIds = $request->input('selected_ids', []);
        if (empty($cotizacionIds)) {
            return redirect()->back()->with('error', 'No se seleccionaron cotizaciones.');
        }

        $empresaEsGlobal = (bool) (optional(auth()->user()?->Empresa)->requiere_unidad_gasto ?? false);
        $separarUnidades = $empresaEsGlobal
            ? ($request->has('separar_unidades') ? $request->boolean('separar_unidades') : true)
            : false;

        return $this->reporteriaService->exportLiquidadosCxc($cotizacionIds, $request->input('fileType', 'pdf'), $separarUnidades);
    }


    // ==================== L I Q U I D A D O S CXP ====================

    public function index_liquidados_cxp()
    {
        $idEmpresa = auth()->user()->id_empresa;
        $proveedores = Proveedor::where('id_empresa', '=', $idEmpresa)->orderBy('nombre', 'asc')->get();
        $equipos = $this->equipoService->getTractocamiones($idEmpresa);

        $cotizaciones = collect();
        $proveedor_cxp = null;

        return view('reporteria.liquidados.cxp.index', compact('proveedores', 'equipos', 'cotizaciones', 'proveedor_cxp'));
    }

    public function advance_liquidados_cxp(Request $request)
    {
        $idEmpresa = auth()->user()->id_empresa;
        $proveedores = Proveedor::where('id_empresa', '=', $idEmpresa)->orderBy('nombre', 'asc')->get();
        $equipos = $this->equipoService->getTractocamiones($idEmpresa);

        $id_proveedor = $request->id_proveedor;
        $filters = $request->only(['id_proveedor', 'id_unidad', 'fecha_inicio', 'fecha_fin']);

        $cotizaciones = $this->reporteriaService->getLiquidadosCxp($filters, $idEmpresa);

        $proveedor_cxp = null;
        if (!empty($id_proveedor)) {
            $proveedor_cxp = Proveedor::where('id', $id_proveedor)->first();
        }

        return view('reporteria.liquidados.cxp.index', compact('proveedores', 'equipos', 'cotizaciones', 'proveedor_cxp'));
    }

    public function export_liquidados_cxp(Request $request)
    {
        $cotizacionIds = $request->input('selected_ids', []);
        if (empty($cotizacionIds)) {
            return redirect()->back()->with('error', 'No se seleccionaron cotizaciones.');
        }

        $empresaEsGlobal = (bool) (optional(auth()->user()?->Empresa)->requiere_unidad_gasto ?? false);
        $separarUnidades = $empresaEsGlobal && $request->boolean('separar_unidades', false);

        return $this->reporteriaService->exportLiquidadosCxp($cotizacionIds, $request->input('fileType', 'pdf'), $separarUnidades);
    }


    // Dentro de ReporteriaController.php

    public function index_gxp(Request $request)
    {
        $status = $request->input('status', 'por_pagar');
        $equipos = $this->equipoService->getTractocamiones();

        return view('reporteria.gxp.index', compact('equipos'));
    }



    public function getGastosPorPagarData(Request $request)
    {
        $idEmpresa = auth()->user()->id_empresa;
        $status = $request->input('status', 'por_pagar');
        $idEquipo = $request->input('id_equipo');

        $query = \App\Models\GastoImputacion::join('gastos', 'gastos.id', '=', 'gasto_imputaciones.gasto_id')
            ->whereNull('gastos.deleted_at')
            ->where('gastos.id_empresa', $idEmpresa)
            ->whereIn('gasto_imputaciones.tipo_imputacion', ['operador', 'viaje', 'equipo', 'cotizacion'])
            ->select('gasto_imputaciones.*', 'gastos.concepto as motivo_gasto', 'gastos.id_equipo as gasto_id_equipo');

        if ($status === 'por_pagar') {
            $query->where('gastos.estatus', '!=', 'cancelado')
                  ->where('gastos.estatus', '!=', 'pagado');
        } elseif ($status === 'pagados') {
            $query->where('gastos.estatus', 'pagado');
        } elseif ($status === 'todos') {
            $query->where('gastos.estatus', '!=', 'cancelado');
        }

        if (!empty($idEquipo)) {
            $query->where(function ($q) use ($idEquipo) {
                $q->where('gastos.id_equipo', $idEquipo)
                  ->orWhere(function ($sub) use ($idEquipo) {
                      $sub->where('gasto_imputaciones.imputable_type', \App\Models\Equipo::class)
                          ->where('gasto_imputaciones.imputable_id', $idEquipo);
                  })
                  ->orWhereHas('gasto.vinculos', function ($sub) use ($idEquipo) {
                      $sub->where(function ($v1) use ($idEquipo) {
                          $v1->where('tipo_vinculo', 'unidad')->where('vinculable_id', $idEquipo);
                      })->orWhere(function ($v2) use ($idEquipo) {
                          $v2->where('tipo_vinculo', 'asignacion')
                             ->whereHasMorph('vinculable', [\App\Models\Asignaciones::class], function ($a) use ($idEquipo) {
                                 $a->where('id_camion', $idEquipo);
                             });
                      });
                  });
            });
        }

        $gastos = $query->get();

        $gastos->load([
            'imputable',
            'gasto.equipo',
            'gasto.vinculos' => function ($q) {
                $q->whereIn('tipo_vinculo', ['asignacion', 'unidad']);
            },
            'gasto.vinculos.vinculable' => function (\Illuminate\Database\Eloquent\Relations\MorphTo $morphTo) {
                $morphTo->morphWith([
                    \App\Models\Asignaciones::class => [
                        'Operador',
                        'Camion',
                        'Contenedor.Cotizacion.Cliente',
                        'Contenedor.Cotizacion.Subcliente',
                    ],
                ]);
            },




        ]);

        $data = $gastos->map(function ($g) {
            $vinculoAsignacion = $g->gasto?->vinculos?->firstWhere('tipo_vinculo', 'asignacion');
            $asignacion = ($vinculoAsignacion && $vinculoAsignacion->vinculable instanceof \App\Models\Asignaciones) ? $vinculoAsignacion->vinculable : null;
            if (!$asignacion && $g->imputable instanceof \App\Models\Asignaciones) {
                $asignacion = $g->imputable;
            }

            $vinculoUnidad = $g->gasto?->vinculos?->firstWhere('tipo_vinculo', 'unidad');
            $equipoDirecto = $g->gasto?->equipo;
            $equipoNombre = $equipoDirecto ? ($equipoDirecto->id_equipo ?: $equipoDirecto->placas) : null;
            if (!$equipoNombre && $vinculoUnidad && $vinculoUnidad->vinculable instanceof \App\Models\Equipo) {
                $equipoNombre = $vinculoUnidad->vinculable->id_equipo ?: $vinculoUnidad->vinculable->placas;
            }
            if (!$equipoNombre && $asignacion && $asignacion->Camion) {
                $equipoNombre = $asignacion->Camion->id_equipo ?: $asignacion->Camion->placas;
            }
            if (!$equipoNombre && $g->imputable instanceof \App\Models\Equipo) {
                $equipoNombre = $g->imputable->id_equipo ?: $g->imputable->placas;
            }

            $proveedorNombre = '-';
            if ($asignacion && $asignacion->id_proveedor) {
                $proveedor = \App\Models\Proveedor::find($asignacion->id_proveedor);
                $proveedorNombre = $proveedor?->nombre ?? '-';
            }

            return [
                'id' => $g->id,
                'equipo' => $equipoNombre ?? '-',
                'operador' => $g->tipo_imputacion === 'operador' ? ($g->imputable?->nombre ?? '-') : ($asignacion?->Operador?->nombre ?? '-'),
                'cliente' => optional($asignacion?->Contenedor?->Cotizacion?->Cliente)->nombre ?? '-',
                'subcliente' => optional($asignacion?->Contenedor?->Cotizacion?->Subcliente)->nombre ?? '-',
                'num_contenedor' => optional($asignacion?->Contenedor)->num_contenedor ?? '-',
                'monto' => $g->monto_imputado ?? 0,
                'motivo' => $g->motivo_gasto ?? 'Gasto pendiente',
                'fecha_movimiento' => $g->created_at ? Carbon::parse($g->created_at)->format('Y-m-d') : null,
                'fecha_aplicacion' => $g->fecha_imputacion ? Carbon::parse($g->fecha_imputacion)->format('Y-m-d') : null,
                'fecha_inicio' => $asignacion?->fecha_inicio ? Carbon::parse($asignacion->fecha_inicio)->format('Y-m-d') : null,
                'fecha_fin' => $asignacion?->fecha_fin ? Carbon::parse($asignacion->fecha_fin)->format('Y-m-d') : null,
                'proveedor' => $proveedorNombre,
            ];
        });

        if ($request->filled('from') && $request->filled('to')) {
            $from = $request->input('from');
            $to = $request->input('to');
            $data = $data->filter(function ($item) use ($from, $to) {
                if (!$item['fecha_inicio']) return false;
                return $item['fecha_inicio'] >= $from && $item['fecha_inicio'] <= $to;
            })->values();
        }

        return response()->json($data);
    }


    public function exportGastosPorPagar(Request $request)
    {
        try {
            $ids = $request->input('selected_ids', []);
            $status = $request->input('status', 'por_pagar');
            $fileType = $request->input('fileType');
            $empresaEsGlobal = (bool) (optional(auth()->user()?->Empresa)->requiere_unidad_gasto ?? false);
        $separarUnidades = $empresaEsGlobal
            ? ($request->has('separar_unidades') ? $request->boolean('separar_unidades') : true)
            : false;

            $export = new \App\Exports\GastosPorPagarExport($ids, $status, $separarUnidades);

            if ($fileType === 'xlsx') {
                return \Maatwebsite\Excel\Facades\Excel::download($export, 'gastos_por_pagar.xlsx');
            }

            if ($fileType === 'pdf') {
                $this->prepararRecursosPdf();
                $data = $export->getGastosData();

                return PDF::loadView('reporteria.gxp.pdf', [
                    'gastos' => $data['gastos'],
                    'status' => $data['status'],
                    'empresa' => auth()->user()->Empresa->nombre ?? 'Sin Empresa',
                    'separarUnidades' => $separarUnidades
                ])->setPaper('a4', 'landscape')->download('gastos_por_pagar.pdf');
            }


            return response()->json(['error' => 'Tipo de archivo no válido'], 400);

        } catch (\Throwable $e) {
            Log::error('Error al exportar gastos', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ]);

            return response()->json(['error' => 'Error interno del servidor'], 500);
        }
    }

    public function indexVXC()
    {
        $user = auth()->user();

        if (!$user->hasRole('Proveedor')) {
            abort(403, 'No autorizado');
        }

        $rfc = $user->rfc;

        $cotizaciones = Cotizaciones::whereHas('DocCotizacion.Asignaciones.Proveedor', function ($query) use ($rfc) {
            $query->where('rfc', $rfc);
        })
        ->where('restante', '>', 0)
        ->where('estatus', '!=', 'Cancelada')
        ->with([
            'DocCotizacion.Asignaciones.Proveedor',
            'DocCotizacion',
            'Subcliente'
        ])
        ->get();

        $totalGenerado = $cotizaciones->sum('restante');

        $retenido = $cotizaciones->filter(function ($c) {
            return !$c->carta_porte || !$c->carta_porte_xml;
        })->sum('restante');

        $pagoNeto = $cotizaciones->filter(function ($c) {
            return $c->carta_porte && $c->carta_porte_xml;
        })->sum('restante');

        return view('reporteria.vxc.index', compact('cotizaciones', 'totalGenerado', 'retenido', 'pagoNeto'));
    }




    public function dataVXC()
    {
        $user = auth()->user();

        if (!$user->hasRole('Proveedor')) {
            abort(403, 'No autorizado');
        }

        $rfc = $user->rfc;

        $cotizaciones = Cotizaciones::whereHas('DocCotizacion.Asignaciones.Proveedor', function ($query) use ($rfc) {
            $query->where('rfc', $rfc);
        })
        ->where('restante', '>', 0)
        ->where('estatus', '!=', 'Cancelada')
        ->with([
            'DocCotizacion.Asignaciones.Proveedor',
            'DocCotizacion',
            'Subcliente'
        ])
        ->get()
        ->map(function ($c) {
            return [
                'id' => $c->id,
                'restante' => $c->restante,
                'tipo_viaje' => $c->tipo_viaje ?? 'Subcontratado',
                'estatus' => $c->estatus === 'Aprobada' ? 'En curso' : $c->estatus,
                'subcliente' => $c->Subcliente->nombre ?? '-',
                'num_contenedor' => $c->DocCotizacion->num_contenedor ?? '-',
                'proveedor' => $c->DocCotizacion->Asignaciones->Proveedor->nombre ?? '-',
                'carta_porte' => $c->carta_porte ?? false,
                'carta_porte_xml' => $c->carta_porte_xml ?? false
            ];
        });

        return response()->json($cotizaciones);
    }


    public function exportarVXC(Request $request)
    {
        try {
            $tipo = $request->input('tipo');

            $cotizaciones = collect($request->input('cotizaciones', []));
            $totalGenerado = $request->input('totales.totalGenerado', 0);
            $retenido = $request->input('totales.retenido', 0);
            $pagoNeto = $request->input('totales.pagoNeto', 0);

            if ($tipo === 'pdf') {
                $this->prepararRecursosPdf();
                $pdf = PDF::loadView('reporteria.vxc.pdf', [
                    'cotizaciones' => $cotizaciones,
                    'totalGenerado' => $totalGenerado,
                    'retenido' => $retenido,
                    'pagoNeto' => $pagoNeto
                ])->setPaper('A4', 'landscape');

                return $pdf->download('viajes_por_cobrar.pdf');
            }

            if ($tipo === 'excel') {
                return Excel::download(
                    new \App\Exports\VXCExport($cotizaciones, $totalGenerado, $retenido, $pagoNeto),
                    'viajes_por_cobrar.xlsx'
                );
            }

            return response()->json(['error' => 'Tipo de exportación no válido.'], 400);
        } catch (\Throwable $e) {
            return response()->json([
                'error' => 'Error interno',
                'message' => $e->getMessage(),
                'line' => $e->getLine(),
                'file' => $e->getFile(),
            ], 500);
        }
    }


public function indexRendimiento()
{
    $isAdmin = auth()->user()->es_admin;

    $equiposConViajes = Asignaciones::query()
        ->select('id_camion')
        ->whereNotNull('id_camion')
        ->distinct();

    $equipos = Equipo::query()
        ->whereIn('id', $equiposConViajes)
        ->when(!$isAdmin, function ($query) {
            $query->where('id_empresa', auth()->user()->id_empresa);
        })
        ->where('tipo', 'Tractos / Camiones')
        ->orderBy('id_equipo')
        ->get();

    return view('reporteria.rendimiento.index', compact('equipos'));
}

    // public function dataRendimiento(Request $request)
    // {
    //       $data = $request->validate([
    //     'unidad_id' => ['required', 'integer'],
    //     'fecha_inicio' => ['required', 'date'],
    //     'fecha_fin' => ['required', 'date', 'after_or_equal:fecha_inicio'],
    // ]);

    // $unidadId = $data['unidad_id'];
    // $fechaInicio = $data['fecha_inicio'];
    // $fechaFin = $data['fecha_fin'];

    // $filtroPrincipal = function ($q) {
    //     $q->where(function ($q2) {
    //         $q2->where('jerarquia', '!=', 'Secundario')
    //             ->orWhereNull('jerarquia');
    //     });
    // };

    // $asignacionesBase = Asignaciones::query()
    //     ->with([
    //         'Contenedor.Cotizacion',
    //         'Operador',
    //         'Camion',
    //     ])
    //     ->where('id_camion', $unidadId)
    //     ->whereDate('fecha_inicio', '>=', $fechaInicio)
    //     ->whereDate('fecha_inicio', '<=', $fechaFin)
    //     ->whereHas('Contenedor.Cotizacion', $filtroPrincipal)
    //     ->orderBy('fecha_inicio')
    //     ->orderBy('id')
    //     ->get()
    //     ->values();

    // $ultimoViaje = $asignacionesBase->last();

    // $asignacionExtra = null;

    // if ($ultimoViaje) {
    //     $asignacionExtra = Asignaciones::query()
    //         ->with([
    //             'Contenedor.Cotizacion',
    //             'Operador',
    //             'Camion',
    //         ])
    //         ->where('id_camion', $unidadId)
    //         ->whereHas('Contenedor.Cotizacion', $filtroPrincipal)
    //         ->where(function ($q) use ($ultimoViaje) {
    //             $q->where('fecha_inicio', '>', $ultimoViaje->fecha_inicio)
    //                 ->orWhere(function ($q2) use ($ultimoViaje) {
    //                     $q2->where('fecha_inicio', $ultimoViaje->fecha_inicio)
    //                         ->where('id', '>', $ultimoViaje->id);
    //                 });
    //         })
    //         ->orderBy('fecha_inicio')
    //         ->orderBy('id')
    //         ->first();
    // }

    // /*
    //  * Esta colección incluye el viaje extra solo para poder tomar
    //  * los litros del siguiente viaje.
    //  */
    // $asignacionesParaCalculo = $asignacionExtra
    //     ? $asignacionesBase->concat([$asignacionExtra])->values()
    //     : $asignacionesBase->values();

    // $obtenerTextoContenedor = function ($asignacion) {
    //     $contenedor = $asignacion?->Contenedor;
    //     $cotizacion = $contenedor?->Cotizacion;

    //     $numContenedor = $contenedor?->num_contenedor ?? 'S/N';

    //     if ($cotizacion?->referencia_full) {
    //         $cotizacionSecundaria = Cotizaciones::query()
    //             ->with('DocCotizacion')
    //             ->where('referencia_full', $cotizacion->referencia_full)
    //             ->where('jerarquia', 'Secundario')
    //             ->first();

    //         if ($cotizacionSecundaria) {
    //             $docSecundario = $cotizacionSecundaria->DocCotizacion;

    //             if ($docSecundario instanceof \Illuminate\Support\Collection) {
    //                 $numSecundario = $docSecundario->first()?->num_contenedor;
    //             } else {
    //                 $numSecundario = $docSecundario?->num_contenedor;
    //             }

    //             $numContenedor .= ' / ' . ($numSecundario ?? 'S/N');
    //         }
    //     }

    //     return $numContenedor;
    // };

    // $rows = $asignacionesBase->map(function ($asignacion, $index) use ($asignacionesParaCalculo, $obtenerTextoContenedor) {
    //     $contenedor = $asignacion->Contenedor;
    //     $cotizacion = $contenedor?->Cotizacion;

    //     $siguienteAsignacion = $asignacionesParaCalculo->get($index + 1);
    //     $cotizacionSiguiente = $siguienteAsignacion?->Contenedor?->Cotizacion;

    //     /*
    //      * Datos propios del viaje actual.
    //      */
    //     $km = (float) ($cotizacion?->km_recorridos ?? 0);
    //     $litrosCapturadosViaje = (float) ($cotizacion?->litros_diesel ?? 0);

    //     /*
    //      * Fórmula correcta:
    //      * El consumo del viaje actual se toma de la carga del siguiente viaje.
    //      */
    //     $litrosCalculoConsumo = (float) ($cotizacionSiguiente?->litros_diesel ?? 0);

    //     $rendimiento = $litrosCalculoConsumo > 0
    //         ? round($km / $litrosCalculoConsumo, 3)
    //         : null;

    //     $consumoLitrosPor100Km = $km > 0 && $litrosCalculoConsumo > 0
    //         ? round(($litrosCalculoConsumo / $km) * 100, 3)
    //         : null;

    //     $observacion = null;

    //     if (!$siguienteAsignacion) {
    //         $observacion = 'Pendiente de siguiente carga para calcular consumo';
    //     } elseif ($km <= 0 && $litrosCalculoConsumo <= 0) {
    //         $observacion = 'Sin KM y sin litros para cálculo';
    //     } elseif ($km <= 0) {
    //         $observacion = 'Sin KM capturados';
    //     } elseif ($litrosCalculoConsumo <= 0) {
    //         $observacion = 'El siguiente viaje no tiene litros capturados';
    //     }

    //     return [
    //         'asignacion_id' => $asignacion->id,
    //         'cotizacion_id' => $cotizacion?->id,
    //         'contenedor_id' => $contenedor?->id,
    //         'peso_contenedor' => $cotizacion?->peso_contenedor ?? 0,

    //         'fecha_inicio' => $asignacion->fecha_inicio
    //             ? Carbon::parse($asignacion->fecha_inicio)->format('d/m/Y')
    //             : 'S/N',

    //         'fecha_fin' => $asignacion->fecha_fin
    //             ? Carbon::parse($asignacion->fecha_fin)->format('d/m/Y')
    //             : 'S/N',

    //         'contenedor' => $obtenerTextoContenedor($asignacion),
    //         'operador' => $asignacion->Operador?->nombre ?? 'S/N',

    //         'origen' => $cotizacion ? $cotizacion->origen : 'S/N',
    //         'destino' => $cotizacion ? $cotizacion->destino : 'S/N',

    //         /*
    //          * KM del viaje actual.
    //          */
    //         'km_recorridos' => round($km, 2),

    //         /*
    //          * Litros guardados realmente en este viaje.
    //          * Esto evita la confusión de que "no se guardó".
    //          */
    //         'litros_capturados_viaje' => round($litrosCapturadosViaje, 3),

    //         /*
    //          * Litros que se usan para calcular el consumo de este viaje.
    //          * Vienen del siguiente viaje.
    //          */
    //         'litros_calculo_consumo' => round($litrosCalculoConsumo, 3),

    //         /*
    //          * Mantengo este alias por compatibilidad, pero ya no lo uses en front.
    //          */
    //         'litros_diesel' => round($litrosCapturadosViaje, 3),

    //         'rendimiento_km_litro' => $rendimiento,
    //         'consumo_litros_100_km' => $consumoLitrosPor100Km,

    //         'litros_tomados_de_asignacion_id' => $siguienteAsignacion?->id,
    //         'litros_tomados_de_cotizacion_id' => $cotizacionSiguiente?->id,
    //         'litros_tomados_de_contenedor' => $siguienteAsignacion
    //             ? $obtenerTextoContenedor($siguienteAsignacion)
    //             : null,

    //         'observacion' => $observacion,
    //     ];
    // });

    // $totalKm = round($rows->sum('km_recorridos'), 2);

    // /*
    //  * Total capturado: suma de litros guardados en los viajes visibles.
    //  * Total cálculo: suma de litros realmente usados para rendimiento.
    //  */
    // $totalLitrosCapturados = round($rows->sum('litros_capturados_viaje'), 3);
    // $totalLitrosCalculo = round($rows->sum('litros_calculo_consumo'), 3);

    // $rendimientoPromedio = $totalLitrosCalculo > 0
    //     ? round($totalKm / $totalLitrosCalculo, 3)
    //     : null;

    // $consumoPromedioLitros100Km = $totalKm > 0 && $totalLitrosCalculo > 0
    //     ? round(($totalLitrosCalculo / $totalKm) * 100, 3)
    //     : null;

    // $viajesConDatos = $rows->filter(function ($row) {
    //     return $row['km_recorridos'] > 0 && $row['litros_calculo_consumo'] > 0;
    // })->count();

    // $viajesSinDatos = $rows->filter(function ($row) {
    //     return $row['km_recorridos'] <= 0 || $row['litros_calculo_consumo'] <= 0;
    // })->count();

    // return response()->json([
    //     'success' => true,
    //     'resumen' => [
    //         'total_viajes' => $rows->count(),
    //         'viajes_con_datos' => $viajesConDatos,
    //         'viajes_sin_datos' => $viajesSinDatos,
    //         'total_km' => $totalKm,


    //         'total_litros' => $totalLitrosCalculo,


    //         'total_litros_capturados' => $totalLitrosCapturados,
    //         'total_litros_calculo' => $totalLitrosCalculo,

    //         'rendimiento_promedio' => $rendimientoPromedio,
    //         'consumo_promedio_litros_100_km' => $consumoPromedioLitros100Km,
    //     ],
    //     'rows' => $rows->values(),
    // ]);

    // }




    public function dataRendimiento(Request $request, ConsumoUnidadesService $service)
    {
        $data = $request->validate([
            'unidad_id' => ['required', 'integer'],
            'fecha_inicio' => ['required', 'date'],
            'fecha_fin' => ['required', 'date', 'after_or_equal:fecha_inicio'],
            'tipo_consumo' => ['nullable', 'string', 'in:diesel,urea'],
            'refresh' => ['nullable', 'boolean'],
        ]);

        return response()->json(
            $service->generar($data)
        );
    }

    public function guardarCoordenadasAsignacion(Request $request)
    {
        $data = $request->validate([
            'asignacion_id' => ['required', 'integer'],
            'coordenadas' => ['required', 'array'],
            'km_recorridos' => ['nullable', 'numeric'],
        ]);

        $asignacion = \App\Models\Asignaciones::find($data['asignacion_id']);
        if (!$asignacion) {
            return response()->json(['success' => false, 'message' => 'Asignación no encontrada'], 404);
        }

        $payload = [
            'coordenadas' => $data['coordenadas'],
            'km_google' => !empty($data['km_recorridos']) ? floatval($data['km_recorridos']) : null
        ];
        $asignacion->ruta_coordenadas = json_encode($payload);
        $asignacion->save();

        if (!empty($data['km_recorridos']) && floatval($data['km_recorridos']) > 0) {
            $contenedor = $asignacion->Contenedor;
            $cotizacion = $contenedor?->Cotizacion;
            if ($cotizacion) {
                $cotizacion->km_recorridos = floatval($data['km_recorridos']);
                $cotizacion->save();
            }
        }

        return response()->json(['success' => true, 'message' => 'Coordenadas e historial de kilómetros guardados exitosamente']);
    }

    public function verMapaCompleto(int $asignacionId, Request $request, ConsumoUnidadesService $service)
    {
        $refresh = $request->query('refresh') == '1';
        $rowData = $service->procesarAsignacionUnica($asignacionId, 'diesel', $refresh);
        return view('reporteria.rendimiento.mapa-completo', compact('rowData'));
    }

    public function exportarunidadesconsumo(Request $request, string $tipo, ConsumoUnidadesService $service)
    {
        $data = $request->validate([
            'unidad_id' => ['required', 'integer'],
            'fecha_inicio' => ['required', 'date'],
            'fecha_fin' => ['required', 'date', 'after_or_equal:fecha_inicio'],
            'tipo_consumo' => ['nullable', 'string', 'in:diesel,urea'],
        ]);

        if (!in_array($tipo, ['pdf', 'excel'], true)) {
            abort(404);
        }

        $reporte = $service->generar($data);
        $filtros = $this->obtenerFiltrosExportacion($data);

        $nombreArchivo = 'reporte_consumo_unidad_' . now()->format('Ymd_His');

        if ($tipo === 'pdf') {
            $this->prepararRecursosPdf();
            $pdf = Pdf::loadView('reporteria.rendimiento.pdf', [
                'reporte' => $reporte,
                'filtros' => $filtros,
            ])->setPaper('letter', 'landscape');

            return $pdf->download($nombreArchivo . '.pdf');
        }

        return Excel::download(
            new ConsumoUnidadesExport($reporte, $filtros),
            $nombreArchivo . '.xlsx'
        );
    }

    private function obtenerFiltrosExportacion(array $data): array
    {
        $unidad = Equipo::find($data['unidad_id']);

        return [
            'unidad' => $unidad
                ? trim((string) ($unidad->id_equipo ?: ($unidad->placas ?: 'S/N')))
                : 'S/N',

            'fecha_inicio' => Carbon::parse($data['fecha_inicio'])->format('d/m/Y'),
            'fecha_fin' => Carbon::parse($data['fecha_fin'])->format('d/m/Y'),
            'tipo_consumo' => $data['tipo_consumo'] ?? 'diesel',
        ];
    }

    public function index_balance_general(Request $request, \App\Services\BalanceGeneralService $service)
    {
        $idEmpresa = auth()->user()->id_empresa;
        $fechaCorte = $request->input('fecha_corte', now()->format('Y-m-d'));
        $ejercicio = Carbon::parse($fechaCorte)->year;

        $balance = $service->calculate($idEmpresa, $fechaCorte);
        $configs = $service->getConfigurations($idEmpresa);

        // Fetch all unique exercises/years configured for this company
        $ejerciciosRegistrados = \App\Models\BalanceGeneralSaldoInicial::where('id_empresa', $idEmpresa)
            ->select('ejercicio', 'fecha_inicio')
            ->groupBy('ejercicio', 'fecha_inicio')
            ->orderBy('ejercicio', 'desc')
            ->get();

        return view('reporteria.balance_general.index', compact('balance', 'configs', 'fechaCorte', 'ejercicio', 'ejerciciosRegistrados'));
    }

    public function update_balance_general_config(Request $request)
    {
        $request->validate([
            'id' => 'required|exists:balance_general_configs,id',
            'concepto' => 'required|string|max:255',
            'tipo_calculo' => 'required|string',
            'valor_manual' => 'nullable|numeric',
            'orden' => 'required|integer',
        ]);

        $config = \App\Models\BalanceGeneralConfig::findOrFail($request->id);

        if ($config->id_empresa && $config->id_empresa !== auth()->user()->id_empresa) {
            abort(403, 'No autorizado');
        }

        $config->update([
            'concepto' => $request->concepto,
            'tipo_calculo' => $request->tipo_calculo,
            'valor_manual' => $request->valor_manual ?? 0.00,
            'orden' => $request->orden,
        ]);

        return response()->json(['success' => true, 'message' => 'Configuración actualizada correctamente.']);
    }

    public function get_balance_general_saldos_iniciales(Request $request)
    {
        $idEmpresa = auth()->user()->id_empresa;
        $ejercicio = $request->input('ejercicio');

        $saldos = \App\Models\BalanceGeneralSaldoInicial::where('id_empresa', $idEmpresa)
            ->where('ejercicio', $ejercicio)
            ->get()
            ->keyBy('config_id');

        return response()->json([
            'success' => true,
            'ejercicio' => $ejercicio,
            'fecha_inicio' => $saldos->first()?->fecha_inicio?->format('Y-m-d') ?? ($ejercicio . '-01-01'),
            'saldos' => $saldos
        ]);
    }

    public function update_balance_general_saldos_iniciales(Request $request)
    {
        $request->validate([
            'ejercicio' => 'required|integer|min:2000|max:2100',
            'saldos' => 'required|array',
            'saldos.*.config_id' => 'required|exists:balance_general_configs,id',
            'saldos.*.monto' => 'required|numeric',
            'saldos.*.fecha_inicio' => 'required|date',
        ]);

        $idEmpresa = auth()->user()->id_empresa;
        $ejercicio = $request->ejercicio;

        foreach ($request->saldos as $saldoData) {
            \App\Models\BalanceGeneralSaldoInicial::updateOrCreate([
                'id_empresa' => $idEmpresa,
                'config_id' => $saldoData['config_id'],
                'ejercicio' => $ejercicio,
            ], [
                'fecha_inicio' => $saldoData['fecha_inicio'],
                'monto' => $saldoData['monto'],
            ]);
        }

        return response()->json(['success' => true, 'message' => 'Saldos iniciales guardados correctamente.']);
    }

    public function export_balance_general_excel(Request $request, \App\Services\BalanceGeneralService $service)
    {
        $idEmpresa = auth()->user()->id_empresa;
        $fechaCorte = $request->input('fecha_corte', now()->format('Y-m-d'));
        $balance = $service->calculate($idEmpresa, $fechaCorte);

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\BalanceGeneralExport($balance, $fechaCorte),
            'Balance_General_' . $fechaCorte . '.xlsx'
        );
    }

    public function export_balance_general_pdf(Request $request, \App\Services\BalanceGeneralService $service)
    {
        $idEmpresa = auth()->user()->id_empresa;
        $fechaCorte = $request->input('fecha_corte', now()->format('Y-m-d'));
        $balance = $service->calculate($idEmpresa, $fechaCorte);

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('reporteria.balance_general.pdf', compact('balance', 'fechaCorte'));
        return $pdf->download('Balance_General_' . $fechaCorte . '.pdf');
    }

    public function json_balance_general(Request $request, \App\Services\BalanceGeneralService $service)
    {
        $idEmpresa = auth()->user()->id_empresa;
        $fechaCorte = $request->input('fecha_corte', now()->format('Y-m-d'));
        $balance = $service->calculate($idEmpresa, $fechaCorte);

        return response()->json(['success' => true, 'balance' => $balance]);
    }

    public function index_contabilidad_balance(Request $request, \App\Services\BalanceGeneralService $service)
    {
        $idEmpresa = auth()->user()->id_empresa;
        $fechaCorte = $request->input('fecha_corte', now()->format('Y-m-d'));

        $configs = $service->getConfigurations($idEmpresa);
        $ejerciciosRegistrados = \App\Models\BalanceGeneralSaldoInicial::where('id_empresa', $idEmpresa)
            ->select('ejercicio', 'fecha_inicio')
            ->groupBy('ejercicio', 'fecha_inicio')
            ->orderBy('ejercicio', 'desc')
            ->get();

        return view('contabilidad.balance_general.index', compact('configs', 'ejerciciosRegistrados', 'fechaCorte'));
    }

    public function index_complementos_pago()
    {
        if (!auth()->user()->can('reporte-complemento-pago')) {
            abort(403, 'No tienes permiso para acceder a esta sección.');
        }
        $empresa = auth()->user()->Empresa;
        $esEmpresaGlobal = (bool) ($empresa?->requiere_unidad_gasto ?? false);
        $equipos = $esEmpresaGlobal ? app(\App\Services\EquipoService::class)->getTractocamiones(auth()->user()->id_empresa) : collect([]);

        return view('reporteria.complementos_pago.index', compact('equipos', 'esEmpresaGlobal'));
    }

    public function getComplementosPagoReporte(Request $request)
    {
        if (!auth()->user()->can('reporte-complemento-pago')) {
            return response()->json(['success' => false, 'message' => 'No autorizado.'], 403);
        }

        $num_estado_cuenta = $request->input('num_estado_cuenta');
        $num_contenedor = $request->input('num_contenedor');
        $idEquipo = $request->input('id_equipo');

        // Obtener los IDs de estados de cuenta que tienen por lo menos 1 contenedor con complemento de pago
        $estadosQuery = \DB::table('estado_cuenta as ec')
            ->join('estado_cuenta_cotizaciones as ecc', 'ec.id', '=', 'ecc.estado_cuenta_id')
            ->join('cotizaciones as c', 'ecc.cotizacion_id', '=', 'c.id')
            ->join('docum_cotizacion as dc', 'c.id', '=', 'dc.id_cotizacion')
            ->leftJoin('asignaciones as a', 'dc.id', '=', 'a.id_contenedor')
            ->where('c.id_empresa', auth()->user()->id_empresa)
            ->where(function($q) {
                $q->whereNotNull('dc.comprobante_pago_pdf')
                  ->orWhereNotNull('dc.comprobante_pago_xml');
            });

        if (!empty($idEquipo)) {
            $estadosQuery->where('a.id_camion', $idEquipo);
        }

        $estadosConComplemento = $estadosQuery
            ->pluck('ec.id')
            ->unique()
            ->toArray();

        if (empty($estadosConComplemento)) {
            return response()->json([
                'success' => true,
                'data' => []
            ]);
        }

        $targetEstadosIds = $estadosConComplemento;

        // Si se busca por número de contenedor, encontrar los estados de cuenta (que tengan complementos) que contengan ese contenedor
        if (!empty($num_contenedor)) {
            $matchingQuery = \DB::table('estado_cuenta as ec')
                ->join('estado_cuenta_cotizaciones as ecc', 'ec.id', '=', 'ecc.estado_cuenta_id')
                ->join('cotizaciones as c', 'ecc.cotizacion_id', '=', 'c.id')
                ->join('docum_cotizacion as dc', 'c.id', '=', 'dc.id_cotizacion')
                ->leftJoin('asignaciones as a', 'dc.id', '=', 'a.id_contenedor')
                ->where('c.id_empresa', auth()->user()->id_empresa)
                ->where('dc.num_contenedor', 'like', '%' . $num_contenedor . '%')
                ->whereIn('ec.id', $estadosConComplemento);

            if (!empty($idEquipo)) {
                $matchingQuery->where('a.id_camion', $idEquipo);
            }

            $matchingEstados = $matchingQuery
                ->pluck('ec.id')
                ->unique()
                ->toArray();

            if (empty($matchingEstados)) {
                return response()->json([
                    'success' => true,
                    'data' => []
                ]);
            }

            $targetEstadosIds = $matchingEstados;
        }

        $query = \DB::table('estado_cuenta as ec')
            ->join('estado_cuenta_cotizaciones as ecc', 'ec.id', '=', 'ecc.estado_cuenta_id')
            ->join('cotizaciones as c', 'ecc.cotizacion_id', '=', 'c.id')
            ->join('docum_cotizacion as dc', 'c.id', '=', 'dc.id_cotizacion')
            ->join('empresas as emp', 'c.id_empresa', '=', 'emp.id')
            ->leftJoin('subclientes as sub', 'c.id_subcliente', '=', 'sub.id')
            ->leftJoin('asignaciones as a', 'dc.id', '=', 'a.id_contenedor')
            ->leftJoin('equipos as eq', 'a.id_camion', '=', 'eq.id')
            ->where('emp.id', auth()->user()->id_empresa)
            ->whereIn('ec.id', $targetEstadosIds);

        if (!empty($num_estado_cuenta)) {
            $query->where('ec.numero', 'like', '%' . $num_estado_cuenta . '%');
        }

        if (!empty($idEquipo)) {
            $query->where('a.id_camion', $idEquipo);
        }

        $data = $query->select([
            'ec.numero as num_estado_cuenta',
            'emp.nombre as nombre_empresa',
            'dc.id as docum_cotizacion_id',
            'dc.id_cotizacion',
            'dc.num_contenedor',
            'dc.comprobante_pago_pdf',
            'dc.comprobante_pago_xml',
            'sub.nombre as subcliente_nombre',
            'a.id_camion',
            'eq.id_equipo as camion_codigo',
            'eq.marca as camion_marca',
            'eq.placas as camion_placas',
        ])
        ->orderBy('ec.numero', 'desc')
        ->orderBy('dc.num_contenedor', 'asc')
        ->get();

        $grouped = [];
        $seenContainers = [];

        foreach ($data as $item) {
            $groupKey = $item->num_estado_cuenta . ' - ' . $item->nombre_empresa;
            $containerKey = $groupKey . '_' . $item->docum_cotizacion_id;

            if (isset($seenContainers[$containerKey])) {
                continue;
            }
            $seenContainers[$containerKey] = true;

            $files = [];
            if (!empty($item->comprobante_pago_pdf)) {
                $files[] = [
                    'name' => 'PDF',
                    'url' => asset("cotizaciones/cotizacion{$item->id_cotizacion}/{$item->comprobante_pago_pdf}"),
                    'filename' => $item->comprobante_pago_pdf
                ];
            }
            if (!empty($item->comprobante_pago_xml)) {
                $files[] = [
                    'name' => 'XML',
                    'url' => asset("cotizaciones/cotizacion{$item->id_cotizacion}/{$item->comprobante_pago_xml}"),
                    'filename' => $item->comprobante_pago_xml
                ];
            }

            if (!isset($grouped[$groupKey])) {
                $grouped[$groupKey] = [];
            }

            $textoUnidad = 'SIN UNIDAD ASIGNADA';
            if ($item->id_camion) {
                $codigo = $item->camion_codigo ?: ($item->camion_placas ?: 'UNIDAD #' . $item->id_camion);
                $textoUnidad = trim((string) $codigo);
            }

            $grouped[$groupKey][] = [
                'num_contenedor' => $item->num_contenedor,
                'subcliente' => $item->subcliente_nombre ?? 'Sin subcliente',
                'unidad' => $textoUnidad,
                'files' => $files
            ];
        }

        $formatted = [];
        foreach ($grouped as $key => $containers) {
            $formatted[] = [
                'grupo' => $key,
                'contenedores' => $containers
            ];
        }

        return response()->json([
            'success' => true,
            'data' => $formatted
        ]);
    }

    public function descargarZipComplementosReporte(Request $request)
    {
        if (!auth()->user()->can('reporte-complemento-pago')) {
            return response()->json(['success' => false, 'message' => 'No autorizado.'], 403);
        }

        $request->validate([
            'num_estado_cuenta' => 'required',
            'nombre_empresa' => 'required'
        ]);

        try {
            $data = \DB::table('estado_cuenta as ec')
                ->join('estado_cuenta_cotizaciones as ecc', 'ec.id', '=', 'ecc.estado_cuenta_id')
                ->join('cotizaciones as c', 'ecc.cotizacion_id', '=', 'c.id')
                ->join('docum_cotizacion as dc', 'c.id', '=', 'dc.id_cotizacion')
                ->join('empresas as emp', 'c.id_empresa', '=', 'emp.id')
                ->where('ec.numero', $request->num_estado_cuenta)
                ->where('emp.nombre', $request->nombre_empresa)
                ->where(function($query) {
                    $query->whereNotNull('dc.comprobante_pago_pdf')
                          ->orWhereNotNull('dc.comprobante_pago_xml');
                })
                ->select([
                    'dc.id_cotizacion',
                    'dc.num_contenedor',
                    'dc.comprobante_pago_pdf',
                    'dc.comprobante_pago_xml'
                ])
                ->get();

            if ($data->isEmpty()) {
                return response()->json(['success' => false, 'message' => 'No hay archivos para descargar.'], 404);
            }

            $cleanNum = preg_replace('/[^A-Za-z0-9_\-]/', '_', $request->num_estado_cuenta);
            $cleanEmp = preg_replace('/[^A-Za-z0-9_\-]/', '_', $request->nombre_empresa);
            $zipName = "Estado_de_Cuenta_" . $cleanNum . "_" . $cleanEmp . ".zip";
            $zipPath = public_path($zipName);
            $this->prepararRecursosPdf();
        $zip = new \ZipArchive();

            if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true) {
                foreach ($data as $item) {
                    $folderId = $item->id_cotizacion;
                    $pdf = $item->comprobante_pago_pdf;
                    $xml = $item->comprobante_pago_xml;

                    if (!empty($pdf)) {
                        $pdfPath = public_path("/cotizaciones/cotizacion{$folderId}/{$pdf}");
                        if (\File::exists($pdfPath)) {
                            $zip->addFile($pdfPath, $item->num_contenedor . '-complemento.pdf');
                        }
                    }

                    if (!empty($xml)) {
                        $xmlPath = public_path("/cotizaciones/cotizacion{$folderId}/{$xml}");
                        if (\File::exists($xmlPath)) {
                            $zip->addFile($xmlPath, $item->num_contenedor . '-complemento.xml');
                        }
                    }
                }
                $zip->close();
            }

            return response()->json([
                'success' => true,
                'zipUrl' => asset($zipName)
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 500);
        }
    }
}

