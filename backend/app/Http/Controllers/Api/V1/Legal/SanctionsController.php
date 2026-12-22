<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Ai\Attachments\AcceptedTypes;
use App\Domain\Legal\EntityClock;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\Sanctions\NameComparison;
use App\Domain\Legal\Modules\Sanctions\SanctionsLists;
use App\Domain\Legal\Modules\Sanctions\SanctionsScreening;
use App\Domain\Legal\Modules\Sanctions\SanctionsVocabulary as Words;
use App\Http\Controllers\Api\V1\Legal\Concerns\AnswersForCompliance;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\SanctionsListVersion;
use App\Models\SanctionsPotentialMatch;
use App\Models\SanctionsScreeningRun;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Lists somebody uploaded, names compared with them, and what a person decided about each likeness.
 *
 * Nothing here answers "clear". A run says which list it used and how old that list is, a likeness
 * waits for a person, and a name nobody could compare is reported as not compared.
 */
class SanctionsController extends Controller
{
    use AnswersForCompliance;

    /** Whom the entity's own file names, by the kind of fact that names them. */
    private const ON_FILE = [
        LegalFactKey::SHAREHOLDER => Words::SUBJECT_SHAREHOLDER,
        LegalFactKey::ULTIMATE_BENEFICIAL_OWNER => Words::SUBJECT_ULTIMATE_BENEFICIAL_OWNER,
        LegalFactKey::DIRECTOR => Words::SUBJECT_DIRECTOR,
        LegalFactKey::BANK_ACCOUNT => Words::SUBJECT_BANK,
        LegalFactKey::RELATED_PARTY => Words::SUBJECT_COUNTERPARTY,
    ];

    public function __construct(
        private readonly SanctionsLists $lists,
        private readonly SanctionsScreening $screening,
        private readonly AuditLogger $audit,
    ) {}

    /** The lists held here. Public documents, so anybody in the legal centre may see which. */
    public function lists(): JsonResponse
    {
        $held = $this->screening->latestOfEachList();
        $source = $this->screening->sourceState()->toArray();

        return response()->json([
            'data' => array_map(self::list(...), $held),
            'meta' => [
                'stale_after_days' => Words::STALE_AFTER_DAYS,
                'columns' => SanctionsLists::COLUMNS,
                'source' => $source,
                'note' => __('legal.sanctions_lists_come_from_people', [], 'en'),
                'note_ar' => __('legal.sanctions_lists_come_from_people', [], 'ar'),
            ],
        ]);
    }

    public function upload(Request $request): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:51200'],
            'list_key' => ['required', 'string', 'max:64', 'regex:/^[a-z0-9]+([._-][a-z0-9]+)*$/'],
            'publisher' => ['required', 'string', 'max:255'],
            'publisher_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'published_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $file = $request->file('file');

        if (! AcceptedTypes::holdsRows((string) $file?->getClientOriginalName(), $file?->getMimeType())) {
            return $this->refused(['holds_no_rows:file']);
        }

        [$list, $problems, $taken] = $this->lists->takeIn((string) $file?->getRealPath(), [
            'list_key' => $data['list_key'],
            'publisher' => $data['publisher'],
            'publisher_ar' => $data['publisher_ar'] ?? $data['publisher'],
            'published_on' => $data['published_on'] ?? null,
            'notes' => $data['notes'] ?? null,
        ], $this->reader($request));

