<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ReporteComparativoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (!$user) {
            return false;
        }

        return (int) ($user->es_admin ?? 0) === 1 || $user->can('compartivo-costos');
    }

    protected function prepareForValidation(): void
    {
        $selectedIds = $this->input('selected_ids');
        if (is_string($selectedIds) && trim($selectedIds) !== '') {
            $decoded = json_decode($selectedIds, true);
            if (is_array($decoded)) {
                $selectedIds = $decoded;
            } else {
                $selectedIds = array_filter(array_map('trim', explode(',', $selectedIds)));
            }
        }

        $this->merge([
            'id_cliente' => $this->filled('id_cliente') ? $this->input('id_cliente') : null,
            'id_proveedor' => $this->filled('id_proveedor') ? $this->input('id_proveedor') : null,
            'id_estado_cuenta' => $this->filled('id_estado_cuenta') ? (string) $this->input('id_estado_cuenta') : null,
            'tipo_operacion' => $this->filled('tipo_operacion') ? (string) $this->input('tipo_operacion') : 'todos',
            'estatus_pago' => $this->filled('estatus_pago') ? (string) $this->input('estatus_pago') : 'todos',
            'mostrar_diferencia' => filter_var($this->input('mostrar_diferencia', false), FILTER_VALIDATE_BOOLEAN),
            'preview' => filter_var($this->input('preview', false), FILTER_VALIDATE_BOOLEAN),
            'selected_ids' => is_array($selectedIds) ? array_values(array_map('intval', $selectedIds)) : null,
        ]);
    }

    public function rules(): array
    {
        return [
            'startDate' => ['required', 'date'],
            'endDate' => ['required', 'date', 'after_or_equal:startDate'],
            'id_cliente' => ['nullable', 'integer', 'min:1'],
            'id_proveedor' => ['nullable', 'integer', 'min:1'],
            'id_estado_cuenta' => ['nullable', 'string', 'max:50'],
            'tipo_operacion' => ['nullable', 'in:todos,subcontratado,propio'],
            'estatus_pago' => ['nullable', 'in:todos,0,1'],
            'mostrar_diferencia' => ['nullable', 'boolean'],
            'tipo_export' => ['nullable', 'in:pdf,excel'],
            'preview' => ['nullable', 'boolean'],
            'selected_ids' => ['nullable', 'array'],
            'selected_ids.*' => ['integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'startDate.required' => 'La fecha inicial es obligatoria.',
            'startDate.date' => 'La fecha inicial no tiene un formato válido.',
            'endDate.required' => 'La fecha final es obligatoria.',
            'endDate.date' => 'La fecha final no tiene un formato válido.',
            'endDate.after_or_equal' => 'La fecha final debe ser mayor o igual a la fecha inicial.',
            'id_cliente.integer' => 'El cliente seleccionado no es válido.',
            'id_proveedor.integer' => 'El proveedor seleccionado no es válido.',
            'tipo_operacion.in' => 'El tipo de operación seleccionado no es válido.',
            'estatus_pago.in' => 'El estatus de cobro seleccionado no es válido.',
            'tipo_export.in' => 'El formato de exportación debe ser PDF o Excel.',
        ];
    }
}
