<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Money\Money;
use App\Models\Company;
use App\Models\IntercompanyLink;
use App\Models\LegalEntity;
use App\Models\OdooConnection;
use App\Models\RelatedParty;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Two of the owner's entities side by side: what each one's books say of the other.
 *
 * Read, compared and never written. The two sides are never netted, a side kept in two Odoo accounts
 * is totalled account by account, and a difference is stated beside both figures it is the
 * difference of. A reader who does not hold both sides gets their own side and one sentence.
 */
final readonly class IntercompanyLedgers
{
    /** How far outside the period a row is looked for, to say that it is only dated elsewhere. */
    private const DAYS_AROUND = 92;

    /** More than this on one side is asked for in shorter periods. */
    public const MOST_ROWS = 2000;

    /** Rows sent for each kind of movement, the ones that need somebody first. */
    public const SHOWN = 200;

    /** What is an outgoing row in our books is an incoming one in theirs. */
    private const OPPOSITE = [
        RelatedDealings::SOLD => RelatedDealings::BOUGHT,
        RelatedDealings::BOUGHT => RelatedDealings::SOLD,
        RelatedDealings::RECEIVED => RelatedDealings::PAID,
        RelatedDealings::PAID => RelatedDealings::RECEIVED,
    ];

    /** The mirror steps a side's rows come from. */
    private const READ_BY = ['invoices', 'payments'];

    public function __construct(private TwoSides $sides, private ReadableBooks $books) {}

    /** @return array{0: array<string, mixed>|null, 1: list<string>} */
    public function between(LegalEntity $ours, RelatedParty $party, CarbonImmutable $from, CarbonImmutable $to, User $reader): array
    {
        $open = $this->sides->open($ours, $party->counterparty_legal_entity_id === null ? null : (int) $party->counterparty_legal_entity_id);
        $mayReadAmounts = $reader->hasPermission(Permissions::FINANCE_VIEW);

        $our = $open === null
            ? self::read((int) $ours->id, $this->books->of($ours), $from, $to, party: (int) $party->id)
            : self::read((int) $ours->id, EntityBooks::verifiedCompanies($ours), $from, $to, other: (int) $open['theirs']->id);
        $their = $open === null ? collect()
            : self::read((int) $open['theirs']->id, EntityBooks::verifiedCompanies($open['theirs']), $from, $to, other: (int) $ours->id);

        if ($our->count() > self::MOST_ROWS || $their->count() > self::MOST_ROWS) {
            return [null, ['the_period_holds_too_many_documents']];
        }

        $reasons = $open === null ? [] : [
            ...self::whatIsNotKnown('ours', $ours, $open['theirs'], $from, $to),
            ...self::whatIsNotKnown('theirs', $open['theirs'], $ours, $from, $to),
        ];
        $silent = array_column(array_filter($reasons, static fn (array $one): bool => $one['is_silent']), 'side');
        $blank = array_column(array_filter($reasons, static fn (array $one): bool => $one['is_blank']), 'side');
        $names = self::names([...$our->all(), ...$their->all()]);
        [$first, $last] = [$from->toDateString(), $to->toDateString()];
        $flows = [];

        foreach (RelatedDealings::FLOWS as $flow) {
            $one = $our->where('flow', $flow)->values()->all();
            $other = $their->where('flow', self::OPPOSITE[$flow])->values()->all();
            $rows = IntercompanyMatching::of($one, $other, $open === null ? [] : self::links($open['links'], $ours), $first, $last);

            // Where the other side cannot be read, a row that stands alone says nothing about it.
            // The reason is given once, for the whole side, and not against each row.
            foreach ($open === null ? ['ours', 'theirs'] : $silent as $unread) {
                $rows = array_map(static fn (array $row): array => $row[$unread] === null || $open === null ? [...$row, 'why' => []] : $row, $rows);
            }

            usort($rows, static fn (array $a, array $b): int => [$a['why'] === [], ($b['ours'] ?? $b['theirs'])['on'], ($b['ours'] ?? $b['theirs'])['id']]
                <=> [$b['why'] === [], ($a['ours'] ?? $a['theirs'])['on'], ($a['ours'] ?? $a['theirs'])['id']]);

            $flows[] = [
                'flow' => $flow,
                // Null where there is nothing of a side to add up, which is not the same as nothing recorded.
                'ours' => in_array('ours', $blank, true)
                    ? null : self::totals($rows, 'ours', $first, $last, $names, $open !== null && ! in_array('theirs', $silent, true), $mayReadAmounts),
                'theirs' => $open === null || in_array('theirs', $blank, true)
                    ? null : self::totals($rows, 'theirs', $first, $last, $names, ! in_array('ours', $silent, true), $mayReadAmounts),
                'differences' => $open === null ? null : self::differences($rows, $first, $last, $silent, $mayReadAmounts),
                'to_look_at' => count(array_filter($rows, static fn (array $row): bool => $row['why'] !== [])),
                // An entry that stands alone beside a side nobody can read does not agree with anything.
                'agree' => count(array_filter($rows, static fn (array $row): bool => $row['why'] === [] && $row['ours'] !== null && $row['theirs'] !== null)),
                'total' => count($rows),
                'rows' => array_map(
                    static fn (array $row): array => [...$row,
                        'ours' => self::shown($row['ours'], $names, $mayReadAmounts),
                        'theirs' => self::shown($row['theirs'], $names, $mayReadAmounts),
                    ],
                    array_slice($rows, 0, self::SHOWN),
                ),
            ];
        }

        return [[
            'other_side' => [
                'is_open' => $open !== null,
                'entity' => $open === null ? null : ['id' => (int) $open['theirs']->id, 'name' => $open['theirs']->name, 'name_ar' => $open['theirs']->name_ar],
                'link_id' => $open === null ? null : (int) $open['relationship']->id,
                'purpose' => $open === null ? null : $open['relationship']->purpose,
                'since' => $open === null ? null : $open['relationship']->approved_at?->toIso8601String(),
            ],
            'not_known' => array_map(static fn (array $one): array => [
                'side' => $one['side'], 'key' => $one['key'], 'is_silent' => $one['is_silent'],
                'text' => __('legal_cross_border.ledgers.'.$one['key'], ['date' => $one['on']], 'en'),
                'text_ar' => __('legal_cross_border.ledgers.'.$one['key'], ['date' => $one['on']], 'ar'),
            ], $reasons),
            'flows' => $flows,
        ], []];
    }

    /**
     * One row of a side's books, if it is with the other side. For somebody saying that two of them
     * are the same transaction.
     *
     * @return array<string, mixed>|null
     */
    public static function rowOf(LegalEntity $side, LegalEntity $other, string $what, int $id): ?array
    {
        $row = RelatedDealings::rows(
            (int) $side->id, EntityBooks::verifiedCompanies($side), CarbonImmutable::parse('1900-01-01'), CarbonImmutable::parse('2999-12-31'),
            otherEntity: (int) $other->id,
        )->where('what', $what)->where('id', $id)->first();

        return $row === null ? null : self::entry($row);
    }

    /** Whether two rows are the two ends of one movement: what one gave and the other received. */
    public static function face(array $ours, array $theirs): bool
    {
        return self::OPPOSITE[$ours['flow']] === $theirs['flow'];
    }

    /**
     * @param  list<int>  $companies
     * @return Collection<int, array<string, mixed>>
     */
    private static function read(int $entityId, array $companies, CarbonImmutable $from, CarbonImmutable $to, ?int $party = null, ?int $other = null): Collection
    {
        return RelatedDealings::rows(
            $entityId, $companies, $from->subDays(self::DAYS_AROUND), $to->addDays(self::DAYS_AROUND), $party, $other,
        )->orderBy('on_day')->orderBy('id')->limit(self::MOST_ROWS + 1)->get()->map(self::entry(...));
    }

    /** @return array<string, mixed> */
    private static function entry(object $row): array
    {
        return [
            'key' => $row->what.':'.$row->id,
            'what' => (string) $row->what,
            'id' => (int) $row->id,
            'name' => $row->name,
            'reference' => $row->reference,
            'on' => substr((string) $row->on_day, 0, 10),
            'flow' => (string) $row->flow,
            'reverses' => (bool) $row->reverses,
            'state' => (string) $row->state,
            'company_id' => (int) $row->company_id,
            'odoo_connection_id' => (int) $row->odoo_connection_id,
            'currency' => (string) $row->currency_code,
            'total' => $row->total === null ? null : (string) $row->total,
            'untaxed' => $row->untaxed === null ? null : (string) $row->untaxed,
        ];
    }

    /**
     * The pairs somebody made, turned to face the side that is being read.
     *
     * @param  Collection<int, IntercompanyLink>  $links
     * @return list<array{0: string, 1: string, 2: int}>
     */
    private static function links(Collection $links, LegalEntity $ours): array
    {
        return $links->map(static function (IntercompanyLink $link) use ($ours): array {
            $keys = $link->invoice_id !== null
                ? ['document:'.$link->invoice_id, 'document:'.$link->counterparty_invoice_id]
                : ['payment:'.$link->payment_id, 'payment:'.$link->counterparty_payment_id];

            return [...((int) $link->legal_entity_id === (int) $ours->id ? $keys : array_reverse($keys)), (int) $link->id];
        })->values()->all();
    }

    /**
     * What one side recorded in the period, by Odoo account and currency, and how much of it has
     * nothing on the other side.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  array{companies: array<int, string>, connections: array<int, string>}  $names
     * @return list<array<string, mixed>>
     */
    private static function totals(array $rows, string $side, string $from, string $to, array $names, bool $isCompared, bool $mayReadAmounts): array
    {
        $other = $side === 'ours' ? 'theirs' : 'ours';
        $totals = [];

        foreach ($rows as $row) {
            if (! IntercompanyMatching::counts($row[$side], $from, $to)) {
                continue;
            }

            $entry = $row[$side];
            $key = $entry['odoo_connection_id'].':'.$entry['currency'];
            $signed = self::signed($entry);
            $isAlone = ! IntercompanyMatching::counts($row[$other], $from, $to);
            $totals[$key] ??= ['entry' => $entry, 'count' => 0, 'recorded' => BigDecimal::zero(), 'alone' => 0, 'unmatched' => BigDecimal::zero()];
            $totals[$key]['count']++;
            $totals[$key]['recorded'] = $totals[$key]['recorded']->plus($signed);

            if ($isAlone) {
                $totals[$key]['alone']++;
                $totals[$key]['unmatched'] = $totals[$key]['unmatched']->plus($signed);
            }
        }

        ksort($totals, SORT_NATURAL);

        return array_values(array_map(static function (array $one) use ($names, $isCompared, $mayReadAmounts): array {
            $money = static fn (BigDecimal $amount): ?array => $mayReadAmounts
                ? Money::of($amount, $one['entry']['currency'])->jsonSerialize() : null;

            return [
                'odoo_connection' => [
                    'id' => $one['entry']['odoo_connection_id'],
                    'name' => $names['connections'][$one['entry']['odoo_connection_id']] ?? null,
                ],
                'currency' => $one['entry']['currency'],
                'count' => $one['count'],
                'recorded' => $money($one['recorded']),
                'unmatched_count' => $isCompared ? $one['alone'] : null,
                'unmatched' => $isCompared ? $money($one['unmatched']) : null,
            ];
        }, $totals));
    }

    /**
     * What our side recorded less what theirs did, in each currency.
     *
     * Not a figure where a side does not name the other in its books, because then nothing recorded
     * and nothing found look the same; nor where a side is kept in two Odoo accounts, because one
     * figure for it would add across them.
     *
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $silent  the sides whose books cannot be read for the other
     * @return list<array{currency: string, difference: Metric}>
     */
    private static function differences(array $rows, string $from, string $to, array $silent, bool $mayReadAmounts): array
    {
        $sums = [];
        $accounts = [];

        foreach ($rows as $row) {
            foreach (['ours' => 1, 'theirs' => -1] as $side => $sign) {
                if (! IntercompanyMatching::counts($row[$side], $from, $to)) {
                    continue;
                }

                $currency = $row[$side]['currency'];
                $sums[$currency] = ($sums[$currency] ?? BigDecimal::zero())->plus(self::signed($row[$side])->multipliedBy($sign));
                $accounts[$currency][$side][$row[$side]['odoo_connection_id']] = true;
            }
        }

        ksort($sums);

        return array_map(static fn (string $currency): array => [
            'currency' => $currency,
            'difference' => match (true) {
                ! $mayReadAmounts => Metric::unavailable(Unavailable::NOT_PERMITTED),
                $silent !== [] => Metric::unavailable(Unavailable::NOTHING_TO_COMPARE),
                max(array_map(count(...), $accounts[$currency])) > 1 => Metric::unavailable(
                    Unavailable::NOTHING_TO_COMPARE,
                    __('legal_cross_border.ledgers.kept_in_two_accounts', locale: 'en'),
                    [],
                    __('legal_cross_border.ledgers.kept_in_two_accounts', locale: 'ar'),
                ),
                default => Metric::ok(Money::of($sums[$currency], $currency)),
            },
        ], array_keys($sums));
    }

    /** @param  array<string, mixed>  $entry */
    private static function signed(array $entry): BigDecimal
    {
        $amount = BigDecimal::of($entry['total'] ?? '0');

        return $entry['reverses'] ? $amount->negated() : $amount;
    }

    /**
     * What has to be known before one side's silence means anything.
     *
     * `is_silent` where a row that stands alone on the other side proves nothing, and `is_blank`
     * where there is nothing of this side to add up either.
     *
     * @return list<array{side: string, key: string, on: string|null, is_silent: bool, is_blank: bool}>
     */
    private static function whatIsNotKnown(string $side, LegalEntity $whose, LegalEntity $other, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $companies = EntityBooks::verifiedCompanies($whose);

        if ($companies === []) {
            return [['side' => $side, 'key' => $side.(OwnBooks::areKept($whose) ? '_is_not_on_odoo' : '_has_no_books'), 'on' => null, 'is_silent' => true, 'is_blank' => true]];
        }

        $isNamed = DB::table('related_parties')
            ->where('legal_entity_id', $whose->id)->where('counterparty_legal_entity_id', $other->id)
            ->whereNotNull('partner_id')->whereNull('superseded_by_id')->where('provenance', '<>', 'ai_proposed')
            ->whereDate('effective_from', '<=', $to->toDateString())
            ->where(static fn ($q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $from->toDateString()))
            ->exists();

        if (! $isNamed) {
            return [['side' => $side, 'key' => $side.'_names_nobody', 'on' => null, 'is_silent' => true, 'is_blank' => true]];
        }

        $accounts = Company::query()->whereKey($companies)->distinct()->pluck('odoo_connection_id')->all();
        $read = SyncCheckpoint::query()->whereIn('step_key', self::READ_BY)->whereIn('odoo_connection_id', $accounts)
            ->where(static fn ($q) => $q->whereNull('company_id')->orWhereIn('company_id', $companies))
            ->whereNotNull('last_success_at')
            ->groupBy('odoo_connection_id', 'step_key')
            ->selectRaw('min(last_success_at) as at')
            ->toBase()->pluck('at');

        if ($read->isEmpty()) {
            // Nothing says when these books were read. What is held of them is proof that they were.
            return [];
        }

        $not = [];

        if ($read->count() < count($accounts) * count(self::READ_BY)) {
            // One account's reading says nothing about another's, nor its documents' about its payments'.
            $not[] = ['side' => $side, 'key' => $side.'_is_read_in_part', 'on' => null, 'is_silent' => true, 'is_blank' => false];
        }

        // Both by the clock of whoever keeps these books: the day they were read and the day it is.
        $clock = new EntityClock;
        $readOn = BusinessTime::dayOf(CarbonImmutable::parse((string) $read->min(), 'UTC'), $clock->zoneOf($whose)['zone']);

        if ($readOn < min($to->toDateString(), $clock->today($whose)->toDateString())) {
            $not[] = ['side' => $side, 'key' => $side.'_was_read_before_the_end', 'on' => $readOn, 'is_silent' => false, 'is_blank' => false];
        }

        return $not;
    }

    /**
     * @param  array<string, mixed>|null  $entry
     * @param  array{companies: array<int, string>, connections: array<int, string>}  $names
     * @return array<string, mixed>|null
     */
    private static function shown(?array $entry, array $names, bool $mayReadAmounts): ?array
    {
        return $entry === null ? null : [
            'what' => $entry['what'],
            'id' => $entry['id'],
            'name' => $entry['name'],
            'reference' => $entry['reference'],
            'on' => $entry['on'],
            'reverses' => $entry['reverses'],
            'state' => $entry['state'],
            'company' => ['id' => $entry['company_id'], 'name' => $names['companies'][$entry['company_id']] ?? null],
            'amount' => $mayReadAmounts && $entry['total'] !== null
                ? Money::fromDatabase($entry['total'], $entry['currency'])->jsonSerialize() : null,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @return array{companies: array<int, string>, connections: array<int, string>}
     */
    private static function names(array $entries): array
    {
        return [
            'companies' => Company::query()->whereKey(array_unique(array_column($entries, 'company_id')))->get()
                ->mapWithKeys(static fn (Company $company): array => [(int) $company->id => $company->displayName()])->all(),
            'connections' => OdooConnection::query()->whereKey(array_unique(array_column($entries, 'odoo_connection_id')))->pluck('name', 'id')->all(),
        ];
    }
}
