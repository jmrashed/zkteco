<?php declare(strict_types=1);

namespace Jmrashed\Zkteco\Lib;

use ErrorException;
use Exception;
use Jmrashed\Zkteco\Lib\Helper\Attendance;
use Jmrashed\Zkteco\Lib\Helper\Connect;
use Jmrashed\Zkteco\Lib\Helper\Device;
use Jmrashed\Zkteco\Lib\Helper\EventMonitor;
use Jmrashed\Zkteco\Lib\Helper\Face;
use Jmrashed\Zkteco\Lib\Helper\Group;
use Jmrashed\Zkteco\Lib\Helper\Fingerprint;
use Jmrashed\Zkteco\Lib\Helper\Os;
use Jmrashed\Zkteco\Lib\Helper\Pin;
use Jmrashed\Zkteco\Lib\Helper\Platform;
use Jmrashed\Zkteco\Lib\Helper\SerialNumber;
use Jmrashed\Zkteco\Lib\Helper\Ssr;
use Jmrashed\Zkteco\Lib\Helper\Time;
use Jmrashed\Zkteco\Lib\Helper\User;
use Jmrashed\Zkteco\Lib\Helper\Util;
use Jmrashed\Zkteco\Lib\Helper\Version;
use Jmrashed\Zkteco\Lib\Helper\WorkCode;
use Jmrashed\Zkteco\Lib\Sync\AttendanceSync;
use Jmrashed\Zkteco\Lib\Webhook\WebhookDispatcher;

class ZKTeco
{
    public string $_ip;
    public int $_port;
    public mixed $_zkclient;

    public string $_data_recv = '';
    public int $_session_id = 0;
    public string $_section = '';
    private ?EventMonitor $_eventMonitor = null;

    /** Transport requested by the caller: udp, tcp or auto. */
    private string $_protocol = 'udp';
    /** Transport of the current socket. */
    private string $_transport = 'udp';
    private bool $_connected = false;
    private float $_timeout = 60.5;
    public int $_comm_key = 0;
    /** True while startEventMonitoring() is listening. */
    public bool $_monitoring = false;
    private ?WebhookDispatcher $_webhooks = null;

    /**
     * @param string $ip Device IP address.
     * @param int $port Port number.
     * @param int $commKey Device Comm Key (communication password). 0 means none.
     * @param string $protocol 'udp' (default), 'tcp', or 'auto' (TCP, then UDP).
     * @param float $timeout Socket timeout in seconds.
     */
    public function __construct(string $ip, int $port = 4370, int $commKey = 0, string $protocol = 'udp', float $timeout = 60.5)
    {
        if (!in_array($protocol, ['udp', 'tcp', 'auto'], true)) {
            throw new \InvalidArgumentException("Unsupported protocol '{$protocol}'. Use 'udp', 'tcp' or 'auto'.");
        }

        $this->_ip = $ip;
        $this->_port = $port;
        $this->_comm_key = $commKey;
        $this->_protocol = $protocol;

        // The UDP socket is created up front, as in earlier versions. TCP sockets are created on connect().
        $this->_zkclient = socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);

        if ($this->_zkclient === false) {
            throw new \RuntimeException('Socket creation failed: ' . socket_strerror(socket_last_error()));
        }

