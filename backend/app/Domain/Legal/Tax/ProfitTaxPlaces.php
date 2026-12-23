<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\Rules\RatesForEntity;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;

/**
 * The places that tax an entity's profit under an approved rule, and how much of it each may tax.
 *
 * A country and a state inside it may each charge a tax on the same profit. They are two taxes owed
 * to two authorities, each with its own rate, adjustments, losses and credits, so each is worked out
 * by itself and the two are never added together.
 */
final readonly class ProfitTaxPlaces
{
    /**
     * @param  list<Jurisdiction>  $taxing  the entity's own country first, then its parts, then others
     * @param  list<Jurisdiction>  $present  everywhere it is, whether or not a rule taxes profit there
     */
    private function __construct(public array $taxing, private array $present, private string $home) {}

    public static function of(LegalEntity $entity, string $on, RatesForEntity $rates = new RatesForEntity): self
    {
        $home = (string) Jurisdiction::query()->whereKey($entity->jurisdiction_id)->value('country_code');
        $present = Jurisdiction::query()
            ->whereKey(EntityJurisdictions::idsOn($entity, $on))
            ->get()
            ->sortBy(static fn (Jurisdiction $place): array => [
                $place->country_code === $home ? 0 : 1, (string) $place->country_code, $place->level === 'country' ? 0 : 1, (string) $place->code,
            ])
            ->values()->all();

        return new self(
            array_values(array_filter(
                $present,
                static fn (Jurisdiction $place): bool => $rates->all($entity, (int) $place->id, $on, TaxType::CORPORATE_INCOME, null) !== [],
            )),
            $present,
            $home,
        );
    }

    /** @return list<int> */
    public function ids(): array
    {
        return array_map(static fn (Jurisdiction $place): int => (int) $place->id, $this->taxing);
    }

    /**
     * Every place whose part of the profit may be asked about: those that tax it, and each other country
     * the entity is in, where a profit can be earned whether or not a rule here taxes it.
     *
     * @return list<Jurisdiction>
     */
    public function concerned(): array
    {
        return [...$this->taxing, ...array_values(array_filter(
            $this->present,
            fn (Jurisdiction $place): bool => $this->isAbroad($place) && $place->level === 'country' && ! in_array((int) $place->id, $this->ids(), true),
        ))];
    }

    public function isAbroad(Jurisdiction $place): bool
    {
        return $place->country_code !== $this->home;
    }

    /**
     * The profit one of them taxes where no approved rule divides it, or why how much of it belongs there is not known.
     *
     * The whole of it in the entity's own country, and in the one part of that country it is in. Where
     * it is in several parts, or in another country, the law divides the profit between them, and
     * {@see DivisionInForce} is asked first whether an approved rule says how.
     */
    public function shareOf(Metric $profit, Jurisdiction $place): Metric
    {
        if ($this->isAbroad($place)) {
            return Metric::unavailable(
                Unavailable::NOBODY_RECORDED_IT,
                'How much of the profit was earned in '.$place->name.' is not on record. The books hold one profit for the whole business.',
                [],
                'لا يوجد في السجل كم من الربح تحقّق في '.($place->name_ar ?? $place->name).'، فالدفاتر تحمل ربحاً واحداً للمنشأة كلها.',
            );
        }

        $besides = $this->besides($place);

        return $besides === [] ? $profit : Metric::unavailable(
            Unavailable::RULES_DO_NOT_SETTLE_IT,
            'This entity is also in '.implode(', ', array_map(static fn (Jurisdiction $one): string => (string) $one->name, $besides)).', and no approved rule says how its profit is divided between these places.',
            [],
            'هذا الكيان موجود أيضاً في '.implode('، ', array_map(static fn (Jurisdiction $one): string => (string) ($one->name_ar ?? $one->name), $besides)).'، ولا توجد قاعدة معتمدة تبيّن كيف يُقسَّم ربحه بين هذه الأماكن.',
        );
    }

    /** @return list<Jurisdiction> the other parts of its country the entity is in, for a place that is a part itself */
    public function besides(Jurisdiction $place): array
    {
        return $place->level === 'country' ? [] : array_values(array_filter(
            $this->present,
            fn (Jurisdiction $other): bool => $other->country_code === $this->home && $other->level !== 'country'
                && ! $this->holds($place, $other) && ! $this->holds($other, $place),
        ));
    }

    /** Whether one place is the other or lies above it. Everywhere the entity is brings what is above it. */
    private function holds(Jurisdiction $above, Jurisdiction $below): bool
    {
        $over = array_column(array_map(static fn (Jurisdiction $one): array => [(int) $one->id, (int) $one->parent_id], $this->present), 1, 0);

        for ($id = (int) $below->id; $id !== 0; $id = $over[$id] ?? 0) {
            if ($id === (int) $above->id) {
                return true;
            }
        }

        return false;
    }
}
