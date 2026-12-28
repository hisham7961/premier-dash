<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Reconciled;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Fabric\Contracts\Reference;
use App\Domain\Fabric\Reconcile\MayRead;
use App\Domain\Fabric\Reconcile\Side;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Models\FabricTie;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;

/** The words and amounts a tie, a side and a case are shown with. A side its reader may not see is there and says nothing. */
final class MoneySaid
{
    public const WORDS = 'enterprise_ties.';

    /** @return array{key: string, title: Said} */
    public static function word(string $of, string $key): array
    {
        return ['key' => $key, 'title' => Said::of(self::WORDS.$of.'.'.$key)];
    }

    /** In its own currency. Goods are pieces and no money. */
    public static function amount(?string $amount, ?string $currency): ?Metric
    {
        return match (true) {
            $amount === null || $currency === null => null,
            trim($currency) === 'pcs' => Metric::ok(BigDecimal::of($amount)->strippedOfTrailingZeros()),
            default => Metric::ok(Money::fromDatabase($amount, trim($currency))),
        };
    }

    /**
     * @param  array<string, string>  $places  the names of the sources, by origin
     * @return array<string, mixed>
     */
    public static function side(User $reader, Reference $of, ?Side $side, array $places): array
    {
        $mayRead = MayRead::side($reader, $of);

        return [
            'kind' => self::word('sides', $of->kind), 'place' => $places[$of->origin] ?? null, 'hidden' => ! $mayRead, 'gone' => $mayRead && $side === null,
            'origin' => $mayRead ? $of->origin : null, 'key' => $mayRead ? $of->key : null, 'name' => $mayRead ? $side?->name ?? $of->key : null, 'day' => $mayRead ? $side?->day : null,
            'amount' => $mayRead ? self::amount($side?->amount, $side?->currency) : null,
        ];
    }

    /**
     * @param  array<string, Side>  $sides
     * @param  array<string, string>  $places
     * @return array<string, mixed>
     */
    public static function tie(User $reader, FabricTie $tie, array $sides, array $places): array
    {
        [$from, $to] = [$tie->from(), $tie->to()];
        $isWhole = MayRead::side($reader, $from) && MayRead::side($reader, $to);

        return [
            'id' => (int) $tie->id, 'state' => self::word('tie_states', $tie->state), 'how' => self::word('how', $tie->how), 'rule' => self::word('rules', $tie->rule),
            'from' => self::side($reader, $from, $sides[self::ref($from)] ?? null, $places), 'to' => self::side($reader, $to, $sides[self::ref($to)] ?? null, $places),
            'amount' => $isWhole ? self::amount($tie->amount, $tie->currency) : null, 'arrives' => $isWhole ? self::amount($tie->to_amount, $tie->to_currency) : null,
            'rate' => $isWhole && $tie->rate !== null ? ['value' => rtrim(rtrim((string) $tie->rate, '0'), '.'), 'on' => $tie->rate_on === null ? null : substr((string) $tie->getRawOriginal('rate_on'), 0, 10)] : null,
            'for' => self::evidence($tie->evidence, $isWhole), 'against' => self::evidence($tie->against, $isWhole),
            'decided_by' => $tie->decidedBy?->name, 'decided_at' => $tie->decided_at?->toIso8601String(), 'why' => $isWhole ? $tie->why : null,
        ];
    }

    /**
     * What a tie is given by. A word of its source is shown to whoever may read both sides.
     *
     * @param  ?array<int, array<string, mixed>|string>  $said
     * @return list<array{code: string, title: Said, said: ?string}>
     */
    public static function evidence(?array $said, bool $isWhole): array
    {
        return array_map(static function (array|string $one) use ($isWhole): array {
            $one = is_string($one) ? ['code' => $one] : $one;

            return ['code' => $one['code'], 'title' => Said::of(self::WORDS.'evidence.'.$one['code']), 'said' => $isWhole && isset($one['said']) ? (string) $one['said'] : (isset($one['number']) ? (string) $one['number'] : null)];
        }, array_values($said ?? []));
    }

    /**
     * What each source is called, and each account of the books.
     *
     * @param  iterable<Reference>  $of
     * @return array<string, string>
     */
    public static function places(int $company, iterable $of): array
    {
        $origins = array_unique([...array_map(static fn (Reference $one): string => $one->origin, [...$of])]);
        $ids = static fn (string $which): array => array_values(array_map(static fn (string $one): int => (int) substr($one, strlen($which)), array_filter($origins, static fn (string $one): bool => str_starts_with($one, $which))));

        return DB::table('connect_sources')->where('legal_entity_id', $company)->whereIn('id', $ids('source:'))->pluck('name', 'id')->mapWithKeys(static fn (string $name, int $id): array => ['source:'.$id => $name])->all()
            + DB::table('odoo_connections')->whereIn('id', $ids('odoo:'))->pluck('name', 'id')->mapWithKeys(static fn (string $name, int $id): array => ['odoo:'.$id => $name])->all();
    }

    public static function ref(Reference $one): string
    {
        return "{$one->kind}|{$one->origin}|{$one->key}";
    }
}
