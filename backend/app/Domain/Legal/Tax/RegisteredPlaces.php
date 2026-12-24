<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityRegistration;
use Illuminate\Support\Collection;

/**
 * Where, outside its own country, an entity is registered for a tax over some days.
 *
 * Read from the register of registrations and from nowhere else: selling to a country is not being
 * registered there, and a number typed on a fiscal position in the books is no registration either.
 */
final class RegisteredPlaces
{
    /**
     * One that is applied for or suspended is left out, and so is one taken off the register with no day
     * given, because no day can be said to be inside it.
     *
     * @param  string  $tax  a tax on value added is looked for under both its names: what one country calls
     *                       VAT another calls GST
     * @return list<RegisteredPlace>
     */
    public static function abroad(LegalEntity $entity, string $tax, string $from, string $to): array
    {
        $home = self::homeOf($entity);
        $found = [];

        $names = in_array($tax, TaxType::VALUE_ADDED, true) ? TaxType::VALUE_ADDED : [$tax];
        $rows = app(LegalEntityContext::class)->once(
            'registrations of entity '.$entity->id.' for '.implode(',', $names),
            static fn (): Collection => LegalEntityRegistration::query()->with('jurisdiction')
                ->where('legal_entity_id', $entity->id)
                ->whereIn('tax_domain', $names)
                ->whereNotNull('jurisdiction_id')
                ->orderBy('jurisdiction_id')->orderBy('effective_from')->orderBy('id')
                ->get(),
        );

        foreach ($rows as $row) {
            $first = max($from, ($row->effective_from ?? $row->registered_on)?->toDateString() ?? $from);
            $last = min($to, $row->effective_to?->toDateString() ?? $to);

            if (! $row->jurisdiction instanceof Jurisdiction || strtoupper((string) $row->jurisdiction->country_code) === $home || $first > $last
                || in_array($row->status, ['pending', 'suspended'], true) || ($row->status !== 'active' && $row->effective_to === null)) {
                continue;
            }

            $held = $found[(int) $row->jurisdiction_id] ?? null;
            $found[(int) $row->jurisdiction_id] = [
                'place' => $row->jurisdiction,
                'from' => min($first, $held['from'] ?? $first),
                'to' => max($last, $held['to'] ?? $last),
                'registrations' => [...$held['registrations'] ?? [], [
                    'id' => (int) $row->id,
                    'from' => ($row->effective_from ?? $row->registered_on)?->toDateString(),
                    'to' => $row->effective_to?->toDateString(),
                ]],
            ];
        }

        $countries = array_count_values(array_map(static fn (array $one): string => strtoupper((string) $one['place']->country_code), $found));

        return array_values(array_map(static fn (array $one): RegisteredPlace => new RegisteredPlace(
            $one['place'], $tax, $one['from'], $one['to'], self::currencyOf($one['place']),
            $countries[strtoupper((string) $one['place']->country_code)] > 1,
            $one['registrations'],
        ), $found));
    }

    /** @return list<int> their numbers, for a list that leaves to each place what is its own */
    public static function idsAbroad(LegalEntity $entity, string $tax, string $from, string $to): array
    {
        return array_map(static fn (RegisteredPlace $place): int => $place->id(), self::abroad($entity, $tax, $from, $to));
    }

    /**
     * The registered place a form or a balance of this place is about: itself, or the one registration in
     * its country where the authority registers a business for the whole of it.
     *
     * @param  list<RegisteredPlace>  $places
     */
    public static function holding(array $places, Jurisdiction $place): ?RegisteredPlace
    {
        $inTheCountry = [];

        foreach ($places as $one) {
            if ($one->id() === (int) $place->id) {
                return $one;
            }

            if ($one->country() === strtoupper((string) $place->country_code)) {
                $inTheCountry[] = $one;
            }
        }

        return count($inTheCountry) === 1 ? $inTheCountry[0] : null;
    }

    /** Why a figure for this place is not given where no registration there is on record. */
    public static function whyNone(Jurisdiction $place): Metric
    {
        return Metric::missing(
            Unavailable::NO_REGISTRATION_ON_RECORD,
            'No registration for this tax in '.$place->name.' is on record for these days, so what falls under it is not worked out. Nothing here says the business is not registered there.',
            'لا يوجد في السجل تسجيل لهذه الضريبة في '.($place->name_ar ?? $place->name).' لهذه الأيام، فلا يُحتسب ما يخضع لها. ولا شيء هنا يقول إن المنشأة غير مسجَّلة هناك.',
        );
    }

    /**
     * The country by whose law the entity's own working is made: that of its seat, and the one typed for it
     * where no seat is on record. Nothing keeps the two alike, and its own country is never one abroad.
     */
    public static function homeOf(LegalEntity $entity): string
    {
        return strtoupper(trim((string) ($entity->loadMissing('jurisdiction')->jurisdiction?->country_code ?: $entity->country_code)));
    }

    /** The currency of the place, or of the country it is a part of. */
    private static function currencyOf(Jurisdiction $place): ?string
    {
        foreach ($place->lineage() as $one) {
            if ((string) $one->currency_code !== '') {
                return strtoupper((string) $one->currency_code);
            }
        }

        return null;
    }
}
