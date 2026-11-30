<?php

namespace Jmrashed\Zkteco\Lib\Webhook;

/**
 * Sends events to HTTP endpoints and local listeners.
 *
 * Delivery is synchronous: a slow endpoint blocks the caller. With a secret,
 * each request is signed with HMAC-SHA256 over "<timestamp>.<body>".
 */
class WebhookDispatcher
{
    /** @var array<int, array{url: string, secret: ?string, events: string[], headers: array}> */
    private array $endpoints = [];

    /** @var array<int, array{string, callable}> */
    private array $listeners = [];

    /** @var callable|null */
    private $transport;

    /**
     * @param int $timeout Seconds per request.
     * @param int $maxAttempts Attempts per request.
     * @param int $retryDelayMs Delay before a retry; grows with each attempt.
     * @param callable|null $transport Custom HTTP client:
     *        fn(string $url, string $body, array $headers): array{0: int $status, 1: ?string $error}
     */
    public function __construct(
        private int $timeout = 10,
        private int $maxAttempts = 3,
        private int $retryDelayMs = 400,
        ?callable $transport = null
    ) {
        $this->transport = $transport;
    }

    /**
     * @param string[] $events Names to send. Supports '*' and prefixes such as 'attendance.*'.
     */
    public function addEndpoint(string $url, ?string $secret = null, array $events = ['*'], array $headers = []): self
    {
        $this->assertSafe($url, $headers);
        $this->endpoints[] = ['url' => $url, 'secret' => $secret, 'events' => $events, 'headers' => $headers];

        return $this;
    }

    /** Local listener: fn(string $event, array $data). */
    public function on(string $pattern, callable $listener): self
    {
        $this->listeners[] = [$pattern, $listener];

        return $this;
    }

    /**
     * Notify matching listeners and endpoints. A failure never stops the other deliveries.
     *
     * @return array[] One result per endpoint, as returned by post().
     */
    public function dispatch(string $event, array $data): array
    {
        foreach ($this->listeners as [$pattern, $listener]) {
            if ($this->matches($pattern, $event)) {
                try {
                    $listener($event, $data);
                } catch (\Throwable $e) {
                    error_log("ZKTeco listener for {$event} failed: " . $e->getMessage());
                }
            }
        }

        $results = [];
        foreach ($this->endpoints as $endpoint) {
            foreach ($endpoint['events'] as $pattern) {
                if ($this->matches($pattern, $event)) {
                    $results[] = $this->post($endpoint['url'], $data, $endpoint['secret'], $endpoint['headers'], $event);
                    break;
                }
            }
        }

        return $results;
    }

    /**
     * POST {id, event, timestamp, data} as JSON. Retries network errors, 408, 429 and 5xx.
     * Redirects are not followed, so credentials stay with the given URL.
     *
     * @return array{url: string, event: string, success: bool, status_code: int, attempts: int, error: ?string}
     */
    public function post(string $url, array $data, ?string $secret = null, array $headers = [], string $event = 'message'): array
    {
        $this->assertSafe($url, $headers);

        $id = bin2hex(random_bytes(12));
        $status = 0;
        $error = null;
        $attempt = 0;

        while ($attempt < max(1, $this->maxAttempts)) {
            $attempt++;

            // Signed per attempt, so a late retry is still inside the receiver's time window.
            $timestamp = time();
            $body = json_encode(
                ['id' => $id, 'event' => $event, 'timestamp' => $timestamp, 'data' => $data],
                JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE
            );
            $send = [
                'Content-Type' => 'application/json',
                'X-ZKTeco-Event' => $event,
                'X-ZKTeco-Delivery' => $id,
                'X-ZKTeco-Timestamp' => (string) $timestamp,
            ];
            if ($secret !== null && $secret !== '') {
                $send['X-ZKTeco-Signature'] = self::sign($body, $secret, $timestamp);
            }

            [$status, $error] = $this->transport
                ? ($this->transport)($url, $body, $send + $headers)
                : $this->httpPost($url, $body, $send + $headers);

            $success = $status >= 200 && $status < 300;
            if ($success || ($status >= 300 && $status < 500 && $status !== 408 && $status !== 429)) {
                break;
            }
            if ($attempt < $this->maxAttempts) {
                usleep($this->retryDelayMs * 1000 * $attempt);
            }
        }

        $success = $status >= 200 && $status < 300;

        return [
            'url' => $url,
            'event' => $event,
            'success' => $success,
            'status_code' => $status,
            'attempts' => $attempt,
            'error' => $success ? null : ($error ?? "HTTP {$status}"),
        ];
    }

    public static function sign(string $body, string $secret, int $timestamp): string
    {
        return 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $body, $secret);
    }

    /**
     * Verify a request on the receiving side. A timestamp is required, to limit replays.
     * To block replays inside the window too, store the payload 'id' and reject repeats.
     *
     * @param string $body Raw request body.
     * @param string $signature X-ZKTeco-Signature header.
     * @param int|string|null $timestamp X-ZKTeco-Timestamp header.
     */
    public static function verify(string $body, string $signature, int|string|null $timestamp, string $secret, int $toleranceSeconds = 300): bool
    {
        if ($secret === '' || !is_numeric($timestamp) || abs(time() - (int) $timestamp) > $toleranceSeconds) {
            return false;
        }

        return hash_equals(self::sign($body, $secret, (int) $timestamp), $signature);
    }

    private function matches(string $pattern, string $event): bool
    {
        return $pattern === '*'
            || $pattern === $event
            || (str_ends_with($pattern, '.*') && str_starts_with($event, substr($pattern, 0, -1)));
    }

    private function assertSafe(string $url, array $headers): void
    {
        if (!preg_match('#^https?://#i', $url)) {
            throw new \InvalidArgumentException('Webhook URL must start with http:// or https://');
        }
        foreach ($headers as $name => $value) {
            if (strpbrk($name . $value, "\r\n\0") !== false) {
                throw new \InvalidArgumentException('Webhook headers must not contain line breaks');
            }
        }
    }

    /** @return array{int, ?string} */
    private function httpPost(string $url, string $body, array $headers): array
    {
        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = "{$name}: {$value}";
        }

        // TLS certificates are verified by PHP's default stream settings.
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => implode("\r\n", $lines),
            'content' => $body,
            'timeout' => $this->timeout,
            'ignore_errors' => true,
            'follow_location' => 0,
        ]]);

        $stream = @fopen($url, 'r', false, $context);
        if ($stream === false) {
            return [0, error_get_last()['message'] ?? 'Connection failed'];
        }
        $meta = stream_get_meta_data($stream);
        fclose($stream);

        foreach ($meta['wrapper_data'] ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $match)) {
                return [(int) $match[1], null];
            }
        }

        return [0, 'No HTTP status in the response'];
    }
}
