<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Money\CurrencyPrecision;
use App\Models\BooksAuditFinding;
use App\Models\BooksAuditSweep;
use App\Models\BooksAuditUnit;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What one reader may see of what the runs over the books have kept.
 *
 * A run answers for nobody, so it stored everything it found. What is held back is decided here and
 * nowhere else: a check the reader may not open is named and not told, a finding about a second
 * company is for whoever may open both, a value behind a permission of its own says it is withheld,
 * and so does the name of a party.
 */
final class BooksReading
{
    public const OPEN = 'open';

    /** Somebody has said why it is as it should be. */
    public const EXPLAINED = 'explained';

    /** The last run that looked did not find it any more. */
    public const GONE = 'gone';

    /** @var list<string> */
    public const STATES = [self::OPEN, self::EXPLAINED, self::GONE];

    /** The page a record opens on asks for this, whatever the check asked for. */
    private const PAGE_PERMISSIONS = [
        Link::INVOICE => Permissions::FINANCE_VIEW,
        Link::PAYMENT => Permissions::FINANCE_VIEW,
        Link::ORDER => Permissions::SALES_VIEW,
        Link::PURCHASE_ORDER => Permissions::PURCHASES_VIEW,
        Link::PRODUCT => Permissions::LEGAL_VIEW,
    ];

    private const TABLES = [
        Link::INVOICE => 'invoices',
        Link::PAYMENT => 'payments',
        Link::ORDER => 'sales_orders',
        Link::PURCHASE_ORDER => 'purchase_orders',
        Link::PRODUCT => 'products',
    ];

    private const ONLY_THOSE_OPEN_TO_YOU = [
        'count' => null,
        'en' => 'Only the companies open to you were compared here.',
        'ar' => 'قورنت هنا الشركات المفتوحة لك وحدها.',
    ];

    /** @var list<string> */
    private readonly array $readable;

    /** @var array<int, int> which account each company's books are read from */
    private array $accounts = [];

    /** @var array<int, list<int>> what may be set beside each company */
    private array $joined = [];

    /** @param  list<int>  $granted  every company this reader may open */
    public function __construct(
        private readonly BooksAudit $audit,
        private readonly User $reader,
        private readonly array $granted,
    ) {
        $this->readable = $audit->readableBy($reader);
    }

    // ---------------------------------------------------------------- findings

    /** @return Builder<BooksAuditFinding> everything found in this company's books that this reader may read */
    public function findings(int $companyId): Builder
    {
        return BooksAuditFinding::query()->withoutCompanyScope()
            ->where('company_id', $companyId)
            ->whereIn('company_id', $this->granted)
            ->whereIn('check_key', $this->readable)
            ->where(fn (Builder $between): Builder => $between
                ->whereNull('other_company_id')
                ->orWhereIn('other_company_id', $this->beside($companyId)));
    }

    /**
     * The companies whose books this reader may see beside this one's: open to them, and joined to it
     * now. A link that was taken back since the run hides what the run found through it.
     *
     * @return list<int>
     */
    public function beside(int $companyId): array
    {
        return $this->joined[$companyId] ??= $this->audit->joinedTo(
            $companyId, array_values(array_diff($this->granted, [$companyId])),
        );
    }

    /**
     * How many stand where, for each check.
     *
     * @return array<string, array{open: int, explained: int, new: int}>
     */
    public function standing(int $companyId, ?BooksAuditSweep $last): array
    {
        $count = static fn (Builder $which): Collection => $which
            ->groupBy('check_key')->selectRaw('check_key, count(*) as found')->pluck('found', 'check_key');

        $open = $count($this->findings($companyId)->stillOpen());
        $explained = $count($this->findings($companyId)->explained());
        $new = $last instanceof BooksAuditSweep ? $count($this->findings($companyId)->newIn($last)) : collect();
        $standing = [];

        foreach ($this->readable as $check) {
            $standing[$check] = [
                'open' => (int) ($open[$check] ?? 0),
                'explained' => (int) ($explained[$check] ?? 0),
                'new' => (int) ($new[$check] ?? 0),
            ];
        }

        return $standing;
    }

