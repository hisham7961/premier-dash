<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Access\Book;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Rules\RatesForEntity;
use App\Domain\Legal\Rules\RuleName;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalTaxCredit;
use App\Models\LegalTaxPlaceFigure;
use Illuminate\Support\Collection;

/**
 * Where a profit is taxed, what an approved rule says of each place's part of it and of a profit another
 * country taxed as well, and what somebody has recorded for that or has still to record.
 *
 * Empty for a business in one place, whose profit nothing divides: there is then nothing to ask.
 */
final readonly class PlacesOfAProfit
{
    public function __construct(
        private DivisionInForce $divisions = new DivisionInForce,
        private RatesForEntity $rates = new RatesForEntity,
        private ReliefInForce $reliefs = new ReliefInForce,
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
        $divisions = [];

        foreach ($places->taxing as $place) {
            $divisions[(int) $place->id] = $this->divisions->for($entity, $place, $from, $to);
        }

        [$said, $needed] = $this->relief($entity, $places, $divisions, $from, $to);
        // Something recorded for a place the entity has since left is still on record for its period.
        $besides = Jurisdiction::query()->whereKey($recorded->keys()->merge(array_keys($needed))->unique()->diff($known)->all())->orderBy('code')->get()->all();
        $rows = [];
        $isAsked = false;

        foreach ([...$concerned, ...$besides] as $place) {
            $id = (int) $place->id;
            $rule = $divisions[$id] ?? null;
            $isAsked = $isAsked || $rule !== null || $places->isAbroad($place) || $places->besides($place) !== [] || $recorded->has($id);
            $rows[] = $this->row(
                $place, $rule, array_key_exists($id, $divisions), $places, $recorded->get($id) ?? new Collection, $said[$id] ?? [], $needed[$id] ?? [],
            );
        }

        return $isAsked ? $rows : [];
    }

    /**
     * What each place says of a profit another country taxed as well, and which countries it needs the profit of for that.
     *
     * @param  array<int, ProfitDivision|Metric|null>  $divisions  by the place that taxes
     * @return array{0: array<int, list<array{en: string, ar: string, is_open: bool}>>, 1: array<int, list<array{en: string, ar: string, is_open: bool}>>} by the place that says it, and by the country it is asked of
     */
    private function relief(LegalEntity $entity, ProfitTaxPlaces $places, array $divisions, string $from, string $to): array
    {
        $said = $needed = [];

        foreach ($places->taxing as $place) {
            $isOwnResult = ($divisions[(int) $place->id] ?? null) instanceof ProfitDivision && $divisions[(int) $place->id]->way === ProfitDivision::OWN_RESULT;

            foreach ($isOwnResult ? [] : DoubleTaxRelief::METHODS as $method) {
                $rule = $this->reliefs->for($entity, $place, $method, $from, $to);

                if ($rule instanceof Metric) {
                    $said[(int) $place->id][] = ['en' => (string) $rule->detail, 'ar' => (string) $rule->detailAr, 'is_open' => true];
                }

                if (! $rule instanceof DoubleTaxRelief) {
                    continue;
                }

                [$named, $namedAr] = RuleName::of($rule->rule);
                $says = $rule->inWords();
                $said[(int) $place->id][] = self::sentence('relief.by', ['says' => $says['en'], 'rule' => $named], ['says' => $says['ar'], 'rule' => $namedAr]);

                foreach ($this->countriesNeededBy($rule, $entity, $place, $places, $from, $to) as $country) {
                    $needed[$country][] = self::sentence(
                        'relief.needed', ['rule' => $named, 'place' => (string) $place->name], ['rule' => $namedAr, 'place' => (string) ($place->name_ar ?? $place->name)],
                    );
                }
            }
        }

        return [$said, $needed];
    }

    /**
     * The countries whose profit a rule cannot do without: those it leaves out, or measures a credit by.
     *
     * @return list<int>
     */
    private function countriesNeededBy(DoubleTaxRelief $rule, LegalEntity $entity, Jurisdiction $place, ProfitTaxPlaces $places, string $from, string $to): array
    {
        $isMeasured = $rule->isLimited && $rule->income === DoubleTaxRelief::AFTER_COSTS;
        $present = $rule->method === DoubleTaxRelief::EXEMPTION || ($isMeasured && $rule->reach === DoubleTaxRelief::ALL_COUNTRIES) ? array_map(
            static fn (Jurisdiction $one): int => (int) $one->id,
            array_filter($places->concerned(), static fn (Jurisdiction $one): bool => $one->level === 'country' && $one->country_code !== $place->country_code),
        ) : [];

        return array_values(array_unique([...$present, ...($isMeasured ? LegalTaxCredit::query()
            ->where('legal_entity_id', $entity->id)->where('jurisdiction_id', $place->id)->where('tax_type', TaxType::CORPORATE_INCOME)
            ->whereNotNull('taxed_in_id')->current()->overlapping($from, $to)->pluck('taxed_in_id')->map(intval(...))->all() : [])]));
    }

    /**
     * @param  Collection<int, LegalTaxPlaceFigure>  $recorded
     * @param  list<array{en: string, ar: string, is_open: bool}>  $said  what its own rules say of a profit another country taxed as well
     * @param  list<array{en: string, ar: string, is_open: bool}>  $needed  which rules of other places need the profit earned here
     * @return array<string, mixed>
     */
    private function row(Jurisdiction $place, ProfitDivision|Metric|null $rule, bool $taxes, ProfitTaxPlaces $places, Collection $recorded, array $said, array $needed): array
    {
        $asked = array_values(array_unique([...($rule instanceof ProfitDivision ? $rule->measures() : []), ...($needed === [] ? [] : [PlaceMeasure::PROFIT])]));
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
                || array_diff($asked, $recorded->pluck('measure')->all()) !== []
                || in_array(true, array_column($said, 'is_open'), true),
            // What becomes of a profit two countries tax, by this place's rules, and whose rule needs the profit earned here.
            'also' => [...$said, ...$needed],
            'figures' => $this->figures($asked, $recorded),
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

    /**
     * @param  array<string, string>  $with
     * @param  array<string, string>  $withAr
     * @return array{en: string, ar: string, is_open: bool}
     */
    private static function sentence(string $key, array $with, array $withAr): array
    {
        return ['en' => (string) __('legal_tax_places.'.$key, $with, 'en'), 'ar' => (string) __('legal_tax_places.'.$key, $withAr, 'ar'), 'is_open' => false];
    }

    /** @return array{en: string, ar: string} */
    private static function said(string $key): array
    {
        return ['en' => (string) __('legal_tax_places.no_rule.'.$key, locale: 'en'), 'ar' => (string) __('legal_tax_places.no_rule.'.$key, locale: 'ar')];
    }
}
