<?php

declare(strict_types=1);

namespace App\Domain\Fabric\History;

use App\Domain\Fabric\Contracts\Reference;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Datasets\Datasets;
use App\Models\FabricRecord;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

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

    private static function isSame(Step $one, Step $other): bool
    {
        return $one->isGone === $other->isGone && $one->value === $other->value;
    }
}