        $this->setTimeout($timeout);
    }

    /**
     * Set the socket send and receive timeout.
     *
     * @param float $seconds Must be greater than 0.
     */
    public function setTimeout(float $seconds): void
    {
        if ($seconds <= 0) {
            throw new \InvalidArgumentException('Timeout must be greater than 0.');
        }
        $this->_timeout = $seconds;

        if ($this->_zkclient) {
            $timeout = ['sec' => (int) $seconds, 'usec' => (int) (($seconds - (int) $seconds) * 1000000)];
            if (
                socket_set_option($this->_zkclient, SOL_SOCKET, SO_RCVTIMEO, $timeout) === false ||
                socket_set_option($this->_zkclient, SOL_SOCKET, SO_SNDTIMEO, $timeout) === false
            ) {
                throw new \RuntimeException('Setting socket timeout failed: ' . socket_strerror(socket_last_error($this->_zkclient)));
            }
        }
    }

    /** Make sure the socket matches the transport. TCP always gets a fresh one. */
    private function _openSocket(string $transport): bool
    {
        if ($transport === 'udp' && $this->_transport === 'udp' && $this->_zkclient) {
            return true;
        }

        $this->_closeSocket();
        $this->_transport = $transport;
        $socket = $transport === 'tcp'
            ? socket_create(AF_INET, SOCK_STREAM, SOL_TCP)
            : socket_create(AF_INET, SOCK_DGRAM, SOL_UDP);

        if ($socket === false) {
            return false;
        }
        $this->_zkclient = $socket;
        $this->setTimeout($this->_timeout);

        if ($transport === 'udp') {
            return true;
        }

        // Non-blocking connect so that an unreachable host respects the timeout.
        socket_set_nonblock($socket);
        if (!@socket_connect($socket, $this->_ip, $this->_port)) {
            $read = null;
            $write = [$socket];
            $except = [$socket];
            $wait = min($this->_timeout, 5.0);
            $ready = @socket_select($read, $write, $except, (int) $wait, (int) (($wait - (int) $wait) * 1000000));
            if (!$ready || $except || socket_get_option($socket, SOL_SOCKET, SO_ERROR) !== 0) {
                $this->_closeSocket();
                return false;
            }
        }
        socket_set_block($socket);

        return true;
    }

    private function _closeSocket(): void
    {
        if ($this->_zkclient) {
            socket_close($this->_zkclient);
            $this->_zkclient = null;
        }
    }

    /**
     * Send one protocol packet over the current transport. Internal use.
     */
    public function _send(string $packet): bool
    {
        if (!$this->_zkclient) {
            return false;
        }

        if ($this->_transport === 'udp') {
            return @socket_sendto($this->_zkclient, $packet, strlen($packet), 0, $this->_ip, $this->_port) !== false;
        }

        $frame = Util::TCP_MAGIC . pack('V', strlen($packet)) . $packet;
        while ($frame !== '') {
            $sent = @socket_write($this->_zkclient, $frame);
            if ($sent === false || $sent === 0) {
                return false;
            }
            $frame = (string) substr($frame, $sent);
        }

        return true;
    }

    /**
     * Receive one protocol packet. $data is left unchanged on failure. Internal use.
     *
     * @param string|null $data Receives the packet (without TCP framing).
     * @param int $length Largest UDP datagram to read. Ignored for TCP.
     * @return int|false Number of bytes received.
     */
    public function _receive(?string &$data, int $length = 1024): int|false
    {
        if (!$this->_zkclient) {
            return false;
        }

        if ($this->_transport === 'udp') {
            // Copies, so the sender address cannot overwrite the configured device address.
            $ip = $this->_ip;
            $port = $this->_port;
            $buffer = '';
            $bytes = @socket_recvfrom($this->_zkclient, $buffer, $length, 0, $ip, $port);
            if ($bytes !== false) {
                $data = $buffer;
            }

            return $bytes;
        }

        $header = $this->_readExact(8);
        if ($header === false || substr($header, 0, 4) !== Util::TCP_MAGIC) {
            return false;
        }
        $size = unpack('V', substr($header, 4))[1];
        if ($size < 8 || $size > 16 * 1024 * 1024) {
            return false;
        }
        $packet = $this->_readExact($size);
        if ($packet === false) {
            return false;
        }
        $data = $packet;

        return $size;
    }

    /** Returns exactly $length bytes, or false. Partial data is never returned. */
    private function _readExact(int $length): string|false
    {
        $buffer = '';
        while (strlen($buffer) < $length) {
            $chunk = '';
            if (!@socket_recv($this->_zkclient, $chunk, $length - strlen($buffer), 0)) {
                return false;
            }
            $buffer .= $chunk;
        }

        return $buffer;
    }

    /**
     * True when the device answered and did not reject the command. Internal use.
     */
    public function _acknowledged(mixed $result): bool
    {
        if ($result === false || $result === null) {
            return false;
        }

        return strlen($this->_data_recv) < 8 || unpack('v', $this->_data_recv)[1] !== Util::CMD_ACK_ERROR;
    }

    /**
     * Create and send command to device
     *
     * @param string $command
     * @param string $command_string
     * @param string $type
     * @return bool|mixed
     */
    public function _command($command, $command_string, $type = Util::COMMAND_TYPE_GENERAL)
    {
        $chksum = 0;
        $session_id = $this->_session_id;

        // _data_recv can be shorter than 8 bytes (or empty) if a previous
        // command/connect attempt failed or never received a reply; unpack()
        // would otherwise emit "not enough input" warnings.
        $reply_id = 0;
        if (strlen($this->_data_recv) >= 8) {
            $u = unpack('H2h1/H2h2/H2h3/H2h4/H2h5/H2h6/H2h7/H2h8', substr($this->_data_recv, 0, 8));
            $reply_id = hexdec($u['h8'] . $u['h7']);
        }

        $buf = Util::createHeader($command, $chksum, $session_id, $reply_id, $command_string);

        if (!$this->_send($buf)) {
            return false;
        }

        try {
            $received = null;
            $bytes = $this->_receive($received, 1024);

            if ($bytes === false || $bytes === 0) {
                return false;
            }
            $this->_data_recv = $received;

            if (strlen($this->_data_recv) < 8) {
                return false;
            }

            $u = unpack('H2h1/H2h2/H2h3/H2h4/H2h5/H2h6', substr($this->_data_recv, 0, 8));

            $ret = false;
            $session = hexdec($u['h6'] . $u['h5']);

            if ($type === Util::COMMAND_TYPE_GENERAL && $session_id === $session) {
                $ret = substr($this->_data_recv, 8);
            } elseif ($type === Util::COMMAND_TYPE_DATA && $session > 0) {
                $ret = $session;
            }

            return $ret;
        } catch (ErrorException|Exception $e) {
            return false;
        }
    }

    /**
     * Connects to the device, and authenticates when a Comm Key is set.
     *
     * @return bool True if successfully connected, otherwise false.
     */
    public function connect()
    {
        $this->_connected = false;
        $transports = $this->_protocol === 'auto' ? ['tcp', 'udp'] : [$this->_protocol];

        foreach ($transports as $transport) {
            if ($this->_openSocket($transport) && Connect::connect($this)) {
                $this->_connected = true;
                $this->_emit('device.connected', ['protocol' => $transport]);

                return true;
            }
        }

        return false;
    }

    /**
     * Connect with several attempts. The delay grows after each failed attempt.
     */
    public function connectWithRetry(int $attempts = 3, int $delayMs = 500): bool
    {
        $attempts = max(1, $attempts);
        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            if ($this->connect()) {
                return true;
            }
            if ($attempt < $attempts) {
                usleep(max(0, $delayMs) * 1000 * $attempt);
            }
        }

        return false;
    }

    /**
     * Disconnects from the device.
     *
     * @return bool True if successfully disconnected, otherwise false.
     */
    public function disconnect()
    {
        $result = Connect::disconnect($this);

        if ($this->_connected) {
            $this->_connected = false;
            $this->_emit('device.disconnected', []);
        }
        if ($this->_transport === 'tcp') {
            $this->_closeSocket();
        }

        return $result;
    }

    /** True after a successful connect() and before disconnect(). It does not probe the device. */
    public function isConnected(): bool
    {
        return $this->_connected;
    }

    /** 'udp' or 'tcp' while connected, otherwise null. */
    public function getActiveProtocol(): ?string
    {
        return $this->_connected ? $this->_transport : null;
    }

    /**
     * Time a separate connect handshake with the device.
     *
     * @return int|false Milliseconds, or false if the device did not answer.
     */
    public function ping(float $timeout = 1.0): int|false
    {
        $probe = new self($this->_ip, $this->_port, $this->_comm_key, $this->_protocol, $timeout);
        $start = microtime(true);

        if (!$probe->connect()) {
            return false;
        }
        $milliseconds = (int) round((microtime(true) - $start) * 1000);
        $probe->disconnect();

        return $milliseconds;
    }

    /**
     * Scramble the Comm Key with the session ID (the device's MakeKey algorithm).
     *
     * @return string 4-byte authentication token.
     */
    public static function makeCommKey(int $key, int $sessionId, int $ticks = 50): string
    {
        $reversed = 0;
        for ($i = 0; $i < 32; $i++) {
            $reversed = ($reversed << 1) | (($key >> $i) & 1);
        }

        $bytes = pack('V', ($reversed + $sessionId) & 0xFFFFFFFF) ^ 'ZKSO';
        $bytes = substr($bytes, 2, 2) . substr($bytes, 0, 2);
        $tick = chr($ticks & 0xFF);

        return ($bytes[0] ^ $tick) . ($bytes[1] ^ $tick) . $tick . ($bytes[3] ^ $tick);
    }

    /**
     * Read a device option such as '~SerialNumber'.
     *
     * @return string|false The value, or false if it could not be read.
     */
    public function getDeviceOption(string $key): string|false
    {
        return Device::getOption($this, $key);
    }

    /** Write a device option. A wrong value can misconfigure the device. */
    public function setDeviceOption(string $key, string $value): bool
    {
        return Device::setOption($this, $key, $value);
    }

    /** Ask the device to reload its data. */
    public function refreshData(): bool
    {
        return $this->_acknowledged($this->_command(Util::CMD_REFRESHDATA, ''));
    }

    /** Put the device into verification mode, optionally for one uid. */
    public function startVerify(?int $uid = null): bool
    {
        return $this->_acknowledged($this->_command(Util::CMD_STARTVERIFY, $uid === null ? '' : pack('v', $uid)));
    }

    /**
     * Start fingerprint enrollment on the device sensor.
     *
     * @param int|string $userid Badge/user ID, up to 24 characters.
     * @param int $fingerId 0-9.
     * @param int $flag 1 for a valid template.
     */
    public function startEnroll($userid, int $fingerId = 0, int $flag = 1): bool
    {
        return Device::startEnroll($this, (string) $userid, $fingerId, $flag);
    }

    /** Cancel an active enrollment or verification. */
    public function cancelCapture(): bool
    {
        return $this->_acknowledged($this->_command(Util::CMD_CANCELCAPTURE, ''));
    }

    /** Open the door relay for 1 to 3600 seconds (command CMD_UNLOCK). */
    public function unlockDoorFor(int $seconds = 3): bool
    {
        if (!Device::unlockFor($this, $seconds)) {
            return false;
        }
        $this->_emit('door.unlocked', ['seconds' => $seconds]);

        return true;
    }

    /**
     * Create or update many users. The device is disabled while writing.
     *
     * @param array $users Each: uid (required), userid, name, password, role, cardno.
     * @return array{total: int, succeeded: int, failed: int, failed_uids: int[]}
     */
    public function pushUsers(array $users): array
    {
        return User::setMany($this, $users);
    }

    /**
     * Records strictly after $since. The full log is still downloaded.
     *
     * @param string $since "Y-m-d H:i:s" or "Y-m-d".
     * @return array
     */
    public function getAttendanceSince(string $since)
    {
        $limit = strtotime($since);
        if ($limit === false) {
            throw new \InvalidArgumentException("Invalid date: {$since}");
        }

        return array_values(array_filter(
            $this->getAttendance(),
            fn ($record) => strtotime($record['timestamp']) > $limit
        ));
    }

    /** Send events and sync requests through this dispatcher. Delivery is synchronous. */
    public function setWebhookDispatcher(WebhookDispatcher $dispatcher): self
    {
        $this->_webhooks = $dispatcher;

        return $this;
    }

    public function getWebhookDispatcher(): WebhookDispatcher
    {
        return $this->_webhooks ??= new WebhookDispatcher();
    }

    /** Dispatch an event if a dispatcher is set. Internal use. */
    public function _emit(string $event, array $data): void
    {
        $this->_webhooks?->dispatch($event, ['device' => $this->_ip ?? null] + $data);
    }

    /**
     * POST new attendance records to your API in batches. See AttendanceSync for options.
     * The device log is never cleared. A failed device read looks like "no records".
     */
    public function postAttendance(string $url, array $options = []): array
    {
        $options += ['state_key' => ($this->_ip ?? 'device') . ':' . ($this->_port ?? 4370) . ' ' . $url];

        $this->disableDevice();
        try {
            $records = $this->getAttendance();
        } finally {
            $this->enableDevice();
        }

        return (new AttendanceSync($this->getWebhookDispatcher()))->send($records, $url, $options);
    }

    /**
     * POST the device users to your API. Passwords are never sent.
     *
     * @param array $options secret, headers, token.
     */
    public function postUsers(string $url, array $options = []): array
    {
        $this->disableDevice();
        try {
            $users = $this->getUser();
        } finally {
            $this->enableDevice();
        }

        $users = array_values(array_map(
            fn ($user) => array_diff_key($user, ['password' => true]),
            $users
        ));
        $headers = $options['headers'] ?? [];
        if (!empty($options['token'])) {
            $headers['Authorization'] = 'Bearer ' . $options['token'];
        }

        return $this->getWebhookDispatcher()->post($url, ['users' => $users], $options['secret'] ?? null, $headers, 'user.sync')
            + ['total_users' => count($users)];
    }

