<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class VincularOperadorAppRequest extends FormRequest
{
    public function authorize(): bool
    {
        return auth()->check();
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'operadores_ids' => ['required', 'array', 'min:1'],
            'operadores_ids.*' => ['required', 'integer', 'distinct', 'exists:operadores,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'user_id.required' => 'Debe seleccionar un usuario de la App Móvil.',
            'user_id.exists' => 'El usuario seleccionado no existe en el sistema.',
            'operadores_ids.required' => 'Debe seleccionar al menos un operador sin vincular.',
            'operadores_ids.array' => 'El formato de operadores seleccionados no es válido.',
            'operadores_ids.min' => 'Debe seleccionar al menos un operador para vincular.',
            'operadores_ids.*.exists' => 'Uno de los operadores seleccionados no existe.',
        ];
    }
}
