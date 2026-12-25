<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Gov;

use App\Domain\Workforce\Governance\HoldBook;
use App\Domain\Workforce\Governance\HoldDesk;
use App\Domain\Workforce\Governance\SwitchDesk;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Gov\ForeseeHoldRequest;
use App\Http\Requests\Workforce\Gov\MaySayWhyRequest;
use App\Http\Requests\Workforce\Gov\PlaceHoldRequest;
use App\Http\Requests\Workforce\Gov\TurnSwitchRequest;
use App\Http\Resources\Workforce\GovAnswer;
use App\Http\Support\Refusal;
use App\Models\User;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pauses and stops, of one office or, with none, of everything. */
final class EmergencyController extends Controller
{
    use TellsHowItIsGoverned;

    private const BEFORE = 50;

    public function __construct(private readonly HoldDesk $desk, private readonly HoldBook $book, private readonly SwitchDesk $switches, private readonly GovAnswer $answer) {}

    public function show(Request $request): JsonResponse
    {
        $office = self::officeOf($request);
        $reader = $request->user();
        $this->book->settle($office);
        $scopes = $office === null ? [WorkforceHold::EVERYTHING] : array_values(array_diff(WorkforceHold::SCOPES, [WorkforceHold::EVERYTHING]));
        $holds = static fn () => WorkforceHold::query()->whateverTheOffice()->with(['asker', 'lifter'])
            ->where(static fn ($either) => $either->whereNull('office_id')->when($office !== null, static fn ($or) => $or->orWhere('office_id', $office->id)));
        $told = fn (WorkforceHold $one): array => $this->answer->hold($one, $office, $reader);

        return response()->json(['data' => [
            'standing' => $holds()->standing()->orderBy('id')->get()->map($told)->all(),
            'before' => $holds()->whereNotNull('lifted_at')->orderByDesc('lifted_at')->orderByDesc('id')->limit(self::BEFORE)->get()->map($told)->all(),
            'may' => array_values(array_filter($scopes, fn (string $scope): bool => $this->desk->mayPlace($office, $scope, $reader))),
            'scopes' => GovAnswer::each('scopes', $scopes),
            'switches' => $this->switchesOf($office, $reader),
        ]]);
    }

    public function foreseen(ForeseeHoldRequest $request): JsonResponse
    {
        $office = self::officeOf($request);
        $told = $this->desk->foresee($office, $request->validated('scope'), $request->integer('target') ?: null, $request->user());

        return in_array('not_permitted', $told->problems, true) ? $this->refused(['not_permitted']) : response()->json(['data' => GovAnswer::reckoning($told)]);
    }

    public function place(PlaceHoldRequest $request): JsonResponse
    {
        $office = self::officeOf($request);
        $asked = $request->validated();
        [$hold, $problems] = $this->desk->place($office, $asked['scope'], isset($asked['target']) ? (int) $asked['target'] : null, $asked['why'], $request->user(), $asked['kind'] ?? null, $asked['confirmed'] ?? []);

        return $hold === null ? $this->refused($problems) : response()->json(['data' => $this->answer->hold($hold, $office, $request->user())], 201);
    }

    public function lift(MaySayWhyRequest $request): JsonResponse
    {
        $office = self::officeOf($request);
        // What stands over everything is lifted where it was placed, and not out of one office.
        $one = WorkforceHold::query()->whateverTheOffice()->where('office_id', $office?->id)->find((int) $request->route('hold'));

        if ($one === null) {
            return Refusal::notFound(GovAnswer::WORDS);
        }

        $problems = $this->desk->lift($one, $office, $request->user(), $request->validated('why'));

        return $problems !== [] ? $this->refused($problems) : response()->json(['data' => $this->answer->hold($one->refresh(), $office, $request->user())]);
    }

    /** The switch of the older page, turned from here. */
    public function turn(TurnSwitchRequest $request): JsonResponse
    {
        $office = self::officeOf($request);
        $asked = $request->validated();
        $problems = $this->switches->turn($asked['what'], isset($asked['id']) ? (int) $asked['id'] : null, (bool) $asked['on'], $asked['why'], $request->user(), $office, $asked['confirmed'] ?? []);

        return $problems !== [] ? $this->refused($problems) : response()->json(['data' => $this->switchesOf($office, $request->user())]);
    }

    /** The same addresses stand with an office before them and without one. */
    private static function officeOf(Request $request): ?WorkforceOffice
    {
        $office = $request->route('office');

        return $office instanceof WorkforceOffice ? $office : null;
    }

    /** @return list<array<string, mixed>> */
    private function switchesOf(?WorkforceOffice $office, User $reader): array
    {
        return array_map(static fn (array $one): array => [
            'what' => GovAnswer::said('switches', $one['what']), 'id' => $one['id'], 'name' => $one['name']['en'] ?? null, 'name_ar' => $one['name']['ar'] ?? null, 'on' => $one['on'],
            'stopped' => $one['stopped'] === null ? null : ['what' => GovAnswer::said('research', $one['stopped']['what']), 'since' => $one['stopped']['since'], 'because' => $one['stopped']['because']],
            'warnings' => GovAnswer::each('warnings', SwitchDesk::warnings($one['what'])),
        ], $this->switches->of($office, $reader));
    }
}
