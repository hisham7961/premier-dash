<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Capabilities\PagesOfParts;
use App\Domain\Legal\Cases\CaseVocabulary;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Work\TaskSubjects;
use App\Domain\Legal\Work\WorkHolder;
use App\Domain\Legal\Work\WorkIsAbout;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\Detectors\BidiText;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Support\PeriodName;
use App\Models\Company;
use App\Models\LegalAdviceRequest;
use App\Models\LegalCase;
use App\Models\LegalCorrespondence;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalObligationEscalation;
use App\Models\LegalRisk;
use App\Models\Scopes\TaskScope;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Told to whoever was given a duty, a task, a risk or a case, or was asked to step in: once, when it was given.
 *
 * What has a day is asked about again as that day comes and after it. So only a request to step in, and
 * what was given with no day at all, is raised a level when nobody takes it on. A risk or a case is told
 * to nobody but whoever answers for it, and without saying what it is about, because that can name anybody.
 */
final class GivenNotices
{
    use BidiText;

    public const DUTY = 'duty';

    public const TASK = 'task';

    public const STEP_IN = 'step_in';

    public const RISK = 'risk';

    public const DISPUTE = 'case';

    /** What was given out longer ago, and nobody was told of, is found on the list and is no longer news. */
    private const DAYS = 7;

    public function __construct(private readonly PagesOfParts $pages) {}

    /** @return list<Candidate> what was given out about one entity */
    public function of(LegalEntity $entity): array
    {
        return [
            ...$this->duties($entity),
            ...$this->requests($entity),
            // As for the companies below: some of it names one of the entity's, and it goes to one person who holds it.
            ...$this->tasks(Task::query()->withoutGlobalScope(TaskScope::class)
                ->where('scope_kind', Task::SCOPE_LEGAL_ENTITY)->where('legal_entity_id', $entity->id), $entity),
            ...$this->answeredFor(self::RISK, LegalRisk::query()->stillOpen(), $entity),
            ...$this->answeredFor(self::DISPUTE, LegalCase::query()->whereNotIn('stage', CaseVocabulary::CLOSED_STAGES), $entity),
        ];
    }

    /**
     * Work about the books of a company, which belongs to that company and to no legal entity.
     *
     * @param  list<int>  $companyIds
     * @return list<Candidate>
     */
    public function ofCompanies(array $companyIds): array
    {
        // The scope asks what somebody may open, and a schedule is nobody. Each of these names its company
        // and goes to one person, who is asked about that company when it is delivered.
        return $this->tasks(Task::query()->withoutGlobalScope(TaskScope::class)
            ->where('scope_kind', Task::SCOPE_COMPANY)->whereIn('company_id', $companyIds));
    }

    /** @return list<Candidate> work on public law, which is about nobody's business */
    public function ofTheLaw(): array
    {
        return $this->tasks(Task::query()->where('scope_kind', Task::SCOPE_GLOBAL));
    }

    /**
     * Whether it still waits for the person it was given to, with no day of its own to be asked about by.
     *
     * @param  array<string, mixed>  $data
     */
    public function stands(array $data): bool
    {
        $to = (int) ($data['to'] ?? 0);
        $of = static fn (Builder $query): Builder => $query->whereKey((int) ($data['record_id'] ?? 0));

        return match ($data['given'] ?? null) {
            self::STEP_IN => LegalObligationEscalation::query()->whereKey((int) ($data['escalation_id'] ?? 0))->whereNull('answered_at')
                ->whereHas('obligation', static fn (Builder $duty): Builder => $duty->where('lifecycle_state', '!=', LegalObligation::CLOSED))->exists(),
            self::DUTY => $of(LegalObligation::query())->where('owner_id', $to)
                ->where('lifecycle_state', LegalObligation::ASSIGNED)->whereNull('due_on')->exists(),
            self::TASK => ($task = $of(Task::query()->withoutGlobalScope(TaskScope::class))->where('assigned_to', $to)
                ->where('state', Task::OPEN)->whereNull('target_on')->with('subject')->first()) instanceof Task && $task->statutoryDueOn() === null,
            default => false,
        };
    }