    /**
     * One line of a list for each: what was found, where, and since when.
     *
     * @param  Collection<int, BooksAuditFinding>  $findings  of one company, with `how` loaded
     * @return list<array<string, mixed>>
     */
    public function lines(Collection $findings, ?BooksAuditSweep $last): array
    {
        $findings = $findings->values();
        $companyId = (int) $findings->first()?->company_id;
        $rows = $findings->map(static fn (BooksAuditFinding $finding): array => (array) $finding->evidence)->all();
        $links = $this->links(array_map(static fn (array $row): ?array => $row['link'] ?? null, $rows), $companyId);

        return $findings->map(fn (BooksAuditFinding $finding, int $place): array => [
            'id' => (int) $finding->id,
            'check' => (string) $finding->check_key,
            'title' => (string) $finding->how?->title,
            'title_ar' => (string) $finding->how?->title_ar,
            'severity' => (string) $finding->how?->severity,
            'confidence' => (string) $finding->how?->confidence,
            'condition' => $finding->condition,
            'note' => $rows[$place]['note'] ?? null,
            'note_ar' => $rows[$place]['note_ar'] ?? null,
            'kind' => (string) $finding->kind,
            'reference' => (string) $finding->reference,
            'date' => $finding->on_date?->toDateString(),
            'amount' => $finding->amount,
            'currency' => $finding->currency_code,
            'currency_decimals' => $this->places($finding->currency_code, $companyId),
            'affected_periods' => $finding->affected_periods ?? [],
            'state' => self::stateOf($finding),
            'new' => $last instanceof BooksAuditSweep && self::isNewIn($finding, $last),
            'first_seen_at' => $finding->first_seen_at?->toIso8601String(),
            'last_seen_at' => $finding->last_seen_at?->toIso8601String(),
            'gone_at' => $finding->gone_at?->toIso8601String(),
            'reopened_at' => $finding->reopened_at?->toIso8601String(),
            'link' => $links[$place],
        ])->all();
    }

    /**
     * One finding with everything that stands behind it.
     *
     * @param  BooksAuditFinding  $finding  one of `findings()`, with `how` and `company` loaded
     * @return array<string, mixed>
     */
    public function whole(BooksAuditFinding $finding, ?BooksAuditSweep $last): array
    {
        $evidence = $this->placed(Evidence::shownTo($this->reader, (array) $finding->evidence), (int) $finding->company_id);
        $other = $finding->other_company_id === null ? null : (int) $finding->other_company_id;

        return [
            ...$this->lines(collect([$finding]), $last)[0],

            // The seven things a finding carries, each under its own name.
            'finding_type' => (string) $finding->check_key,
            'scope' => [
                'company_id' => (int) $finding->company_id,
                'other_company_id' => $other,
                'from' => $finding->starts_on->toDateString(),
                'to' => $finding->ends_on->toDateString(),
            ],
            'evidence' => array_diff_key($evidence, array_flip([...Evidence::INTERNAL, 'link', 'other_link'])),
            'method' => (string) $finding->how?->method,
            'method_ar' => (string) $finding->how?->method_ar,
            'remediation' => (string) $finding->how?->remediation,
            'remediation_ar' => (string) $finding->how?->remediation_ar,

            'party' => $this->party($finding),
            'other_link' => $other === null ? null : $this->links([$evidence['other_link'] ?? null], $other)[0],
        ];
    }

    /**
     * Evidence of a question asked just now, as this reader may see it.
     *
     * @param  list<array<string, mixed>>  $rows  each value already held to its own permission
     * @return list<array<string, mixed>>
     */
    public function shown(array $rows, int $companyId): array
    {
        $links = $this->links(array_map(static fn (array $row): ?array => $row['link'] ?? null, $rows), $companyId);

        return array_map(
            fn (array $row, ?array $link): array => [
                ...array_diff_key($this->placed($row, $companyId), array_flip([...Evidence::INTERNAL, 'other_link'])),
                'link' => $link,
            ],
            $rows,
            $links,
        );
    }

