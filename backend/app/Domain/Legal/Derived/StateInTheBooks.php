<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Legal\Tax\SalesTaxByPlace;
use App\Domain\Legal\Tax\SoldTo;
use App\Domain\Support\ReadOnce;
use App\Models\Jurisdiction;

/**
 * A state, an emirate or a governorate of the register of places, as the address of a customer names
 * it. Found by its whole name, the way the tax a state charges is.
 */
final readonly class StateInTheBooks
{
    /** @param  list<string>  $names */
    private function __construct(public string $code, public string $country, private array $names) {}

    /** Null where the register has no such place, or where it is one that no address states. */
    public static function of(string $code): ?self
    {
        $place = self::onTheRegister($code);

        if ($place === null) {
            return null;
        }

        $country = strtoupper((string) $place->country_code);
        $sold = app(SalesTaxByPlace::class)->madeTo($place, $country);

        return $sold->part === SoldTo::STATE ? new self((string) $place->code, $country, $sold->names) : null;
    }

    /**
     * What it is called, or its code where the register has no such place.
     *
     * @return array{en: string, ar: string}
     */
    public static function called(string $code): array
    {
        return self::said(once(static fn (): ?Jurisdiction => self::onTheRegister($code)), $code);
    }

    /**
     * Every one on the register, to be chosen from.
     *
     * @return list<array{code: string, en: string, ar: string, country: string}>
     */
    public static function offered(): array
    {
        return Jurisdiction::query()
            ->whereIn('level', SalesTaxByPlace::levelsNamedBy(SoldTo::STATE))
            ->orderBy('country_code')->orderBy('name')
            ->get(['id', 'code', 'name', 'name_ar', 'country_code'])
            ->map(static fn (Jurisdiction $place): array => [
                'code' => (string) $place->code,
                ...self::said($place, (string) $place->code),
                'country' => strtoupper((string) $place->country_code),
            ])->values()->all();
    }

    /** @param  string  $state  as the address has it */
    public function is(string $state): bool
    {
        return in_array(SoldTo::written($state), $this->names, true);
    }

    /** @return array{en: string, ar: string} */
    private static function said(?Jurisdiction $place, string $code): array
    {
        return ['en' => (string) ($place->name ?? $code), 'ar' => (string) ($place->name_ar ?? $place->name ?? $code)];
    }

    private static function onTheRegister(string $code): ?Jurisdiction
    {
        $code = mb_strtoupper(trim($code));

        return ReadOnce::of('the place '.$code, static fn (): ?Jurisdiction => Jurisdiction::query()->where('code', $code)->first());
    }
}
