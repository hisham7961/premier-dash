<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseExperiment;

/** Everything that was tried, with how it was compared told beside what was seen. */
final readonly class ExperimentsView implements View
{
    use OfMarketing;

    public const KEY = 'marketing.experiments';

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'marketing', self::say('experiments.title'), self::say('experiments.about'), [P::ENTERPRISE_VIEW_MARKETING], ['D03.11', 'D03.13'], [], isOfDays: false);
    }

    public function answer(Ask $ask): Answer
    {
        $all = EnterpriseExperiment::query()->whereIn('legal_entity_id', $ask->companies)->orderByRaw("array_position(array['running','ended','drafted','read'], state::text)")->orderByDesc('id')->limit(500)->get();
        $in = $ask->isAboutOne() ? '?entity='.$ask->companies[0] : '';

        return Building::for($ask)
            ->block('experiments', self::say('experiments.table'), static fn (): ?Table => $all->isEmpty() ? null : self::paged($ask, 'experiments', self::say('experiments.table'), [
                new Column('title', self::say('columns.title'), Column::WORDS, true), new Column('state', self::say('columns.state'), Column::STATE), new Column('from', self::say('columns.from'), Column::DAY), new Column('to', self::say('columns.to'), Column::DAY),
                new Column('result', self::say('columns.result')), new Column('verdict', self::say('columns.verdict'), Column::STATE, true),
            ], $all->map(static fn (EnterpriseExperiment $one): array => self::row('experiment-'.$one->id, [
                'title' => $one->title, 'state' => Column::state(self::say('experiments.states.'.$one->state)), 'from' => $one->starts_on?->toDateString(), 'to' => $one->ends_on?->toDateString(),
                'result' => self::resultOf($one),
                'verdict' => $one->verdict === null ? null : Column::state(self::say('experiments.verdicts.'.$one->verdict), in_array($one->verdict, ['too_little', 'not_compared'], true) ? Block::UNKNOWN : ($one->hasEndedEarly() ? Block::WATCH : null)),
            ], '/enterprise/marketing/experiments/'.$one->id.'?entity='.$one->legal_entity_id))->all(), self::say('experiments.how')))
            ->block('ways', self::say('experiments.ways'), static fn (): Leads => new Leads('ways', self::say('experiments.ways'), [
                ['key' => 'write', 'title' => self::say('experiments.write'), 'says' => self::say('experiments.write_how'), 'link' => '/enterprise/marketing/experiments'.$in],
            ]))
            ->answer(gaps: $all->isEmpty() ? [self::say('experiments.none')] : [], method: self::say('experiments.how'), state: Answer::READY);
    }

    /** How people were left out, and with it that it ended before its day: a difference that was waited for shows more than one that was stopped at. */
    private static function resultOf(EnterpriseExperiment $one): Said
    {
        $said = self::say($one->result === null ? 'experiments.controls.'.$one->control : 'experiments.results.'.$one->result);

        return $one->hasEndedEarly() ? self::say('experiments.early', ['what' => ['en' => $said->in('en'), 'ar' => $said->in('ar')], 'planned' => $one->planned_until->toDateString()]) : $said;
    }
}
