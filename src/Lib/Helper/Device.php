<?php

namespace Jmrashed\Zkteco\Lib\Helper;

use Jmrashed\Zkteco\Lib\ZKTeco;

class Device
{
    /**
     * Get the name of the device.
     *
     * @param ZKTeco $self The instance of the ZKTeco class.
     * @return bool|mixed Returns the device name if successful, false otherwise.
     */
    static public function name(ZKTeco $self)
    {
        $self->_section = __METHOD__;

        $command = Util::CMD_DEVICE;
        $command_string = '~DeviceName';

        return $self->_command($command, $command_string);
    }

    /**
     * Enable the device.
     *
     * @param ZKTeco $self The instance of the ZKTeco class.
     * @return bool|mixed Returns true if the device is enabled successfully, false otherwise.
     */
    static public function enable(ZKTeco $self)
    {
        $self->_section = __METHOD__;

        $command = Util::CMD_ENABLE_DEVICE;
        $command_string = '';

        return $self->_command($command, $command_string);
    }

    /**
     * Disable the device.
     *
     * @param ZKTeco $self The instance of the ZKTeco class.
     * @return bool|mixed Returns true if the device is disabled successfully, false otherwise.
     */
    static public function disable(ZKTeco $self)
    {
        $self->_section = __METHOD__;

        $command = Util::CMD_DISABLE_DEVICE;
        $command_string = chr(0) . chr(0);

        return $self->_command($command, $command_string);
    }

    /**
     * Power off the device.
     *
     * @param ZKTeco $self The instance of the ZKTeco class.
     * @return bool|mixed Returns true if the device is powered off successfully, false otherwise.
     */
    public static function powerOff(ZKTeco $self)
    {
        $self->_section = __METHOD__;

        $command = Util::CMD_POWEROFF;
        $command_string = chr(0) . chr(0);
        return $self->_command($command, $command_string);
    }

    /**
     * Restart the device.
     *
     * @param ZKTeco $self The instance of the ZKTeco class.
     * @return bool|mixed Returns true if the device is restarted successfully, false otherwise.
     */
    public static function restart(ZKTeco $self)
    {
        $self->_section = __METHOD__;

        $command = Util::CMD_RESTART;
        $command_string = chr(0) . chr(0);
        return $self->_command($command, $command_string);
    }

    /**
     * Sleep the device.
     *
     * @param ZKTeco $self The instance of the ZKTeco class.
     * @return bool|mixed Returns true if the device is put to sleep successfully, false otherwise.
     */
    public static function sleep(ZKTeco $self)
    {
        $self->_section = __METHOD__;

        $command = Util::CMD_SLEEP;
        $command_string = chr(0) . chr(0);
        return $self->_command($command, $command_string);
    }

    /**
     * Resume the device from sleep.
     *
     * @param ZKTeco $self The instance of the ZKTeco class.
     * @return bool|mixed Returns true if the device is resumed successfully, false otherwise.
     */
    public static function resume(ZKTeco $self)
    {
        $self->_section = __METHOD__;

        $command = Util::CMD_RESUME;
        $command_string = chr(0) . chr(0);
        return $self->_command($command, $command_string);
    }

    /**
     * Test the device's voice.
     *
     * @param ZKTeco $self The instance of the ZKTeco class.
     * @return bool|mixed Returns true if the device's voice test is successful, false otherwise.
     */
    public static function testVoice(ZKTeco $self, int $index = 0)
    {
        $self->_section = __METHOD__;

        $command = Util::CMD_TESTVOICE;
        $command_string = pack('v', $index);
        return $self->_command($command, $command_string);
    }

    /**
     * @return string|false Value of a device option.
     */
    public static function getOption(ZKTeco $self, string $key): string|false
    {
        $self->_section = __METHOD__;

        if (!preg_match('/^~?[A-Za-z0-9_.]+$/D', $key)) {
            return false;
        }
        $result = $self->_command(Util::CMD_DEVICE, $key . "\0");
        if (!$self->_acknowledged($result)) {
            return false;
        }
        $parts = explode('=', explode("\0", (string) $result, 2)[0], 2);

        return isset($parts[1]) ? trim($parts[1]) : false;
    }

    public static function setOption(ZKTeco $self, string $key, string $value): bool
    {
        $self->_section = __METHOD__;

        if (!preg_match('/^~?[A-Za-z0-9_.]+$/D', $key) || strpbrk($value, "\0\r\n") !== false) {
            return false;
        }

        return $self->_acknowledged($self->_command(Util::CMD_OPTIONS_WRQ, "{$key}={$value}\0"));
    }

