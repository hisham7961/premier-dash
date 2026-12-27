<?php

declare(strict_types=1);

namespace App\Domain\Connect\Reading;

use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Manifest\Reads;
use Carbon\CarbonImmutable;

/**
 * Into which parts the time that is wanted falls, for a provider that answers only so many days at once. What reaches
 * further back than the provider keeps is refused and not cut: whoever asked would take the rest for empty.
 */
final class Spans
{
    /** The mark a provider gave the last time, for one that tells what is new since then. */
    public readonly string|int|null $mark;

    /** @var list<OneSpan> */
    private array $spans;

    public function __construct(private readonly Reads $reads, Wanted $wanted, private readonly string $zone)
    {
        $mark = $wanted->cursor['mark'] ?? null;
        $this->mark = is_string($mark) || is_int($mark) ? $mark : null;
        $this->spans = $this->of($wanted, CarbonImmutable::now());
    }

    /** @return list<OneSpan> */
    public function all(): array
    {
        return $this->spans;
    }

    /** @return list<OneSpan> */
    private function of(Wanted $wanted, CarbonImmutable $now): array
    {
        $kind = $this->reads->by['kind'] ?? 'none';
        $kept = $wanted->cursor !== null && ! isset($wanted->cursor['mark']) ? $wanted->cursor : [];

        if (! in_array($kind, ['changed', 'day'], true)) {
            return [new OneSpan(null, null, null, [], $kept['at'] ?? null, (int) ($kept['pages'] ?? 0), (int) ($kept['rows'] ?? 0), $kept['before'] ?? null)];
        }

        $isDays = $kind === 'day';
        $oldest = $now->setTimezone($this->zone)->startOfDay()->subDays($this->reads->daysBack);
        $from = match (true) {
            isset($kept['from']) => CarbonImmutable::parse($kept['from']),
            $wanted->days !== null => CarbonImmutable::parse($wanted->days->from->format('Y-m-d'), $this->zone),
            $wanted->since !== null => $isDays
                ? $wanted->since->setTimezone($this->zone)->startOfDay()->subDays((int) ($this->reads->by['overlap_days'] ?? 1))
                : $wanted->since->subMinutes((int) ($this->reads->by['overlap_minutes'] ?? 10)),
            default => $oldest,
        };
        $until = match (true) {
            isset($kept['until']) => CarbonImmutable::parse($kept['until']),
            $wanted->days !== null => CarbonImmutable::parse($wanted->days->to->format('Y-m-d'), $this->zone)->endOfDay(),
            default => $now,
        };

        if (! isset($kept['from']) && $from->lessThan($oldest)) {
            // What is only a little older because of the overlap begins where the provider does.
            $from = $wanted->days === null && ($wanted->since === null || $wanted->since->greaterThanOrEqualTo($oldest)) ? $oldest : throw new Refused(Refused::NOT_ASKED, 'before_its_history');
        }

        $spans = [];
        $begins = $isDays ? $from->setTimezone($this->zone)->startOfDay() : $from;
        $most = $this->reads->daysAtOnce;

        while ($begins->lessThanOrEqualTo($until) && count($spans) < 20_000) {
            $ends = match ($most) {
                null => $until,
                Reads::A_MONTH => $begins->setTimezone($this->zone)->endOfMonth(),
                default => $begins->setTimezone($this->zone)->addDays($most)->subSecond(),
            };
            $ends = $ends->greaterThan($until) ? $until : $ends;
            $isFirst = $spans === [];
            $spans[] = new OneSpan($begins, $ends, $until, $this->words($begins, $ends, $isDays), ...($isFirst ? [$kept['at'] ?? null, (int) ($kept['pages'] ?? 0), (int) ($kept['rows'] ?? 0), $kept['before'] ?? null] : []));

            if ($most === null) {
                break;
            }

            $begins = $isDays && $most !== Reads::A_MONTH ? $begins->addDays($most) : $ends->addSecond()->startOfSecond();
        }

        return $spans === [] ? throw new Refused(Refused::NOT_ASKED, 'nothing_to_ask') : $spans;
    }

    /** @return array<string, scalar> */
    private function words(CarbonImmutable $from, CarbonImmutable $to, bool $isDays): array
    {
        $as = (string) ($this->reads->by['as'] ?? ($isDays ? 'day' : 'iso'));
        // Some take the day after the last one as the end.
        $end = ($this->reads->by['until'] ?? 'inside') === 'after' ? ($isDays ? $to->setTimezone($this->zone)->addDay()->startOfDay() : $to->addSecond()) : $to;

        return ['since' => Reader::moment($from, $as, $this->zone), 'until' => Reader::moment($end, $as, $this->zone), 'day' => Reader::moment($from, $as === 'iso' || $as === 'unix' || $as === 'ms' ? 'day' : $as, $this->zone)];
    }
}
