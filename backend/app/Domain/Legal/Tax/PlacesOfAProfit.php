<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Access\Book;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Rules\RatesForEntity;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalTaxPlaceFigure;
use Illuminate\Support\Collection;

/**
 * Where a profit is taxed, what an approved rule says of each place's part of it, and what somebody
 * has recorded for that or has still to record.
 *
 * Empty for a business in one place, whose profit nothing divides: there is then nothing to ask.
 */
final readonly class PlacesOfAProfit
{
    public function __construct(
        private DivisionInForce $divisions = new DivisionInForce,
        private RatesForEntity $rates = new RatesForEntity,
    ) {}

    /** @return list<array<string, mixed>> */
    public function of(LegalEntity $entity, Book $book, string $from, string $to): array
    {
        if ($entity->jurisdiction_id === null) {
            return [];
        }

        $places = ProfitTaxPlaces::of($entity, $to, $this->rates);
        $recorded = PlaceFigures::standing($entity, $book, $from, $to)->groupBy('jurisdiction_id');
        $concerned = $places->concerned();
        $known = array_map(static fn (Jurisdiction $place): int => (int) $place->id, $concerned);
        // Something recorded for a place the entity has since left is still on record for its period.
        $besides = Jurisdiction::query()->whereKey($recorded->keys()->diff($known)->all())->orderBy('code')->get()->all();
        $rows = [];
        $isAsked = false;

        foreach ([...$concerned, ...$besides] as $place) {
            $taxes = in_array((int) $place->id, $places->ids(), true);
            $rule = $taxes ? $this->divisions->for($entity, $place, $from, $to) : null;
            $isAsked = $isAsked || $rule !== null || $places->isAbroad($place) || $places->besides($place) !== [] || $recorded->has((int) $place->id);
            $rows[] = $this->row($place, $rule, $taxes, $places, $recorded->get((int) $place->id) ?? new Collection);
        }

        return $isAsked ? $rows : [];
    }

    /**
     * @param  Collection<int, LegalTaxPlaceFigure>  $recorded
     * @return array<string, mixed>
     */
    private function row(Jurisdiction $place, ProfitDivision|Metric|null $rule, bool $taxes, ProfitTaxPlaces $places, Collection $recorded): array
    {
        $why = $rule instanceof ProfitDivision ? null : match (true) {
            $rule instanceof Metric => ['en' => (string) $rule->detail, 'ar' => (string) $rule->detailAr],
            ! $taxes => self::said('taxes_nothing'),
            $places->isAbroad($place) => self::said('abroad'),
            $places->besides($place) !== [] => self::said('one_of_several'),
            default => self::said('taxes_the_whole'),
        };

        return [
            'id' => (int) $place->id,
            'name' => (string) $place->name,
            'name_ar' => (string) ($place->name_ar ?? $place->name),
            'rule' => ! $rule instanceof ProfitDivision ? null : [
                'title' => $rule->rule['title'], 'title_ar' => $rule->rule['title_ar'], 'version_id' => $rule->rule['version_id'],
                'says' => $rule->inWords(), 'counts' => $rule->counts,
            ],
            'why' => $why['en'] ?? null,
            'why_ar' => $why['ar'] ?? null,
            // Whether something is missing before anybody can say what is taxed here. That nobody has
            // decided how a profit is divided is as open as a figure nobody recorded.
            'is_open' => $rule instanceof Metric
                || ($rule === null && $taxes && ($places->isAbroad($place) || $places->besides($place) !== []))
                || ($rule instanceof ProfitDivision && array_diff($rule->measures(), $recorded->pluck('measure')->all()) !== []),
            'figures' => $this->figures($rule instanceof ProfitDivision ? $rule->measures() : [], $recorded),
        ];
    }

    /**
     * What the rule asks for first, each with what was recorded or nothing, and then what was recorded besides.
     *
     * @param  list<string>  $asked
     * @param  Collection<int, LegalTaxPlaceFigure>  $recorded
     * @return list<array<string, mixed>>
     */
    private function figures(array $asked, Collection $recorded): array
    {
        $byMeasure = $recorded->keyBy('measure');
        $measures = [...$asked, ...array_values(array_diff($byMeasure->keys()->all(), $asked))];

        return array_map(static function (string $measure) use ($asked, $byMeasure): array {
            /** @var ?LegalTaxPlaceFigure $row */
            $row = $byMeasure->get($measure);

            return [
                'measure' => $measure,
                'asked' => in_array($measure, $asked, true),
                'id' => $row === null ? null : (int) $row->id,
                'here' => $row?->plain('here'),
                'everywhere' => $row?->plain('everywhere'),
                'currency' => $row?->currency_code,
                'basis' => $row?->basis,
                'recorded_by' => $row?->recorder?->name,
                'recorded_at' => $row?->recorded_at?->toIso8601String(),
            ];
        }, $measures);
    }

    /** @return array{en: string, ar: string} */
    private static function said(string $key): array
    {
        return ['en' => (string) __('legal_tax_places.no_rule.'.$key, locale: 'en'), 'ar' => (string) __('legal_tax_places.no_rule.'.$key, locale: 'ar')];
    }
}