    public static function startEnroll(ZKTeco $self, string $userid, int $fingerId = 0, int $flag = 1): bool
    {
        $self->_section = __METHOD__;

        if ($userid === '' || strlen($userid) > 24 || str_contains($userid, "\0") || $fingerId < 0 || $fingerId > 9) {
            return false;
        }
        $self->cancelCapture();

        return $self->_acknowledged($self->_command(
            Util::CMD_STARTENROLL,
            str_pad($userid, 24, "\0") . pack('CC', $fingerId, $flag)
        ));
    }

    public static function unlockFor(ZKTeco $self, int $seconds): bool
    {
        $self->_section = __METHOD__;

        if ($seconds < 1 || $seconds > 3600) {
            return false;
        }

        // The device counts in tenths of a second.
        return $self->_acknowledged($self->_command(Util::CMD_UNLOCK, pack('V', $seconds * 10)));
    }

    /**
     * Clear the device's LCD screen.
     *
     * @param ZKTeco $self The instance of the ZKTeco class.
     * @return bool|mixed Returns true if the LCD screen is cleared successfully, false otherwise.
     */
    public static function clearLCD(ZKTeco $self)
    {
        $self->_section = __METHOD__;

        $command = Util::CMD_CLEAR_LCD;
        return $self->_command($command, '');
    }

    /**
     * Write text into the device's LCD screen.
     *
     * @param ZKTeco $self The instance of the ZKTeco class.
     * @param int $rank Line number of text.
     * @param string $text Text which will be displayed on the LCD screen.
     * @return bool|mixed Returns true if the text is written to the LCD successfully, false otherwise.
     */
    public static function writeLCD(ZKTeco $self, $rank, $text)
    {
        $self->_section = __METHOD__;

        $command = Util::CMD_WRITE_LCD;
        $byte1 = chr((int)($rank % 256));
        $byte2 = chr((int)($rank >> 8));
        $byte3 = chr(0);
        $command_string = $byte1.$byte2.$byte3.' '.$text;
        return $self->_command($command, $command_string);
    }

    /**
     * Display custom message on LCD screen with formatting options.
     *
     * @param ZKTeco $self ZKTeco instance.
     * @param string $message Message to display.
     * @param int $line Line number (1-4).
     * @param int $duration Display duration in seconds (0 = permanent).
     * @return bool Success status.
     */
    public static function displayCustomMessage(ZKTeco $self, $message, $line = 1, $duration = 0)
    {
        $self->_section = __METHOD__;
        
        if ($line < 1 || $line > 4 || strlen($message) > 32) {
            return false;
        }
        
        $success = self::writeLCD($self, $line, $message);
        
        if ($success && $duration > 0) {
            // Schedule message clearing after duration
            self::_scheduleMessageClear($self, $line, $duration);
        }
        
        return $success;
    }

    /**
     * Open door remotely.
     *
     * @param ZKTeco $self ZKTeco instance.
     * @param int $doorId Door ID (default 1).
     * @return bool Success status.
     */
    public static function openDoor(ZKTeco $self, $doorId = 1)
    {
        $self->_section = __METHOD__;
        
        $command = Util::CMD_DOOR_CONTROL;
        $command_string = chr($doorId) . chr(Util::DOOR_ACTION_OPEN) . chr(0) . chr(0);
        
        return $self->_command($command, $command_string);
    }

    /**
     * Close door remotely.
     *
     * @param ZKTeco $self ZKTeco instance.
     * @param int $doorId Door ID (default 1).
     * @return bool Success status.
     */
    public static function closeDoor(ZKTeco $self, $doorId = 1)
    {
        $self->_section = __METHOD__;
        
        $command = Util::CMD_DOOR_CONTROL;
        $command_string = chr($doorId) . chr(Util::DOOR_ACTION_CLOSE) . chr(0) . chr(0);
        
        return $self->_command($command, $command_string);
    }

    /**
     * Lock door remotely.
     *
     * @param ZKTeco $self ZKTeco instance.
     * @param int $doorId Door ID (default 1).
     * @return bool Success status.
     */
    public static function lockDoor(ZKTeco $self, $doorId = 1)
    {
        $self->_section = __METHOD__;
        
        $command = Util::CMD_DOOR_CONTROL;
        $command_string = chr($doorId) . chr(Util::DOOR_ACTION_LOCK) . chr(0) . chr(0);
        
        return $self->_command($command, $command_string);
    }

    /**
     * Unlock door remotely.
     *
     * @param ZKTeco $self ZKTeco instance.
     * @param int $doorId Door ID (default 1).
     * @return bool Success status.
     */
    public static function unlockDoor(ZKTeco $self, $doorId = 1)
    {
        $self->_section = __METHOD__;
        
        $command = Util::CMD_DOOR_CONTROL;
        $command_string = chr($doorId) . chr(Util::DOOR_ACTION_UNLOCK) . chr(0) . chr(0);
        
        return $self->_command($command, $command_string);
    }

