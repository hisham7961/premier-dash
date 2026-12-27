<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Agreements;

use Carbon\CarbonImmutable;

/** Days that are counted together: a month, a quarter, a year, or as long as something holds. */
final readonly class Stretch
{
    /** @param  bool  $isCut  what was agreed begins or ends inside it, so that not all of its days are counted */
    public function __construct(public string $from, public string $to, public bool $isCut, public bool $isOver) {}

    /**
     * Those that touch the days asked about, each whole: a year is counted from its first day, also where only May was asked.
     *
     * @return list<self>
     */
    public static function of(Bargain $its, string $from, string $to, string $today): array
    {
        $last = min($to, $its->to ?? '9999-12-31');
        $first = max($from, $its->from);

        if ($first > $last) {
            return [];
        }

        if ($its->by === Bargain::BY_ORDER) {
            return [new self($first, $last, false, $last < $today)];
        }

        if ($its->by === Bargain::BY_TERM) {
            // Without a last day there is no whole: it is counted up to today, and never over.
            return [new self($its->from, $its->to ?? max($its->from, $today), false, $its->to !== null && $its->to < $today)];
        }

        $stretches = [];
        $months = ['month' => 1, 'quarter' => 3, 'year' => 12][$its->by];
        $begin = CarbonImmutable::parse($its->yearOfAgreement ? $its->from : match ($its->by) {
            'month' => substr($first, 0, 7).'-01',
            'quarter' => CarbonImmutable::parse($first)->startOfQuarter()->toDateString(),
            default => substr($first, 0, 4).'-01-01',
        });

        for ($nth = 0; ; $nth++) {
            // Counted from the first day each time: a stretch that began on the 31st does not lose days on its way.
            $at = $begin->addMonthsNoOverflow($nth * $months)->toDateString();
            $end = $begin->addMonthsNoOverflow(($nth + 1) * $months)->subDay()->toDateString();

            if ($at > $last) {
                return $stretches;
            }

            if ($end >= $first) {
                $stretches[] = new self(max($at, $its->from), min($end, $its->to ?? $end), $at < $its->from || ($its->to !== null && $its->to < $end), min($end, $its->to ?? $end) < $today);
            }
        }
    }
}
