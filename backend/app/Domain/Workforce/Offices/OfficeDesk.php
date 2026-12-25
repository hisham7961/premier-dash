<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Offices;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Workforce\Contracts\Seats;
use App\Domain\Workforce\Governance\HoldBook;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOfficeMember;
use Illuminate\Support\Facades\DB;

/** The only writer of offices: makes them, and turns them on, off, to a pause and to a stop. */
final readonly class OfficeDesk
{
    public function __construct(private OfficeTrail $trail, private WorkforceSwitch $switch, private OfficeContext $offices, private Seats $seats, private HoldBook $holds) {}

    /** The office of a company. It is made off where there is none yet, and two at once make one. */
    public function forCompany(LegalEntity $company, ?User $by = null): WorkforceOffice
    {
        return $this->offices->upkeep(fn (): WorkforceOffice => WorkforceOffice::query()->where('legal_entity_id', $company->id)->first()
            ?? DB::transaction(function () use ($company, $by): WorkforceOffice {
                $office = WorkforceOffice::query()->createOrFirst(['legal_entity_id' => $company->id], ['kind' => WorkforceOffice::COMPANY, 'companies_count' => 1, 'created_by' => $by?->id]);

                if ($office->wasRecentlyCreated) {
                    $this->takeIn($office, [(int) $company->id], $by);
                }

                return $office->refresh();
            }));
    }

    /**
     * The office of several companies, named now and for good. Asked again for the same companies it is a second
     * office of theirs, as a person may want for another purpose.
     *
     * @param  list<LegalEntity>  $companies
     * @param  array{en: string, ar: string}  $names
     * @return array{0: WorkforceOffice|null, 1: list<string>} what stands in the way, in the keys of `workforce_base.problems`
     */
    public function forGroup(array $companies, array $names, User $by): array
    {
        $ids = array_values(array_unique(array_map(static fn (LegalEntity $one): int => (int) $one->id, $companies)));
        $names = array_map(trim(...), $names);
        $problems = array_keys(array_filter([
            'name_several_companies' => count($ids) < 2,
            'name_the_group' => $names['en'] === '' || $names['ar'] === '',
            'not_permitted' => ! self::mayOpen($by, $ids),
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        return [$this->offices->upkeep(fn (): WorkforceOffice => DB::transaction(function () use ($ids, $names, $by): WorkforceOffice {
            $office = WorkforceOffice::query()->create([
                'kind' => WorkforceOffice::GROUP, 'companies_count' => count($ids), 'name_en' => $names['en'], 'name_ar' => $names['ar'], 'created_by' => $by->id,
            ]);
            $this->takeIn($office, $ids, $by);

            return $office->refresh();
        })), []];
    }

    /** @return list<string> what stands in the way, in the keys of `workforce_base.problems` */
    public function turn(WorkforceOffice $office, bool $on, User $by, ?string $reason = null): array
    {
        return $this->put($office, $on ? WorkforceOffice::ON : WorkforceOffice::OFF, $by, $reason);
    }

    /**
     * Whoever holds one of these may put an office from one state into another.
     *
     * @return list<string>
     */
    public static function takes(string $from, string $to): array
    {
        return [Permissions::WORKFORCE_ADMINISTER, ...match (true) {
            in_array(WorkforceOffice::OFF, [$from, $to], true) => [],
            $from === WorkforceOffice::STOPPED && $to !== WorkforceOffice::STOPPED => [Permissions::WORKFORCE_GOVERN],
            default => [Permissions::WORKFORCE_STOP],
        }];
    }

    /**
     * Any of its four states. Turning it on or off is for whoever administers the center; a pause, a stop and the
     * way back from them to work are for whoever may stop work as well.
     *
     * @return list<string> what stands in the way, in the keys of `workforce_base.problems`
     */
    public function put(WorkforceOffice $office, string $state, User $by, ?string $reason = null): array
    {
        return $this->offices->upkeep(fn (): array => DB::transaction(function () use ($office, $state, $by, $reason): array {
            HoldBook::holdTheWorkUnder($office);
            $row = WorkforceOffice::query()->whereKey($office->id)->lockForUpdate()->firstOrFail();
            // A pause is lifted by whoever may set one. A stop only by whoever governs or administers, who says why.
            $lifts = $row->state === WorkforceOffice::STOPPED && $state !== WorkforceOffice::STOPPED;
            $why = OfficesInReach::whyNot($by, (int) $row->id);
            $problems = match (true) {
                ! in_array($state, WorkforceOffice::STATES, true) => ['state_not_known'],
                ! in_array($why, [null, OfficesInReach::OFF], true),
                ! array_any(self::takes($row->state, $state), static fn (string $one): bool => OfficesInReach::holdsFor($by, $one, $row)) => ['not_permitted'],
                $state !== WorkforceOffice::OFF && ! $this->switch->isOn() => ['center_is_off'],
                in_array($state, [WorkforceOffice::PAUSED, WorkforceOffice::STOPPED], true) && $row->state === WorkforceOffice::OFF => ['office_is_off'],
                in_array($state, [WorkforceOffice::PAUSED, WorkforceOffice::STOPPED], true) && trim((string) $reason) === '' => ['say_why'],
                $lifts && trim((string) $reason) === '' => ['say_why_it_goes_on'],
                default => [],
            };

            if ($problems === [] && $row->state !== $state) {
                $before = $row->state;
                $row->forceFill(['state' => $state, 'state_reason' => $reason, 'state_by' => $by->id, 'state_at' => now(), 'lock_version' => $row->lock_version + 1])->save();
                $this->trail->write('workforce.office.state_changed', $row, $row, $by, ['state' => ['from' => $before, 'to' => $state]]);
                in_array($state, [WorkforceOffice::PAUSED, WorkforceOffice::STOPPED], true)
                    ? $this->holds->begins($row, WorkforceHold::OFFICE, null, (string) $reason, $by, $state === WorkforceOffice::STOPPED ? WorkforceHold::STOP : WorkforceHold::PAUSE)
                    : $this->holds->ends($row, WorkforceHold::OFFICE, null, $by, $reason);
            }

            // Whoever asked goes on with what stands now.
            $office->setRawAttributes($row->getAttributes(), true);

            return $problems;
        }));
    }

    /**
     * Whether somebody may open an office of these companies: they hold each of them whole and administer the
     * center for each, and for several may view a group and companies together.
     *
     * @param  list<int>  $companies
     */
    public static function mayOpen(User $by, array $companies): bool
    {
        $needs = [Permissions::WORKFORCE_VIEW, Permissions::WORKFORCE_ADMINISTER, ...(count($companies) > 1 ? [Permissions::WORKFORCE_VIEW_GROUP, Permissions::REPORTS_VIEW_COMBINED] : [])];

        return $companies !== [] && ! $by->isFromOutside()
            && array_diff($companies, LegalEntityContext::grantedTo($by)) === []
            && array_diff($companies, CompanyAuthority::withAllTheirBooks($by, $companies)) === []
            && array_all($needs, static fn (string $permission): bool => array_all($companies, static fn (int $company): bool => CompanyAuthority::holdsForEntity($by, $permission, $company)));
    }

    /** @param  list<int>  $companies */
    private function takeIn(WorkforceOffice $office, array $companies, ?User $by): void
    {
        foreach ($companies as $company) {
            WorkforceOfficeMember::query()->create(['office_id' => $office->id, 'legal_entity_id' => $company]);
        }

        $this->trail->write('workforce.office.opened', $office->load('members'), $office, $by);
        // The house stands before anybody works in it.
        $this->seats->settle($office, 'office_opened');
    }
}
