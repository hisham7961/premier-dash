<?php

declare(strict_types=1);

namespace App\Domain\Ai\Gateway;

/**
 * What a model heard, and nothing else.
 *
 * The recording itself is not here, and never becomes anything that is kept: no path, no
 * bytes, no hash. §33 asks for minimal retention, and the smallest retention available is
 * none — the audio goes from the request to the gateway and is gone when the request ends.
 * What stays is this: the words, the language the model reported, and how long the recording
 * ran, which is the only figure anyone needs afterwards to understand a bill.
 *
 * **Absent is not zero**, the same rule the chat answer follows. `seconds` and `cost` are
 * nullable, and null means the gateway said nothing about them — never that the call was
 * free or instantaneous.
 */
final class Transcript
{
    public function __construct(
        public readonly string $text,
        /** ISO-639-1 as the model reported it, when it reported one. */
        public readonly ?string $language = null,
        public readonly ?float $seconds = null,
        /** The real cost of this call, from the gateway's own header. Null means unknown. */
        public readonly ?string $cost = null,
        public readonly ?string $model = null,
        public readonly ?string $callId = null,
    ) {}

    /** Nothing audible. A silent recording is not a question, and must not be sent as one. */
    public function empty(): bool
    {
        return trim($this->text) === '';
    }
}
