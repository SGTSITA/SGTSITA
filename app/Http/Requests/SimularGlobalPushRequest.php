<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SimularGlobalPushRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        return $user && ((int) $user->es_admin === 1 || $user->can('monitor-gps-adm'));
    }

    public function rules(): array
    {
        return [
            'data_type'  => ['required', 'string', 'in:gps,heartbeat,alarm'],
            'imei'       => ['required', 'string', 'min:8', 'max:32'],
            'lat'        => ['nullable', 'numeric', 'between:-90,90'],
            'lng'        => ['nullable', 'numeric', 'between:-180,180'],
            'alarm_code' => ['nullable', 'string', 'max:64'],
        ];
    }
}
