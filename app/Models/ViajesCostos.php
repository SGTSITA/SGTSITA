<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\Auditable;

class ViajesCostos extends Model
{
     use Auditable;
    protected $table = 'viajes_costos';

    protected $fillable = [
        'viaje_id',
        'concepto',
        'monto',
        'tipo_operacion',
        'meta',
        'monto_cobrado',
        'cobrado',
        'fecha_cobro',
    ];

    protected $casts = [
        'monto' => 'decimal:2',
        'monto_cobrado' => 'decimal:2',
        'cobrado' => 'boolean',
        'fecha_cobro' => 'datetime',
        'meta' => 'array',
    ];



    public function viaje()
    {
        return $this->belongsTo(Viajes::class, 'viaje_id');
    }


    public function scopeCargos($query)
    {
        return $query->where('tipo_operacion', 'cargo');
    }

    public function scopeDescuentos($query)
    {
        return $query->where('tipo_operacion', 'descuento');
    }

    public function scopePorConcepto($query, $concepto)
    {
        return $query->where('concepto', $concepto);
    }


    public function getMontoRealAttribute()
    {
        return $this->tipo_operacion === 'descuento'
            ? -$this->monto
            : $this->monto;
    }

    public function getPendienteAttribute()
    {
        return $this->monto - $this->monto_cobrado;
    }


    public function esDescuento()
    {
        return $this->tipo_operacion === 'descuento';
    }

    public function esCobradoCompleto()
    {
        return $this->monto_cobrado >= $this->monto;
    }
    public function scopeTieneValores($query)
    {
        return $query->where(function ($q) {
            $q->whereNotNull('monto')
                ->where('monto', '>', 0);
        });
    }

    /**
     * Provee referencia (número(s) de contenedor) y empresa_id para ActivityLog / Auditoría.
     */
    public function getAuditoriaData($old = [], $new = []): array
    {
        $viaje = $this->viaje()->with(['cotizaciones.DocCotizacion'])->first();

        if (!$viaje) {
            return [
                'referencia' => $this->id ?? ($new['id'] ?? $old['id'] ?? null),
                'empresa_id' => auth()->user()?->id_empresa ?? null,
            ];
        }

        $cotizaciones = $viaje->cotizaciones;
        $contenedores = $cotizaciones
            ->map(fn ($cot) => $cot->DocCotizacion?->num_contenedor)
            ->filter()
            ->unique()
            ->values();

        $empresaId = $cotizaciones->first()?->id_empresa
            ?? auth()->user()?->id_empresa
            ?? null;

        return [
            'referencia' => $contenedores->isNotEmpty()
                ? $contenedores->implode(' / ')
                : ($this->id ?? null),
            'empresa_id' => $empresaId,
        ];
    }
}
