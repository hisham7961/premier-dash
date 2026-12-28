<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury;

use App\Domain\Access\EntityClock;
use App\Domain\Enterprise\Center\NamedCompanies;
use App\Domain\Intelligence\Liquidity\AccountTold;
use App\Domain\Intelligence\Liquidity\Liquidity;
use App\Domain\Intelligence\Liquidity\Marked;
use App\Domain\Intelligence\Liquidity\Waiting;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Domain\Intelligence\Told\SaysWhoSpeaks;
use App\Domain\Intelligence\Told\Voice;
use App\Domain\Money\Money;
use App\Domain\Support\ReadOnce;
use App\Models\ConnectSource;
use App\Models\EnterpriseRestriction;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Every account the companies have at a bank or a payer, with the last balance of each that was told.
 *
 * An account is counted once. What a figure believes of the movements holds here too: where somebody decided who speaks,
 * whoever was there and not chosen is left out, and a table beside an account at a bank may be the same statement a second
 * time and is left out until somebody decides. Whoever is left out is still an account of the company and is named with its
 * reason. An account that came after a decision is no second voice but another account, so what it holds counts.
 */
final readonly class Holdings
{
    /** A movement that is pending for longer than this is not waited for any more. */
    private const WAITS_DAYS = 60;

    /** Whoever holds the money for the company until it pays out. */
    private const PAYERS = ['payment_account', 'marketplace', 'store', 'carrier'];

    /** Those whose balance is money at a bank. What a platform of ads or an app has of the company is not. */
    private const BANKS = ['bank_account', 'table'];

    public function __construct(private SaysWhoSpeaks $speaks, private SaysHowFarItIsRead $read, private EntityClock $clock) {}

    /**
     * Those that are counted.
     *
     * @param  non-empty-list<int>  $companies  those in scope
     * @return list<Holding> banks first, by company and name
     */
    public function of(array $companies): array
    {
        return array_values(array_filter($this->every($companies), static fn (Holding $one): bool => $one->isCounted()));
    }

    /**
     * @param  non-empty-list<int>  $companies  those in scope
     * @return list<Holding> also those that are left out, banks first, by company and name
     */
    public function every(array $companies): array
    {
        $sources = self::held($this->sources($companies));

        if ($sources === []) {
            return [];
        }

        $ids = array_keys($sources);
        $today = $this->today($companies);
        $kinds = $this->balances($companies, $ids);
        $before = $this->calledAvailableBefore($companies, $kinds);
        $waiting = $this->waiting($companies, $ids);
        $marks = [];

        foreach (EnterpriseRestriction::query()->whereIn('legal_entity_id', $companies)->where('state', EnterpriseRestriction::STANDS)->orderBy('id')->get() as $one) {
            $day = $today[(int) $one->legal_entity_id];

            if ($one->from_day->toDateString() <= $day && ($one->until_day === null || $one->until_day->toDateString() >= $day)) {
                $marks[(int) $one->connect_source_id][$one->currency][] = $one;
            }
        }

        $found = [];

        foreach ($sources as $id => $source) {
            $isWithAPayer = in_array($source->kind, self::PAYERS, true);
            // An account of which nothing was ever told stands there without an amount, in the currency it is kept in.
            $currencies = array_unique([...array_keys($kinds[$id] ?? []), ...array_keys($waiting[$id] ?? []), ...array_keys($marks[$id] ?? [])]) ?: ($isWithAPayer ? [] : [trim((string) $source->currency) ?: 'KWD']);

            foreach ($currencies as $currency) {
                $its = $marks[$id][$currency] ?? [];
                $company = (int) $source->legal_entity_id;
                $told = new AccountTold($currency, $kinds[$id][$currency] ?? [], array_map(static fn (EnterpriseRestriction $one): Marked => new Marked(Money::fromDatabase($one->amount, $currency), $one->is_left_out), $its), $waiting[$id][$currency] ?? [], $isWithAPayer, $before[$id][$currency] ?? null);
                $found[] = new Holding($company, $id, (string) $source->name, (string) $source->provider, $isWithAPayer, Liquidity::asOf(Liquidity::of($told), $today[$company]), $its, $source->left_out);
            }
        }

        usort($found, static fn (Holding $one, Holding $other): int => [$one->isWithAPayer, $one->company, $one->name, $one->position->currency] <=> [$other->isWithAPayer, $other->company, $other->name, $other->position->currency]);

        return $found;
    }

    /**
     * The accounts at banks whose movements count, by the name they go by, each with the days it is believed for. What
     * went in and out of one that ended here stays, while nobody knows any more what is on it.
     *
     * @param  non-empty-list<int>  $companies
     * @return array<int, object{id: int, legal_entity_id: int, name: string, currency: ?string, provider: string, days: ?list<array{0: ?string, 1: ?string}>}>
     */
    public function banks(array $companies): array
    {
        return array_filter(self::atBanks($this->sources($companies)), static fn (object $one): bool => $one->days !== []);
    }

    /**
     * Those of them the companies have now: only of these is anything asked, as nobody can explain what is on another.
     *
     * @param  non-empty-list<int>  $companies
     * @return array<int, object{id: int, legal_entity_id: int, name: string, currency: ?string, provider: string, days: ?list<array{0: ?string, 1: ?string}>}>
     */
    public function banksNow(array $companies): array
    {
        return self::held($this->banks($companies));
    }

    /**
     * Every account at a bank the companies have now, those that are left out too: a person can restrict and explain what is on each.
     *
     * @param  non-empty-list<int>  $companies
     * @return array<int, object{id: int, legal_entity_id: int, name: string, currency: ?string, provider: string, left_out: ?string, days: ?list<array{0: ?string, 1: ?string}>}>
     */
    public function everyBank(array $companies): array
    {
        return self::atBanks(self::held($this->sources($companies)));
    }

    /**
     * @param  array<int, object>  $sources
     * @return array<int, object>
     */
    private static function atBanks(array $sources): array
    {
        return array_filter($sources, static fn (object $one): bool => ! in_array($one->kind, self::PAYERS, true));
    }

    /**
     * Those that did not end here.
     *
     * @param  array<int, object>  $sources
     * @return array<int, object>
     */
    private static function held(array $sources): array
    {
        return array_filter($sources, static fn (object $one): bool => $one->state === ConnectSource::GIVEN);
    }

    /**
     * What holds a list of movements `m` to the days each of these accounts is believed for, as the figures are.
     *
     * @param  array<int, object>  $banks  as `banks` gives them
     * @return array{0: string, 1: list<string>} what to add to a condition, and what it asks with
     */
    public static function onTheirDays(array $banks): array
    {
        $bound = array_filter($banks, static fn (object $one): bool => ($one->days ?? null) !== null);

        return $bound === [] ? ['', []] : [
            " and (m.connect_source_id <> all(?::bigint[]) or exists (select 1 from jsonb_to_recordset(?::jsonb) as v(s bigint, f date, t date) where v.s = m.connect_source_id and m.on_day between coalesce(v.f, '-infinity') and coalesce(v.t, 'infinity')))",
            [self::array(array_keys($bound)), json_encode(array_merge(...array_map(static fn (object $one): array => array_map(static fn (array $days): array => ['s' => (int) $one->id, 'f' => $days[0], 't' => $days[1]], $one->days), array_values($bound))), JSON_THROW_ON_ERROR)],
        ];
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @return array<int, string> the day it is for each of them
     */
    public function today(array $companies): array
    {
        return NamedCompanies::of($companies)->mapWithKeys(fn (LegalEntity $one): array => [(int) $one->id => $this->clock->today($one)->toDateString()])->all();
    }

    /**
     * Each with why it is left out, and with the days its movements count for: none at all, or null for ever.
     *
     * @param  non-empty-list<int>  $companies
     * @return array<int, object>
     */
    private function sources(array $companies): array
    {
        // One page adds up cash, the days ahead and what is left, and each of them begins with the same accounts.
        return ReadOnce::of('accounts that hold money of '.implode(',', $companies), fn (): array => $this->lookedUp($companies));
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @return array<int, object>
     */
    private function lookedUp(array $companies): array
    {
        $tells = static fn (string $what) => static fn ($told) => $told->selectRaw('1')->from('fabric_'.$what.' as t')->whereColumn('t.connect_source_id', 's.id');
        $rows = DB::table('connect_sources as s')->join('connect_accounts as a', 'a.id', '=', 's.connect_account_id')->whereIn('s.legal_entity_id', $companies)->whereIn('s.state', [ConnectSource::GIVEN, ConnectSource::ENDED])->whereNotNull('s.given_at')
            ->where(static fn ($any) => $any->where('s.kind', 'bank_account')
                ->orWhere(static fn ($one) => $one->whereIn('s.kind', [...self::BANKS, ...self::PAYERS])->whereExists($tells('balances')))
                ->orWhere(static fn ($one) => $one->whereIn('s.kind', self::BANKS)->whereExists($tells('movements'))))
            ->orderBy('s.id')->select(['s.id', 's.legal_entity_id', 's.name', 's.kind', 's.key', 's.state', 's.currency', 'a.provider'])
            ->selectRaw('exists (select 1 from fabric_balances t where t.connect_source_id = s.id) or exists (select 1 from fabric_movements t where t.connect_source_id = s.id) as tells')->get()->keyBy('id')->all();
        $today = $rows === [] ? [] : $this->today($companies);
        $voices = $read = [];

        foreach ($rows === [] ? [] : $this->speaks->of($companies, 'bank_movement', 'movements') as $one) {
            $voices[$one->company][] = $one;
        }

        foreach ($voices === [] ? [] : $this->read->of($companies, 'movements') as $one) {
            $read[$one->source] = ! $one->isNothingYet();
        }

        $now = self::held($rows);

        foreach ($rows as $id => $one) {
            $company = (int) $one->legal_entity_id;
            [$one->left_out, $one->days] = [null, null];

            if (in_array($one->kind, self::PAYERS, true)) {
                continue;
            }

            $its = $voices[$company] ?? [];
            $one->left_out = self::whyLeftOut($one, $now, array_values(array_filter($its, static fn (Voice $each): bool => $each->isApproved && $each->isWithin($today[$company], $today[$company]))), isset($read[$id]));
            $days = self::joined(array_map(static fn (Voice $each): array => [$each->from, $each->to], array_values(array_filter($its, static fn (Voice $each): bool => $each->source === (int) $id))));
            // Of one that was never read whole no figure says anything. What it told stands in the list, and the coverage says why.
            $one->days = $days === [] && ! ($read[$id] ?? false) && in_array($one->left_out, [null, Holding::LATER], true) ? null : $days;
        }

        return $rows;
    }

    /**
     * @param  array<int, object>  $rows  every account in question
     * @param  list<Voice>  $decided  whom somebody approved for today
     */
    private static function whyLeftOut(object $one, array $rows, array $decided, bool $tellsOfMovements): ?string
    {
        $speaking = array_map(static fn (Voice $each): int => $each->source, $decided);
        $isAt = static fn (string $kind, array $among): bool => array_any($among, static fn (object $each): bool => $each->kind === $kind);

        if ($decided === []) {
            $isBesideABank = $one->kind === 'table' && array_any($rows, static fn (object $each): bool => $each->kind === 'bank_account' && $each->legal_entity_id === $one->legal_entity_id && $each->tells);

            return $isBesideABank ? Holding::BY_FILE : null;
        }

        $chosen = array_intersect_key($rows, array_flip($speaking));

        return match (true) {
            in_array((int) $one->id, $speaking, true) => null,
            $one->kind === 'table' => Holding::BY_FILE,
            array_any($chosen, static fn (object $each): bool => $each->provider === $one->provider && $each->key === $one->key) => Holding::DECIDED,
            in_array((int) $one->id, array_merge(...array_map(static fn (Voice $each): array => $each->later, $decided)), true) => Holding::LATER,
            // Who speaks for the movements says nothing of an account that tells none, unless a table may speak for it.
            ! $tellsOfMovements && ! $isAt('table', $chosen) => null,
            default => Holding::DECIDED,
        };
    }

    /**
     * Spans of days that follow each other as one.
     *
     * @param  list<array{0: ?string, 1: ?string}>  $spans
     * @return ?list<array{0: ?string, 1: ?string}> null where they are every day there is
     */
    private static function joined(array $spans): ?array
    {
        usort($spans, static fn (array $one, array $other): int => ($one[0] ?? '') <=> ($other[0] ?? ''));
        $found = [];

        foreach ($spans as [$from, $to]) {
            $last = array_key_last($found);

            if ($last !== null && ($found[$last][1] === null || ($from ?? '') <= CarbonImmutable::parse($found[$last][1])->addDay()->toDateString())) {
                $found[$last][1] = $found[$last][1] === null || $to === null ? null : max($found[$last][1], $to);
            } else {
                $found[] = [$from, $to];
            }
        }

        return $found === [[null, null]] ? null : $found;
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @param  non-empty-list<int>  $sources
     * @return array<int, array<string, array<string, array{amount: Money, day: string}>>> by source, currency and kind
     */
    private function balances(array $companies, array $sources): array
    {
        $told = [];
        $rows = DB::select(<<<'SQL'
            select distinct on (b.connect_source_id, b.currency, b.kind) b.connect_source_id, b.currency, b.kind, b.amount, b.on_day
            from fabric_balances b where b.legal_entity_id = any(?::bigint[]) and b.connect_source_id = any(?::bigint[]) and b.gone_at is null
            order by b.connect_source_id, b.currency, b.kind, b.on_day desc, b.at desc, b.id desc
            SQL, [self::array($companies), self::array($sources)]);

        foreach ($rows as $one) {
            $told[(int) $one->connect_source_id][$one->currency][$one->kind] = ['amount' => Money::fromDatabase($one->amount, $one->currency), 'day' => $one->on_day];
        }

        foreach ($this->besideMovements($companies, $sources) as $source => $by) {
            foreach ($by as $currency => $booked) {
                $known = $told[$source][$currency]['booked']['day'] ?? null;

                if ($known === null || $known < $booked['day']) {
                    $told[$source][$currency]['booked'] = $booked;
                }
            }
        }

        return $told;
    }

    /**
     * What stands beside the last movement of a day, for a statement that tells no balance by itself. Of several on one
     * day the last is the one no other goes on from. Where that is not one alone, nothing is said.
     *
     * @param  non-empty-list<int>  $companies
     * @param  non-empty-list<int>  $sources
     * @return array<int, array<string, array{amount: Money, day: string}>>
     */
    private function besideMovements(array $companies, array $sources): array
    {
        $rows = DB::select(<<<'SQL'
            select m.connect_source_id, m.currency, m.on_day, m.balance_after, m.balance_after - m.amount as before
            from unnest(?::bigint[]) s (id) cross join lateral (
                select x.on_day from fabric_movements x where x.connect_source_id = s.id and x.gone_at is null and x.state = 'booked' and x.balance_after is not null order by x.on_day desc limit 1
            ) d join fabric_movements m on m.connect_source_id = s.id and m.on_day = d.on_day and m.gone_at is null and m.state = 'booked' and m.balance_after is not null and m.legal_entity_id = any(?::bigint[])
            SQL, [self::array($sources), self::array($companies)]);
        $last = [];

        foreach ($rows as $one) {
            $isGoneOnFrom = array_any($rows, static fn (object $other): bool => $other !== $one && $other->connect_source_id === $one->connect_source_id && $other->currency === $one->currency && $other->before === $one->balance_after);

            if (! $isGoneOnFrom) {
                $last[(int) $one->connect_source_id][$one->currency][] = ['amount' => Money::fromDatabase($one->balance_after, $one->currency), 'day' => $one->on_day];
            }
        }

        return array_map(static fn (array $by): array => array_map(static fn (array $some): array => $some[0], array_filter($by, static fn (array $some): bool => count($some) === 1)), $last);
    }

    /**
     * What the bank called available on the day of its last booked balance, where it told a newer available since. It shows
     * whether the bank leaves its holds and the line of credit out of that word.
     *
     * @param  non-empty-list<int>  $companies
     * @param  array<int, array<string, array<string, array{amount: Money, day: string}>>>  $kinds
     * @return array<int, array<string, Money>>
     */
    private function calledAvailableBefore(array $companies, array $kinds): array
    {
        $asked = $found = [];

        foreach ($kinds as $source => $by) {
            foreach ($by as $currency => $told) {
                if (isset($told['booked'], $told['available']) && $told['available']['day'] > $told['booked']['day']) {
                    $asked[] = ['s' => $source, 'c' => $currency, 'd' => $told['booked']['day']];
                }
            }
        }

        foreach ($asked === [] ? [] : DB::select(<<<'SQL'
            select distinct on (b.connect_source_id, b.currency) b.connect_source_id, b.currency, b.amount from jsonb_to_recordset(?::jsonb) as v(s bigint, c text, d date)
            join fabric_balances b on b.connect_source_id = v.s and b.currency = v.c and b.on_day = v.d and b.kind = 'available' and b.gone_at is null where b.legal_entity_id = any(?::bigint[]) order by b.connect_source_id, b.currency, b.at desc, b.id desc
            SQL, [json_encode($asked, JSON_THROW_ON_ERROR), self::array($companies)]) as $one) {
            $found[(int) $one->connect_source_id][$one->currency] = Money::fromDatabase($one->amount, $one->currency);
        }

        return $found;
    }

    /**
     * What the banks tell as pending, added up for each day and direction.
     *
     * @param  non-empty-list<int>  $companies
     * @param  non-empty-list<int>  $sources
     * @return array<int, array<string, list<Waiting>>>
     */
    private function waiting(array $companies, array $sources): array
    {
        $found = [];

        foreach (DB::table('fabric_movements')->whereIn('legal_entity_id', $companies)->whereIn('connect_source_id', $sources)->where('state', 'pending')->whereNull('gone_at')->where('on_day', '>=', now()->subDays(self::WAITS_DAYS)->toDateString())
            ->groupBy('connect_source_id', 'currency', 'on_day', DB::raw('amount < 0'))->orderBy('on_day')->selectRaw('connect_source_id, currency, on_day::text as on_day, sum(amount) as amount')->get() as $one) {
            $found[(int) $one->connect_source_id][$one->currency][] = new Waiting(Money::fromDatabase($one->amount, $one->currency), (string) $one->on_day);
        }

        return $found;
    }

    /** @param  list<int>  $ids */
    private static function array(array $ids): string
    {
        return '{'.implode(',', $ids).'}';
    }
}
