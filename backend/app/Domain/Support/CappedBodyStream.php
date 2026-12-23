<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * What {@see CappedBody} hands to PHP as a stream: a memory file that asks before it takes anything.
 *
 * The method names are PHP's own for a stream wrapper.
 */
final class CappedBodyStream
{
    /** @var resource|null */
    public $context;

    /** @var resource */
    private $kept;

    /** @var \Closure(int): bool */
    private \Closure $takes;

    public function stream_open(string $path, string $mode, int $options, ?string &$opened): bool
    {
        $given = $this->context === null ? [] : stream_context_get_options($this->context);
        $takes = $given[(string) parse_url($path, PHP_URL_SCHEME)]['takes'] ?? null;
        $kept = fopen('php://temp', 'w+b');

        if (! $takes instanceof \Closure || $kept === false) {
            return false;
        }

        $this->takes = $takes;
        $this->kept = $kept;

        return true;
    }

    public function stream_write(string $data): int
    {
        return ($this->takes)(strlen($data)) ? (int) fwrite($this->kept, $data) : 0;
    }

    public function stream_read(int $count): string
    {
        return (string) fread($this->kept, max(1, $count));
    }

    public function stream_eof(): bool
    {
        return feof($this->kept);
    }

    public function stream_tell(): int
    {
        return (int) ftell($this->kept);
    }

    public function stream_seek(int $offset, int $whence): bool
    {
        return fseek($this->kept, $offset, $whence) === 0;
    }

    /** @return array<string, int> */
    public function stream_stat(): array
    {
        return array_filter((array) fstat($this->kept), is_string(...), ARRAY_FILTER_USE_KEY);
    }

    public function stream_flush(): bool
    {
        return true;
    }

    public function stream_close(): void
    {
        fclose($this->kept);
    }
}
