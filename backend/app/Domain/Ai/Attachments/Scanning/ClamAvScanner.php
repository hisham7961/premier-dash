<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Scanning;

use App\Domain\Support\PrivateHost;
use App\Domain\Support\Redactor;
use Illuminate\Support\Facades\Log;

/**
 * Asks ClamAV, in the language of its own daemon (`clamd(8)`).
 *
 * The bytes go over the wire and no path does, so the scanner needs no share of the disk and never
 * learns where a file is kept. Two of its answers are verdicts: that it found nothing, and a finding it
 * names. Everything else it may say, and its silence, leaves the file waiting.
 *
 * Nothing in that language encrypts the file on its way, so a scanner that anybody outside could stand
 * in front of is sent none.
 */
final readonly class ClamAvScanner implements AnswersForItself, FileScanner
{
    private const PORT = 3310;

    private const SECONDS_TO_CONNECT = 3;

    private const CHUNK = 65536;

    /** Longer than the daemon works on one file before it gives up by itself, which is two minutes. */
    private const PATIENCE = 150;

    /** @param  string  $address  where it listens, as `host` or `host:port` */
    public function __construct(private string $address, private int $seconds = 30) {}

    /** The same scanner for work that nobody waits for in front of a screen. */
    public function patiently(): self
    {
        return new self($this->address, max($this->seconds, self::PATIENCE));
    }

    public function scan(string $path): ScanVerdict
    {
        // First, because a verdict names the definitions it was given with, and because a daemon that
        // is not there is known in seconds and not after the whole file.
        $about = $this->about();

        if ($about === null) {
            return ScanVerdict::waiting();
        }

        $reply = $this->ask('INSTREAM', $path);

        if ($reply === 'stream: OK') {
            return ScanVerdict::clean($about['engine'], $about['version']);
        }

        if ($reply !== null && preg_match('/^stream: (.+) FOUND$/s', $reply, $found) === 1) {
            return ScanVerdict::quarantined($about['engine'], $found[1], $about['version']);
        }

        // Too large for it, too busy, or cut off. None of these says anything about the file.
        Log::warning('The malware scanner gave no verdict on a file, so it is held.', [
            'reply' => $reply === null ? null : mb_substr(Redactor::string($reply), 0, 200),
        ]);

        return ScanVerdict::waiting();
    }

    /** `ClamAV 1.4.7/27500/Tue Dec 22 09:14:02 2026`: the program, its definitions and their day. */
    public function about(): ?array
    {
        $reply = $this->ask('VERSION');

        return $reply !== null && preg_match('/^(ClamAV) (\S.*)$/', $reply, $said) === 1
            ? ['engine' => $said[1], 'version' => trim($said[2])]
            : null;
    }

    /** One question on one connection, with a file behind it where there is one. Null where nothing came back. */
    private function ask(string $command, ?string $path = null): ?string
    {
        $until = microtime(true) + $this->seconds;
        $address = 'tcp://'.(str_contains($this->address, ':') ? $this->address : $this->address.':'.self::PORT);

        if (! PrivateHost::is((string) parse_url($address, PHP_URL_HOST))) {
            Log::warning('The malware scanner is not on a private network, so no file is sent to it and every file is held.');

            return null;
        }

        $line = @stream_socket_client($address, $code, $why, min(self::SECONDS_TO_CONNECT, $this->seconds));

        if ($line === false) {
            return null;
        }

        try {
            if (! self::send($line, 'z'.$command."\0", $until)) {
                return null;
            }

            // Whatever became of the sending, it may have said why before it stopped listening.
            if ($path !== null && ! $this->sendFile($line, $path, $until)) {
                return self::hear($line, min($until, microtime(true) + self::SECONDS_TO_CONNECT));
            }

            return self::hear($line, $until);
        } finally {
            fclose($line);
        }
    }

    /** @param  resource  $line */
    private function sendFile($line, string $path, float $until): bool
    {
        $file = @fopen($path, 'rb');

        if ($file === false) {
            return false;
        }

        try {
            while (! feof($file)) {
                $part = fread($file, self::CHUNK);

                if ($part === false || ($part !== '' && ! self::send($line, pack('N', strlen($part)).$part, $until))) {
                    return false;
                }
            }
        } finally {
            fclose($file);
        }

        return self::send($line, pack('N', 0), $until);
    }

    /** @param  resource  $line */
    private static function send($line, string $bytes, float $until): bool
    {
        while ($bytes !== '') {
            if (! self::allow($line, $until)) {
                return false;
            }

            $sent = @fwrite($line, $bytes);

            if ($sent === false || $sent === 0) {
                return false;
            }

            $bytes = substr($bytes, $sent);
        }

        return true;
    }

    /** @param  resource  $line */
    private static function hear($line, float $until): ?string
    {
        $heard = '';

        while (! str_contains($heard, "\0") && strlen($heard) < 4096) {
            if (! self::allow($line, $until)) {
                return null;
            }

            $part = @fread($line, 4096);

            // Cut off before the end of the sentence. Half an answer is none.
            if ($part === false || $part === '') {
                return null;
            }

            $heard .= $part;
        }

        return trim(explode("\0", $heard)[0]);
    }

    /**
     * What is left of the time, given to the next step on the line. False where none is left.
     *
     * @param  resource  $line
     */
    private static function allow($line, float $until): bool
    {
        $left = $until - microtime(true);

        return $left > 0 && stream_set_timeout($line, (int) $left, (int) (($left - floor($left)) * 1_000_000));
    }
}
