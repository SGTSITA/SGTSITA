<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GpsPushConfig extends Model
{
    protected $table = 'gps_push_configs';

    protected $fillable = [
        'gps_identifier',
        'enabled',
        'fallback_rest_enabled',
        'header_name',
        'access_token_encrypted',
        'enforce_ip_whitelist',
        'allowed_ips',
        'accepted_data_types',
        'freshness_ttl_minutes',
        'retention_days',
        'last_received_at',
        'last_received_ip',
        'last_data_type',
        'updated_by',
    ];

    protected $casts = [
        'enabled'               => 'boolean',
        'fallback_rest_enabled' => 'boolean',
        'enforce_ip_whitelist'  => 'boolean',
        'allowed_ips'           => 'array',
        'accepted_data_types'   => 'array',
        'freshness_ttl_minutes' => 'integer',
        'retention_days'        => 'integer',
        'last_received_at'      => 'datetime',
    ];
}
