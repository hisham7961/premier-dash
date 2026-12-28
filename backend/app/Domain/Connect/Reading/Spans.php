<?php

declare(strict_types=1);

namespace App\Domain\Connect\Reading;

use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Manifest\Blanks;
use App\Domain\Connect\Manifest\Reads;
use App\Domain\Fabric\Contracts\Taking;
use Carbon\CarbonImmutable;

/**
 * Into which parts the time that is wanted falls, for a provider that answers only so many days at once. What reaches
 * further back than the provider keeps is refused and not cut: whoever asked would take the rest for empty.
 */
final class Spans
{
    /** One question answered within so many seconds is taken for one look at the list. */
    private const AT_ONE_MOMENT = 10;

    /** The mark a provider gave the last time, for one that tells what is new since then. */
    public readonly string|int|null $mark;

    /** @var list<OneSpan> */
    private array $spans;

    private readonly bool $asksOnce;

    public function __construct(private readonly Reads $reads, Wanted $wanted, private readonly string $zone)
    {
        // A comparison concludes from what is not there, so it has to know what left its place meanwhile.
        $this->asksOnce = $wanted->mode !== Taking::RECONCILE || $wanted->days !== null || ! isset($reads->pages['sorted_by']) || ! in_array('until', Blanks::in([$reads->ask->path, $reads->ask->query, $reads->ask->body]), true);
        $mark = $wanted->cursor['mark'] ?? null;
        $this->mark = is_string($mark) || is_int($mark) ? $mark : null;
        $this->spans = $this->of($wanted, CarbonImmutable::now());
    }

    /** @return list<OneSpan> */
    public function all(): array
    {
        return $this->spans;
    }

    /**
     * The span taken up again further on, for a list in the order in which its things changed. One that changes while the
     * pages are turned goes to the end, and by the number of a page each that stood behind it would be passed over.
     *
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $reaches  the first moment of the page and the one to go on from
     */
    public function onward(OneSpan $span, array $reaches, int $pages, ?string $before): ?OneSpan
    {
        $words = $this->words($reaches[1], $span->to ?? $reaches[1], isDays: false);

        // Written as this provider wants it, the new beginning has to leave something behind, or the same page would come again.
        return $words['since'] === $this->words($reaches[0], $reaches[0], isDays: false)['since'] || $words['since'] === ($span->words['since'] ?? null)
            ? null : new OneSpan($reaches[1], $span->to, $span->until, ['until' => $span->words['until'] ?? $words['until']] + $words, null, $pages, 0, $before);
    }

    /** What changed while the pages were read, for a question that has an end: a thing that changed after it is in none of them. */
    public function meanwhile(OneSpan $last, int $asked): ?OneSpan
    {
        $now = $this->latest(CarbonImmutable::now());

        return $this->asksOnce || $last->until === null || $now->lessThanOrEqualTo($last->until) || ($asked < 2 && $last->until->diffInSeconds($now, true) < self::AT_ONE_MOMENT)
            ? null : new OneSpan($last->until, $now, $now, $this->words($last->until, $now, isDays: false));
    }

    /** Some answer only about what is some minutes old. What is younger is asked for the next time. */
    private function latest(CarbonImmutable $now): CarbonImmutable
    {
        return $now->subMinutes((int) ($this->reads->by['settles_minutes'] ?? 0));
    }

    /** @return array<string, int> */
    private static function parts(string $of, CarbonImmutable $day): array
    {
        return ["{$of}_year" => $day->year, "{$of}_month" => $day->month, "{$of}_day" => $day->day];
    }

    /** @return list<OneSpan> */
    private function of(Wanted $wanted, CarbonImmutable $now): array
    {
        $kind = $this->reads->by['kind'] ?? 'none';
        $kept = $wanted->cursor !== null && ! isset($wanted->cursor['mark']) ? $wanted->cursor : [];

        if (! in_array($kind, ['changed', 'day'], true)) {
            return [new OneSpan(null, null, null, [], $kept['at'] ?? null, (int) ($kept['pages'] ?? 0), (int) ($kept['rows'] ?? 0), $kept['before'] ?? null, $kept['of'] ?? null, $kept['after'] ?? null)];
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
            default => $isDays ? $now : $this->latest($now),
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
            $spans[] = new OneSpan($begins, $ends, $until, $this->words($begins, $ends, $isDays), ...($isFirst ? [$kept['at'] ?? null, (int) ($kept['pages'] ?? 0), (int) ($kept['rows'] ?? 0), $kept['before'] ?? null, $kept['of'] ?? null, $kept['after'] ?? null] : []));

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

        return self::parts('since', $from->setTimezone($this->zone)) + self::parts('until', $end->setTimezone($this->zone)) + ['since' => Reader::moment($from, $as, $this->zone), 'until' => Reader::moment($end, $as, $this->zone), 'day' => Reader::moment($from, $as === 'iso' || $as === 'unix' || $as === 'ms' ? 'day' : $as, $this->zone)];
    }
}
