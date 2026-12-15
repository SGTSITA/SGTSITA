<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\CuentaGlobal;

class CuentaGlobalController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $user = auth()->user();
            if (
                !$user
                || (
                    (int) $user->es_admin !== 1
                    && !$user->can('proveedores-list')
                    && !$user->can('configuracion-list')
                    && !$user->can('bancos-list')
                )
            ) {
                abort(403, 'No autorizado para gestionar la cuenta global.');
            }

            return $next($request);
        });
    }

    public function show()
    {
        return response()->json(CuentaGlobal::first());
    }

    public function update(Request $request)
    {
        $cuenta = CuentaGlobal::first() ?? new CuentaGlobal();
        $cuenta->fill($request->only(['nombre_beneficiario', 'banco', 'cuenta', 'clabe']));
        $cuenta->save();

        return response()->json(['success' => true]);
    }
}
