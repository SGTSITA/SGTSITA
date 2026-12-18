<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Traits\Auditable;

class GpsCompany extends Model
{
    use SoftDeletes;
    use Auditable;

    public const IDENTIFIER_GLOBAL     = 'global_gps';
    public const IDENTIFIER_JIMI       = 'jimi_gps';
    public const IDENTIFIER_LEGO       = 'lego_gps';
    public const IDENTIFIER_TRACKER_MX = 'tracker_mx';
    public const IDENTIFIER_BEYOND     = 'beyond_gps';
    public const IDENTIFIER_WIALON     = 'wialon_gps';
    public const IDENTIFIER_SIS_NAANIX = 'sis_naanix';
    public const IDENTIFIER_SKYANGEL   = 'skyangel_gps';
    public const IDENTIFIER_TELCEL     = 'telcel_gps';
    public const IDENTIFIER_SITRACK    = 'sitrack_gps';

    public const IDENTIFIERS = [
        self::IDENTIFIER_GLOBAL,
        self::IDENTIFIER_JIMI,
        self::IDENTIFIER_LEGO,
        self::IDENTIFIER_TRACKER_MX,
        self::IDENTIFIER_BEYOND,
        self::IDENTIFIER_WIALON,
        self::IDENTIFIER_SIS_NAANIX,
        self::IDENTIFIER_SKYANGEL,
        self::IDENTIFIER_TELCEL,
        self::IDENTIFIER_SITRACK,
    ];

    protected $table = 'gps_company';

    /**
     * Nota: 'identifier' se excluye intencionalmente de $fillable para que
     * no pueda ser modificado desde formularios ni endpoints CRUD del sistema.
     */
    protected $fillable = [
        'nombre',
        'url',
        'url_conexion',
        'telefono',
        'correo',
        'contacto',
        'icono',
    ];

    /**
     * Resuelve el identificador canónico del proveedor GPS a partir de:
     * 1) El propio identifier (si ya viene normalizado),
     * 2) Una URL de conexión / cadena histórica (retrocompatibilidad),
     * 3) Un ID numérico histórico (solo como último respaldo).
     */
    public static function resolveIdentifier(?string $value, ?int $legacyId = null): ?string
    {
        $raw = strtolower(trim((string) $value));

        if ($raw !== '') {
            if (in_array($raw, self::IDENTIFIERS, true)) {
                return $raw;
            }

            if (str_contains($raw, '3dtracking.net') || str_contains($raw, 'tecnologistik') || str_contains($raw, 'telcel')) {
                return self::IDENTIFIER_TELCEL;
            }

            if (str_contains($raw, 'sitrack.com') || str_contains($raw, 'sitrack')) {
                return self::IDENTIFIER_SITRACK;
            }

            if (str_contains($raw, 'open.iopgps.com')) {
                return self::IDENTIFIER_GLOBAL;
            }

            if (str_contains($raw, 'skyangel.com')) {
                return self::IDENTIFIER_SKYANGEL;
            }

            if (str_contains($raw, 'gpsv7.com') || str_contains($raw, 'wialon')) {
                return self::IDENTIFIER_WIALON;
            }

            if (str_contains($raw, 'tracksolidpro.com')) {
                return self::IDENTIFIER_JIMI;
            }

            if (str_contains($raw, 'alxdevelopments.com')) {
                return self::IDENTIFIER_LEGO;
            }

            if (str_contains($raw, 'gpstracker.mx')) {
                return self::IDENTIFIER_TRACKER_MX;
            }

            if (str_contains($raw, 'beyond')) {
                return self::IDENTIFIER_BEYOND;
            }

            if (str_contains($raw, 'rastreogps.com') || str_contains($raw, 'naanix')) {
                return self::IDENTIFIER_SIS_NAANIX;
            }
        }

        return match ($legacyId) {
            1 => self::IDENTIFIER_GLOBAL,
            2 => self::IDENTIFIER_JIMI,
            3 => self::IDENTIFIER_LEGO,
            4 => self::IDENTIFIER_TRACKER_MX,
            5 => self::IDENTIFIER_BEYOND,
            6 => self::IDENTIFIER_WIALON,
            7 => self::IDENTIFIER_SIS_NAANIX,
            8 => self::IDENTIFIER_SKYANGEL,
            9 => self::IDENTIFIER_TELCEL,
            default => null,
        };
    }

    /**
     * Accessor: $gpsCompany->resolved_identifier
     */
    public function getResolvedIdentifierAttribute(): ?string
    {
        return self::resolveIdentifier(
            $this->identifier ?: ($this->url_conexion ?: $this->url),
            $this->id ? (int) $this->id : null
        );
    }

    public function serviciosGps()
    {
        return $this->hasMany(ServicioGps::class, 'id_gps_company');
    }

    public function empresas()
    {
        return $this->hasMany(
            GpsCompanyProveedor::class,
            'id_gps_company'
        );
    }
}