/**
 * Retrieves the version information of the device.
 *
 * @return bool|mixed The version information of the device, or the result from Version::get if retrieval fails.
 */
    public function version()
    {
        // Call the static method get of the Version class, passing $this (current instance)
        // to retrieve the version information of the device.
        return Version::get($this);
    }

/**
 * Retrieves the operating system (OS) version from the device.
 *
 * @return bool|mixed The OS version from the device, or the result from Os::get if retrieval fails.
 */
    public function osVersion()
    {
        // Call the static method get of the Os class, passing $this (current instance)
        // to retrieve the OS version from the device.
        return Os::get($this);
    }

/**
 * Retrieves the platform information from the device.
 *
 * @return bool|mixed The platform information from the device, or the result from Platform::get if retrieval fails.
 */
    public function platform()
    {
        // Call the static method get of the Platform class, passing $this (current instance)
        // to retrieve the platform information from the device.
        return Platform::get($this);
    }

    /**
     * Retrieves the firmware version of the device.
     *
     * @return bool|mixed The firmware version of the device, or the result from Platform::getVersion if retrieval fails.
     */
    public function fmVersion()
    {
        // Call the static method getVersion of the Platform class, passing $this (current instance)
        // to retrieve the firmware version of the device.
        return Platform::getVersion($this);
    }

