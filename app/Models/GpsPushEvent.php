<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class GpsPushEvent extends Model
{
    protected $table = 'gps_push_events';

    public $timestamps = false;

    protected $fillable = [
        'gps_identifier',
        'data_type',
        'imei',
        'event_time',
        'alarm_code',
        'alarm_time',
        'lat',
        'lng',
        'speed',
        'fence_id',
        'fence_name',
        'source_ip',
        'http_status',
        'status_detail',
        'raw_payload',
        'created_at',
    ];

    protected $casts = [
        'event_time'  => 'integer',
        'alarm_time'  => 'integer',
        'lat'         => 'float',
        'lng'         => 'float',
        'speed'       => 'integer',
        'fence_id'    => 'integer',
        'http_status' => 'integer',
        'raw_payload' => 'array',
        'created_at'  => 'datetime',
    ];
}
