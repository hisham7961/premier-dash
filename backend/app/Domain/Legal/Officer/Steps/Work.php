<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer\Steps;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Officer\OfficerProposals;
use App\Domain\Legal\Officer\OfficerTurn;
use App\Domain\Legal\Officer\OfficerWords;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Legal\Work\TaskTrail;
use App\Domain\Legal\Work\WorkHolder;
use App\Domain\Support\PeriodName;
use App\Models\Jurisdiction;
use App\Models\LegalEntityRegistration;
use App\Models\LegalObligation;
use App\Models\LegalOfficerItem;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Put on the task list what falls due soon and nobody has a task for.
 *
 * One task for one duty, ever. Somebody who closed it closed it, and it is not opened again behind them.
 */
final class Work implements OfficerStep
{
    public const DUTY_DAYS_AHEAD = 30;

    public const RENEWAL_DAYS_AHEAD = 45;

    public function __construct(private readonly TaskBoard $board, private readonly TaskTrail $trail) {}

    public function key(): string
    {
        return 'work';
    }

    public function operation(): string
    {
        return AutonomyCatalogue::OPEN_WORK;
    }

    public function part(): ?string
    {
        return null;
    }

    public function permissions(): array
    {
        return [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS];
    }

    public function take(OfficerTurn $turn): void
    {
        $duties = LegalObligation::query()
            ->with(['jurisdiction', 'owner', 'rule:id,kind,title,title_ar'])
            ->where('legal_entity_id', '=', $turn->entity->id)
            ->where('applicability', '=', 'yes')
            ->whereIn('lifecycle_state', [LegalObligation::DRAFT, LegalObligation::ASSIGNED, LegalObligation::IN_PROGRESS, LegalObligation::REJECTED])
            ->exceptUntold()
            ->whereDate('due_on', '<=', $turn->today->addDays(self::DUTY_DAYS_AHEAD))
            ->orderBy('due_on')
            ->orderBy('id')
            ->get();

        $turn->saw('duty_due_soon', $duties->count());

        foreach ($duties as $duty) {
            if (! $this->hadOne($duty, Task::OBLIGATION_FILING)) {
                $this->open($turn, $duty, Task::OBLIGATION_FILING, $duty->isToRegister() ? 'to_register' : 'duty', $duty->owner, $duty->due_on->toDateString(), $duty->jurisdiction, [
                    'subject' => $duty->called(),
                    'period' => ['en' => (string) $duty->period_key, 'ar' => (string) $duty->period_key],
                ]);
            }
        }

        $ending = LegalEntityRegistration::query()
            ->with('jurisdiction')
            ->where('legal_entity_id', '=', $turn->entity->id)
            ->active()
            ->whereDate('effective_to', '>=', $turn->today)
            ->whereDate('effective_to', '<=', $turn->today->addDays(self::RENEWAL_DAYS_AHEAD))
            ->orderBy('effective_to')
            ->get();

        $turn->saw('registration_ending_soon', $ending->count());

        foreach ($ending as $registration) {
            // The same registration comes to an end again after it was renewed, on another day.
            if (! $this->hadOne($registration, Task::REGISTRATION_RENEWAL, $registration->effective_to->toDateString())) {
                $this->open($turn, $registration, Task::REGISTRATION_RENEWAL, 'registration', null, $registration->effective_to->toDateString(), $registration->jurisdiction, [
                    'subject' => [
                        'en' => OfficerWords::registration($registration->kind, 'en'),
                        'ar' => OfficerWords::registration($registration->kind, 'ar'),
                    ],
                    'period' => [
                        'en' => PeriodName::day($registration->effective_to->toDateString(), 'en'),
                        'ar' => PeriodName::day($registration->effective_to->toDateString(), 'ar'),
                    ],
                ]);
            }
        }
    }

    private function hadOne(Model $subject, string $kind, ?string $for = null): bool
    {
        return Task::query()
            ->forSubject($subject)
            ->where('kind', '=', $kind)
            ->when($for !== null, static fn ($query) => $query->whereDate('target_on', $for))
            ->exists();
    }

    /** @param  array{subject: array{en: string, ar: string}, period: array{en: string, ar: string}}  $about */
    private function open(OfficerTurn $turn, Model $subject, string $kind, string $words, ?User $holder, string $on, ?Jurisdiction $place, array $about): void
    {
        $holds = $holder !== null && WorkHolder::problems($holder, (int) $turn->entity->id) === [];
        $locale = OfficerProposals::localeOf($holds ? $holder : $turn->by);
        $with = [
            'subject' => $about['subject'][$locale],
            'period' => $about['period'][$locale],
            'place' => $place === null ? OfficerWords::plain('nowhere_stated', $locale) : (string) ($locale === 'ar' ? $place->name_ar : $place->name),
        ];

        $made = $turn->make('task', LegalOfficerItem::AS_OPEN_WORK, function () use ($turn, $subject, $kind, $words, $holder, $holds, $on, $locale, $with): ?int {
            [$task, $problems] = $this->board->openFor($subject, $kind, [
                'title' => mb_substr((string) __('officer.task.'.$words.'.title', $with, $locale), 0, 255),
                'detail' => (string) __('officer.task.'.$words.'.detail', $with, $locale),
                'target_on' => $on,
                'origin' => Task::BY_THE_OFFICER,
                'legal_officer_run_id' => (int) $turn->run->id,
            ], $turn->by, $holds ? $holder : null);

            foreach ($problems as $problem) {
                $turn->couldNot($problem);
            }

            // Somebody may have opened the same work since it was looked for. Theirs is not this run's.
            if ($task === null || ! $task->wasRecentlyCreated) {
                return null;
            }

            $this->trail->opened($task, $turn->by);

            return (int) $task->id;
        });

        if ($made !== null && ! $holds) {
            $turn->saw('task_nobody_holds', 1);
        }
    }
}
