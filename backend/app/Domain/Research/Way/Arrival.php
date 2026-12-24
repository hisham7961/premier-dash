<?php

declare(strict_types=1);

namespace App\Domain\Research\Way;

/** What a request brought: the last answer of a site, or why there is none. */
final readonly class Arrival
{
    /**
     * @param  array{string, string}|null  $no  state and reason where nothing was brought that may be read
     * @param  array<string, string>  $headers  by their names in small letters
     */
    public function __construct(
        public Address $address,
        public ?array $no,
        public int $status = 0,
        public string $body = '',
        public array $headers = [],
        public int $hops = 0,
        public int $bytes = 0,
        public int $milliseconds = 0,
        /** Whether nothing of it was still on its way when it was handed over. */
        public bool $isWhole = true,
        /** Until when the certificate of the site holds, where it was the site that showed one. */
        public ?\DateTimeImmutable $certificateUntil = null,
    ) {}

    public function header(string $name): string
    {
        return $this->headers[$name] ?? '';
    }

    /** How long the site asked us to stay away, in seconds. */
    public function wait(): ?int
    {
        $said = $this->header('retry-after');
        $at = $said === '' || ctype_digit($said) ? false : strtotime($said);

        return match (true) {
            ctype_digit($said) => (int) min(86_400, (float) $said),
            $at !== false => max(0, $at - now()->getTimestamp()),
            default => null,
        };
    }
}
