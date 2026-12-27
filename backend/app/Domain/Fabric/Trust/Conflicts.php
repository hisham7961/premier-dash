<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Trust;

use App\Domain\Access\AuditLogger;
use App\Domain\Fabric\Authority\Authorities;
use App\Domain\Fabric\Authority\NotSettled;
use App\Domain\Fabric\Authority\Speaks;
use App\Domain\Fabric\Contracts\Contradiction;
use App\Domain\Fabric\Contracts\NotesAConflict;
use App\Domain\Fabric\Datasets\Dataset;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Support\ReadOnce;
use App\Models\FabricConflict;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Where two say different things of one fact. Both stay as they were told: what counts goes on counting, what is said
 * beside it is kept with its source and moment, and a person says which of the two is right.
 */
final readonly class Conflicts implements NotesAConflict
{
    /** What hangs on one row of a dataset: the amount and the currency it is in. */
    private const array AMOUNT = [
        'orders' => ['total', 'currency'], 'returns' => ['amount', 'currency'], 'charges' => ['amount', 'currency'], 'refunds' => ['amount', 'currency'], 'disputes' => ['amount', 'currency'],
        'payouts' => ['amount', 'currency'], 'movements' => ['amount', 'currency'], 'balances' => ['amount', 'currency'], 'parcels' => ['cod_amount', 'cod_currency'], 'ad_days' => ['spend', 'currency'],
        'bills' => ['total', 'currency'], 'cost_lines' => ['amount', 'currency'],
    ];

    /** Fields whose two values may be shown and kept. Of the others it is told that they differ, and not how. */
    private const array SHOWN = ['money', 'currency', 'quantity', 'decimal', 'integer', 'rate', 'flag', 'moment', 'day', 'one_of', 'country'];

    /** A figure adds these up, counts by them or puts them on a day. */
    private const array COUNTED = ['money', 'currency', 'quantity', 'decimal', 'integer', 'rate', 'flag', 'one_of'];

    public function __construct(private Targets $targets, private AuditLogger $audit) {}

    /** One source for one moment. Called in the transaction of the row. */
    public function note(Contradiction $contradiction): void
    {
        $set = Datasets::get($contradiction->dataset);
        $bodies = DB::table('fabric_records')->where('legal_entity_id', $contradiction->company)->whereIn('id', [$contradiction->earlierRecord, $contradiction->laterRecord])->pluck('body', 'id')->map(static fn (string $body): array => (array) json_decode($body, true));
        $said = self::said($set, $contradiction->fields, $bodies[$contradiction->laterRecord] ?? [], $bodies[$contradiction->earlierRecord] ?? []);
        $fact = self::fact($set, $contradiction->company, $contradiction->source, $contradiction->key);

        $this->keep([
            'legal_entity_id' => $contradiction->company, 'kind' => FabricConflict::ITSELF, 'dataset' => $set->key, 'connect_source_id' => $contradiction->source, 'key' => $contradiction->key,
            'record_id' => $contradiction->laterRecord, 'seen_at' => $contradiction->at, 'other_source_id' => $contradiction->source, 'other_key' => $contradiction->key, 'other_record_id' => $contradiction->earlierRecord, 'other_seen_at' => $contradiction->at,
            'said' => $said, 'on_day' => $fact->on_day ?? null, 'amount' => $fact->amount ?? null, 'currency' => $fact?->amount === null ? null : $fact->currency,
            'is_material' => $this->counts($set, $contradiction->company, $said, $contradiction->fields),
        ]);
    }

    /**
     * Two sources about one order, and the end of what is settled by itself: they agree again, a later state came, one of
     * them is gone. Asked again after every reading, twice changes nothing.
     */
    public function look(int $company): void
    {
        DB::transaction(function () use ($company): void {
            // One at a time for a company.
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ['fabric_conflicts:'.$company]);
            $this->endWhatPassed($company);
            $standing = [];

            foreach ($this->twoAboutOneOrder($company) as $found) {
                $standing[] = $this->keep($found);
            }

            FabricConflict::query()->where('legal_entity_id', $company)->where('kind', FabricConflict::TWO_SOURCES)->whereIn('state', [FabricConflict::OPEN, FabricConflict::DECIDED])
                ->whereNotIn('id', $standing)->update(['state' => FabricConflict::AGREED, 'ended_at' => CarbonImmutable::now(), 'believed' => null, 'decided_by' => null]);
        });
    }

    /** @throws NotSettled */
    public function decide(FabricConflict $conflict, string $believed, string $why, User $by): FabricConflict
    {
        return DB::transaction(function () use ($conflict, $believed, $why, $by): FabricConflict {
            $its = FabricConflict::query()->lockForUpdate()->findOrFail($conflict->id);
            $its->state === FabricConflict::OPEN || throw new NotSettled(['answered_already']);
            // Both sides are what somebody read before they answered.
            $its->updated_at?->equalTo($conflict->updated_at) === true || throw new NotSettled(['changed_meanwhile']);
            $its->forceFill(['state' => FabricConflict::DECIDED, 'believed' => $believed, 'why' => $why, 'decided_by' => $by->id, 'ended_at' => now()])->save();
            $this->audit->log('enterprise.conflict.decided', $its, [], ['dataset' => $its->dataset, 'believed' => $believed], $by);

            return $its;
        });
    }

    /**
     * What stands between a figure and its days: open ones that count, and those where the other side was found right and
     * the source has not told it anew.
     *
     * @param  list<int>  $companies
     * @return list<object{company: int, source: int, dataset: string, day: ?string, fields: string, of: int}> the fields the two do not agree about, one after another
     */
    public static function lowering(array $companies): array
    {
        $fields = "(select string_agg(k, ',' order by k) from jsonb_object_keys(said) k)";

        return ReadOnce::of('conflicts of '.implode(',', $companies), static fn (): array => DB::table('fabric_conflicts')->whereIn('legal_entity_id', $companies)->where('is_material', true)
            ->where(static fn ($one) => $one->where('state', FabricConflict::OPEN)->orWhere(static fn ($other) => $other->where('state', FabricConflict::DECIDED)->where('believed', '<>', FabricConflict::COUNTS)))
            ->groupByRaw("legal_entity_id, connect_source_id, dataset, on_day, {$fields}")
            ->get([DB::raw('legal_entity_id as company'), DB::raw('connect_source_id as source'), 'dataset', DB::raw('on_day::text as day'), DB::raw($fields.' as fields'), DB::raw('count(*) as of')])->all());
    }

    /** @param  array<string, mixed>  $found */
    private function keep(array $found): int
    {
        $its = FabricConflict::hydrate(DB::table('fabric_conflicts')->where('legal_entity_id', $found['legal_entity_id'])->where(array_intersect_key($found, array_flip(['dataset', 'connect_source_id', 'key', 'other_source_id', 'other_key'])))
            ->whereIn('state', [FabricConflict::OPEN, FabricConflict::DECIDED])->lockForUpdate()->get()->all())->first();

        if ($its === null) {
            return (int) FabricConflict::query()->create($found)->id;
        }

        // What somebody decided about holds as long as the two say what they said then.
        if (self::sorted($its->said) !== self::sorted($found['said'])) {
            $its->forceFill([...$found, 'state' => FabricConflict::OPEN, 'believed' => null, 'why' => null, 'decided_by' => null, 'ended_at' => null])->save();
        }

        return (int) $its->id;
    }

    /**
     * @param  array<string, mixed>  $said
     * @return array<string, mixed> in one order, whichever the database kept it in
     */
    private static function sorted(array $said): array
    {
        ksort($said);

        return $said;
    }

    private function endWhatPassed(int $company): void
    {
        foreach (array_keys(Datasets::all()) as $dataset) {
            foreach ([FabricConflict::GONE => 't.gone_at is not null', FabricConflict::OVERTAKEN => 't.gone_at is null and t.seen_at > c.seen_at'] as $state => $when) {
                DB::update("update fabric_conflicts c set state = ?, ended_at = now(), updated_at = now(), believed = null, decided_by = null from fabric_{$dataset} t
                    where c.legal_entity_id = ? and c.dataset = ? and c.kind = 'itself' and c.state in ('open', 'decided') and t.legal_entity_id = c.legal_entity_id and t.connect_source_id = c.connect_source_id and t.key = c.key and {$when}", [$state, $company, $dataset]);
            }
        }
    }

    /**
     * Two orders that were found to be one and do not say the same total, or of which one was cancelled and the other was
     * not. A state further on the way is no contradiction: one of the two only heard of it sooner.
     *
     * @return iterable<array<string, mixed>>
     */
    private function twoAboutOneOrder(int $company): iterable
    {
        $rows = DB::select(<<<'SQL'
            select a.connect_source_id as one, b.connect_source_id as other, a.key as one_key, b.key as other_key, a.on_day::text as on_day, a.total::text as one_total, b.total::text as other_total,
                a.currency as one_currency, b.currency as other_currency, a.state as one_state, b.state as other_state, a.seen_at as one_seen, b.seen_at as other_seen, a.fabric_record_id as one_record, b.fabric_record_id as other_record
            from fabric_entity_links la
            join fabric_entity_links lb on lb.fabric_entity_id = la.fabric_entity_id and lb.legal_entity_id = la.legal_entity_id and lb.kind = 'order' and lb.state = 'linked' and lb.valid_to is null and lb.connect_source_id > la.connect_source_id
            join fabric_orders a on a.legal_entity_id = la.legal_entity_id and a.connect_source_id = la.connect_source_id and a.key = la.key and a.gone_at is null
            join fabric_orders b on b.legal_entity_id = lb.legal_entity_id and b.connect_source_id = lb.connect_source_id and b.key = lb.key and b.gone_at is null
            where la.legal_entity_id = ? and la.kind = 'order' and la.state = 'linked' and la.valid_to is null
                and (a.total <> b.total or a.currency <> b.currency or (a.state in ('cancelled', 'failed')) <> (b.state in ('cancelled', 'failed')))
            order by a.id, b.id limit 5000
            SQL, [$company]);

        if ($rows === []) {
            return;
        }

        $speaking = app(Authorities::class)->over([$company], 'order_amount')[$company];
        $set = Datasets::get('orders');

        foreach ($rows as $row) {
            $its = array_find($speaking, static fn (Speaks $one): bool => $one->holdsOn($row->on_day))?->sources ?? [];
            // What counts is told first: whoever speaks on that day, and of two that do the one that was there first.
            [$counts, $beside] = in_array((int) $row->other, $its, true) && ! in_array((int) $row->one, $its, true) ? ['other', 'one'] : ['one', 'other'];
            $body = static fn (string $side): array => ['total' => $row->{$side.'_total'}, 'currency' => trim((string) $row->{$side.'_currency'}), 'state' => $row->{$side.'_state'}];
            $fields = array_values(array_filter(['total', 'currency', 'state'], static fn (string $field): bool => $field === 'state'
                ? in_array($row->one_state, ['cancelled', 'failed'], true) !== in_array($row->other_state, ['cancelled', 'failed'], true)
                : $body($counts)[$field] !== $body($beside)[$field]));
            $said = self::said($set, $fields, $body($counts), $body($beside));

            yield [
                'legal_entity_id' => $company, 'kind' => FabricConflict::TWO_SOURCES, 'dataset' => 'orders', 'connect_source_id' => (int) $row->{$counts}, 'key' => $row->{$counts.'_key'}, 'record_id' => $row->{$counts.'_record'}, 'seen_at' => $row->{$counts.'_seen'},
                'other_source_id' => (int) $row->{$beside}, 'other_key' => $row->{$beside.'_key'}, 'other_record_id' => $row->{$beside.'_record'}, 'other_seen_at' => $row->{$beside.'_seen'},
                'said' => $said, 'on_day' => $row->on_day, 'amount' => $row->{$counts.'_total'}, 'currency' => $body($counts)['currency'], 'is_material' => $this->counts($set, $company, $said, $fields),
            ];
        }
    }

    /**
     * @param  list<string>  $fields
     * @param  array<string, mixed>  $counts
     * @param  array<string, mixed>  $beside
     * @return array<string, ?array{0: scalar|null, 1: scalar|null}>
     */
    private static function said(Dataset $set, array $fields, array $counts, array $beside): array
    {
        $said = [];

        foreach ($fields as $field) {
            $told = $set->fields[$field] ?? null;
            $said[$field] = $told !== null && in_array($told->type, self::SHOWN, true) ? [self::plain($counts[$field] ?? null), self::plain($beside[$field] ?? null)] : null;
        }

        ksort($said);

        return $said;
    }

    private static function plain(mixed $value): string|int|bool|null
    {
        return is_scalar($value) ? (is_string($value) && preg_match('/^-?\d+\.\d+$/D', $value) === 1 ? (string) BigDecimal::of($value)->strippedOfTrailingZeros() : (is_float($value) ? (string) $value : $value)) : null;
    }

    /**
     * Whether any figure comes out otherwise by it: an amount beyond what was agreed to let pass, or anything else that is counted.
     *
     * @param  array<string, ?array{0: scalar|null, 1: scalar|null}>  $said
     * @param  list<string>  $fields
     */
    private function counts(Dataset $set, int $company, array $said, array $fields): bool
    {
        $tolerance = $this->targets->standing([$company])[$company][$set->key]->tolerance_percent ?? null;

        return array_any($fields, static function (string $field) use ($set, $said, $tolerance): bool {
            // A list of parts: its lines are counted.
            $type = $set->fields[$field]->type ?? (isset($set->children[$field]) ? 'quantity' : 'text');

            if ($type !== 'money' || $tolerance === null || ! isset($said[$field][0], $said[$field][1])) {
                return in_array($type, self::COUNTED, true) || $field === $set->moment;
            }

            [$one, $other] = [BigDecimal::of((string) $said[$field][0]), BigDecimal::of((string) $said[$field][1])];

            return $one->minus($other)->abs()->multipliedBy(100)->isGreaterThan($one->abs()->multipliedBy((string) $tolerance));
        });
    }

    /** @return ?object{on_day: ?string, amount: ?string, currency: ?string} */
    private static function fact(Dataset $set, int $company, int $source, string $key): ?object
    {
        [$amount, $currency] = self::AMOUNT[$set->key] ?? [null, null];
        $has = $amount !== null && isset($set->fields[$amount], $set->fields[$currency]);

        return DB::table($set->table())->where('legal_entity_id', $company)->where('connect_source_id', $source)->where('key', $key)
            ->first([DB::raw('on_day::text as on_day'), DB::raw(($has ? $amount : 'null::numeric').' as amount'), DB::raw(($has ? $currency : 'null::text').' as currency')]);
    }
}
