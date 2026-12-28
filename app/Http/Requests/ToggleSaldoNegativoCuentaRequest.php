<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ToggleSaldoNegativoCuentaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (int) ($this->user()?->es_admin ?? 0) === 1;
    }

    public function rules(): array
    {
        return [
            'permite_saldo_negativo' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'permite_saldo_negativo.required' => 'Debe indicar si la cuenta permite saldo negativo.',
            'permite_saldo_negativo.boolean' => 'El valor de permiso de saldo negativo no es válido.',
        ];
    }
}
