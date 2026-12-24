<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Officer\OfficerMandates;
use App\Domain\Legal\Worded;
use App\Domain\Legal\Workspace\LegalDisclosure;
use App\Http\Controllers\Controller;
use App\Http\Support\ListQuery;
use App\Http\Support\OfficerView;
use App\Http\Support\Refusal;
use App\Jobs\RunLegalOfficer;
use App\Models\LegalEntity;
use App\Models\LegalOfficerMandate;
use App\Models\LegalOfficerProposal;
use App\Models\LegalOfficerRun;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The legal officer on one entity's file: the leave it works on, what each run did, and what it may do.
 */
final class OfficerController extends Controller
{
    public function __construct(
        private readonly OfficerView $view,
        private readonly OfficerMandates $mandates,
        private readonly EntityClock $clock,
    ) {}

    /** What it may do by itself and what a person has to allow each time. The one list, for every client. */
    public function autonomy(): JsonResponse
    {
        return response()->json(['data' => AutonomyCatalogue::manifest(), 'meta' => ['note' => self::note()]]);
    }

    public function show(Request $request, LegalEntity $entity): JsonResponse
    {
        $last = LegalOfficerRun::query()->where('legal_entity_id', $entity->id)->with(OfficerView::RUN_WITH)->latest('id')->first();

        return response()->json([
            'data' => [
                'leave' => $this->view->leave($this->leaveOf($entity), $entity),
                'last_run' => $last === null ? null : $this->view->run($last),
                'suggestions_waiting' => LegalOfficerProposal::query()->where('legal_entity_id', $entity->id)->waiting()->count(),
            ],
            'meta' => [
                'may_give_leave' => $request->user()?->hasPermission(Permissions::LEGAL_MANAGE_SETTINGS) === true,
                'operations' => AutonomyCatalogue::manifest(),
                'cadences' => Worded::all('cadence', OfficerMandates::CADENCES),
                'zone' => $this->clock->zoneOf($entity)['zone'],
                'note' => self::note(),
            ],
        ]);
    }

    public function runs(Request $request, LegalEntity $entity): JsonResponse
    {
        $request->validate(ListQuery::rules(['started_at' => 'started_at']) + ['state' => ['sometimes', Rule::in(LegalOfficerRun::STATES)]]);

        $page = ListQuery::apply(
            LegalOfficerRun::query()
                ->where('legal_entity_id', $entity->id)
                ->when($request->filled('state'), static fn ($query) => $query->where('state', (string) $request->string('state')))
                ->with(OfficerView::RUN_WITH),
            $request,
            ['started_at' => 'started_at'],
            'started_at',
        );
        $counts = OfficerView::counts(array_map(static fn (LegalOfficerRun $run): int => (int) $run->id, $page->items()));

        return response()->json([
            'data' => array_map(fn (LegalOfficerRun $run): array => $this->view->run($run, $counts), $page->items()),
            'meta' => ListQuery::meta($page, $request, ['started_at' => 'started_at'], 'started_at'),
        ]);
    }

    public function run(Request $request, LegalOfficerRun $run): JsonResponse
    {
        return response()->json([
            'data' => $this->view->whole($run->load(OfficerView::RUN_WITH), $request->user()),
            'meta' => ['note' => self::note()],
        ]);
    }

    /** Give it leave to work on this entity by itself, on the authority of whoever gives it. */
    public function giveLeave(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate([
            'operations' => ['required', 'array', 'max:32'],
            'operations.*' => ['string', 'max:64'],
            'cadence' => ['required', 'string', 'max:16'],
            'hour' => ['required', 'integer', 'between:0,23'],
            // 0 is Sunday.
            'weekday' => ['sometimes', 'nullable', 'integer', 'between:0,6'],
        ]);

        [$mandate, $problems] = $this->mandates->give($entity, $asked, $request->user());

        return $mandate === null
            ? Refusal::because($problems, 'officer')
            : response()->json(['data' => $this->view->leave($this->leaveOf($entity), $entity)]);
    }

    /** Take the leave back. A run that is on its way stops at its next step. */
    public function takeLeaveBack(Request $request, LegalEntity $entity): JsonResponse
    {
        $mandate = $this->leaveOf($entity);

        if ($mandate === null) {
            return Refusal::notFound('officer');
        }

        $this->mandates->end($mandate, $request->user());

        return response()->json(['data' => $this->view->leave($this->leaveOf($entity), $entity)]);
    }

    /** Let it work now and not wait for its hour. It works on the authority of whoever gave it leave. */
    public function runNow(Request $request, LegalEntity $entity): JsonResponse
    {
        $mandate = $this->leaveOf($entity);

        if ($mandate === null || ! $mandate->enabled) {
            return Refusal::because(['no_leave_to_run'], 'officer');
        }

        $under = LegalOfficerRun::query()->where('legal_entity_id', $entity->id)->where('state', LegalOfficerRun::RUNNING)->exists();

        if ($under) {
            return Refusal::because(['it_is_at_work'], 'officer', 409);
        }

        // One turn for a minute, so that two people who ask at once have asked once.
        RunLegalOfficer::dispatch((int) $entity->id, 'asked:'.CarbonImmutable::now()->format('Y-m-d\TH:i'), LegalOfficerRun::ASKED, (int) $request->user()->id);

        return response()->json(['data' => ['queued' => true]], 202);
    }

    private function leaveOf(LegalEntity $entity): ?LegalOfficerMandate
    {
        return LegalOfficerMandate::query()->where('legal_entity_id', $entity->id)->with(['grantor:id,name', 'ender:id,name'])->first();
    }

    /** @return array{en: string, ar: string} */
    private static function note(): array
    {
        return LegalDisclosure::statement();
    }
}
