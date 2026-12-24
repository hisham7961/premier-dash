<?php

declare(strict_types=1);

namespace App\Domain\Legal\Books;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Profile\Statement;
use App\Domain\Legal\WindowOfBooks;
use App\Domain\Money\CurrencyPrecision;
use App\Models\LegalAccountingEntry;
use App\Models\LegalAccountingImport;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Entries a person types into the books of a company that is not on Odoo, one at a time.
 *
 * An entry is one amount on one day, to one account and from another. It is a draft until it is handed in
 * and counts once two others have reviewed and approved it ({@see BooksInTurn}). From then on it is never
 * changed or taken away: a mistake is reversed by a second entry that names it, and both stay to be read.
 * A month in which nothing happened has no entry, so somebody can say that too.
 *
 * Each rests on a paper or on words that say where it comes from. Nothing is written to Odoo.
 */
final class TypedEntries
{
    use WritesToOneEntity;

    public const SIDES = ['debit', 'credit'];

    /** What somebody may say of an account besides its kind, and how long it can be. */
    private const LONGEST = ['name' => 255, 'code' => 64];

    public function __construct(private readonly LegalEntityContext $entities) {}

    /**
     * @param  array<string, mixed>  $input  entry_date, amount, currency, debit_name, debit_type, debit_code
     *                                       and the same of credit, description, reference, source_note,
     *                                       evidence_document_id, again
     * @return array{0: ?LegalAccountingImport, 1: list<string>}
     */
    public function book(int $entityId, array $input, User $by, bool $readsThemAll = false): array
    {
        return $this->onEntity($entityId, static fn (LegalEntity $entity): array => self::written($entity, null, $input, $by, $readsThemAll));
    }

    /**
     * Put right an entry that has not been handed in, or that was sent back.
     *
     * @param  array<string, mixed>  $input  the whole of it, as {@see self::book()} takes it
     * @return array{0: ?LegalAccountingImport, 1: list<string>}
     */
    public function change(int $entityId, int $importId, array $input, User $by, bool $readsThemAll = false): array
    {
        return $this->onEntity($entityId, static function (LegalEntity $entity) use ($importId, $input, $by, $readsThemAll): array {
            $draft = LegalAccountingImport::query()->where('legal_entity_id', $entity->id)->whereKey($importId)->first();

            $problem = match (true) {
                $draft === null => 'unknown:record',
                $draft->kind !== LegalAccountingImport::TYPED || $draft->reverses_id !== null => 'only_an_entry_is_changed:import',
                ! in_array($draft->state, LegalAccountingImport::IN_HAND, true) => 'not_the_next_state:import',
                default => null,
            };

            return $problem !== null ? [null, [$problem]] : self::written($entity, $draft, $input, $by, $readsThemAll);
        });
    }

