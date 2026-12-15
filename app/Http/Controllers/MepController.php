<?php

namespace App\Http\Controllers;

use App\Models\Empresas;
use App\Models\GpsCompany;
use App\Models\User;
use App\Services\MepService;
use App\Services\UbicacionService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class MepController extends Controller
{
    protected MepService $mepService;
    protected UbicacionService $ubicacionService;

    public function __construct(MepService $mepService, UbicacionService $ubicacionService)
    {
        $this->mepService = $mepService;
        $this->ubicacionService = $ubicacionService;
    }

    public function index()
    {
        $empresas = Empresas::get();
        $gpsCompanies = GpsCompany::orderBy('nombre')->get();
        $user = User::find(auth()->id());
        $proveedorId = $user?->proveedores()->pluck('proveedor_id')->first();
        return view('mep.viajes.index', compact('empresas', 'gpsCompanies', 'proveedorId'));
    }

    public function getCatalogosMep(Request $request)
    {
        $data = $this->mepService->getCatalogosMep(auth()->user());
        return response()->json($data);
    }

    public function getCotizacionesList()
    {
        $cotizaciones = $this->mepService->getCotizacionesList(auth()->user()->id_empresa);
        return response()->json(['list' => $cotizaciones]);
    }

    public function getCotizacionesFinalizadas()
    {
        $cotizaciones = $this->mepService->getCotizacionesFinalizadas(auth()->user()->id_empresa);
        return response()->json(['list' => $cotizaciones]);
    }

    public function validarEquiposEmpresa($numUnidad, $imei, $placas, $serie, $provGps, $tipoEquipo, $idEquipoUnico = null)
    {
        return $this->mepService->validarEquiposEmpresa(
            $numUnidad,
            $imei,
            $placas,
            $serie,
            $provGps,
            $tipoEquipo,
            $idEquipoUnico,
            auth()->user()
        );
    }

    public function asignarOperador(Request $r)
    {
        $res = $this->mepService->asignarOperador($r->formData, $r->input('idContenedor'), auth()->user());
        return response()->json($res);
    }

    public function verAsignacion(Request $request)
    {
        $asignacion = $this->mepService->verAsignacion($request->idContenedor);
        return response()->json($asignacion);
    }

    public function parseFecha($fecha)
    {
        return $this->mepService->parseFecha($fecha);
    }

    public function getUbicacionesPlanear(Request $request)
    {
        $resultados = $this->mepService->obtenerUbicacionesPlanear(
            (array) ($request->equipos ?? []),
            auth()->id(),
            $this->ubicacionService
        );

        return response()->json($resultados);
    }
}
