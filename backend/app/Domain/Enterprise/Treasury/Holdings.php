<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury;

use App\Domain\Access\EntityClock;
use App\Domain\Intelligence\Liquidity\AccountTold;
use App\Domain\Intelligence\Liquidity\Liquidity;
use App\Domain\Intelligence\Liquidity\Marked;
use App\Domain\Intelligence\Told\SaysWhoSpeaks;
use App\Domain\Intelligence\Told\Voice;
use App\Domain\Money\Money;
use App\Models\ConnectSource;
use App\Models\EnterpriseRestriction;
use App\Models\LegalEntity;
use Illuminate\Support\Facades\DB;

/**
 * Every account the companies have at a bank or a payer, with the last balance of each that was told.
 *
 * Where one source was approved to speak for the movements of the bank, another one that tells of the same is left out,
 * so that an account that is read and brought by file too is there once.
 */
final readonly class Holdings
{
    /** A balance that stands only beside a movement is looked for so far back. */
    private const LOOKS_BACK_DAYS = 60;

    /** Whoever holds the money for the company until it pays out. */
    private const PAYERS = ['payment_account', 'marketplace', 'store', 'carrier'];

    public function __construct(private SaysWhoSpeaks $speaks, private EntityClock $clock) {}

    /**
     * @param  non-empty-list<int>  $companies  those in scope
     * @return list<Holding> banks first, by company and name
     */
    public function of(array $companies): array
    {
        $sources = $this->sources($companies);

        if ($sources === []) {
            return [];
        }

        $ids = array_keys($sources);
        $today = $this->today($companies);
        $kinds = $this->balances($companies, $ids);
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
                $told = new AccountTold($currency, $kinds[$id][$currency] ?? [], array_map(static fn (EnterpriseRestriction $one): Marked => new Marked(Money::fromDatabase($one->amount, $currency), $one->is_left_out), $its), $waiting[$id][$currency] ?? [], $isWithAPayer);
                $found[] = new Holding((int) $source->legal_entity_id, $id, (string) $source->name, (string) $source->provider, $isWithAPayer, Liquidity::of($told), $its);
            }
        }

        usort($found, static fn (Holding $one, Holding $other): int => [$one->isWithAPayer, $one->company, $one->name, $one->position->currency] <=> [$other->isWithAPayer, $other->company, $other->name, $other->position->currency]);

        return $found;
    }

    /**
     * The accounts at banks whose movements count, by the name they go by.
     *
     * @param  non-empty-list<int>  $companies
     * @return array<int, object{id: int, legal_entity_id: int, name: string, currency: ?string, provider: string}>
     */
    public function banks(array $companies): array
    {
        return array_filter($this->sources($companies), static fn (object $one): bool => ! in_array($one->kind, self::PAYERS, true));
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @return array<int, string> the day it is for each of them
     */
    public function today(array $companies): array
    {
        return LegalEntity::query()->whereKey($companies)->get()->mapWithKeys(fn (LegalEntity $one): array => [(int) $one->id => $this->clock->today($one)->toDateString()])->all();
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @return array<int, object>
     */
    private function sources(array $companies): array
    {
        $rows = DB::table('connect_sources as s')->join('connect_accounts as a', 'a.id', '=', 's.connect_account_id')->whereIn('s.legal_entity_id', $companies)->where('s.state', ConnectSource::GIVEN)
            ->where(static fn ($any) => $any->where('s.kind', 'bank_account')
                ->orWhereExists(static fn ($told) => $told->selectRaw('1')->from('fabric_balances as b')->whereColumn('b.connect_source_id', 's.id'))
                ->orWhere(static fn ($table) => $table->where('s.kind', 'table')->whereExists(static fn ($told) => $told->selectRaw('1')->from('fabric_movements as m')->whereColumn('m.connect_source_id', 's.id'))))
            ->orderBy('s.id')->get(['s.id', 's.legal_entity_id', 's.name', 's.kind', 's.currency', 'a.provider'])->keyBy('id')->all();
        $approved = [];

        foreach ($rows === [] ? [] : $this->speaks->of($companies, 'bank_movement', 'movements') as $voice) {
            /** @var Voice $voice */
            if ($voice->isApproved && $voice->to === null) {
                $approved[$voice->company][] = $voice->source;
            }
        }

        return array_filter($rows, static function (object $one) use ($approved): bool {
            $speaking = $approved[(int) $one->legal_entity_id] ?? null;

            return $speaking === null || in_array($one->kind, self::PAYERS, true) || in_array((int) $one->id, $speaking, true);
        });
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
                select x.on_day from fabric_movements x where x.connect_source_id = s.id and x.gone_at is null and x.state = 'booked' and x.balance_after is not null and x.on_day >= ? order by x.on_day desc limit 1
            ) d join fabric_movements m on m.connect_source_id = s.id and m.on_day = d.on_day and m.gone_at is null and m.state = 'booked' and m.balance_after is not null and m.legal_entity_id = any(?::bigint[])
            SQL, [self::array($sources), now()->subDays(self::LOOKS_BACK_DAYS)->toDateString(), self::array($companies)]);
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
     * @param  non-empty-list<int>  $companies
     * @param  non-empty-list<int>  $sources
     * @return array<int, array<string, list<Money>>>
     */
    private function waiting(array $companies, array $sources): array
    {
        $found = [];

        foreach (DB::table('fabric_movements')->whereIn('legal_entity_id', $companies)->whereIn('connect_source_id', $sources)->where('state', 'pending')->whereNull('gone_at')->where('on_day', '>=', now()->subDays(self::LOOKS_BACK_DAYS)->toDateString())
            ->orderBy('id')->limit(500)->get(['connect_source_id', 'currency', 'amount']) as $one) {
            $found[(int) $one->connect_source_id][$one->currency][] = Money::fromDatabase($one->amount, $one->currency);
        }

        return $found;
    }

    /** @param  list<int>  $ids */
    private static function array(array $ids): string
    {
        return '{'.implode(',', $ids).'}';
    }
}
