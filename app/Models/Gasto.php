<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\Auditable;

class Gasto extends Model
{
    use HasFactory;
    use SoftDeletes;
    use Auditable;

    protected $table = 'gastos';

    protected $fillable = [
        'id_empresa',
        'id_equipo',
        'categoria_gasto_id',
        'gasto_concepto_id',
        'folio',
        'concepto',
        'descripcion',
        'monto_total',
        'moneda',
        'fecha_gasto',
        'fecha_operacion',
        'tipo_gasto',
        'metodo_imputacion',
        'estatus',
        'origen_modulo',
        'origen_legacy',
        'origen_legacy_id',
        'user_id',
        'es_precarga_combustible',
        'id_equipo_precarga',
        'origen_contenedor_num',
        'origen_cotizacion_id',
        'historial_reasignaciones',
    ];

    protected $casts = [
        'fecha_gasto' => 'date',
        'fecha_operacion' => 'date',
        'monto_total' => 'decimal:2',
        'es_precarga_combustible' => 'boolean',
        'historial_reasignaciones' => 'array',
    ];

    public function equipo()
    {
        return $this->belongsTo(Equipo::class, 'id_equipo');
    }

    public function categoria()
    {
        return $this->belongsTo(CategoriasGastos::class, 'categoria_gasto_id');
    }

    public function conceptoCatalogo()
    {
        return $this->belongsTo(GastoConcepto::class, 'gasto_concepto_id');
    }

    public function partidas()
    {
        return $this->hasMany(GastoPartida::class, 'gasto_id');
    }

    public function imputaciones()
    {
        return $this->hasMany(GastoImputacion::class, 'gasto_id');
    }

    public function programaciones()
    {
        return $this->hasMany(GastoProgramacion::class, 'gasto_id');
    }

    public function pagos()
    {
        return $this->hasMany(GastoPago::class, 'gasto_id');
    }

    public function recuperaciones()
    {
        return $this->hasMany(GastoRecuperacion::class, 'gasto_id');
    }

    public function vinculos()
    {
        return $this->hasMany(GastoVinculo::class, 'gasto_id');
    }

    public function equipoPrecarga()
    {
        return $this->belongsTo(Equipo::class, 'id_equipo_precarga');
    }

    public function scopePrecargasDisponibles($query, $idEquipo = null)
    {
        $q = $query->where('es_precarga_combustible', true);
        if ($idEquipo) {
            $q->where('id_equipo_precarga', $idEquipo);
        }
        return $q;
    }

    /**
     * Excluye gastos de diésel heredados por precarga de otro viaje (origen_cotizacion_id distinto).
     * Evita que la captura de diésel propia del viaje (app / bitácora) sobrescriba o se bloquee por la precarga aplicada.
     */
    public function scopeSinPrecargaHeredada($query, $idCotizacion = null)
    {
        return $query->where(function ($q) use ($idCotizacion) {
            $q->whereNull('origen_cotizacion_id');
            if ($idCotizacion) {
                $q->orWhere('origen_cotizacion_id', $idCotizacion);
            }
        });
    }

    /**
     * Indica si el gasto es una precarga de diésel heredada de otro viaje respecto a la cotización dada.
     */
    public function esPrecargaHeredada($idCotizacion): bool
    {
        return !empty($this->origen_cotizacion_id) && (int) $this->origen_cotizacion_id !== (int) $idCotizacion;
    }

    public function getMontoPagadoAttribute(): float
    {
        return (float) $this->pagos()
            ->where('estatus', 'aplicado')
            ->sum('monto');
    }

    public function getSaldoPendienteAttribute(): float
    {
        return max(0, (float) $this->monto_total - $this->monto_pagado);
    }
}
