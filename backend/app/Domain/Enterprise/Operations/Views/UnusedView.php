<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Operations\PaidWithoutUse;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Money\Money;

/** What is paid while its use is not seen, from every place that finds such a thing, each once. */
final class UnusedView implements View
{
    use OfWork;

    public const KEY = 'operations.unused';

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'excellence', self::say('unused.title'), self::say('unused.about'), [P::ENTERPRISE_VIEW_OPERATIONS], ['D08.05'], ['case_events', 'resources']);
    }

    public function answer(Ask $ask): Answer
    {
        $found = PaidWithoutUse::of($ask->companies, $ask->reader);

        return Building::for($ask)
            ->block('sums', self::say('blocks.unused_sums'), static fn (): ?Figures => ($sums = PaidWithoutUse::sums($found)) === [] ? null : new Figures('sums', self::say('blocks.unused_sums'), array_values(array_map(static fn (Money $one): Tile => new Tile('unused_'.strtolower($one->currency), self::say('tiles.unused_a_month', ['currency' => $one->currency]), Metric::ok($one), says: self::say('tiles.unused_a_month_says')), $sums))))
            ->block('unused', self::say('blocks.unused'), static fn (): ?Table => self::rows($ask, $found))
            ->answer(self::coverage($ask, ['resources']), $ask->has(P::ENTERPRISE_VIEW_TECHNOLOGY) ? [] : [self::say('gaps.tools_closed')], self::say('unused.method'));
    }

    /** @param  list<array<string, mixed>>  $found */
    private static function rows(Ask $ask, array $found): ?Table
    {
        $companies = self::companies($ask);

        return $found === [] ? null : self::table($ask, 'unused', [self::column('what', isMain: true), self::ofWhom($ask), self::column('why', Column::STATE, true), self::figures('unused', true), self::column('since', Column::DAY), self::column('told_by')], array_map(static fn (array $one): array => self::row($one['key'], [
            'what' => is_array($one['what']) ? self::say('as_told', ['what' => $one['what']]) : self::plain($one['what']), 'company' => self::whose($companies[$one['company']]),
            'why' => ['said' => self::say('unused.why.'.$one['detail'], ['n' => $one['free'] ?? 0, 'of' => $one['of'] ?? 0]), 'tone' => Block::WATCH],
            'unused' => $one['amount'], 'since' => $one['since'], 'told_by' => $one['seen'] === 'guardians' ? self::say('unused.by_guardians') : self::plain($one['seen']),
        ], $one['link']), $found), self::say('unused.says'));
    }
}
