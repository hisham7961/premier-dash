<?php

declare(strict_types=1);

namespace Tests\Support;

use PHPUnit\Framework\Attributes\After;

/**
 * A real server on this machine for the length of one test.
 *
 * The client's fakes replace the transport, so nothing that is about the transport can be seen through
 * them: where a connection really goes, and when it is closed.
 */
trait AnswersOverHttp
{
    /** @var list<array{process: resource, folder: string}> */
    private array $servers = [];

    /** Starts a server that answers every request with this PHP, and gives its port. */
    private function serverSaying(string $php): int
    {
        $folder = sys_get_temp_dir().'/answers-'.bin2hex(random_bytes(6));
        mkdir($folder);
        file_put_contents($folder.'/router.php', '<?php '.$php);

        $free = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($free);
        $port = (int) substr((string) strrchr((string) stream_socket_get_name($free, false), ':'), 1);
        fclose($free);

        $process = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:{$port}", $folder.'/router.php'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
        );
        self::assertIsResource($process);
        $this->servers[] = ['process' => $process, 'folder' => $folder];

        for ($try = 0; $try < 100; $try++) {
            if (($socket = @fsockopen('127.0.0.1', $port, $code, $message, 0.1)) !== false) {
                fclose($socket);

                return $port;
            }

            usleep(20_000);
        }

        self::fail('the server of this test did not start');
    }

    #[After]
    protected function stopTheServers(): void
    {
        foreach ($this->servers as $server) {
            proc_terminate($server['process'], 9);
            proc_close($server['process']);
            array_map(unlink(...), glob($server['folder'].'/*') ?: []);
            rmdir($server['folder']);
        }

        $this->servers = [];
    }
}