    /** @return list<Candidate> */
    private function duties(LegalEntity $entity): array
    {
        return LegalObligation::query()
            ->where('legal_entity_id', $entity->id)
            ->whereNotNull('owner_id')
            ->where('assigned_at', '>=', self::lately())
            ->where('lifecycle_state', '!=', LegalObligation::CLOSED)
            // Whoever took one for themselves knows that they have it.
            ->where(static fn (Builder $by): Builder => $by->whereNull('assigned_by')->orWhereColumn('assigned_by', '!=', 'owner_id'))
            ->with(['rule', 'assigner:id,name'])
            ->orderBy('id')
            ->get()
            ->map(fn (LegalObligation $duty): Candidate => $this->notice(
                self::DUTY,
                'duty:'.$duty->id.':'.$duty->assigned_at?->getTimestamp(),
                (int) $duty->owner_id,
                ['record_id' => (int) $duty->id],
                $entity,
                null,
                $duty->called(),
                $duty->assigner,
                CarbonImmutable::instance($duty->assigned_at),
                $duty->due_on?->toDateString(),
                (string) RecordPage::about($duty),
            ))
            ->values()->all();
    }

    /** @return list<Candidate> */
    private function requests(LegalEntity $entity): array
    {
        return LegalObligationEscalation::query()
            ->where('legal_entity_id', $entity->id)
            ->whereNotNull('raised_to')
            ->whereNull('answered_at')
            ->whereHas('obligation', static fn (Builder $duty): Builder => $duty->where('lifecycle_state', '!=', LegalObligation::CLOSED))
            ->with(['obligation.rule', 'raiser:id,name'])
            ->orderBy('id')
            ->get()
            ->map(fn (LegalObligationEscalation $asked): Candidate => $this->notice(
                self::STEP_IN,
                'step_in:'.$asked->id,
                (int) $asked->raised_to,
                ['record_id' => (int) $asked->legal_obligation_id, 'escalation_id' => (int) $asked->id],
                $entity,
                null,
                $asked->obligation->called(),
                $asked->raiser,
                $asked->raised_at,
                $asked->obligation->due_on?->toDateString(),
                (string) RecordPage::about($asked->obligation),
            ))
            ->values()->all();
    }

    /**
     * @param  Builder<Task>  $query
     * @return list<Candidate>
     */
    private function tasks(Builder $query, ?LegalEntity $entity = null): array
    {
        $given = $query->live()
            // Work of an office is told there, to whoever the office is open to.
            ->whereNotIn('kind', app(TaskSubjects::class)->ofAnOffice())
            ->whereNotNull('assigned_to')
            ->where('assigned_at', '>=', self::lately())
            ->where(static fn (Builder $by): Builder => $by->whereNull('assigned_by')->orWhereColumn('assigned_by', '!=', 'assigned_to')
                // Opened by itself, on a day its holder may not have been waiting for.
                ->orWhere('origin', '!=', Task::BY_A_PERSON))
            ->withSubjectNamed()
            ->with(['assigner:id,name', 'assignee.role.permissions', 'assignee.permissionOverrides', 'company'])
            ->orderBy('id')
            ->get();
        $told = [];

        foreach ($given as $task) {
            // Whoever an adviser asked is told of the request itself. Whoever was given it since is told here.
            if ($task->subject instanceof LegalAdviceRequest && (int) $task->subject->asked_by === (int) $task->assigned_by) {
                continue;
            }

            // Whoever has lost the letter since is not told what there is to do about it.
            if ($task->subject instanceof LegalCorrespondence && ($task->assignee === null
                || LegalEntityContext::keptFrom($task->assignee, (int) $task->legal_entity_id, $task->subject->filedUnder()) !== [])) {
                continue;
            }

            $page = $task->kind === Task::ADVISER_REVIEW && $entity !== null ? RecordPage::portal((int) $entity->id) : RecordPage::ofWork($task);

            // Nothing leads to a page of a part that is turned off, and the work comes back with it.
            if (! $this->pages->isOpen($page, $entity === null ? null : (int) $entity->id, $task->company_id === null ? null : (int) $task->company_id)) {
                continue;
            }

            $told[] = $this->notice(
                self::TASK,
                'task:'.$task->id.':'.$task->assigned_at?->getTimestamp(),
                (int) $task->assigned_to,
                ['record_id' => (int) $task->id, 'company_id' => $task->company_id === null ? null : (int) $task->company_id],
                $entity,
                $task->company_id === null ? null : $task->company,
                // Some work says who a dispute is with. It is theirs to do and is read where it is kept.
                self::isWordless($task) ? null : $task->called(),
                $task->assigned_by === $task->assigned_to ? null : $task->assigner,
                CarbonImmutable::instance($task->assigned_at),
                $task->target_on?->toDateString(),
                $page ?? '/legal/inbox?task='.$task->id,
                $task->wasGivenByTheOfficer(),
                array_filter([app(TaskSubjects::class)->kind((string) $task->kind)?->permission]),
            );
        }

        return $told;
    }