/**
 * Retrieves the work code from the device.
 *
 * @return bool|mixed The work code from the device, or the result from WorkCode::get if retrieval fails.
 */
    public function workCode()
    {
        // Call the static method get of the WorkCode class, passing $this (current instance)
        // to retrieve the work code from the device.
        return WorkCode::get($this);
    }

/**
 * Retrieves the SSR (Self-Service Recorder) information from the device.
 *
 * @return bool|mixed The SSR information from the device, or the result from Ssr::get if retrieval fails.
 */
    public function ssr()
    {
        // Call the static method get of the Ssr class, passing $this (current instance)
        // to retrieve the SSR information from the device.
        return Ssr::get($this);
    }

/**
 * Retrieves the pin width of the device.
 *
 * @return bool|mixed The pin width of the device, or the result from Pin::width if retrieval fails.
 */
    public function pinWidth()
    {
        // Call the static method width of the Pin class, passing $this (current instance)
        // to retrieve the pin width of the device.
        return Pin::width($this);
    }

/**
 * Enables the face recognition function on the device.
 *
 * @return bool|mixed True if the face recognition function was successfully enabled, otherwise returns the result from Face::on.
 */
    public function faceFunctionOn()
    {
        // Call the static method on of the Face class, passing $this (current instance)
        // to enable the face recognition function on the device.
        return Face::on($this);
    }

