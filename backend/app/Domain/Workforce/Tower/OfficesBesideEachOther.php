<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Tower;

use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Rhythm\OfficeHours;
use App\Models\User;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The control towers of the offices a reader may open, one beside the other. Each is counted inside its own office,
 * by the queries of its own tower, and nothing is ever added up over two of them: every office ends its day by its
 * own clock. Of an office that is closed to the reader nothing is said, not even that there are more.
 */
final readonly class OfficesBesideEachOther
{
    /** What is wrong stands here whole, or an office of which the tower calls something wrong would be told as one without a fault. @var list<string> */
    public const COUNTS = [
        'employees.at_work', 'employees.busy',
        'work.open', 'work.late', 'work.stuck', 'work.at_risk', 'work.needs_answer', 'work.needs_approval', 'work.in_review', 'work.done_today', 'work.failed_today',
        'schedules.missed', 'schedules.due_and_waiting', 'schedules.stopped',
        'approvals.for_you', 'projects.stuck', 'projects.late', 'quality.waiting_long', 'quality.for_you',
    ];

    public const OFF = 'the_office_is_off';

    public const NOT_COUNTED = 'it_could_not_be_counted';

    public const COSTS_WITHHELD = 'its_costs_are_not_open_to_you';

    public function __construct(private Tower $tower, private OfficeContext $offices, private OfficeHours $hours) {}

    /** @return LengthAwarePaginator<int, array<string, mixed>> in the order the houses of the group stand in */
    public function page(User $reader, int $page): LengthAwarePaginator
    {
        $size = (int) config('premier.workforce.picture.houses');
        // One that is only turned off is known to whoever could open it otherwise, and to nobody else.
        $theirs = array_values(array_filter(OfficesInReach::known($reader), static fn (array $one): bool => in_array($one[1], [null, OfficesInReach::OFF], true)));
        usort($theirs, static fn (array $a, array $b): int => [! $a[0]->isOfAGroup(), $a[0]->id] <=> [! $b[0]->isOfAGroup(), $b[0]->id]);
        $shown = array_slice($theirs, ($page - 1) * $size, $size);
        $offices = new Collection(array_column($shown, 0));
        $offices->loadMissing(['legalEntity' => static fn ($company) => $company->withoutGlobalScopes()]);
        WorkforceOffice::ahead($offices);
        $holds = $this->holdsOver($offices);

        return new LengthAwarePaginator(array_map(fn (array $one): array => $this->told($one[0], $one[1] === null, $reader, $holds), $shown), count($theirs), $size, $page);
    }

    /**
     * @param  Collection<int, WorkforceHold>  $holds
     * @return array<string, mixed> `why` in place of the counts, `cost_why` in place of what today cost
     */
    private function told(WorkforceOffice $office, bool $isOn, User $reader, Collection $holds): array
    {
        $hold = $isOn ? $holds->first(static fn (WorkforceHold $one): bool => $one->scope === WorkforceHold::EVERYTHING || (int) $one->office_id === (int) $office->id) : null;

        return [
            'id' => (int) $office->id, 'kind' => $office->kind, 'name' => $office->displayName('en'), 'name_ar' => $office->displayName('ar'), 'state' => $office->state, 'zone' => $this->hours->of($office)['zone'],
            'held' => $hold === null ? null : ['scope' => $hold->scope, 'kind' => $hold->kind, 'since' => $hold->asked_at->toIso8601String()],
        ] + ($isOn ? $this->counted($office, $reader) : self::without(self::OFF));
    }

    /** @return array{counts: array<string, array<string, int>>|null, why: string|null, cost_today: array<string, mixed>|null, cost_why: string|null} */
    private function counted(WorkforceOffice $office, User $reader): array
    {
        try {
            // A failure in one office is its own, and the others are told as if nothing had been.
            return DB::transaction(fn (): array => $this->offices->within($office, $reader, function (WorkforceOffice $office, User $reader): array {
                $cost = $this->tower->costToday($office, $reader);

                return ['counts' => Tower::numbers($this->tower->counts($office, $reader, self::COUNTS)), 'why' => null, 'cost_today' => $cost, 'cost_why' => $cost === null ? self::COSTS_WITHHELD : null];
            }));
        } catch (Throwable $e) {
            report($e);

            return self::without(self::NOT_COUNTED);
        }
    }

    /** @return array{counts: null, why: string, cost_today: null, cost_why: null} */
    private static function without(string $why): array
    {
        return ['counts' => null, 'why' => $why, 'cost_today' => null, 'cost_why' => null];
    }

    /**
     * What rests as a whole, read once for them all: everything before a single office.
     *
     * @param  Collection<int, WorkforceOffice>  $offices
     * @return Collection<int, WorkforceHold>
     */
    private function holdsOver(Collection $offices): Collection
    {
        return WorkforceHold::query()->whateverTheOffice()->standing()
            ->where(static fn (Builder $either): Builder => $either->where('scope', WorkforceHold::EVERYTHING)
                ->orWhere(static fn (Builder $one): Builder => $one->where('scope', WorkforceHold::OFFICE)->whereIn('office_id', $offices->modelKeys())))
            ->orderByRaw('case when scope = ? then 0 else 1 end', [WorkforceHold::EVERYTHING])->orderBy('id')->get();
    }
}
