<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Value\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Value\Improvements;
use App\Domain\Enterprise\Value\ImprovementTold;
use App\Domain\Enterprise\Value\Ledger;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseValue;

/** What each company learned from what it tried, by the cause it was tried for. It stays with the company it was learned in. */
final readonly class LearnedView implements View
{
    use OfWorth;

    public const KEY = 'excellence.learned';

    private const int AT_MOST = 300;

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'excellence', self::say('learned.title'), self::say('learned.about'), [P::ENTERPRISE_VIEW_OPERATIONS], ['D08.19'], [], isOfDays: false, isKept: false);
    }

    public function answer(Ask $ask): Answer
    {
        return Building::for($ask)->block('lessons', self::say('blocks.lessons'), static fn (): Block => self::lessons($ask) ?? self::nothing('lessons'))->answer([], [], self::say('learned.method'));
    }

    private static function lessons(Ask $ask): ?Table
    {
        $companies = self::companies($ask);
        $rows = EnterpriseImprovement::query()->with(['values' => static fn ($some) => $some->whereNull('ended_at')->where('kind', EnterpriseValue::VERIFIED)])->whereIn('legal_entity_id', $ask->companies)->where('stage', EnterpriseImprovement::LEARNED)->orderBy('cause')->orderByDesc('ended_at')->limit(self::AT_MOST)->get()
            ->map(static fn (EnterpriseImprovement $one): array => self::row('lesson-'.$one->id, [
                'cause' => self::say('causes.'.$one->cause), 'company' => self::whose($companies[(int) $one->legal_entity_id]), 'lesson' => self::plain((string) $one->lesson), 'title' => ImprovementTold::title($one),
                'outcome' => ['said' => self::say('outcomes.'.$one->outcome), 'tone' => $one->outcome === 'won' ? Block::GOOD : ($one->outcome === 'lost' ? Block::ACT : Block::WATCH)], 'verified' => Ledger::amount($one->values->first()), 'ended_on' => $one->ended_at?->toDateString(),
            ], Improvements::page($one)))->all();

        return $rows === [] ? null : self::table($ask, 'lessons', [self::column('lesson', isMain: true), self::column('cause', isMain: true), self::ofWhom($ask), self::column('title'), self::column('outcome', Column::STATE, true), self::figures('verified'), self::column('ended_on', Column::DAY)], $rows, self::say('learned.says'));
    }
}
