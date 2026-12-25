<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\AdviserAssignment;
use App\Models\LegalDocument;
use App\Models\Scopes\AdviserScope;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Rows;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which records somebody from outside was given, asked of the database each time it matters.
 *
 * Every rule about it stands here, and {@see AdviserScope} puts it on the records themselves. A line
 * opens something while it stands itself, while the engagement it was given under stands, and while
 * that engagement still names the part of the centre the record belongs to. All of that is one
 * condition of the query that reads the record, so nothing is remembered between two of them.
 *
 * Where a request is held to one engagement only what was given under that one counts. Outside a
 * request it is what was given under every engagement that stands.
 */
final readonly class AdviserAssignments
{
    /** The tables that hold the records themselves, and the kind each is given as. */
    public const RECORDS = [
        'legal_obligations' => 'obligation',
        'legal_filings' => 'filing',
        'legal_documents' => 'document',
        'legal_correspondence' => 'letter',
        'legal_cases' => 'case',
        'legal_risks' => 'risk',
        'legal_entity_registrations' => 'registration',
        'legal_data_rooms' => 'data_room',
    ];

    /**
     * What is kept about a record, and the column that says which one. It is seen by whoever sees the
     * record, and a paper beside it is not: that one is given by its own name.
     *
     * @var array<string, array<string, string>>
     */
    public const KEPT_ABOUT = [
        'legal_obligation_contributions' => ['legal_obligation_id' => 'obligation'],
        'legal_obligation_escalations' => ['legal_obligation_id' => 'obligation'],
        'legal_obligation_evaluations' => ['legal_obligation_id' => 'obligation'],
        'legal_obligation_evidence' => ['legal_obligation_id' => 'obligation'],
        'legal_obligation_exceptions' => ['legal_obligation_id' => 'obligation'],
        'legal_obligation_overrides' => ['legal_obligation_id' => 'obligation'],
        'legal_filing_artifacts' => ['legal_filing_id' => 'filing'],
        'legal_filing_submissions' => ['legal_filing_id' => 'filing'],
        'legal_document_decisions' => ['legal_document_id' => 'document'],
        'legal_document_extractions' => ['legal_document_id' => 'document'],
        'legal_document_findings' => ['legal_document_id' => 'document'],
        'legal_document_links' => ['legal_document_id' => 'document'],
        'legal_correspondence_drafts' => ['legal_correspondence_id' => 'letter'],
        'legal_correspondence_events' => ['legal_correspondence_id' => 'letter'],
        'legal_correspondence_requirements' => ['legal_correspondence_id' => 'letter'],
        'legal_case_changes' => ['legal_case_id' => 'case'],
        'legal_case_risks' => ['legal_case_id' => 'case', 'legal_risk_id' => 'risk'],
        'legal_costs' => ['legal_case_id' => 'case', 'legal_obligation_id' => 'obligation'],
        'legal_penalty_estimates' => ['legal_risk_id' => 'risk'],
        'legal_risk_changes' => ['legal_risk_id' => 'risk'],
        'legal_risk_evidence' => ['legal_risk_id' => 'risk'],
        'legal_risk_fines' => ['legal_risk_id' => 'risk', 'legal_case_id' => 'case'],
    ];

    /**
     * The pages about a whole entity: the part each belongs to, and the records it has to read to be
     * right. A total over all of them says something of each, so it is opened by its own name and never
     * because one of them was given.
     *
     * @var array<string, array{area: string, reads: list<string>}>
     */
    public const REGISTERS = [
        'compliance_standing' => ['area' => 'obligations', 'reads' => ['obligation', 'filing']],
        'tax_position' => ['area' => 'tax', 'reads' => ['obligation', 'filing', 'registration']],
        'tax_registrations' => ['area' => 'tax', 'reads' => ['registration']],
        'tax_thresholds' => ['area' => 'tax', 'reads' => ['registration']],
        'corporate_file' => ['area' => 'corporate', 'reads' => ['registration']],
        'governance' => ['area' => 'corporate', 'reads' => []],
        'risk_picture' => ['area' => 'cases', 'reads' => ['case', 'risk']],
        'law' => ['area' => 'rules', 'reads' => []],
    ];

    /** One compliance report by its name, which follows this. */
    public const REPORT = 'report:';

    /**
     * The days a calendar and a notice tell of, by the record each stands on: a kind that is given by
     * number, or the page that lists it.
     */
    private const DAYS = [
        'duty' => 'obligation',
        'document' => 'document',
        'letter' => 'letter',
        'case' => 'case',
        'risk' => 'risk',
        'registration' => 'registration',
    ];

    private const DAYS_OF_A_PAGE = [
        'act' => 'governance',
        'dividend' => 'governance',
        'agreement' => 'corporate_file',
        'rule' => 'law',
        'change' => 'law',
    ];

    public function __construct(private EngagementInForce $engagements) {}

    /** The part of the centre a page belongs to, or null where there is no such page. */
    public static function areaOfRegister(string $key): ?string
    {
        return str_starts_with($key, self::REPORT) ? 'reports' : (self::REGISTERS[$key]['area'] ?? null);
    }

    /** @return list<string> the kinds of record a page reads whole while it is the page that was asked for */
    public static function readBy(string $register): array
    {
        return str_starts_with($register, self::REPORT) ? array_keys(AdviserAssignment::AREA_OF) : (self::REGISTERS[$register]['reads'] ?? []);
    }

    /** Whether a table holds anything that is given one by one. */
    public static function decidesAbout(string $table): bool
    {
        return isset(self::RECORDS[$table]) || isset(self::KEPT_ABOUT[$table]);
    }

    /**
     * Leave of a table what this person was given.
     *
     * @param  Builder<*>  $rows
     */
    public function narrow(Builder $rows, string $table, User $reader): void
    {
        $by = isset(self::RECORDS[$table]) ? ['id' => self::RECORDS[$table]] : (self::KEPT_ABOUT[$table] ?? []);

        // The page this request is about was given whole, and it is wrong unless it reads all of these.
        if (array_intersect($by, $this->engagements->readWhole($reader)) !== []) {
            return;
        }

        $rows->where(function (Builder $either) use ($by, $table, $reader): void {
            foreach ($by as $column => $kind) {
                $either->orWhereIn($table.'.'.$column, $this->ids($reader, $kind));

                // What a return rests on is kept under the obligation it answers. The obligation's own
                // page stays shut.
                if ($kind === 'obligation' && $column !== 'id') {
                    $either->orWhereIn($table.'.'.$column, DB::table('legal_filings')
                        ->whereIn('legal_filings.id', $this->ids($reader, 'filing'))->select('legal_filings.legal_obligation_id'));
                }
            }
        });
    }

    /** The numbers of one kind that are open to this person now, under one engagement where it is named, as a query for another to stand on. */
    public function ids(User $reader, string $kind, ?UserLegalEntityAccess $under = null): Rows
    {
        $given = $this->standing($reader, $kind, AdviserAssignment::AREA_OF[$kind])
            ->when($under !== null, static fn (Rows $rows) => $rows->where('given.engagement_id', $under->id))
            ->select('given.subject_id as record');

        // A paper they brought themselves is theirs to read, whichever engagement it came under.
        return $kind !== 'document' ? $given : self::papersOf($reader, $given)
            ->when($under !== null, static fn (Rows $rows) => $rows->where('paper.legal_entity_id', $under->legal_entity_id))
            ->select('paper.id as record');
    }

    /** The papers somebody brought in themselves, and those among some numbers. */
    private static function papersOf(User $reader, ?Rows $given = null): Rows
    {
        return DB::table('legal_documents as paper')
            ->where(static fn (Rows $either): Rows => $either
                ->whereIn('paper.engagement_id', DB::table(StandingGrant::TABLE)->where('user_id', $reader->id)->select('id'))
                ->when($given !== null, static fn (Rows $rows) => $rows->orWhereIn('paper.id', $given)));
    }

    /**
     * Every record that one engagement opens now, by kind and number, for a client to know which of its
     * links lead somewhere. It opens nothing by itself: the record is asked for again where it is read.
     *
     * @return array<string, list<int>> only the kinds of which there is one
     */
    public function records(User $reader, UserLegalEntityAccess $under): array
    {
        if (! $under->stands()) {
            return [];
        }

        $readsPrivileged = in_array(Permissions::LEGAL_VIEW_PRIVILEGED, app(AuthorityCeiling::class)->cut(Engagement::keysOf($under)), true);
        $open = array_map(fn (string $kind): Rows => DB::query()->fromSub($this->ids($reader, $kind, $under), 'open')
            // A paper marked as privileged is not there for them, whoever gave it.
            ->when($kind === 'document' && ! $readsPrivileged, static fn (Rows $rows) => $rows
                ->whereNotIn('open.record', DB::table('legal_documents')->whereNotNull('privileged_at')->select('id')))
            ->selectRaw("'{$kind}' as kind, open.record"), array_keys(AdviserAssignment::AREA_OF));

        return array_reduce(array_slice($open, 1), static fn (Rows $all, Rows $more): Rows => $all->union($more), $open[0])
            ->orderBy('record')->get()->groupBy('kind')
            ->map(static fn (Collection $some): array => $some->pluck('record')->map(intval(...))->all())->all();
    }

    /** Whether one record is open to this person now. */
    public function opens(User $reader, string $kind, int $id): bool
    {
        return $this->ids($reader, $kind)->where($kind === 'document' ? 'paper.id' : 'given.subject_id', $id)->exists();
    }

    /** Whether one page about the whole entity is. */
    public function opensRegister(User $reader, string $key, ?int $legalEntityId = null): bool
    {
        $area = self::areaOfRegister($key);

        return $area !== null && $this->standing($reader, AdviserAssignment::REGISTER, $area)
            ->where('given.register_key', $key)
            ->when($legalEntityId !== null, static fn (Rows $rows) => $rows->where('given.legal_entity_id', $legalEntityId))
            ->exists();
    }

    /** @return list<string> the pages about the whole entity that are open to this person now, under one engagement where it is named */
    public function registers(User $reader, ?UserLegalEntityAccess $under = null, bool $toTake = false): array
    {
        return $this->standing($reader, AdviserAssignment::REGISTER, null)
            ->when($under !== null, static fn (Rows $rows) => $rows->where('given.engagement_id', $under->id))
            ->when($toTake, static fn (Rows $rows) => $rows->where('given.may_take_copy', true)->where('engagement.may_take_copies', true))
            ->distinct()->orderBy('given.register_key')
            ->get(['given.register_key', 'engagement.areas'])
            ->filter(static fn (object $line): bool => in_array(self::areaOfRegister((string) $line->register_key), (array) json_decode((string) $line->areas, true), true))
            ->pluck('register_key')->map(strval(...))->unique()->values()->all();
    }

    /** Whether what this person was given under one engagement lets them take a copy of this one away. */
    public function mayTakeACopyOf(User $reader, string $kind, int $id): bool
    {
        return $this->standing($reader, $kind, AdviserAssignment::AREA_OF[$kind])
            ->where('given.subject_id', $id)->where('given.may_take_copy', true)->where('engagement.may_take_copies', true)->exists();
    }

    /** The same of a paper, which is also theirs to take where they brought it in themselves. */
    public function mayTakeThePaper(User $reader, LegalDocument $paper): bool
    {
        return ($paper->engagement_id !== null && (int) $paper->recorded_by === (int) $reader->id)
            || $this->mayTakeACopyOf($reader, 'document', (int) $paper->id);
    }

    /** @see self::mayTakeACopyOf() for a page about the whole entity */
    public function mayTakeRegister(User $reader, string $key): bool
    {
        return $this->standing($reader, AdviserAssignment::REGISTER, (string) self::areaOfRegister($key))
            ->where('given.register_key', $key)->where('given.may_take_copy', true)->where('engagement.may_take_copies', true)->exists();
    }

    /**
     * The records of one kind of day that are open to this person, by number. Null where the day is of a
     * page that is open whole, and false where none of them is.
     */
    public function ofTheDay(User $reader, string $day): Rows|false|null
    {
        if (isset(self::DAYS_OF_A_PAGE[$day])) {
            return $this->opensRegister($reader, self::DAYS_OF_A_PAGE[$day]) ? null : false;
        }

        return match (true) {
            isset(self::DAYS[$day]) => $this->ids($reader, self::DAYS[$day]),
            $day === 'evidence' => DB::table('legal_obligation_evidence as proof')
                ->whereIn('proof.legal_obligation_id', $this->ids($reader, 'obligation'))->select('proof.id as record'),
            default => false,
        };
    }

    /** Whether one of those days may be told to this person. */
    public function opensDay(User $reader, string $day, int $record, ?int $legalEntityId = null): bool
    {
        if (isset(self::DAYS_OF_A_PAGE[$day])) {
            return $this->opensRegister($reader, self::DAYS_OF_A_PAGE[$day], $legalEntityId);
        }

        return isset(self::DAYS[$day])
            ? $this->opens($reader, self::DAYS[$day], $record)
            : $this->ofTheDay($reader, $day) instanceof Rows && $this->ofTheDay($reader, $day)->where('proof.id', $record)->exists();
    }

    /**
     * The kinds of day a calendar can hold for this person now.
     *
     * @param  list<string>  $areas  what their engagement names
     * @return list<string>
     */
    public function daysFor(User $reader, array $areas): array
    {
        $pages = $this->registers($reader);

        return array_values(array_filter(
            Engagement::daysUnder($areas),
            static fn (string $day): bool => ! isset(self::DAYS_OF_A_PAGE[$day]) || in_array(self::DAYS_OF_A_PAGE[$day], $pages, true),
        ));
    }

    /**
     * The work this person was given whose record is no longer open to them, by number: it is named after
     * that record.
     */
    public function workNoLongerOpen(User $reader): Rows
    {
        return DB::table('tasks as work')
            ->join('legal_advice_reviews as asked', 'asked.id', '=', 'work.subject_id')
            ->where('work.kind', 'adviser_review')
            ->where('asked.reviewer_id', $reader->id)
            ->whereNotExists($this->standing($reader, null, null)
                ->whereColumn('given.subject_kind', 'asked.subject_kind')->whereColumn('given.subject_id', 'asked.subject_id')->select('given.id'))
            ->select('work.id as record');
    }

    /** The lines that count now for this person, of one kind and one part of the centre where those are named. */
    private function standing(User $reader, ?string $kind, ?string $area): Rows
    {
        $lines = self::allStanding($reader)
            ->when($kind !== null, static fn (Rows $rows) => $rows->where('given.subject_kind', $kind))
            // Handing a paper over in answer to a request is a decision about that paper, whatever the engagement names.
            ->when($area !== null, static fn (Rows $rows) => $rows->where(static fn (Rows $open): Rows => $open
                ->whereJsonContains('engagement.areas', $area)->orWhere('given.origin', AdviserAssignment::HANDED_OVER)));

        // Held to none, nothing was given at all.
        return $this->engagements->isHeld($reader) ? $lines->where('given.engagement_id', $this->engagements->heldId($reader) ?? 0) : $lines;
    }

    /**
     * Everything given to this person that stands now, under whichever engagement, and every paper they
     * brought in themselves, as one word for each: an answer drawn before one of them was given or taken back
     * can be told from one drawn after.
     *
     * @return list<string>
     */
    public function given(User $reader): array
    {
        return self::allStanding($reader)->selectRaw("'' as whose, given.id, given.may_take_copy")
            ->unionAll(self::papersOf($reader)->selectRaw("'own ' as whose, paper.id, false"))
            ->orderBy('whose')->orderBy('id')->get()
            ->map(static fn (object $one): string => $one->whose.$one->id.($one->may_take_copy ? '+' : ''))->all();
    }

    /** What stands of everything that was given to somebody, whichever engagement the request is held to. */
    private static function allStanding(User $reader): Rows
    {
        $now = now();

        return DB::table('adviser_assignments as given')
            ->join(StandingGrant::TABLE.' as engagement', 'engagement.id', '=', 'given.engagement_id')
            ->where('engagement.user_id', $reader->id)
            ->where('engagement.kind', UserLegalEntityAccess::ADVISOR)
            ->whereNotNull('engagement.discipline')
            ->whereNull('engagement.revoked_at')
            ->where(static fn (Rows $start): Rows => $start->whereNull('engagement.starts_at')->orWhere('engagement.starts_at', '<=', $now))
            ->where(static fn (Rows $end): Rows => $end->whereNull('engagement.expires_at')->orWhere('engagement.expires_at', '>', $now))
            ->whereNull('given.revoked_at')
            ->where('given.starts_at', '<=', $now)
            ->where('given.expires_at', '>', $now);
    }
}