    /**
     * Get door status.
     *
     * @param ZKTeco $self ZKTeco instance.
     * @param int $doorId Door ID (default 1).
     * @return array Door status information.
     */
    public static function getDoorStatus(ZKTeco $self, $doorId = 1)
    {
        $self->_section = __METHOD__;
        
        $command = Util::CMD_DOOR_STATUS;
        $command_string = chr($doorId) . chr(0) . chr(0) . chr(0);
        
        $result = $self->_command($command, $command_string);
        
        if ($result === false) {
            return ['error' => 'Failed to get door status'];
        }
        
        return self::_parseDoorStatus($result);
    }

    /**
     * Synchronize device time with server timezone.
     *
     * @param ZKTeco $self ZKTeco instance.
     * @param string $timezone Timezone identifier (e.g., 'America/New_York').
     * @return bool Success status.
     */
    public static function syncTimeZone(ZKTeco $self, $timezone = null)
    {
        $self->_section = __METHOD__;
        
        if ($timezone === null) {
            $timezone = date_default_timezone_get();
        }
        
        try {
            $dateTime = new \DateTime('now', new \DateTimeZone($timezone));
            $timeString = $dateTime->format('Y-m-d H:i:s');
            
            return Time::set($self, $timeString);
        } catch (\Exception $e) {
            return false;
        }
    }

    /**
     * Get real-time events from device.
     *
     * @param ZKTeco $self ZKTeco instance.
     * @param int $timeout Timeout in seconds.
     * @return array Real-time events.
     */
    public static function getRealTimeEvents(ZKTeco $self, $timeout = 30)
    {
        $self->_section = __METHOD__;

        if (!self::_registerEvents($self, Util::EF_DEFAULT)) {
            return [];
        }

        $events = [];
        $deadline = microtime(true) + $timeout;
        while (($remaining = $deadline - microtime(true)) > 0) {
            $batch = self::_pollEvents($self, $remaining);
            if ($batch === null) {
                break;
            }
            array_push($events, ...$batch);
        }

        return $events;
    }

    /**
     * Start real-time event monitoring.
     *
     * Listening ends at the timeout, when the callback returns false, or when
     * stopEventMonitoring() is called from the callback.
     *
     * @param ZKTeco $self ZKTeco instance.
     * @param callable $callback Callback function to handle events.
     * @param int $timeout Monitoring timeout in seconds (0 = no limit).
     * @param int $eventMask Util::EF_* flags.
     * @return bool False if registration or the connection failed.
     */
    public static function startEventMonitoring(ZKTeco $self, callable $callback, $timeout = 0, int $eventMask = Util::EF_DEFAULT)
    {
        $self->_section = __METHOD__;

        if (!self::_registerEvents($self, $eventMask)) {
            return false;
        }

        $webhookNames = ['attendance' => 'attendance.punch', 'alarm' => 'device.alarm', 'door_open' => 'door.opened'];
        $deadline = $timeout > 0 ? microtime(true) + $timeout : null;
        $self->_monitoring = true;

        while ($self->_monitoring) {
            // Short slices so that the overall timeout is respected.
            $slice = $deadline === null ? 1.0 : min(1.0, $deadline - microtime(true));
            if ($slice <= 0) {
                break;
            }

            $events = self::_pollEvents($self, $slice);
            if ($events === null) {
                $self->_monitoring = false;

                return false;
            }

            foreach ($events as $event) {
                $continue = call_user_func($callback, $event);
                if (isset($webhookNames[$event['type']])) {
                    $self->_emit($webhookNames[$event['type']], array_diff_key($event, ['raw_data' => true]));
                }
                if ($continue === false && $self->_monitoring) {
                    // Unregister, so later commands do not read event packets as their reply.
                    self::stopEventMonitoring($self);
                }
            }
        }

        if ($deadline !== null && microtime(true) >= $deadline && $self->_monitoring) {
            self::stopEventMonitoring($self);
        }

        return true;
    }

    private static function _registerEvents(ZKTeco $self, int $eventMask): bool
    {
        return $self->_command(Util::CMD_REG_EVENT, pack('V', $eventMask)) !== false;
    }

