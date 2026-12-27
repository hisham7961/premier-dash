<?php

declare(strict_types=1);

namespace App\Domain\Fabric\History;

use App\Domain\Fabric\Contracts\Reference;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Datasets\Datasets;
use App\Models\FabricRecord;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use stdClass;

/**
 * How a field went over the states a source told: what a price, a budget or a state was on a day.
 *
 * States stand in the order the source gives, not in the one they came in, so an older one that came late takes its place
 * in between. Of two that are told for one moment the later one counts. Read inside the scope of whoever asks.
 */
final readonly class Changes
{
    public static function of(Reference $thing, string $field, Span $days, ?string $zone = null): Course
    {
        $set = Datasets::get($thing->kind);
        $source = $thing->source();

        if ($source === null || ! isset($set->fields[$field]) || in_array($field, $set->withheld(), true)) {
            throw new InvalidArgumentException("How {$field} of {$thing->kind} went is not told from here.");
        }

        [$from, $until] = [CarbonImmutable::parse($days->from->toDateString(), $zone ?? 'UTC'), CarbonImmutable::parse($days->to->toDateString(), $zone ?? 'UTC')->addDay()];
        $states = FabricRecord::query()->where('connect_source_id', $source)->where('dataset', $set->key)->where('key', $thing->key)->where('seen_at', '<', $until->utc())
            ->orderBy('seen_at')->orderBy('revision')
            ->selectRaw('id, revision, seen_at, is_gone, body -> ? as told', [$field])->get();
        [$start, $steps] = [null, []];

        foreach ($states as $nth => $state) {
            // Two for one moment: only the one that came later was ever believed.
            if (isset($states[$nth + 1]) && $states[$nth + 1]->seen_at->equalTo($state->seen_at)) {
                continue;
            }

            $step = new Step($state->seen_at, $state->getAttribute('told') === null ? null : json_decode((string) $state->getAttribute('told'), true), $state->is_gone, (int) $state->id, $state->revision);

            if ($step->at->lessThan($from)) {
                $start = $start !== null && self::isSame($start, $step) ? $start : $step;
            } elseif (($last = $steps === [] ? $start : $steps[count($steps) - 1]) === null || ! self::isSame($last, $step)) {
                $steps[] = $step;
            }
        }

        return new Course($start, $steps, $states->first()?->seen_at);
    }

    /**
     * Every change of these fields among all things of a dataset, the oldest first. The first state a source ever told
     * is no change, and neither is a field that was not told before or after.
     *
     * @param  list<int>  $companies  narrowed to those in scope
     * @param  list<string>  $fields
     * @return list<array{source: int, key: string, field: string, at: CarbonImmutable, was: mixed, is: mixed}>
     */
    public static function among(array $companies, string $dataset, array $fields, Span $days, int $most = 2000): array
    {
        $set = Datasets::get($dataset);

        if ($fields === [] || array_diff($fields, array_keys($set->fields)) !== [] || array_intersect($fields, $set->withheld()) !== []) {
            throw new InvalidArgumentException("How these fields of {$dataset} went is not told from here.");
        }

        $states = FabricRecord::query()->whereIn('legal_entity_id', $companies)->where('dataset', $set->key)->where('seen_at', '<', $days->to->addDay()->utc())->where('is_gone', false)
            // Of two states for one moment the later one was believed.
            ->selectRaw('distinct on (connect_source_id, key, seen_at) connect_source_id, key, seen_at, body')->orderBy('connect_source_id')->orderBy('key')->orderBy('seen_at')->orderByDesc('revision');
        $all = null;

        foreach ($fields as $field) {
            $steps = DB::query()->fromSub($states, 's')->selectRaw(
                'connect_source_id, key, ?::text as field, seen_at, body -> ? as is_now, lag(body -> ?) over (partition by connect_source_id, key order by seen_at) as was', [$field, $field, $field]
            );
            $one = DB::query()->fromSub($steps, 'c')->where('seen_at', '>=', $days->from->utc())->whereRaw("was is distinct from is_now and coalesce(was, 'null'::jsonb) <> 'null'::jsonb and coalesce(is_now, 'null'::jsonb) <> 'null'::jsonb");
            $all = $all === null ? $one : $all->unionAll($one);
        }

        return DB::query()->fromSub($all, 'a')->orderBy('seen_at')->orderBy('connect_source_id')->orderBy('key')->orderBy('field')->limit($most)->get()->map(static fn (stdClass $one): array => [
            'source' => (int) $one->connect_source_id, 'key' => (string) $one->key, 'field' => (string) $one->field, 'at' => CarbonImmutable::parse($one->seen_at, 'UTC'),
            'was' => json_decode((string) $one->was, true), 'is' => json_decode((string) $one->is_now, true),
        ])->all();
    }

    private static function isSame(Step $one, Step $other): bool
    {
        return $one->isGone === $other->isGone && $one->value === $other->value;
    }
}
