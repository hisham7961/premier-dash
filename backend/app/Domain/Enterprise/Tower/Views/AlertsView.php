<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower\Views;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Tower\Alert;
use App\Domain\Enterprise\Tower\Alerts;
use App\Domain\Enterprise\Tower\EnterpriseHealth;
use App\Domain\Enterprise\Tower\Priority;
use App\Domain\Enterprise\Tower\Ranked;
use App\Domain\Enterprise\Tower\Signal;
use App\Domain\Enterprise\Tower\TowerMoved;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\ScorePart;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Everything somebody has to look at, over every engine that finds something, each cause once and what comes first first. */
final class AlertsView implements OffersItsOwn, View
{
    use OfTower;

    public const KEY = 'tower.alerts';

    /** What it can be narrowed to beside the states: how much it presses, and which part of the business it is about. */
    private const STATES = [Signal::OPEN, Signal::TAKEN, Signal::PUT_OFF];

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(
            self::KEY, 'tower', self::say('alerts.title'), self::say('alerts.about'), permissions: [], asks: ['D09.05', 'D09.06', 'S12.1.2'], datasets: [...TowerMoved::DATASETS],
            filters: [Filter::SEARCH, Filter::STATE], sorts: [['key' => 'rank', 'title' => self::say('columns.rank')], ['key' => 'since', 'title' => self::say('columns.since')], ['key' => 'due', 'title' => self::say('columns.due')]], isOfDays: false,
        );
    }

    public function choices(User $reader, array $companies): array
    {
        return [Filter::STATE => [
            ...array_map(static fn (string $one): array => ['value' => $one, 'title' => self::say('states.'.$one)], self::STATES),
            ...array_map(static fn (string $one): array => ['value' => $one, 'title' => Said::of('strategy_guard.severity.'.$one)], Severity::ALL),
            ...array_map(static fn (string $one): array => ['value' => $one, 'title' => self::say('areas.'.$one)], EnterpriseHealth::DIMENSIONS),
        ]];
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $told = app(Alerts::class)->of($ask->reader, $ask->companies);
        $standing = $told->standing();
        $open = array_filter($standing, static fn (Alert $one): bool => $one->state() !== Signal::PUT_OFF);
        $found = self::narrowed($told->all, $ask);
        $ranked = self::sorted(app(Priority::class)->of($found, $ask->reader), $ask);

        return Building::for($ask)
            ->block('counts', self::say('blocks.counts'), static fn (): Figures => new Figures('counts', self::say('blocks.counts'), [
                new Tile('critical', self::say('tiles.critical'), Metric::ok(self::many($standing, Severity::CRITICAL)), isMoreBetter: false),
                new Tile('high', self::say('tiles.high'), Metric::ok(self::many($standing, Severity::HIGH)), isMoreBetter: false),
                new Tile('open', self::say('tiles.open'), Metric::ok(count($open)), isMoreBetter: false, says: self::say('tiles.open_says', ['n' => array_sum(array_map(static fn (Alert $one): int => count($one->signals), $open))])),
                new Tile('nobody', self::say('tiles.nobody'), Metric::ok(count(array_filter($standing, static fn (Alert $one): bool => $one->holder() === null && $one->state() === Signal::OPEN)))),
                new Tile('put_off', self::say('tiles.put_off'), Metric::ok(count($told->putOff()))),
            ]))
            ->block('alerts', self::say('blocks.alerts'), static fn (): Table|Sentences => $ranked === [] ? new Sentences('alerts', self::say('blocks.alerts'), [[
                'said' => $told->all !== [] && ($ask->only(Filter::STATE) ?? $ask->only(Filter::SEARCH)) !== null ? self::say('alerts.none_of_these') : $told->nothing(), 'tone' => $told->isGoodNews() ? Block::GOOD : Block::UNKNOWN, 'link' => null,
            ]]) : self::listed($ask, $ranked, $companies))
            ->answer(self::asked($ask), [...self::onlyBooks($ask), ...self::gapsOf($told)], self::say('alerts.method'), now()->toImmutable());
    }

    /** @param  list<Ranked>  $ranked */
    private static function listed(Ask $ask, array $ranked, array $companies): Table
    {
        // Only the page that is shown is put into words, which is what takes the time.
        $page = array_slice($ranked, ($ask->page - 1) * $ask->size, $ask->size);
        $rows = self::alertRows($page, $companies);

        foreach ($page as $at => $one) {
            $rows[$at]['cells']['score'] = $one->score->value === null ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE) : Metric::ok(BigDecimal::of($one->score->value)->toScale(0, RoundingMode::HalfUp)->toInt());
            $rows[$at]['cells']['missing'] = self::sentence(array_map(static fn (string $part): Said => self::say('priority.parts.'.$part), $one->missing()));
            $rows[$at]['cells'] = array_filter($rows[$at]['cells'], static fn (mixed $cell): bool => $cell !== null);
        }

        $columns = array_values(array_filter([
            self::column('what', isMain: true), self::column('severity', Column::STATE, true), self::ofWhom($ask), self::column('state', Column::STATE), self::figures('score', sort: 'rank'), self::column('why'), self::column('missing'),
            self::figures('worth'), self::column('since', Column::DAY, sort: 'since'), self::column('due', Column::DAY, sort: 'due'), self::column('sure'), self::column('areas'), self::column('who'), self::column('from'),
        ]));

        return new Table('alerts', self::say('blocks.alerts'), $columns, self::fitted($columns, $rows), $ask->page, max(1, (int) ceil(count($ranked) / $ask->size)), count($ranked), says: self::say('alerts.order', ['version' => $ranked[0]->score->modelVersion]));
    }

    /**
     * What was put off is there for whoever asks for it, and otherwise only where it is critical.
     *
     * @param  list<Alert>  $all
     * @return list<Alert>
     */
    private static function narrowed(array $all, Ask $ask): array
    {
        [$to, $words] = [$ask->only(Filter::STATE), mb_strtolower(trim((string) $ask->only(Filter::SEARCH)))];

        return array_values(array_filter($all, static function (Alert $one) use ($to, $words): bool {
            $state = $one->state();
            $is = match (true) {
                in_array($to, self::STATES, true) => $state === $to,
                $state === Signal::PUT_OFF && ! $one->isCritical() => false,
                in_array($to, Severity::ALL, true) => $one->severity() === $to,
                $to !== null => in_array($to, $one->areas(), true),
                default => true,
            };

            return $is && ($words === '' || str_contains(mb_strtolower($one->title()->in('en').' '.$one->title()->in('ar')), $words));
        }));
    }

    /**
     * @param  list<Ranked>  $ranked
     * @return list<Ranked>
     */
    private static function sorted(array $ranked, Ask $ask): array
    {
        [$key, $isDown] = [ltrim((string) $ask->sort, '-'), str_starts_with((string) $ask->sort, '-')];

        if ($key === 'since' || $key === 'due') {
            // What has no day stands behind all that have one, whichever way it is sorted.
            usort($ranked, static function (Ranked $one, Ranked $other) use ($key, $isDown): int {
                [$a, $b] = [$one->alert->{$key}(), $other->alert->{$key}()];

                return $a === null || $b === null ? ($a === null) <=> ($b === null) : ($isDown ? $b <=> $a : $a <=> $b);
            });
        }

        return $key === 'rank' && $isDown === false && $ask->sort !== null ? array_reverse($ranked) : $ranked;
    }

    /** What one weighed, part by part, for its own page. @return list<array<string, mixed>> */
    public static function parts(Ranked $one): array
    {
        return array_map(static fn (ScorePart $its): array => ['key' => $its->key, 'name' => self::say('priority.parts.'.$its->key), 'weight' => $its->weight, 'value' => $its->value, 'adds' => $its->contribution, 'missing' => $its->missing], $one->score->parts);
    }
}
