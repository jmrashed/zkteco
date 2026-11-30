<?php
/**
 * Send new attendance records to your API, for example from cron.
 *
 * ZK_IP=192.168.1.201 API_URL=https://example.com/api/attendance API_TOKEN=... SIGNING_SECRET=... \
 *   php examples/sync_and_webhooks.php
 */
require __DIR__ . '/../vendor/autoload.php';

use Jmrashed\Zkteco\Lib\ZKTeco;

$url = getenv('API_URL');
if (!$url) {
    fwrite(STDERR, "Set API_URL.\n");
    exit(1);
}

$zk = new ZKTeco(getenv('ZK_IP') ?: '192.168.1.201', 4370, (int) getenv('ZK_COMM_KEY'), 'auto', 10);

if (!$zk->connectWithRetry()) {
    fwrite(STDERR, "Could not connect to the device.\n");
    exit(1);
}

try {
    $result = $zk->postAttendance($url, [
        'token' => getenv('API_TOKEN') ?: null,
        'secret' => getenv('SIGNING_SECRET') ?: null,
        // Keep this file outside any public web folder.
        'state_file' => sys_get_temp_dir() . '/zkteco-sync.json',
    ]);
} finally {
    $zk->disconnect();
}

echo "{$result['sent_records']} of {$result['total_records']} new records sent.\n";

if (!$result['success']) {
    fwrite(STDERR, "Sync failed: {$result['error']}\n");
    exit(1);
}
