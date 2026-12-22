<?php

declare(strict_types=1);

namespace App\Domain\Legal\Work;

use App\Models\LegalWorkFailure;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Count a piece of legal work that gave up, so that somebody who keeps the platform running is told.
 *
 * Counting must not fail the worker a second time. Where the count itself cannot be written, the line in
 * the log is what is left of it.
 */
final class WorkFailures
{
    public const EVENT = 'legal.work_gave_up';

    /** @param  class-string  $job */
    public static function count(string $job, ?string $queueNumber, ?Throwable $because): void
    {
        $now = CarbonImmutable::now();
        $work = class_basename($job);
        $fault = $because === null ? null : class_basename($because);

        Log::error(self::EVENT, ['work' => $work, 'because' => $fault, 'job' => $queueNumber]);

        try {
            LegalWorkFailure::query()->upsert(
                [[
                    'work' => mb_substr($work, 0, 64), 'on_day' => $now->toDateString(), 'times' => 1,
                    'because' => $fault === null ? null : mb_substr($fault, 0, 120),
                    'last_job' => $queueNumber !== null && Str::isUuid($queueNumber) ? $queueNumber : null,
                    'first_at' => $now, 'last_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ]],
                ['work', 'on_day'],
                ['times' => DB::raw('legal_work_failures.times + 1'), 'because', 'last_job', 'last_at', 'updated_at'],
            );
        } catch (Throwable $e) {
            Log::error('legal.work_failure_not_counted', ['work' => $work, 'because' => class_basename($e)]);
        }
    }
}
