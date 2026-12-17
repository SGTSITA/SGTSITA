<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EliminarMovimientoBancarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        return $user && (int) $user->es_admin === 1;
    }

    public function rules(): array
    {
        return [
            'motivo' => ['required', 'string', 'min:10', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'motivo.required' => 'Debes capturar el motivo de la eliminación para el registro de auditoría.',
            'motivo.min'      => 'El motivo debe describir claramente la razón (mínimo 10 caracteres).',
            'motivo.max'      => 'El motivo no puede exceder los 500 caracteres.',
        ];
    }
}
