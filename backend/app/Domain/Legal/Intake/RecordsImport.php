<?php

declare(strict_types=1);

namespace App\Domain\Legal\Intake;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\EntityClock;
use App\Domain\Legal\FactField;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Obligations\DutiesByHand;
use App\Domain\Legal\Obligations\ObligationRegistry;
use App\Domain\Legal\Profile\FactRegister;
use App\Domain\Legal\Profile\Statement;
use App\Domain\Legal\Status\EvidenceRegister;
use App\Models\Jurisdiction;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\User;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Facts, duties and evidence brought in from a file, a row at a time, through the registers a person
 * writes to. What a form refuses, a row of a file is refused for the same reason and in the same words.
 *
 * A file is taken in whole or not at all. Looking at it first runs the very rows that taking it in
 * would write, and undoes them, so a holding that only passes one hundred per cent together with
 * the row above it is found before anything is kept.
 *
 * It writes to the company named in the address and to nothing else. A row that names another one is
 * refused in one way, whether that company exists here, belongs to somebody else or was mistyped.
 */
final class RecordsImport
{
    public const NEW = 'new';

    public const ALREADY_HERE = 'already_here';

    public const REFUSED = 'refused';

    /** @var array<string, array<string, list<LegalEntityFact>>> kind => [what it says => the rows that say it] */
    private array $held = [];

    /** Where a row of a list of duties says what the register of duties asks for. */
    private const COLUMN_OF = [
        'legal_rule_id' => 'duty', 'title' => 'duty', 'duty' => 'duty', 'title_ar' => 'duty_ar', 'basis' => 'basis', 'jurisdiction_id' => 'place',
        'topic' => 'subject', 'period' => 'period', 'due_on' => 'due', 'legal_document_id' => 'paper',
    ];

    /** @var ?Collection<int, LegalObligation> */
    private ?Collection $duties = null;

    /** @var ?array<int, array<string, int>> place => [what a duty its rules describe is called => the rule] */
    private ?array $described = null;

    /** @var ?array<string, list<int>> what a place is called => the places called that */
    private ?array $places = null;

    public function __construct(
        private readonly FactRegister $facts,
        private readonly ObligationRegistry $obligations,
        private readonly EvidenceRegister $evidence,
        private readonly DutiesByHand $byHand,
        private readonly EntityClock $clock,
        private readonly CompanyContext $companies,
    ) {}

    /**
     * What taking this file in would do. Nothing of it is kept.
     *
     * @param  list<array{line: int, said: array<string, mixed>, problems: list<string>}>  $rows
     * @param  Closure(Collection<int, LegalEntityFact|LegalObligationEvidence|LegalObligation>): array<int, array<string, mixed>>  $shown
     *                                                                                                                                      how the new records read to whoever looks, by id, asked while they are there
     * @return list<array<string, mixed>>
     */
    public function preview(LegalEntity $entity, string $holds, array $rows, User $by, Closure $shown): array
    {
        try {
            DB::transaction(function () use ($entity, $holds, $rows, $by, $shown): never {
                $done = $this->run($entity, $holds, $rows, null, $by);
                $read = $shown(collect($done)->pluck('record')->filter()->values());

                throw new NothingTaken(array_map(static fn (array $row): array => [
                    ...$row, 'shown' => $row['record'] === null ? null : ($read[(int) $row['record']->getKey()] ?? null),
                ], $done));
            });
        } catch (NothingTaken $looked) {
            return $looked->rows;
        }
    }

    /**
     * Take the file in, whole.
     *
     * @param  list<array{line: int, said: array<string, mixed>, problems: list<string>}>  $rows
     * @param  Closure(): LegalDocument  $keep  files the file itself as a paper of the company, which
     *                                          every row it brings then names
     * @return array{0: list<array<string, mixed>>, 1: list<string>} what became of each row, and why none was kept
     */
    public function take(LegalEntity $entity, string $holds, array $rows, Closure $keep, User $by): array
    {
        try {
            return DB::transaction(function () use ($entity, $holds, $rows, $keep, $by): array {
                $done = $this->run($entity, $holds, $rows, $keep(), $by);
                $states = array_count_values(array_column($done, 'state'));

                $problems = match (true) {
                    ($states[self::REFUSED] ?? 0) > 0 => ['some_rows_cannot_be_taken_in:file'],
                    ($states[self::NEW] ?? 0) === 0 => ['nothing_new_in_it:file'],
                    default => [],
                };

                return $problems === [] ? [$done, []] : throw new NothingTaken($done, $problems);
            });
        } catch (NothingTaken $stopped) {
            return [$stopped->rows, $stopped->problems];
        }
    }

