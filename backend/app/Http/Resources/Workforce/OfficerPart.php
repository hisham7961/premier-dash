<?php

declare(strict_types=1);

namespace App\Http\Resources\Workforce;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Officer\OfficerPages;
use App\Domain\Workforce\Staff\Officers;
use App\Http\Resources\Strategy\OfficerAnswer;
use App\Http\Support\OfficerView;
use App\Models\LegalEntity;
use App\Models\LegalOfficerMandate;
use App\Models\LegalOfficerProposal;
use App\Models\LegalOfficerRun;
use App\Models\StrategyOfficerRun;
use App\Models\StrategyOfficerStep;
use App\Models\User;
use App\Models\WorkforceOffice;

/**
 * The officer of law or strategy as its own center tells it, for each company of the office: whether it works, by
 * whose leave, what it did last and what waits for a yes. Nothing is worked out here, and nothing is changed here.
 */
final readonly class OfficerPart
{
    private const RUNS = 5;

    public function __construct(private OfficerView $law, private OfficerAnswer $strategy) {}

    /** @return array<string, mixed> */
    public function of(string $officer, WorkforceOffice $office, User $reader): array
    {
        $takes = $officer === Officers::LEGAL ? P::LEGAL_VIEW : P::STRATEGY_VIEW;

        return ['officer' => $officer, 'companies' => LegalEntity::query()->whereKey($office->companyIds())->orderBy('id')->get()->map(function (LegalEntity $company) use ($officer, $takes, $reader): array {
            $named = ['company' => ['id' => (int) $company->id, 'name' => $company->displayName('en'), 'name_ar' => $company->displayName('ar')]];

            return match (true) {
                ! CompanyAuthority::holdsForEntity($reader, $takes, (int) $company->id) => [...$named, 'why' => 'not_permitted'],
                $officer === Officers::LEGAL => [...$named, 'why' => null, ...$this->ofTheLaw($company)],
                default => [...$named, 'why' => null, ...$this->ofStrategy($company, $reader)],
            };
        })->all()];
    }

    /** @return array<string, mixed> */
    private function ofTheLaw(LegalEntity $company): array
    {
        $mandate = LegalOfficerMandate::query()->where('legal_entity_id', $company->id)->with(['grantor:id,name', 'ender:id,name'])->first();
        $leave = $this->law->leave($mandate, $company);
        $runs = LegalOfficerRun::query()->where('legal_entity_id', $company->id)->with(OfficerView::RUN_WITH)->latest('id')->limit(self::RUNS)->get();

        return [
            'to' => '/legal/officer?entity='.$company->id,
            'state' => match (true) {
                $leave === null => 'no_leave', ! $leave['stands'] => 'mandate_ended',
                $runs->contains(static fn (LegalOfficerRun $one): bool => $one->state === LegalOfficerRun::RUNNING) => 'at_work',
                $runs->isEmpty() => 'never_worked', default => 'rests_until_due',
            },
            'mandate' => $leave === null ? null : ['given_by' => $leave['given_by']['name'] ?? null, 'since' => $leave['given_at'], 'until' => null, 'next_at' => $leave['next_at'], 'may' => count($leave['operations'])],
            'pause' => null,
            'waiting' => LegalOfficerProposal::query()->where('legal_entity_id', $company->id)->waiting()->count(),
            'runs' => $runs->map(function (LegalOfficerRun $one): array {
                $told = $this->law->run($one);

                return ['id' => $told['id'], 'at' => $told['started_at'], 'state' => $told['state']['code'], 'name' => $told['state']['en'], 'name_ar' => $told['state']['ar'], 'to' => $told['to']];
            })->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function ofStrategy(LegalEntity $company, User $reader): array
    {
        $told = $this->strategy->officer($company, $reader);
        $runs = StrategyOfficerRun::query()->where('legal_entity_id', $company->id)->with(['stoppedBy', 'mandate'])->orderByDesc('on_day')->limit(self::RUNS)->get();
        $mandate = $told['mandate'];

        return [
            'to' => OfficerPages::officer((int) $company->id), 'state' => $told['state'],
            'mandate' => $mandate === null ? null : ['given_by' => $mandate['approved_by'] ?? null, 'since' => $mandate['approved_at'] ?? null, 'until' => $mandate['until'] ?? null, 'next_at' => null, 'may' => null],
            'pause' => $told['pause'],
            'waiting' => StrategyOfficerStep::query()->where('legal_entity_id', $company->id)->where('state', StrategyOfficerStep::WAITS_FOR_A_YES)->count() + ($told['proposed'] === null ? 0 : 1),
            'runs' => array_map(static fn (array $one): array => ['id' => $one['id'], 'at' => $one['on_day'], 'state' => $one['state'], 'name' => null, 'name_ar' => null, 'to' => OfficerPages::officer((int) $company->id)], $this->strategy->runs($runs)),
        ];
    }
}
