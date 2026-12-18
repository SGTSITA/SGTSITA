<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],
    'globalGps' => [
        'appid' => env('GLOBAL_GPS_APP_ID'),
        'appkey' => env('GLOBAL_GPS_ACCESS_KEY'),
        'url_base' => env('GLOBAL_GPS_API_URL'),
    ],
    'global_gps_push' => [
        'token'       => env('GLOBAL_GPS_PUSH_TOKEN'),
        'header_name' => env('GLOBAL_GPS_PUSH_HEADER', 'accessToken'),
        'enforce_ip'  => filter_var(env('GLOBAL_GPS_PUSH_ENFORCE_IP', false), FILTER_VALIDATE_BOOLEAN),
        'allowed_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('GLOBAL_GPS_PUSH_ALLOWED_IPS', '163.53.170.38,119.13.102.160'))))),
    ],
    'SkyAngelGps' => [
        'url_base' => env('SKY_ANGEL_GPS_URL'),
        'username' => env('SKY_ANGEL_GPS_USERNAME'),
        'password' => env('SKY_ANGEL_GPS_PASSWORD')
    ],

    'JimiGps' => [
        'url_base'  => env('JIMI_GPS_URL'),
        'username'  => env('JIMI_GPS_ACCOUNT'),
        'password'  => env('JIMI_GPS_PASSWORD'),
        'appKey'    => env('JIMI_GPS_APPKEY'),
        'appSecret' => env('JIMI_GPS_APPSECRET'),
    ],
    'LegoGps' => [
        'url_base'  => env('LEGO_GPS_URL'),
        'appKey'  => env('X_ACCESS_TOKEN')

    ],
    'GpsTrackerMX' => [
        'url_base'  => env('GPS_TRACKER_URL'),
    ],
    'BeyondGpsCustomized' => [
        'url_base'  => env('GPS_BEYOND_URL')
    ],
    'WialonGpsCustomized' => [
        'url_base'  => env('GPS_WIALON_URL')
    ],
    'GooMaps' => [
        'apikey' => env('GOOLEAPIMAPS', )

    ],
    'googleMapsApi' => [
        'apikey' => env('GOOLEAPIMAPS')

    ],

    'GPS_SIS_URL' => [
        'urlbasesoap' => env('GPS_SIS_URL_SOAP', env('GPS_SIS_URL')),
        'url_base'    => env('GPS_NAANIX_URL', 'https://3.90.229.208:8058/MClientesExternosJSPY'),
        'client_id'   => env('GPS_NAANIX_CLIENT_ID', '937184269'),
        'timeout'     => env('GPS_NAANIX_TIMEOUT', 10),
        'verify_ssl'  => env('GPS_NAANIX_VERIFY_SSL', false),
    ],

    'TelcelGps' => [
        'url_base'     => env('TELCEL_GPS_URL', 'https://apiv2.3dtracking.net'),
        'timeout'      => env('TELCEL_GPS_TIMEOUT', 15),
        'verify_ssl'   => env('TELCEL_GPS_VERIFY_SSL', true),
        'last_minutes' => env('TELCEL_GPS_LAST_MINUTES', 30),
    ],

    'SitrackGps' => [
        'url_base'   => env('SITRACK_GPS_URL', 'https://externalappgw.mx.sitrack.com'),
        'auth_mode'  => env('SITRACK_GPS_AUTH_MODE', 'session'),
        'timeout'    => env('SITRACK_GPS_TIMEOUT', 10),
        'verify_ssl' => env('SITRACK_GPS_VERIFY_SSL', true),
        'cache_ttl'  => env('SITRACK_GPS_CACHE_TTL', 30),
    ],
];
