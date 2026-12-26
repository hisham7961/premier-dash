<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

use App\Domain\Workforce\Skills\AnswersASkill;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Skills\Standing;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;

/**
 * The skill `review_work`: every check made again over the last result of a piece of work, and what each found. It
 * gives no verdict: a review is asked for and given through the desk alone.
 */
final readonly class ReadsAColleaguesWork implements AnswersASkill
{
    public function __construct(private Gates $gates, private WhoMayReview $who) {}

    public function key(): string
    {
        return 'review_work';
    }

    public function standing(WorkforceOffice $office): Standing
    {
        return Standing::ready();
    }

    public function run(SkillCall $call): SkillResult
    {
        $office = $call->for->office;
        // Both with the reach of the person it is done for: what they may not see is not there.
        $order = WorkforceOrder::query()->seenBy($call->for->user)->where('office_id', $office->id)->find((int) $call->input['work']);
        $made = $order === null ? null : WorkforceDeliverable::query()->with('deployment')->where('office_id', $office->id)->where('order_id', $order->id)->where('state', '<>', WorkforceDeliverable::KEPT_BACK)->orderByDesc('number')->first();

        if ($order === null || $made === null) {
            return SkillResult::without(SkillResult::REFUSED, 'not_there');
        }

        $problems = $this->notTheirs($call->for->deployment, $made, $order, $office);

        if ($problems !== []) {
            return new SkillResult(SkillResult::REFUSED, 'the_desk_refused', findings: array_map(static fn (string $why): array => self::finding($why, 'problems.'.$why, null), $problems));
        }

        try {
            [$found, $result] = $this->gates->look($made, $order, 'again');
        } catch (HeldMeanwhile) {
            return SkillResult::without(SkillResult::REFUSED, 'held');
        }

        $findings = [];
        $looked = 0;

        foreach ($found as [$key, $severity, $one]) {
            $looked += $one->state === Found::NOT_APPLICABLE ? 0 : 1;

            if (in_array($one->state, [Found::FAILED, Found::NOTED], true)) {
                $findings[] = self::finding($key, 'why.'.$one->why, $one->state === Found::FAILED ? $severity->value : null, 'checks.'.$key.'.name');
            }
        }

        if ($result->worded() !== '') {
            $findings[] = self::finding('an_ai_looked', 'notes.an_ai_looked', null);
        }

        return new SkillResult(
            SkillResult::DONE,
            findings: $findings,
            sources: [['kind' => 'workforce_deliverable', 'id' => (int) $made->id, 'title' => null, 'as_of' => $made->created_at?->toDateString()]],
            coverage: ['covered' => $looked, 'of' => count($found), 'what' => 'checks'],
            restsOn: array_values($made->needs),
        );
    }

    /** @return list<string> */
    private function notTheirs(?WorkforceDeployment $one, WorkforceDeliverable $made, WorkforceOrder $order, WorkforceOffice $office): array
    {
        // To read is less than to review: how much has to be looked at by a person is not asked here.
        return $one === null ? [] : $this->who->keepsEmployee($one, $made, $order, $office);
    }

    /** @return array{key: string, words: array{en: string, ar: string}, severity: string|null, rests_on: list<string>} */
    private static function finding(string $key, string $says, ?string $severity, ?string $of = null): array
    {
        $words = static fn (string $locale): string => ($of === null ? '' : __('workforce_quality.'.$of, locale: $locale).': ').__('workforce_quality.'.$says, locale: $locale);

        return ['key' => $key, 'words' => ['en' => $words('en'), 'ar' => $words('ar')], 'severity' => $severity, 'rests_on' => []];
    }
}
