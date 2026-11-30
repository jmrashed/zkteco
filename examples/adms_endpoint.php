<?php
/**
 * ADMS / iClock endpoint. Route /iclock/* to this file.
 * Read the security notes in the README before you expose it.
 *
 * Local try-out:  ZK_SERIALS=ABC123 php -S 127.0.0.1:8080 examples/adms_endpoint.php
 */
require __DIR__ . '/../vendor/autoload.php';

use Jmrashed\Zkteco\Lib\Adms\AdmsServer;

$serials = array_filter(explode(',', (string) getenv('ZK_SERIALS')));
if (!$serials) {
    http_response_code(500);
    exit("Set ZK_SERIALS to your device serial numbers.\n");
}

// The queue and log files must not be reachable from the web.
$adms = new AdmsServer($serials, sys_get_temp_dir() . '/zkteco-adms.json');

$adms->onAttendance(function (string $serial, array $records) {
    // Replace with your database write. Throwing here makes the device retry.
    foreach ($records as $record) {
        error_log("{$serial}: {$record['id']} at {$record['timestamp']}");
    }
});

$response = $adms->handle();
http_response_code($response['status']);
foreach ($response['headers'] as $name => $value) {
    header("{$name}: {$value}");
}
echo $response['body'];
