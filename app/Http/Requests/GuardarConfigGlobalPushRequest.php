<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GuardarConfigGlobalPushRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        return $user && ((int) $user->es_admin === 1 || $user->can('monitor-gps-adm'));
    }

    public function rules(): array
    {
        return [
            'enabled'               => ['required', 'boolean'],
            'fallback_rest_enabled' => ['required', 'boolean'],
            'header_name'           => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9_-]+$/'],
            'enforce_ip_whitelist'  => ['required', 'boolean'],
            'allowed_ips'           => ['nullable'],
            'accepted_data_types'   => ['required', 'array', 'min:1'],
            'accepted_data_types.*' => ['string', 'in:gps,heartbeat,alarm'],
            'freshness_ttl_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'retention_days'        => ['required', 'integer', 'min:1', 'max:90'],
            'custom_token'          => ['nullable', 'string', 'min:16', 'max:256'],
        ];
    }

    public function messages(): array
    {
        return [
            'header_name.regex'     => 'El nombre del header solo puede contener letras, números, guiones y guion bajo.',
            'custom_token.min'      => 'El token personalizado debe tener al menos 16 caracteres.',
            'accepted_data_types.min' => 'Debe seleccionar al menos un tipo de dato (gps, heartbeat o alarm).',
        ];
    }
}
