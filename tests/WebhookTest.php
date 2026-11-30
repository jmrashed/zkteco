<?php

namespace Tests;

use Jmrashed\Zkteco\Lib\Sync\AttendanceSync;
use Jmrashed\Zkteco\Lib\Webhook\WebhookDispatcher;
use Jmrashed\Zkteco\Lib\ZKTeco;
use PHPUnit\Framework\TestCase;

class WebhookTest extends TestCase
{
    private string $state;
    /** @var array<int, array{url: string, body: string, headers: array}> */
    private array $requests = [];
    /** @var int[] */
    private array $statuses = [];

    protected function setUp(): void
    {
        $this->state = sys_get_temp_dir() . '/zk_state_' . uniqid() . '.json';
    }

    protected function tearDown(): void
    {
        @unlink($this->state);
    }

    private function dispatcher(int $maxAttempts = 3): WebhookDispatcher
    {
        return new WebhookDispatcher(maxAttempts: $maxAttempts, retryDelayMs: 0, transport: function (string $url, string $body, array $headers): array {
            $this->requests[] = compact('url', 'body', 'headers');

            return [array_shift($this->statuses) ?? 200, null];
        });
    }

    private function record(string $id, string $timestamp): array
    {
        return ['uid' => (int) $id, 'id' => $id, 'state' => 1, 'timestamp' => $timestamp, 'type' => 0];
    }

    private function sentIds(): array
    {
        $ids = [];
        foreach ($this->requests as $request) {
            $ids = array_merge($ids, array_column(json_decode($request['body'], true)['data']['records'], 'id'));
        }

        return $ids;
    }

    public function testSignatureNeedsTimestampAndRejectsReplay(): void
    {
        $now = time();
        $signature = WebhookDispatcher::sign('{}', 'secret', $now);

        $this->assertTrue(WebhookDispatcher::verify('{}', $signature, $now, 'secret'));
        $this->assertFalse(WebhookDispatcher::verify('{}', $signature, null, 'secret'));
        $this->assertFalse(WebhookDispatcher::verify('{"a":1}', $signature, $now, 'secret'));
        $this->assertFalse(WebhookDispatcher::verify('{}', $signature, $now, ''));
        $old = $now - 3600;
        $this->assertFalse(WebhookDispatcher::verify('{}', WebhookDispatcher::sign('{}', 'secret', $old), $old, 'secret'));
    }

    public function testDispatchFiltersEventsAndSigns(): void
    {
        $d = $this->dispatcher();
        $d->addEndpoint('https://a.test/hook', 's', ['attendance.*']);
        $d->addEndpoint('https://b.test/hook', null, ['user.deleted']);
        $seen = [];
        $d->on('*', function (string $event) use (&$seen) { $seen[] = $event; });
        $d->on('*', function () { throw new \RuntimeException('listener bug'); });

        $log = ini_set('error_log', $this->state);
        $results = $d->dispatch('attendance.punch', ['id' => '1']);
        ini_set('error_log', (string) $log);

        $this->assertCount(1, $results);
        $this->assertTrue($results[0]['success']);
        $this->assertSame(['attendance.punch'], $seen);
        $headers = $this->requests[0]['headers'];
        $this->assertTrue(WebhookDispatcher::verify($this->requests[0]['body'], $headers['X-ZKTeco-Signature'], $headers['X-ZKTeco-Timestamp'], 's'));
    }

    public function testRetriesServerErrorsButNotClientErrors(): void
    {
        $d = $this->dispatcher();
        $this->statuses = [500, 200];
        $this->assertSame(2, $d->post('https://a.test', [])['attempts']);

        $this->statuses = [401];
        $result = $d->post('https://a.test', []);
        $this->assertFalse($result['success']);
        $this->assertSame(1, $result['attempts']);
    }

