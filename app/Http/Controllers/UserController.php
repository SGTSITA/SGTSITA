<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Models\User;
use Spatie\Permission\Models\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Session;
use App\Models\Empresas;
use App\Models\Client;

class UserController extends Controller
{
    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $user = auth()->user();
            if (!$user) {
                abort(401, 'No autenticado');
            }

            if ((int) $user->es_admin !== 1) {
                abort(403, 'Solo administradores pueden cambiar de empresa.');
            }

            return $next($request);
        })->only(['cambiarEmpresa']);

        $this->middleware(function ($request, $next) {
            $user = auth()->user();
            if (!$user) {
                abort(401, 'No autenticado');
            }

            if ((int) $user->es_admin !== 1 && !$user->can('roles-permisos-users')) {
                abort(403, 'No autorizado para gestionar usuarios.');
            }

            return $next($request);
        })->except(['cambiarEmpresa']);
    }

    private function autorizarObjetivoUsuario(User $target): void
    {
        $actor = auth()->user();
        if ((int) $actor->es_admin === 1) {
            return;
        }

        if ((int) $target->es_admin === 1 || (int) $target->id_empresa !== (int) $actor->id_empresa) {
            abort(403, 'No autorizado para gestionar este usuario.');
        }
    }
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {

        $user = auth()->user();


        $query = User::with('Empresa')
            ->orderBy('id', 'DESC');

        if (!$user->es_admin) {

            $query->where('id_empresa', $user->id_empresa);
        }


        if ($request->has('json')) {
            $users = $query->get();

            return response()->json($users->map(function ($user) {
                return [
                    'id'      => $user->id,
                    'name'    => $user->name,
                    'email'   => $user->email,
                    'empresa' => ['nombre' => optional($user->Empresa)->nombre],
                    'roles'   => $user->getRoleNames()
                ];
            }));
        }


        $data = $query->paginate(10);

        return view('users.index', compact('data'))
            ->with('i', ($request->input('page', 1) - 1) * 10);
    }


    public function index_externos()
    {
        $clientes = Client::where('id_empresa', '=', auth()->user()->id_empresa)->orderBy('created_at', 'desc')->get();

        return view('manager.usuarios.crear-usuario-externo', ["clientes" => $clientes]);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        $roles = Role::pluck('name', 'name')->all();

        $user = auth()->user();


        $listaEmpresas = $user->es_admin
            ? Empresas::orderBy('nombre')->get()
            : Empresas::where('id', $user->id_empresa)
                ->orderBy('nombre')
                ->get();


        $clientes = $user->es_admin
            ? Client::orderBy('created_at', 'desc')->get()
            : Client::where('id_empresa', $user->id_empresa)
                ->orderBy('created_at', 'desc')
                ->get();

        return view('users.create', compact('roles', 'listaEmpresas', 'clientes'));
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        $this->validate($request, [
            'name' => 'required',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|same:confirm-password',
            'roles' => 'required',
            'id_empresa' => 'required|exists:empresas,id',
            'id_cliente' => 'nullable|integer|min:0',
        ]);

        $actor = auth()->user();
        $input = $request->only(['name', 'email', 'password', 'id_empresa', 'id_cliente']);
        $input['password'] = Hash::make($input['password']);

        if ((int) $actor->es_admin === 1) {
            $input['es_admin'] = $request->boolean('es_admin');
        } else {
            $input['es_admin'] = false;
            $input['id_empresa'] = $actor->id_empresa;
        }

        $rolesInput = $request->input('roles');
        $roles = is_array($rolesInput) ? $rolesInput : [$rolesInput];

        // Si no es cliente, se borra el id_cliente
        if (!in_array('CLIENTE', $roles)) {
            $input['id_cliente'] = 0;
        }

        $user = User::create($input);
        $user->assignRole($roles);

        if ($request->has('uuid')) {
            return response()->json(["TMensaje" => "success", "Mensaje" => "Usuario creado correctamente"]);
        }

        Session::flash('success', 'Se ha guardado sus datos con éxito');
        return redirect()->route('users.index')
                        ->with('success', 'Usuario creado con éxito');
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        $user = User::findOrFail($id);
        $this->autorizarObjetivoUsuario($user);
        return view('users.show', compact('user'));
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $user = User::findOrFail($id);
        $this->autorizarObjetivoUsuario($user);
        $roles = Role::pluck('name', 'name')->all();
        $userRole = $user->roles->pluck('name', 'name')->all();

        $userAuth = auth()->user();

        /* EMPRESAS */
        $listaEmpresas = $userAuth->es_admin
            ? Empresas::orderBy('id', 'DESC')->get()
            : Empresas::where('id', $userAuth->id_empresa)->get();
        /* CLIENTES */
        $clientes = $userAuth->es_admin
            ? Client::orderBy('created_at', 'desc')->get()
            : Client::where('id_empresa', $userAuth->id_empresa)
                ->orderBy('created_at', 'desc')
                ->get();


        return view('users.edit', compact('user', 'roles', 'userRole', 'listaEmpresas', 'clientes'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        $this->validate($request, [
            'name' => 'required',
            'email' => 'required|email|unique:users,email,'.$id,
            'password' => 'same:confirm-password',
            'roles' => 'required'
        ]);

        $user = User::findOrFail($id);
        $this->autorizarObjetivoUsuario($user);

        $actor = auth()->user();
        $input = $request->only(['name', 'email', 'password']);
        if (!empty($input['password'])) {
            $input['password'] = Hash::make($input['password']);
        } else {
            $input = Arr::except($input, array('password'));
        }

        if ((int) $actor->es_admin === 1) {
            if ($request->filled('id_empresa')) {
                $input['id_empresa'] = $request->input('id_empresa');
            }
            if ($request->has('es_admin')) {
                $input['es_admin'] = $request->boolean('es_admin');
            }
        }

        $input['id_cliente'] = $user->id_cliente;
        $user->update($input);
        DB::table('model_has_roles')->where('model_id', $id)->delete();

        $rolesInput = $request->input('roles');
        $roles = is_array($rolesInput) ? $rolesInput : [$rolesInput];
        $user->assignRole($roles);

        return redirect()->route('users.index')
                        ->with('success', 'Usuario actualizado con exito');
    }

    /**
     * Remove the specified resource from storage (Soft delete).
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy(Request $request, $id)
    {
        $user = User::findOrFail($id);
        $this->autorizarObjetivoUsuario($user);

        if (auth()->id() == $user->id) {
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json(['success' => false, 'message' => 'No puedes dar de baja tu propio usuario.'], 422);
            }
            Session::flash('error', 'No puedes dar de baja tu propio usuario.');
            return redirect()->back()->with('error', 'No puedes dar de baja tu propio usuario.');
        }

        $user->delete();

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json(['success' => true, 'message' => 'Usuario dado de baja con éxito']);
        }

        Session::flash('delete', 'Se ha dado de baja el usuario con éxito');
        return redirect()->route('users.index')
                        ->with('success', 'Usuario dado de baja con éxito');
    }

    /**
     * Restore a soft deleted user.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function restore($id)
    {
        $user = User::withTrashed()->findOrFail($id);
        $this->autorizarObjetivoUsuario($user);
        $user->restore();

        Session::flash('success', 'Usuario reactivado con éxito');
        return redirect()->route('users.index')
                        ->with('success', 'Usuario reactivado con éxito');
    }


    public function cambiarEmpresa(Request $request)
    {
        $request->validate([
            'empresa_id' => 'required|exists:empresas,id',
        ]);


        $user = User::findOrFail(auth()->id());
        $user->id_empresa = $request->empresa_id;
        $user->save();

        return redirect()->back()->with('success', 'Empresa cambiada correctamente.');
    }

    public function resetPassword($id)
    {
        try {
            $user = User::findOrFail($id);
            $this->autorizarObjetivoUsuario($user);

            // Generar una contraseña temporal
            $tempPassword = Str::random(8);

            // Guardar en BD
            $user->password = Hash::make($tempPassword);
            $user->save();

            // Responder JSON
            return response()->json([
                'success' => true,
                'temp_password' => $tempPassword,
                'email' => $user->email,
                'name' => $user->name,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Error al generar la contraseña: ' . $e->getMessage()
            ]);
        }
    }
}
