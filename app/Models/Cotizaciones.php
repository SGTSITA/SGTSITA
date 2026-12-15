<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use App\Traits\Auditable;

class Cotizaciones extends Model
{
    use HasFactory;
    use Auditable;
    protected $table = 'cotizaciones';

    protected $casts = [
    'editing_at' => 'datetime',
];

    protected $fillable = [
        'id_cliente',
        'id_subcliente',
        'origen',
        'destino',
        'tamano',
        'peso_contenedor',
        'precio_viaje',
        'burreo',
        'maniobra',
        'estadia',
        'otro',
        'fecha_modulacion',
        'fecha_entrega',
        'iva',
        'retencion',
        'estatus',
        'sobrepeso',
        'peso_reglamentario',
        'peso_kg',
        'precio_sobre_peso',
        'precio_tonelada',
        'id_banco1',
        'id_banco2',
        'id_empresa',
        'prove_restante',
        'id_cuenta_prov',
        'id_cuenta_prov2',
        'bloque',
        'bloque_hora_i',
        'bloque_hora_f',
        'latitud',
        'img_boleta',
        'carta_porte',
        'carta_porte_xml' ,
        'id_proveedor',
'retencion_automatica',
        'longitud',
        'direccion_mapa',
        'fecha_seleccion_ubicacion',
        'fecha_seleccion',
        'puerto',
        'cp_pedimento',
        'cp_clase_ped',
        'fecha_ingreso_puerto',
        'fecha_salida_puerto',
        'dias_estadia',
        'dias_pernocta',
        'tarifa_estadia',
        'tarifa_pernocta',
        'total_estadia',
        'total_pernocta',
        'total_general',
        'motivo_demora',
        'liberado',
        'fecha_liberacion',
        'responsable',
        'estatus_pago',
        'observaciones',
        'observaciones_edo_cuenta',
        'tipo_viaje_seleccion',
        'origen_local',
        'destino_local',
        'costo_maniobra_local',
        'estado_contenedor',
        'fecha_modulacion_local',
        'empresa_local',
        'sub_cliente_local',
        'transportista_local',
        'bloque_local',
        'bloque_hora_i_local',
        'bloque_hora_f_local',
        'en_patio',
        'fecha_en_patio',
        'origen_captura',
        'user_id',
        'estatus_maniobra_id',
        'confirmacion_sello',
        'nuevo_sello',
        'agente_aduanal',
        'fecha_eir',
        'editing_by',
        'editing_at',
        'litros_diesel',
        'litros_urea',
        'km_recorridos',
    ];

    public function Cliente()
    {
        return $this->belongsTo(Client::class, 'id_cliente');
    }

    public function Subcliente()
    {
        return $this->belongsTo(Subclientes::class, 'id_subcliente');
    }

    public function DocCotizacion()
    {
        return $this->hasOne(DocumCotizacion::class, 'id_cotizacion');
    }

    public function Bancos1()
    {
        return $this->belongsTo(Bancos::class, 'id_banco1');
    }

    public function Bancos2()
    {
        return $this->belongsTo(Bancos::class, 'id_banco2');
    }

    public function BancoProv()
    {
        return $this->belongsTo(CuentasBancarias::class, 'id_cuenta_prov');
    }

    public function BancoProv2()
    {
        return $this->belongsTo(CuentasBancarias::class, 'id_cuenta_prov2');
    }

    public function Empresa()
    {
        return $this->belongsTo(Empresas::class, 'id_empresa');
    }

    public function Proveedor()
    {
        return $this->belongsTo(Proveedor::class, 'id_proveedor');
    }

    public function estatusManiobra() //para local y estatus
    {
        return $this->belongsTo(EstatusManiobra::class, 'estatus_maniobra_id');
    }

    public function estadoCuentaCotizacion()
    {
        return $this->hasOne(
            Estado_Cuenta_Cotizaciones::class,
            'cotizacion_id',
            'id'
        );
    }

    public function estadoCuenta()
    {
        return $this->hasOneThrough(
            Estado_Cuenta::class,
            Estado_Cuenta_Cotizaciones::class,
            'cotizacion_id',
            'id',
            'id',
            'estado_cuenta_id'
        );
    }

    public function getAuditoriaData($old = [], $new = [])
    {
        $this->loadMissing('DocCotizacion');

        return [
            'referencia' => $this->DocCotizacion?->num_contenedor,
        ];
    }


    public function movimientos()
    {
        return $this->hasMany(CobroPagoCotizacion::class, 'cotizacion_id');
    }
    //cxc cliente
    public function cobros()
    {
        return $this->movimientos()->whereHas('cobroPago', function ($q) {
            $q->where('tipo', 'cxc');
        });
    }
    //cxp proveedor
    public function pagos()
    {
        return $this->movimientos()->whereHas('cobroPago', function ($q) {
            $q->where('tipo', 'cxp');
        });
    }

    public function getTotalCobradoAttribute()
    {
        return $this->cobros()->sum('monto');
    }

    public function getTotalPagadoAttribute()
    {
        return $this->pagos()->sum('monto');
    }

    //final con nuevo modelo

    public function viajes()
    {
        return $this->belongsToMany(
            Viajes::class,
            'viajes_cotizacion',
            'cotizacion_id',
            'viaje_id'
        )->using(ViajesCotizacion::class);
    }

public function costosViajes()
{
    return $this->hasManyThrough(
        ViajesCostos::class,
        ViajesCotizacion::class,
        'cotizacion_id', // FK en viajes_cotizacion hacia cotizaciones
        'viaje_id',      // FK en viaje_costos hacia viajes_cotizacion
        'id',            // PK en cotizaciones
        'viaje_id'       // campo en viajes_cotizacion que conecta con viaje_costos.viaje_id
    );
}

    protected static function boot()
    {
        parent::boot();

        static::updated(function (Cotizaciones $cotizacion) {
            if ($cotizacion->wasChanged(\App\Services\PlaneacionService::CAMPOS_COTIZACION_WHATSAPP)) {
                app(\App\Services\PlaneacionService::class)->sincronizarMensajeWhatsAppPorCotizacion($cotizacion);
            }
        });

        static::creating(function ($cotizacion) {
            if (empty($cotizacion->id_empresa) && Auth::check()) {
                $cotizacion->id_empresa = Auth::user()->id_empresa;
            }
        });


    }
}
