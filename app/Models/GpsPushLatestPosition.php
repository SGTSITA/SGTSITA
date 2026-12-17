<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GpsPushLatestPosition extends Model
{
    protected $table = 'gps_push_latest_positions';

    protected $fillable = [
        'gps_identifier',
        'imei',
        'lat',
        'lng',
        'speed',
        'course',
        'position_type',
        'external_voltage',
        'battery_capacity',
        'acc_status',
        'event_time',
        'last_heartbeat_at',
        'received_at',
        'raw_payload',
    ];

    protected $casts = [
        'lat'               => 'float',
        'lng'               => 'float',
        'speed'             => 'integer',
        'course'            => 'integer',
        'external_voltage'  => 'float',
        'battery_capacity'  => 'integer',
        'acc_status'        => 'boolean',
        'event_time'        => 'integer',
        'last_heartbeat_at' => 'integer',
        'received_at'       => 'datetime',
        'raw_payload'       => 'array',
    ];
}
