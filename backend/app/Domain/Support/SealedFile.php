<?php

declare(strict_types=1);

namespace App\Domain\Support;

use Generator;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;

/**
 * How a large file is sealed with the key of the application: a part at a time.
 *
 * The framework's own encrypter needs all of a file in memory, twice over, and makes it almost twice
 * as long. That is right for a paper of a few megabytes and wrong for a year's package. So the file is
 * cut into parts, and each is sealed by itself with AES-256-GCM.
 *
 * On the disk stand the mark, a salt, and the parts with a tag after each. The key of a file is made
 * from the application's key and its salt, so no two files share one. A part is sealed with its number
 * and with whether it is the last. One that was changed, moved, left out or added does not open, and
 * neither does a file whose end is missing.
 */
final class SealedFile
{
    /** How a sealed file begins. Nothing the platform writes begins like this by itself. */
    private const MARK = "PDSEAL1\n";

    private const CIPHER = 'aes-256-gcm';

    private const SALT = 32;

    private const TAG = 16;

    /** How much of the content is sealed at a time, and so how much of it is in memory. */
    private const PART = 1 << 18;

    /** What the derived key is for, so that it is never the key of anything else. */
    private const PURPOSE = 'premier dashboard, sealed file, 1';

    /**
     * Seal what comes, with the key in use.
     *
     * @param  iterable<string>  $content  in pieces of any length
     * @param  resource  $to
     * @return array{sha256: string, bytes: int} of the content, and not of what was written
     */
    public static function seal(iterable $content, $to): array
    {
        $salt = random_bytes(self::SALT);
        $key = self::keyOf(Crypt::getKey(), $salt);
        $digest = hash_init('sha256');
        [$bytes, $number, $waiting] = [0, 0, ''];

        self::write($to, self::MARK.$salt);

        foreach ($content as $piece) {
            hash_update($digest, $piece);
            $bytes += strlen($piece);
            $waiting .= $piece;

            // Only what is known not to be the end: the last part is sealed as the last.
            while (strlen($waiting) > self::PART) {
                self::write($to, self::part(substr($waiting, 0, self::PART), $key, $number++, false));
                $waiting = substr($waiting, self::PART);
            }
        }

        self::write($to, self::part($waiting, $key, $number, true));

        return ['sha256' => hash_final($digest), 'bytes' => $bytes];
    }

    /**
     * The mark and the salt a file begins with, or what stands there instead.
     *
     * @param  resource  $from
     */
    public static function headOf($from): string
    {
        return self::read($from, strlen(self::MARK) + self::SALT);
    }

    public static function isMarked(string $head): bool
    {
        return str_starts_with($head, self::MARK);
    }

    /**
     * What was sealed, a part at a time, and none of it before it was checked.
     *
     * The beginning is handed in by itself. Whoever reads a file twice keeps the one of the first
     * time, and parts that were put there since do not open under it.
     *
     * @param  resource  $from  where the parts begin
     * @param  list<string>  $keys  of the application, the one in use first
     * @return Generator<int, string>
     *
     * @throws SealBroken
     */
    public static function open(string $head, $from, array $keys): Generator
    {
        $salt = substr($head, strlen(self::MARK));

        if (! self::isMarked($head) || strlen($salt) !== self::SALT) {
            throw new SealBroken('The file is not sealed.');
        }

        $keys = array_map(static fn (string $key): string => self::keyOf($key, $salt), $keys);
        $sealed = self::read($from, self::PART + self::TAG);

        for ($number = 0; ; $number++) {
            $next = self::read($from, self::PART + self::TAG);
            [$content, $keys] = self::opened($sealed, $keys, $number, $next === '');

            yield $content;

            if ($next === '') {
                return;
            }

            $sealed = $next;
        }
    }

    /**
     * @param  list<string>  $keys
     * @return array{0: string, 1: list<string>} the content, and the one key the rest of the file is under
     */
    private static function opened(string $sealed, array $keys, int $number, bool $last): array
    {
        if (strlen($sealed) >= self::TAG) {
            foreach ($keys as $key) {
                $content = openssl_decrypt(
                    substr($sealed, 0, -self::TAG), self::CIPHER, $key, OPENSSL_RAW_DATA, self::nonce($number, $last), substr($sealed, -self::TAG),
                );

                if ($content !== false) {
                    return [$content, [$key]];
                }
            }
        }

        throw new SealBroken('The seal of the file does not open.');
    }

    private static function part(string $content, string $key, int $number, bool $last): string
    {
        $tag = '';
        $sealed = openssl_encrypt($content, self::CIPHER, $key, OPENSSL_RAW_DATA, self::nonce($number, $last), $tag, '', self::TAG);

        if ($sealed === false) {
            throw new RuntimeException('The file could not be sealed.');
        }

        return $sealed.$tag;
    }

    /** Never the same twice under one key: the key belongs to one file, and the number to one part of it. */
    private static function nonce(int $number, bool $last): string
    {
        return pack('x3J', $number).($last ? "\x01" : "\x00");
    }

    private static function keyOf(string $key, string $salt): string
    {
        return hash_hkdf('sha256', $key, 32, self::PURPOSE, $salt);
    }

    /** @param resource $from */
    private static function read($from, int $length): string
    {
        $read = '';

        while (strlen($read) < $length && ! feof($from)) {
            $some = fread($from, $length - strlen($read));

            if ($some === false) {
                throw new SealBroken('The file could not be read to its end.');
            }

            $read .= $some;
        }

        return $read;
    }

    /** @param resource $to */
    private static function write($to, string $bytes): void
    {
        for ($written = 0; $written < strlen($bytes); $written += $some) {
            $some = fwrite($to, substr($bytes, $written));

            // A full disk takes a part of it, or none.
            if ($some === false || $some === 0) {
                throw new RuntimeException('The sealed file could not be written.');
            }
        }
    }
}
