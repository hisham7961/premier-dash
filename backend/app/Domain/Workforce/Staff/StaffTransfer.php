<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficeIsClosed;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceOffice;
use Illuminate\Support\Facades\DB;

/**
 * An employee goes to the office of another company: it ends here, with its work handed over first, and there it begins
 * as a draft with the terms of its role, which are written, tested and approved there. Its name and its look go along.
 * Nothing it knew, did or had does, no desk either, nor what was written about it here; and neither office tells of
 * the other.
 */
final readonly class StaffTransfer
{
    public function __construct(private StaffDesk $desk, private OfficeContext $offices) {}

    /**
     * @param  WorkforceDeployment  $deployment  as whoever decides saw it
     * @param  bool  $really  whether it is done, or only found out what stands in the way
     * @return array{0: WorkforceDeployment|null, 1: list<string>} the draft there; what stands in the way
     */
    public function to(WorkforceDeployment $deployment, int $there, ?string $reason, ?WorkforceDeployment $successor, User $by, bool $really = true): array
    {
        $employee = $deployment->employee()->firstOrFail();
        $here = (int) $deployment->office_id;

        if ($there === $here || ! in_array($employee->kind, [WorkforceEmployee::DEDICATED, WorkforceEmployee::GROUP, WorkforceEmployee::SHARED], true)) {
            return [null, [$there === $here ? 'works_here_already' : 'assistant_stays_with_its_person']];
        }

        $draft = null;

        try {
            DB::transaction(function () use ($deployment, $employee, $here, $there, $reason, $successor, $by, $really, &$draft): void {
                // The same order whichever way somebody goes, so that two who go opposite ways never wait for each other.
                foreach (collect([$here, $there])->sort() as $office) {
                    StaffPlaces::oneAtATime((new WorkforceOffice)->forceFill(['id' => $office]));
                }

                $draft = $this->draftThere($employee, $there, $by);
                $problems = $this->desk->move($deployment, WorkforceDeployment::RETIRED, $by, $reason, ['successor' => $successor]);

                if ($problems !== []) {
                    throw new NothingDone($problems);
                }

                if (! $really) {
                    throw new OnlyForeseen;
                }
            });
        } catch (NothingDone $stopped) {
            return [null, $stopped->problems];
        } catch (OnlyForeseen) {
            return [null, []];
        }

        return [$draft, []];
    }

    private function draftThere(WorkforceEmployee $employee, int $there, User $by): WorkforceDeployment
    {
        $isShared = $employee->kind === WorkforceEmployee::SHARED;

        try {
            [$draft, $problems] = $this->offices->within($there, $by, fn (WorkforceOffice $office): array => $this->desk->draft($office, new EmployeeDraft(
                template: $employee->template_key,
                kind: $isShared ? WorkforceEmployee::SHARED : ($office->isOfAGroup() ? WorkforceEmployee::GROUP : WorkforceEmployee::DEDICATED),
                shared: $isShared ? (int) $employee->id : null,
                words: $employee->only(['name_en', 'name_ar']) + ($employee->template_key !== null ? [] : ['title_en' => __('workforce_board.called.unnamed', locale: 'en'), 'title_ar' => __('workforce_board.called.unnamed', locale: 'ar')]),
                look: $employee->look === [] ? null : $employee->look,
            ), $by));
        } catch (OfficeIsClosed $closed) {
            throw new NothingDone([$closed->why === OfficesInReach::NOT_THERE ? 'office_is_not_there' : 'office_is_closed']);
        }

        if ($problems !== []) {
            // Told as what stands in the way there, so that nobody looks for it here.
            throw new NothingDone(array_map(static fn (string $one): string => in_array($one, ['not_permitted', 'name_is_taken', 'name_of_a_colleague', 'is_here_already'], true) ? 'there_'.$one : $one, $problems));
        }

        return $draft;
    }
}
