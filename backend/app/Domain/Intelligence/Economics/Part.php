<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Economics;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;

/** One cost that is taken off a sale, and how it is known. */
final readonly class Part
{
    /** Told for this very thing: the fee on this payment. */
    public const KNOWN = 'known';

    /** A share of a cost of several things, divided by a driver somebody approved. */
    public const ALLOCATED = 'allocated';

    /** What somebody expects it to be. */
    public const ASSUMED = 'assumed';

    /** It exists and nobody told it. */
    public const MISSING = 'missing';

    /** Told of some of the things it belongs to, and of the others not. */
    public const PARTLY = 'partly';

    /**
     * @param  string  $key  `goods`, `payment_fee`, `delivery`, `advertising`, …
     * @param  ?Metric  $why  for a missing one: why there is no amount
     * @param  ?string  $basis  the driver or the assumption with its version, for whoever checks it
     */
    private function __construct(public string $key, public string $en, public string $ar, public string $standing, public ?Money $amount, public ?Metric $why = null, public ?string $basis = null, public ?string $basisAr = null, public ?array $untold = null) {}

    public static function known(string $key, string $en, string $ar, Money $amount): self
    {
        return new self($key, $en, $ar, self::KNOWN, $amount);
    }

    public static function allocated(string $key, string $en, string $ar, Money $amount, string $basis): self
    {
        return new self($key, $en, $ar, self::ALLOCATED, $amount, basis: $basis);
    }

    public static function assumed(string $key, string $en, string $ar, Money $amount, string $basis): self
    {
        return new self($key, $en, $ar, self::ASSUMED, $amount, basis: $basis);
    }

    public static function missing(string $key, string $en, string $ar, ?Metric $why = null): self
    {
        return new self($key, $en, $ar, self::MISSING, null, $why);
    }

    /** Told of some of the things and of others not: the amount is that of the ones it is told of, and nobody knows the rest. */
    public static function partly(string $key, string $en, string $ar, Money $amount, int $untold, int $of, string $basis, ?string $basisAr = null): self
    {
        return new self($key, $en, $ar, self::PARTLY, $amount, basis: $basis, basisAr: $basisAr, untold: ['n' => $untold, 'of' => $of]);
    }

    /** Something of it is still to come off that nobody told. */
    public function isOpen(): bool
    {
        return $this->standing === self::MISSING || $this->standing === self::PARTLY;
    }

    /** What a figure told: an amount that is sure is known, one that is not is assumed, and none is missing. */
    public static function from(string $key, string $en, string $ar, Metric $figure): self
    {
        $amount = $figure->money();

        return match (true) {
            ! $figure->isAvailable() || $amount === null => self::missing($key, $en, $ar, $figure),
            isset($figure->meta['of_some']) => self::partly($key, $en, $ar, $amount, $figure->meta['of_some']['n'], $figure->meta['of_some']['of'], (string) $figure->basisIn('en'), $figure->basisIn('ar')),
            $figure->isEstimated() => new self($key, $en, $ar, self::ASSUMED, $amount, basis: (string) $figure->basisIn('en'), basisAr: $figure->basisIn('ar')),
            default => self::known($key, $en, $ar, $amount),
        };
    }

    /** @return array<string, mixed> */
    public function told(): array
    {
        return ['key' => $this->key, 'name' => $this->en, 'name_ar' => $this->ar, 'standing' => $this->standing, 'amount' => $this->amount === null ? ($this->why ?? null) : Metric::ok($this->amount), 'basis' => $this->basis, 'untold' => $this->untold];
    }
}
