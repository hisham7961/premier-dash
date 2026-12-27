<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Keep;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Continuity\ContinuityDesk;
use App\Domain\Enterprise\Continuity\ContinuityTold;
use App\Domain\Enterprise\Continuity\Proposals;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Keep\ThingRequest;
use App\Models\EnterpriseDependency;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What a company hangs on, and what a person says of it. */
final class ThingsController extends Controller
{
    use UnlessRefused;

    public function __construct(private readonly ContinuityDesk $desk, private readonly ContinuityTold $told) {}

    public function index(Request $request): JsonResponse
    {
        $company = $this->company();
        $may = static fn (string $right): bool => CompanyAuthority::holdsForEntity($request->user(), $right, (int) $company->id);

        return response()->json(['data' => $this->told->things($company, $request->user()), 'meta' => [
            'may_keep' => $may(Permissions::ENTERPRISE_KEEP_CONTINUITY), 'may_open_a_risk' => $may(Permissions::ENTERPRISE_KEEP_CONTINUITY) && $may(Permissions::LEGAL_MANAGE_OBLIGATIONS),
        ]]);
    }

    /** What the center knows by now is put as questions. Nothing that somebody said is changed by it. */
    public function look(Proposals $proposals): JsonResponse
    {
        return response()->json(['data' => ['found' => $proposals->look($this->company())]]);
    }

    public function store(ThingRequest $request): JsonResponse
    {
        return $this->unlessRefused(fn (): array => $this->one((int) $this->desk->record($this->company(), $request->said(), $request->user())->id, $request), 201);
    }

    public function update(ThingRequest $request, int $entity, int $thing): JsonResponse
    {
        return $this->unlessRefused(fn (): array => $this->one((int) $this->desk->say($this->company(), $thing, $request->integer('lock_version'), $request->said(), $request->user())->id, $request));
    }

    public function decide(Request $request): JsonResponse
    {
        $asked = $request->validate([
            'is_yes' => ['required', 'boolean'], 'things' => ['present', 'array', 'max:200'], 'ties' => ['present', 'array', 'max:400'], 'things.*.id' => ['required', 'integer', 'min:1'], 'things.*.lock_version' => ['required', 'integer', 'min:1'],
            'ties.*.id' => ['required', 'integer', 'min:1'], 'ties.*.lock_version' => ['required', 'integer', 'min:1'],
        ]);

        return $this->unlessRefused(function () use ($request, $asked): array {
            $this->desk->decide($this->company(), array_column($asked['things'], 'lock_version', 'id'), array_column($asked['ties'], 'lock_version', 'id'), $request->boolean('is_yes'), $request->user());

            return $this->told->things($this->company(), $request->user());
        });
    }

    public function tie(Request $request): JsonResponse
    {
        $asked = $request->validate([
            'thing' => ['required', 'integer', 'min:1'], 'on' => ['required', 'integer', 'min:1'], 'how' => ['required', Rule::in([EnterpriseDependency::NEEDS, EnterpriseDependency::INSTEAD])], 'readiness' => ['nullable', Rule::in(EnterpriseDependency::READINESS)], 'because' => ['nullable', 'string', 'max:300'],
        ]);

        return $this->unlessRefused(fn (): array => ['id' => (int) $this->desk->tie($this->company(), (int) $asked['thing'], (int) $asked['on'], $asked['how'], $asked['readiness'] ?? null, $asked['because'] ?? null, $request->user())->id], 201);
    }

    public function risk(Request $request, int $entity, int $thing): JsonResponse
    {
        $asked = $request->validate(['severity' => ['required', Rule::in(RiskVocabulary::SEVERITIES)], 'likelihood' => ['required', Rule::in(RiskVocabulary::LIKELIHOODS)]]);

        return $this->unlessRefused(fn (): array => $this->one((int) $this->desk->risk($this->company(), $thing, $asked['severity'], $asked['likelihood'], $request->user())->id, $request), 201);
    }

    /** @return array<string, mixed> */
    private function one(int $thing, Request $request): array
    {
        return array_find($this->told->things($this->company(), $request->user())['things'], static fn (array $one): bool => $one['id'] === $thing) ?? [];
    }
}
