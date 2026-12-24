<?php

declare(strict_types=1);

namespace App\Domain\Legal\Books;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\Derived\EntriesRead;
use App\Domain\Legal\Derived\OwnBooks;
use App\Models\LegalAccountingEntry;
use App\Models\LegalAccountingImport;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The checks of the books of a company that is not on Odoo.
 *
 * They ask what an entry can answer: whether what was brought in balances, rests on a paper, names each
 * account under one kind, is there once, and is dated on a day the company could have had. What the
 * audit asks of invoices, taxes, payments and bank lines is not asked, because an entry has none, and
 * that is said beside them. Arithmetic with a stated rule, as every check of the audit is.
 */
final class ChecksOfOwnBooks
{
    public const BALANCE = 'own_entries_balance';

    public const PAPER = 'own_entries_paper';

    public const KINDS = 'own_entries_kinds';

    public const REPEATED = 'own_entries_repeated';

    public const DAYS = 'own_entries_days';

    public const ALL = [self::BALANCE, self::PAPER, self::KINDS, self::REPEATED, self::DAYS];

    /** What is asked of a company on Odoo and cannot be asked of entries. */
    public const NOT_HERE = 'own_entries_documents';

    /** How much it matters, in the words the audit has for it. */
    private const SEVERITY = [
        self::BALANCE => 'urgent', self::PAPER => 'notable', self::KINDS => 'urgent', self::REPEATED => 'notable', self::DAYS => 'notable',
    ];

    /** Two recorded things that contradict each other. Everything else is only worth a look. */
    private const CONTRADICTS = [self::KINDS];

    /** Records one check names. The count says how many there are. */
    private const NAMED = 25;

    /**
     * Every check over the days between two, in the shape the audit of a company on Odoo answers in.
     *
     * @return array{clean: bool, checks_run: int, findings: list<array<string, mixed>>, not_checked: list<array<string, mixed>>, read: ?EntriesRead}
     */
    public function over(LegalEntity $entity, string $from, string $to): array
    {
        $read = OwnBooks::over($entity, $from, $to);

        if ($read === null || $read->lines === 0) {
            return ['clean' => false, 'checks_run' => 0, 'findings' => [], 'not_checked' => array_map(
                static fn (string $check): array => self::notAsked($check, 'nothing_in_it'), self::ALL,
            ), 'read' => $read];
        }

        $findings = array_map(fn (string $check): array => self::finding($check, $entity, $from, $to, match ($check) {
            self::BALANCE => $this->balance($entity, $from, $to),
            self::PAPER => $this->paper($entity, $from, $to),
            self::KINDS => $this->kinds($entity, $from, $to),
            self::REPEATED => $this->repeated($entity, $from, $to),
            default => $this->days($entity, $from, $to),
        }), self::ALL);

        return [
            'clean' => array_filter($findings, static fn (array $one): bool => $one['status'] !== 'clean') === [],
            'checks_run' => count($findings),
            'findings' => $findings,
            'not_checked' => [self::notAsked(self::NOT_HERE, 'no_such_record')],
            'read' => $read,
        ];
    }

    // ---------------------------------------------------------------- the checks

    /** @return array{examined: int, affected: int, rows: list<array<string, mixed>>} */
    private function balance(LegalEntity $entity, string $from, string $to): array
    {
        $found = OwnBooks::unbalanced($entity, $from, $to);

        return ['examined' => $found['examined'], 'affected' => count($found['found']), 'rows' => array_map(static fn (array $one): array => [
            'reference' => $one['name'], 'date' => $one['on'], 'amount' => $one['difference'], 'currency' => $one['currency'],
            'values' => [
                self::money('debit', $one['debit'], $one['currency']),
                self::money('credit', $one['credit'], $one['currency']),
            ],
        ], $found['found'])];
    }

    /** @return array{examined: int, affected: int, rows: list<array<string, mixed>>} */
    private function paper(LegalEntity $entity, string $from, string $to): array
    {
        $typed = static fn (): Builder => LegalAccountingImport::query()->counts()
            ->where('legal_entity_id', $entity->id)->where('kind', LegalAccountingImport::TYPED)
            ->whereBetween('covers_from', [$from, $to])
            // What was reversed comes to nothing, and what reverses it says why by itself.
            ->whereNull('reverses_id')->whereDoesntHave('reversal');
        $without = $typed()->whereNull('evidence_document_id');

        return [
            'examined' => $typed()->count(),
            'affected' => (clone $without)->count(),
            'rows' => $without->with('entries')->orderByDesc('covers_from')->orderByDesc('id')->limit(self::NAMED)->get()
                ->map(static fn (LegalAccountingImport $one): array => self::entry($one->entries->first(), (string) $one->source_note))->all(),
        ];
    }

