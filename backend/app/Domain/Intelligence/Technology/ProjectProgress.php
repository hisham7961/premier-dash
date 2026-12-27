<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Technology;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * How far a project is, against an approved plan and nothing else. How many changes, lines or green runs there were is no
 * share of anything: without a plan there is none, and what was seen stands beside it.
 */
final readonly class ProjectProgress
{
    /**
     * @param  array<string, array{yes: int, no: int, not_told: int}>  $steps
     * @param  list<PlannedItem>  $items
     */
    private function __construct(public Metric $share, public int $done, public int $open, public int $notTold, public array $steps, public array $items) {}

    /** @param  list<PlannedItem>|null  $items  null is no approved plan */
    public static function of(?array $items): self
    {
        $steps = array_fill_keys(PlannedItem::STEPS, ['yes' => 0, 'no' => 0, 'not_told' => 0]);

        if ($items === null || $items === []) {
            return new self(Metric::missing(Unavailable::NO_TARGET_SET, 'Nobody has approved a plan for it, so there is nothing to measure it against.', 'لم تُعتمد له خطة، فلا يوجد ما يُقاس عليه.'), 0, 0, 0, $steps, []);
        }

        [$whole, $done, $unknown, $inferred] = [0, 0, 0, 0];
        $counts = ['done' => 0, 'open' => 0, 'not_told' => 0];

        foreach ($items as $one) {
            foreach (PlannedItem::STEPS as $step) {
                $steps[$step][match ($one->steps[$step] ?? null) {
                    true => 'yes', false => 'no', null => 'not_told'
                }]++;
            }

            $whole += $one->weight;
            $isDone = $one->isDone();
            $counts[$isDone === null ? 'not_told' : ($isDone ? 'done' : 'open')]++;
            $done += $isDone === true ? $one->weight : 0;
            $unknown += $isDone === null ? $one->weight : 0;
            $inferred += $isDone === true && in_array($one->needs, $one->inferred, true) ? 1 : 0;
        }

        $share = static fn (int $part): BigDecimal => BigDecimal::of($part * 100)->dividedBy($whole, 6, RoundingMode::HalfUp);
        $n = $counts['not_told'];

        return new self(match (true) {
            $n === count($items) => Metric::missing(Unavailable::DATA_NOT_AVAILABLE, 'Nothing is told of any item of its plan.', 'لا يُعرف شيء عن أي بند من بنود خطته.'),
            $n > 0 => Metric::range($share($done), $share($done + $unknown), "Of {$n} items nothing is told that would show them.", basisAr: "لا يُعرف ما يُثبت {$n} من البنود."),
            $inferred > 0 => Metric::estimated($share($done), "Of {$inferred} items it follows from the days only.", basisAr: "يُستنتج {$inferred} من البنود من تسلسل الأيام فقط."),
            default => Metric::ok($share($done)),
        }, $counts['done'], $counts['open'], $n, $steps, $items);
    }
}