    /**
     * Whether its notice says what kind of work it is and no more: the words can name somebody, or they are
     * kept from whoever has it. What an adviser was asked is told to the adviser who has it.
     */
    private static function isWordless(Task $task): bool
    {
        return in_array((string) $task->kind, Task::NAMES_PARTIES, true)
            || ($task->kind !== Task::ADVISER_REVIEW && WorkIsAbout::to($task->assignee)->isClosed($task));
    }

    /**
     * @param  Builder<LegalRisk>|Builder<LegalCase>  $records
     * @return list<Candidate>
     */
    private function answeredFor(string $what, Builder $records, LegalEntity $entity): array
    {
        $given = $records
            ->where('legal_entity_id', $entity->id)
            ->whereNotNull('responsible_user_id')
            ->where('responsible_named_at', '>=', self::lately())
            ->whereRaw('responsible_user_id is distinct from responsible_named_by')
            ->with('responsible')
            ->orderBy('id')
            ->get();
        $by = User::query()->withTrashed()->whereKey($given->pluck('responsible_named_by')->filter()->unique()->all())->get(['id', 'name'])->keyBy('id');
        $told = [];

        foreach ($given as $record) {
            $page = (string) RecordPage::about($record);

            // Whoever has lost sight of it since is not told that it is theirs.
            if ($record->responsible === null || WorkHolder::problems($record->responsible, (int) $entity->id) !== [] || ! $this->pages->isOpen($page, (int) $entity->id)) {
                continue;
            }

            $told[] = $this->notice(
                $what,
                $what.':'.$record->id.':'.$record->responsible_named_at?->getTimestamp(),
                (int) $record->responsible_user_id,
                ['record_id' => (int) $record->id],
                $entity,
                null,
                null,
                $by->get((int) $record->responsible_named_by),
                CarbonImmutable::instance($record->responsible_named_at),
                null,
                $page,
            );
        }

        return $told;
    }

    private static function lately(): CarbonImmutable
    {
        return CarbonImmutable::now()->subDays(self::DAYS);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{en: string, ar: string}|null  $called
     */
    private function notice(string $what, string $key, int $to, array $data, ?LegalEntity $entity, ?Company $company, ?array $called, ?User $by, CarbonImmutable $at, ?string $day, string $page, bool $byTheOfficer = false, array $needs = []): Candidate
    {
        $said = static function (string $locale) use ($what, $entity, $company, $called, $by, $at, $day, $byTheOfficer): string {
            $say = static fn (string $part, array $with): string => (string) __('monitoring.given.'.$part, $with, $locale);
            $whose = $entity?->displayName($locale) ?? $company?->displayName();
            $title = $called[$locale] ?? null;
            $verb = $what === self::STEP_IN ? 'asked' : 'given';
            $on = PeriodName::day($at->setTimezone(BusinessTime::zone())->toDateString(), $locale);

            return implode(' ', array_filter([
                $whose === null && $title === null ? '' : implode(': ', array_map(self::isolated(...), array_filter([$whose, $title]))).'.',
                match (true) {
                    // It works on somebody's authority, and that person gave nobody anything.
                    $byTheOfficer => $say('given_by_the_officer', ['on' => $on]),
                    $by === null => $say($verb.'_on', ['on' => $on]),
                    default => $say($verb.'_by', ['by' => self::isolated($by->name), 'on' => $on]),
                },
                $day === null ? '' : $say($what === self::TASK ? 'aimed_for' : 'falls_due', ['on' => PeriodName::day($day, $locale)]),
            ]));
        };

        return new Candidate(
            type: NotificationTypes::LEGAL_WORK_GIVEN,
            companyId: $company === null ? null : (int) $company->id,
            dedupeKey: 'work_given:'.$key,
            severity: $what === self::STEP_IN ? 'warning' : 'info',
            title: (string) __('monitoring.given.'.$what, [], 'en'),
            titleAr: (string) __('monitoring.given.'.$what, [], 'ar'),
            body: $said('en'),
            bodyAr: $said('ar'),
            data: ['given' => $what, 'to' => $to] + array_filter($data, static fn (mixed $value): bool => $value !== null),
            deepLink: (string) RecordPage::of($page, $entity === null ? null : (int) $entity->id),
            onlyForUserId: $to,
            ageExempt: true,
            announceOnFirstRun: true,
            legalEntityId: $entity === null ? null : (int) $entity->id,
            // Work about one of the entity's companies is news for whoever still holds that one.
            companyDecides: $company !== null,
            // Work of another part is news for as long as its holder may read of it there.
            alsoRequires: array_values($needs),
        );
    }
}
