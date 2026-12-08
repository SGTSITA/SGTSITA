<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use App\Traits\Auditable;

class Prestamo extends Model
{
    use HasFactory;
    use Auditable;

    protected $table = 'prestamos';
    protected $appends = ['total_pagado', 'etiqueta_origen'];

    public const TIPO_PRESTAMO = 'prestamo';
    public const TIPO_ADELANTO = 'adelanto';

    protected $attributes = [
        'pagos' => 0,
        'saldo_actual' => 0,
    ];

    protected $fillable = [
        'id_operador',
        'id_banco',
        'cantidad',
        'pagos',
        'saldo_actual',
         'tipo',
         'fecha_prestamo',
         'origen_asignacion_id',
         'origen_tipo',
    ];

    protected $casts = [
    'fecha_prestamo' => 'date',
];
    // Relación: un préstamo pertenece a un operador
    public function operador()
    {
        return $this->belongsTo(Operador::class, 'id_operador');
    }

    public function banco()
    {
        return $this->belongsTo(Bancos::class, 'id_banco');
    }
    public function pagoprestamos()
    {
        return $this->hasMany(PagoPrestamo::class, 'id_prestamo');
    }

    public function movimientoBanco()
    {
        return $this->morphOne(CatBancoCuentasMovimientos::class, 'referenciaable');
    }

    /**
     * Devuelve una etiqueta legible del origen cuando el préstamo proviene
     * de una cancelación de planeación (ej. "Dinero viaje cancelado CSLU6157258-SUN29").
     */
    public function getEtiquetaOrigenAttribute(): ?string
    {
        if ($this->origen_tipo !== 'planeacion_cancelada') {
            return null;
        }

        $concepto = trim((string) ($this->movimientoBanco?->concepto ?? ''));
        if ($concepto !== '') {
            if (preg_match('/\((Dinero viaje cancelado[^)]+)\)/iu', $concepto, $matches)) {
                return trim($matches[1]);
            }

            return $concepto;
        }

        return 'Dinero viaje cancelado';
    }

    public function getTotalPagadoAttribute()
    {
        return (float) $this->pagoprestamos->sum('monto_pago');
    }
    public function getSaldoCalculadoAttribute()
    {
        return max($this->cantidad - $this->total_pagado, 0);
    }
}
