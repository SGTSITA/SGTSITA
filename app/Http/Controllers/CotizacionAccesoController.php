<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\DocumCotizacionAcceso;
use App\Models\DocumCotizacion;
use App\Models\Proveedor;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

class CotizacionAccesoController extends Controller
{
    public function generar(Request $request, $documento_id)
    {
        $eslocal = $request->eslocal;
        $documCotizacion = DocumCotizacion::with('cotizacion')->findorfail($documento_id);

        $cotizacion = $documCotizacion->cotizacion;
        if (
            auth()->check()
            && (int) auth()->user()->id_cliente > 0
            && (int) auth()->user()->es_admin !== 1
            && (!$cotizacion || (int) $cotizacion->id_cliente !== (int) auth()->user()->id_cliente)
        ) {
            abort(403, 'No autorizado para generar acceso a documentos de otro cliente.');
        }
        $isForaneoOrLocalToForaneo = $cotizacion && ($cotizacion->tipo_viaje_seleccion === 'foraneo' || $cotizacion->tipo_viaje_seleccion === 'local_to_foraneo');
        
        if ($isForaneoOrLocalToForaneo) {
            $eslocal = false;
        }

        $isLocalBool = filter_var($eslocal, FILTER_VALIDATE_BOOLEAN);
        $requestArchivos = $request->input('archivos', []);
        $generarAcceso = true;

        if (!$isLocalBool) {
            $preAltaFile = null;
            foreach ($requestArchivos as $archivo) {
                if (isset($archivo['fileCode']) && $archivo['fileCode'] === 'Pre-Alta') {
                    $preAltaFile = $archivo;
                    break;
                }
            }

            if (!$preAltaFile) {
                $generarAcceso = false;
            } else {
                $requestArchivos = [$preAltaFile];
            }
        }

        if ($generarAcceso) {
            $validacionProveedor = $this->validateprovempresa($documCotizacion, $eslocal);

            if ($validacionProveedor !== true) {
                return $validacionProveedor;
            }

            DocumCotizacionAcceso::where('documento_id', $documento_id)
                ->update(['activo' => false]);

            $password = random_int(1000, 9999);
            $filesNames = json_encode($requestArchivos);

            $acceso = DocumCotizacionAcceso::create([
                'documento_id' => $documento_id,
                'token' => Str::random(60),
                'password_hash' => Hash::make($password),
                'expires_at' => now()->addHours(24),
                'user_id' => auth()->user()->id,
                'shared_files' => $filesNames,
                'proveedor_id' => $request->input('proveedor_id'),
                'last_access_at' => Carbon::now(),
                'last_ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return response()->json([
                'link' => url("/externos/ver-documentos/{$acceso->token}"),
                'password' => $password,
                'message' => 'Enlace generado correctamente.',
                'titulo' => 'link generado',
                'success' => true,
            ]);
        }

        return response()->json([
            'link' => null,
            'password' => null,
            'message' => 'Compartiendo información general sin documentos.',
            'titulo' => 'informacion general',
            'success' => true,
        ]);
    }


     function validateprovempresa(DocumCotizacion $documCotizacion, $eslocal)  {

        $empresaCoti = $documCotizacion->Cotizacion->id_empresa;
        $proveedorIdcoti = $documCotizacion->Cotizacion->id_proveedor;
     $proveedor_local = Proveedor::where('id', $proveedorIdcoti)
    ->where('tipo_viaje', 'local')
    ->exists();





        if(!$eslocal && $empresaCoti && !$proveedorIdcoti ){
            $mesajeadd='';
         /*    if( $proveedor_local){
   $mesajeadd='Proveedor tiene asignado de local';
            } */

            return response()->json([
                        'link' => "",
                        'password' => null,
                        'message' => 'Viaje aun sin asignar Linea de transporte. Edite el viaje foraneo , asigne LT y posteriormente comparta estos documentos'  .  $mesajeadd,
                        'titulo' => 'link no generado',
                        'success' => false,
                    ]);

        }


       return true;



     }
}