/**
 * Retrieves the serial number of the device.
 *
 * @return bool|mixed The serial number of the device, or the result from SerialNumber::get if retrieval fails.
 */
    public function serialNumber()
    {
        // Call the static method get of the SerialNumber class, passing $this (current instance)
        // to retrieve the serial number of the device.
        return SerialNumber::get($this);
    }

/**
 * Retrieves the name of the device.
 *
 * @return bool|mixed The name of the device, or the result from Device::name if retrieval fails.
 */
    public function deviceName()
    {
        // Call the static method name of the Device class, passing $this (current instance)
        // to retrieve the name of the device.
        return Device::name($this);
    }

/**
 * Disables the device.
 *
 * @return bool|mixed True if the device was successfully disabled, otherwise returns the result from Device::disable.
 */
    public function disableDevice()
    {
        // Call the static method disable of the Device class, passing $this (current instance)
        // to disable the device.
        return Device::disable($this);
    }

/**
 * Enables the device.
 *
 * @return bool|mixed True if the device was successfully enabled, otherwise returns the result from Device::enable.
 */
    public function enableDevice()
    {
        // Call the static method enable of the Device class, passing $this (current instance)
        // to enable the device.
        return Device::enable($this);
    }

/**
 * Retrieves user data from the device.
 *
 * @return array An array containing user data for each user, structured as [userid, name, cardno, uid, role, password].
 */
    public function getUser()
    {
        // Call the static method get of the User class, passing $this (current instance)
        // to retrieve user data from the device.
        return User::get($this);
    }

/**
 * Sets user data for the specified user.
 *
 * @param int $uid Unique ID (max 65535) of the user.
 * @param int|string $userid ID in DB (same as $uid, max length = 9, only numbers - depends on device setting).
 * @param string $name Name of the user (max length = 24).
 * @param int|string $password Password for the user (max length = 8, only numbers - depends on device setting).
 * @param int $role Default Util::LEVEL_USER. Role of the user (e.g., admin or regular user).
 * @param int $cardno Default 0 (max length = 10, only numbers). Card number associated with the user.
 * @return bool|mixed True if user data was successfully set, otherwise returns the result from User::set.
 */
    public function setUser($uid, $userid, $name, $password, $role = Util::LEVEL_USER, $cardno = 0)
    {
        // Call the static method set of the User class, passing $this (current instance),
        // along with the user data: $uid, $userid, $name, $password, $role, and $cardno.
        return $this->_saveUser($uid, $userid, $name, $password, $role, $cardno);
    }

    private function _saveUser($uid, $userid, $name, $password, $role, $cardno)
    {
        $result = User::set($this, $uid, $userid, $name, $password, $role, $cardno);
        if ($this->_webhooks && $this->_acknowledged($result)) {
            $this->_emit('user.saved', ['uid' => $uid, 'userid' => $userid, 'name' => $name, 'role' => $role]);
        }

        return $result;
    }

/**
 * Updates an existing user's data in place, without deleting and recreating them.
 *
 * The device's "set user" command upserts by $uid: sending it again for a $uid
 * that already exists overwrites that user's fields (including $userid,
 * name, password, role, and card number) rather than creating a duplicate.
 * This is an alias of setUser() for discoverability when updating.
 *
 * @param int $uid Unique ID (max 65535) of the existing user to update.
 * @param int|string $userid New badge/user ID (max length = 9).
 * @param string $name New name (max length = 24).
 * @param int|string $password New password (max length = 8).
 * @param int $role Default Util::LEVEL_USER.
 * @param int $cardno Default 0 (max length = 10).
 * @return bool|mixed True if the user was successfully updated, otherwise returns the result from User::set.
 */
    public function updateUser($uid, $userid, $name, $password, $role = Util::LEVEL_USER, $cardno = 0)
    {
        return $this->_saveUser($uid, $userid, $name, $password, $role, $cardno);
    }

/**
 * Assigns a user to a group.
 *
 * @param int $uid Unique ID (max 65535) of the user.
 * @param int $groupId Group ID (max 255).
 * @return bool|mixed
 */
    public function setUserGroup($uid, $groupId)
    {
        return Group::setUserGroup($this, $uid, $groupId);
    }

/**
 * Gets the group ID a user is assigned to.
 *
 * @param int $uid Unique ID (max 65535) of the user.
 * @return int|false Group ID, or false on failure.
 */
    public function getUserGroup($uid)
    {
        return Group::getUserGroup($this, $uid);
    }

