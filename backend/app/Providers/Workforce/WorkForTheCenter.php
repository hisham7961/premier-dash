<?php

declare(strict_types=1);

namespace App\Providers\Workforce;

use App\Domain\Enterprise\Contracts\RaisesAlerts;
use App\Domain\Enterprise\Contracts\TellsOfEmployees;
use App\Domain\Enterprise\Tower\Heard;
use App\Domain\Enterprise\Tower\PutOffHere;
use App\Domain\Enterprise\Tower\Raised\OfTheGuardians;
use App\Domain\Enterprise\Tower\Signal;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Said;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\OrderList;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Recovery\StuckWork;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What the employees have for the first page of the connectivity center: what they look into, and which work of theirs
 * does not go on without a person. It is read in their office, as whoever asks, and nothing private is in it.
 */
final readonly class WorkForTheCenter implements RaisesAlerts, TellsOfEmployees
{
    public const KIND = 'workforce.order';

    private const AT_MOST = 100;

    public function __construct(private OfficeContext $offices) {}

    public function from(): string
    {
        return 'workforce';
    }

    public function heard(User $reader, array $companies): Heard
    {
        [$signals, $behind, $off] = [[], 0, PutOffHere::of($reader, $companies)];

        foreach ($this->officesOf($reader, $companies) as $company => $office) {
            $rows = $this->offices->within($office, $reader, static fn (): Collection => self::shown(WorkforceOrder::query()->where('office_id', $office->id)
                ->where(static fn (Builder $any): Builder => $any->whereIn('id', StuckWork::of($office)->select('workforce_orders.id'))->orWhereIn('id', OrderList::overdue(WorkforceOrder::query()->where('workforce_orders.office_id', $office->id))->select('workforce_orders.id'))))
                ->with('task')->orderByRaw("array_position(array['urgent', 'high', 'normal', 'low'], priority::text)")->orderBy('id')->limit(self::AT_MOST + 1)->get());
            $behind += $rows->count() > self::AT_MOST ? 1 : 0;

            foreach ($rows->take(self::AT_MOST) as $one) {
                $severity = $one->priority === 'urgent' ? Severity::HIGH : Severity::MEDIUM;
                $until = $off->until($company, self::KIND, (int) $one->id, $severity);
                $stage = $one->stage instanceof Stage ? $one->stage->value : (string) $one->stage;
                $signals[] = new Signal(
                    'workforce', self::KIND, (int) $one->id, $company, $severity, $until === null ? Signal::OPEN : Signal::PUT_OFF, ($one->stage_at ?? $one->created_at)->toDateString(),
                    static fn (): array => ['title' => Said::of('enterprise_tower.workforce.'.($stage === Stage::Failed->value ? 'failed' : ($stage === Stage::Blocked->value ? 'blocked' : 'late')), ['title' => self::titleOf($one)]), 'says' => null],
                    self::pageOf($one), array_values(array_map(static fn (array $its): string => OfTheGuardians::KIND.':'.$its['id'], array_filter($one->sources ?? [], static fn (mixed $its): bool => is_array($its) && ($its['type'] ?? null) === 'strategy_incident'))),
                    ['operations'], due: $one->due_at?->toDateString(), sure: 'high', asOf: ($one->stage_at ?? $one->created_at)->toIso8601String(), until: $until,
                );
            }
        }

        return new Heard($signals, [], $behind);
    }

    public function of(User $reader, array $companies, int $most): array
    {
        $told = [];

        foreach ($this->officesOf($reader, $companies) as $company => $office) {
            $told[$company] = $this->offices->within($office, $reader, static function () use ($office, $most): array {
                $all = static fn (string|Stage ...$in): Builder => self::shown(WorkforceOrder::query()->where('office_id', $office->id))->whereIn('stage', array_map(static fn (Stage $one): string => $one->value, $in));
                $on = $all(Stage::Running, Stage::InReview)->with(['task', 'deployment.employee'])->orderByDesc('stage_at')->orderByDesc('id')->limit($most)->get();

                return [
                    'running' => $all(Stage::Running, Stage::InReview, Stage::Queued, Stage::RetryScheduled)->count(), 'waits_for_a_person' => $all(Stage::NeedsAnswer, Stage::NeedsApproval)->count(),
                    'stuck' => self::shown(StuckWork::of($office))->count(), 'link' => '/workforce/work?office='.$office->id,
                    'on' => $on->map(static fn (WorkforceOrder $one): array => [
                        'id' => (int) $one->id, 'title' => self::two(self::titleOf($one)), 'who' => ($name = self::nameOf($one)) === null ? null : self::two($name), 'stage' => $stage = $one->stage instanceof Stage ? $one->stage->value : (string) $one->stage,
                        'stage_said' => self::two(self::words('workforce_base.words.stage.'.$stage)), 'since' => ($one->stage_at ?? $one->created_at)->toIso8601String(), 'link' => self::pageOf($one),
                    ])->values()->all(),
                ];
            });
        }

        return $told;
    }

    /**
     * The office of each of these companies that is open to this reader now.
     *
     * @param  list<int>  $companies
     * @return array<int, WorkforceOffice>
     */
    private function officesOf(User $reader, array $companies): array
    {
        $open = OfficesInReach::of($reader);

        return $open === [] ? [] : $this->offices->upkeep(static fn (): array => WorkforceOffice::query()->whereKey($open)->where('kind', WorkforceOffice::COMPANY)->whereIn('legal_entity_id', $companies)->where('state', WorkforceOffice::ON)->orderBy('id')->get()
            ->mapWithKeys(static fn (WorkforceOffice $one): array => [(int) $one->legal_entity_id => $one])->all());
    }

    /** @param  Builder<WorkforceOrder>  $orders */
    private static function shown(Builder $orders): Builder
    {
        return $orders->whereNull('workforce_orders.private_to');
    }

    /** @return array{en: string, ar: string} */
    private static function titleOf(WorkforceOrder $one): array
    {
        $title = (string) $one->task?->title;

        return ['en' => $title === '' ? '#'.$one->id : $title, 'ar' => $title === '' ? '#'.$one->id : $title];
    }

    /** @return array{en: string, ar: string}|null */
    private static function nameOf(WorkforceOrder $one): ?array
    {
        $its = $one->deployment?->employee;

        return $its === null ? null : ['en' => (string) $its->name_en, 'ar' => (string) $its->name_ar];
    }

    private static function pageOf(WorkforceOrder $one): string
    {
        return '/workforce/work/'.$one->id.'?office='.$one->office_id;
    }

    /** @return array{en: string, ar: string} */
    private static function words(string $key): array
    {
        return ['en' => (string) __($key, [], 'en'), 'ar' => (string) __($key, [], 'ar')];
    }

    /** @param  array{en: string, ar: string}  $what */
    private static function two(array $what): Said
    {
        return Said::of('enterprise_tower.as_told', ['what' => $what]);
    }
}