    /** Whether a file of these rows names people or accounts, so that the file is kept as closely as they are. */
    public static function namesAParty(array $rows): bool
    {
        return array_filter($rows, static fn (array $row): bool => ($row['said']['key'] ?? null) !== null && LegalFactKey::isSensitive($row['said']['key'])) !== [];
    }

    /**
     * @param  list<array{line: int, said: array<string, mixed>, problems: list<string>}>  $rows
     * @return list<array{line: int, state: string, record: LegalEntityFact|LegalObligationEvidence|LegalObligation|null, said: array<string, mixed>, problems: list<string>}>
     */
    private function run(LegalEntity $entity, string $holds, array $rows, ?LegalDocument $file, User $by): array
    {
        $this->held = [];
        [$this->duties, $this->described, $this->places] = [null, null, null];

        return $this->facts->alone($entity, fn (LegalEntity $entity): array => array_map(function (array $row) use ($entity, $holds, $file, $by): array {
            [$record, $state, $problems] = match ($holds) {
                RecordsFile::FACTS => $this->fact($entity, $row, $file, $by),
                RecordsFile::EVIDENCE => $this->proof($entity, $row, $file, $by),
                RecordsFile::DUTIES => $this->listed($entity, $row, $file, $by),
            };

            return ['line' => $row['line'], 'state' => $state, 'record' => $record, 'said' => $row['said'], 'problems' => array_values(array_unique($problems))];
        }, $rows));
    }

    /**
     * @param  array{line: int, said: array<string, mixed>, problems: list<string>}  $row
     * @return array{0: ?LegalEntityFact, 1: string, 2: list<string>}
     */
    private function fact(LegalEntity $entity, array $row, ?LegalDocument $file, User $by): array
    {
        $said = $row['said'];
        [$key, $value] = [$said['key'], $said['value']];
        $problems = [...$row['problems'], ...self::companyProblems($entity, $said['company'])];

        if ($key === null) {
            return [null, self::REFUSED, $problems];
        }

        // Whether a row is here already is an answer about what is on record. It is given only to
        // somebody who may read that record.
        if (LegalFactKey::isSensitive($key) && ! $by->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES)) {
            return [null, self::REFUSED, [...$problems, 'names_people_or_accounts:fact']];
        }

        [$paper, $wrong] = $this->paper($entity, $said['paper']);
        $until = $said['effective_to'] === '' ? null : $said['effective_to'];
        $problems = [...$problems, ...$wrong, ...LegalFactKey::problemsWith($key, $value)];

        if ($problems === []) {
            [$same, $wrong] = $this->factAlreadyHere($entity, $key, $value, $said['effective_from'], $until);

            if ($same !== null) {
                return [$same, self::ALREADY_HERE, []];
            }

            if ($wrong !== []) {
                return [null, self::REFUSED, $wrong];
            }
        }

        if ($problems === []) {
            [$fact, $problems] = $this->facts->record((int) $entity->id, $key, $value, new Statement(
                effectiveOn: $said['effective_from'],
                sourceNote: self::note($said['source_note'], $row['line'], $file),
                evidenceDocumentId: $paper?->id ?? $file?->id,
            ), $by, effectiveTo: $until);

            if ($fact instanceof LegalEntityFact) {
                $this->held[$key][self::sayingOf($key, $value)][] = $fact;

                return [$fact, self::NEW, []];
            }
        }

