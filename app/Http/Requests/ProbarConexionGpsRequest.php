<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ProbarConexionGpsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = auth()->user();

        return (bool) ($user && ((int) $user->es_admin === 1 || $user->can('monitor-gps-adm')));
    }

    public function rules(): array
    {
        return [
            'origen'         => ['required', 'string', 'in:global,equipo'],
            'id'             => ['required', 'integer', 'min:1'],
            'forzar_refresh' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'origen.required' => 'Debe especificar el origen de la configuración (global o equipo).',
            'origen.in'       => 'El origen debe ser global o equipo.',
            'id.required'     => 'Debe indicar el identificador del registro.',
            'id.integer'      => 'El identificador debe ser numérico.',
        ];
    }
}