    /**
     * The figures a check set side by side, saying to how many places they are written.
     *
     * @param  array<string, mixed>  $figures
     * @return array<string, mixed>
     */
    public function figures(array $figures, int $companyId): array
    {
        if (isset($figures[FigureTable::KEY])) {
            $figures[FigureTable::KEY]['currency_decimals'] = $this->places($figures[FigureTable::KEY]['currency'], $companyId);
        }

        return $figures;
    }

    /**
     * What a check looks for, how, and what to do about what it finds.
     *
     * @return array<string, string>
     */
    public static function about(LedgerCheck $check): array
    {
        $said = ['title' => $check->title(), 'method' => $check->method(), 'remediation' => $check->remediation()];

        return [
            'check' => $check->key(),
            'severity' => $check->severity(),
            'confidence' => $check->confidence(),
            ...array_map(static fn (array $words): string => $words['en'], $said),
            ...array_combine(array_map(static fn (string $key): string => $key.'_ar', array_keys($said)), array_column($said, 'ar')),
        ];
    }

    public static function stateOf(BooksAuditFinding $finding): string
    {
        return match (true) {
            $finding->gone_at !== null => self::GONE,
            $finding->isExplained() => self::EXPLAINED,
            default => self::OPEN,
        };
    }

    // ---------------------------------------------------------------- runs

    /**
     * The runs over one company's books, the latest first.
     *
     * @return Collection<int, BooksAuditSweep>
     */
    public function runs(int $companyId, int $limit, ?string $span = null): Collection
    {
        return $this->ofThisReader()
            ->where('company_id', $companyId)
            ->when($span !== null, static fn (Builder $kind): Builder => $kind->where('span', $span))
            ->orderByDesc('opened_at')->orderByDesc('id')
            ->limit($limit)->get();
    }

    /** @param  list<int>  $companyIds */
    public function run(int $id, array $companyIds): ?BooksAuditSweep
    {
        return $this->ofThisReader()->with('company')->whereIn('company_id', $companyIds)->find($id);
    }

    /**
     * What a run was and how far it got.
     *
     * @return array<string, mixed>
     */
    public static function describe(BooksAuditSweep $sweep): array
    {
        $sweep->loadMissing('opener');

        return [
            'id' => (int) $sweep->id,
            'company_id' => (int) $sweep->company_id,
            'span' => (string) $sweep->span,
            'state' => (string) $sweep->state,
            'from' => $sweep->covers_from->toDateString(),
            'to' => $sweep->covers_to->toDateString(),
            'starts_at' => (string) $sweep->starts_at,
            'earliest_record' => $sweep->earliest_record?->toDateString(),
            'checks_asked' => (int) $sweep->units_total,
            'checks_settled' => BooksAuditUnit::query()->withoutCompanyScope()->askedBy($sweep)->whereNotNull('settled_at')->count(),
            // Null for the daily run, which nobody asked for.
            'opened_by' => $sweep->opener?->name,
            'opened_at' => $sweep->opened_at->toIso8601String(),
            // An open run whose worker was lost still says it is open. This says when it last moved.
            'last_advanced_at' => $sweep->last_advanced_at?->toIso8601String(),
            'finished_at' => $sweep->finished_at?->toIso8601String(),
        ];
    }

    /** @return Builder<BooksAuditSweep> */
    private function ofThisReader(): Builder
    {
        return BooksAuditSweep::query()->withoutCompanyScope()->with('opener')->whereIn('company_id', $this->granted);
    }

    /**
     * What each check said over each stretch of a run, the latest stretch first.
     *
     * @param  ?LedgerCheck  $only  this check alone
     * @return list<array{from: string, to: string, checks: list<array<string, mixed>>}>
     */
    public function outcomes(BooksAuditSweep $sweep, ?LedgerCheck $only = null): array
    {
        $checks = collect($this->audit->checks())->keyBy(static fn (LedgerCheck $check): string => $check->key());

        return BooksAuditUnit::query()->withoutCompanyScope()
            ->askedBy($sweep)
            ->when($only, static fn (Builder $query, LedgerCheck $check): Builder => $query->where('check_key', $check->key()))
            ->whereIn('company_id', $this->granted)
            ->whereIn('check_key', $this->readable)
            ->orderByDesc('starts_on')->orderBy('position')
            ->get()
            ->groupBy(static fn (BooksAuditUnit $unit): string => $unit->starts_on->toDateString())
            ->map(fn (Collection $units, string $from): array => [
                'from' => $from,
                'to' => $units->first()->ends_on->toDateString(),
                'checks' => $units
                    ->map(fn (BooksAuditUnit $unit): array => $this->outcome($checks[(string) $unit->check_key], $unit, $sweep))
                    ->values()->all(),
            ])
            ->values()->all();
    }

