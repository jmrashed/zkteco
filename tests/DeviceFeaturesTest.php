<?php

namespace Tests;

use Jmrashed\Zkteco\Lib\Helper\Device;
use Jmrashed\Zkteco\Lib\Helper\User;
use Jmrashed\Zkteco\Lib\Helper\Util;
use Jmrashed\Zkteco\Lib\ZKTeco;
use PHPUnit\Framework\TestCase;

class DeviceFeaturesTest extends TestCase
{
    private array $sent = [];

    private function zk(mixed $reply = '', array $alsoMock = []): ZKTeco
    {
        $zk = $this->getMockBuilder(ZKTeco::class)
            ->disableOriginalConstructor()
            ->onlyMethods(array_merge(['_command'], $alsoMock))
            ->getMock();
        $zk->method('_command')->willReturnCallback(function ($command, $string) use ($reply) {
            $this->sent[] = [$command, $string];

            return $reply;
        });

        return $zk;
    }

    public function testEnrollmentAndRefreshCommands(): void
    {
        $zk = $this->zk();

        $this->assertTrue($zk->startEnroll('108', 2));
        $this->assertTrue($zk->startVerify(5));
        $this->assertTrue($zk->cancelCapture());
        $this->assertTrue($zk->refreshData());

        $this->assertSame([62, ''], $this->sent[0]); // enroll cancels any active capture first
        $this->assertSame([61, str_pad('108', 24, "\0") . "\x02\x01"], $this->sent[1]);
        $this->assertSame([60, pack('v', 5)], $this->sent[2]);
        $this->assertSame(1013, $this->sent[4][0]);
    }

    public function testStartEnrollRejectsBadFinger(): void
    {
        $this->assertFalse($this->zk()->startEnroll('108', 10));
        $this->assertSame([], $this->sent);
    }

    public function testUnlockDoorForSendsDeciseconds(): void
    {
        $this->assertTrue($this->zk()->unlockDoorFor(5));
        $this->assertSame([Util::CMD_UNLOCK, pack('V', 50)], $this->sent[0]);
    }

    public function testUnlockDoorForRejectsNonPositive(): void
    {
        $this->assertFalse($this->zk()->unlockDoorFor(0));
        $this->assertSame([], $this->sent);
    }

    public function testTestVoiceKeepsDefaultBytesAndAcceptsIndex(): void
    {
        $zk = $this->zk();
        $zk->testVoice();
        $zk->testVoice(2);

        $this->assertSame("\0\0", $this->sent[0][1]);
        $this->assertSame(pack('v', 2), $this->sent[1][1]);
    }

    public function testDeviceOptionRejectsInjection(): void
    {
        $zk = $this->zk();

        $this->assertFalse($zk->getDeviceOption("a\0b"));
        $this->assertFalse($zk->setDeviceOption('a=b', '1'));
        $this->assertFalse($zk->setDeviceOption('Volume', "1\0X=2"));
        $this->assertSame([], $this->sent);
    }

    public function testSetUserAcceptsLongUserIdWithSameRecordLayout(): void
    {
        $zk = $this->zk();

        $this->assertNotFalse(User::set($zk, 1, '108', 'A', '', 0, 0));
        $this->assertNotFalse(User::set($zk, 1, str_repeat('9', 24), 'A', '', 0, 0));
        $this->assertSame(72, strlen($this->sent[0][1]));
        $this->assertSame(72, strlen($this->sent[1][1]));
        $this->assertSame(str_repeat('9', 24), substr($this->sent[1][1], 48));
        $this->assertFalse(User::set($zk, 1, str_repeat('9', 25), 'A', '', 0, 0));
    }

    public function testPushUsersCountsFailuresAndReenablesDevice(): void
    {
        $zk = $this->zk('', ['disableDevice', 'enableDevice']);
        $zk->expects($this->once())->method('disableDevice');
        $zk->expects($this->once())->method('enableDevice');

        $result = $zk->pushUsers([
            ['uid' => 1, 'userid' => '1001', 'name' => 'A'],
            ['uid' => 0, 'name' => 'no uid'],
            ['uid' => 3, 'name' => str_repeat('x', 30)],
        ]);

        $this->assertSame(['total' => 3, 'succeeded' => 1, 'failed' => 2, 'failed_uids' => [0, 3]], $result);
    }

    public function testNewLabels(): void
    {
        $this->assertSame('Break-out', Util::getAttType(2));
        $this->assertSame('Break-in', Util::getAttType(3));
        $this->assertSame('Face', Util::getAttState(15));
        $this->assertSame('Palm', Util::getAttState(25));
        $this->assertSame('Enroller', Util::getUserRole(2));
        $this->assertSame('Manager', Util::getUserRole(12));
    }

    public function testAttendanceSince(): void
    {
        $zk = $this->zk('', ['getAttendance']);
        $zk->method('getAttendance')->willReturn([
            ['id' => '1', 'timestamp' => '2026-12-01 09:00:00'],
            ['id' => '2', 'timestamp' => '2026-12-01 09:00:01'],
        ]);

        $this->assertSame(['2'], array_column($zk->getAttendanceSince('2026-12-01 09:00:00'), 'id'));

        $this->expectException(\InvalidArgumentException::class);
        $zk->getAttendanceSince('not a date');
    }

    public function testParsesCompactRealTimePayloads(): void
    {
        $time = pack('C6', 26, 12, 1, 9, 30, 15);
        $header = pack('vvvv', 500, 0, 1, 0);

        foreach ([
            pack('vCC', 108, 1, 0) . $time,
            pack('VCC', 108, 1, 0) . $time,
            pack('vCC', 108, 1, 0) . $time . "\0\0\0\0",
        ] as $payload) {
            $events = Device::parseRealTimePacket($header . $payload);
            $this->assertSame('108', $events[0]['id'], 'length ' . strlen($payload));
            $this->assertSame('2026-12-01 09:30:15', $events[0]['timestamp']);
        }
    }

    public function testParsesOtherEventsAndIgnoresNonEventPackets(): void
    {
        $this->assertSame('alarm', Device::parseRealTimePacket(pack('vvvv', 500, 0, 512, 0))[0]['type']);
        $this->assertSame('door_open', Device::parseRealTimePacket(pack('vvvv', 500, 0, 32, 0))[0]['type']);
        $this->assertSame([], Device::parseRealTimePacket(pack('vvvv', 2000, 0, 1, 0)));
        $this->assertSame([], Device::parseRealTimePacket('abc'));
    }
}
