<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace\Search;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\PagesOfParts;
use App\Domain\Legal\RecordPage;
use App\Domain\Support\PeriodName;
use App\Models\ClosingPeriod;
use App\Models\LegalAdviceRequest;
use App\Models\LegalAdviceReview;
use App\Models\LegalAuditRun;
use App\Models\LegalExecutiveRun;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Work given to somebody, and what was done for a period: a closing, an audit of the past, a review by
 * the executives.
 *
 * These three have no name but the period they are of. They are found by what their pages call it, in
 * either language: "March 2026", "مارس 2026".
 */
final readonly class WorkKinds
{
    /** The latest of each that a period is looked for among. A company closes a dozen a year. */
    private const LOOKED_AT = 500;

    public function __construct(private PagesOfParts $pages) {}

    /** @return array<string, array<string, mixed>> */
    public function kinds(User $reader): array
    {
        $parties = $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);
        $live = "'".implode("', '", Task::LIVE)."'";

        return [
            // Some work says in its title whom it is about. Those words cost what the parties cost.
            'legal_task' => [
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/inbox',
                'named' => ['title'],
                // What is still to do before what is over, and of each the nearest day first.
                'recency' => "(state not in ({$live})), target_on",
                'order' => 'asc',
                'query' => static fn (string $like): Builder => Task::query()
                    ->where('title', 'ilike', $like)
                    ->when(! $parties, static fn (Builder $q): Builder => $q->whereNotIn('kind', Task::NAMES_PARTIES))
                    ->withSubjectNamed()
                    ->with('assignee:id,name'),
                'present' => function ($rows) use ($reader): array {
                    $whose = SearchHit::whose($rows);

                    return $rows->map(fn (Task $task): array => SearchHit::of(
                        $task,
                        SearchHit::inLanguage($task->called()['en'], $task->called()['ar']),
                        [$task->assignee?->name, $whose[(int) $task->legal_entity_id] ?? null],
                        $task->target_on?->toDateString(),
                        $task->state,
                        $task->legal_entity_id === null ? null : (int) $task->legal_entity_id,
                        $task->company_id === null ? null : (int) $task->company_id,
                        $this->whereWorkIsRead($task, $reader),
                    ))->all();
                },
            ],
            'legal_closing' => [
                'part' => CapabilityRegister::CLOSING,
                'of' => PartsInSearch::BOOKS,
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/closing',
                'recency' => 'period_end',
                'order' => 'desc',
                // Its label is a code, FY2026-03, which is on the files made from it.
                'query' => static fn (string $like): Builder => ClosingPeriod::query()
                    ->with(['company:id,name', 'legalEntity:id,name,name_ar,short_name'])
                    ->where(static fn (Builder $q): Builder => $q
                        ->where('label', 'ilike', $like)
                        ->orWhereIn('id', self::ofAPeriod(ClosingPeriod::query(), 'period_start', 'period_end', $like))),
                'present' => static fn ($rows): array => $rows->map(static fn (ClosingPeriod $period): array => SearchHit::of(
                    $period,
                    PeriodName::of($period, app()->getLocale() === 'ar' ? 'ar' : 'en'),
                    [$period->company === null ? $period->legalEntity?->displayName(app()->getLocale()) : $period->company->name],
                    $period->period_end?->toDateString(),
                    $period->status,
                    $period->book()->entityId,
                    $period->book()->companyId,
                ))->all(),
            ],
            'legal_audit_period' => [
                'part' => CapabilityRegister::AUDIT,
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/audit/periods',
                'recency' => 'opened_at',
                'order' => 'desc',
                'query' => static fn (string $like): ?Builder => self::named(LegalAuditRun::query(), 'scope_from', 'scope_to', $like),
                'present' => static function ($rows): array {
                    $whose = SearchHit::whose($rows);

                    return $rows->map(static fn (LegalAuditRun $run): array => SearchHit::of(
                        $run,
                        self::called($run->scope_from?->toDateString(), $run->scope_to?->toDateString()),
                        [$whose[(int) $run->legal_entity_id] ?? null],
                        $run->opened_at?->toDateString(),
                        $run->state,
                        (int) $run->legal_entity_id,
                    ))->all();
                },
            ],
            'legal_executive_review' => [
                'part' => CapabilityRegister::WORKSPACE,
                'permission' => Permissions::LEGAL_VIEW,
                'route' => '/legal/workspace/reviews',
                'recency' => 'id',
                'order' => 'desc',
                'query' => static fn (string $like): ?Builder => self::named(LegalExecutiveRun::query(), 'period_from', 'period_to', $like),
                'present' => static function ($rows): array {
                    $whose = SearchHit::whose($rows);

                    return $rows->map(static fn (LegalExecutiveRun $run): array => SearchHit::of(
                        $run,
                        self::called($run->period_from?->toDateString(), $run->period_to?->toDateString()),
                        [$whose[(int) $run->legal_entity_id] ?? null],
                        ($run->started_at ?? $run->created_at)?->toDateString(),
                        $run->state,
                        (int) $run->legal_entity_id,
                    ))->all();
                },
            ],
        ];
    }

    /**
     * Work has no page of its own. Whoever has it finds it on their own list; anybody else is taken to
     * what it is about, or to the list of everybody's work with its holder chosen.
     */
    private function whereWorkIsRead(Task $task, User $reader): string
    {
        $entity = $task->legal_entity_id === null ? null : (int) $task->legal_entity_id;
        // What passes between the business and its adviser is read by whoever may engage one.
        $between = $task->subject instanceof LegalAdviceReview || $task->subject instanceof LegalAdviceRequest;
        $about = $between && ! $reader->hasPermission(Permissions::LEGAL_MANAGE_ADVISORS) ? null : RecordPage::about($task->subject);

        return match (true) {
            (int) $task->assigned_to === (int) $reader->id && $task->isLive() => (string) RecordPage::about($task),
            $about !== null && $this->pages->isOpen($about, $entity, $task->company_id === null ? null : (int) $task->company_id) => (string) RecordPage::of($about, $entity),
            default => '/legal/inbox/everybody?'.http_build_query([
                'person' => $task->assigned_to ?? 'nobody',
                'work' => $task->kind,
                ...($task->isLive() ? [] : ['state' => $task->state]),
            ]),
        };
    }

    /** Those of a period called this, or null where the words are the name of no period: then nothing is asked. */
    private static function named(Builder $rows, string $first, string $last, string $like): ?Builder
    {
        $ids = self::ofAPeriod(clone $rows, $first, $last, $like);

        return $ids === [] ? null : $rows->whereKey($ids);
    }

    /** @return list<int> */
    private static function ofAPeriod(Builder $rows, string $first, string $last, string $like): array
    {
        $words = self::wordsOf($like);

        if (! self::couldBeAPeriod($words)) {
            return [];
        }

        $called = [];

        return $rows->whereNotNull($first)->whereNotNull($last)->orderByDesc($last)->limit(self::LOOKED_AT)->toBase()->get(['id', $first, $last])
            ->filter(static function (object $row) use ($first, $last, $words, &$called): bool {
                // Every company closes the same months, so each is worked out once.
                return $called[$row->{$first}.$row->{$last}] ??= collect(['en', 'ar'])
                    ->contains(static fn (string $language): bool => mb_stripos(PeriodName::between($row->{$first}, $row->{$last}, $language), $words) !== false);
            })
            ->pluck('id')
            ->map(intval(...))
            ->values()
            ->all();
    }

    /** A year, or the beginning of the name of a month in either language. */
    private static function couldBeAPeriod(string $words): bool
    {
        if (preg_match('/\d{4}/', $words) === 1) {
            return true;
        }

        $begins = mb_strtolower((string) Str::before($words, ' '));

        return mb_strlen($begins) > 2 && collect(range(1, 12))->crossJoin(['en', 'ar'])->contains(static fn (array $one): bool => str_starts_with(
            mb_strtolower(CarbonImmutable::create(2026, $one[0])->locale($one[1])->isoFormat('MMMM')),
            $begins,
        ));
    }

    /** The words as they were typed, out of the pattern the search is asked with. */
    private static function wordsOf(string $like): string
    {
        return str_replace(['\\%', '\\_', '\\\\'], ['%', '_', '\\'], substr($like, 1, -1));
    }

    private static function called(?string $first, ?string $last): string
    {
        return $first === null || $last === null ? '' : PeriodName::between($first, $last, app()->getLocale() === 'ar' ? 'ar' : 'en');
    }
}