    /**
     * What a run said of one check beside what it found: how much it looked at and what of that it
     * left unjudged, or why it could not look. A list with nothing in it needs this to be read right.
     *
     * @param  ?string  $from  with `$to`, a stretch within these days
     * @return ?array<string, mixed> null where this run did not look at them
     */
    public function saidOf(LedgerCheck $check, ?BooksAuditSweep $sweep, ?string $from = null, ?string $to = null): ?array
    {
        foreach ($sweep === null ? [] : $this->outcomes($sweep, $check) as $stretch) {
            if (($from === null || $stretch['from'] >= $from) && ($to === null || $stretch['to'] <= $to)) {
                return [
                    'from' => $stretch['from'],
                    'to' => $stretch['to'],
                    'finished_at' => $sweep->finished_at?->toIso8601String(),
                    ...Arr::only($stretch['checks'][0], ['state', 'code', 'reason', 'reason_ar', 'examined', 'unjudged']),
                ];
            }
        }

        return null;
    }

    /** @return list<array{check: string, title: string, title_ar: string}> the checks this reader's role does not open */
    public function withheld(): array
    {
        return array_values(array_map(
            static fn (LedgerCheck $check): array => ['check' => $check->key(), 'title' => $check->title()['en'], 'title_ar' => $check->title()['ar']],
            array_filter($this->audit->checks(), fn (LedgerCheck $check): bool => ! in_array($check->key(), $this->readable, true)),
        ));
    }

    /** @return array<string, mixed> */
    private function outcome(LedgerCheck $check, BooksAuditUnit $unit, BooksAuditSweep $sweep): array
    {
        $visible = array_values(array_intersect($sweep->besideCompanyIds(), $this->beside((int) $unit->company_id)));

        // The counts of a check between two companies are about every pair of them. A reader who
        // cannot open all of them gets what their own pairs come to.
        $limited = in_array($check->key(), $this->audit->betweenCompanies(), true)
            && count($visible) < count($sweep->besideCompanyIds());

        return [
            'check' => $check->key(),
            'title' => $check->title()['en'],
            'title_ar' => $check->title()['ar'],
            'severity' => $check->severity(),
            'confidence' => $check->confidence(),
            'state' => (string) $unit->state,
            'code' => $unit->code,
            'reason' => $unit->reason,
            'reason_ar' => $unit->reason_ar,
            'examined' => $unit->examined,
            'affected' => $unit->affected,
            'capped' => $unit->evidence_capped,
            'conditions' => $unit->conditions ?? [],
            'unjudged' => $unit->unjudged ?? [],
            'affected_periods' => $unit->affected_periods ?? [],
            ...($limited ? $this->betweenThoseOpen($check, $unit, $visible) : []),
        ];
    }

