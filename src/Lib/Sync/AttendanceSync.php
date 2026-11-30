<?php

namespace Jmrashed\Zkteco\Lib\Sync;

use Jmrashed\Zkteco\Lib\Webhook\WebhookDispatcher;

/**
 * Sends attendance records to an HTTP API in batches.
 *
 * With a state file, only records not yet delivered are sent. Delivery is
 * "at least once": make the receiver ignore duplicates. Records older than the
 * saved position are skipped, so reset the state file if the device clock was
 * moved backwards.
 */
class AttendanceSync
{
    public function __construct(private WebhookDispatcher $dispatcher)
    {
    }

    /**
     * Options:
     *  - state_file: JSON file that remembers what was delivered
     *  - state_key: name inside the state file (default: the URL)
     *  - batch_size: records per request (default 500)
     *  - secret: sign requests (see WebhookDispatcher::verify)
     *  - token: sent as "Authorization: Bearer <token>"
     *  - headers: extra headers
     *
     * Sending stops at the first failed batch.
     *
     * @param array $records Records as returned by getAttendance().
     * @return array{success: bool, total_records: int, sent_records: int, batches_sent: int, error: ?string}
     */
    public function send(array $records, string $url, array $options = []): array
    {
        $file = $options['state_file'] ?? null;
        $key = $options['state_key'] ?? $url;
        $state = $this->readState($file);
        $last = $state[$key]['timestamp'] ?? null;
        $seen = $state[$key]['seen'] ?? [];

        // Several punches can share one second, so remember which ones were sent for the last second.
        $new = array_values(array_filter($records, function (array $r) use ($last, $seen) {
            $order = $last === null ? 1 : strcmp($r['timestamp'], $last);

            return $order > 0 || ($order === 0 && !in_array($this->fingerprint($r), $seen, true));
        }));
        usort($new, fn (array $a, array $b) => strcmp($a['timestamp'], $b['timestamp']));

        $headers = $options['headers'] ?? [];
        if (!empty($options['token'])) {
            $headers['Authorization'] = 'Bearer ' . $options['token'];
        }

        $sent = 0;
        $batches = 0;
        $error = null;

        foreach (array_chunk($new, max(1, (int) ($options['batch_size'] ?? 500))) as $batch) {
            $result = $this->dispatcher->post($url, ['records' => $batch], $options['secret'] ?? null, $headers, 'attendance.sync');
            $batches++;

            if (!$result['success']) {
                $error = $result['error'];
                break;
            }
            $sent += count($batch);

            foreach ($batch as $record) {
                // A corrupted far-future date must not hide every later punch.
                if (strtotime($record['timestamp']) > time() + 86400) {
                    continue;
                }
                if ($record['timestamp'] !== $last) {
                    $last = $record['timestamp'];
                    $seen = [];
                }
                $seen[] = $this->fingerprint($record);
            }

            if ($file !== null && $last !== null) {
                $state[$key] = ['timestamp' => $last, 'seen' => $seen];
                $this->writeState($file, $state);
            }
        }

        return [
            'success' => $error === null,
            'total_records' => count($new),
            'sent_records' => $sent,
            'batches_sent' => $batches,
            'error' => $error,
        ];
    }

    private function fingerprint(array $record): string
    {
        return implode('|', [$record['uid'] ?? '', $record['id'] ?? '', $record['state'] ?? '', $record['type'] ?? '']);
    }

    private function readState(?string $file): array
    {
        if ($file === null || !is_file($file)) {
            return [];
        }

        // A damaged file means everything is sent again, which loses nothing.
        return json_decode((string) file_get_contents($file), true) ?: [];
    }

    private function writeState(string $file, array $state): void
    {
        $temporary = $file . '.tmp';
        if (
            file_put_contents($temporary, json_encode($state, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE), LOCK_EX) === false ||
            !rename($temporary, $file)
        ) {
            throw new \RuntimeException("Cannot write sync state file: {$file}");
        }
    }
}
