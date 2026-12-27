<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf;

use App\Domain\Intelligence\Response\Channel;
use App\Domain\Intelligence\Response\ScalingAdvice;
use App\Domain\Intelligence\WhatIf\Models\Number;
use App\Domain\Intelligence\WhatIf\Models\Supposed;

/** Where the amount of a scenario of advertising would bring most, inside what a person allows, what lies in the stores and what may be spent. */
final readonly class Advice
{
    public function __construct(private WeeksOfAdvertising $weeks) {}

    /**
     * @param  array<string, array{least?: ?string, most?: ?string}>  $bounds  what a person set for a week, by the part
     * @return array<string, mixed> as it is kept
     */
    public function of(Asked $ask, Supposed $in, array $bounds): array
    {
        $by = ($ask->of['by'] ?? 'source') === 'campaign' ? 'campaign' : 'source';
        // One a person adds has no weeks to learn from.
        $known = array_filter($in->parts, static fn (array $one): bool => ($one['values']['spend']['was'] ?? null) !== null);
        $learned = $this->weeks->learnedOf($ask, $by, array_map(static fn (int|string $key): string => substr((string) $key, 1), array_keys($known)));
        // Of as many weeks as the ground was asked for, and not of those the scenario supposes.
        $weeks = Number::of($in->whole['weeks']['was'] ?? null, 'weeks');
        $channels = [];
        $most = $in->number('stock_orders')->times($in->number('order_value'))->over($in->number('weeks'));
        // The stock also serves what is sold without them: once, and with it what those bring whose effect nobody knows.
        $most = $in->number('anyway')->isKnown() ? $most->minus($in->number('anyway')) : $most;

        foreach ($in->parts as $key => $part) {
            // What it gets now is what was spent, not what the scenario supposes. One the facts do not know gets nothing yet.
            $was = Number::of($part['values']['spend']['was'] ?? '0');
            $told = $learned[substr((string) $key, 1)] ?? null;
            $channels[] = new Channel((string) $key, $part['name'], $was->over($weeks), $told?->curve, self::bound($told?->seenMost), self::bound($bounds[$key]['least'] ?? null), self::bound($bounds[$key]['most'] ?? null), self::bound($told?->seenLeast));
            $brings = $was->over($weeks)->times($in->of((string) $key, 'return'));
            $most = $told?->curve === null && $brings->isKnown() ? $most->minus($brings) : $most;
        }

        $over = $in->number('weeks');
        $sum = Number::sum(array_map(static fn (int|string $key): Number => $in->of((string) $key, 'spend'), array_keys($in->parts)));
        $cash = $in->number('cash')->isKnown() ? $in->number('cash')->minus($in->number('beside'))->atLeast(0) : null;
        $told = ScalingAdvice::of($channels, $in->number('margin'), ($cash === null ? $sum : $sum->atMost($cash))->over($over), $most->isKnown() ? $most->atLeast(0) : null);
        $number = static fn (?Number $one): ?string => $one?->told(Kept::PLACES);

        return [
            'version' => ScalingAdvice::VERSION, 'why' => $told->why, 'stopped_by' => $told->stoppedBy, 'more_least' => $number($told->moreLeast), 'more_most' => $number($told->moreMost),
            'channels' => array_map(static fn (array $one): array => array_map(static fn (mixed $its): mixed => $its instanceof Number ? $its->told(Kept::PLACES) : $its, $one), $told->channels),
        ];
    }

    private static function bound(?string $value): ?Number
    {
        return $value === null ? null : Number::of($value);
    }
}
