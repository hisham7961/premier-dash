<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf;

use App\Domain\Intelligence\Response\Channel;
use App\Domain\Intelligence\Response\ResponseTold;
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
        $learned = $this->weeks->learnedOf($ask, $by, array_map(static fn (int|string $key): string => substr((string) $key, 1), array_keys($in->parts)));
        $weeks = Number::of((string) $ask->days->days())->over(7);
        $channels = [];

        foreach ($in->parts as $key => $part) {
            // What it gets now is what was spent, not what the scenario supposes. One the facts do not know gets nothing yet.
            $was = Number::of($part['values']['spend']['was'] ?? '0');
            $channels[] = new Channel((string) $key, $part['name'], $was->over($weeks), ($learned[substr((string) $key, 1)] ?? null)?->curve, self::seen($learned[substr((string) $key, 1)] ?? null), self::bound($bounds[$key]['least'] ?? null), self::bound($bounds[$key]['most'] ?? null));
        }

        $over = $in->number('weeks');
        $sum = Number::sum(array_map(static fn (int|string $key): Number => $in->of((string) $key, 'spend'), array_keys($in->parts)));
        $cash = $in->number('cash')->isKnown() ? $in->number('cash')->minus($in->number('beside'))->atLeast(0) : null;
        $most = $in->number('stock_orders')->times($in->number('order_value'));
        $told = ScalingAdvice::of($channels, $in->number('margin'), ($cash === null ? $sum : $sum->atMost($cash))->over($over), $most->isKnown() ? $most->over($over) : null);
        $number = static fn (?Number $one): ?string => $one?->told(Kept::PLACES);

        return [
            'version' => ScalingAdvice::VERSION, 'why' => $told->why, 'stopped_by' => $told->stoppedBy, 'more_least' => $number($told->moreLeast), 'more_most' => $number($told->moreMost),
            'channels' => array_map(static fn (array $one): array => array_map(static fn (mixed $its): mixed => $its instanceof Number ? $its->told(Kept::PLACES) : $its, $one), $told->channels),
        ];
    }

    private static function seen(?ResponseTold $told): ?Number
    {
        return $told?->seenMost === null ? null : Number::of($told->seenMost);
    }

    private static function bound(?string $value): ?Number
    {
        return $value === null ? null : Number::of($value);
    }
}