/**
 * Assigns up to 3 time zones to a group.
 *
 * @param int $groupId Group ID (max 255).
 * @param array $timezoneIds Up to 3 time zone IDs.
 * @return bool|mixed
 */
    public function setGroupTimezones($groupId, array $timezoneIds)
    {
        return Group::setGroupTimezones($this, $groupId, $timezoneIds);
    }

/**
 * Gets the time zones assigned to a group.
 *
 * @param int $groupId Group ID (max 255).
 * @return array Up to 3 time zone IDs, or an empty array on failure.
 */
    public function getGroupTimezones($groupId)
    {
        return Group::getGroupTimezones($this, $groupId);
    }

/**
 * Removes all users from the device.
 *
 * @return bool|mixed True if all users were successfully removed, otherwise returns the result from User::clear.
 */
    public function clearUsers()
    {
        // Call the static method clear of the User class, passing $this (current instance)
        // to remove all users from the device.
        return User::clear($this);
    }

/**
 * Removes the admin privileges from the current user.
 *
 * @return bool|mixed True if the admin privileges were successfully removed, otherwise returns the result from User::clearAdmin.
 */
    public function clearAdmin()
    {
        // Call the static method clearAdmin of the User class, passing $this (current instance)
        // to remove the admin privileges from the current user.
        return User::clearAdmin($this);
    }

/**
 * Removes a user identified by the specified UID from the device.
 *
 * @param integer $uid The unique ID of the user to be removed.
 * @return bool|mixed True if the user was successfully removed, otherwise returns the result from User::remove.
 */
    public function removeUser($uid)
    {
        // Call the static method remove of the User class, passing $this (current instance) and $uid (unique ID)
        // to remove the user from the device.
        $result = User::remove($this, $uid);
        if ($this->_webhooks && $this->_acknowledged($result)) {
            $this->_emit('user.deleted', ['uid' => $uid]);
        }

        return $result;
    }

/**
 * Retrieves the fingerprint data array for the specified UID.
 *
 * @param integer $uid Unique ID (max 65535) of the user whose fingerprint data will be retrieved.
 * @return array Binary fingerprint data array, where the key is finger ID (0-9).
 */
    public function getFingerprint($uid)
    {
        return Fingerprint::get($this, $uid);
    }

/**
 * Sets the fingerprint data array for the specified UID.
 *
 * @param integer $uid Unique ID (max 65535) of the user for whom the fingerprints will be set.
 * @param array $data Binary fingerprint data array, where the key is finger ID (0-9) same as returned array from 'getFingerprint' method.
 * @return int The count of added fingerprints.
 */
    public function setFingerprint($uid, array $data)
    {
        return Fingerprint::set($this, $uid, $data);
    }

/**
 * Parses raw fingerprint template data into a structured format.
 *
 * @param string $rawData Raw fingerprint template data from device.
 * @return array Parsed fingerprint template with metadata.
 */
    public function parseFingerprintTemplate($rawData)
    {
        return Fingerprint::parseTemplate($rawData);
    }

/**
 * Enrolls a new fingerprint template for a user.
 *
 * @param integer $uid User ID.
 * @param integer $fingerId Finger ID (0-9).
 * @param string $templateData Fingerprint template data.
 * @return bool Success status.
 */
    public function enrollFingerprint($uid, $fingerId, $templateData)
    {
        return Fingerprint::enroll($this, $uid, $fingerId, $templateData);
    }

/**
 * Removes fingerprints associated with the specified UID and fingers ID array from the device.
 *
 * @param integer $uid Unique ID (max 65535) of the user whose fingerprints will be removed.
 * @param array $data Array containing the fingers ID (0-9) of the fingerprints to be removed.
 * @return int The count of deleted fingerprints.
 */
    public function removeFingerprint($uid, array $data)
    {
        // Call the static method remove of the Fingerprint class, passing $this (current instance),
        // $uid (unique ID), and $data (fingers ID array) to remove the specified fingerprints.
        return Fingerprint::remove($this, $uid, $data);
    }

/**
 * Retrieves the attendance log from the device.
 *
 * @return array An array containing attendance log entries, each entry structured as [uid, id, state, timestamp].
 */
    public function getAttendance()
    {
        // Call the static method get of the Attendance class, passing $this (current instance)
        // to retrieve the attendance log from the device.
        return Attendance::get($this);
    }

    public function getAttendanceWithUser()
    {
        // Fetch attendance and enrich with user details if available.
        return Attendance::getWithUser($this);
    }

    // Modify the getAttendance() method in the ZKTeco class
    public function getAttendanceWithLimit($limit = 10)
    {
        // Call the static method get of the Attendance class, passing $this (current instance)
        // and $limit (number of latest records to retrieve) to retrieve the attendance log from the device.
        return Attendance::get($this, $limit);
    }

