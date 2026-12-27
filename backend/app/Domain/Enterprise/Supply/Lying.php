<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

/** What lies of an article, and of a lot of it, in one store, as one origin counts it on one day. */
final readonly class Lying
{
    /** Kinds of store whose goods can be sold from. */
    public const SELLS = ['own', 'carrier', 'marketplace', 'shop'];

    /**
     * @param  string  $origin  `source:12` or `odoo:3`
     * @param  string  $store  `<origin>/<number of the store>`
     * @param  string  $article  one for all origins where a link says so
     * @param  bool  $isSecond  the same goods are counted by whoever is believed: this count stands beside it and is never added
     */
    public function __construct(
        public int $company, public string $origin, public string $originName, public string $store, public string $storeName, public string $storeKind,
        public string $article, public ?int $thing, public ?int $book, public string $name, public ?string $sku, public ?string $lot, public ?string $expiresOn,
        public string $onHand, public ?string $free, public ?string $reserved, public ?string $damaged, public ?string $coming, public ?string $unit,
        public ?string $value, public ?string $currency, public string $on, public bool $isSecond = false,
    ) {}

    public function isOfTheBooks(): bool
    {
        return str_starts_with($this->origin, 'odoo:');
    }

    public function isSold(): bool
    {
        return in_array($this->storeKind, self::SELLS, true) && ! $this->isSecond;
    }

    public function asSecond(): self
    {
        return new self(...[...get_object_vars($this), 'isSecond' => true]);
    }
}
