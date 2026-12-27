<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Keep;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Procedures\Conformance;
use App\Domain\Enterprise\Procedures\ProcedureTold;
use App\Domain\Enterprise\Procedures\Writing;
use App\Domain\Enterprise\Written\Papers;
use App\Domain\Enterprise\Written\People;
use App\Domain\Enterprise\Written\Versions;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Keep\ProcedureRequest;
use App\Models\EnterpriseProcedure;
use App\Models\EnterpriseProcedureVersion;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** How things are done in a company: read by whoever may, written by whoever keeps it, in force by the yes of somebody else. */
final class ProceduresController extends Controller
{
    use UnlessRefused;

    public function __construct(private readonly Writing $writing, private readonly ProcedureTold $told, private readonly Versions $versions) {}

    public function show(Request $request, int $entity, int $procedure): JsonResponse
    {
        $asked = $request->validate(['on_day' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01']]);

        return $this->unlessRefused(fn (): array => $this->one($procedure, $request, $asked['on_day'] ?? null));
    }

    /** Who can answer for one, which papers it can be, which processes are told of with their steps, and what may be asked of its reader. */
    public function choices(Request $request, Conformance $conformance): JsonResponse
    {
        $company = $this->company();
        $processes = $conformance->processes((int) $company->id);

        return response()->json(['data' => [
            'people' => People::toChoose($company), 'papers' => Papers::toChoose($company, $request->user()), 'processes' => array_map(static fn (string|int $one, array $steps): array => ['key' => (string) $one, 'steps' => $steps], array_keys($processes), $processes),
            'rights' => ProcedureTold::rights(array_values(array_filter(Writing::MAY_NEED, static fn (string $one): bool => CompanyAuthority::holdsForEntity($request->user(), $one, (int) $company->id)))),
        ]]);
    }

    public function store(ProcedureRequest $request): JsonResponse
    {
        return $this->unlessRefused(fn (): array => $this->one((int) $this->writing->begin($this->company(), $request->about(), $request->said(), $request->user())->id, $request), 201);
    }

    public function draft(ProcedureRequest $request, int $entity, int $procedure): JsonResponse
    {
        return $this->after($procedure, $request, fn () => $this->writing->draft($this->company(), $procedure, $request->said(), $request->user()), 201);
    }

    public function change(ProcedureRequest $request, int $entity, int $procedure): JsonResponse
    {
        return $this->after($procedure, $request, fn () => $this->writing->change($this->company(), $procedure, $request->integer('lock_version'), $request->said(), $request->user()));
    }

    public function about(ProcedureRequest $request, int $entity, int $procedure): JsonResponse
    {
        return $this->after($procedure, $request, fn () => $this->writing->about($this->company(), $procedure, $request->about(), $request->user()));
    }

    public function ask(Request $request, int $entity, int $procedure): JsonResponse
    {
        $asked = $request->validate(['lock_version' => ['required', 'integer', 'min:1'], 'from' => ['required', 'date_format:Y-m-d', 'before:2100-01-01'], 'review_on' => ['required', 'date_format:Y-m-d', 'before:2100-01-01']]);

        return $this->after($procedure, $request, function () use ($asked, $procedure, $request): void {
            $its = EnterpriseProcedure::query()->where('legal_entity_id', $this->company()->id)->find($procedure) ?? throw new DecisionRefused('no_such_procedure', 404);
            $draft = $its->versions()->where('state', EnterpriseProcedureVersion::DRAFT)->first() ?? throw new DecisionRefused('no_draft', 409);
            $this->versions->ask($this->company(), $draft, (int) $asked['lock_version'], $asked['from'], $asked['review_on'], $request->user());
        });
    }

    public function end(Request $request, int $entity, int $procedure): JsonResponse
    {
        $asked = $request->validate(['last_day' => ['required', 'date_format:Y-m-d', 'before:2100-01-01']]);

        return $this->after($procedure, $request, fn () => $this->writing->end($this->company(), $procedure, $asked['last_day'], $request->user()));
    }

    /** @param  Closure(): mixed  $does */
    private function after(int $procedure, Request $request, Closure $does, int $status = 200): JsonResponse
    {
        return $this->unlessRefused(function () use ($procedure, $request, $does): array {
            $does();

            return $this->one($procedure, $request);
        }, $status);
    }

    /** @return array<string, mixed> */
    private function one(int $procedure, Request $request, ?string $onDay = null): array
    {
        $its = $this->told->one($this->company(), $procedure, $request->user(), $onDay) ?? throw new DecisionRefused('no_such_procedure', 404);

        return $its + ['may_keep' => CompanyAuthority::holdsForEntity($request->user(), Permissions::ENTERPRISE_KEEP_PROCEDURES, (int) $this->company()->id)];
    }
}
