<?php

return [
    'ip' => env('ZKTECO_IP', '192.168.1.201'),
    'port' => (int) env('ZKTECO_PORT', 4370),
    // The Comm Key set on the device. 0 means none.
    'comm_key' => (int) env('ZKTECO_COMM_KEY', 0),
    // udp, tcp or auto
    'protocol' => env('ZKTECO_PROTOCOL', 'udp'),
    // Socket timeout in seconds
    'timeout' => (float) env('ZKTECO_TIMEOUT', 60.5),

    // Optional. When a URL is set, device events are POSTed to it.
    'webhook' => [
        'url' => env('ZKTECO_WEBHOOK_URL'),
        'secret' => env('ZKTECO_WEBHOOK_SECRET'),
        'events' => ['*'],
    ],
];
