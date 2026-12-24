<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Presence;

use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Presence\Findings;
use App\Domain\Strategy\Presence\PresenceTold;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Presence\DecideFindingRequest;
use App\Http\Requests\Strategy\Presence\LinkTheLawRequest;
use App\Http\Resources\Strategy\PresenceAnswer;
use App\Http\Support\PresenceDesk;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyPresenceFinding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What was found on the sites when they were held against the profile and the catalogue. */
final class FindingController extends Controller
{
    public function __construct(private readonly Findings $findings) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate([
            'place' => ['sometimes', 'integer', 'min:1'], 'state' => ['sometimes', Rule::in([...StrategyPresenceFinding::STATES, 'all'])], 'severity' => ['sometimes', Rule::in(Severity::ALL)],
            'nature' => ['sometimes', Rule::in([StrategyPresenceFinding::FACT, StrategyPresenceFinding::POSSIBLE_ISSUE, StrategyPresenceFinding::QUESTION])], 'kind' => ['sometimes', 'string', 'max:60'],
        ]);
        $page = self::all()->when(isset($asked['place']), static fn (Builder $some): Builder => $some->where('strategy_presence_place_id', $asked['place']))
            ->when(($asked['state'] ?? StrategyPresenceFinding::OPEN) !== 'all', static fn (Builder $some): Builder => $some->where('state', $asked['state'] ?? StrategyPresenceFinding::OPEN))
            ->when(isset($asked['severity']), static fn (Builder $some): Builder => $some->where('severity', $asked['severity']))->when(isset($asked['nature']), static fn (Builder $some): Builder => $some->where('nature', $asked['nature']))
            ->when(isset($asked['kind']), static fn (Builder $some): Builder => $some->where('kind', $asked['kind']))->orderByRaw(PresenceTold::BY_SEVERITY)->orderByDesc('last_seen_on')->orderBy('id')->paginate(50);

        return PresenceDesk::list($page, PresenceAnswer::finding(...));
    }

    public function show(Request $request, LegalEntity $entity, int $finding): JsonResponse
    {
        return response()->json(['data' => PresenceAnswer::finding(self::all()->findOrFail($finding))]);
    }

    public function decide(DecideFindingRequest $request, LegalEntity $entity, int $finding): JsonResponse
    {
        $found = self::all()->findOrFail($finding);
        $isAside = $request->validated('decision') === 'set_aside';

        if ($found->state !== ($isAside ? StrategyPresenceFinding::OPEN : StrategyPresenceFinding::SET_ASIDE)) {
            return Refusal::because(['not_from_here'], PresenceDesk::WORDS, 409);
        }

        $isAside ? $this->findings->setAside($found, $request->validated('because'), PresenceDesk::reader($request)) : $this->findings->openAgain($found, PresenceDesk::reader($request));

        return response()->json(['data' => PresenceAnswer::finding($found->refresh())]);
    }

    public function linkTheLaw(LinkTheLawRequest $request, LegalEntity $entity, int $finding): JsonResponse
    {
        $found = self::all()->findOrFail($finding);
        $this->findings->linkTheLaw($found, $request->validated('link'), PresenceDesk::reader($request));

        return response()->json(['data' => PresenceAnswer::finding($found->refresh())]);
    }

    /** @return Builder<StrategyPresenceFinding> */
    private static function all(): Builder
    {
        return StrategyPresenceFinding::query()->with(['place', 'decidedBy'])->whereHas('place');
    }
}
