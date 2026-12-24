<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Ai\Attachments\AcceptedTypes;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\Sanctions\ListedParties;
use App\Domain\Legal\Modules\Sanctions\NameComparison;
use App\Domain\Legal\Modules\Sanctions\SanctionsDecisions;
use App\Domain\Legal\Modules\Sanctions\SanctionsLists;
use App\Domain\Legal\Modules\Sanctions\SanctionsScreening;
use App\Domain\Legal\Modules\Sanctions\SanctionsVocabulary as Words;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Http\Controllers\Api\V1\Legal\Concerns\AnswersForCompliance;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\SanctionsListVersion;
use App\Models\SanctionsPotentialMatch;
use App\Models\SanctionsScreeningRun;
use Illuminate\Contracts\Database\Eloquent\Builder;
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

    /** How many comparisons are listed. What was decided, and what waits, is told whatever its age. */
    private const LATEST = 200;

    public function __construct(
        private readonly SanctionsLists $lists,
        private readonly SanctionsScreening $screening,
        private readonly SanctionsDecisions $decisions,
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
        $ofThis = static fn (): Builder => SanctionsScreeningRun::query()->where('legal_entity_id', $entity->id);
        $latest = $ofThis()->orderByDesc('ran_at')->orderByDesc('id')->limit(self::LATEST)->pluck('id');

        // The latest, and every older one with a likeness that still waits for somebody.
        $runs = $ofThis()
            ->where(static fn (Builder $either): Builder => $either->whereKey($latest)->orWhereHas('matches', static fn (Builder $match): Builder => $match->pending()))
            ->with(['listVersion', 'matches.decider:id,name', 'matches.lifter:id,name', 'runner:id,name'])
            ->orderByDesc('ran_at')
            ->orderByDesc('id')
            ->get();
        [$decided, $open] = $this->decided($entity);

        return response()->json([
            'data' => $runs->map(static fn (SanctionsScreeningRun $run): array => self::run($run, $decided, $open))->all(),
            'meta' => [
                'legal_entity_id' => (int) $entity->id,
                // What somebody decided about each name and each entry of a list, the last time they
                // did. The runs it was decided on go out of the list above, and this does not.
                'decisions' => array_values($decided),
                // Parties and not decisions: one can stand on several lists.
                'listed' => (new ListedParties)->countIn((int) $entity->id),
                'position' => $this->screening->position((int) $entity->id),
                'lists' => array_map(self::list(...), $this->screening->latestOfEachList()),
                'source' => $this->screening->sourceState()->toArray(),
                'on_file' => count($this->onFile($entity)),
                'likeness_from' => NameComparison::LIKENESS_FROM,
                'words' => [
                    'outcomes' => self::choices(Words::outcomeLabels()),
                    'subject_kinds' => self::choices(Words::subjectLabels()),
                    'adjudications' => self::choices(Words::adjudicationLabels()),
                    'severities' => RiskVocabulary::SEVERITIES,
                    'likelihoods' => RiskVocabulary::LIKELIHOODS,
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

        [$decided, $open] = $this->decided($entity);

        // How many and against what. Never whom: an audit row is read by people who may not see it.
        $this->audit->log('legal.sanctions.compared', $entity, [], [
            'legal_entity_id' => (int) $entity->id,
            'names' => count($subjects),
            'runs' => count($runs),
            'outcomes' => array_count_values(array_map(static fn (SanctionsScreeningRun $run): string => (string) $run->outcome, $runs)),
        ], $reader);

        return response()->json([
            'data' => array_map(static fn (SanctionsScreeningRun $run): array => self::run($run->load(['listVersion', 'matches.decider:id,name', 'matches.lifter:id,name', 'runner:id,name']), $decided, $open), $runs),
            'meta' => ['legal_entity_id' => (int) $entity->id, 'names' => count($subjects)],
        ], 201);
    }

    /**
     * A named person decides whether a likeness is the same party, and says why. Where it is, they say
     * how serious that is and how likely, for the risk it opens.
     */
    public function adjudicate(Request $request, LegalEntity $entity, SanctionsPotentialMatch $match): JsonResponse
    {
        $this->sameEntity($entity, $match);

        $data = $request->validate([
            'adjudication' => ['required', 'string', 'in:'.implode(',', Words::DECIDED)],
            'reason' => ['required', 'string', 'max:2000'],
            ...self::howBad(),
        ]);

        return $this->answered($this->decisions->decide(
            $match, $data['adjudication'], trim($data['reason']), $this->reader($request), $data['severity'] ?? null, $data['likelihood'] ?? null,
        ));
    }

    /** Put a confirmed party on the register of risks, where whoever confirmed it could not. */
    public function openRisk(Request $request, LegalEntity $entity, SanctionsPotentialMatch $match): JsonResponse
    {
        $this->sameEntity($entity, $match);
        $data = $request->validate(self::howBad());

        return $this->answered($this->decisions->openRisk($match, $this->reader($request), $data['severity'] ?? null, $data['likelihood'] ?? null), 201);
    }

    /** Take the mark off a party that was confirmed, with why. */
    public function lift(Request $request, LegalEntity $entity, SanctionsPotentialMatch $match): JsonResponse
    {
        $this->sameEntity($entity, $match);
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);

        return $this->answered($this->decisions->lift($match, trim($data['reason']), $this->reader($request)));
    }

    /** @return array<string, list<string>> */
    private static function howBad(): array
    {
        return [
            'severity' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', RiskVocabulary::SEVERITIES)],
            'likelihood' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', RiskVocabulary::LIKELIHOODS)],
        ];
    }

    /** @param  array{0: SanctionsPotentialMatch|null, 1: list<string>}  $result */
    private function answered(array $result, int $status = 200): JsonResponse
    {
        [$match, $problems] = $result;

        return $match === null
            ? $this->refused($problems)
            : response()->json(['data' => self::match($match->load(['decider:id,name', 'lifter:id,name', 'risk']))], $status);
    }

    /**
     * What was decided about each name and each entry of a list, last time, and whose risk is open.
     *
     * The same names are compared again whenever a list is, so one line stands for every time one
     * likeness was decided. A party that stands marked is never behind a later decision about it: the
     * mark goes only by being taken off.
     *
     * @return array{0: array<string, array<string, mixed>>, 1: array<string, int>} The decisions by what they are about, and the open risk by party.
     */
    private function decided(LegalEntity $entity): array
    {
        $rows = SanctionsPotentialMatch::query()
            ->where('legal_entity_id', $entity->id)
            ->whereIn('adjudication', Words::DECIDED)
            ->with(['run.listVersion', 'decider:id,name', 'lifter:id,name', 'risk'])
            ->orderBy('decided_at')->orderBy('id')
            ->get();
        [$decisions, $open] = [[], []];

        foreach ($rows as $match) {
            $party = ListedParties::partyOf($match);
            $key = self::whatItIsAbout($match->run, $match);
            $before = $decisions[$key] ?? null;

            if ($match->risk?->isClosed() === false) {
                $open[$party] = (int) $match->risk->id;
            }

            $decisions[$key] = [
                ...($before !== null && $before['marked'] && ! $match->isMarked() ? $before : [
                    ...self::match($match),
                    'subject_kind' => $match->run?->subject_kind,
                    'subject_label' => $match->run?->subject_label,
                    'list' => self::cited($match->run?->listVersion),
                    'party' => $party,
                ]),
                'times' => ($before['times'] ?? 0) + 1,
            ];
        }

        // The confirmed ones first, then what nobody could tell, then the rest. Each group from the last decided.
        $rank = static fn (array $line): int => match (true) {
            $line['marked'] => 0,
            $line['adjudication'] === Words::INCONCLUSIVE => 1,
            default => 2,
        };
        uasort($decisions, static fn (array $one, array $other): int => [$rank($one), $other['decided_at']] <=> [$rank($other), $one['decided_at']]);

        // One party has one risk, whichever of its likenesses led to it.
        return [array_map(static function (array $line) use ($open): array {
            $party = $line['party'];
            unset($line['party']);

            return [...$line, 'open_risk_id' => $open[$party] ?? null];
        }, $decisions), $open];
    }

    /** One name beside one entry of one list. */
    private static function whatItIsAbout(?SanctionsScreeningRun $run, SanctionsPotentialMatch $match): string
    {
        return implode("\n", [NameComparison::reduce((string) $run?->subject_label), (string) $run?->listVersion?->list_key, $match->list_entry_reference]);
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

    /** @return array<string, mixed>|null */
    private static function cited(?SanctionsListVersion $list): ?array
    {
        return $list === null ? null : [
            'list_key' => $list->list_key,
            'publisher' => $list->publisher,
            'publisher_ar' => $list->publisher_ar,
            'published_on' => $list->published_at?->toDateString(),
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $decided  by what each is about
     * @param  array<string, int>  $open  the open risk of each party
     * @return array<string, mixed>
     */
    private static function run(SanctionsScreeningRun $run, array $decided, array $open): array
    {
        $risk = $open[NameComparison::reduce((string) $run->subject_label)] ?? null;

        return [
            'id' => (int) $run->id,
            'subject_kind' => $run->subject_kind,
            'subject_label' => $run->subject_label,
            'outcome' => $run->outcome,
            'because' => $run->blocked_reason,
            'because_ar' => $run->blocked_reason_ar,
            'list' => self::cited($run->listVersion),
            'compared_from' => $run->criteria['likeness_from'] ?? null,
            'left_out' => (int) ($run->criteria['left_out'] ?? 0),
            'potential_matches' => $run->potential_matches,
            'matches' => $run->matches->sortByDesc('similarity')->map(static fn (SanctionsPotentialMatch $match): array => [
                ...self::match($match),
                // What somebody deciding now has to know: what was said the last time, and whether
                // the party has a risk open already.
                ...($match->isAdjudicated() ? [] : ['before' => self::before($decided[self::whatItIsAbout($run, $match)] ?? null), 'open_risk_id' => $risk]),
            ])->values()->all(),
            'ran_at' => $run->ran_at?->toIso8601String(),
            'ran_by' => $run->runner?->name,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $decision
     * @return array<string, mixed>|null
     */
    private static function before(?array $decision): ?array
    {
        return $decision === null ? null : array_intersect_key($decision, array_flip(['adjudication', 'decided_by', 'decided_at', 'reason', 'marked']));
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
            // Whether the party stands marked by it. Taking the mark off changes no decision.
            'marked' => $match->isMarked(),
            'lifted' => $match->lifted_at === null ? null : [
                'at' => $match->lifted_at->toIso8601String(),
                'by' => $match->lifter?->name,
                'reason' => $match->lift_reason,
            ],
            'risk_id' => $match->legal_risk_id === null ? null : (int) $match->legal_risk_id,
        ];
    }
}