    /** @return array{examined: int, affected: int, rows: list<array<string, mixed>>} */
    private function kinds(LegalEntity $entity, string $from, string $to): array
    {
        $accounts = OwnBooks::balances($entity, $from, $to);
        $byAccount = collect($accounts)->groupBy(static fn (array $one): string => explode('|'.$one['type'], $one['account'])[0]);
        $found = $byAccount->filter(static fn (Collection $kinds): bool => $kinds->count() > 1);

        return ['examined' => $byAccount->count(), 'affected' => $found->count(), 'rows' => $found->take(self::NAMED)->map(static fn (Collection $kinds): array => [
            'reference' => implode(' ', array_filter([$kinds[0]['code'], $kinds[0]['name']])), 'date' => null, 'amount' => null, 'currency' => null,
            'values' => $kinds->map(static fn (array $one): array => [
                'label' => (string) __('legal_books.checks.booked_as', [], 'en'), 'label_ar' => (string) __('legal_books.checks.booked_as', [], 'ar'),
                'value' => (string) __('legal_books.types.'.$one['type'], [], 'en'), 'value_ar' => (string) __('legal_books.types.'.$one['type'], [], 'ar'),
                'kind' => 'text', 'currency' => null,
            ])->values()->all(),
        ])->values()->all()];
    }

    /** @return array{examined: int, affected: int, rows: list<array<string, mixed>>} */
    private function repeated(LegalEntity $entity, string $from, string $to): array
    {
        // One side is enough: whatever was booked twice has its debit there twice.
        $debits = self::lines($entity, $from, $to)->where('debit', '>', 0)
            ->whereHas('import', static fn (Builder $import): Builder => $import->whereNull('reverses_id')->whereDoesntHave('reversal'));
        $twice = (clone $debits)->toBase()
            ->groupByRaw('entry_date, account_code, case when account_code is null then lower(account_name) end, debit, currency')
            ->havingRaw('count(distinct legal_accounting_import_id) > 1')
            ->orderByDesc('entry_date')
            ->selectRaw('entry_date, account_code as code, max(account_name) as name, debit::text as debit, currency, count(distinct legal_accounting_import_id) as times')
            ->get();

        return ['examined' => $debits->count(), 'affected' => $twice->count(), 'rows' => $twice->take(self::NAMED)->map(static fn (object $one): array => [
            'reference' => implode(' ', array_filter([$one->code, $one->name])), 'date' => substr((string) $one->entry_date, 0, 10),
            'amount' => (string) $one->debit, 'currency' => (string) $one->currency,
            'values' => [[
                'label' => (string) __('legal_books.checks.times', [], 'en'), 'label_ar' => (string) __('legal_books.checks.times', [], 'ar'),
                'value' => (string) $one->times, 'kind' => 'count', 'currency' => null,
            ]],
        ])->values()->all()];
    }

    /** @return array{examined: int, affected: int, rows: list<array<string, mixed>>} */
    private function days(LegalEntity $entity, string $from, string $to): array
    {
        $today = (new EntityClock)->today($entity)->toDateString();
        $formed = $entity->formation_date?->toDateString();
        $lines = self::lines($entity, $from, $to);
        $outside = (clone $lines)->where(static fn (Builder $day) => $day->where('entry_date', '>', $today)
            ->when($formed !== null, static fn (Builder $either) => $either->orWhere('entry_date', '<', $formed)));

        return [
            'examined' => $lines->count(),
            'affected' => (clone $outside)->count(),
            'rows' => $outside->with('import:id,legal_entity_id,file_name')->orderBy('entry_date')->orderBy('id')->limit(self::NAMED)->get()
                ->map(static fn (LegalAccountingEntry $one): array => self::entry($one, null))->all(),
        ];
    }

    // ---------------------------------------------------------------- how it is said

