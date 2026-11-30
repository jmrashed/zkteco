<?php

namespace Tests\Support;

class FakeDevice
{
    public int $port;
    private $process;
    private string $portFile;
    private string $logFile;

    public function __construct(string $protocol = 'udp', int $commKey = 0)
    {
        $this->logFile = tempnam(sys_get_temp_dir(), 'zkl');
        $this->portFile = $this->logFile . '.port';

        $command = [PHP_BINARY];
        // The child does not inherit "-d extension=sockets" from the parent.
        if (PHP_OS_FAMILY === 'Windows' && !str_contains((string) shell_exec('"' . PHP_BINARY . '" -m'), 'sockets')) {
            array_push($command, '-d', 'extension=sockets');
        }
        array_push($command, __DIR__ . '/fake_device.php', $protocol, (string) $commKey, $this->portFile, $this->logFile);

        $output = $this->logFile . '.out';
        $this->process = proc_open($command, [1 => ['file', $output, 'w'], 2 => ['file', $output, 'a']], $pipes);

        $deadline = microtime(true) + 5;
        while (!is_file($this->portFile)) {
            if (microtime(true) > $deadline) {
                throw new \RuntimeException('Fake device did not start: ' . @file_get_contents($output));
            }
            usleep(20000);
        }
        $this->port = (int) file_get_contents($this->portFile);
    }

    /** @return int[] command codes received so far */
    public function commands(): array
    {
        usleep(100000);

        return array_map('intval', file($this->logFile, FILE_IGNORE_NEW_LINES) ?: []);
    }

    public function stop(): void
    {
        proc_terminate($this->process);
        proc_close($this->process);
        @unlink($this->portFile);
        @unlink($this->logFile);
        @unlink($this->logFile . '.out');
    }
}
