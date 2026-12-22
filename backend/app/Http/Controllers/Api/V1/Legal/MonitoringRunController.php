<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Monitoring\Restatements;
use App\Domain\Legal\Monitoring\RunView;
use App\Domain\Legal\Monitoring\Watch\MonitoringSubjects;
use App\Domain\Legal\Monitoring\Watch\PaidResearch;
use App\Domain\Legal\Monitoring\Watch\WatchTurn;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Worded;
use App\Domain\Notifications\Channels\DeliveryLog;
use App\Http\Controllers\Api\V1\Legal\Concerns\SaysWhyRefused;
use App\Http\Controllers\Controller;
use App\Models\Jurisdiction;
use App\Models\LegalAuditPeriod;
use App\Models\LegalAuditRun;
use App\Models\LegalEntity;
use App\Models\LegalMonitoringRun;
use App\Models\LegalObligation;
use App\Models\LegalRestatement;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * What was looked at, when, for which entity, and what came of it.
 *
 * Read through the entity's own scope. A pass that did not finish is in the list with its reason,
 * because a night nobody looked at must not read as a night nothing was wrong.
 */
final class MonitoringRunController extends Controller
{
    use SaysWhyRefused;

    public function index(Request $request, CompanyContext $companies, DeliveryLog $deliveries): JsonResponse
    {
        $only = $request->validate([
            'entity' => ['sometimes', 'nullable', 'integer'],
            'subject' => ['sometimes', 'nullable', 'string', 'max:48'],
            'state' => ['sometimes', 'nullable', Rule::in(LegalMonitoringRun::STATES)],
        ]);

        $rows = LegalMonitoringRun::query()
            ->when($only['entity'] ?? null, fn ($q, $id) => $q->where('legal_entity_id', (int) $id))
            ->when($only['subject'] ?? null, fn ($q, $subject) => $q->where('subject', $subject))
            ->when($only['state'] ?? null, fn ($q, $state) => $q->where('state', $state))
            // By whose rule it was settled under, which is the place it was settled for.
            ->when($only['jurisdiction_id'] ?? null, fn ($q, $id) => $q->whereHas('wasUnder.rule.pack', fn ($pack) => $pack->whereIn('jurisdiction_id', Jurisdiction::idsWithin((int) $id))))
            ->with(['legalEntity:id,name,name_ar,short_name', 'findings'])
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->paginate(50);
        $view = RunView::forReader($request->user(), $companies, collect($rows->items()));
        $told = $deliveries->aboutLooks(array_column($rows->items(), 'id'));

        return response()->json([
            // What was found and what became of telling people are two accounts. A notice written is
            // not one that arrived, and neither is counted into the other.
            'data' => array_map(static fn (LegalMonitoringRun $run): array => $view->whole($run) + ['told' => $told[$run->id]], $rows->items()),
            'meta' => ['total' => $rows->total(), 'current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage()],
        ]);
    }

    /** What is looked at for one entity without anybody asking, how often, and what the last look saw. */
    public function subjects(Request $request, CompanyContext $companies, DeliveryLog $deliveries): JsonResponse
    {
        $entity = LegalEntity::query()->findOrFail((int) $request->validate(['entity' => ['required', 'integer']])['entity']);
        $now = CarbonImmutable::now()->setTimezone(BusinessTime::zone());

        // The latest look at each subject, one that failed included: that is what a reader must know.
        $latest = LegalMonitoringRun::query()
            ->whereIn('id', LegalMonitoringRun::query()
                ->where('legal_entity_id', $entity->id)
                ->whereIn('subject', MonitoringSubjects::all())
                ->selectRaw('distinct on (subject) id')
                ->orderBy('subject')->orderByDesc('started_at')->orderByDesc('id'))
            ->with(['legalEntity:id,name,name_ar,short_name', 'findings'])
            ->get()
            ->keyBy('subject');
        $view = RunView::forReader($request->user(), $companies, $latest->values());
        $told = $deliveries->aboutLooks($latest->pluck('id')->map(intval(...))->values()->all());
        $watched = $entity->isRegisteredAndLive();

        return response()->json([
            'data' => array_map(static function (string $subject) use ($latest, $view, $told, $now, $watched): array {
                $cadence = MonitoringSubjects::cadenceOf($subject);
                $turn = WatchTurn::at($cadence, $now);
                $run = $latest->get($subject);

                return [
                    'subject' => Worded::of('subject', $subject),
                    'cadence' => Worded::of('cadence', $cadence),
                    'next_on' => $watched ? $turn->nextOn($now, $run?->slot === $turn->slot) : null,
                    'last' => $run === null ? null : $view->whole($run) + ['told' => $told[$run->id]],
                ];
            }, MonitoringSubjects::all()),
            'meta' => [
                'entity' => $entity->only(['id', 'name', 'name_ar']),
                // A planned entity, or one that was wound up, owes nothing that a look could miss.
                'is_watched' => $watched,
                'paid_research' => PaidResearch::isOn(),
                'may_change' => $request->user()->hasPermission(Permissions::LEGAL_MANAGE_SETTINGS),
            ],
        ]);
    }

    /** What was settled under a version of a rule that another now governs. */
    public function restatements(Request $request): JsonResponse
    {
        $only = $request->validate([
            'entity' => ['sometimes', 'nullable', 'integer'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'state' => ['sometimes', 'nullable', Rule::in([LegalRestatement::OPEN, ...LegalRestatement::ANSWERS])],
        ]);

        $rows = LegalRestatement::query()
            ->when($only['entity'] ?? null, fn ($q, $id) => $q->where('legal_entity_id', (int) $id))
            ->when($only['state'] ?? null, fn ($q, $state) => $q->where('state', $state))
            ->with(['legalEntity:id,name,name_ar,short_name', 'wasUnder.rule', 'nowUnder.rule', 'reviewer:id,name'])
            ->orderByDesc('noticed_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        return response()->json(['data' => $this->restatementsOf($rows)]);
    }

    public function answer(Request $request, int $restatement, Restatements $restatements): JsonResponse
    {
        $row = LegalRestatement::query()->findOrFail($restatement);

        $data = $request->validate([
            'answer' => ['required', Rule::in(LegalRestatement::ANSWERS)],
            'note' => ['required', 'string', 'max:4000'],
        ]);

        [$answered, $problems] = $restatements->answer($row, $request->user(), $data['answer'], $data['note']);

        if ($answered === null) {
            return $this->refused($problems);
        }

        $answered->load(['legalEntity:id,name,name_ar,short_name', 'wasUnder.rule', 'nowUnder.rule', 'reviewer:id,name']);

        return response()->json(['data' => $this->restatementsOf(new Collection([$answered]))[0]]);
    }

    /**
     * @param  Collection<int, LegalRestatement>  $rows
     * @return list<array<string, mixed>>
     */
    private function restatementsOf(Collection $rows): array
    {
        // A past tax period is read on the page of the comparison it was examined in.
        $examinedIn = LegalAuditPeriod::query()
            ->whereKey($rows->where('subject_type', LegalRestatement::AUDIT_PERIOD)->pluck('subject_id'))
            ->pluck('legal_audit_run_id', 'id');

        return $rows->map(static function (LegalRestatement $row) use ($examinedIn): array {
            $page = match ($row->subject_type) {
                LegalRestatement::OBLIGATION => RecordPage::PAGES[LegalObligation::class].$row->subject_id,
                default => ($run = $examinedIn->get($row->subject_id)) === null ? null : RecordPage::PAGES[LegalAuditRun::class].$run,
            };

            return self::restatement($row) + ['link' => RecordPage::of($page, (int) $row->legal_entity_id)];
        })->values()->all();
    }

    /** @return array<string, mixed> */
    private static function restatement(LegalRestatement $row): array
    {
        $version = static fn (?LegalRuleVersion $v): ?array => $v === null ? null : [
            'id' => (int) $v->id,
            'version_label' => $v->version_label,
            'rule' => $v->rule?->only(['id', 'key', 'title', 'title_ar']),
            'effective_from' => $v->effective_from?->toDateString(),
        ];

        return [
            'id' => (int) $row->id,
            'entity' => $row->legalEntity?->only(['id', 'name', 'name_ar']),
            'subject_type' => $row->subject_type,
            'subject_id' => (int) $row->subject_id,
            'how' => Worded::of('settled_how', $row->subject_type),
            'period_key' => $row->period_key,
            'was_under' => $version($row->wasUnder),
            'now_under' => $version($row->nowUnder),
            'state' => Worded::of('restatement', $row->state),
            'noticed_at' => $row->noticed_at->toIso8601String(),
            'reviewed_by' => $row->reviewer?->name,
            'reviewed_at' => $row->reviewed_at?->toIso8601String(),
            'review_note' => $row->review_note,
        ];
    }
}
