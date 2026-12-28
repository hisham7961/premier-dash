<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Authority;

/** Who is believed for a fact over some days, and since which decision. The usual ones are told as such. */
final readonly class Speaks
{
    /**
     * @param  ?string  $from  empty is since ever
     * @param  ?string  $to  the last day, empty is until something else is decided
     * @param  list<int>  $sources
     * @param  list<int>  $accounts  accounts of the mirror whose books are believed
     * @param  ?int  $version  none where nobody decided
     */
    public function __construct(
        public int $company,
        public string $fact,
        public ?string $from,
        public ?string $to,
        public array $sources,
        public array $accounts = [],
        public ?int $version = null,
        public ?int $approvedBy = null,
        public ?string $approvedAt = null,
        public ?int $authority = null,
    ) {}

    public function isApproved(): bool
    {
        return $this->version !== null;
    }

    /** The same decision for some of its days. */
    public function between(?string $from, ?string $to): self
    {
        return new self($this->company, $this->fact, $from, $to, $this->sources, $this->accounts, $this->version, $this->approvedBy, $this->approvedAt, $this->authority);
    }

    public function holdsOn(string $day): bool
    {
        return ($this->from === null || $this->from <= $day) && ($this->to === null || $day <= $this->to);
    }

    /** @return list<string> `source:12` or `odoo:3` */
    public function origins(): array
    {
        return [...array_map(static fn (int $one): string => 'source:'.$one, $this->sources), ...array_map(static fn (int $one): string => 'odoo:'.$one, $this->accounts)];
    }
}
