<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use App\Domain\Analytics\Support\BusinessTime;
use Brick\Math\BigDecimal;

/** What lies of an article, and of a lot of it, in one store, as one origin counts it on one day. */
final readonly class Lying
{
    /** Kinds of store whose goods can be sold from. */
    public const SELLS = ['own', 'carrier', 'marketplace', 'shop'];

    /**
     * @param  string  $origin  `source:12` or `odoo:3`
     * @param  string  $store  `<origin>/<number of the store>`
     * @param  string  $article  one for all origins where a link says so
     * @param  ?string  $free  what is neither reserved nor damaged, as the origin tells it; what of it can be sold is `sellable()`
     * @param  string  $on  the day of this count: each store has its own
     * @param  bool  $isSecond  the same goods are counted by whoever is believed: this count stands beside it and is never added
     * @param  bool  $isDoubted  somebody has doubts about its lot, and nothing of it is proposed
     * @param  ?string  $apartFrom  the article it would be, where its unit is told and nobody knows how many of the article's own it holds: it is never added to that one, compared with it or valued as it
     */
    public function __construct(
        public int $company, public string $origin, public string $originName, public string $store, public string $storeName, public string $storeKind,
        public string $article, public ?int $thing, public ?int $book, public string $name, public ?string $sku, public ?string $lot, public ?string $expiresOn,
        public string $onHand, public ?string $free, public ?string $reserved, public ?string $damaged, public ?string $coming, public ?string $unit,
        public ?string $value, public ?string $currency, public string $on, public bool $isSecond = false, public bool $isDoubted = false, public ?string $apartFrom = null,
    ) {}

    public function isOfTheBooks(): bool
    {
        return str_starts_with($this->origin, 'odoo:');
    }

    public function isSold(): bool
    {
        return in_array($this->storeKind, self::SELLS, true) && ! $this->isSecond;
    }

    public function isApart(): bool
    {
        return $this->apartFrom !== null;
    }

    /** On its last day it is still good. */
    public function isOver(): bool
    {
        return $this->expiresOn !== null && $this->expiresOn < BusinessTime::today()->toDateString();
    }

    /** Whether the count says what was there and no longer what is. */
    public function isOld(): bool
    {
        return $this->on < BusinessTime::today()->subDays(Stock::HOLDS_FOR)->toDateString();
    }

    /** What of it can be sold: nothing that is over its day or under doubt, else what is free. Null where nobody tells what is free. */
    public function sellable(): ?string
    {
        return $this->isOver() || $this->isDoubted ? '0' : $this->free;
    }

    /** The same where all that lies there is taken for free as long as nobody says what is reserved. */
    public function atMostSellable(): BigDecimal
    {
        return BigDecimal::of($this->sellable() ?? $this->onHand);
    }

    /** @param  array<string, mixed>  $but */
    public function with(array $but): self
    {
        return new self(...[...get_object_vars($this), ...$but]);
    }
}
