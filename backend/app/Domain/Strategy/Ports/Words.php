<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

/** What a model wrote about something that was finished without it. It adds no figure and no fact. */
final readonly class Words
{
    public function __construct(
        public string $text,
        public string $language,
        public string $model,
        public string $provider,
        public \DateTimeImmutable $writtenAt,
    ) {}
}