/**
 * Fetch attendance records within a date/time range (inclusive).
 *
 * NOTE: the device protocol has no server-side time-range query — this
 * still downloads the full attendance log and filters client-side. It
 * won't make fetching faster, but avoids every caller re-implementing
 * the same date filtering loop.
 *
 * @param string $start Start of range, "Y-m-d H:i:s" or "Y-m-d".
 * @param string $end End of range, "Y-m-d H:i:s" or "Y-m-d".
 * @return array
 */
    public function getAttendanceByDateRange($start, $end)
    {
        return Attendance::getByDateRange($this, $start, $end);
    }

/**
 * Fetch attendance records, discarding ones that fail basic sanity checks
 * (uid 0, non-printable badge id, out-of-range state/type, implausible
 * timestamp). Mitigates corrupted entries reported on some devices
 * (see #7 / #12) - it does not fix the underlying record-format mismatch,
 * which needs a raw device packet capture to resolve properly.
 *
 * @return array
 */
    public function getSanitizedAttendance()
    {
        return Attendance::getSanitized($this);
    }

    public function getTodaysRecords()
    {
        // Get all attendance records from the device
        $attendanceData = $this->getAttendance();

        // Get today's date
        $currentDate = date('Y-m-d');

        // Filter attendance data for today
        $todaysAttendance = array_filter($attendanceData, function ($record) use ($currentDate) {
            // Assuming the date format in the attendance data is 'Y-m-d H:i:s'
            return substr($record['timestamp'], 0, 10) === $currentDate;
        });

        return $todaysAttendance;
    }

/**
 * Clears the attendance log of the device.
 *
 * @return bool|mixed True if the attendance log was successfully cleared, otherwise returns the result from Attendance::clear.
 */
    public function clearAttendance()
    {
        // Call the static method clear of the Attendance class, passing $this (current instance)
        // to clear the attendance log of the device.
        $result = Attendance::clear($this);
        if ($this->_webhooks && $this->_acknowledged($result)) {
            $this->_emit('attendance.cleared', []);
        }

        return $result;
    }

/**
 * Sets the device time to the specified value.
 *
 * @param string $t The time to set, in the format "Y-m-d H:i:s".
 * @return bool|mixed True if the device time was successfully set, otherwise returns the result from Time::set.
 */
    public function setTime($t)
    {
        // Call the static method set of the Time class, passing $this (current instance)
        // and the specified time $t to set the device time.
        return Time::set($this, $t);
    }

/**
 * Retrieves the current time from the device.
 *
 * @return bool|mixed The current time in the format "Y-m-d H:i:s", or the result from Time::get.
 */
    public function getTime()
    {
        // Call the static method get of the Time class, passing $this (current instance)
        // to retrieve the current time from the device.
        return Time::get($this);
    }

/**
 * Shuts down the device.
 *
 * @return bool|mixed True if the device was successfully shut down, otherwise returns the result from Device::powerOff.
 */
    public function shutdown()
    {
        // Call the static method powerOff of the Device class, passing $this (current instance)
        // to power off the device.
        return Device::powerOff($this);
    }

/**
 * Restarts the device.
 *
 * @return bool|mixed True if the device restarted successfully, otherwise returns the result from Device::restart.
 */
    public function restart()
    {
        // Call the static method restart of the Device class, passing $this (current instance)
        // to restart the device.
        return Device::restart($this);
    }

/**
 * Puts the device into sleep mode.
 *
 * @return bool|mixed True if the device entered sleep mode successfully, otherwise returns the result from Device::sleep.
 */
    public function sleep()
    {
        // Call the static method sleep of the Device class, passing $this (current instance)
        // to put the device into sleep mode.
        return Device::sleep($this);
    }

/**
 * Resumes the device from sleep mode.
 *
 * @return bool|mixed True if the device was successfully resumed, otherwise returns the result from Device::resume.
 */
    public function resume()
    {
        // Call the static method resume of the Device class, passing $this (current instance)
        // to resume the device from sleep mode.
        return Device::resume($this);
    }

/**
 * Performs a voice test by producing the sound "Thank you".
 *
 * @return bool|mixed True if the voice test was successful, otherwise returns the result from Device::testVoice.
 */
    public function testVoice(int $index = 0)
    {
        // Call the static method testVoice of the Device class, passing $this (current instance)
        // to perform the voice test.
        return Device::testVoice($this, $index);
    }

/**
 * Clears the content displayed on the LCD screen.
 *
 * @return bool True if the content was successfully cleared, false otherwise.
 */
    public function clearLCD()
    {
        // Call the static method clearLCD of the Device class, passing $this (current instance)
        // to identify the LCD screen that needs to be cleared.
        return Device::clearLCD($this);
    }

/**
 * Writes a welcome message to the LCD screen.
 *
 * @return bool True if the message was successfully written, false otherwise.
 */
    public function writeLCD()
    {
        // Call the static method writeLCD of the Device class, passing $this (current instance),
        // 2 (the LCD screen identifier), and "Welcome Jmrashed" (the message to display).
        return Device::writeLCD($this, 2, "Welcome Jmrashed");
    }

