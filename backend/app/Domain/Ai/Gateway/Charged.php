<?php

declare(strict_types=1);

namespace App\Domain\Ai\Gateway;

/**
 * What is known of the price of a request that left and brought no answer back.
 *
 * Everything can be missing, and a missing cost is unknown and never nought: the provider may have
 * worked on it for a minute before we stopped waiting.
 */
final class Charged
{
    public function __construct(
        public readonly ?string $cost = null,
        public readonly ?int $promptTokens = null,
        public readonly ?int $completionTokens = null,
        public readonly ?string $callId = null,
    ) {}
}
