<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Feedback;
use App\Domain\Workforce\Contracts\Keeper;
use App\Domain\Workforce\Knowledge\ToKeep;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceExercise;
use App\Models\WorkforceFeedback;
use App\Models\WorkforceKnowledge;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;

/**
 * What people say of a result. It is written down beside the result, which stays as it was, and changes nothing by
 * itself: somebody looks at it and makes of it a correction to remember, an exercise to be tried on, a draft of other
 * terms, or nothing. Each of those then goes its own way through whoever has to agree.
 */
final readonly class FeedbackDesk implements Feedback
{
    /** What a remark that comes from another piece is here. */
    private const AS = ['correction' => 'wrong', 'praise' => 'useful', 'lesson' => 'incomplete'];

    public function __construct(private Shelf $shelf, private Keeper $keeper, private OwnExercises $exercises, private StaffDesk $staff) {}

    public function give(ActingFor $by, Remark $remark): array
    {
        $order = WorkforceOrder::query()->find($remark->order);
        $order = $order === null || WorkBehind::isClosed($order, $by->user) ? null : $order;

        // An employee has no opinion of its own work or of another's.
        if ($order === null || $by->isAnEmployee()) {
            return [null, [$order === null ? 'work_not_here' : 'only_a_person_says_that']];
        }

        [$row, $problems] = $this->say($order, ['verdict' => self::AS[$remark->kind] ?? 'incomplete', 'reason' => $remark->said, 'right_answer' => $remark->kind === 'correction' ? $remark->said : null, 'deliverable' => $remark->deliverable, 'step' => $remark->step], $by->user);

        return [$row?->id === null ? null : (int) $row->id, $problems];
    }

    /**
     * @param  array{verdict: string, reason?: string|null, right_answer?: string|null, deliverable?: int|null, step?: string|null}  $says
     * @return array{0: WorkforceFeedback|null, 1: list<string>}
     */
    public function say(WorkforceOrder $order, array $says, User $by): array
    {
        $results = WorkforceDeliverable::query()->where('order_id', $order->id)->orderByDesc('number');
        $result = isset($says['deliverable']) ? $results->whereKey($says['deliverable'])->first() : $results->first();
        $problems = array_keys(array_filter([
            // One that rests on what the reader may not see is not there for them either.
            'no_result_yet' => $result === null,
            'say_why' => $says['verdict'] !== 'useful' && trim((string) ($says['reason'] ?? '')) === '',
        ]));

        if ($problems !== [] || $result === null) {
            return [null, $problems];
        }

        $office = WorkforceOffice::query()->findOrFail($order->office_id);
        $says = [
            'step_key' => $says['step'] ?? null, 'verdict' => $says['verdict'], 'reason' => $says['reason'] ?? null, 'right_answer' => $says['right_answer'] ?? null, 'said_by' => (int) $by->id, 'deliverable_id' => (int) $result->id,
        ];
        // The same said twice of the same result is one remark, as long as nobody looked at it.
        $already = array_reduce(array_keys($says), static fn ($q, string $of) => $q->where($of, $says[$of]), WorkforceFeedback::query()->where('state', WorkforceFeedback::OPEN))->orderBy('id')->first();

        return [$already ?? $this->shelf->make($office, $by, 'workforce.feedback.given', static fn (): WorkforceFeedback => WorkforceFeedback::query()->create([
            'office_id' => $office->id, 'order_id' => $order->id, 'deployment_id' => $result->deployment_id, 'version_id' => $result->version_id,
            'needs' => array_values(array_unique([...$order->needs, ...$result->needs])), 'said_at' => now(), ...$says,
        ])), []];
    }

    /**
     * @param  array{becomes?: string|null, note?: string|null, text?: string|null, exercise?: array<string, mixed>|null, terms?: array<string, mixed>|null}  $with
     * @return list<string>
     */
    public function review(WorkforceFeedback $one, bool $accepts, array $with, int $seen, User $by): array
    {
        return $this->shelf->change($one, $seen, $by, 'workforce.feedback.reviewed', function (WorkforceFeedback $row) use ($accepts, $with, $by): array {
            if ($row->state !== WorkforceFeedback::OPEN) {
                return ['state_moved'];
            }

            $becomes = $accepts ? ($with['becomes'] ?? 'nothing') : null;
            $office = WorkforceOffice::query()->findOrFail($row->office_id);
            $problems = match ($becomes) {
                'correction' => $this->remembered($row, $office, trim((string) ($with['text'] ?? $row->right_answer ?? '')), $by),
                'exercise' => $this->exercises->write($office, (array) ($with['exercise'] ?? []) + ['deployment_id' => null, 'role' => null, 'department_id' => null], $by, (int) $row->id)[1],
                'terms' => $this->asOtherTerms($row, (array) ($with['terms'] ?? []), $by),
                default => [],
            };

            if ($problems === []) {
                $row->fill(['state' => $accepts ? WorkforceFeedback::ACCEPTED : WorkforceFeedback::REJECTED, 'became' => $becomes, 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'review_note' => $with['note'] ?? null]);
            }

            return $problems;
        });
    }

    /** The exercise somebody made of it, if they did. */
    public static function exerciseOf(WorkforceFeedback $one): ?WorkforceExercise
    {
        return $one->became === 'exercise' ? WorkforceExercise::query()->where('feedback_id', $one->id)->orderByDesc('id')->first() : null;
    }

    /** @return list<string> */
    private function remembered(WorkforceFeedback $row, WorkforceOffice $office, string $text, User $by): array
    {
        if ($text === '') {
            return ['say_the_right_answer'];
        }

        [$kept, $problems] = $this->keeper->remember(ActingFor::person($by, $office), new ToKeep(
            kind: 'correction', about: mb_substr(WorkBehind::called($row->order()->first()) ?? (string) __('workforce_academy.words.a_result'), 0, 290), text: $text, source: ['kind' => RemarksKept::KEY, 'id' => (int) $row->id, 'title' => null, 'version' => null, 'on' => $row->said_at->toDateString()],
            restsOn: $row->needs, layer: $row->deployment_id === null ? WorkforceKnowledge::OF_THE_COMPANY : WorkforceKnowledge::OF_AN_EMPLOYEE, deploymentId: $row->deployment_id,
        ));
        $kept === null || $row->knowledge_id = $kept;

        return $problems;
    }

    /**
     * @param  array<string, mixed>  $terms
     * @return list<string>
     */
    private function asOtherTerms(WorkforceFeedback $row, array $terms, User $by): array
    {
        $employee = $row->deployment_id === null ? null : WorkforceDeployment::query()->find($row->deployment_id);

        if ($employee === null || $terms === []) {
            return [$employee === null ? 'nobody_to_change' : 'say_which_terms'];
        }

        // One sentence more to keep to, after those it has: whoever reviews a remark writes that, and not its terms anew.
        if (is_string($also = $terms['also'] ?? null)) {
            unset($terms['also']);
            $terms['instructions'] = trim(($employee->version?->terms['instructions'] ?? '')."\n\n".trim($also));
        }

        [$version, $problems] = $this->staff->newVersion($employee, $terms, $by);
        $version === null || $row->new_version_id = $version->id;

        return $problems;
    }
}
