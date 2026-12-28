<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Things;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Domain\Fabric\Identity\WhatItTouches;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Models\FabricEntity;
use App\Models\FabricEntityChange;
use App\Models\FabricEntityLink;
use App\Models\OdooConnection;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * What a person sees who says whether two are one: both sides, what speaks for it and what against, and what would change.
 * A side they may not read is there and says nothing, and they decide nothing about it.
 */
final readonly class ReviewDesk
{
    /** So many parts of one thing are shown. A thing of more is looked at in its views. */
    private const PARTS = 100;

    public function __construct(private Saying $saying, private WhatItTouches $touches) {}

    /** @return Builder<FabricEntityLink> the open questions of a company, those with the most money first */
    public function questions(int $company): Builder
    {
        return FabricEntityLink::query()->where('legal_entity_id', $company)->where('state', FabricEntityLink::PROPOSED)->whereNull('valid_to');
    }

    /** @return array<string, int> how many of each kind are open */
    public function counts(int $company): array
    {
        $open = $this->questions($company)->groupBy('kind')->selectRaw('kind, count(*) as open')->toBase()->pluck('open', 'kind')->all();

        return array_map(static fn (string $kind): int => (int) ($open[$kind] ?? 0), array_combine(FabricEntity::KINDS, FabricEntity::KINDS));
    }

    /**
     * @param  list<FabricEntityLink>  $questions
     * @return list<array<string, mixed>>
     */
    public function told(User $reader, array $questions): array
    {
        if ($questions === []) {
            return [];
        }

        $things = FabricEntity::query()->whereKey(array_map(static fn (FabricEntityLink $one): int => $one->fabric_entity_id, $questions))->get()->keyBy('id');
        $rows = $this->rows('l.id = any(?::bigint[])', self::list(array_map(static fn (FabricEntityLink $one): int => (int) $one->id, $questions)));
        // One part of the thing stands for it: the one it was made of.
        $ours = $this->rows("l.id in (select min(m.id) from fabric_entity_links m where m.fabric_entity_id = any(?::bigint[]) and m.state = 'linked' and m.valid_to is null group by m.fabric_entity_id)", self::list($things->modelKeys()));
        $byThing = array_column($ours, null, 'fabric_entity_id');
        $said = [];

        foreach (array_unique(array_column($rows, 'kind')) as $kind) {
            $isOfIt = static fn (stdClass $one): bool => $one->kind === $kind;
            $said += $this->saying->of($kind, [...array_values(array_filter($rows, $isOfIt)), ...array_values(array_filter($ours, $isOfIt))]);
        }

        $rows = array_column($rows, null, 'id');

        return array_map(function (FabricEntityLink $one) use ($reader, $things, $rows, $byThing, $said): array {
            $part = $byThing[$one->fabric_entity_id] ?? null;

            return $this->question($reader, $one, $things[$one->fabric_entity_id], $part === null ? [] : [$this->part($reader, $part, $said)], [$this->part($reader, $rows[$one->id], $said)]);
        }, $questions);
    }

    /** @return array<string, mixed> one question with everything on both sides and what a yes would move */
    public function one(User $reader, FabricEntityLink $question): array
    {
        $thing = FabricEntity::query()->findOrFail($question->fabric_entity_id);
        $held = self::heldBy($question);
        $ours = $this->parts((int) $thing->id);
        $theirs = $held === null ? $this->rows('l.id = any(?::bigint[])', self::list([(int) $question->id])) : $this->parts($held);
        $said = $this->saying->of($question->kind, [...$ours, ...$theirs]);
        $told = fn (array $some): array => array_map(fn (stdClass $one): array => $this->part($reader, $one, $said), $some);

        return [
            ...$this->question($reader, $question, $thing, $told($ours), $told($theirs)), 'other_thing' => $held,
            'touches' => $question->state === FabricEntityLink::PROPOSED && $question->valid_to === null ? $this->moves($reader, $question->kind, $this->touches->of($question)) : null,
        ];
    }

    /**
     * @param  list<FabricEntity>  $things
     * @return list<array<string, mixed>>
     */
    public function toChoose(User $reader, array $things): array
    {
        return array_map(static fn (FabricEntity $one): array => ['id' => (int) $one->id, 'kind' => $one->kind, 'name' => self::nameOf($reader, $one), 'lock_version' => $one->lock_version], $things);
    }

    /** @return array<string, mixed> a thing with all that hangs on it and all that was decided about it */
    public function thing(User $reader, FabricEntity $thing): array
    {
        $parts = $this->parts((int) $thing->id);
        $said = $this->saying->of($thing->kind, $parts);
        $changes = FabricEntityChange::query()->with('madeBy:id,name')->where('legal_entity_id', $thing->legal_entity_id)
            ->where(static fn (Builder $any) => $any->where('fabric_entity_id', $thing->id)->orWhere('other_entity_id', $thing->id))->orderByDesc('id')->limit(50)->get();

        return [
            ...$this->toChoose($reader, [$thing])[0], 'joined_into' => $thing->joined_into_id, 'view' => self::viewOf($thing),
            'parts' => array_map(fn (stdClass $one): array => [...$this->part($reader, $one, $said), 'rule' => self::word('rules', $one->rule), 'sureness' => self::word('sureness', $one->sureness), 'since' => self::moment($one->valid_from)], $parts),
            'questions' => $this->told($reader, $this->questions((int) $thing->legal_entity_id)->where('fabric_entity_id', $thing->id)->orderByDesc('worth')->orderBy('id')->limit(20)->get()->all()),
            'changes' => $changes->map(static fn (FabricEntityChange $one): array => [
                'id' => (int) $one->id, 'act' => self::word('acts', $one->act), 'why' => str_starts_with($one->why, 'rule:') ? Said::of('enterprise_links.rules.'.substr($one->why, 5)) : self::plain($one->why),
                'by' => $one->madeBy?->name, 'at' => $one->made_at->toIso8601String(), 'thing' => $one->fabric_entity_id, 'other_thing' => $one->other_entity_id,
                'may_undo' => $one->undone_by_id === null && $one->act !== FabricEntityChange::UNDO, 'lock_version' => $one->fabric_entity_id === (int) $thing->id ? $thing->lock_version : (int) FabricEntity::query()->whereKey($one->fabric_entity_id)->value('lock_version'),
            ])->all(),
        ];
    }

    /**
     * Whoever may not read all of what they decide about decides nothing.
     *
     * @param  list<int>  $things
     */
    public function mustBeRead(User $reader, string $kind, array $things, FabricEntityLink ...$questions): void
    {
        foreach ($questions as $one) {
            $things = [...$things, $one->fabric_entity_id, ...array_filter([self::heldBy($one)])];
        }

        $origins = DB::table('fabric_entity_links')->whereIn('fabric_entity_id', $things)->where('state', FabricEntityLink::LINKED)->whereNull('valid_to')->distinct()->pluck('origin')->all();

        if (array_any([...$origins, ...array_column($questions, 'origin')], static fn (string $origin): bool => ! Sides::mayRead($reader, $kind, $origin))) {
            throw new DecisionRefused('side_not_shown', 403);
        }
    }

    /** @return array<string, mixed> */
    public static function changed(FabricEntityChange $change): array
    {
        return ['id' => (int) $change->id, 'act' => self::word('acts', $change->act), 'thing' => $change->fabric_entity_id, 'other_thing' => $change->other_entity_id, 'at' => $change->made_at->toIso8601String()];
    }

    /**
     * @param  list<array<string, mixed>>  $ours
     * @param  list<array<string, mixed>>  $theirs
     * @return array<string, mixed>
     */
    private function question(User $reader, FabricEntityLink $one, FabricEntity $thing, array $ours, array $theirs): array
    {
        $isWhole = ! array_any([...$ours, ...$theirs], static fn (array $part): bool => $part['hidden']);
        $speaks = static fn (array $some): array => array_map(static fn (array $what): array => [
            'code' => $what['code'], 'title' => Said::of('enterprise_links.evidence.'.$what['code']), 'ours' => $isWhole ? $what['ours'] ?? null : null, 'theirs' => $isWhole ? $what['theirs'] ?? null : null, 'percent' => $what['percent'] ?? null,
        ], $some);

        return [
            'id' => (int) $one->id, 'kind' => $one->kind, 'state' => self::word('states', $one->state), 'rule' => self::word('rules', $one->rule), 'sureness' => self::word('sureness', $one->sureness),
            'worth' => $one->getAttribute('worth') === null || ! Sides::mayRead($reader, $one->kind, 'source:') ? null : Metric::ok(Money::fromDatabase((string) $one->getAttribute('worth'), trim((string) $one->getAttribute('currency')))),
            'asked_at' => $one->valid_from->toIso8601String(), 'thing' => (int) $thing->id, 'name' => self::nameOf($reader, $thing), 'lock_version' => $thing->lock_version, 'may_decide' => $isWhole,
            'ours' => $ours, 'theirs' => $theirs, 'for' => $speaks($one->evidence), 'against' => $speaks($one->against),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $said
     * @return array<string, mixed>
     */
    private function part(User $reader, stdClass $link, array $said): array
    {
        $its = $said[(int) $link->id];
        $origin = $link->connect_source_id === null ? Said::of('enterprise_links.odoo', ['account' => (string) $link->source_name]) : self::plain((string) $link->source_name);

        return Sides::mayRead($reader, $link->kind, $link->origin) ? [
            'id' => (int) $link->id, 'hidden' => false, 'origin' => $origin, 'calls' => Saying::calls($link->kind, $link), 'name' => $its['name'], 'seen_at' => self::moment($its['seen_at']), 'is_there' => $its['is_there'], 'link' => $its['link'],
            'values' => array_map(static fn (string $field, array $one): array => ['key' => $field, 'title' => Said::of('enterprise_links.fields.'.$field), ...$one], array_keys($its['values']), $its['values']),
        ] : ['id' => (int) $link->id, 'hidden' => true, 'origin' => $origin, 'calls' => null, 'name' => null, 'seen_at' => null, 'is_there' => null, 'link' => null, 'values' => []];
    }

    /**
     * @param  array{keys: int, money: list<array{dataset: string, currency: string, amount: string, rows: int}>, rests: list<array{what: string, key: string, count: int}>}  $touches
     * @return array<string, mixed>
     */
    private function moves(User $reader, string $kind, array $touches): array
    {
        $rests = [];

        foreach ($touches['rests'] as $one) {
            $rests[$one['what']] = ($rests[$one['what']] ?? 0) + $one['count'];
        }

        return [
            'keys' => $touches['keys'],
            'money' => Sides::mayRead($reader, $kind, 'source:') ? array_map(static fn (array $one): array => [
                'dataset' => Said::of('enterprise_facts.datasets.'.$one['dataset']), 'amount' => Metric::ok(Money::fromDatabase($one['amount'], trim($one['currency']))), 'rows' => $one['rows'],
            ], $touches['money']) : [],
            'rests' => array_map(static fn (string $what, int $count): Said => Said::of('enterprise_links.rests.'.$what, ['count' => $count]), array_keys($rests), $rests),
        ];
    }

    /** @return list<stdClass> */
    private function parts(int $thing): array
    {
        return $this->rows("l.fabric_entity_id = ? and l.state = 'linked' and l.valid_to is null", $thing);
    }

    /** @return list<stdClass> rows of `fabric_entity_links` with the name of the source, or of the Odoo account */
    private function rows(string $which, int|string $of): array
    {
        $rows = DB::select("select l.*, s.name as source_name from fabric_entity_links l left join connect_sources s on s.id = l.connect_source_id where {$which} order by l.id limit ".self::PARTS, [$of]);
        $accounts = array_filter(array_map(static fn (stdClass $one): ?int => $one->connect_source_id === null ? (int) substr($one->origin, 5) : null, $rows));
        $names = $accounts === [] ? [] : OdooConnection::query()->whereKey(array_unique($accounts))->pluck('name', 'id');

        foreach ($rows as $one) {
            $one->source_name ??= $names[(int) substr($one->origin, 5)] ?? '';
        }

        return $rows;
    }

    /** The thing the key of a question hangs on already, where it does. */
    private static function heldBy(FabricEntityLink $question): ?int
    {
        $held = DB::table('fabric_entity_links')->where('legal_entity_id', $question->legal_entity_id)->where('kind', $question->kind)->where('origin', $question->origin)->where('key', $question->key)
            ->where('state', FabricEntityLink::LINKED)->whereNull('valid_to')->value('fabric_entity_id');

        return $held === null ? null : (int) $held;
    }

    private static function nameOf(User $reader, FabricEntity $thing): Said
    {
        return $thing->name !== null && Sides::mayRead($reader, $thing->kind, 'source:') ? self::plain($thing->name) : Said::of('enterprise_links.number.'.$thing->kind, ['number' => (string) $thing->id]);
    }

    private static function viewOf(FabricEntity $thing): ?string
    {
        return in_array($thing->kind, ['product', 'customer', 'order'], true) ? "/enterprise/commerce?view=commerce.{$thing->kind}_360&{$thing->kind}={$thing->id}&entity={$thing->legal_entity_id}" : null;
    }

    /** @return array{key: string, title: Said} */
    private static function word(string $of, string $word): array
    {
        return ['key' => $word, 'title' => Said::of("enterprise_links.{$of}.{$word}")];
    }

    private static function plain(string $text): Said
    {
        return Said::of('enterprise_links.as_told', ['what' => $text]);
    }

    private static function moment(?string $at): ?string
    {
        return $at === null ? null : CarbonImmutable::parse($at, 'UTC')->toIso8601String();
    }

    /** @param  list<int>  $ids */
    private static function list(array $ids): string
    {
        return '{'.implode(',', $ids).'}';
    }
}
