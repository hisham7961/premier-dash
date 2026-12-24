<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use JsonSerializable;

/** One thing the board was told, frozen as it was told: what it says, how sure it is, of which days, and who may read it. */
final readonly class Fact implements JsonSerializable
{
    /**
     * @param  string  $key  lasting inside a packet: `figure.cash`, `law.BH`, `money.<option>`
     * @param  string  $section  which part of the packet it belongs to, so that a voice is given what it needs
     * @param  list<string>  $needs  permissions its reader has to hold
     * @param  string  $mark  over what it says. Another mark on the same key is another answer
     * @param  array<string, mixed>  $more  what an engine worked out beside it
     * @param  list<int>  $evidenceIds
     */
    public function __construct(
        public string $key,
        public string $section,
        public Said $said,
        public string $standing,
        public array $needs,
        public string $mark,
        public ?Metric $metric = null,
        public ?string $from = null,
        public ?string $to = null,
        public ?string $on = null,
        public ?string $severity = null,
        public array $evidenceIds = [],
        public ?string $link = null,
        public array $more = [],
    ) {}

    /** Over whatever makes an answer that answer. */
    public static function markOf(mixed ...$of): string
    {
        return hash('sha256', json_encode($of, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    public function isKnown(): bool
    {
        return in_array($this->standing, Standing::SAYS_SOMETHING, true) && ($this->metric === null || $this->metric->isAvailable());
    }

    /** @return array<string, mixed> */
    public function toKept(): array
    {
        return [...get_object_vars($this), 'said' => $this->said->toKept(), 'metric' => $this->metric?->toKept()];
    }

    /** @param  array<string, mixed>  $kept */
    public static function fromKept(array $kept): self
    {
        return new self(...[...$kept, 'said' => Said::fromKept($kept['said']), 'metric' => $kept['metric'] === null ? null : Metric::fromKept($kept['metric'])]);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'key' => $this->key, 'section' => $this->section, 'said' => $this->said, 'standing' => $this->standing, 'is_known' => $this->isKnown(),
            'figure' => $this->metric, 'from' => $this->from, 'to' => $this->to, 'on' => $this->on, 'severity' => $this->severity,
            'evidence_ids' => $this->evidenceIds, 'link' => $this->link, 'more' => $this->more === [] ? null : $this->more,
        ];
    }
}
