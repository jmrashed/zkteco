<?php

namespace Jmrashed\Zkteco\Lib\Adms;

use Jmrashed\Zkteco\Lib\Webhook\WebhookDispatcher;

/**
 * HTTP endpoint for devices that push data with the ADMS / iClock protocol.
 *
 * SECURITY: the protocol has no password. Only listed serial numbers are
 * accepted, but a serial number is not a secret and can be faked. Also limit
 * access at the network level (IP allow list or VPN) and use HTTPS if your
 * devices support it.
 */
class AdmsServer
{
    private const MAX_BODY = 1048576;
    /** Seconds before an unconfirmed data command is sent again, and the life of a one-time command. */
    private const RETRY_AFTER = 300;
    private const MAX_ATTEMPTS = 3;

    /** @var callable|null */
    private $onAttendance = null;
    /** @var callable|null */
    private $onOperationLog = null;
    /** @var callable */
    private $clock;

    /**
     * @param string[] $allowedSerials Serial numbers of your devices. Required.
     * @param string|null $queueFile Writable JSON file, outside the web root. Needed to send commands.
     * @param WebhookDispatcher|null $webhooks Forwards pushed data. Delivery is synchronous.
     * @param int $timezoneOffset Sent to the device as its time zone.
     * @param callable|null $clock Returns the current Unix time.
     */
    public function __construct(
        private array $allowedSerials,
        private ?string $queueFile = null,
        private ?WebhookDispatcher $webhooks = null,
        private int $timezoneOffset = 0,
        ?callable $clock = null
    ) {
        $this->allowedSerials = array_values(array_filter(array_map('strval', $allowedSerials)));
        if (!$this->allowedSerials) {
            throw new \InvalidArgumentException('List at least one allowed device serial number.');
        }
        $this->clock = $clock ?? 'time';
    }

    /**
     * fn(string $serialNumber, array $records). Each record has serial_number, uid, id,
     * state (verification method), timestamp and type (check-in/out).
     *
     * If it throws, no "OK" is sent, so the device can send the records again.
     */
    public function onAttendance(callable $callback): self
    {
        $this->onAttendance = $callback;

        return $this;
    }

    /** fn(string $serialNumber, array $operations). Passwords and templates are not passed on. */
    public function onOperationLog(callable $callback): self
    {
        $this->onOperationLog = $callback;

        return $this;
    }