    public function testRejectsNonHttpUrlAndHeaderInjection(): void
    {
        $d = $this->dispatcher();
        foreach ([
            fn () => $d->post('file:///etc/passwd', []),
            fn () => $d->post('https://a.test', [], null, ['X' => "a\r\nB: c"]),
        ] as $call) {
            try {
                $call();
                $this->fail('expected rejection');
            } catch (\InvalidArgumentException $e) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame([], $this->requests);
    }

    public function testRealTransportReportsConnectionFailure(): void
    {
        $result = (new WebhookDispatcher(timeout: 1, maxAttempts: 1))->post('http://127.0.0.1:1/hook', []);

        $this->assertFalse($result['success']);
        $this->assertSame(0, $result['status_code']);
        $this->assertNotEmpty($result['error']);
    }

    public function testSyncSendsOnlyNewRecordsIncludingSameSecond(): void
    {
        $sync = new AttendanceSync($this->dispatcher());
        $first = [$this->record('1', '2026-01-01 09:00:00')];
        $options = ['state_file' => $this->state];

        $sync->send($first, 'https://a.test', $options);
        $second = array_merge($first, [$this->record('2', '2026-01-01 09:00:00')]);
        $result = $sync->send($second, 'https://a.test', $options);
        $third = $sync->send($second, 'https://a.test', $options);

        $this->assertSame(['1', '2'], $this->sentIds());
        $this->assertSame(1, $result['total_records']);
        $this->assertSame(0, $third['total_records']);
    }

    public function testSyncStopsAtFirstFailedBatchAndResumes(): void
    {
        $sync = new AttendanceSync($this->dispatcher(1));
        $records = [
            $this->record('3', '2026-01-01 09:00:03'),
            $this->record('1', '2026-01-01 09:00:01'),
            $this->record('2', '2026-01-01 09:00:02'),
        ];
        $options = ['state_file' => $this->state, 'batch_size' => 1];

        $this->statuses = [200, 500];
        $result = $sync->send($records, 'https://a.test', $options);
        $this->assertFalse($result['success']);
        $this->assertSame(1, $result['sent_records']);
        $this->assertCount(2, $this->requests);

        $this->requests = [];
        $this->assertTrue($sync->send($records, 'https://a.test', $options)['success']);
        $this->assertSame(['2', '3'], $this->sentIds());
    }

    public function testFarFutureRecordDoesNotMoveCursor(): void
    {
        $sync = new AttendanceSync($this->dispatcher());
        $options = ['state_file' => $this->state];

        $sync->send([$this->record('9', '2090-01-01 00:00:00')], 'https://a.test', $options);
        $result = $sync->send([$this->record('1', '2026-01-01 09:00:00')], 'https://a.test', $options);

        $this->assertSame(1, $result['total_records']);
    }

    public function testPostUsersNeverSendsPasswords(): void
    {
        $zk = $this->getMockBuilder(ZKTeco::class)->disableOriginalConstructor()
            ->onlyMethods(['_command', 'getUser'])->getMock();
        $zk->method('getUser')->willReturn(['108' => ['uid' => 1, 'userid' => '108', 'name' => 'A', 'password' => '4321']]);
        $zk->setWebhookDispatcher($this->dispatcher());

        $this->assertTrue($zk->postUsers('https://a.test')['success']);
        $this->assertStringNotContainsString('4321', $this->requests[0]['body']);
    }

    public function testClientEmitsEventsOnlyWhenDeviceAccepts(): void
    {
        $d = $this->dispatcher();
        $d->addEndpoint('https://a.test');
        $zk = $this->getMockBuilder(ZKTeco::class)->disableOriginalConstructor()->onlyMethods(['_command'])->getMock();
        $zk->method('_command')->willReturnOnConsecutiveCalls('', false, '');
        $zk->setWebhookDispatcher($d);

        $zk->setUser(1, '108', 'A', '4321');
        $zk->removeUser(1);       // device did not answer: no event
        $zk->clearAttendance();

        $this->assertSame(['user.saved', 'attendance.cleared'], array_map(fn ($r) => $r['headers']['X-ZKTeco-Event'], $this->requests));
        $this->assertStringNotContainsString('4321', $this->requests[0]['body']);
    }
}
