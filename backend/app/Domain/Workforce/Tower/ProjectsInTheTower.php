<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Tower;

use App\Domain\Workforce\Rhythm\OfficeHours;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceProject;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** The projects of the Chief of Staff, as the tower counts them. Whoever reads the office reads their titles on their own page too. */
final readonly class ProjectsInTheTower implements TellsTheTower
{
    public function __construct(private OfficeHours $hours) {}

    public function group(): string
    {
        return 'projects';
    }

    public function counts(WorkforceOffice $office, User $reader): array
    {
        $today = CarbonImmutable::now($this->hours->of($office)['zone'])->startOfDay();
        $in = static fn (string ...$states): Builder => WorkforceProject::query()->where('office_id', $office->id)->whereIn('state', $states);

        return [
            'open' => $in(...WorkforceProject::OPEN), 'stuck' => $in(WorkforceProject::STUCK),
            // A plan, or a result, that goes no further without a word of a person.
            'to_decide' => $in(WorkforceProject::PROPOSED, WorkforceProject::TO_DECIDE),
            'late' => $in(...WorkforceProject::OPEN)->where('due_on', '<', $today->toDateString()),
            'finished_today' => $in(WorkforceProject::COMPLETED)->where('state_at', '>=', $today->utc()),
        ];
    }

    public function lines(iterable $records, User $reader): array
    {
        $lines = [];

        foreach ($records as $one) {
            $lines[] = ['id' => (int) $one->id, 'title' => ['en' => (string) $one->title, 'ar' => (string) $one->title], 'state' => $one->state, 'at' => $one->state_at?->toIso8601String(), 'to' => '/workforce/projects/'.$one->id.'?office='.$one->office_id];
        }

        return $lines;
    }
}
