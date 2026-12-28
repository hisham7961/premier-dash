<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Fabric\Contracts\Span;
use App\Models\ConnectSource;
use Illuminate\Support\Facades\DB;

/**
 * Writes what follows from what in one company: which payment pays an order, which payout a payment, which movement of
 * the bank a payout.
 *
 * It looks at the facts of some days and whatever hangs on them, as often as anybody likes: the same facts lead to the
 * same ties, whichever days they are. What a person said of a pair is stronger than every rule, and nothing here reaches another company, whatever is
 * equal there.
 */
final readonly class Tying
{
    /** Which side of a tie each kind of fact stands on that decides about it: `[its side, kinds of the other]`. */
    private const DECIDES = [
        'charge' => ['to', 'charge', ['order', 'invoice']], 'parcel' => ['to', 'parcel', ['order']], 'return' => ['to', 'return', ['order']], 'refund' => ['to', 'refund', ['order', 'charge']], 'dispute' => ['to', 'dispute', ['order', 'charge']],
        'order' => ['from', 'order', ['invoice']], 'books' => ['from', 'invoice', ['charge']], 'payout' => ['to', 'payout', ['charge', 'refund', 'dispute', 'order', 'parcel']], 'at_the_bank' => ['from', 'payout', ['movement']], 'freight' => ['to', 'freight', ['supply']],
    ];

    private const SAID = 'how, rule, amount, currency, to_amount, to_currency, rate, rate_on, state, from_day, to_day, evidence, against';

    private const AMOUNTS = 'amount, currency, to_amount, to_currency, rate, rate_on, from_day, to_day';

    /** One that stands on the same thing as another, where that comes only once: a payout is for many, a payment is not. */
    private const BESIDE = "d.legal_entity_id = t.legal_entity_id and d.valid_to is null and d.state = 'tied' and d.to_kind = t.to_kind and d.to_kind <> 'payout' and d.to_origin = t.to_origin and d.to_key = t.to_key
            and d.from_kind = t.from_kind and (d.from_origin, d.from_key) <> (t.from_origin, t.from_key)";

    private const MANY = 20_000;

    public function __construct(private WhatFollows $what) {}

    /** Inside the company, as every work of nobody is. */
    public function work(int $company, Span $days): Tied
    {
        return DB::transaction(function () use ($company, $days): Tied {
            OneAtATime::in($company);
            $sources = ConnectSource::query()->where('legal_entity_id', $company)->orderBy('id')->pluck('id')->map(intval(...))->all();

            if ($sources === []) {
                return new Tied;
            }

            $this->what->find($company, CompanyAuthority::companiesBehind($company), $sources, $days);

            return $this->write($company, $days);
        });
    }

    private function write(int $company, Span $days): Tied
    {
        $pair = 'f.from_kind = t.from_kind and f.from_origin = t.from_origin and f.from_key = t.from_key and f.to_kind = t.to_kind and f.to_origin = t.to_origin and f.to_key = t.to_key';
        $decided = "from ties_found f where t.legal_entity_id = ? and t.valid_to is null and t.decided_by is not null and t.state in ('tied', 'proposed') and {$pair}";
        $amounts = '(t.'.str_replace(', ', ', t.', self::AMOUNTS).') is distinct from (f.'.str_replace(', ', ', f.', self::AMOUNTS).')';
        // Every step below asks what was found, and the first of them already has to know how much that is.
        DB::statement('analyze ties_found');
        // The decision is about the pair. How much it is of the two follows from the facts as they are now.
        $moved = DB::affectingStatement('update fabric_ties t set ('.self::AMOUNTS.') = (f.'.str_replace(', ', ', f.', self::AMOUNTS).") {$decided} and {$amounts} and not exists (select 1 from fabric_ties d where ".self::BESIDE.')', [$company]);
        $found = array_map(intval(...), array_column(DB::select('select t.id from fabric_ties t join ties_found f on '.str_replace('from ties_found f where ', '', $decided), [$company]), 'id'));
        // What shares with one that was decided has the part that was worked out for all of them, and is asked again below. It begins at the
        // decisions: they are few, and what was found may be a month of a hundred thousand orders.
        DB::statement('update ties_found f set ('.self::AMOUNTS.', against) = (t.'.str_replace(', ', ', t.', self::AMOUNTS).', t.against) from fabric_ties d, fabric_ties t
            where d.legal_entity_id = ? and d.decided_by is not null and '.self::BESIDE." and t.valid_to is null and t.decided_by is null and f.state = 'tied' and {$pair}", [$company]);
        // What people decided stands. So does a pair that a rule found otherwise and somebody turned down.
        DB::statement("delete from ties_found f using fabric_ties t where t.legal_entity_id = ? and t.valid_to is null and t.decided_by is not null and {$pair}", [$company]);
        $ended = 0;

        foreach (self::DECIDES as $unit => [$side, $kind, $others]) {
            $other = $side === 'to' ? 'from' : 'to';
            $origin = $unit === 'books' ? "t.{$side}_source_id is null and t.{$other}_source_id is null" : ($unit === 'charge' ? 't.to_source_id is not null' : 'true');
            $ended += DB::affectingStatement("update fabric_ties t set valid_to = greatest(clock_timestamp(), t.valid_from), state = 'undone' from ties_units u
                where u.unit = '{$unit}' and t.legal_entity_id = ? and t.valid_to is null and t.decided_by is null and t.{$side}_origin = u.origin and t.{$side}_key = u.key and t.{$side}_kind = '{$kind}' and t.{$other}_kind in ('".implode("', '", $others)."') and {$origin}
                    and not exists (select 1 from ties_found f where {$pair})", [$company]);
        }

        $changed = DB::affectingStatement('update fabric_ties t set ('.self::SAID.') = (f.'.str_replace(', ', ', f.', self::SAID).") from ties_found f
            where t.legal_entity_id = ? and t.valid_to is null and t.decided_by is null and {$pair} and (t.".str_replace(', ', ', t.', self::SAID).') is distinct from (f.'.str_replace(', ', ', f.', self::SAID).')', [$company]);
        $made = DB::affectingStatement('insert into fabric_ties (legal_entity_id, from_kind, from_source_id, from_origin, from_key, to_kind, to_source_id, to_origin, to_key, '.self::SAID.')
            select ?, from_kind, from_source_id, from_origin, from_key, to_kind, to_source_id, to_origin, to_key, '.self::SAID.' from ties_found on conflict do nothing', [$company]);
        $changed += $moved + Shares::again($company, $days, $found);

        // So many at once are not known to the planner yet, and what asks about them next would go through them one by one.
        if ($made > self::MANY) {
            DB::statement('analyze fabric_ties');
        }

        return new Tied($made, $changed, $ended, (int) DB::scalar("select count(*) from ties_found where state = 'proposed'"));
    }
}
