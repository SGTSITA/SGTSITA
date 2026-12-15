<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Model;

class OperadorUsuario extends Model
{
    use Auditable;

    protected $table = 'operador_usuario';

    protected $fillable = [
        'user_id',
        'id_operador',
    ];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function operador()
    {
        return $this->belongsTo(Operador::class, 'id_operador')->withTrashed();
    }

    /**
     * Provee referencia legible y empresa_id para ActivityLog / Auditoría.
     */
    public function getAuditoriaData($old = [], $new = []): array
    {
        $userId = $this->user_id ?? ($new['user_id'] ?? $old['user_id'] ?? null);
        $operadorId = $this->id_operador ?? ($new['id_operador'] ?? $old['id_operador'] ?? null);

        $user = $userId ? User::withTrashed()->find($userId) : null;
        $operador = $operadorId ? Operador::withTrashed()->with('Empresa')->find($operadorId) : null;

        $nombreUsuario = $user ? "{$user->name} ({$user->email})" : "User #{$userId}";
        $nombreOperador = $operador
            ? "{$operador->nombre}" . ($operador->Empresa ? " [{$operador->Empresa->nombre}]" : '')
            : "Operador #{$operadorId}";

        return [
            'referencia' => "{$nombreUsuario} ↔ {$nombreOperador}",
            'empresa_id' => $operador?->id_empresa ?? auth()->user()?->id_empresa ?? null,
        ];
    }
}