    /**
     * Handle one request. Arguments default to the current PHP request.
     *
     * @return array{status: int, headers: array<string, string>, body: string}
     */
    public function handle(?string $method = null, ?string $uri = null, ?array $query = null, ?string $body = null): array
    {
        $method = strtoupper($method ?? $_SERVER['REQUEST_METHOD'] ?? 'GET');
        $path = (string) parse_url($uri ?? $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
        $query ??= $_GET;

        $serial = $query['SN'] ?? null;
        if (!is_string($serial) || !in_array($serial, $this->allowedSerials, true)) {
            return $this->response(403, "Forbidden\r\n");
        }

        $body ??= (string) file_get_contents('php://input', false, null, 0, self::MAX_BODY + 1);
        if (strlen($body) > self::MAX_BODY) {
            return $this->response(413, "Payload too large\r\n");
        }

        if (str_contains($path, 'getrequest')) {
            $commands = $this->takeCommands($serial);

            return $this->response(200, $commands ? implode("\r\n", $commands) . "\r\n" : "OK\r\n");
        }

        if (str_contains($path, 'devicecmd')) {
            $this->confirmCommands($serial, $body);

            return $this->response(200, "OK\r\n");
        }

        if (!str_contains($path, 'cdata')) {
            return $this->response(404, "Not found\r\n");
        }

        if ($method === 'GET') {
            return $this->response(200, implode("\r\n", [
                "GET OPTION FROM: {$serial}",
                'ATTLOGStamp=None',
                'OPERLOGStamp=9999',
                'ATTPHOTOStamp=None',
                'ErrorDelay=30',
                'Delay=10',
                'TransTimes=00:00;14:05',
                'TransInterval=1',
                "TransFlag=TransData AttLog\tOpLog\tAttPhoto\tEnrollUser\tChgUser\tEnrollFP\tChgFP\tFPImag",
                "TimeZone={$this->timezoneOffset}",
                'Realtime=1',
                'Encrypt=None',
            ]) . "\r\n");
        }

        $table = strtoupper(is_string($query['table'] ?? null) ? $query['table'] : '');

        if ($table === 'ATTLOG') {
            return $this->accept($serial, $this->parseAttendance($body, $serial), $this->onAttendance, 'attendance.push', 'records');
        }
        if ($table === 'OPERLOG') {
            return $this->accept($serial, $this->parseOperations($body), $this->onOperationLog, 'operation.push', 'operations');
        }

        return $this->response(200, "OK\r\n");
    }

    private function accept(string $serial, array $items, ?callable $callback, string $event, string $name): array
    {
        if ($items) {
            if ($callback) {
                $callback($serial, $items);
            }
            $this->webhooks?->dispatch($event, ['serial_number' => $serial, $name => $items]);
        }

        return $this->response(200, 'OK: ' . count($items) . "\r\n");
    }

    private function response(int $status, string $body): array
    {
        return ['status' => $status, 'headers' => ['Content-Type' => 'text/plain', 'Cache-Control' => 'no-store'], 'body' => $body];
    }

    /** Lines are: PIN, time, punch state, verification method (tab separated). Bad lines are skipped. */
    private function parseAttendance(string $body, string $serial): array
    {
        $records = [];
        foreach (preg_split('/\r\n|\r|\n/', $body) as $line) {
            $f = explode("\t", trim($line));
            if (count($f) < 2 || $f[0] === '' || strlen($f[0]) > 24) {
                continue;
            }
            $date = \DateTime::createFromFormat('!Y-m-d H:i:s', $f[1]);
            if (!$date || $date->format('Y-m-d H:i:s') !== $f[1]) {
                continue;
            }
            $records[] = [
                'serial_number' => $serial,
                'uid' => ctype_digit($f[0]) ? (int) $f[0] : 0,
                'id' => $f[0],
                'state' => (int) ($f[3] ?? 0),
                'timestamp' => $f[1],
                'type' => (int) ($f[2] ?? 0),
            ];
        }

        return $records;
    }

    /** Only USER lines are decoded. Other lines are reported by name, so secrets are not passed on. */
    private function parseOperations(string $body): array
    {
        $operations = [];
        foreach (preg_split('/\r\n|\r|\n/', trim($body)) as $line) {
            if ($line === '') {
                continue;
            }
            if (!str_starts_with($line, 'USER ')) {
                $operations[] = ['operation' => strtok($line, " \t")];
                continue;
            }
            $fields = [];
            foreach (explode("\t", substr($line, 5)) as $pair) {
                [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
                $fields[trim($name)] = trim($value);
            }
            $operations[] = [
                'operation' => 'USER',
                'id' => $fields['PIN'] ?? '',
                'name' => $fields['Name'] ?? '',
                'role' => (int) ($fields['Pri'] ?? 0),
                'cardno' => $fields['Card'] ?? '',
            ];
        }

        return $operations;
    }

    // Commands for the device, delivered when it polls /iclock/getrequest.

    public function queueUpdateUser(string $serial, string $pin, string $name, int $role = 0, string $password = '', string $card = ''): int
    {
        $this->assertFields($pin, $name, $password, $card);

        return $this->queue($serial, "DATA UPDATE USERINFO PIN={$pin}\tName={$name}\tPri={$role}\tPasswd={$password}\tCard={$card}", true);
    }

    public function queueDeleteUser(string $serial, string $pin): int
    {
        $this->assertFields($pin);

        return $this->queue($serial, "DATA DELETE USERINFO PIN={$pin}", true);
    }

    /** Sent once, and dropped if the device does not poll within 5 minutes. */
    public function queueUnlockDoor(string $serial): int
    {
        return $this->queue($serial, 'AC_UNLOCK', false);
    }

    /** Sent once, and dropped if the device does not poll within 5 minutes. */
    public function queueReboot(string $serial): int
    {
        return $this->queue($serial, 'REBOOT', false);
    }

    /** Deletes the attendance log on the device. Sent once. */
    public function queueClearAttendance(string $serial): int
    {
        return $this->queue($serial, 'CLEAR LOG', false);
    }

    private function assertFields(string ...$values): void
    {
        foreach ($values as $value) {
            if (strpbrk($value, "\t\r\n\0") !== false) {
                throw new \InvalidArgumentException('Command fields must not contain tabs or line breaks.');
            }
        }
    }

    private function queue(string $serial, string $command, bool $retry): int
    {
        if (!in_array($serial, $this->allowedSerials, true)) {
            throw new \InvalidArgumentException("Serial number is not allowed: {$serial}");
        }
        if ($this->queueFile === null) {
            throw new \LogicException('A queue file is needed to send commands.');
        }
        $id = random_int(1, 999999999);

        $this->withQueue(function (array &$queue) use ($serial, $command, $retry, $id) {
            $queue[$serial][] = ['id' => $id, 'command' => $command, 'retry' => $retry, 'created' => ($this->clock)(), 'sent' => null, 'attempts' => 0];
        });

        return $id;
    }

    /** @return string[] Lines to send now. */
    private function takeCommands(string $serial): array
    {
        if ($this->queueFile === null) {
            return [];
        }

        return $this->withQueue(function (array &$queue) use ($serial) {
            $now = ($this->clock)();
            $lines = [];
            $keep = [];

            foreach ($queue[$serial] ?? [] as $item) {
                if (!$item['retry']) {
                    // A late unlock or reboot is dangerous, so a stale one is dropped.
                    if ($now - $item['created'] <= self::RETRY_AFTER) {
                        $lines[] = "C:{$item['id']}:{$item['command']}";
                    }
                    continue;
                }
                if ($item['sent'] === null || $now - $item['sent'] > self::RETRY_AFTER) {
                    if ($item['attempts'] >= self::MAX_ATTEMPTS) {
                        error_log("ZKTeco ADMS command {$item['id']} for {$serial} was never confirmed");
                        continue;
                    }
                    $item['sent'] = $now;
                    $item['attempts']++;
                    $lines[] = "C:{$item['id']}:{$item['command']}";
                }
                $keep[] = $item;
            }
            $queue[$serial] = $keep;

            return $lines;
        });
    }

    /** The device reports results as "ID=<id>&Return=<code>&CMD=<name>", one per line. */
    private function confirmCommands(string $serial, string $body): void
    {
        if ($this->queueFile === null || !preg_match_all('/(?:^|\n)ID=(\d+)/', $body, $matches)) {
            return;
        }
        $done = array_map('intval', $matches[1]);

        $this->withQueue(function (array &$queue) use ($serial, $done) {
            $queue[$serial] = array_values(array_filter($queue[$serial] ?? [], fn ($item) => !in_array($item['id'], $done, true)));
        });
    }

    /** Read, change and write the queue under one lock. */
    private function withQueue(callable $change): mixed
    {
        $handle = fopen($this->queueFile, 'c+');
        if ($handle === false) {
            throw new \RuntimeException("Cannot open queue file: {$this->queueFile}");
        }
        try {
            flock($handle, LOCK_EX);
            $queue = json_decode((string) stream_get_contents($handle), true) ?: [];
            $result = $change($queue);
            rewind($handle);
            ftruncate($handle, 0);
            fwrite($handle, json_encode($queue, JSON_THROW_ON_ERROR));

            return $result;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
