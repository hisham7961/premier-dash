<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Trust;

use App\Domain\Access\AuditLogger;
use App\Domain\Fabric\Authority\NotSettled;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Support\ReadOnce;
use App\Models\FabricDrift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * How a source tells changed. Told once, it stands in the way of the figures that rest on it and of no other, until
 * somebody looked; a field that is gone until it is told again, because no look brings it back.
 */
final readonly class Drifts
{
    /** So many of the facts before had the field, or its absence proves nothing. */
    private const int USUALLY = 90;

    private const int LOOKED_BACK = 200;

    public function __construct(private AuditLogger $audit) {}

    /**
     * What a reading met: words by field, and fields nothing of it had.
     *
     * @param  list<string>  $words  `state:on_hold`
     * @param  list<string>  $missing  `total`, `order_lines.cost` or `order_lines`
     * @return list<FabricDrift> those that are new
     */
    public function shape(int $company, int $source, string $dataset, int $run, array $words, array $missing, string $day, CarbonImmutable $ended): array
    {
        $found = [];
        $from = $this->firstDayOf($company, $source, $dataset, $run) ?? $day;

        foreach ($words as $told) {
            [$field, $word] = [...explode(':', $told, 2), ''];
            $type = self::typeOf($dataset, $field);
            $found[] = $this->tell($company, $source, $dataset, $type === 'one_of' ? FabricDrift::STATE : FabricDrift::WORD, $field, mb_substr($word, 0, 120), $from, $run, $ended);
        }

        foreach ($missing as $field) {
            if ($this->wasUsual($company, $source, $dataset, $field, $run)) {
                $found[] = $this->tell($company, $source, $dataset, FabricDrift::FIELD, $field, '', $from, $run, $ended);
            }
        }

        return array_values(array_filter($found));
    }

    /** A day that told far more or far less than this source usually does. */
    public function unusual(int $company, int $source, string $dataset, string $kind, string $day, string $usual, string $found): ?FabricDrift
    {
        $before = FabricDrift::query()->where('connect_source_id', $source)->where('dataset', $dataset)->where('kind', $kind)->where('from_day', $day)->exists();

        return $before ? null : FabricDrift::query()->create(['legal_entity_id' => $company, 'connect_source_id' => $source, 'dataset' => $dataset, 'kind' => $kind, 'from_day' => $day, 'usual' => $usual, 'found' => $found]);
    }

    /** It is told again as it was, or the connector was taught the word. */
    public function mend(FabricDrift $drift, CarbonImmutable $at): void
    {
        FabricDrift::query()->whereKey($drift->id)->where('state', '<>', FabricDrift::MENDED)->update(['state' => FabricDrift::MENDED, 'ended_at' => $at]);
    }

    /** Whether a reading brought the field again in anything of the days it was gone. */
    public function isToldAgain(FabricDrift $drift, int $run): bool
    {
        $has = self::has($drift->dataset, $drift->field);

        return $has !== null && DB::table('fabric_'.$drift->dataset.' as t')->where('t.legal_entity_id', $drift->legal_entity_id)->where('t.connect_source_id', $drift->connect_source_id)->whereNull('t.gone_at')->where('t.on_day', '>=', $drift->from_day->toDateString())->whereRaw($has)
            ->whereExists(static fn ($new) => $new->from('fabric_records as r')->where('r.legal_entity_id', $drift->legal_entity_id)->whereColumn('r.connect_source_id', 't.connect_source_id')->whereColumn('r.key', 't.key')->where('r.dataset', $drift->dataset)->where('r.run', $run)->where('r.is_last', true))->exists();
    }

    /** @throws NotSettled */
    public function looked(FabricDrift $drift, string $why, User $by): FabricDrift
    {
        return DB::transaction(function () use ($drift, $why, $by): FabricDrift {
            $its = FabricDrift::query()->lockForUpdate()->findOrFail($drift->id);
            $its->state === FabricDrift::OPEN || throw new NotSettled(['answered_already']);
            $its->forceFill(['state' => FabricDrift::LOOKED, 'why' => $why, 'looked_by' => $by->id, 'looked_at' => now()])->save();
            $this->audit->log('enterprise.drift.looked_at', $its, [], ['dataset' => $its->dataset, 'kind' => $its->kind, 'field' => $its->field], $by);

            return $its;
        });
    }

    /**
     * What stands in the way of figures: whatever nobody looked at, and every field that is still gone.
     *
     * @param  list<int>  $companies
     * @return list<object{company: int, source: int, dataset: string, kind: string, field: string, word: string, day: string}>
     */
    public static function lowering(array $companies): array
    {
        return ReadOnce::of('drifts of '.implode(',', $companies), static fn (): array => DB::table('fabric_drifts')->whereIn('legal_entity_id', $companies)
            ->where(static fn ($one) => $one->where('state', FabricDrift::OPEN)->orWhere(static fn ($gone) => $gone->where('state', FabricDrift::LOOKED)->where('kind', FabricDrift::FIELD)))
            ->orderBy('from_day')->orderBy('id')
            ->get([DB::raw('legal_entity_id as company'), DB::raw('connect_source_id as source'), 'dataset', 'kind', 'field', 'word', DB::raw('from_day::text as day')])->all());
    }

    private function tell(int $company, int $source, string $dataset, string $kind, string $field, string $word, string $day, int $run, CarbonImmutable $ended): ?FabricDrift
    {
        $before = FabricDrift::query()->where('connect_source_id', $source)->where('dataset', $dataset)->where('kind', $kind)->where('field', $field)->where('word', $word)
            // Open, or told by a reading that was looked at before.
            ->where(static fn ($one) => $one->where('state', '<>', FabricDrift::MENDED)->orWhere('connect_run_id', $run)->orWhere('ended_at', '>=', $ended))->exists();

        return $before ? null : FabricDrift::query()->create([
            'legal_entity_id' => $company, 'connect_source_id' => $source, 'dataset' => $dataset, 'kind' => $kind, 'field' => $field === '' ? 'other' : $field, 'word' => $word, 'from_day' => $day, 'connect_run_id' => $run,
        ]);
    }

    /** The first day this reading brought anything new of. */
    private function firstDayOf(int $company, int $source, string $dataset, int $run): ?string
    {
        $day = DB::table('fabric_records as r')->join('fabric_'.$dataset.' as t', static fn ($on) => $on->on('t.connect_source_id', '=', 'r.connect_source_id')->on('t.key', '=', 'r.key'))
            ->where('r.legal_entity_id', $company)->where('r.connect_source_id', $source)->where('r.dataset', $dataset)->where('r.run', $run)->where('r.revision', 1)->min('t.on_day');

        return $day === null ? null : (string) $day;
    }

    /** Whether what came before this reading usually had it. A coupon that nobody used is not a field that vanished. */
    private function wasUsual(int $company, int $source, string $dataset, string $field, int $run): bool
    {
        $has = self::has($dataset, $field);

        if ($has === null) {
            return false;
        }

        // Since it vanished last its absence is what is usual, and says nothing.
        $last = FabricDrift::query()->where('legal_entity_id', $company)->where('connect_source_id', $source)->where('dataset', $dataset)->where('kind', FabricDrift::FIELD)->where('field', $field)->max('from_day');
        $before = DB::table('fabric_'.$dataset.' as t')->where('t.legal_entity_id', $company)->where('t.connect_source_id', $source)->whereNull('t.gone_at')->when($last !== null, static fn ($them) => $them->where('t.on_day', '<', $last))
            ->whereNotExists(static fn ($new) => $new->from('fabric_records as r')->where('r.legal_entity_id', $company)->whereColumn('r.connect_source_id', 't.connect_source_id')->whereColumn('r.key', 't.key')->where('r.dataset', $dataset)->where('r.run', $run)->where('r.revision', 1))
            ->orderByDesc('t.on_day')->limit(self::LOOKED_BACK);
        $counted = DB::query()->fromSub($before->selectRaw("({$has}) as has_it"), 'before')->selectRaw('count(*) as all_of, count(*) filter (where has_it) as had')->first();

        return (int) $counted->all_of > 0 && 100 * (int) $counted->had >= self::USUALLY * (int) $counted->all_of;
    }

    /** SQL: whether a fact `t` has the field, or null where the dataset knows no such field. */
    private static function has(string $dataset, string $field): ?string
    {
        [$part, $name] = str_contains($field, '.') ? explode('.', $field, 2) : [null, $field];
        $set = Datasets::get($dataset);

        if ($part === null && isset($set->children[$name])) {
            [$part, $name] = [$name, null];
        }

        $of = $part === null ? $set : ($set->children[$part] ?? null);

        if ($of === null || ($name !== null && ! isset($of->fields[$name]))) {
            return null;
        }

        return match (true) {
            $part === null => "t.{$name} is not null",
            $name === null => "exists (select 1 from fabric_{$part} p where p.parent_id = t.id)",
            default => "exists (select 1 from fabric_{$part} p where p.parent_id = t.id and p.{$name} is not null)",
        };
    }

    private static function typeOf(string $dataset, string $field): ?string
    {
        [$part, $name] = str_contains($field, '.') ? explode('.', $field, 2) : [null, $field];
        $set = Datasets::get($dataset);

        return ($part === null ? $set : ($set->children[$part] ?? $set))->fields[$name]->type ?? null;
    }
}
