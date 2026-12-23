<?php

declare(strict_types=1);

namespace App\Domain\Support;

use Generator;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * A file the platform made and stored, read as it was before it was sealed.
 *
 * One that was stored before files were sealed is read as it lies there. Which of the two it is stands
 * in the file itself, so an older one can be sealed while somebody is reading it.
 */
final class KeptFile
{
    /** How much of a file that is not sealed is read at a time. */
    private const PIECE = 1 << 18;

    private int $size = 0;

    /**
     * @param  resource  $stored
     * @param  list<string>  $keys
     */
    private function __construct(
        private readonly string $disk,
        private readonly string $path,
        private $stored,
        private readonly string $head,
        private readonly bool $sealed,
        private readonly array $keys,
    ) {}

    /**
     * @param  bool  $sealed  whether it was recorded as sealed. One that was, and is not, is not the file that was stored
     * @param  list<string>|null  $keys  of the application; every one it holds where none is named
     * @return self|null null where there is no such file
     */
    public static function on(string $disk, ?string $path, bool $sealed = false, ?array $keys = null): ?self
    {
        $at = Storage::disk($disk);
        $stored = $path === null || $path === '' || ! $at->exists($path) ? null : $at->readStream($path);

        if (! is_resource($stored)) {
            return null;
        }

        $head = SealedFile::headOf($stored);

        return new self($disk, $path, $stored, $head, $sealed || SealedFile::isMarked($head), $keys ?? array_values(Crypt::getAllKeys()));
    }

    /**
     * Seal a finished file into its place, and read it back before whoever made it lets go of theirs.
     *
     * @param  string  $from  where it was written in the clear
     * @return string the digest of its content
     */
    public static function put(string $disk, string $path, string $from): string
    {
        $made = fopen($from, 'rb');

        if ($made === false) {
            throw new RuntimeException('The file that was made is not there.');
        }

        $digest = self::sealInto($disk, $path, self::pieces($made));

        return $digest ?? throw new RuntimeException('The file could not be stored.');
    }

    public function isSealed(): bool
    {
        return $this->sealed;
    }

    /**
     * What is in it, a part at a time. No part of a sealed file is given before it was checked.
     *
     * @return Generator<int, string>
     *
     * @throws SealBroken
     */
    public function parts(): Generator
    {
        if ($this->sealed) {
            fseek($this->stored, strlen($this->head));

            yield from SealedFile::open($this->head, $this->stored, $this->keys);
        } else {
            yield from self::pieces($this->stored);
        }
    }

    /** All of it at once, for a file that is known to be small. Null where its seal does not open. */
    public function contents(): ?string
    {
        try {
            return implode('', iterator_to_array($this->parts(), false));
        } catch (SealBroken) {
            return null;
        }
    }

    /** The digest of what is in it, and not of what lies on the disk. Null where its seal does not open. */
    public function digest(): ?string
    {
        return $this->read(null);
    }

    /**
     * Whether it is still the file that was made. What `parts()` gives afterwards is what was compared.
     *
     * The parts of a sealed file open only under the beginning that was read before them, so they cannot
     * be exchanged in between. One that is not sealed is set aside while it is compared.
     *
     * @param  string|null  $promised  a file from before digests were taken has none to be compared with
     */
    public function is(?string $promised): bool
    {
        $aside = $this->sealed ? null : fopen('php://temp', 'w+b');
        $digest = $this->read($aside);

        if ($aside !== null) {
            fclose($this->stored);
            $this->stored = $aside;
        }

        return $digest !== null && ($promised === null || hash_equals($promised, $digest));
    }

    /** How long its content is, once it was read to its end. */
    public function size(): int
    {
        return $this->size;
    }

    /**
     * Put the same content in the place of this file, sealed with the key in use.
     *
     * It is written beside it, read back, and then given its name, so what lies there is a whole file at
     * every moment.
     *
     * @throws SealBroken
     */
    public function sealAgain(): bool
    {
        $beside = $this->path.'.new';

        if (self::sealInto($this->disk, $beside, $this->parts()) === null) {
            return false;
        }

        $at = Storage::disk($this->disk);

        if (! $at->move($beside, $this->path)) {
            $at->delete($beside);

            return false;
        }

        return true;
    }

    /**
     * @param  iterable<string>  $content
     * @return string|null the digest of the content, or null where it was not written whole, and nothing is left
     */
    private static function sealInto(string $disk, string $path, iterable $content): ?string
    {
        $at = Storage::disk($disk);
        $sealed = fopen('php://temp', 'w+b');
        ['sha256' => $digest] = SealedFile::seal($content, $sealed);
        rewind($sealed);

        if ($at->writeStream($path, $sealed, ['visibility' => 'private']) && self::on($disk, $path, true)?->digest() === $digest) {
            return $digest;
        }

        $at->delete($path);

        return null;
    }

    /** @param resource|null $aside where a copy of what is read goes */
    private function read($aside): ?string
    {
        $digest = hash_init('sha256');
        $this->size = 0;

        try {
            foreach ($this->parts() as $part) {
                hash_update($digest, $part);
                $this->size += strlen($part);

                if ($aside !== null) {
                    fwrite($aside, $part);
                }
            }
        } catch (SealBroken) {
            return null;
        }

        return hash_final($digest);
    }

    /**
     * @param  resource  $from
     * @return Generator<int, string>
     */
    private static function pieces($from): Generator
    {
        rewind($from);

        while (! feof($from)) {
            yield (string) fread($from, self::PIECE);
        }
    }
}
