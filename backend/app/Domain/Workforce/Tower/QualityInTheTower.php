<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Tower;

use App\Domain\Legal\Work\WorkIsAbout;
use App\Domain\Workforce\Rhythm\OfficeHours;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceReview;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as Rows;
use Illuminate\Database\Eloquent\Relations\Relation;

/** The looks at results, as the tower counts them: what waits for one, what waits for this reader, what was given today. */
final readonly class QualityInTheTower implements TellsTheTower
{
    private const SENT_BACK = ['returned', 'refused'];

    public function __construct(private OfficeHours $hours) {}

    public function group(): string
    {
        return 'quality';
    }

    public function counts(WorkforceOffice $office, User $reader): array
    {
        $today = CarbonImmutable::now($this->hours->of($office)['zone'])->startOfDay();
        $all = static fn (): Builder => WorkforceReview::query()->where('office_id', $office->id);
        $given = static fn (): Builder => $all()->where('state', WorkforceReview::GIVEN)->where('given_at', '>=', $today->utc());

        return [
            'waiting' => $all()->where('state', WorkforceReview::WAITING), 'for_you' => $all()->where('state', WorkforceReview::WAITING)->where('reviewer_user_id', $reader->id),
            // For longer than a day: a result nobody looks at holds up whatever waits for it.
            'waiting_long' => $all()->where('state', WorkforceReview::WAITING)->where('created_at', '<', now()->subDay()->utc()),
            'given_today' => $given(), 'sent_back_today' => $given()->whereIn('verdict', self::SENT_BACK),
        ];
    }

    public function lines(iterable $records, User $reader): array
    {
        $about = WorkIsAbout::to($reader);
        $lines = [];

        foreach ((new Rows([...$records]))->loadMissing(['order.task' => static fn (Relation $task): Relation => $task->withoutGlobalScopes()]) as $one) {
            $task = $one->order?->task;
            $title = $task === null || $about->isClosed($task) ? null : (string) $task->title;
            $lines[] = ['id' => (int) $one->id, 'title' => ['en' => $title, 'ar' => $title], 'state' => $one->state, 'at' => ($one->given_at ?? $one->created_at)?->toIso8601String(), 'to' => '/workforce/quality/reviews/'.$one->id.'?office='.$one->office_id];
        }

        return $lines;
    }
}
