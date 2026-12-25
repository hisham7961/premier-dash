<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Products\ProductCaseDuties;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Work\WhoHasIt;
use App\Domain\Legal\Work\WorkHolder;
use App\Http\Support\Requests\Said;
use App\Models\Jurisdiction;
use App\Models\LegalCorrespondence;
use App\Models\ProductAdverseEvent;
use App\Models\ProductAdverseEventChange;
use App\Models\ProductComplianceProfile;
use App\Models\ProductRecall;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;

/**
 * What follows from a report of harm or from a recall, for the page of either: the duties it began, the
 * letters about it, who has what to do, and what was put right. The page of a product's file shows who
 * has what to do about it in the same way.
 */
final readonly class ProductCaseView
{
    /** A file is kept for years. What was finished longer ago is on the list of everybody's work. */
    private const FINISHED = 10;

    public function __construct(private ProductCaseDuties $duties, private LegalCorrespondenceView $letters) {}

    /**
     * @param  bool  $words  whether this reader may read what is written about the case. Whoever was
     *                       given a piece of work reads that one all the same.
     * @return array<string, mixed>
     */
    public function follows(ProductAdverseEvent|ProductRecall $case, User $reader, bool $words): array
    {
        return [
            ...$this->duties->of($case),
            'letters' => LegalCorrespondence::query()->about($case)->with(LegalCorrespondenceView::RELATIONS)->withMax('events', 'acted_at')
                ->orderByDesc('id')->get()
                ->map(fn (LegalCorrespondence $letter): array => [
                    ...Arr::only($this->letters->row($letter, $reader), ['id', 'direction', 'state', 'subject', 'subject_ar', 'masked', 'authority', 'jurisdiction']),
                    'state_label' => CorrespondenceVocabulary::stateLabels()[(string) $letter->state] ?? null,
                    'since' => CarbonImmutable::parse($letter->events_max_acted_at ?? $letter->created_at)->toIso8601String(),
                    'link' => RecordPage::of(RecordPage::about($letter), (int) $letter->legal_entity_id),
                ])->all(),
            'tasks' => self::rows(Task::query()->forSubject($case)
                ->orderByRaw("case when state in ('open', 'in_progress', 'blocked') then 0 else 1 end")
                ->orderBy('id'), $reader, $words),
        ];
    }

    /**
     * Who has what to do about a market's file: what is still to do, and then what was finished last.
     *
     * @return list<array<string, mixed>>
     */
    public static function work(ProductComplianceProfile $file, User $reader): array
    {
        $about = Task::query()->forSubject($file);

        return [
            ...self::rows($about->clone()->live()->orderByRaw('target_on asc nulls last')->orderBy('id'), $reader),
            ...self::rows($about->clone()->whereNotIn('state', Task::LIVE)->orderByDesc('id')->limit(self::FINISHED), $reader),
        ];
    }

    /**
     * @param  Builder<Task>  $tasks
     * @return list<array<string, mixed>>
     */
    private static function rows(Builder $tasks, User $reader, bool $words = true): array
    {
        return array_values($tasks->with('assignee:id,name')->get()->map(static function (Task $task) use ($reader, $words): array {
            $told = $words || (int) $task->assigned_to === (int) $reader->id;

            return [
                'id' => (int) $task->id,
                'title' => $told ? $task->title : null,
                'detail' => $told ? $task->detail : null,
                'words_withheld' => ! $told,
                'state' => $task->state,
                'is_live' => in_array((string) $task->state, Task::LIVE, true),
                'responsible' => WhoHasIt::named($task, $reader),
                'who_has_it' => WhoHasIt::of($task, $reader),
                'target_on' => $task->target_on?->toDateString(),
                'hand_on' => WorkHolder::handOn($task, $reader),
            ];
        })->all());
    }

    /**
     * What was put right about a report, newest first, a line for each particular. Why can speak of the
     * person, so it goes to whoever may read about them.
     *
     * @return list<array<string, mixed>>
     */
    public function corrections(ProductAdverseEvent $event, bool $shown): array
    {
        return $event->corrections()->with('recorder')->get()->reverse()->values()->map(static fn (ProductAdverseEventChange $change): array => [
            'at' => $change->recorded_at->toIso8601String(),
            'by' => $change->recorder?->name,
            'said' => array_map(static fn (string $field, array $moved): array => [
                'label' => Said::listed('legal_products.report_field', $field),
                'now' => self::value($field, $moved['to']),
                'was' => self::value($field, $moved['from']),
            ], array_keys($change->changes), $change->changes),
            'why' => $shown ? $change->reason : null,
            'why_withheld' => ! $shown,
        ])->all();
    }

    /** @return array<string, mixed>|null */
    private static function value(string $field, mixed $value): ?array
    {
        if ($value === null) {
            return null;
        }

        if (in_array($field, ['reported_on', 'occurred_on'], true)) {
            return ['kind' => 'day', 'on' => (string) $value];
        }

        $place = $field === 'jurisdiction_id' ? Jurisdiction::query()->find((int) $value) : null;

        return ['kind' => 'text', 'text' => match (true) {
            $place !== null => ['en' => (string) $place->name, 'ar' => (string) ($place->name_ar ?? $place->name)],
            in_array($field, ['severity', 'source'], true) => Said::listed('legal_products.'.$field, (string) $value),
            default => ['en' => (string) $value, 'ar' => (string) $value],
        }];
    }
}
