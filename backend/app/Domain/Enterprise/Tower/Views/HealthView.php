<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Tower\EnterpriseHealth;
use App\Domain\Enterprise\Tower\HealthTold;
use App\Domain\Enterprise\Tower\TowerMoved;
use App\Domain\Enterprise\Tower\TowerPages;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Beside;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Course;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\ScorePart;
use App\Models\LegalEntity;
use App\Models\StrategyScore;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * How a company does as a whole, by seven dimensions, each brought by whoever knows it. What does not fit the kind of
 * business is out, what is missing is named, and what counts twice is said. Several companies stand beside each other and
 * are never ranked: a trading house and a software house are not told apart by a number.
 */
final class HealthView implements View
{
    use OfTower;

    public const KEY = 'tower.health';

    /** So many days of it are drawn. */
    private const TREND_DAYS = 365;

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(
            self::KEY, 'tower', self::say('health.title'), self::say('health.about'), permissions: [], asks: ['D09.03', 'S12.1.3'],
            datasets: [...TowerMoved::DATASETS, 'orders', 'ad_days', 'charges', 'movements', 'parcels', 'service_checks', 'case_events'],
        );
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $told = [];

        foreach ($companies as $id => $one) {
            $told[$id] = self::inside($ask, $id, static fn (): ?HealthTold => app(EnterpriseHealth::class)->of($one, $ask->days, $ask->reader));
        }

        $known = array_filter($told);
        $gaps = array_values(array_map(static fn (int $id): Said => self::say('health.no_business', ['company' => self::whose($companies[$id])]), $known === [] ? [] : array_keys(array_diff_key($told, $known))));

        foreach ($known as $one) {
            $one->isWhole || $gaps[] = self::say('health.partly_closed', ['company' => self::whose($one->company)]);
        }

