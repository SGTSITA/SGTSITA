<?php

namespace App\Http\Controllers;

use App\Models\Configuracion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;

class ConfiguracionController extends Controller
{
    private function autorizarConfiguracion($id): void
    {
        $user = Auth::user();
        if (!$user) {
            abort(401, 'No autenticado');
        }

        if ((int) $user->es_admin === 1) {
            return;
        }

        $configPropiaId = $user->Empresa?->Configuracion?->id;
        if (!$configPropiaId || (int) $id !== (int) $configPropiaId) {
            abort(403, 'No autorizado para acceder a esta configuración');
        }
    }

    public function index(Request $request, $id)
    {
        $this->autorizarConfiguracion($id);

        $configuracion = Configuracion::findOrFail($id);

        return view('configuracion.index', compact('configuracion'));
    }

    public function update(Request $request, $id)
    {
        $this->autorizarConfiguracion($id);

        $this->validate($request, [
            'nombre_sistema' => 'required',
            'color_principal' => 'required',
        ]);

        $configuracion = Configuracion::findOrFail($id);
        $configuracion->nombre_sistema = $request->get('nombre_sistema');
        $configuracion->color_principal = $request->get('color_principal');
        $configuracion->color_iconos_sidebar = $request->get('color_iconos_sidebar');
        $configuracion->color_iconos_cards = $request->get('color_iconos_cards');
        $configuracion->color_boton_add = $request->get('color_boton_add');
        $configuracion->icon_boton_add = $request->get('icon_boton_add');
        $configuracion->color_boton_save = $request->get('color_boton_save');
        $configuracion->icon_boton_save = $request->get('icon_boton_save');
        $configuracion->color_boton_close = $request->get('color_boton_close');
        $configuracion->icon_boton_close = $request->get('icon_boton_close');

        if ($request->hasFile("logo")) {

            $file = $request->file('logo');
            $path = public_path() . '/logo';
            $fileName = uniqid() . $file->getClientOriginalName();
            $file->move($path, $fileName);

            $configuracion->logo = $fileName;
        }

        if ($request->hasFile("favicon")) {

            $file = $request->file('favicon');
            $path = public_path() . '/favicon';
            $fileName = uniqid() . $file->getClientOriginalName();
            $file->move($path, $fileName);

            $configuracion->favicon = $fileName;
        }
        $configuracion->update();

        Session::flash('edit', 'Se ha editado sus datos con exito');
        return redirect()->back()
        ->with('success', 'empresae created successfully.');
    }
}
