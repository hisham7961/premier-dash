<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower\Views;

use App\Domain\Enterprise\Tower\TowerMoved;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Files\HoldsMore;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Strategy\Said;

/**
 * One package for whoever leads: what wants a hand, how the areas and the companies do, the targets, the risks, what
 * waits and what came of what was decided. It is made of the pages of the tower and says nothing they do not. The page
 * shows its beginning; the file holds all of it, for a day, a week or a month, and is planned like every other report.
 */
final class ReportView implements HoldsMore, View
{
    use OfTower;

    public const KEY = 'tower.report';

    /** In the order it is read, by the page that tells it. */
    private const PARTS = [
        TodayView::class => ['now', 'waits', 'sources'], AreasView::class => ['areas'], HealthView::class => ['health', 'dimensions', 'to_know'], TargetsView::class => ['counts', 'results', 'budgets'],
        RisksView::class => ['by_area', 'by_company'], ChancesView::class => ['opportunities', 'improvements'], DecisionsView::class => ['steps', 'outcomes'],
    ];

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(
            self::KEY, 'tower', self::say('report.title'), self::say('report.about'), permissions: [], asks: ['D09.16', 'S12.1.5'],
            datasets: [...TowerMoved::DATASETS, 'orders', 'ad_days', 'charges', 'movements', 'parcels', 'service_checks', 'case_events'],
        );
    }

    public function answer(Ask $ask): Answer
    {
        $parts = array_map(static fn (string $one): array => ['said' => app($one)->definition()->title, 'tone' => null, 'link' => self::view(substr($one::KEY, strlen('tower.')), $ask->companies[0])], array_keys(self::PARTS));
        $holds = new Sentences('holds', self::say('blocks.holds'), $parts);
        $now = self::partsOf(TodayView::class, ['now'], $ask);

        return new Answer([$holds, ...$now['blocks']], coverage: self::asked($ask), gaps: $now['gaps'], withheld: $now['withheld'], asOf: now()->toImmutable(), method: self::say('report.method'), isHarmed: $now['isHarmed']);
    }

    public function whole(Ask $ask): Answer
    {
        [$blocks, $gaps, $withheld, $isHarmed] = [[], [], [], false];

        foreach (self::PARTS as $view => $wanted) {
            $its = self::partsOf($view, $wanted, $ask);
            array_push($blocks, ...$its['blocks']);
            array_push($gaps, ...$its['gaps']);
            array_push($withheld, ...$its['withheld']);
            $isHarmed = $isHarmed || $its['isHarmed'];
        }

        // What two pages say alike is said once.
        return new Answer($blocks, coverage: self::asked($ask), gaps: self::once($gaps), withheld: self::once($withheld), asOf: now()->toImmutable(), method: self::say('report.method'), isHarmed: $isHarmed);
    }

    /**
     * A page as if it were opened, with nothing narrowed, and of it the parts that are wanted.
     *
     * @param  class-string<View>  $view
     * @param  list<string>  $wanted
     * @return array{blocks: list<Block>, gaps: list<Said>, withheld: list<Said>, isHarmed: bool}
     */
    private static function partsOf(string $view, array $wanted, Ask $ask): array
    {
        $told = app($view)->answer(new Ask($ask->reader, $ask->companies, $ask->days, $ask->against, $ask->currency, $ask->withTax, [], 1, $ask->size));
        $by = array_combine(array_map(static fn (Block $one): string => $one->key, $told->blocks), $told->blocks);

        return ['blocks' => array_values(array_filter(array_map(static fn (string $key): ?Block => $by[$key] ?? null, $wanted))), 'gaps' => $told->gaps, 'withheld' => $told->withheld, 'isHarmed' => $told->isHarmed];
    }

    /**
     * @param  list<Said>  $said
     * @return list<Said>
     */
    private static function once(array $said): array
    {
        $by = [];

        foreach ($said as $one) {
            $by[$one->in('en')] ??= $one;
        }

        return array_values($by);
    }
}