    /**
     * Parse a real-time packet. One packet can hold several punches.
     *
     * Each event has: type, uid, id (badge ID), timestamp, state (verification
     * method), punch (check-in/out) and raw_data (hex).
     *
     * @param string $packet Packet including the 8-byte header.
     * @return array[] Empty if this is not a real-time packet.
     */
    public static function parseRealTimePacket(string $packet): array
    {
        if (strlen($packet) < 8) {
            return [];
        }
        // For real-time packets the session field carries the event flag.
        $header = unpack('vcommand/vchecksum/vevent/vreply', $packet);
        if ($header['command'] !== Util::CMD_REG_EVENT) {
            return [];
        }

        $raw = bin2hex($packet);
        if ($header['event'] !== Util::EF_ATTLOG) {
            return [[
                'type' => self::_getEventTypeName($header['event']),
                'uid' => 0,
                'id' => '',
                'timestamp' => date('Y-m-d H:i:s'),
                'state' => 0,
                'punch' => 0,
                'raw_data' => $raw,
            ]];
        }

        // Payload layouts by length (as handled by the pyzk library):
        // total length => [ID format, ID size, record size]
        $layouts = [10 => ['v', 2, 10], 12 => ['V', 4, 12], 14 => ['v', 2, 14], 32 => ['Z24', 24, 32], 36 => ['Z24', 24, 36]];
        $payload = substr($packet, 8);
        $events = [];

        while (strlen($payload) >= 10) {
            $length = strlen($payload);
            $layout = $layouts[$length] ?? ($length >= 52 ? ['Z24', 24, 52] : null);
            if ($layout === null) {
                break;
            }
            [$format, $idSize, $recordSize] = $layout;

            $id = (string) unpack($format, substr($payload, 0, $idSize))[1];
            $f = unpack('Cstate/Cpunch/Cyear/Cmonth/Cday/Chour/Cminute/Csecond', substr($payload, $idSize, 8));

            $events[] = [
                'type' => 'attendance',
                'uid' => ctype_digit($id) ? (int) $id : 0,
                'id' => $id,
                'timestamp' => sprintf('%04d-%02d-%02d %02d:%02d:%02d', 2000 + $f['year'], $f['month'], $f['day'], $f['hour'], $f['minute'], $f['second']),
                'state' => $f['state'],
                'punch' => $f['punch'],
                'raw_data' => $raw,
            ];
            $payload = (string) substr($payload, $recordSize);
        }

        return $events;
    }

    /**
     * Stop real-time event monitoring.
     *
     * @param ZKTeco $self ZKTeco instance.
     * @return bool Success status.
     */
    public static function stopEventMonitoring(ZKTeco $self)
    {
        $self->_section = __METHOD__;
        
        $self->_monitoring = false;
        $command = Util::CMD_REG_EVENT;
        $command_string = chr(0) . chr(0) . chr(0) . chr(0); // Disable real-time events
        
        return $self->_command($command, $command_string);
    }

    /**
     * Schedule message clearing after duration.
     *
     * @param ZKTeco $self ZKTeco instance.
     * @param int $line Line number.
     * @param int $duration Duration in seconds.
     */
    private static function _scheduleMessageClear(ZKTeco $self, $line, $duration)
    {
        // This would typically be handled by a background process or queue
        // For now, we'll use a simple approach
        register_shutdown_function(function() use ($self, $line, $duration) {
            sleep($duration);
            self::writeLCD($self, $line, '');
        });
    }

    /**
     * Parse door status response.
     *
     * @param string $data Raw door status data.
     * @return array Parsed door status.
     */
    private static function _parseDoorStatus($data)
    {
        if (strlen($data) < 4) {
            return ['error' => 'Invalid door status data'];
        }
        
        $status = ord($data[0]);
        $lockStatus = ord($data[1]);
        $sensorStatus = ord($data[2]);
        
        return [
            'door_open' => ($status & 1) === 1,
            'door_locked' => ($lockStatus & 1) === 1,
            'sensor_active' => ($sensorStatus & 1) === 1,
            'alarm_active' => ($status & 2) === 2,
            'timestamp' => date('Y-m-d H:i:s')
        ];
    }

    /**
     * Wait up to $timeout seconds and return the events in the next packet.
     * Uses socket_select(), which also works on Windows.
     *
     * @return array[]|null Null when the socket failed.
     */
    private static function _pollEvents(ZKTeco $self, float $timeout): ?array
    {
        $read = [$self->_zkclient];
        $write = $except = null;
        $ready = @socket_select($read, $write, $except, (int) $timeout, (int) (($timeout - (int) $timeout) * 1000000));

        if ($ready === false) {
            return null;
        }
        if ($ready === 0) {
            return [];
        }

        $packet = null;
        if ($self->_receive($packet, 1032) === false) {
            return null;
        }

        $events = self::parseRealTimePacket($packet);
        if ($events) {
            // The device expects every event to be acknowledged.
            $self->_send(Util::createHeader(Util::CMD_ACK_OK, 0, $self->_session_id, Util::USHRT_MAX - 1, ''));
        }

        return $events;
    }

    /**
     * Get event type name.
     *
     * @param int $eventType Real-time event flag.
     * @return string Event type name.
     */
    private static function _getEventTypeName($eventType)
    {
        $eventTypes = [
            Util::EF_ATTLOG => 'attendance',
            Util::EF_ENROLLUSER => 'user_enroll',
            Util::EF_UNLOCK => 'door_open',
            Util::EF_ALARM => 'alarm',
        ];

        return $eventTypes[$eventType] ?? 'unknown';
    }
}
