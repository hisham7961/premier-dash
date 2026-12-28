<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Life;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Connect\Build\NotBuilt;
use App\Domain\Connect\Life\Versions;
use App\Domain\Connect\Life\WordsNobodyDescribed;
use App\Domain\Enterprise\Trust\FieldNames;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Api\V1\Enterprise\Wire\SaysWhyNot;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Life\MeaningRequest;
use App\Http\Requests\Enterprise\Life\MoveRequest;
use App\Http\Requests\Enterprise\Life\VersionRequest;
use App\Http\Resources\Enterprise\ConnectAccountResource;
use App\Http\Support\Refusal;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use App\Models\FabricDrift;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** By which version of its connector an account is read, and what a source says that no version describes. */
final class VersionsController extends Controller
{
    use SaysWhyNot;

    public function __construct(private readonly Versions $versions, private readonly WordsNobodyDescribed $words) {}

    public function show(Request $request, int $entity, ConnectAccount $account, int $version): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => response()->json(['data' => $this->versions->look($account, $version, self::mayBeSeenBy($request->user()))]));
    }

    public function move(VersionRequest $request, int $entity, ConnectAccount $account): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => $this->told($this->versions->moveTo($account, $request->integer('version'), $request->validated('digest'), self::mayBeSeenBy($request->user()), $request->integer('lock_version'), $request->user())));
    }

    public function back(MoveRequest $request, int $entity, ConnectAccount $account): JsonResponse
    {
        return $this->unlessRefused(fn (): JsonResponse => $this->told($this->versions->back($account, $request->integer('lock_version'), $request->user())));
    }

    public function words(Request $request, int $entity, ConnectAccount $account): JsonResponse
    {
        $mayWrite = CompanyAuthority::holdsForEntity($request->user(), Permissions::ENTERPRISE_BUILD_CONNECTORS, (int) $account->legal_entity_id);

        return $this->unlessRefused(fn (): JsonResponse => response()->json(['data' => array_map(static fn (array $one): array => ['can_be_taken' => $one['can_be_taken'] && $mayWrite] + $one + self::inWords($one), $this->words->of($account))]));
    }

    /**
     * As the page of what changed at a source says it, and each meaning by its name.
     *
     * @param  array{kind: string, dataset: string, field: string, word: string, choices: list<string>}  $one
     * @return array<string, mixed>
     */
    private static function inWords(array $one): array
    {
        $both = static fn (string $key, array $with = []): array => ['en' => Said::of($key, $with)->in('en'), 'ar' => Said::of($key, $with)->in('ar')];

        return [
            'says' => $both('enterprise_trust.drift_says.'.$one['kind'], ['field' => FieldNames::inBoth($one['field']), 'word' => $one['word']]), 'dataset_title' => $both('enterprise_facts.datasets.'.$one['dataset']),
            'meanings' => array_map(static fn (string $means): array => ['value' => $means, 'title' => $both('enterprise_facts.words.'.$means)], $one['choices']),
        ];
    }

    /** The word goes into the next version, as a proposal. Nothing reads by it before somebody else approved that version. */
    public function describe(MeaningRequest $request, int $entity, ConnectAccount $account, FabricDrift $drift): JsonResponse
    {
        ConnectSource::query()->where('connect_account_id', $account->id)->findOrFail($drift->connect_source_id);

        return $this->unlessRefused(function () use ($request, $account, $drift): JsonResponse {
            try {
                $proposal = $this->words->take($account, $drift, $request->validated('means'), $request->user());
            } catch (NotBuilt $not) {
                return Refusal::because($not->problems, 'enterprise_builder', $not->problems === ['changed_meanwhile'] ? 409 : 422);
            }

            return response()->json(['data' => ['proposal' => (int) $proposal->id, 'connector' => $proposal->key, 'lock_version' => (int) $proposal->lock_version]], 201);
        });
    }

    private function told(ConnectAccount $account): JsonResponse
    {
        return (new ConnectAccountResource($account->fresh(ConnectAccountResource::WITH)))->whole()->response()->setStatusCode(200);
    }

    /** @return Closure(int): bool */
    private static function mayBeSeenBy(User $reader): Closure
    {
        return static fn (int $company): bool => CompanyAuthority::holdsForEntity($reader, Permissions::ENTERPRISE_CONNECT, $company);
    }
}
