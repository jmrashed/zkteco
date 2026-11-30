<?php

namespace Tests;

use Jmrashed\Zkteco\Lib\Adms\AdmsServer;
use PHPUnit\Framework\TestCase;

class AdmsServerTest extends TestCase
{
    private string $queue;
    private int $now = 1000000;

    protected function setUp(): void
    {
        $this->queue = sys_get_temp_dir() . '/zk_adms_' . uniqid() . '.json';
    }

    protected function tearDown(): void
    {
        @unlink($this->queue);
    }

    private function server(): AdmsServer
    {
        return new AdmsServer(['SN1'], $this->queue, clock: fn () => $this->now);
    }

    private function poll(AdmsServer $s): string
    {
        return $s->handle('GET', '/iclock/getrequest', ['SN' => 'SN1'], '')['body'];
    }

    public function testNeedsAllowList(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new AdmsServer([]);
    }

    public function testUnknownSerialIsRejectedBeforeAnyWork(): void
    {
        $s = $this->server();
        $s->onAttendance(fn () => $this->fail('must not be called'));
        $s->queueUnlockDoor('SN1');

        $post = $s->handle('POST', '/iclock/cdata', ['SN' => 'EVIL', 'table' => 'ATTLOG'], "1\t2026-12-01 09:00:00\t0\t1");

        $this->assertSame(403, $post['status']);
        $this->assertSame(403, $s->handle('GET', '/iclock/getrequest', [], '')['status']);
        $this->assertStringContainsString('AC_UNLOCK', $this->poll($s));
    }

    public function testHandshake(): void
    {
        $r = $this->server()->handle('GET', '/iclock/cdata', ['SN' => 'SN1', 'options' => 'all'], '');

        $this->assertSame(200, $r['status']);
        $this->assertStringContainsString('GET OPTION FROM: SN1', $r['body']);
    }

    public function testAttendancePushUsesLibraryFieldNamesAndSkipsBadLines(): void
    {
        $s = $this->server();
        $got = [];
        $s->onAttendance(function (string $sn, array $records) use (&$got) { $got = $records; });

        $r = $s->handle('POST', '/iclock/cdata', ['SN' => 'SN1', 'table' => 'ATTLOG'],
            "108\t2026-12-01 09:00:00\t1\t15\r\ngarbage\r\n109\tnot-a-date\t0\t1\n");

        $this->assertSame("OK: 1\r\n", $r['body']);
        $this->assertSame([['serial_number' => 'SN1', 'uid' => 108, 'id' => '108', 'state' => 15, 'timestamp' => '2026-12-01 09:00:00', 'type' => 1]], $got);
    }

    public function testCallbackFailureIsNotAcknowledged(): void
    {
        $s = $this->server();
        $s->onAttendance(function () { throw new \RuntimeException('database down'); });

        $this->expectException(\RuntimeException::class);
        $s->handle('POST', '/iclock/cdata', ['SN' => 'SN1', 'table' => 'ATTLOG'], "1\t2026-12-01 09:00:00\t0\t1");
    }

    public function testOperationLogDropsPasswords(): void
    {
        $s = $this->server();
        $got = [];
        $s->onOperationLog(function (string $sn, array $ops) use (&$got) { $got = $ops; });

        $s->handle('POST', '/iclock/cdata', ['SN' => 'SN1', 'table' => 'OPERLOG'], "USER PIN=101\tName=Ali\tPri=0\tPasswd=4321\tCard=55");

        $this->assertSame('101', $got[0]['id']);
        $this->assertStringNotContainsString('4321', json_encode($got));
    }

    public function testOversizedBodyIsRejected(): void
    {
        $r = $this->server()->handle('POST', '/iclock/cdata', ['SN' => 'SN1'], str_repeat('a', 2 * 1024 * 1024));

        $this->assertSame(413, $r['status']);
    }

    public function testFieldInjectionIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->server()->queueUpdateUser('SN1', '1', "Bob\tPri=14");
    }

    public function testDataCommandIsResentUntilConfirmed(): void
    {
        $s = $this->server();
        $id = $s->queueDeleteUser('SN1', '101');

        $this->assertStringContainsString("C:$id:DATA DELETE USERINFO PIN=101", $this->poll($s));
        $this->assertSame("OK\r\n", $this->poll($s));
        $this->now += 301;
        $this->assertStringContainsString("C:$id:", $this->poll($s));

        $s->handle('POST', '/iclock/devicecmd', ['SN' => 'SN1'], "ID=$id&Return=0&CMD=DATA");
        $this->now += 301;
        $this->assertSame("OK\r\n", $this->poll($s));
    }

    public function testUnlockAndRebootAreSentOnlyOnce(): void
    {
        $s = $this->server();
        $s->queueUnlockDoor('SN1');
        $s->queueReboot('SN1');

        $this->assertStringContainsString('AC_UNLOCK', $this->poll($s));
        $this->now += 3600;
        $this->assertSame("OK\r\n", $this->poll($s));
    }

    public function testStaleUnlockIsDroppedInsteadOfOpeningTheDoorLater(): void
    {
        $s = $this->server();
        $s->queueUnlockDoor('SN1');
        $this->now += 301; // device was offline

        $this->assertSame("OK\r\n", $this->poll($s));
    }

    public function testQueueRejectsUnlistedSerial(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->server()->queueReboot('OTHER');
    }
}
