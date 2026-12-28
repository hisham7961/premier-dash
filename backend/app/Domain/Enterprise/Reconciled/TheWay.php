<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Reconciled;

use App\Domain\Access\Permissions;
use App\Domain\Fabric\Contracts\Reference;
use App\Domain\Fabric\Reconcile\MayRead;
use App\Domain\Fabric\Reconcile\OneSale;
use App\Domain\Fabric\Reconcile\SameSale;
use App\Domain\Fabric\Reconcile\Sides;
use App\Domain\Fabric\Reconcile\Word;
use App\Models\FabricCase;
use App\Models\FabricTie;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * From an order to its money and back: what follows from a fact down to the bank, and what it came from up to the order.
 * Started at an order, its payout does not bring the other orders that are in it.
 *
 * What is only asked is no part of the way and of no sum. It stands with what is tied, so that whoever may says yes or no.
 */
final readonly class TheWay
{
    /** What of one kind is listed; how many there are is always said. */
    private const SHOWN = 20;

    /** What the way is followed on with. */
    private const AT_ONCE = 200;

    private const KINDS = ['order', 'invoice', 'charge', 'refund', 'dispute', 'parcel', 'payout', 'movement', 'supply', 'freight', 'return'];

    public function __construct(private CaseDesk $cases) {}

    /** @return ?array<string, mixed> null where the company has no such fact */
    public function of(User $reader, LegalEntity $company, Reference $start): ?array
    {
        $id = (int) $company->id;

        if (Sides::one($id, $start) === null) {
            return null;
        }

        $same = $start->kind === 'order' ? SameSale::of($id, $start) : [$start];
        $met = $ties = [];

        foreach ($same as $one) {
            $met[MoneySaid::ref($one)] = $one;
        }

        foreach ([['from', 'to'], ['to', 'from']] as [$here, $there]) {
            $at = array_values($same);

            for ($step = 0; $step < 4 && $at !== []; $step++) {
                $next = [];

                foreach ($this->next($id, $at, $here) as $tie) {
                    $ties[$tie->id] = $tie;
                    $to = $there === 'to' ? $tie->to() : $tie->from();

                    if (! isset($met[MoneySaid::ref($to)])) {
                        $next[] = $met[MoneySaid::ref($to)] = $to;
                    }
                }

                $at = array_slice($next, 0, self::AT_ONCE);
            }
        }

        $levels = [];

        foreach (self::KINDS as $kind) {
            $levels[$kind] = array_values(array_filter($met, static fn (Reference $one): bool => $one->kind === $kind));
        }

        $shown = array_merge(...array_values(array_map(static fn (array $some): array => array_slice($some, 0, self::SHOWN), $levels)));
        $asked = $this->asked($id, $shown);
        $all = [...$shown, ...array_merge(...array_map(static fn (FabricTie $one): array => [$one->from(), $one->to()], $asked))];
        [$sides, $places] = [Sides::read($id, $all), MoneySaid::places($id, $all)];
        $isShown = array_flip(array_map(MoneySaid::ref(...), $shown));
        $order = $levels['order'] === [] ? null : $levels['order'][0];
        $sale = $order === null || ($start->kind !== 'order' && count($levels['order']) !== 1) ? null : OneSale::of($id, $order);

        return [
            'start' => MoneySaid::side($reader, $start, $sides[MoneySaid::ref($start)] ?? null, $places),
            'sale' => $sale === null ? null : ['words' => array_values(array_map(fn (string $key, Word $word): array => $this->word($reader, $key, $word), array_keys($sale->words()), $sale->words())), 'same' => count($sale->same)],
            'levels' => array_values(array_filter(array_map(static fn (string $kind, array $some): array => MoneySaid::word('sides', $kind) + ['count' => count($some), 'sides' => array_map(static fn (Reference $one): array => MoneySaid::side($reader, $one, $sides[MoneySaid::ref($one)] ?? null, $places), array_slice($some, 0, self::SHOWN))], array_keys($levels), $levels), static fn (array $one): bool => $one['count'] > 0)),
            'ties' => array_map(static fn (FabricTie $one): array => MoneySaid::tie($reader, $one, $sides, $places), [...$asked, ...array_values(array_filter(array_slice($ties, 0, 60), static fn (FabricTie $one): bool => isset($isShown[MoneySaid::ref($one->from())], $isShown[MoneySaid::ref($one->to())])))]),
            'cases' => $this->cases->told($company, $this->casesOf($reader, $id, $shown)),
            'may' => ['decide' => $reader->hasPermission(Permissions::ENTERPRISE_RECONCILE)],
        ];
    }

    /**
     * What is called by a number: an order, a payment, a payout, a parcel or an invoice.
     *
     * @return list<array<string, mixed>>
     */
    public function find(User $reader, int $company, string $number): array
    {
        $number = mb_strtolower(trim($number, " #\t"));
        $found = DB::select(<<<'SQL'
            select kind, source, key from (
                (select 'order' as kind, connect_source_id as source, key, on_day from fabric_orders where legal_entity_id = :c and lower(btrim(number, ' #')) = :n and number is not null and gone_at is null order by on_day desc limit 10)
                union (select 'order', connect_source_id, key, on_day from fabric_orders where legal_entity_id = :c and key = :n and gone_at is null limit 10)
                union (select 'charge', connect_source_id, key, on_day from fabric_charges where legal_entity_id = :c and lower(key) = :n and gone_at is null limit 10)
                union (select 'payout', connect_source_id, key, on_day from fabric_payouts where legal_entity_id = :c and (lower(key) = :n or lower(reference) = :n) and gone_at is null limit 10)
                union (select 'parcel', connect_source_id, key, on_day from fabric_parcels where legal_entity_id = :c and lower(key) = :n and gone_at is null limit 10)
            ) one order by on_day desc, kind limit 20
            SQL, ['c' => $company, 'n' => $number]);
        $refs = array_values(array_filter(array_map(static fn (object $one): Reference => new Reference($one->kind, 'source:'.$one->source, $one->key), $found), static fn (Reference $one): bool => MayRead::side($reader, $one)));
        [$sides, $places] = [Sides::read($company, $refs), MoneySaid::places($company, $refs)];

        return array_map(static fn (Reference $one): array => MoneySaid::side($reader, $one, $sides[MoneySaid::ref($one)] ?? null, $places), $refs);
    }

    /** @return array<string, mixed> one of the five words, with what its reader may read of it */
    private function word(User $reader, string $key, Word $word): array
    {
        $needs = ['ordered' => 'order', 'invoiced' => 'invoice', 'paid' => 'charge', 'given_back' => 'refund', 'paid_out' => 'payout', 'claimed' => 'order'][$key];
        $of = $word->of === [] ? [new Reference($needs, 'source:1', '-')] : $word->of;
        $mayRead = array_all($of, static fn (Reference $one): bool => MayRead::side($reader, $one));

        return MoneySaid::word('words', $key) + ['state' => $mayRead ? MoneySaid::word('word_states', $word->state) : null, 'hidden' => ! $mayRead, 'amounts' => $mayRead ? array_map(static fn (array $one): mixed => MoneySaid::amount($one['amount'], $one['currency']), $word->amounts) : []];
    }

    /**
     * @param  list<Reference>  $at
     * @return list<FabricTie>
     */
    private function next(int $company, array $at, string $here, string $state = FabricTie::TIED): array
    {
        $pairs = array_merge(...array_map(static fn (Reference $one): array => [$one->kind, $one->origin, $one->key], $at));

        return FabricTie::query()->where('legal_entity_id', $company)->whereNull('valid_to')->where('state', $state)->whereRaw("({$here}_kind, {$here}_origin, {$here}_key) in (".implode(', ', array_fill(0, count($at), '(?, ?, ?)')).')', $pairs)
            ->with(['decidedBy' => static fn ($by) => $by->withTrashed()])->orderBy('id')->limit(self::AT_ONCE * 25)->get()->all();
    }

    /**
     * The questions about what is shown that nobody answered yet.
     *
     * @param  list<Reference>  $of
     * @return list<FabricTie>
     */
    private function asked(int $company, array $of): array
    {
        $found = $of === [] ? [] : [...$this->next($company, $of, 'from', FabricTie::PROPOSED), ...$this->next($company, $of, 'to', FabricTie::PROPOSED)];

        return array_slice(array_values(array_column($found, null, 'id')), 0, self::SHOWN);
    }

    /**
     * @param  list<Reference>  $of
     * @return list<FabricCase>
     */
    private function casesOf(User $reader, int $company, array $of): array
    {
        return FabricCase::query()->where('legal_entity_id', $company)->whereIn('state', FabricCase::UNSETTLED)->whereIn('kind', MayRead::kinds($reader))->whereRaw('(about_kind, about_origin, about_key) in ('.implode(', ', array_fill(0, count($of), '(?, ?, ?)')).')', array_merge(...array_map(static fn (Reference $one): array => [$one->kind, $one->origin, $one->key], $of)))
            ->orderBy('id')->limit(self::SHOWN)->get()->filter(static fn (FabricCase $one): bool => MayRead::a($reader, $one))->values()->all();
    }
}
