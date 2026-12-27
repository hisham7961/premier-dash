<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Procedures;

use App\Domain\Enterprise\Contracts\CaseWent;

/** Whether one case went as a procedure has it. It looks at what was told and at nothing else: a step nobody tells of is no step that was left out. */
final readonly class Followed
{
    public const AS_WRITTEN = 'as_written';

    public const SKIPPED = 'skipped';

    public const OTHER_ORDER = 'other_order';

    /** The case is not over, so what is missing may still come. */
    public const STILL_OPEN = 'still_open';

    public const ALL = [self::AS_WRITTEN, self::SKIPPED, self::OTHER_ORDER, self::STILL_OPEN];

    /** @param  list<string>  $steps  the activities that were left out, or that came before one that stands ahead of them */
    private function __construct(public string $how, public array $steps, public CaseWent $case) {}

    /**
     * @param  list<array{activity: ?string, is_must: bool}>  $steps  of the procedure, in their order
     * @param  list<string>  $told  every activity that is told of this process at all
     */
    public static function judge(array $steps, array $told, CaseWent $case): self
    {
        $first = [];

        foreach ($case->steps as $one) {
            $first[$one['activity']] ??= $one['at'];
        }

        $measured = array_values(array_filter($steps, static fn (array $one): bool => $one['activity'] !== null && in_array($one['activity'], $told, true)));
        $missing = array_values(array_unique(array_column(array_filter($measured, static fn (array $one): bool => $one['is_must'] && ! isset($first[$one['activity']])), 'activity')));
        $early = [];
        $latest = null;

        foreach (array_unique(array_column($measured, 'activity')) as $activity) {
            $at = $first[$activity] ?? null;

            // At the same moment nobody knows which was first.
            if ($at !== null && $latest !== null && $at < $latest) {
                $early[] = $activity;
            }

            $latest = $at === null ? $latest : ($latest === null ? $at : max($latest, $at));
        }

        return match (true) {
            $early !== [] => new self(self::OTHER_ORDER, $early, $case),
            $missing !== [] && $case->isOver => new self(self::SKIPPED, $missing, $case),
            $missing !== [] || ! $case->isOver => new self(self::STILL_OPEN, $missing, $case),
            default => new self(self::AS_WRITTEN, [], $case),
        };
    }
}