/**
 * Retrieves face template data for a specific user.
 *
 * @param integer $uid User ID.
 * @return array Face template data.
 */
    public function getFaceData($uid)
    {
        return Face::getData($this, $uid);
    }

/**
 * Sets face template data for a specific user.
 *
 * @param integer $uid User ID.
 * @param array $faceData Face template data.
 * @return bool Success status.
 */
    public function setFaceData($uid, array $faceData)
    {
        return Face::setData($this, $uid, $faceData);
    }

/**
 * Enrolls face recognition template for a user.
 *
 * @param integer $uid User ID.
 * @param string $templateData Face template data.
 * @return bool Success status.
 */
    public function enrollFaceTemplate($uid, $templateData)
    {
        return Face::enrollTemplate($this, $uid, $templateData);
    }

/**
 * Retrieves the card number for a specific user.
 *
 * @param integer $uid User ID.
 * @return string|false Card number or false if not found.
 */
    public function getUserCardNumber($uid)
    {
        return User::getCardNumber($this, $uid);
    }

/**
 * Sets advanced user role with granular permissions.
 *
 * @param integer $uid User ID.
 * @param integer $role Role level.
 * @param array $permissions Additional permissions array.
 * @return bool Success status.
 */
    public function setUserRole($uid, $role, array $permissions = [])
    {
        return User::setRole($this, $uid, $role, $permissions);
    }

/**
 * Retrieves detailed user role information including permissions.
 *
 * @param integer $uid User ID.
 * @return array Role information with permissions.
 */
    public function getUserRole($uid)
    {
        return User::getRole($this, $uid);
    }

/**
 * Retrieves all available user roles and their descriptions.
 *
 * @return array Available roles with descriptions.
 */
    public function getAvailableRoles()
    {
        return User::getAvailableRoles();
    }

/**
 * Display custom message on device LCD screen.
 *
 * @param string $message Message to display.
 * @param int $line Line number (1-4).
 * @param int $duration Display duration in seconds (0 = permanent).
 * @return bool Success status.
 */
    public function displayCustomMessage($message, $line = 1, $duration = 0)
    {
        return Device::displayCustomMessage($this, $message, $line, $duration);
    }

/**
 * Open door remotely.
 *
 * @param int $doorId Door ID (default 1).
 * @return bool Success status.
 */
    public function openDoor($doorId = 1)
    {
        return Device::openDoor($this, $doorId);
    }

/**
 * Close door remotely.
 *
 * @param int $doorId Door ID (default 1).
 * @return bool Success status.
 */
    public function closeDoor($doorId = 1)
    {
        return Device::closeDoor($this, $doorId);
    }

/**
 * Lock door remotely.
 *
 * @param int $doorId Door ID (default 1).
 * @return bool Success status.
 */
    public function lockDoor($doorId = 1)
    {
        return Device::lockDoor($this, $doorId);
    }

/**
 * Unlock door remotely.
 *
 * @param int $doorId Door ID (default 1).
 * @return bool Success status.
 */
    public function unlockDoor($doorId = 1)
    {
        return Device::unlockDoor($this, $doorId);
    }

/**
 * Get door status information.
 *
 * @param int $doorId Door ID (default 1).
 * @return array Door status information.
 */
    public function getDoorStatus($doorId = 1)
    {
        return Device::getDoorStatus($this, $doorId);
    }

/**
 * Synchronize device time with server timezone.
 *
 * @param string $timezone Timezone identifier (e.g., 'America/New_York').
 * @return bool Success status.
 */
    public function syncTimeZone($timezone = null)
    {
        return Device::syncTimeZone($this, $timezone);
    }

/**
 * Get real-time events from device.
 *
 * @param int $timeout Timeout in seconds.
 * @return array Real-time events.
 */
    public function getRealTimeEvents($timeout = 30)
    {
        return Device::getRealTimeEvents($this, $timeout);
    }

/**
 * Start real-time event monitoring with callback. Return false from the callback to stop.
 *
 * @param callable $callback Callback function to handle events.
 * @param int $timeout Monitoring timeout in seconds (0 = infinite).
 * @return bool Success status.
 */
    public function startEventMonitoring(callable $callback, $timeout = 0, int $eventMask = Util::EF_DEFAULT)
    {
        return Device::startEventMonitoring($this, $callback, $timeout, $eventMask);
    }

/**
 * Stop real-time event monitoring.
 *
 * @return bool Success status.
 */
    public function stopEventMonitoring()
    {
        return Device::stopEventMonitoring($this);
    }

/**
 * Get event monitor instance for advanced event handling.
 *
 * @return EventMonitor Event monitor instance.
 */
    public function getEventMonitor()
    {
        if ($this->_eventMonitor === null) {
            $this->_eventMonitor = new EventMonitor($this);
        }
        
        return $this->_eventMonitor;
    }

}
