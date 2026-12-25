<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Rhythm;

use App\Domain\Workforce\Skills\AnswersASkill;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Skills\Standing;
use App\Models\WorkforceOffice;
use Carbon\CarbonImmutable;

/** Work that an employee holds should come again. It comes only when a person turned it on. */
final readonly class ProposesASchedule implements AnswersASkill
{
    public function __construct(private ScheduleBook $book) {}

    public function key(): string
    {
        return 'schedule_work';
    }

    public function standing(WorkforceOffice $office): Standing
    {
        return Standing::ready();
    }

    public function run(SkillCall $call): SkillResult
    {
        // It is the proposal of an employee. A person sets a schedule themselves, on its own page.
        if ($call->for->deployment === null) {
            return SkillResult::without(SkillResult::REFUSED, 'a_person_sets_it_themselves');
        }

        $from = CarbonImmutable::parse($call->input['from'] ?? 'today');
        $every = $call->input['every'];
        $what = trim((string) $call->input['what']);
        $one = $this->book->propose($call->for, [
            'names' => ['en' => mb_substr($what, 0, 120), 'ar' => mb_substr($what, 0, 120)], 'purpose' => mb_substr($what, 0, 1000), 'input' => ['question' => mb_substr($what, 0, 1000)], 'every' => $every, 'at' => config('premier.workforce.schedules.usual_at'),
            'on_day' => match ($every) {
                'week' => $from->isoWeekday(), 'month', 'quarter' => min($from->day, 28), default => null,
            },
            'from_on' => $from->toDateString(),
        ]);

        if ($one === null) {
            return SkillResult::without(SkillResult::REFUSED, 'too_many_proposals');
        }

        return new SkillResult(SkillResult::DONE, made: [['kind' => 'schedule', 'id' => (int) $one->id]], words: ['en' => 'Proposed: '.$what, 'ar' => 'اقتراح: '.$what]);
    }
}
