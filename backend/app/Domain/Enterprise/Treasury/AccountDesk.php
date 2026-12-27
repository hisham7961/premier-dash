<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Fabric\Datasets\Read;
use App\Domain\Money\Money;
use App\Domain\Reporting\Statements\LiquidityJournals;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Domain\Strategy\Said;
use App\Models\Company;
use App\Models\EnterpriseAccountJournal;
use App\Models\EnterpriseMovementWord;
use App\Models\EnterpriseRestriction;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The accounts of one company for whoever keeps them: what each holds, what is restricted, which journal it is and what nobody explained yet. */
final readonly class AccountDesk
{
    /** Two sides of a transfer are looked for this many days apart. */
    private const SIDE_BY_SIDE_DAYS = 7;

    public const PER_PAGE = 25;

    public function __construct(private Holdings $holdings, private LiquidityJournals $journals, private InsideOneCompany $inside) {}

    /** @return array<string, mixed> */
    public function accounts(LegalEntity $company, User $reader): array
    {
        $id = (int) $company->id;
        $today = $this->holdings->today([$id])[$id];
        // One that is left out of the figures is an account all the same, and what is on it can be restricted and explained.
        $banks = $this->holdings->everyBank([$id]);
        $held = array_filter($this->holdings->every([$id]), static fn (Holding $one): bool => ! $one->isWithAPayer);
        $marks = EnterpriseRestriction::query()->with(['recordedBy' => static fn ($by) => $by->withTrashed(), 'endedBy' => static fn ($by) => $by->withTrashed()])->where('legal_entity_id', $id)->whereIn('connect_source_id', array_keys($banks))
            ->orderByRaw("case state when 'stands' then 0 else 1 end, id desc")->limit(200)->get()->groupBy('connect_source_id');
        $journals = $this->journalsOf($id);
        $connected = EnterpriseAccountJournal::query()->where('legal_entity_id', $id)->whereNull('valid_to')->get()->keyBy('connect_source_id');
        $inBooks = $connected->isEmpty() ? [] : $this->inTheBooks($company, $today);

        return [
            'accounts' => array_values(array_map(function (object $one) use ($held, $marks, $journals, $connected, $inBooks): array {
                $journal = $connected->get((int) $one->id);
                $name = $journal === null ? null : array_find($journals, static fn (object $each): bool => self::is($each, $journal));

                return [
                    'id' => (int) $one->id, 'name' => $one->name, 'currency' => $one->currency, 'left_out' => $one->left_out === null ? null : self::word('coverage', $one->left_out),
                    'holds' => array_values(array_map(static fn (Holding $each): array => ['currency' => $each->position->currency, 'day' => $each->position->day, 'booked' => $each->position->booked, 'restricted' => $each->position->restricted, 'free' => $each->position->free, 'missing' => $each->position->missing], array_filter($held, static fn (Holding $each): bool => $each->source === (int) $one->id))),
                    'restrictions' => array_values(($marks->get((int) $one->id) ?? collect())->map(self::restriction(...))->all()),
                    'journal' => $journal === null ? null : ['key' => self::keyOf($journal->books_account_id, $journal->books_company, $journal->journal_number), 'name' => $name?->name, 'in_the_books' => $inBooks[self::keyOf($journal->books_account_id, $journal->books_company, $journal->journal_number)] ?? null],
                ];
            }, $banks)),
            'journals' => array_map(static fn (object $one): array => ['key' => self::keyOf($one->odoo_connection_id, $one->company_id, $one->odoo_id), 'name' => $one->name], array_values(array_filter($journals, static fn (object $one): bool => (bool) $one->active))),
            'reasons' => self::words('reasons', EnterpriseRestriction::REASONS), 'kinds' => self::words('is_a', EnterpriseMovementWord::KINDS), 'today' => $today, 'may' => ['decide' => $reader->hasPermission(P::ENTERPRISE_RECONCILE)],
        ];
    }

    /**
     * Movements of an account, those nobody explained or those a person said something of, with what could be their other side.
     *
     * @return array{rows: list<array<string, mixed>>, all: int, page: int, pages: int, words_are_closed: bool}
     */
    public function movements(LegalEntity $company, User $reader, ?int $account, bool $isSaid, ?int $only, int $page): array
    {
        $id = (int) $company->id;
        // Asked for by itself every account answers. Beside the others one that is left out would ask for each movement a second time.
        $banks = array_filter($this->holdings->everyBank([$id]), static fn (object $one): bool => $account === null ? $only !== null || self::isAnotherAccount($one) : (int) $one->id === $account);

        if ($banks === []) {
            return ['rows' => [], 'all' => 0, 'page' => 1, 'pages' => 1, 'words_are_closed' => false];
        }

        $in = '{'.implode(',', array_keys($banks)).'}';
        // What was said is asked by its own short list, and what is open by the days: neither reads the whole table.
        $from = $isSaid
            ? 'from enterprise_movement_words w join fabric_movements m on m.connect_source_id = w.connect_source_id and m.key = w.movement_key and m.legal_entity_id = w.legal_entity_id where w.valid_to is null and w.legal_entity_id = ? and w.connect_source_id = any(?::bigint[]) and m.gone_at is null'
            : "from fabric_movements m left join enterprise_movement_words w on w.connect_source_id = m.connect_source_id and w.movement_key = m.key and w.legal_entity_id = m.legal_entity_id and w.valid_to is null
                where m.legal_entity_id = ? and m.connect_source_id = any(?::bigint[]) and m.gone_at is null and m.state = 'booked' and m.reverses_key is null and w.id is null and m.kind not in ('fee', 'interest', 'exchange', 'tax', 'cash')
                and not exists (select 1 from fabric_ties t where t.legal_entity_id = m.legal_entity_id and t.to_origin = 'source:' || m.connect_source_id and t.to_key = m.key and t.to_kind = 'movement' and t.state = 'tied' and t.valid_to is null)";
        $with = [$id, $in];

        if ($only !== null) {
            $from .= ' and m.id = ?';
            $with[] = $only;
        }

        $all = (int) DB::scalar('select count(*) '.$from, $with);
        $rows = DB::select('select m.id, m.connect_source_id, m.key, m.on_day::text as on_day, m.amount, m.currency, m.kind, w.is_a, w.about as said '.$from.' order by m.on_day desc, m.id desc limit ? offset ?', [...$with, self::PER_PAGE, ($page - 1) * self::PER_PAGE]);
        $words = $rows !== [] && CompanyAuthority::holdsForEntity($reader, P::ENTERPRISE_VIEW_BANK_DETAILS, $id) ? Read::wordsOfTheBank([$id], array_map(static fn (object $one): int => (int) $one->id, $rows), $reader) : null;
        $sides = $isSaid ? $this->saidSides($id, $rows) : $this->otherSides($id, $rows);

        return [
            'rows' => array_map(static fn (object $one): array => [
                'id' => (int) $one->id, 'account' => ['id' => (int) $one->connect_source_id, 'name' => $banks[(int) $one->connect_source_id]->name], 'day' => $one->on_day, 'amount' => Metric::ok(Money::fromDatabase($one->amount, trim($one->currency))),
                'kind' => self::word('movement_kinds', $one->kind), 'is_a' => $one->is_a === null ? null : self::word('is_a', $one->is_a), 'said' => $one->said, 'words' => $words === null ? null : ($words[(int) $one->id] ?? null), 'other_sides' => $sides[(int) $one->id] ?? [],
            ], $rows),
            'all' => $all, 'page' => $page, 'pages' => max(1, (int) ceil($all / self::PER_PAGE)), 'words_are_closed' => $words === null && $rows !== [],
        ];
    }

    /** @return ?object the movement of one company at one of its banks */
    public function movement(int $company, int $movement): ?object
    {
        $found = DB::table('fabric_movements')->where('legal_entity_id', $company)->where('id', $movement)->whereNull('gone_at')->first(['id', 'connect_source_id', 'key', 'amount', 'currency', 'state']);

        return $found === null || ! isset($this->holdings->everyBank([$company])[(int) $found->connect_source_id]) ? null : $found;
    }

    /**
     * The other side a movement was said to have.
     *
     * @return ?int its number, none where nothing or something else was said of it
     */
    public function otherSideOf(LegalEntity $company, int $movement): ?int
    {
        return $this->saidSides((int) $company->id, [(object) ['id' => $movement]])[$movement][0]['id'] ?? null;
    }

    /** @return list<int> the movements that could be the other side of one between two accounts of its company */
    public function couldBeTheOtherSideOf(LegalEntity $company, int $movement): array
    {
        return array_column($this->otherSides((int) $company->id, [(object) ['id' => $movement]])[$movement] ?? [], 'id');
    }

    /** Whether an account at a bank is one of this company, and nobody ended it. */
    public function holds(LegalEntity $company, int $account): bool
    {
        return isset($this->holdings->everyBank([(int) $company->id])[$account]);
    }

    /** @return ?object a journal of money in the books of a company, by the key it goes by here */
    public function journal(int $company, string $key): ?object
    {
        return array_find($this->journalsOf($company), static fn (object $one): bool => $one->active && self::keyOf($one->odoo_connection_id, $one->company_id, $one->odoo_id) === $key);
    }

    /** @return array<string, mixed> */
    public static function restriction(EnterpriseRestriction $one): array
    {
        return [
            'id' => (int) $one->id, 'lock_version' => (int) $one->lock_version, 'amount' => Metric::ok(Money::fromDatabase($one->amount, trim((string) $one->currency))), 'reason' => self::word('reasons', $one->reason), 'about' => $one->about, 'paper' => $one->paper,
            'from_day' => substr((string) $one->getRawOriginal('from_day'), 0, 10), 'until_day' => $one->getRawOriginal('until_day') === null ? null : substr((string) $one->getRawOriginal('until_day'), 0, 10), 'is_left_out' => $one->is_left_out,
            'state' => $one->state, 'by' => $one->recordedBy?->name, 'ended_by' => $one->endedBy?->name, 'ended_at' => $one->ended_at?->toIso8601String(), 'ended_why' => $one->ended_why,
        ];
    }

    /**
     * Of each movement those of the other accounts that are the same amount the other way, within a few days.
     *
     * @param  list<object>  $rows
     * @return array<int, list<array{id: int, account: string, day: string}>>
     */
    private function otherSides(int $company, array $rows): array
    {
        $banks = array_filter($this->holdings->everyBank([$company]), self::isAnotherAccount(...));

        if ($rows === [] || count($banks) < 2) {
            return [];
        }

        $found = [];

        foreach (DB::select("select one.id as of, o.id, o.connect_source_id, o.on_day::text as on_day from fabric_movements one join lateral (
            select x.id, x.connect_source_id, x.on_day from fabric_movements x where x.legal_entity_id = one.legal_entity_id and x.connect_source_id = any(?::bigint[]) and x.connect_source_id <> one.connect_source_id and x.gone_at is null and x.state = 'booked'
                and x.on_day between one.on_day - ?::int and one.on_day + ?::int and x.currency = one.currency and x.amount = -one.amount order by abs(x.on_day - one.on_day), x.id limit 3
            ) o on true where one.id = any(?::bigint[])", ['{'.implode(',', array_keys($banks)).'}', self::SIDE_BY_SIDE_DAYS, self::SIDE_BY_SIDE_DAYS, '{'.implode(',', array_map(static fn (object $one): int => (int) $one->id, $rows)).'}']) as $one) {
            $found[(int) $one->of][] = ['id' => (int) $one->id, 'account' => $banks[(int) $one->connect_source_id]->name, 'day' => $one->on_day];
        }

        return $found;
    }

    /** Whether it is an account beside the others, and not perhaps one of them told a second time. */
    private static function isAnotherAccount(object $bank): bool
    {
        return in_array($bank->left_out, [null, Holding::LATER], true);
    }

    /**
     * Of each transfer the side that was said with it.
     *
     * @param  list<object>  $rows
     * @return array<int, list<array{id: int, account: string, day: string}>>
     */
    private function saidSides(int $company, array $rows): array
    {
        $found = [];

        foreach ($rows === [] ? [] : DB::select('select m.id as of, o.id, s.name, o.on_day::text as on_day from fabric_movements m
            join enterprise_movement_words w on w.connect_source_id = m.connect_source_id and w.movement_key = m.key and w.legal_entity_id = m.legal_entity_id and w.valid_to is null and w.is_a = ?
            join fabric_movements o on o.connect_source_id = w.other_source_id and o.key = w.other_key and o.legal_entity_id = w.legal_entity_id and o.gone_at is null join connect_sources s on s.id = o.connect_source_id
            where m.legal_entity_id = ? and m.id = any(?::bigint[])', [EnterpriseMovementWord::OWN_TRANSFER, $company, '{'.implode(',', array_map(static fn (object $one): int => (int) $one->id, $rows)).'}']) as $one) {
            $found[(int) $one->of][] = ['id' => (int) $one->id, 'account' => (string) $one->name, 'day' => $one->on_day];
        }

        return $found;
    }

    /** @return list<object> the journals of banks and cash in the books of a company */
    private function journalsOf(int $company): array
    {
        $books = CompanyAuthority::companiesBehind($company);

        return $books === [] ? [] : DB::table('journals')->whereIn('company_id', $books)->whereIn('type', ['bank', 'cash', 'credit'])->orderBy('name')->orderBy('id')->get(['odoo_connection_id', 'company_id', 'odoo_id', 'name', 'active'])->all();
    }

    /** @return array<string, Metric> what the books hold at the end of the day, by journal. It is no reconciliation: only the books say that. */
    private function inTheBooks(LegalEntity $company, string $day): array
    {
        return $this->inside->run($company, function () use ($company, $day): array {
            $told = [];

            foreach (Company::query()->whereKey(CompanyAuthority::companiesBehind((int) $company->id))->get() as $books) {
                foreach ($this->journals->of($books, $day, $day)['journals'] as $one) {
                    // What was posted outside every journal of money is of no account.
                    if ($one['journal'] !== null) {
                        $told[self::keyOf($books->odoo_connection_id, $books->id, $one['journal'])] = $one['recorded_balance'];
                    }
                }
            }

            return $told;
        });
    }

    private static function is(object $journal, EnterpriseAccountJournal $said): bool
    {
        return self::keyOf($journal->odoo_connection_id, $journal->company_id, $journal->odoo_id) === self::keyOf($said->books_account_id, $said->books_company, $said->journal_number);
    }

    private static function keyOf(mixed ...$of): string
    {
        return implode('-', array_map(intval(...), $of));
    }

    /**
     * @param  list<string>  $all
     * @return list<array{key: string, title: Said}>
     */
    private static function words(string $of, array $all): array
    {
        return array_map(static fn (string $one): array => self::word($of, $one), $all);
    }

    /** @return array{key: string, title: Said} */
    private static function word(string $of, string $one): array
    {
        return ['key' => $one, 'title' => Said::of("enterprise_treasury.{$of}.{$one}")];
    }
}
