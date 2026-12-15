<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use App\Traits\Auditable;

class Asignaciones extends Model
{
    use HasFactory;
    use Auditable;
    protected $table = 'asignaciones';

    protected $fillable = [
        'id_camion',
        'id_chasis',
        'id_dolys',
        'id_contenedor',
        'id_operador',
        'fecha_inicio',
        'fecha_fin',
        'id_proveedor',
        'precio',
        'id_chasis2',
        'sueldo_viaje',
        'dinero_viaje',
        'id_empresa',
        'id_banco1_dinero_viaje',
        'id_banco2_dinero_viaje',
        'otro2',
        'otro3',
        'otro4',
        'otro5',
        'otro6',
        'otro7',
        'otro8',
        'otro9',
        'password_temporal',
        'mensaje_compartido',
        'ruta_coordenadas',
    ];

    public function Camion()
    {
        return $this->belongsTo(Equipo::class, 'id_camion');
    }
    public function Chasis()
    {
        return $this->belongsTo(Equipo::class, 'id_chasis');
    }
    public function Chasis2()
    {
        return $this->belongsTo(Equipo::class, 'id_chasis2');
    }
    public function Doly()
    {
        return $this->belongsTo(Equipo::class, 'id_dolys');
    }
    public function Contenedor()
    {
        return $this->belongsTo(DocumCotizacion::class, 'id_contenedor');
    }

    public function Operador()
    {
        return $this->belongsTo(Operador::class, 'id_operador');
    }
    public function Proveedor()
    {
        return $this->belongsTo(Proveedor::class, 'id_proveedor');
    }
    public function Empresa()
    {
        return $this->belongsTo(Empresas::class, 'id_empresa');
    }
    public function Banco1()
    {
        return $this->belongsTo(Bancos::class, 'id_banco1_dinero_viaje');
    }
    public function Banco2()
    {
        return $this->belongsTo(Bancos::class, 'id_banco2_dinero_viaje');
    }

    public function bitacoraViaje()
    {
        return $this->hasOne(BitacoraViajeOperador::class, 'id_asignacion');
    }

    public function Justificacion()
    {
        return $this->hasMany(ViaticosOperador::class, 'id_cotizacion', 'id_contenedor');
    }

    public function Justificaciones()
    {
        return $this->Justificacion();
    }

    public function movimientosBancarios()
    {
        return $this->morphMany(
            CatBancoCuentasMovimientos::class,
            'referenciaable'
        );
    }


    public function getAuditoriaData($old = [], $new = [])
    {
        $this->loadMissing('Contenedor');

        return [
            'referencia' => $this->Contenedor?->num_contenedor,
        ];
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($empresa) {
            if (empty($empresa->id_empresa)) {
                $empresa->id_empresa = Auth::user()->id_empresa;
            }
        });

        static::updating(function ($empresa) {
            if (empty($empresa->id_empresa)) {
                $empresa->id_empresa = Auth::user()->id_empresa;
            }
        });

        static::updated(function (Asignaciones $asignacion) {
            if (
                !$asignacion->wasChanged('mensaje_compartido') &&
                !empty($asignacion->mensaje_compartido) &&
                $asignacion->wasChanged(\App\Services\PlaneacionService::CAMPOS_ASIGNACION_WHATSAPP)
            ) {
                app(\App\Services\PlaneacionService::class)->sincronizarMensajeWhatsAppAsignacion($asignacion);
            }
        });
    }
}
