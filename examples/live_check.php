<?php
/**
 * Read-only check against a real device. It changes nothing on the device.
 *
 * php examples/live_check.php <ip> [port] [commKey] [udp|tcp|auto] [listenSeconds]
 */
require __DIR__ . '/../vendor/autoload.php';

use Jmrashed\Zkteco\Lib\ZKTeco;

if ($argc < 2) {
    fwrite(STDERR, "Usage: php examples/live_check.php <ip> [port] [commKey] [udp|tcp|auto] [listenSeconds]\n");
    exit(1);
}

$zk = new ZKTeco($argv[1], (int) ($argv[2] ?? 4370), (int) ($argv[3] ?? 0), $argv[4] ?? 'auto', 5);

if (!$zk->connect()) {
    fwrite(STDERR, "Could not connect. Check the IP, port, Comm Key and firewall.\n");
    exit(1);
}

try {
    echo 'Protocol:      ' . $zk->getActiveProtocol() . "\n";
    echo 'Serial number: ' . var_export($zk->getDeviceOption('~SerialNumber'), true) . "\n";
    echo 'Device time:   ' . var_export($zk->getTime(), true) . "\n";
    echo 'Users:         ' . count($zk->getUser()) . "\n";
    echo 'Attendance:    ' . count($zk->getAttendance()) . "\n";

    $seconds = (int) ($argv[5] ?? 0);
    if ($seconds > 0) {
        echo "Listening for {$seconds} seconds. Scan a finger or card now.\n";
        $zk->startEventMonitoring(function (array $event) {
            echo "{$event['type']} id={$event['id']} at {$event['timestamp']}\nraw: {$event['raw_data']}\n";
        }, $seconds);
    }
} finally {
    $zk->disconnect();
}
