<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use App\Traits\Auditable;

class DocumCotizacion extends Model
{
    use HasFactory;
    use Auditable;
    protected $table = 'docum_cotizacion';

    protected $fillable = [
     'id_cotizacion',
     'id_empresa',
     'num_contenedor',
     'terminal',
     'num_autorizacion',
     'boleta_liberacion',
     'doda',

     'num_boleta_liberacion',
     'num_doda',
     'num_carta_porte',

     'boleta_vacio',
     'fecha_boleta_vacio',

     'eir',
     'doc_eir',

     'ccp',
     'doc_ccp',

     'foto_patio',
     'boleta_patio',
     'fecha_boleta_patio',

     'cima',
     'cita_at',
     'eta',
     'naviera_id',
     'pedimento_recibido_at',

     'evidencia_descarga',
     'fecha_evidencia_descarga',
     'comprobante_pago_pdf',
     'comprobante_pago_xml',
     'comprobante_pago_pdf_at',
     'comprobante_pago_xml_at'
];

    public function Cotizacion()
    {
        return $this->belongsTo(Cotizaciones::class, 'id_cotizacion');
    }

    public function Asignaciones()
    {
        return $this->hasOne(Asignaciones::class, 'id_contenedor');
    }


    public function getAuditoriaData($old = [], $new = [])
    {
        return [
            'referencia' => $this->num_contenedor,
        ];
    }

    public function naviera()
    {
        return $this->belongsTo(Naviera::class, 'naviera_id');
    }

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($empresa) {
            $empresa->id_empresa = Auth::user()->id_empresa;
        });

        static::updated(function (DocumCotizacion $doc) {
            if ($doc->wasChanged('num_contenedor') && $doc->id_cotizacion) {
                $cotizacion = Cotizaciones::find($doc->id_cotizacion);
                if ($cotizacion) {
                    app(\App\Services\PlaneacionService::class)->sincronizarMensajeWhatsAppPorCotizacion($cotizacion);
                }
            }
        });

       /*  static::updating(function ($empresa) {   ?? seriva este cambio para algo en algun momento el contenedor vuelve a su origen? o deberian cambiarlo desde sgt
            $empresa->id_empresa = Auth::user()->id_empresa;
        }); */
    }
}