        return $list === null
            ? $this->refused($problems)
            : response()->json(['data' => self::list($list->loadCount('entries')), 'meta' => $taken], 201);
    }

    public function runs(Request $request, LegalEntity $entity): JsonResponse
    {
        $runs = SanctionsScreeningRun::query()
            ->where('legal_entity_id', $entity->id)
            ->with(['listVersion', 'matches.decider:id,name', 'runner:id,name'])
            ->orderByDesc('ran_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get();

        return response()->json([
            'data' => $runs->map(self::run(...))->all(),
            'meta' => [
                'legal_entity_id' => (int) $entity->id,
                'position' => $this->screening->position((int) $entity->id),
                'lists' => array_map(self::list(...), $this->screening->latestOfEachList()),
                'source' => $this->screening->sourceState()->toArray(),
                'on_file' => count($this->onFile($entity)),
                'likeness_from' => NameComparison::LIKENESS_FROM,
                'words' => [
                    'outcomes' => self::choices(Words::outcomeLabels()),
                    'subject_kinds' => self::choices(Words::subjectLabels()),
                    'adjudications' => self::choices(Words::adjudicationLabels()),
                ],
            ],
        ]);
    }

    /** Compare one name, or everybody the entity's file names, with every list held. */
    public function screen(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            'everybody_on_file' => ['sometimes', 'boolean'],
            'subject_kind' => ['required_without:everybody_on_file', 'string', 'in:'.implode(',', Words::SUBJECT_KINDS)],
            'subject_label' => ['required_without:everybody_on_file', 'string', 'max:255'],
        ]);

        $reader = $this->reader($request);
        $subjects = $request->boolean('everybody_on_file')
            ? $this->onFile($entity)
            : [[$data['subject_kind'] ?? '', trim((string) ($data['subject_label'] ?? '')), null]];

        if ($subjects === []) {
            return $this->refused(['nobody_on_file']);
        }

        $runs = [];

        foreach ($subjects as [$kind, $name, $factId]) {
            if ($kind === '' || $name === '') {
                return $this->refused(['required:'.($kind === '' ? 'subject_kind' : 'subject_label')]);
            }

            array_push($runs, ...$this->screening->screenAgainstEveryList((int) $entity->id, $kind, $name, (int) $reader->id, $factId));
        }

        // How many and against what. Never whom: an audit row is read by people who may not see it.
        $this->audit->log('legal.sanctions.compared', $entity, [], [
            'legal_entity_id' => (int) $entity->id,
            'names' => count($subjects),
            'runs' => count($runs),
            'outcomes' => array_count_values(array_map(static fn (SanctionsScreeningRun $run): string => (string) $run->outcome, $runs)),
        ], $reader);

        return response()->json([
            'data' => array_map(static fn (SanctionsScreeningRun $run): array => self::run($run->load(['listVersion', 'matches', 'runner:id,name'])), $runs),
            'meta' => ['legal_entity_id' => (int) $entity->id, 'names' => count($subjects)],
        ], 201);
    }

    /** A named person decides whether a likeness is the same party, and says why. */
    public function adjudicate(Request $request, LegalEntity $entity, SanctionsPotentialMatch $match): JsonResponse
    {
        $this->sameEntity($entity, $match);

        $data = $request->validate([
            'adjudication' => ['required', 'string', 'in:'.implode(',', Words::DECIDED)],
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        if ($match->isAdjudicated()) {
            return $this->refused(['already_decided']);
        }

        $reader = $this->reader($request);
        $decided = $this->screening->adjudicate($match, $data['adjudication'], (int) $reader->id, trim($data['reason']));

        $this->audit->log('legal.sanctions.decided', $decided, [
            'adjudication' => ['from' => Words::PENDING, 'to' => $decided->adjudication],
        ], ['legal_entity_id' => (int) $entity->id, 'run_id' => (int) $decided->sanctions_screening_run_id], $reader);

        return response()->json(['data' => self::match($decided->load('decider:id,name'))]);
    }

    /** @return list<array{0: string, 1: string, 2: int}> Kind, name and the fact that gives it. */
    private function onFile(LegalEntity $entity): array
    {
        $subjects = [];

        $facts = LegalEntityFact::query()
            ->where('legal_entity_id', $entity->id)
            ->whereIn('fact_key', array_keys(self::ON_FILE))
            ->standingOn((new EntityClock)->date($entity))
            ->orderBy('id')
            ->get();

        foreach ($facts as $fact) {
            $name = trim((string) ($fact->value['name'] ?? $fact->value['bank_name'] ?? ''));

            if ($name !== '') {
                $subjects[] = [self::ON_FILE[$fact->fact_key], $name, (int) $fact->id];
            }
        }

        return $subjects;
    }

    /** @return array<string, mixed> */
    private static function list(SanctionsListVersion $list): array
    {
        $stale = $list->stalenessReason();
        $named = (int) ($list->entries_count ?? $list->entries()->count());

        return [
            'id' => (int) $list->id,
            'list_key' => $list->list_key,
            'publisher' => $list->publisher,
            'publisher_ar' => $list->publisher_ar,
            'published_on' => $list->published_at?->toDateString(),
            'uploaded_at' => $list->retrieved_at?->toIso8601String(),
            'entries' => (int) $list->entry_count,
            'names' => $named,
            'usable' => $named > 0 && $stale === null,
            'because' => $named === 0 ? __('legal.sanctions_list_has_no_names', [], 'en') : ($stale['en'] ?? null),
            'because_ar' => $named === 0 ? __('legal.sanctions_list_has_no_names', [], 'ar') : ($stale['ar'] ?? null),
        ];
    }

    /** @return array<string, mixed> */
    private static function run(SanctionsScreeningRun $run): array
    {
        return [
            'id' => (int) $run->id,
            'subject_kind' => $run->subject_kind,
            'subject_label' => $run->subject_label,
            'outcome' => $run->outcome,
            'because' => $run->blocked_reason,
            'because_ar' => $run->blocked_reason_ar,
            'list' => $run->listVersion === null ? null : [
                'list_key' => $run->listVersion->list_key,
                'publisher' => $run->listVersion->publisher,
                'publisher_ar' => $run->listVersion->publisher_ar,
                'published_on' => $run->listVersion->published_at?->toDateString(),
            ],
            'compared_from' => $run->criteria['likeness_from'] ?? null,
            'left_out' => (int) ($run->criteria['left_out'] ?? 0),
            'potential_matches' => $run->potential_matches,
            'matches' => $run->matches->sortByDesc('similarity')->map(self::match(...))->values()->all(),
            'ran_at' => $run->ran_at?->toIso8601String(),
            'ran_by' => $run->runner?->name,
        ];
    }

    /** @return array<string, mixed> */
    private static function match(SanctionsPotentialMatch $match): array
    {
        return [
            'id' => (int) $match->id,
            'reference' => $match->list_entry_reference,
            'name_on_list' => $match->list_entry_label,
            'likeness' => $match->similarity,
            'adjudication' => $match->adjudication,
            'decided_by' => $match->decider?->name,
            'decided_at' => $match->decided_at?->toIso8601String(),
            'reason' => $match->decision_reason,
        ];
    }
}
