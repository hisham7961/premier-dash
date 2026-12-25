<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Strategy\Said;
use App\Models\Jurisdiction;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Locale;

/**
 * PlaceBook as the register of jurisdictions has them. The center keeps no list of its own: a country that is not on the
 * register yet has only the name the language data gives it, and says that nothing is on record about its law.
 */
final class PlaceBook
{
    /** @var Collection<string, Jurisdiction>|null */
    private ?Collection $countries = null;

    public static function isACountry(mixed $code): bool
    {
        return is_string($code) && preg_match('/^[A-Z]{2}$/', $code) === 1 && ! in_array(Locale::getDisplayRegion('-'.$code, 'en'), ['', $code, 'Unknown Region'], true);
    }

    /** @return Collection<string, Jurisdiction> the countries of the register that are in use, by their two letters */
    public function countries(): Collection
    {
        return $this->countries ??= Jurisdiction::query()->inUse()->with('parent')->where('level', 'country')->orderBy('name')->get()->keyBy('country_code');
    }

    /**
     * As the register has it, else as the languages know it. Where neither does it is told by its two
     * letters, and that it has no name yet, so that nobody takes the letters for one.
     *
     * @return array{en: string, ar: string}
     */
    public function name(string $country): array
    {
        $place = $this->countries()->get($country);
        $in = static function (?string $kept, string $language) use ($country): string {
            $known = trim((string) $kept) !== '' ? trim((string) $kept) : trim((string) Locale::getDisplayRegion('-'.$country, $language));

            return in_array($known, ['', $country, 'Unknown Region', 'منطقة غير معروفة'], true) ? Said::of('strategy_markets.no_name_yet', ['code' => $country])->in($language) : $known;
        };

        return ['en' => $in($place?->name, 'en'), 'ar' => $in($place?->name_ar, 'ar')];
    }

    /** The region it belongs to on the register: a bloc of countries, where it has one. */
    public function region(string $country): ?Jurisdiction
    {
        $above = $this->countries()->get($country)?->parent;

        return $above?->level === 'economic_bloc' ? $above : null;
    }

    public function currency(string $country): ?string
    {
        return $this->countries()->get($country)?->currency_code;
    }

    /** @return list<string> the other countries of the same region */
    public function besideIn(string $country): array
    {
        $region = $this->region($country);

        return $region === null ? [] : $this->countries()->filter(static fn (Jurisdiction $one): bool => $one->parent_id === $region->id && $one->country_code !== $country)->keys()->all();
    }

    /** @return list<Jurisdiction> parts of a country that are on the register, or of every country */
    public function partsOf(?string $country): array
    {
        return Jurisdiction::query()->inUse()->when($country !== null, static fn (Builder $query): Builder => $query->where('country_code', $country))->whereNotIn('level', ['country', 'federal', 'economic_bloc'])->orderBy('name')->get()->all();
    }

    /** @return array{code: string, name: string, name_ar: string, region: array{code: string, name: string, name_ar: string}|null, currency: string|null, is_on_register: bool} */
    public function told(string $country): array
    {
        $name = $this->name($country);
        $region = $this->region($country);

        return [
            'code' => $country, 'name' => $name['en'], 'name_ar' => $name['ar'], 'currency' => $this->currency($country), 'is_on_register' => $this->countries()->has($country),
            'region' => $region === null ? null : ['code' => $region->code, 'name' => $region->name, 'name_ar' => $region->name_ar ?? $region->name],
        ];
    }
}
