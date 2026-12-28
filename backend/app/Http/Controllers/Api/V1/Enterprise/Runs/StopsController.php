<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Runs;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Connect\Manifest\ManifestCheck;
use App\Domain\Connect\Runs\InWords;
use App\Domain\Connect\Runs\Stops;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Runs\StopEverywhereRequest;
use App\Http\Requests\Enterprise\Runs\StopRequest;
use App\Http\Requests\Enterprise\Runs\WhyRequest;
use App\Models\ConnectAccount;
use App\Models\ConnectStop;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Reading that is stopped: of one account, one provider, one area or a whole company, and everywhere at once. */
final class StopsController extends Controller
{
    use SaysWhyNotRead;

    private const WITH = ['account', 'stopper', 'lifter'];

    public function __construct(private readonly Stops $stops, private readonly EnterpriseScope $scope) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => ConnectStop::query()->with(self::WITH)->standing()->orderByDesc('id')->get()->map(static fn (ConnectStop $stop): array => self::told($stop, $request->user()))->all(),
            'before' => ConnectStop::query()->with(self::WITH)->whereNotNull('lifted_at')->orderByDesc('lifted_at')->limit(20)->get()->map(static fn (ConnectStop $stop): array => self::told($stop, $request->user()))->all(),
            'everywhere' => $this->everywhere(),
            'areas' => array_map(self::area(...), ManifestCheck::AREAS),
        ]);
    }

    public function store(StopRequest $request): JsonResponse
    {
        $what = match ($request->validated('scope')) {
            ConnectStop::ACCOUNT => ConnectAccount::query()->findOrFail($request->integer('account_id')),
            ConnectStop::PROVIDER => $request->validated('provider'),
            default => null,
        };
        $stop = $this->stops->stop($this->scope->company(), $what, $request->validated('why'), self::until($request->validated('until')), $request->user(), $request->validated('area'));

        return response()->json(['data' => self::told($stop->load(self::WITH), $request->user())], $stop->wasRecentlyCreated ? 201 : 200);
    }

    public function lift(WhyRequest $request, int $entity, ConnectStop $stop): JsonResponse
    {
        return response()->json(['data' => self::told($this->stops->lift($stop, $request->validated('why'), $request->user())->load(self::WITH), $request->user())]);
    }

    public function stopEverywhere(StopEverywhereRequest $request): JsonResponse
    {
        $this->stops->stopEverywhere($request->validated('provider'), $request->validated('why'), self::until($request->validated('until')), $request->user());

        return response()->json(['data' => $this->everywhere()]);
    }

    public function liftEverywhere(StopEverywhereRequest $request): JsonResponse
    {
        $this->stops->liftEverywhere($request->validated('provider'), $request->user());

        return response()->json(['data' => $this->everywhere()]);
    }

    /** @return list<array<string, mixed>> */
    private function everywhere(): array
    {
        $told = [];

        // Who stopped it and in which words stands with whoever administers the platform.
        foreach ($this->stops->everywhere() as $what => $stop) {
            $told[] = ['scope' => InWords::of('scope', $what === Stops::EVERYTHING ? 'everywhere' : ConnectStop::PROVIDER), 'provider' => $what === Stops::EVERYTHING ? null : $what, 'since' => $stop['since'], 'until' => $stop['until']];
        }

        return $told;
    }

    /** @return array<string, mixed> */
    private static function told(ConnectStop $stop, User $reader): array
    {
        return [
            'id' => (int) $stop->id, 'scope' => InWords::of('scope', $stop->scope), 'account' => self::account($stop->account), 'provider' => $stop->provider, 'area' => $stop->area === null ? null : self::area($stop->area),
            'why' => $stop->why, 'until' => $stop->until?->utc()->toIso8601ZuluString(), 'stopped_at' => $stop->stopped_at?->utc()->toIso8601ZuluString(), 'stopped_by' => self::person($stop->stopper),
            'lifted_at' => $stop->lifted_at?->utc()->toIso8601ZuluString(), 'lifted_by' => self::person($stop->lifter), 'lifted_why' => $stop->lifted_why,
            'may' => $stop->lifted_at === null && CompanyAuthority::holdsForEntity($reader, Permissions::ENTERPRISE_CONNECT, (int) $stop->legal_entity_id) ? ['let_go_on'] : [],
        ];
    }

    /** @return array{code: string, en: string, ar: string} */
    private static function area(string $area): array
    {
        return ['code' => $area] + InWords::both('enterprise_center.connected.areas.'.$area);
    }

    private static function until(?string $at): ?CarbonImmutable
    {
        return $at === null ? null : CarbonImmutable::parse($at)->utc();
    }
}