        return Building::for($ask)
            ->block('health', self::say('blocks.health'), static fn (): ?Figures => $known === [] ? null : new Figures('health', self::say('blocks.health'), array_values(array_map(self::tile(...), array_slice($known, 0, 6, true))), self::say('health.is')))
            ->block('dimensions', self::say('blocks.dimensions'), static fn (): ?Table => $known === [] ? null : self::dimensions($ask, $known))
            ->block('course', self::say('blocks.health_course'), static fn (): ?Course => count($known) === 1 ? self::course($ask, reset($known)) : null)
            ->block('parts', self::say('blocks.parts'), static fn (): ?Table => count($known) === 1 ? self::parts(reset($known)) : null)
            ->block('to_know', self::say('blocks.to_know'), static fn (): ?Sentences => self::toKnow($known, count($companies) > 1))
            ->block('unknown', self::say('blocks.health'), static fn (): ?Sentences => $known !== [] ? null : new Sentences('unknown', self::say('blocks.health'), array_values(array_map(
                static fn (LegalEntity $one): array => ['said' => self::say('health.no_business', ['company' => self::whose($one)]), 'tone' => Block::UNKNOWN, 'link' => '/strategy/profile?entity='.$one->id], $companies))))
            ->block('ways', self::say('blocks.ways'), static fn (): ?Leads => count($companies) !== 1 ? null : new Leads('ways', self::say('blocks.ways'), [
                ['key' => 'weights', 'title' => self::say('health.weights'), 'says' => self::say('health.weights_say'), 'link' => TowerPages::HOME.'/tower/weights?entity='.array_key_first($companies)],
            ]), P::STRATEGY_VIEW)
            ->answer(self::asked($ask), [...self::onlyBooks($ask), ...$gaps], self::say('health.method'), now()->toImmutable());
    }

    private static function tile(HealthTold $one): Tile
    {
        return new Tile('company-'.$one->company->id, self::whose($one->company), self::value($one->score->value), isMoreBetter: true, says: self::say('health.tile_says', ['kind' => self::say('health.kinds.'.substr($one->kind, strlen('tower.health.'))), 'coverage' => self::rounded($one->score->coverage)]));
    }

    /** @param  non-empty-array<int, HealthTold>  $known */
    private static function dimensions(Ask $ask, array $known): Table
    {
        $rows = [];

        foreach ($known as $id => $one) {
            foreach ($one->score->parts as $part) {
                /** @var ScorePart $part */
                $its = $one->dimensions[$part->key] ?? ['link' => null, 'as_of' => null, 'coverage' => null];
                $rows[] = self::row($part->key.'-'.$id, [
                    'dimension' => self::say('areas.'.$part->key), 'company' => self::whose($one->company), 'value' => self::value($part->value), 'weight' => Metric::ok(BigDecimal::of($part->weight)), 'missing' => $part->missing,
                    'known' => self::sentence([...$its['coverage'] === null ? [] : [self::say('health.covered', ['coverage' => self::rounded($its['coverage'])])], ...($its['doubts'] ?? []) === [] ? [] : [self::say('health.some_estimated')]]), 'day' => $its['as_of'] === null ? null : substr($its['as_of'], 0, 10),
                ], $its['link'] === null ? null : $its['link'].(str_contains($its['link'], '?') ? '&' : '?').'entity='.$id);
            }

            foreach ($one->out as $dimension) {
                $rows[] = self::row($dimension.'-'.$id, ['dimension' => self::say('areas.'.$dimension), 'company' => self::whose($one->company), 'value' => self::value(null), 'missing' => self::say('health.does_not_fit')]);
            }
        }

        $rows = array_map(static fn (array $row): array => [...$row, 'cells' => array_filter($row['cells'], static fn (mixed $cell): bool => $cell !== null)], $rows);

        return self::whole('dimensions', [self::column('dimension', isMain: true), self::ofWhom($ask), self::figures('value', true), self::figures('weight'), self::column('known'), self::column('missing'), self::column('day', Column::DAY)], $rows, self::say('health.dimensions_say'));
    }

    private static function course(Ask $ask, HealthTold $one): ?Course
    {
        $id = (int) $one->company->id;
        // Only days that were worked out by the same weights are one line.
        $kept = StrategyScore::query()->where('legal_entity_id', $id)->where('model', $one->kind)->whereNull('subject_id')->where('model_version', $one->score->modelVersion)
            ->where('worked_on', '>=', now()->subDays(self::TREND_DAYS)->toDateString())->orderBy('worked_on')->orderBy('id')->get(['worked_on', 'value'])->keyBy(static fn (StrategyScore $its): string => $its->worked_on->toDateString());

        return $kept->count() < 2 ? null : new Course('course', self::say('blocks.health_course'), 'day', $kept->keys()->all(), [['key' => 'health', 'title' => self::say('health.name'), 'values' => $kept->map(static fn (StrategyScore $its): Metric => self::value($its->value))->values()->all()]]);
    }

    /** What the dimensions without a score of their own were read from, part by part. */
    private static function parts(HealthTold $one): ?Table
    {
        $rows = [];

        foreach ($one->dimensions as $dimension => $its) {
            foreach ($its['score'] === null ? [] : $its['score']->parts as $part) {
                $rows[] = self::row($dimension.'-'.$part->key, array_filter([
                    'part' => $dimension === EnterpriseHealth::OPERATIONS ? Said::of('enterprise_ops.score.parts.'.$part->key) : self::say('health.parts.'.$dimension.'.'.$part->key), 'dimension' => self::say('areas.'.$dimension), 'value' => self::value($part->value),
                    'weight' => Metric::ok(BigDecimal::of($part->weight)), 'known' => $its['doubts'][$part->key] ?? null, 'missing' => $part->missing,
                ], static fn (mixed $cell): bool => $cell !== null));
            }
        }

        return self::whole('parts', [self::column('part', isMain: true), self::column('dimension'), self::figures('value', true), self::figures('weight'), self::column('known'), self::column('missing')], $rows, self::say('health.parts_say'));
    }

    /** @param  array<int, HealthTold>  $known */
    private static function toKnow(array $known, bool $areSeveral): ?Sentences
    {
        $said = [];

        foreach ($known as $one) {
            foreach ($one->score->blockers as $blocker) {
                $said[] = ['said' => $areSeveral ? self::say('of_company', ['company' => self::whose($one->company), 'said' => $blocker]) : $blocker, 'tone' => Block::ACT, 'link' => '/legal/control-tower?entity='.$one->company->id];
            }

            foreach ($areSeveral ? [] : $one->twice as $twice) {
                $said[] = ['said' => $twice, 'tone' => null, 'link' => null];
            }
        }

        array_any($known, static fn (HealthTold $one): bool => isset($one->dimensions[EnterpriseHealth::LAW])) && $said[] = ['said' => self::say('health.law_is_no_certificate'), 'tone' => null, 'link' => null];
        $areSeveral && $known !== [] && $said[] = ['said' => self::say('health.not_ranked'), 'tone' => null, 'link' => null];

        return $said === [] ? null : new Sentences('to_know', self::say('blocks.to_know'), $said);
    }

    private static function value(?string $value): Metric
    {
        return $value === null ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE) : Metric::ok((int) self::rounded($value));
    }

    private static function rounded(string $value): string
    {
        return (string) BigDecimal::of($value)->toScale(0, RoundingMode::HalfUp);
    }
}