    /**
     * @param  array{examined: int, affected: int, rows: list<array<string, mixed>>}  $made
     * @return array<string, mixed>
     */
    private static function finding(string $check, LegalEntity $entity, string $from, string $to, array $made): array
    {
        $clean = $made['affected'] === 0;
        $said = self::said($check);
        $amounts = array_values(array_unique(array_filter(array_column($made['rows'], 'currency'))));
        // Named one by one and all of them, and in one currency: only then is there a sum to state.
        $adds = ! $clean && $check !== self::DAYS && count($amounts) === 1 && $made['affected'] === count($made['rows'])
            && ! in_array(null, array_column($made['rows'], 'amount'), true);

        return [
            'check' => $check,
            'title' => $said['title']['en'], 'title_ar' => $said['title']['ar'],
            'method' => $said['method']['en'], 'method_ar' => $said['method']['ar'],
            'severity' => $clean ? null : self::SEVERITY[$check],
            'status' => $clean ? 'clean' : 'found',
            'examined' => $made['examined'],
            'affected' => $made['affected'],
            'amount' => $adds ? (string) array_reduce(
                $made['rows'],
                static fn (BigDecimal $sum, array $row): BigDecimal => $sum->plus(BigDecimal::of((string) $row['amount'])->abs()),
                BigDecimal::zero(),
            ) : null,
            'currency' => $adds ? $amounts[0] : null,
            'evidence' => array_map(static fn (array $row): array => [
                'kind' => 'own_entry', 'condition' => $check, ...$row,
                'note' => $said['found']['en'], 'note_ar' => $said['found']['ar'],
            ], $made['rows']),
            'evidence_capped' => $made['affected'] > count($made['rows']),
            'figures' => [],
            'finding_type' => $check,
            'scope' => ['companies' => [], 'legal_entity_id' => (int) $entity->id, 'from' => $from, 'to' => $to],
            'confidence' => $clean ? null : (in_array($check, self::CONTRADICTS, true) ? 'confirmed' : 'warning'),
            'affected_periods' => array_values(array_unique(array_map(
                static fn (string $day): string => substr($day, 0, 7), array_filter(array_column($made['rows'], 'date')),
            ))),
            'remediation' => $said['remediation']['en'], 'remediation_ar' => $said['remediation']['ar'],
            'unjudged' => [],
        ];
    }

    /** @return array<string, mixed> */
    private static function notAsked(string $check, string $why): array
    {
        return [
            'check' => $check,
            'title' => (string) __('legal_books.checks.'.$check.'.title', [], 'en'),
            'title_ar' => (string) __('legal_books.checks.'.$check.'.title', [], 'ar'),
            'reason' => (string) __('legal_books.checks.not_asked.'.$why, [], 'en'),
            'reason_ar' => (string) __('legal_books.checks.not_asked.'.$why, [], 'ar'),
            'code' => 'nothing_to_examine', 'nothing_to_check' => true, 'companies' => [], 'figures' => [],
        ];
    }

    /** @return array<string, array{en: string, ar: string}> */
    private static function said(string $check): array
    {
        $said = [];

        foreach (['title', 'method', 'found', 'remediation'] as $part) {
            foreach (['en', 'ar'] as $locale) {
                $said[$part][$locale] = (string) __('legal_books.checks.'.$check.'.'.$part, [], $locale);
            }
        }

        return $said;
    }

    /** @return array<string, mixed> */
    private static function entry(?LegalAccountingEntry $line, ?string $note): array
    {
        $amount = $line === null ? null : (BigDecimal::of((string) $line->debit)->isZero() ? $line->credit : $line->debit);

        return [
            'reference' => $line?->reference ?? $line?->description ?? $line?->account_name ?? $line?->account_code,
            'date' => $line?->entry_date->toDateString(),
            'amount' => $amount === null ? null : (string) $amount,
            'currency' => $line?->currency,
            'values' => $note === null || $note === '' ? [] : [[
                'label' => (string) __('legal_books.checks.rests_on', [], 'en'), 'label_ar' => (string) __('legal_books.checks.rests_on', [], 'ar'),
                'value' => $note, 'kind' => 'text', 'currency' => null,
            ]],
        ];
    }

    /** @return array<string, mixed> */
    private static function money(string $side, string $amount, string $currency): array
    {
        return [
            'label' => (string) __('legal_books.columns.'.$side, [], 'en'), 'label_ar' => (string) __('legal_books.columns.'.$side, [], 'ar'),
            'value' => $amount, 'kind' => 'money', 'currency' => $currency,
        ];
    }

    /** @return Builder<LegalAccountingEntry> */
    private static function lines(LegalEntity $entity, string $from, string $to): Builder
    {
        return LegalAccountingEntry::query()->accepted()->where('legal_accounting_entries.legal_entity_id', $entity->id)->whereBetween('entry_date', [$from, $to]);
    }
}
