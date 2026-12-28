<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Tower;

use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Tower\AlertDesk;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyIncident;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** One alert with everybody who tells of it, and what somebody does with it. The list of them is a view of the tower. */
final class AlertsController extends Controller
{
    public function __construct(private readonly AlertDesk $desk) {}

    public function show(Request $request, int $entity, string $alert): JsonResponse
    {
        $told = $this->desk->one($this->company(), $request->user(), self::keyOf($alert));

        return $told === null ? Refusal::notFound('enterprise_tower', 'problems.not_here') : response()->json(['data' => $told]);
    }

    public function take(Request $request, int $entity, string $alert): JsonResponse
    {
        return $this->after($request, $alert, fn (LegalEntity $company, string $key): array => $this->desk->take($company, $request->user(), $key));
    }

    public function putOff(Request $request, int $entity, string $alert): JsonResponse
    {
        $asked = $request->validate(['until' => ['required', 'date_format:Y-m-d'], 'why' => ['required', 'string', 'min:3', 'max:500']]);

        return $this->after($request, $alert, fn (LegalEntity $company, string $key): array => $this->desk->putOff($company, $request->user(), $key, $asked['until'], $asked['why']));
    }

    public function wake(Request $request, int $entity, string $alert): JsonResponse
    {
        return $this->after($request, $alert, fn (LegalEntity $company, string $key): array => $this->desk->wake($company, $request->user(), $key));
    }

    public function close(Request $request, int $entity, string $alert): JsonResponse
    {
        $asked = $request->validate(['verdict' => ['required', Rule::in(StrategyIncident::VERDICTS)], 'why' => ['required', 'string', 'min:3', 'max:500']]);

        return $this->after($request, $alert, fn (LegalEntity $company, string $key): array => $this->desk->close($company, $request->user(), $key, $asked['verdict'], $asked['why']));
    }

    /** @param  Closure(LegalEntity, string): list<string>  $do */
    private function after(Request $request, string $alert, Closure $do): JsonResponse
    {
        [$company, $key] = [$this->company(), self::keyOf($alert)];
        $problems = $do($company, $key);

        if ($problems === ['not_here']) {
            return Refusal::notFound('enterprise_tower', 'problems.not_here');
        }

        if ($problems !== []) {
            return Refusal::because($problems, is_array(__('enterprise_tower.problems')) && isset(__('enterprise_tower.problems')[$problems[0]]) ? 'enterprise_tower' : 'strategy_guard');
        }

        // What was closed is no alert any more, and there is nothing left to show of it.
        return response()->json(['data' => $this->desk->one($company, $request->user(), $key)]);
    }

    private function company(): LegalEntity
    {
        return app(EnterpriseScope::class)->company();
    }

    /** In an address a colon would have to be written as something else. */
    private static function keyOf(string $alert): string
    {
        return (string) preg_replace('/-(\d+)$/', ':$1', $alert);
    }
}
