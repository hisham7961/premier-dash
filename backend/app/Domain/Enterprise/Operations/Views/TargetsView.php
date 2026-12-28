<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Operations\AgreedInWords;
use App\Domain\Enterprise\Operations\Measures;
use App\Domain\Enterprise\Operations\Processes;
use App\Domain\Enterprise\Operations\Targets;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseTarget;
use App\Models\EnterpriseTargetException;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;

/** What was agreed that work should come to, and how it stands: with what it was before, who answers and what is excepted. */
final readonly class TargetsView implements View
{
    use OfWork;

    public const KEY = 'excellence.targets';

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'excellence', self::say('targets.title'), self::say('targets.about'), [P::ENTERPRISE_VIEW_OPERATIONS], ['D08.09'], self::RESTS);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $found = array_map(fn ($one): array => app(Targets::class)->of($one, $ask->days, $ask->reader), $companies);

        return Building::for($ask)
            ->block('targets', self::say('blocks.targets'), static fn (): ?Table => self::rows($ask, $companies, $found))
            ->block('exceptions', self::say('blocks.exceptions'), static fn (): ?Sentences => self::exceptions($companies, $found))
            ->answer(self::coverage($ask), array_merge(...array_values(array_map(static fn (int $id): array => $found[$id] === [] ? [self::say('gaps.no_target', ['company' => self::whose($companies[$id])])] : self::partly($companies[$id], $found[$id]), array_keys($companies)))), self::say('targets.method'));
    }

    /** Which of them were measured on a part of the days asked for. */
    private static function partly(LegalEntity $company, array $found): array
    {
        return array_values(array_map(static fn (array $one): Said => self::say('targets.over', ['process' => app(Processes::class)->name($company, $one['target']->process), 'measure' => self::say('measures.'.$one['target']->measure), 'from' => $one['over']->startDate(), 'until' => $one['over']->endDate()]),
            array_filter($found, static fn (array $one): bool => $one['over'] !== null)));
    }

    private static function rows(Ask $ask, array $companies, array $found): ?Table
    {
        $rows = [];
        $order = array_flip([Targets::MISSED, Targets::NOT_KNOWN, Targets::EXCEPTED, Targets::KEPT, Targets::NOT_THEN]);

        foreach ($found as $id => $some) {
            foreach ($some as $one) {
                $target = $one['target'];
                $rows[] = [$order[$one['state']], self::row('target-'.$target->id, [
                    'process' => app(Processes::class)->name($companies[$id], $target->process), 'company' => self::whose($companies[$id]), 'measure' => self::say('measures.'.$target->measure),
                    'target' => self::say(in_array($target->measure, [Measures::IN_TIME, Measures::AS_MEANT], true) ? 'targets.at_least' : 'targets.at_most', ['value' => AgreedInWords::value($target->measure, (string) $target->value, $target->currency)]), 'now' => $one['now'], 'was' => self::was($target),
                    'state' => ['said' => self::say('target_states.'.$one['state']), 'tone' => match ($one['state']) {
                        Targets::MISSED => Block::ACT, Targets::KEPT => Block::GOOD, Targets::NOT_KNOWN => Block::UNKNOWN, default => null
                    }],
                    'answers' => $target->owner === null ? null : self::plain($target->owner->name), 'until' => $target->until_day?->toDateString(),
                ], self::view('process', $id, ['process' => $target->process]))];
            }
        }

        usort($rows, static fn (array $one, array $other): int => $one[0] <=> $other[0]);

        return $rows === [] ? null : self::table($ask, 'targets', [self::column('process', isMain: true), self::ofWhom($ask), self::column('measure', isMain: true), self::column('target'), self::figures('now', true), self::column('state', Column::STATE, true), self::figures('was'), self::column('answers'), self::column('until', Column::DAY)], array_column($rows, 1), self::say('targets.says'));
    }

    /** What it was over the ninety days before somebody proposed it, or nothing where that was not known. */
    private static function was(EnterpriseTarget $one): ?Metric
    {
        return match (true) {
            $one->was === null => null,
            $one->measure === Measures::COST_EACH => self::money($one->was, $one->currency),
            default => Metric::ok(BigDecimal::of((string) $one->was), ['unit' => $one->measure === Measures::HOURS ? 'hours' : 'percent']),
        };
    }

    private static function exceptions(array $companies, array $found): ?Sentences
    {
        $said = [];

        foreach ($found as $id => $some) {
            foreach ($some as $one) {
                foreach ($one['target']->exceptions as $its) {
                    /** @var EnterpriseTargetException $its */
                    $said[] = ['said' => self::say('targets.excepted', ['process' => app(Processes::class)->name($companies[$id], $one['target']->process), 'measure' => self::say('measures.'.$one['target']->measure), 'from' => $its->from_day->toDateString(), 'until' => $its->until_day->toDateString(), 'why' => $its->why]), 'tone' => null, 'link' => null];
                }
            }
        }

        return $said === [] ? null : new Sentences('exceptions', self::say('blocks.exceptions'), array_slice($said, 0, 30));
    }
}
