<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Enterprise\Contracts\RaisesAlerts;
use App\Domain\Support\ReadOnce;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The one list of what somebody has to look at, over every engine that finds something. It keeps nothing and judges
 * nothing: what tells of one cause in one company becomes one line, and each that told of it stands in it.
 *
 * Only what names the same thing is laid together. That two things happened at once, or in one source, makes them no one.
 */
final readonly class Alerts
{
    /** @param  iterable<RaisesAlerts>  $engines */
    public function __construct(private iterable $engines) {}

    /** @param  non-empty-list<int>  $companies  the ones in scope */
    public function of(User $reader, array $companies): AlertsTold
    {
        return ReadOnce::of('the alerts of '.$reader->id.' in '.implode(',', $companies), function () use ($reader, $companies): AlertsTold {
            [$signals, $gaps, $silent, $behind] = [[], [], [], 0];

            foreach ($this->engines as $one) {
                try {
                    $heard = DB::transaction(static fn (): Heard => $one->heard($reader, $companies));
                } catch (Throwable $e) {
                    report($e);
                    $silent[] = $one->from();

                    continue;
                }

                // What an engine tells of another company than it was asked about goes no further.
                array_push($signals, ...array_values(array_filter($heard->signals, static fn (Signal $its): bool => in_array($its->company, $companies, true))));
                array_push($gaps, ...$heard->gaps);
                $behind += $heard->behind;
            }

            return new AlertsTold(self::together($signals), $gaps, $silent, $behind);
        });
    }

    /**
     * @param  list<Signal>  $signals
     * @return list<Alert>
     */
    public static function together(array $signals): array
    {
        $group = array_keys($signals);
        $end = static function (int $one) use (&$group): int {
            while ($group[$one] !== $one) {
                $one = $group[$one] = $group[$group[$one]];
            }

            return $one;
        };
        $first = [];

        foreach ($signals as $at => $signal) {
            foreach ([$signal->key(), ...$signal->causes] as $cause) {
                $name = $signal->company.'|'.$cause;
                $other = $first[$name] ??= $at;
                [$one, $two] = [$end($at), $end($other)];
                $group[max($one, $two)] = min($one, $two);
            }
        }

        $matters = [];

        foreach ($signals as $at => $signal) {
            $matters[$end($at)][] = $signal;
        }

        return array_map(static fn (array $its): Alert => new Alert($its), array_values($matters));
    }
}