    /**
     * Throw away something typed that is still in hand. It never counted, so nothing of it is kept.
     *
     * @return array{0: ?LegalAccountingImport, 1: list<string>}
     */
    public function discard(int $entityId, int $importId): array
    {
        return $this->onEntity($entityId, static function (LegalEntity $entity) use ($importId): array {
            $draft = LegalAccountingImport::query()->where('legal_entity_id', $entity->id)->whereKey($importId)->first();

            $problem = match (true) {
                $draft === null => 'unknown:record',
                $draft->kind === LegalAccountingImport::FILE => 'a_file_is_put_away:import',
                ! in_array($draft->state, LegalAccountingImport::IN_HAND, true) => 'not_the_next_state:import',
                default => null,
            };

            if ($problem !== null) {
                return [null, [$problem]];
            }

            $draft->delete();

            return [$draft, []];
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: ?LegalAccountingImport, 1: list<string>}
     */
    private static function written(LegalEntity $entity, ?LegalAccountingImport $draft, array $input, User $by, bool $readsThemAll): array
    {
        [$day, $problems] = self::day($entity, $input['entry_date'] ?? null);
        $currency = strtoupper(self::text($input['currency'] ?? null) ?? (string) $entity->functional_currency);
        [$amount, $wrong] = self::amount($input['amount'] ?? null, $currency);
        [$rests, $unfounded] = self::rests($entity, $input);
        $problems = [...$problems, ...$wrong, ...$unfounded];
        $accounts = [];

        foreach (self::SIDES as $side) {
            [$accounts[$side], $of] = self::account($entity, $side, $input);
            $problems = [...$problems, ...$of];
        }

        if ($problems === [] && self::isOne($accounts['debit'], $accounts['credit'])) {
            $problems[] = 'same_account_twice:credit_name';
        }

        $words = ['description' => [self::text($input['description'] ?? null), 500], 'reference' => [self::text($input['reference'] ?? null), 120]];

        foreach ($words as $field => [$said, $longest]) {
            if ($said !== null && mb_strlen($said) > $longest) {
                $problems[] = 'too_long:'.$field;
            }
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        // The same amount between the same accounts on one day is most often one entry typed twice. Somebody who
        // may not read these books is asked only about what they typed themselves.
        if (! filter_var($input['again'] ?? false, FILTER_VALIDATE_BOOL) && self::isHere($entity, $day, $accounts, (string) $amount, $currency, $readsThemAll, $by, $draft)) {
            return [null, ['already_here:again']];
        }

        return [self::write($entity, $day, $currency, [
            ['debit' => (string) $amount, 'credit' => '0.0000', ...$accounts['debit']],
            ['debit' => '0.0000', 'credit' => (string) $amount, ...$accounts['credit']],
        ], ['description' => $words['description'][0], 'reference' => $words['reference'][0]], $rests, $by, draft: $draft), []];
    }

    /**
     * Undo one entry with a second: the same amount back between the same accounts, with why.
     *
     * @param  array<string, mixed>  $input  reason, entry_date, evidence_document_id
     * @return array{0: ?LegalAccountingImport, 1: list<string>}
     */
    public function reverse(int $entityId, int $importId, array $input, User $by): array
    {
        return $this->onEntity($entityId, function (LegalEntity $entity) use ($importId, $input, $by): array {
            $mistaken = LegalAccountingImport::query()->with('entries')->where('legal_entity_id', $entity->id)->whereKey($importId)->first();
            $first = $mistaken?->entries->first();

            $problem = match (true) {
                $mistaken === null => 'unknown:record',
                $mistaken->kind !== LegalAccountingImport::TYPED || $first === null => 'only_a_typed_entry_is_reversed:import',
                $mistaken->reverses_id !== null => 'a_reversal_stays:import',
                $mistaken->state !== LegalAccountingImport::ACCEPTED => 'only_a_booked_entry_is_reversed:import',
                $mistaken->reversalAsked()->exists() => 'already_reversed:import',
                default => null,
            };

            if ($problem !== null) {
                return [null, [$problem]];
            }

            /** @var LegalAccountingImport $mistaken */
            /** @var LegalAccountingEntry $first */
            $on = $first->entry_date->toDateString();
            [$day, $problems] = self::day($entity, $input['entry_date'] ?? $on);
            $reason = self::text($input['reason'] ?? null);
            [$rests, $unfounded] = self::rests($entity, $input, needed: false);

            $problems = [...$problems, ...$unfounded, ...array_values(array_filter([
                $reason === null ? 'missing:reason' : null,
                $day !== null && $day < $on ? 'before_the_entry:entry_date' : null,
            ]))];

            if ($problems !== []) {
                return [null, $problems];
            }

            return [self::write(
                $entity, (string) $day, (string) $first->currency,
                $mistaken->entries->map(static fn (LegalAccountingEntry $line): array => [
                    'debit' => $line->credit, 'credit' => $line->debit,
                    'account_code' => $line->account_code, 'account_name' => $line->account_name, 'account_type' => $line->account_type,
                ])->all(),
                ['description' => $first->description, 'reference' => $first->reference],
                $rests, $by, $mistaken, $reason,
            ), []];
        });
    }

    /**
     * Somebody's word that nothing was booked in some months, so that they are nought and not unknown.
     *
     * @param  array<string, mixed>  $input  from and until as `2026-03`, source_note, evidence_document_id
     * @return array{0: ?LegalAccountingImport, 1: list<string>}
     */
    public function quiet(int $entityId, array $input, User $by): array
    {
        return $this->onEntity($entityId, function (LegalEntity $entity) use ($input, $by): array {
            [$rests, $problems] = self::rests($entity, $input);
            $months = [];

            foreach (['from', 'until'] as $end) {
                $said = self::text($input[$end] ?? ($end === 'until' ? ($input['from'] ?? null) : null));
                $months[$end] = $said !== null && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/D', $said) === 1 ? CarbonImmutable::parse($said.'-01') : null;

                if ($months[$end] === null) {
                    $problems[] = ($said === null ? 'missing:' : 'not_a_month:').$end;
                }
            }

            if ($months['from'] !== null && $months['until'] !== null) {
                [$first, $last] = [$months['from'], $months['until']->endOfMonth()];

                $problems = [...$problems, ...array_values(array_filter([
                    $first->greaterThan($last) ? 'ends_before_it_starts:until' : null,
                    // What is still running can still have something booked in it.
                    $last->toDateString() >= (new EntityClock)->today($entity)->toDateString() ? 'that_month_is_not_over:until' : null,
                    self::isAnythingBooked($entity, $first, $last) ? 'something_was_booked_then:from' : null,
                    SignedDays::between((int) $entity->id, $first->toDateString(), $last->toDateString()) ? 'that_period_is_closed:from' : null,
                ]))];
            }

            return $problems !== [] ? [null, $problems] : [LegalAccountingImport::query()->create([
                'legal_entity_id' => $entity->id, 'kind' => LegalAccountingImport::NOTHING_BOOKED,
                'covers_from' => $months['from']?->toDateString(), 'covers_to' => $months['until']?->endOfMonth()->toDateString(),
                'state' => LegalAccountingImport::DRAFT, 'prepared_by' => $by->id, 'read_by' => $by->id, 'worked_on_by' => [(int) $by->id],
                ...$rests,
            ])->refresh(), []];
        });
    }

    /**
     * Whether something is booked between two days, in whichever books the entity keeps.
     *
     * In books on Odoo the month they begin in is not refused: the word is then about its days before the
     * first document, and {@see WindowOfBooks} reads it so.
     */
    private static function isAnythingBooked(LegalEntity $entity, CarbonImmutable $first, CarbonImmutable $last): bool
    {
        $begins = EntityBooks::verifiedCompanies($entity) === [] ? null : WindowOfBooks::of($entity)->beginOn();

        return ($begins !== null && CarbonImmutable::parse($begins)->endOfMonth()->toDateString() < $last->toDateString())
            || LegalAccountingEntry::query()->accepted()->where('legal_entity_id', $entity->id)
                ->whereBetween('entry_date', [$first->toDateString(), $last->toDateString()])->exists();
    }

    /**
     * Why somebody's word on quiet months cannot be taken now, or nothing: the books went on since.
     *
     * @return list<string>
     */
    public static function whyNotQuiet(LegalEntity $entity, LegalAccountingImport $word): array
    {
        [$first, $last] = [CarbonImmutable::parse($word->covers_from), CarbonImmutable::parse($word->covers_to)];

        return array_values(array_filter([
            self::isAnythingBooked($entity, $first, $last) ? 'something_was_booked_then:from' : null,
            SignedDays::between((int) $entity->id, $first->toDateString(), $last->toDateString()) ? 'that_period_is_closed:from' : null,
        ]));
    }

    /**
     * Why an entry cannot be booked now, or nothing: its day was closed since, its account was booked under
     * another kind, or what it undoes is undone already.
     *
     * @return list<string>
     */
    public static function whyNotBooked(LegalEntity $entity, LegalAccountingImport $entry): array
    {
        $lines = LegalAccountingEntry::query()->where('legal_accounting_import_id', $entry->id)->orderBy('line')->get();
        $undoes = $entry->reverses_id === null ? null : LegalAccountingImport::query()->where('legal_entity_id', $entity->id)->find($entry->reverses_id);
        $ofAnotherKind = $undoes === null && $lines->contains(static fn (LegalAccountingEntry $line): bool => self::named($entity, ['account_code' => $line->account_code, 'account_name' => $line->account_name])
            ->where('account_type', '<>', $line->account_type)->exists());

        return array_values(array_filter([
            $lines->isEmpty() ? 'missing:amount' : null,
            SignedDays::hold($entry) ? 'that_period_is_closed:entry_date' : null,
            $ofAnotherKind ? 'this_account_is_of_another_kind:import' : null,
            $entry->reverses_id !== null && ($undoes?->state !== LegalAccountingImport::ACCEPTED || $undoes->reversal()->exists()) ? 'already_reversed:import' : null,
        ]));
    }

    /** Whether the same amount between the same accounts is booked on the day of this entry already. For whoever reviews it. */
    public static function isAnother(LegalEntity $entity, LegalAccountingImport $entry): bool
    {
        [$debit, $credit] = [$entry->lineOn('debit'), $entry->lineOn('credit')];
        $account = static fn (LegalAccountingEntry $line): array => ['account_code' => $line->account_code, 'account_name' => $line->account_name];

        return $entry->kind === LegalAccountingImport::TYPED && $entry->reverses_id === null && $debit !== null && $credit !== null
            && self::isHere($entity, $debit->entry_date->toDateString(), ['debit' => $account($debit), 'credit' => $account($credit)], (string) $debit->debit, (string) $debit->currency, true, null, $entry);
    }

    /** How many entries typed for some days still stand: neither a reversal nor reversed. */
    public static function within(int $entityId, ?CarbonInterface $from, ?CarbonInterface $to): int
    {
        return $from === null || $to === null ? 0 : LegalAccountingImport::query()->counts()
            ->where('legal_entity_id', $entityId)->where('kind', LegalAccountingImport::TYPED)
            ->whereBetween('covers_from', [$from->toDateString(), $to->toDateString()])
            ->whereNull('reverses_id')->whereDoesntHave('reversal')->count();
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array{description: ?string, reference: ?string}  $said
     * @param  array{source_note: ?string, evidence_document_id: ?int}  $rests
     */
    private static function write(
        LegalEntity $entity, string $day, string $currency, array $lines, array $said, array $rests, User $by,
        ?LegalAccountingImport $reverses = null, ?string $why = null, ?LegalAccountingImport $draft = null,
    ): LegalAccountingImport {
        $import = $draft ?? new LegalAccountingImport([
            'legal_entity_id' => $entity->id, 'kind' => LegalAccountingImport::TYPED,
            'state' => LegalAccountingImport::DRAFT, 'prepared_by' => $by->id, 'read_by' => $by->id,
            'reverses_id' => $reverses?->id, 'reversal_reason' => $why,
        ]);

        $import->fill([
            'currency' => $currency, 'covers_from' => $day, 'covers_to' => $day,
            'rows_read' => count($lines), 'rows_new' => count($lines),
            'worked_on_by' => array_values(array_unique([...($import->worked_on_by ?? []), (int) $by->id])),
            ...$rests,
        ])->save();

        // One that was sent back stays that until it is handed in again, and is written anew as a whole.
        LegalAccountingEntry::query()->where('legal_accounting_import_id', $import->id)->delete();

        DB::table('legal_accounting_entries')->insert(array_map(static fn (array $line, int $at): array => [
            'legal_entity_id' => $entity->id, 'legal_accounting_import_id' => $import->id, 'line' => $at + 1,
            'entry_date' => $day, 'currency' => $currency, ...$said, ...$line,
            // Its own number is part of it, so that no file ever takes it for a line it already has.
            'digest' => hash('sha256', 'typed entry '.$import->id.' line '.$at),
        ], $lines, array_keys($lines)));

        return $import->refresh();
    }

    /**
     * What one side is booked to.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: array{account_code: ?string, account_name: ?string, account_type: string}, 1: list<string>}
     */
    private static function account(LegalEntity $entity, string $side, array $input): array
    {
        [$name, $code, $type] = [self::text($input[$side.'_name'] ?? null), self::text($input[$side.'_code'] ?? null), self::text($input[$side.'_type'] ?? null)];
        $account = ['account_code' => $code, 'account_name' => $name, 'account_type' => (string) $type];

        $problems = array_values(array_filter([
            $name === null ? 'missing:'.$side.'_name' : null,
            $type === null ? 'missing:'.$side.'_type' : (in_array($type, LegalAccountingEntry::TYPES, true) ? null : 'not_a_kind_of_account:'.$side.'_type'),
            mb_strlen((string) $name) > self::LONGEST['name'] ? 'too_long:'.$side.'_name' : null,
            mb_strlen((string) $code) > self::LONGEST['code'] ? 'too_long:'.$side.'_code' : null,
        ]));

        // An account is of one kind. Income under one entry and an asset under the next is two readings
        // of one thing, and every figure out of them would be wrong by the difference.
        if ($problems === [] && self::named($entity, $account)->where('account_type', '<>', $type)->exists()) {
            $problems[] = 'this_account_is_of_another_kind:'.$side.'_type';
        }

        return [$account, $problems];
    }

    /** The lines booked to one account: by its code where it has one, and by its name where it has none. */
    private static function named(LegalEntity $entity, array $account): mixed
    {
        return self::among(LegalAccountingEntry::query()->accepted()->where('legal_entity_id', $entity->id), $account);
    }

    /** @param  array<string, mixed>  $account */
    private static function among(mixed $lines, array $account): mixed
    {
        return $account['account_code'] !== null
            ? $lines->where('account_code', $account['account_code'])
            : $lines->whereNull('account_code')->whereRaw('lower(account_name) = ?', [mb_strtolower((string) $account['account_name'])]);
    }

    /** @param  array<string, mixed>  $one @param  array<string, mixed>  $other */
    private static function isOne(array $one, array $other): bool
    {
        return $one['account_code'] !== null || $other['account_code'] !== null
            ? $one['account_code'] === $other['account_code']
            : mb_strtolower((string) $one['account_name']) === mb_strtolower((string) $other['account_name']);
    }

    /**
     * @param  array<string, array<string, mixed>>  $accounts
     * @param  bool  $amongAll  among everything that counts, and not only among what this person typed
     */
    private static function isHere(LegalEntity $entity, string $day, array $accounts, string $amount, string $currency, bool $amongAll, ?User $by, ?LegalAccountingImport $besides): bool
    {
        $among = LegalAccountingImport::query()->where('legal_entity_id', $entity->id)->whereDate('covers_from', '<=', $day)->whereDate('covers_to', '>=', $day)
            // What was reversed is no longer there to be typed twice.
            ->whereNull('reverses_id')->whereDoesntHave('reversal')
            ->when($besides !== null, static fn ($some) => $some->whereKeyNot($besides?->id))
            ->where(static fn ($some) => $some
                ->where(static fn ($own) => $own->where('kind', LegalAccountingImport::TYPED)->where('prepared_by', $by->id ?? 0))
                ->when($amongAll, static fn ($all) => $all->orWhere('state', LegalAccountingImport::ACCEPTED)))
            ->select('id');
        $side = static fn (string $side): mixed => self::among(LegalAccountingEntry::query()->where('legal_entity_id', $entity->id)->whereIn('legal_accounting_import_id', $among), $accounts[$side])
            ->whereDate('entry_date', $day)->where($side, $amount)->where('currency', $currency);

        return $side('debit')->exists() && $side('credit')->exists();
    }

    /** @return array{0: ?string, 1: list<string>} */
    private static function day(LegalEntity $entity, mixed $said): array
    {
        $said = self::text($said);

        return match (true) {
            $said === null => [null, ['missing:entry_date']],
            ! Statement::isDate($said) => [null, ['not_a_date:entry_date']],
            $said > (new EntityClock)->today($entity)->toDateString() => [$said, ['not_here_yet:entry_date']],
            SignedDays::between((int) $entity->id, $said, $said) => [$said, ['that_period_is_closed:entry_date']],
            default => [$said, []],
        };
    }

    /** @return array{0: ?BigDecimal, 1: list<string>} */
    private static function amount(mixed $said, string $currency): array
    {
        $said = self::text($said);
        $amount = $said === null ? null : EntriesFile::amount($said);

        $problems = array_values(array_filter([
            preg_match('/^[A-Z]{3}$/D', $currency) === 1 ? null : 'missing:currency',
            match (true) {
                $said === null => 'missing:amount',
                $amount === null => 'not_an_amount:amount',
                $amount->isZero() => 'no_amount:amount',
                default => null,
            },
        ]));

        if ($problems === [] && $amount->strippedOfTrailingZeros()->getScale() > CurrencyPrecision::for($currency)) {
            $problems[] = 'more_decimals_than_the_currency_has:amount';
        }

        return [$amount, $problems];
    }

    /**
     * What an entry rests on: a paper of this company's, or words.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: array{source_note: ?string, evidence_document_id: ?int}, 1: list<string>}
     */
    private static function rests(LegalEntity $entity, array $input, bool $needed = true): array
    {
        $note = self::text($input['source_note'] ?? null);
        $paper = is_numeric($input['evidence_document_id'] ?? null) ? (int) $input['evidence_document_id'] : null;

        return [['source_note' => $note, 'evidence_document_id' => $paper], match (true) {
            $paper !== null && ! LegalDocument::query()->openToWhoeverAsks()->where('legal_entity_id', $entity->id)->whereKey($paper)->exists() => ['unknown:evidence_document_id'],
            $needed && $paper === null && $note === null => ['say_what_it_rests_on:source_note'],
            default => [],
        }];
    }

    private static function text(mixed $said): ?string
    {
        return is_scalar($said) && trim((string) $said) !== '' ? trim((string) $said) : null;
    }
}