        // The register stops at the first kind of trouble. Whoever has the file is told all of it.
        return [null, self::REFUSED, [...$problems, ...$this->pointsAtNothing($entity, $key, $value, $problems, $by)]];
    }

    /**
     * @param  array{line: int, said: array<string, mixed>, problems: list<string>}  $row
     * @return array{0: ?LegalObligationEvidence, 1: string, 2: list<string>}
     */
    private function proof(LegalEntity $entity, array $row, ?LegalDocument $file, User $by): array
    {
        $said = $row['said'];
        [$duty, $aboutTheDuty] = $said['duty'] === '' ? [null, []] : $this->duty($entity, $said['duty'], $said['due']);
        [$paper, $aboutThePaper] = $this->paper($entity, $said['paper']);
        $problems = [...$row['problems'], ...self::companyProblems($entity, $said['company']), ...$aboutTheDuty, ...$aboutThePaper];

        if ($problems !== [] || ! $duty instanceof LegalObligation) {
            return [null, self::REFUSED, $problems];
        }

        $on = $said['occurred_on'] === '' ? null : $said['occurred_on'];
        $same = $this->proofAlreadyHere($duty, $said, $on);

        if ($same instanceof LegalObligationEvidence) {
            return [$same, self::ALREADY_HERE, []];
        }

        [$evidence, $wrong] = $this->obligations->recordEvidence($duty, [
            'kind' => $said['proof'],
            'reference' => $said['reference'],
            'shows' => $said['shows'],
            'description' => self::note($said['description'], $row['line'], $file),
            'occurred_on' => $on,
            'valid_until' => $said['valid_until'] === '' ? null : $said['valid_until'],
            'legal_document_id' => $paper?->id ?? $file?->id,
        ], $by);

        if (! $evidence instanceof LegalObligationEvidence) {
            // Everything a file can get wrong was asked above. What is left is about the paper.
            return [null, self::REFUSED, array_map(static fn (string $problem): string => match ($problem) {
                'the_document_has_no_file_any_more' => 'has_no_file_any_more:paper',
                default => 'unknown:paper',
            }, $wrong)];
        }

        if ($file instanceof LegalDocument) {
            // It proves nothing until somebody accepts it, so it goes to whoever decides.
            $this->evidence->ask($evidence->fresh(['obligation']), $by);
        }

        return [$evidence, self::NEW, []];
    }

    /**
     * A duty off the company's own list: the one an approved rule of that place goes by this name for,
     * in the period the row gives, or else one of the company's own.
     *
     * A row that gives a period means one a rule describes. Where no rule goes by its name it is
     * refused, and not taken in as something else because a word of it was typed otherwise.
     *
     * @param  array{line: int, said: array<string, mixed>, problems: list<string>}  $row
     * @return array{0: ?LegalObligation, 1: string, 2: list<string>}
     */
    private function listed(LegalEntity $entity, array $row, ?LegalDocument $file, User $by): array
    {
        $said = $row['said'];
        [$place, $aboutThePlace] = $this->place($entity, $said['place']);
        [$paper, $aboutThePaper] = $this->paper($entity, $said['paper']);
        $problems = [...$row['problems'], ...self::companyProblems($entity, $said['company']), ...$aboutThePlace, ...$aboutThePaper];

        $rule = $place === null || $said['duty'] === '' ? null : $this->ruleCalled($entity, $place, $said['duty']);

        if ($rule === null && $said['period'] !== '' && $place !== null && $said['duty'] !== '') {
            $problems[] = 'no_rule_by_this_name:duty';
        }

        if ($problems !== []) {
            return [null, self::REFUSED, $problems];
        }

        [$duty, $wrong] = $this->byHand->add($entity, [
            'basis' => $said['basis'], 'due_on' => $said['due'], 'legal_document_id' => $paper?->id,
            ...($rule === null
                ? ['jurisdiction_id' => $place, 'topic' => $said['topic'], 'title' => $said['duty'], 'title_ar' => $said['duty_ar']]
                : ['legal_rule_id' => $rule, 'period' => $said['period']]),
        ], $by, LegalObligation::IMPORTED, $file);

        if ($duty instanceof LegalObligation) {
            // While the list is only looked at, the day it gives is not in the row yet.
            return [$duty->setAttribute('due_on', $duty->due_on ?? ($said['due'] === '' ? null : $said['due'])), $wrong === [] ? self::NEW : self::ALREADY_HERE, []];
        }

        return [null, self::REFUSED, array_map(static function (string $problem): string {
            [$code, $field] = [...explode(':', $problem, 2), ''];

            return $code.':'.(self::COLUMN_OF[$field] ?? $field);
        }, $wrong)];
    }

    /**
     * The place a row names, by its code or by either of its names, or the company's own where it names none.
     *
     * @return array{0: ?int, 1: list<string>}
     */
    private function place(LegalEntity $entity, string $named): array
    {
        if ($named === '') {
            return $entity->jurisdiction_id === null ? [null, ['missing:place']] : [(int) $entity->jurisdiction_id, []];
        }

        if ($this->places === null) {
            $this->places = [];

            foreach (Jurisdiction::query()->get(['id', 'code', 'name', 'name_ar']) as $place) {
                foreach (array_unique(array_map(TableFile::plain(...), array_filter([$place->code, $place->name, $place->name_ar]))) as $called) {
                    $this->places[$called][] = (int) $place->id;
                }
            }
        }

        $found = $this->places[TableFile::plain($named)] ?? [];

        return count($found) === 1 ? [$found[0], []] : [null, [$found === [] ? 'no_such_place:place' : 'several_places:place']];
    }

    /** The rule of a place whose duty goes by this name, asked once for a file. */
    private function ruleCalled(LegalEntity $entity, int $place, string $named): ?int
    {
        if ($this->described === null) {
            $this->described = [];

            foreach ($this->byHand->offered($entity, $this->clock->today($entity)) as ['place' => $where, 'duties' => $duties]) {
                foreach ($duties as ['rule' => $rule]) {
                    foreach (array_filter([$rule->title, $rule->title_ar, $rule->key]) as $called) {
                        $this->described[(int) $where->id][TableFile::plain($called)] ??= (int) $rule->id;
                    }
                }
            }
        }

        return $this->described[$place][TableFile::plain($named)] ?? null;
    }

    /**
     * A row that names its company names this one, or it is not taken.
     *
     * @return list<string>
     */
    private static function companyProblems(LegalEntity $entity, string $named): array
    {
        if ($named === '') {
            return [];
        }

        $names = array_map(TableFile::plain(...), array_filter([
            (string) $entity->id, $entity->name, $entity->name_ar, $entity->registration_number,
        ], static fn (?string $name): bool => $name !== null && $name !== ''));

        return in_array(TableFile::plain($named), $names, true) ? [] : ['not_this_company:company'];
    }

    /**
     * The paper a row names, where whoever brings the file could open it. One they could not is not there.
     *
     * @return array{0: ?LegalDocument, 1: list<string>}
     */
    private function paper(LegalEntity $entity, string $number): array
    {
        if ($number === '' || preg_match('/^\d{1,15}$/D', $number) !== 1) {
            return [null, []];
        }

        $paper = LegalDocument::query()->with('attachment')->where('legal_entity_id', $entity->id)->whereKey((int) $number)->first();
        $opens = $paper instanceof LegalDocument && ($paper->attachment === null || $paper->attachment->stillReadableBy($this->companies->grantedIds()));

        return $opens ? [$paper, []] : [null, ['unknown:paper']];
    }

    /**
     * The row that already says this, or why it cannot be said again from another day.
     *
     * A list saved twice with two dates would otherwise give a company every shareholder twice.
     *
     * @param  array<string, mixed>  $value
     * @return array{0: ?LegalEntityFact, 1: list<string>}
     */
    private function factAlreadyHere(LegalEntity $entity, string $key, array $value, string $from, ?string $until): array
    {
        $this->held[$key] ??= LegalEntityFact::query()
            ->where('legal_entity_id', $entity->id)->aboutTheEntity()->ofKind($key)->authoritative()->whereNull('withdrawn_at')
            ->get()->groupBy(static fn (LegalEntityFact $fact): string => self::sayingOf($key, $fact->value ?? []))
            ->map(static fn (Collection $rows): array => $rows->values()->all())->all();

        $isOneState = LegalFactKey::recordsOneStateOverTime($key);
        $alongside = false;

        foreach ($this->held[$key][self::sayingOf($key, $value)] ?? [] as $fact) {
            [$began, $ended] = [$fact->effective_from->toDateString(), $fact->effective_to?->toDateString()];

            if ($began === $from) {
                return [$fact, []];
            }

            $alongside = $alongside || ($began < $from
                ? $ended === null || $ended >= $from
                : ! $isOneState && ($until === null || $until >= $began));
        }

        return [null, $alongside ? ['on_record_from_another_day:effective_from'] : []];
    }

    /**
     * What a value says, whichever way its figures and its spaces were typed.
     *
     * @param  array<string, mixed>  $value
     */
    private static function sayingOf(string $key, array $value): string
    {
        $said = [];

        foreach ($value as $field => $given) {
            if ($given === null || $given === '') {
                continue;
            }

            $said[$field] = match (true) {
                is_bool($given) => $given,
                in_array(FactField::typeOf($key, (string) $field), [FactField::PERCENTAGE, FactField::AMOUNT], true) => (string) (FactField::decimal($given)?->strippedOfTrailingZeros() ?? $given),
                default => mb_strtolower((string) preg_replace('/\s+/u', ' ', trim((string) $given))),
            };
        }

        ksort($said);

        return hash('sha256', (string) json_encode($said));
    }

    /**
     * What a value points at and nobody finds, for the fields not already said to be wrong.
     *
     * @param  array<string, mixed>  $value
     * @param  list<string>  $problems
     * @return list<string>
     */
    private function pointsAtNothing(LegalEntity $entity, string $key, array $value, array $problems, User $by): array
    {
        $wrong = array_map(static fn (string $problem): string => explode(':', $problem, 2)[1] ?? '', $problems);
        $rest = array_diff_key($value, array_flip($wrong));

        return $this->facts->referenceProblems($entity, $key, array_filter($rest, is_scalar(...)), $by);
    }

    /**
     * The duty a row names, by its number or by what it is called, and the day it is due where more
     * than one is called that.
     *
     * @return array{0: ?LegalObligation, 1: list<string>}
     */
    private function duty(LegalEntity $entity, string $named, string $due): array
    {
        $this->duties ??= LegalObligation::query()->with('rule')->where('legal_entity_id', $entity->id)->get()->keyBy('id');
        $number = ltrim($named, '#');

        if (preg_match('/^\d{1,15}$/D', $number) === 1) {
            $duty = $this->duties->get((int) $number);

            return $duty instanceof LegalObligation ? [$duty, []] : [null, ['unknown:duty']];
        }

        $called = TableFile::plain($named);
        $found = $this->duties->filter(static fn (LegalObligation $duty): bool => in_array(
            $called, array_map(TableFile::plain(...), [...array_values($duty->called()), (string) $duty->obligation_key]), true,
        ));

        if ($found->isEmpty()) {
            return [null, ['unknown:duty']];
        }

        if ($due !== '') {
            $found = $found->filter(static fn (LegalObligation $duty): bool => $duty->due_on?->toDateString() === $due);

            if ($found->isEmpty()) {
                return [null, ['none_due_that_day:due']];
            }
        }

        return $found->count() === 1 ? [$found->first(), []] : [null, ['more_than_one:duty']];
    }

    /** @param  array<string, mixed>  $said */
    private function proofAlreadyHere(LegalObligation $duty, array $said, ?string $on): ?LegalObligationEvidence
    {
        return $duty->evidence()
            ->where('kind', $said['proof'])
            ->where('shows', $said['shows'])
            ->where('review_state', '<>', LegalObligationEvidence::WITHDRAWN)
            ->when($on === null, static fn ($query) => $query->whereNull('occurred_on'), static fn ($query) => $query->whereDate('occurred_on', $on))
            ->get()
            ->first(static fn (LegalObligationEvidence $proof): bool => TableFile::plain($proof->reference) === TableFile::plain($said['reference']));
    }

    /** What the row says for itself, and which row of which paper it was. */
    private static function note(string $said, int $line, ?LegalDocument $file): ?string
    {
        $row = $file === null ? null : sprintf('Row %1$d of document %2$d / السطر %1$d من المستند %2$d', $line, $file->id);

        return trim(implode("\n", array_filter([$said, $row]))) ?: null;
    }
}
