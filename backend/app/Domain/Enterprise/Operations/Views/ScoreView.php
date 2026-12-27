<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Operations\OperationalScore;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use Brick\Math\BigDecimal;

/**
 * How well the work runs, by the kind of business. Each part stands with its weight and what it adds. A part nobody knows
 * takes its weight out of what is covered, and with too little known there is no score. Companies have no order here.
 */
final readonly class ScoreView implements View
{
    use OfWork;

    public const KEY = 'operations.score';

    public function __construct(private OperationalScore $score) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'excellence', self::say('score.title'), self::say('score.about'), [P::ENTERPRISE_VIEW_OPERATIONS], ['D08.13', 'S11.1.3', 'S11.1.5'], [...self::RESTS, 'service_checks']);
    }

    public function answer(Ask $ask): Answer
    {
        [$companies, $found] = [self::companies($ask), []];

        foreach ($companies as $id => $company) {
            $found[$id] = $this->score->of($company, $ask->days, $ask->reader);
        }

        $before = $ask->isAboutOne() && $ask->against !== null ? $this->score->of(reset($companies), $ask->against, $ask->reader) : null;
        $building = Building::for($ask)->block('score', self::say('blocks.score'), static fn (): Figures|Table|null => self::scores($ask, $companies, $found, $before));

        foreach ($found as $id => $its) {
            $its === null || $building->block('parts-'.$id, self::whose($companies[$id]), static fn (): ?Table => self::parts('parts-'.$id, $companies[$id], $its, $before));
        }

        return $building->block('not_scored', self::say('blocks.not_scored'), static fn (): ?Sentences => self::notScored($companies, $found))
            ->answer(self::coverage($ask, [...self::RESTS, 'service_checks']), self::gaps($ask, self::looks($ask)), self::say('score.method'));
    }

    private static function value(?array $its): Metric
    {
        return $its === null || $its['score']->value === null
            ? Metric::missing(Unavailable::DATA_NOT_AVAILABLE, (string) __('enterprise_ops.score.too_little', [], 'en'), (string) __('enterprise_ops.score.too_little', [], 'ar'))
            : Metric::ok(BigDecimal::of($its['score']->value));
    }

    private static function percent(string $value): Metric
    {
        return Metric::ok(BigDecimal::of($value), ['unit' => 'percent']);
    }

    private static function scores(Ask $ask, array $companies, array $found, ?array $before): Figures|Table|null
    {
        $found = array_filter($found);

        if ($found === []) {
            return null;
        }

        if ($ask->isAboutOne()) {
            $its = reset($found);

            return new Figures('score', self::say('blocks.score'), [
                new Tile('score', self::say($its['name']), self::value($its), $before === null ? null : self::value($before), isMoreBetter: true, says: self::say('score.out_of')),
                new Tile('covered', self::say('tiles.covered'), self::percent($its['score']->coverage), says: self::say('tiles.covered_says')),
                new Tile('version', self::say('tiles.version'), self::count($its['version']), says: self::say('tiles.version_says')),
            ], self::say('score.says'));
        }

        // In the order they were asked for, and with the kind of business beside each: it is no list of who is best.
        return self::whole('score', [self::column('company', isMain: true), self::column('kind_of_business', isMain: true), self::figures('score', true), self::figures('covered')], array_map(static fn (int $id): array => self::row('company-'.$id, [
            'company' => self::whose($companies[$id]), 'kind_of_business' => self::say($found[$id]['name']), 'score' => self::value($found[$id]), 'covered' => self::percent($found[$id]['score']->coverage),
        ], self::view('score', $id)), array_keys($found)), self::say('score.no_order'));
    }

    private static function parts(string $key, mixed $company, array $its, ?array $before): ?Table
    {
        $rows = array_map(static fn (mixed $one): array => self::row($one->key, [
            'part' => self::say('score.parts.'.$one->key), 'value' => $its['figures'][$one->key], 'before' => $before['figures'][$one->key] ?? null, 'weight' => Metric::ok(BigDecimal::of($one->weight)), 'adds' => $one->contribution === null ? null : Metric::ok(BigDecimal::of($one->contribution)),
            'rests_on' => self::say('score.rests_on.'.$one->key),
        ], tone: $one->value === null ? Block::UNKNOWN : null), $its['score']->parts);

        return new Table($key, self::whose($company), array_values(array_filter([self::column('part', isMain: true), self::figures('value', true), $before === null ? null : self::figures('before'), self::figures('weight'), self::figures('adds', true), self::column('rests_on')])), $rows, all: count($rows), says: self::say('score.parts_says'));
    }

    private static function notScored(array $companies, array $found): ?Sentences
    {
        $said = array_map(static fn (int $id): array => ['said' => self::say('score.kind_untold', ['company' => self::whose($companies[$id])]), 'tone' => Block::UNKNOWN, 'link' => null], array_keys(array_filter($found, static fn (?array $one): bool => $one === null)));

        return $said === [] ? null : new Sentences('not_scored', self::say('blocks.not_scored'), $said);
    }
}
