<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Workflows;

use App\Domain\Legal\Modules\Controls\ControlVocabulary;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/** The words a workflow, a run of it and a step are described in, and the periods it repeats by. */
final class WorkflowVocabulary
{
    public const ACTIVE = 'active';

    public const RETIRED = 'retired';

    /** @var list<string> */
    public const WORKFLOW_STATUSES = [self::ACTIVE, self::RETIRED];

    /** @var list<string> The control framework's own words, without the two too short to be a period here. */
    public const RECURRENCES = [ControlVocabulary::MONTHLY, ControlVocabulary::QUARTERLY, ControlVocabulary::ANNUAL];

    public const RUNNING = 'running';

    public const FINISHED = 'finished';

    public const STOPPED = 'stopped';

    /** @var list<string> */
    public const RUN_STATES = [self::RUNNING, self::FINISHED, self::STOPPED];

    /** Its turn has not come. */
    public const WAITING = 'waiting';

    public const CURRENT = 'current';

    /** Carried out, and somebody else has yet to agree. */
    public const AWAITING_APPROVAL = 'awaiting_approval';

    public const DONE = 'done';

    /** @var list<string> */
    public const STEP_STATES = [self::WAITING, self::CURRENT, self::AWAITING_APPROVAL, self::DONE];

    /** @return array<string, array{en: string, ar: string}> */
    public static function recurrenceLabels(): array
    {
        return [
            ControlVocabulary::MONTHLY => ['en' => 'Every month', 'ar' => 'كل شهر'],
            ControlVocabulary::QUARTERLY => ['en' => 'Every quarter', 'ar' => 'كل ربع سنة'],
            ControlVocabulary::ANNUAL => ['en' => 'Every year', 'ar' => 'كل سنة'],
        ];
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function runLabels(): array
    {
        return [
            self::RUNNING => ['en' => 'Under way', 'ar' => 'قيد التنفيذ'],
            self::FINISHED => ['en' => 'Finished', 'ar' => 'مكتمل'],
            self::STOPPED => ['en' => 'Stopped', 'ar' => 'متوقف'],
        ];
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function stepLabels(): array
    {
        return [
            self::WAITING => ['en' => 'Not reached yet', 'ar' => 'لم يحن دوره'],
            self::CURRENT => ['en' => 'To do now', 'ar' => 'مطلوب الآن'],
            self::AWAITING_APPROVAL => ['en' => 'Waiting for approval', 'ar' => 'بانتظار الاعتماد'],
            self::DONE => ['en' => 'Done', 'ar' => 'مكتمل'],
        ];
    }

    /** The period a day falls in, as the one key a run of it is opened under. */
    public static function slotFor(string $recurrence, CarbonImmutable $day): string
    {
        return match ($recurrence) {
            ControlVocabulary::MONTHLY => $day->format('Y-m'),
            ControlVocabulary::QUARTERLY => sprintf('%s-Q%d', $day->format('Y'), $day->quarter),
            ControlVocabulary::ANNUAL => $day->format('Y'),
            default => throw new InvalidArgumentException('Unknown recurrence: '.$recurrence.'.'),
        };
    }

    /**
     * The day this period's run opens: the same place in the period as the day it first started.
     *
     * A workflow that began on 31 January opens on the last day of a shorter month, not in the next.
     */
    public static function opensOn(string $recurrence, CarbonImmutable $firstStarted, CarbonImmutable $day): CarbonImmutable
    {
        $length = match ($recurrence) {
            ControlVocabulary::MONTHLY => 1,
            ControlVocabulary::QUARTERLY => 3,
            ControlVocabulary::ANNUAL => 12,
            default => throw new InvalidArgumentException('Unknown recurrence: '.$recurrence.'.'),
        };

        // Whole periods between the two days' periods, so the quarter is the calendar's quarter.
        $index = static fn (CarbonImmutable $at): int => intdiv($at->year * 12 + $at->month - 1, $length);

        return $firstStarted->addMonthsNoOverflow(($index($day) - $index($firstStarted)) * $length);
    }
}
