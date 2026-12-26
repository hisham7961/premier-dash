<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Base;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficeDesk;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Staff\Officers;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\OpenOfficeRequest;
use App\Http\Requests\Workforce\PutOfficeStateRequest;
use App\Http\Requests\Workforce\TurnWorkforceRequest;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\WorkforceOffice;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** The offices somebody can choose between, those they could open, and the switch above all of them. */
final class OfficesController extends Controller
{
    public function __construct(private readonly OfficeDesk $desk, private readonly WorkforceSwitch $switch, private readonly LegalEntityContext $entities, private readonly Officers $officers, private readonly OfficeClock $clock) {}

    public function index(Request $request): JsonResponse
    {
        return $this->told($request->user());
    }

    public function turnCenter(TurnWorkforceRequest $request): JsonResponse
    {
        return $this->answered($this->switch->turn($request->boolean('on'), $request->user(), $request->validated('reason')), $request->user());
    }

    public function store(OpenOfficeRequest $request): JsonResponse
    {
        $by = $request->user();
        $asked = array_map(intval(...), array_values($request->validated('legal_entities')));

        // A company they may not know of is not there, before anything else is said.
        if ($by->isFromOutside() || array_diff($asked, LegalEntityContext::grantedTo($by)) !== []) {
            throw (new ModelNotFoundException)->setModel(LegalEntity::class, $asked);
        }

        if (! OfficeDesk::mayOpen($by, $asked)) {
            return Refusal::because(['not_permitted'], 'workforce_base', 403);
        }

        $companies = $this->entities->runOverThese($by, $asked, static fn (): array => LegalEntity::query()->whereKey($asked)->get()->all());

        if (count($companies) === 1) {
            $this->officers->takeTheirPlace($this->desk->forCompany($companies[0], $by), $by);

            return $this->told($by, 201);
        }

        [$group, $problems] = $this->desk->forGroup($companies, ['en' => (string) $request->validated('name_en'), 'ar' => (string) $request->validated('name_ar')], $by);
        $group === null || $this->officers->takeTheirPlace($group, $by);

        return $this->answered($problems, $by, 201);
    }

    public function put(PutOfficeStateRequest $request, WorkforceOffice $office): JsonResponse
    {
        $problems = $this->desk->put($office, $request->validated('state'), $request->user(), $request->validated('reason'));

        // A mandate may have been given while the office was off.
        if ($problems === [] && $request->validated('state') === WorkforceOffice::ON) {
            $this->officers->takeTheirPlace($office, $request->user());
        }

        return $this->answered($problems, $request->user());
    }

    /** @param  list<string>  $problems */
    private function answered(array $problems, User $reader, int $status = 200): JsonResponse
    {
        return $problems === [] ? $this->told($reader, $status) : Refusal::because($problems, 'workforce_base');
    }

    private function told(User $reader, int $status = 200): JsonResponse
    {
        $offices = OfficesInReach::known($reader);
        $granted = LegalEntityContext::grantedTo($reader);
        $names = $this->entities->runOverGranted($reader, static fn (): Collection => LegalEntity::query()->whereKey($reader->isFromOutside() ? [] : $granted)->orderBy('id')->get()->keyBy('id'));
        $with = array_map(static fn (array $one): int => (int) $one[0]->legal_entity_id, $offices);
        $whole = CompanyAuthority::withAllTheirBooks($reader, $names->keys()->map(intval(...))->all());

        $rows = [
            // The name of a group is told to whoever may view one.
            ...array_map(fn (array $one): array => $this->office($one[0], $one[1], $reader, $names),
                array_filter($offices, static fn (array $one): bool => ! $one[0]->isOfAGroup() || $one[1] !== OfficesInReach::NOT_PERMITTED)),
            ...$names->except($with)->map(static fn (LegalEntity $company): array => [
                'id' => null, 'kind' => WorkforceOffice::COMPANY, 'name' => $company->displayName('en'), 'name_ar' => $company->displayName('ar'),
                'companies' => [self::company($company)], 'state' => 'none', 'state_reason' => null, 'state_at' => null,
                'why' => in_array((int) $company->id, $whole, true) ? null : OfficesInReach::PART_OF_THE_BOOKS,
                'may' => OfficeDesk::mayOpen($reader, [(int) $company->id]) ? ['open'] : [],
            ])->values()->all(),
        ];

        return response()->json(['data' => [
            'on' => $this->switch->isOn(),
            'may' => $reader->hasPermission(P::WORKFORCE_ADMINISTER) ? ['turn'] : [],
            'offices' => array_values($rows),
        ]], $status);
    }

    /**
     * @param  Collection<int, LegalEntity>  $names
     * @return array<string, mixed>
     */
    private function office(WorkforceOffice $office, ?string $why, User $reader, Collection $names): array
    {
        $companies = $names->only($office->companyIds())->values();
        // Whoever cannot enter it for another reason than the switch may do nothing to it either.
        $knows = in_array($why, [null, OfficesInReach::OFF], true);
        $may = static fn (string $to): bool => $knows && array_any(OfficeDesk::takes($office->state, $to), static fn (string $one): bool => OfficesInReach::holdsFor($reader, $one, $office));
        $turns = $knows && OfficesInReach::holdsFor($reader, P::WORKFORCE_ADMINISTER, $office);

        return [
            'id' => (int) $office->id,
            'kind' => $office->kind,
            'name' => $office->isOfAGroup() ? $office->name_en : $companies->first()?->displayName('en'),
            'name_ar' => $office->isOfAGroup() ? $office->name_ar : $companies->first()?->displayName('ar'),
            'companies' => $companies->map(self::company(...))->all(),
            'state' => $office->state,
            'state_reason' => $knows ? $office->state_reason : null,
            'state_at' => $knows ? $office->state_at?->toIso8601String() : null,
            'why' => $why,
            // By which every moment in it is told.
            'clock' => $why === null ? $this->clock->told($office) : null,
            'may' => array_keys(array_filter([
                'enter' => $why === null,
                'turn' => $turns,
                'stop' => in_array($office->state, [WorkforceOffice::ON, WorkforceOffice::PAUSED], true) && $may(WorkforceOffice::STOPPED),
                // A pause or a stop, by whoever may lift that one.
                'lift' => in_array($office->state, [WorkforceOffice::PAUSED, WorkforceOffice::STOPPED], true) && $may(WorkforceOffice::ON),
            ])),
        ];
    }

    /** @return array{id: int, name: string, name_ar: string} */
    private static function company(LegalEntity $company): array
    {
        return ['id' => (int) $company->id, 'name' => $company->displayName('en'), 'name_ar' => $company->displayName('ar')];
    }
}