    /**
     * @param  list<int>  $visible  the companies kept beside this one that the reader may open
     * @return array<string, mixed>
     */
    private function betweenThoseOpen(LedgerCheck $check, BooksAuditUnit $unit, array $visible): array
    {
        $uncounted = ['examined' => null, 'affected' => 0, 'capped' => false, 'conditions' => [], 'unjudged' => [], 'affected_periods' => []];

        if ($visible === []) {
            // In the words the check itself uses where there is no second company, so that nothing
            // here tells a reader there is one.
            $alone = $check->examine(new AuditScope([(int) $unit->company_id], DateRange::of($unit->starts_on, $unit->ends_on)));

            return [
                ...$uncounted,
                'state' => $unit->state === BooksAuditUnit::NOT_ATTEMPTED ? BooksAuditUnit::NOT_ATTEMPTED : BooksAuditUnit::NOT_CHECKED,
                'code' => $alone->code,
                'reason' => $alone->said['en'] ?? null,
                'reason_ar' => $alone->said['ar'] ?? null,
            ];
        }

        if (! in_array($unit->state, [BooksAuditUnit::FOUND, BooksAuditUnit::CLEAN], true)) {
            return $uncounted;
        }

        $found = $this->findings((int) $unit->company_id)
            ->where('check_key', $check->key())
            ->whereNull('gone_at')
            ->whereBetween('ends_on', [$unit->starts_on, $unit->ends_on])
            ->count();

        return [
            ...$uncounted,
            'state' => $found > 0 ? BooksAuditUnit::FOUND : BooksAuditUnit::CLEAN,
            'affected' => $found,
            'unjudged' => [self::ONLY_THOSE_OPEN_TO_YOU],
        ];
    }

    // ---------------------------------------------------------------- amounts

    /** How many places a currency is written to in the account these books are read from. */
    private function places(?string $currency, int $companyId): ?int
    {
        if ($currency === null) {
            return null;
        }

        return CurrencyPrecision::for($currency, $this->accountOf($companyId));
    }

    private function accountOf(int $companyId): int
    {
        return $this->accounts[$companyId] ??= (int) Company::query()->whereKey($companyId)->value('odoo_connection_id');
    }

    /**
     * One row of evidence, each amount in it saying to how many places it is written.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function placed(array $row, int $companyId): array
    {
        $row['values'] = array_map(fn (array $fact): array => [
            ...$fact,
            'currency_decimals' => $this->places($fact['currency'] ?? null, $companyId),
        ], $row['values'] ?? []);

        return $row;
    }

    // ---------------------------------------------------------------- one record

    /**
     * Each link that still leads somewhere this reader may go.
     *
     * A finding outlives the record it is about, and the page of a record costs what that page costs.
     *
     * @param  list<?array{type: string, id: int}>  $links
     * @return list<?array{type: string, id: int}>
     */
    private function links(array $links, int $companyId): array
    {
        $asked = [];

        foreach ($links as $link) {
            if (is_array($link) && $this->reader->hasPermission(self::PAGE_PERMISSIONS[$link['type']])) {
                $asked[$link['type']][] = (int) $link['id'];
            }
        }

        $held = [];

        foreach ($asked as $type => $ids) {
            // The companies of one Odoo account share its products, so a product names none of them.
            $held[$type] = DB::table(self::TABLES[$type])
                ->where($type === Link::PRODUCT ? ['odoo_connection_id' => $this->accountOf($companyId)] : ['company_id' => $companyId])
                ->whereNull('removed_at')
                ->whereIn('id', $ids)
                ->pluck('id')->map(intval(...))->all();
        }

        return array_map(
            static fn (?array $link): ?array => $link !== null && in_array((int) $link['id'], $held[$link['type']] ?? [], true) ? $link : null,
            $links,
        );
    }

    /**
     * Who it is with. A name is looked up when somebody who may see it asks, and is in no finding.
     *
     * @return array{name: ?string, withheld: bool}|null null where the finding is about nobody
     */
    private function party(BooksAuditFinding $finding): ?array
    {
        if ($finding->party_odoo_id === null) {
            return null;
        }

        if (! $this->reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES)) {
            return ['name' => null, 'withheld' => true];
        }

        return [
            'name' => DB::table('partners')
                ->where('odoo_connection_id', $finding->company?->odoo_connection_id)
                ->where('odoo_id', $finding->party_odoo_id)
                ->value('name'),
            'withheld' => false,
        ];
    }

    /** The same rule as `BooksAuditFinding::scopeNewIn()`, for a row already in hand. */
    private static function isNewIn(BooksAuditFinding $finding, BooksAuditSweep $sweep): bool
    {
        return $finding->isOpen()
            && $finding->last_seen_at >= $sweep->opened_at
            && ($sweep->new_since === null || $finding->newSince() > $sweep->new_since);
    }
}
