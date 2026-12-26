<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

use App\Domain\Workforce\ActingFor;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceOrder;
use App\Models\WorkforceReview;

/**
 * How an employee looks at the work of another: every check anew, with the engines asked again, and what contradicts
 * other results. It asks no model for an opinion and says only what it could make sure of. What takes a reader it
 * leaves to a person, and says that it did.
 */
final readonly class AiLook
{
    /** Remarks a check cannot settle: whether the parts answer the question, and which of two results is right. */
    private const FOR_A_READER = ['parts_are_for_a_reader', 'contradicts_another_result', 'the_books_are_old', 'every_page_is_old', Gates::IN_WORDS];

    /** What it could not make sure of is no fault it found. */
    private const COULD_NOT_TELL = 'the_engine_was_not_asked_again';

    public function __construct(private Gates $gates, private ReviewDesk $desk) {}

    /**
     * @return list<string> what stood in the way
     *
     * @throws HeldMeanwhile
     */
    public function over(WorkforceReview $review, ActingFor $as): array
    {
        $made = WorkforceDeliverable::query()->findOrFail($review->deliverable_id);
        $order = WorkforceOrder::query()->whateverItNeeds()->findOrFail($review->order_id);
        [$found, $result] = $this->gates->look($made, $order, 'again');
        $findings = [];
        $leaves = $result->worded() !== '';

        foreach ($found as [$key, $severity, $one]) {
            if ($one->why === self::COULD_NOT_TELL) {
                $leaves = true;
            } elseif ($one->state === Found::FAILED) {
                $findings[] = ['issue' => Issues::ofCheck($key, $one->why), 'severity' => $severity->value, 'evidence' => [['kind' => 'check', 'id' => $key.':'.$one->why]]];
            }

            $leaves = $leaves || ($one->state === Found::NOTED && in_array($one->why, self::FOR_A_READER, true));
        }

        $heavy = Severity::heaviest(...array_map(static fn (array $one): Severity => Severity::from($one['severity']), $findings));
        $verdict = $heavy?->sendsBack() === true ? 'returned' : ($leaves ? 'cannot_say' : 'accepted');

        return $this->desk->give($review, $as, $verdict, ['findings' => $findings], $review->lock_version, ReviewDesk::BY_CHECKS);
    }
}
