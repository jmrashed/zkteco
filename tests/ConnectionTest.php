<?php

namespace Tests;

use Jmrashed\Zkteco\Lib\ZKTeco;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeDevice;

class ConnectionTest extends TestCase
{
    private ?FakeDevice $device = null;

    protected function tearDown(): void
    {
        $this->device?->stop();
        $this->device = null;
    }

    private function client(string $protocol = 'udp', int $deviceKey = 0, int $clientKey = 0, ?string $clientProtocol = null): ZKTeco
    {
        $this->device = new FakeDevice($protocol, $deviceKey);

        return new ZKTeco('127.0.0.1', $this->device->port, $clientKey, $clientProtocol ?? $protocol, 2);
    }

    public function testCommKeyMatchesKnownVector(): void
    {
        // key 0, session 0: "ZKSO" with halves swapped, XOR tick 50, third byte = tick
        $this->assertSame('617d3279', bin2hex(ZKTeco::makeCommKey(0, 0)));
    }

    public function testDefaultsStayUdp(): void
    {
        $this->device = new FakeDevice('udp');
        $zk = new ZKTeco('127.0.0.1', $this->device->port);

        $this->assertTrue($zk->connect());
        $this->assertSame('udp', $zk->getActiveProtocol());
        $this->assertTrue($zk->isConnected());
        $this->assertTrue($zk->disconnect());
        $this->assertFalse($zk->isConnected());
    }

    public function testCommKeyAuthentication(): void
    {
        $zk = $this->client('udp', 12345, 12345);

        $this->assertTrue($zk->connect());
        $this->assertContains(1102, $this->device->commands());
    }

    public function testWrongCommKeyFails(): void
    {
        $zk = $this->client('udp', 12345, 999);

        $this->assertFalse($zk->connect());
        $this->assertFalse($zk->isConnected());
    }

    public function testNoCommKeyKeepsOldConnectResultOnUnauthorizedDevice(): void
    {
        // 2.1.x returned true for an "unauthorized" reply; callers without a key must not change.
        $zk = $this->client('udp', 12345, 0);

        $this->assertTrue($zk->connect());
    }

    public function testTcpWithCommKeyAndDeviceOption(): void
    {
        $zk = $this->client('tcp', 777, 777);

        $this->assertTrue($zk->connect());
        $this->assertSame('tcp', $zk->getActiveProtocol());
        $this->assertSame('ABC123', $zk->getDeviceOption('~SerialNumber'));
        $this->assertTrue($zk->disconnect());
    }

    public function testAutoFallsBackToUdp(): void
    {
        $zk = $this->client('udp', 0, 0, 'auto');

        $this->assertTrue($zk->connect());
        $this->assertSame('udp', $zk->getActiveProtocol());
    }

    public function testRejectsUnknownProtocol(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new ZKTeco('127.0.0.1', 4370, 0, 'http');
    }

    public function testShortTimeoutIsHonoured(): void
    {
        $zk = new ZKTeco('127.0.0.1', 9, 0, 'udp', 0.3);
        $start = microtime(true);

        $this->assertFalse($zk->connectWithRetry(2, 10));
        $this->assertLessThan(5, microtime(true) - $start);
    }

    public function testPing(): void
    {
        $zk = $this->client();

        $this->assertIsInt($zk->ping());
        $this->assertFalse((new ZKTeco('127.0.0.1', 9, 0, 'udp', 0.3))->ping());
    }

    public function testRejectedWriteReturnsFalse(): void
    {
        $zk = $this->client();
        $zk->connect();

        $this->assertTrue($zk->setDeviceOption('Volume', '50'));
        $this->assertFalse($zk->setDeviceOption('Reject', '1'));
    }

    #[\PHPUnit\Framework\Attributes\TestWith(['udp'])]
    #[\PHPUnit\Framework\Attributes\TestWith(['tcp'])]
    public function testMultiPacketAttendanceRead(string $protocol): void
    {
        $zk = $this->client($protocol);
        $zk->connect();

        $records = $zk->getAttendance();

        $this->assertCount(60, $records);
        $this->assertSame('101', $records[0]['id']);
        $this->assertSame('160', $records[59]['id']);
        // The session is still usable after the bulk read.
        $this->assertSame('ABC123', $zk->getDeviceOption('~SerialNumber'));
    }

    public function testRealTimeEventIsReceivedAndAcknowledged(): void
    {
        $zk = $this->client('tcp');
        $zk->connect();
        $events = [];
        $start = microtime(true);

        $result = $zk->startEventMonitoring(function (array $event) use (&$events) {
            $events[] = $event;

            return false; // stop listening
        }, 5);

        $this->assertTrue($result);
        $this->assertLessThan(4, microtime(true) - $start);
        $this->assertCount(1, $events);
        $this->assertSame('attendance', $events[0]['type']);
        $this->assertSame('108', $events[0]['id']);
        $this->assertSame(108, $events[0]['uid']);
        $this->assertSame(1, $events[0]['state']);
        $this->assertSame(1, $events[0]['punch']);
        $this->assertSame('2026-12-01 09:30:15', $events[0]['timestamp']);
        $this->assertContains(2000, $this->device->commands());
    }
}
