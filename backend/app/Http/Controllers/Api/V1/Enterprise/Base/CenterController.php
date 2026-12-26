<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Base;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Center\Area;
use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Enterprise\Center\OpenCompanies;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\TurnEnterpriseRequest;
use App\Http\Support\Refusal;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use App\Models\EnterpriseSwitchRow;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The center as one reader has it: whether it is on, for which companies it is open to them, and its nine areas. */
final class CenterController extends Controller
{
    /** Open, and nothing stops its work. */
    private const ON = 'on';

    public function __construct(private readonly EnterpriseSwitch $switch, private readonly Areas $areas, private readonly LegalEntityContext $entities) {}

    public function show(Request $request): JsonResponse
    {
        return $this->told($request->user());
    }

    public function turnCenter(TurnEnterpriseRequest $request): JsonResponse
    {
        return $this->turned(null, $request);
    }

    public function turnCompany(TurnEnterpriseRequest $request, EnterpriseScope $scope): JsonResponse
    {
        return $this->turned($scope->company(), $request);
    }

    private function turned(?LegalEntity $company, TurnEnterpriseRequest $request): JsonResponse
    {
        $problems = $this->switch->turn($company, $request->boolean('on'), $request->user(), $request->validated('reason'));

        return $problems === [] ? $this->told($request->user()) : Refusal::because($problems, 'enterprise_base');
    }

    private function told(User $reader): JsonResponse
    {
        $center = $this->switch->center();
        $mayTurn = $reader->hasPermission(Permissions::ENTERPRISE_ADMINISTER);

        return response()->json(['data' => [
            'on' => $center['on'],
            'since' => $center['since'],
            'by' => $mayTurn && $center['by'] !== null ? User::query()->whereKey($center['by'])->value('name') : null,
            'reason' => $mayTurn ? $center['reason'] : null,
            'may' => $mayTurn ? ['turn'] : [],
            'companies' => $reader->isFromOutside() ? [] : $this->companies($reader),
            'areas' => array_map(static fn (array $one): array => [
                'key' => $one['area']->key,
                'title' => $one['area']->title(),
                'about' => $one['area']->about(),
                'state' => $one['state'],
                'needs' => $one['state'] === Areas::CLOSED ? self::lacks($one['area'], $reader) : null,
                'views' => $one['views'],
            ], $this->areas->for($reader)),
            'leads_to' => Areas::LEADS_TO,
        ]]);
    }

    /** @return list<array<string, mixed>> */
    private function companies(User $reader): array
    {
        $open = OpenCompanies::of($reader);
        $stopped = $this->switch->stoppedAmong($open);
        $turns = CompanyAuthority::withAllTheirBooks($reader, array_values(array_filter(
            LegalEntityContext::grantedTo($reader),
            static fn (int $one): bool => CompanyAuthority::holdsForEntity($reader, Permissions::ENTERPRISE_ADMINISTER, $one),
        )));

        [$named, $books, $sources, $turned] = $this->entities->runOverGranted($reader, static fn (): array => [
            LegalEntity::query()->orderBy('id')->get(),
            LegalEntityCompany::query()->where('link_state', LegalEntityCompany::VERIFIED)->orderBy('company_id')->get(['legal_entity_id', 'company_id'])->groupBy('legal_entity_id'),
            // The account can be held by another company than the one its source was given to: only how many is read of it.
            $open === [] ? collect() : ConnectSource::query()->whereIn('legal_entity_id', $open)->where('state', ConnectSource::GIVEN)->groupBy('legal_entity_id')
                ->selectRaw('legal_entity_id, count(*) as many, count(*) filter (where connect_account_id in (select id from connect_accounts where state = ?)) as active', [ConnectAccount::ACTIVE])
                ->toBase()->get()->keyBy('legal_entity_id'),
            // Who turned it and why is for whoever may turn it.
            $turns === [] ? collect() : EnterpriseSwitchRow::query()->with('turnedBy:id,name')->whereIn('legal_entity_id', $turns)->get()->keyBy('legal_entity_id'),
        ]);

        return $named->map(static function (LegalEntity $company) use ($reader, $open, $stopped, $turns, $books, $sources, $turned): array {
            $id = (int) $company->id;
            $isOpen = in_array($id, $open, true);
            $state = match (true) {
                ! $isOpen => (string) OpenCompanies::whyNot($reader, $id),
                in_array($id, $stopped, true) => EnterpriseSwitch::STOPPED,
                default => self::ON,
            };

            return [
                'id' => $id,
                'name' => $company->displayName('en'),
                'name_ar' => $company->displayName('ar'),
                // Those of its books this reader holds: choosing the company brings them into view.
                'books' => CompanyContext::heldBy($reader, $books->get($id, collect())->pluck('company_id')->map(intval(...))->unique()->values()->all()),
                // Closed to them for another reason than the switch, whether it is on is not told.
                'on' => $isOpen ? true : ($state === EnterpriseSwitch::OFF ? false : null),
                'state' => $state,
                // How many sources somebody gave to it. Not asked where it is closed, which is not none.
                'sources' => $isOpen ? (int) ($sources->get($id)->many ?? 0) : null,
                // Those of them whose account is active. Nothing is read through any other, however many were given.
                'sources_active' => $isOpen ? (int) ($sources->get($id)->active ?? 0) : null,
                'may' => in_array($id, $turns, true) ? ['turn'] : [],
                'since' => $turned->get($id)?->turned_at?->toIso8601String(),
                'by' => $turned->get($id)?->turnedBy?->name,
                'reason' => $turned->get($id)?->turned_because,
            ];
        })->values()->all();
    }

    /** @return array{en: string, ar: string} */
    private static function lacks(Area $area, User $reader): array
    {
        return array_combine(['en', 'ar'], MissingPermission::said((string) $area->permission, $reader));
    }
}
