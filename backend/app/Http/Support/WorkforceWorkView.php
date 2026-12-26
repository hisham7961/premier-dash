<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\Permissions;
use App\Domain\Reporting\Definition\ReportDefinition;
use App\Domain\Workforce\Governance\WaysOut;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Who;
use App\Domain\Workforce\Work\MadeRecords;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceOffice;
use App\Models\WorkforceRun;
use App\Models\WorkforceRunStep;
use Illuminate\Support\Facades\Lang;

/** Runs, their steps and their results, as both clients read them. */
final class WorkforceWorkView
{
    /** @return array<string, mixed> */
    public static function run(WorkforceRun $run, WorkforceOffice $office, User $reader, bool $withSteps = false, bool $isClosed = false): array
    {
        $seen = $run->seen();
        $costs = OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_VIEW_COSTS, $office);

        return [
            'id' => (int) $run->id, 'order_id' => $run->order_id, 'number' => $run->number, 'attempt' => $run->attempt, 'state' => $seen->state, 'state_text' => Words::text('workforce_work.run_states.'.$seen->state), 'outcome' => $run->outcome,
            'outcome_text' => $run->outcome === null ? null : Words::text('workforce_work.outcomes.'.$run->outcome), 'why' => $isClosed || $run->why === null ? null : WorkforceOrderView::why($run->why), 'plan_version' => $run->plan_version,
            'who' => Who::employee($run->deployment), 'version' => $run->version?->number, 'method' => $isClosed || $run->method_key === null ? null : ['key' => $run->method_key, 'version' => $run->method_version],
            'queued_at' => $run->queued_at->toIso8601String(), 'not_before' => $run->not_before?->toIso8601String(), 'began_at' => $run->began_at?->toIso8601String(), 'heard_at' => $run->heard_at?->toIso8601String(), 'ended_at' => $run->ended_at?->toIso8601String(),
            'seconds' => $run->seconds, 'taken_up' => $run->taken_up, 'step' => $isClosed ? null : $seen->step, 'steps_done' => $run->steps_done, 'steps_known' => $run->steps_known,
            'cost' => $costs ? ['amount' => $run->cost, 'currency' => $run->cost_currency, 'tokens' => $run->tokens, 'pages' => $run->pages] : null,
        ] + ($withSteps ? ['steps' => $run->steps->map(static function (WorkforceRunStep $one) use ($run, $office, $reader, $costs, $isClosed): array {
            $told = self::step($one, $office, $reader, $costs, $isClosed);

            return $told + ['ways' => $isClosed || $told['why'] === null ? [] : app(WaysOut::class)->of($one->why, $office, $reader, $run->deployment, $run->on_behalf_of, array_filter([$one->skill_key]))];
        })->all()] : []);
    }

    /** @return array<string, mixed> */
    private static function step(WorkforceRunStep $step, WorkforceOffice $office, User $reader, bool $costs, bool $isAboutSomethingClosed): array
    {
        $isClosed = $isAboutSomethingClosed || array_any($step->rests_on ?? [], static fn (string $one): bool => ! OfficesInReach::holdsFor($reader, $one, $office));
        $given = $isClosed || $step->kind !== 'skill' ? null : $step->given();
        // A skill that was not let, asked or failed gave nothing. Why stands beside it, and is not a thing that is unknown.
        $given = in_array($given?->state, [SkillResult::DONE, SkillResult::NOTHING_FOUND], true) ? $given : null;

        return [
            'position' => $step->position, 'key' => $isAboutSomethingClosed ? null : $step->key, 'kind' => $step->kind, 'title' => $isAboutSomethingClosed ? null : $step->title['en'], 'title_ar' => $isAboutSomethingClosed ? null : $step->title['ar'],
            'skill' => $isAboutSomethingClosed ? null : $step->skill_key, 'skill_version' => $isAboutSomethingClosed ? null : $step->skill_version, 'may_be_missing' => $step->may_be_missing,
            'state' => $step->stands(), 'state_text' => Words::text('workforce_work.step_states.'.$step->stands()), 'why' => $isAboutSomethingClosed || $step->why === null ? null : WorkforceOrderView::why($step->why), 'tries' => $step->tries, 'began_at' => $step->began_at?->toIso8601String(), 'ended_at' => $step->ended_at?->toIso8601String(),
            // What came out in short. The result itself is read as a result, with the rights it asks for.
            'gave' => $given === null ? null : ['figures' => count($given->figures), 'tables' => count($given->tables), 'findings' => count($given->findings), 'sources' => count($given->sources), 'unknown' => count($given->unknown)],
            'is_closed_to_you' => $isClosed, 'is_kept_from_before' => $step->kept_from !== null,
            'cost' => $costs ? ['amount' => $step->cost, 'currency' => $step->cost_currency, 'tokens' => $step->tokens, 'pages' => $step->pages] : null,
        ];
    }

    /** @return array<string, mixed> one line of a list */
    public static function line(WorkforceDeliverable $made, bool $isClosed = false): array
    {
        $answer = $made->content['answer'][0] ?? null;

        return [
            'id' => (int) $made->id, 'order_id' => $made->order_id, 'run_id' => $made->run_id, 'number' => $made->number, 'form' => $made->form, 'title' => $isClosed ? null : ($made->content['asked']['title'] ?? null), 'is_closed_to_you' => $isClosed,
            'state' => $made->state, 'state_text' => Words::text('workforce_work.states.'.$made->state), 'why' => $made->why === null ? null : WorkforceOrderView::why($made->why), 'is_final' => $made->state === WorkforceDeliverable::PASSED,
            'first_line' => $isClosed || $answer === null ? null : ['text' => $answer['en'], 'text_ar' => $answer['ar']],
            'who' => Who::employee($made->deployment), 'plan_version' => $made->plan_version, 'is_of_a_former_aim' => $made->order !== null && $made->plan_version !== $made->order->plan_version,
            'at' => $made->created_at?->toIso8601String(), 'to' => '/workforce/results/'.$made->id, 'to_order' => '/workforce/work/'.$made->order_id,
            'to_review' => $made->review_id === null ? null : '/workforce/quality/reviews/'.$made->review_id,
        ];
    }

    /** @return array<string, mixed> everything of one result */
    public static function whole(WorkforceDeliverable $made, User $reader): array
    {
        $result = $made->result();

        return [
            ...self::line($made), 'version' => $made->version?->number, 'digest' => $made->digest, 'review' => $made->review, 'checks' => array_map(static fn (array $one): array => [...self::named((string) $one['key']), 'passed' => $one['passed'], 'why' => ($one['why'] ?? null) === null ? null : WorkforceOrderView::why((string) $one['why'])], $made->checks ?? []),
            'checked_at' => $made->checked_at?->toIso8601String(), 'note' => $made->note, 'settled_at' => $made->settled_at?->toIso8601String(), 'settled_by' => Who::person($made->settledBy) ?? Who::employee($made->settledByEmployee),
            'asked' => $result->asked, 'answer' => array_map(static fn (array $one): array => ['text' => $one['en'], 'text_ar' => $one['ar']], $result->answer),
            'parts' => array_map(static fn (array $one): array => [...$one, 'why' => $one['why'] === null ? null : WorkforceOrderView::why((string) $one['why'])], $result->parts),
            'figures' => array_map(static fn (array $one): array => ['part' => $one['part'], 'said' => $one['figure']->unknown === null ? null : WorkforceOrderView::why($one['figure']->unknown)] + $one['figure']->toArray(), $result->figures),
            'tables' => array_map(static fn (array $one): array => [...$one, 'id' => $one['part'].'.'.$one['key']], $result->tables), 'findings' => $result->findings, 'sources' => $result->sources, 'coverage' => $result->coverage,
            'unknown' => array_map(static fn (array $one): array => [...$one, 'why' => WorkforceOrderView::why($one['key'])], $result->unknown), 'assumptions' => $result->assumptions, 'advice' => $result->advice, 'made' => $result->made, 'opened' => MadeRecords::of($result->made, $reader), 'words' => $result->words,
            'may' => OfficesInReach::holdsFor($reader, Permissions::REPORTS_EXPORT, WorkforceOffice::query()->findOrFail($made->office_id)) ? ['file'] : [], 'formats' => ReportDefinition::TABLE_FORMATS,
        ];
    }

    /** @return array{key: string, name: string|null, name_ar: string|null} a check by the name the piece that makes it gave it */
    private static function named(string $check): array
    {
        $said = static fn (string $locale): ?string => Lang::has($key = 'workforce_quality.checks.'.$check.'.name', $locale, false) ? (string) __($key, locale: $locale) : null;

        return ['key' => $check, 'name' => $said('en'), 'name_ar' => $said('ar')];
    }
}
