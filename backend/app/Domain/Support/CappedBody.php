<?php

declare(strict_types=1);

namespace App\Domain\Support;

use Illuminate\Http\Client\Response;

/**
 * The body of an answer, taken in up to a ceiling and not a byte further.
 *
 * Given to the HTTP client as the place it writes to. Once more has arrived than was allowed it takes
 * nothing, and the client closes the connection. What is counted is what is kept: a small packed answer
 * that unpacks into a large one stops at the same place.
 *
 * It is a stream and not the client's own `stream` option, because that option changes the client: PHP's
 * streams answer it, and they know nothing of the addresses a request was tied to.
 *
 * One for each request.
 */
final class CappedBody
{
    private const SCHEME = 'premier-capped-body';

    private bool $overflowed = false;

    private int $taken = 0;

    public function __construct(public readonly int $ceiling) {}

    /** @return array{sink: resource} for `Http::withOptions()` */
    public function options(): array
    {
        if (! in_array(self::SCHEME, stream_get_wrappers(), true)) {
            stream_wrapper_register(self::SCHEME, CappedBodyStream::class);
        }

        $context = stream_context_create([self::SCHEME => ['takes' => $this->takes(...)]]);
        $sink = fopen(self::SCHEME.'://answer', 'w+b', false, $context);
        assert(is_resource($sink));

        return ['sink' => $sink];
    }

    /** Whether the answer was cut off, which the client itself can only report as a failed write. */
    public function overflowed(): bool
    {
        return $this->overflowed;
    }

    /** The whole body, or null where it is larger than the ceiling. */
    public function of(Response $response): ?string
    {
        $stream = $response->toPsrResponse()->getBody();

        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        $body = '';

        while (! $this->overflowed && ! $stream->eof() && strlen($body) <= $this->ceiling) {
            $body .= $stream->read(65_536);
        }

        return $this->overflowed || strlen($body) > $this->ceiling ? null : $body;
    }

    private function takes(int $bytes): bool
    {
        $this->taken += $bytes;
        $this->overflowed = $this->overflowed || $this->taken > $this->ceiling;

        return ! $this->overflowed;
    }
}
