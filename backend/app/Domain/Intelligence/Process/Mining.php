<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Process;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use LogicException;

/**
 * Which ways the cases of a process really took, out of what was told of their steps.
 *
 * No step is ever put in. What came without a time, twice or in another order than it happened is counted and told. A
 * case that began before anything was read, or is open at the end of the span, is told as cut off: how long it took is
 * not known, and the time it has been seen is no time it took.
 *
 * One case is held at a time, and of all of them numbers alone: a million steps fit.
 */
final class Mining
{
    /** Between two steps in a key: no name of a step holds it. */
    private const THEN = "\x1F";

    /** So many ways are kept by name. What is past them is one line with its number. */
    public const WAYS_KEPT = 60;

    /** A line of a way longer than this ends with how many steps more there were. */
    private const STEPS_KEPT = 40;

    /** So many things that are true of some cases are laid beside the others: each is one bit of a number. */
    private const TRAITS_KEPT = 60;

    /** @var array<string, int> */
    private array $events = ['taken' => 0, 'doubled' => 0, 'untimed' => 0, 'reordered' => 0, 'same_moment' => 0, 'of_a_day' => 0];

    /** @var array<string, int> */
    private array $cases = ['all' => 0, 'ended' => 0, 'ended_here' => 0, 'exited' => 0, 'open' => 0, 'end_unknown' => 0, 'cut_start' => 0, 'end_alone' => 0, 'began_before' => 0, 'untimed' => 0, 'before' => 0, 'with_cost' => 0];

    /** @var list<int> how long each whole one took */
    private array $done = [];

    /** @var array<string, list<int>> what each took, by the month it was done in */
    private array $byMonth = [];

    /** @var list<int> the same on days people work */
    private array $doneWorking = [];

    /** @var list<int> how long each open one has been open */
    private array $stillOpen = [];

    /** @var array<string, array{number: int, times: list<int>, ended: int}> */
    private array $variants = [];

    /** @var array<string, array{number: int, cases: int, cost: array<string, string>, queue: list<int>}> */
    private array $activities = [];

    /** @var array<string, array{number: int, times: list<int>, working: list<int>, of_a_day: bool, is_back: bool}> */
    private array $ways = [];

    /** @var array<int, array{kept: int, late: int, open_late: int, open: int, not_known: int, times: list<int>}> */
    private array $agreed = [];

    /** @var array<string, array{number: int, steps: list<int>}> */
    private array $teams = [];

    /** @var array<string, array<string, int>> */
    private array $strays = ['skipped' => [], 'strange' => [], 'out_of_place' => []];

    private int $judged = 0;

    private int $asMeant = 0;

    private int $backCases = 0;

    private int $isRough = 0;

    /** Cases that came to their end in the span and were not given up. */
    private int $through = 0;

    /** @var array{told: int, judged: int, right: int} cases of which it would be known that a step was done again, those of them that came to an end or were, and those that were not */
    private array $again = ['told' => 0, 'judged' => 0, 'right' => 0];

    /** @var array<string, array{amount: string, cases: int}> */
    private array $costs = [];

    /** @var array<string, array{amount: string, cases: int}> the same of those alone that were finished in the span */
    private array $costsOfFinished = [];

    /** @var array<string, int> the bit of each trait */
    private array $traits = [];

    /** @var list<array{int, int}> how long, and what was true of it */
    private array $marked = [];

    /** @var list<list<string>> */
    private readonly array $ends;

    private readonly bool $knowsEnds;

    /**
     * @param  int  $from  the span, its end not in it
     * @param  int|(Closure(string): ?int)|null  $since  when the source began to tell, or by the case where several tell: what is older cannot have been seen
     */
    private function __construct(private readonly Template $template, private readonly DaysOff $off, private readonly int $from, private readonly int $to, private readonly int|Closure|null $since)
    {
        $this->ends = $template->endsSeen();
        $this->knowsEnds = $this->ends !== [] || array_diff($template->exits, $template->unseen) !== [];
    }

    /**
     * @param  iterable<Event>  $events  all of one case together, in the order they were told, up to the end of the span
     */
    public static function of(iterable $events, Template $template, DaysOff $off, int $from, int $to, int|Closure|null $since = null): Mined
    {
        $mining = new self($template, $off, $from, $to, $since);
        [$case, $its, $seen, $isLater] = [null, [], [], false];

        foreach ($events as $event) {
            if ($event->case !== $case) {
                $its === [] || $mining->take($its, $isLater);
                isset($seen[$event->case]) && throw new LogicException('The steps of a case were not told together.');
                [$case, $its, $isLater] = [$event->case, [], false];
                $seen[$case] = true;
            }

            if ($event->at === null || $event->at < $to) {
                $its[] = $event;
            } else {
                $isLater = true;
            }
        }

        $its === [] || $mining->take($its, $isLater);

        return $mining->told();
    }

    /**
     * @param  non-empty-list<Event>  $told
     * @param  bool  $isLater  something of it happened after the span: with nothing before that, it began later
     */
    private function take(array $told, bool $isLater): void
    {
        if ($isLater && array_all($told, static fn (Event $one): bool => $one->at === null)) {
            return;
        }

        $noted = ['taken' => count($told), 'doubled' => 0, 'untimed' => 0, 'reordered' => 0, 'same_moment' => 0, 'of_a_day' => 0];
        [$steps, $last, $isRough] = [[], null, false];

        foreach ($told as $one) {
            if ($one->at === null) {
                $noted['untimed']++;

                continue;
            }

            $key = $one->activity.'|'.$one->at;

            if (isset($steps[$key])) {
                $noted['doubled']++;

                continue;
            }

            $last !== null && $one->at < $last && $noted['reordered']++;
            $last = max($last ?? $one->at, $one->at);
            $steps[$key] = $one;
            $one->isOfADay && $noted['of_a_day']++;
        }

        $path = $this->inOrder(array_values($steps), $noted['same_moment']);
        $end = $path === [] ? null : $this->endOf($path);

        if ($path === []) {
            $this->cases['untimed']++;
            $this->note($noted);

            return;
        }

        $newest = $path[count($path) - 1]->at;

        // Done before the span, or silent since before it and nobody knows whether it was done: not of this span.
        if ($newest < $this->from && ($end !== null || ! $this->canEnd($told))) {
            $this->cases['before']++;

            return;
        }

        $this->note($noted);
        $this->cases['all']++;
        $began = $path[0]->at;
        $isEndAlone = ! $this->isCut($path[0]) && $this->isEndAlone($path);
        $isCut = $isEndAlone || $this->isCut($path[0]);
        $isExit = $end !== null && $end['is_exit'];
        $state = match (true) {
            $end !== null => 'ended',
            $this->canEnd($told) => 'open',
            default => 'end_unknown',
        };
        $this->cases[$state]++;
        $isCut && $this->cases[$isEndAlone ? 'end_alone' : 'cut_start']++;
        $began < $this->from && $this->cases['began_before']++;
        $isExit && $this->cases['exited']++;
        // One that was done before the span and in which something happened since is of the span, and its time is of the one before.
        $isHere = $end !== null && $end['at'] >= $this->from;
        $isHere && $this->cases['ended_here']++;
        $isHere && ! $isExit && $this->through++;
        $took = null;

        if ($isHere && ! $isExit && ! $isCut) {
            $took = $end['at'] - $began;
            $this->done[] = $took;
            $this->byMonth[(new DateTimeImmutable('@'.$end['at']))->setTimezone(new DateTimeZone($this->off->zone))->format('Y-m-01')][] = $took;
            ($working = $this->off->working($began, $end['at'])) === null || $this->doneWorking[] = $working;
            array_any($path, static fn (Event $one): bool => $one->isOfADay) && $this->isRough++;
        } elseif ($state === 'open' && ! $isCut) {
            $this->stillOpen[] = $this->to - $began;
        }

        $this->variant($path, $state === 'ended', $took);
        // A failure of which nobody knows the hour is one all the same.
        $hasFailed = array_any($told, fn (Event $one): bool => $one->at === null && in_array($one->activity, $this->template->fails, true));
        [$wentBack, $strays] = [$this->walk($path, $state === 'open', $hasFailed), $this->strays($path, $end, $isCut)];
        $this->againOf($told, $wentBack, $state === 'open' || $isExit);
        $this->agreedOn($path, $end, $isCut, $state === 'open');
        $this->paid($path, $isHere && ! $isExit && ! $isCut);
        $took === null || $this->marks($path, $took, $wentBack, $strays);
    }

    /** @param  array<string, int>  $noted */
    private function note(array $noted): void
    {
        foreach ($noted as $what => $number) {
            $this->events[$what] += $number;
        }
    }

    /**
     * By the time they happened. Of two in one moment, and of a step of which only the day is known, the usual order of the
     * process decides, and that is counted.
     *
     * @param  list<Event>  $steps
     * @return list<Event>
     */
    private function inOrder(array $steps, int &$same): array
    {
        $place = fn (Event $one): int => $this->template->places[$one->activity] ?? PHP_INT_MAX;
        $exact = array_values(array_filter($steps, static fn (Event $one): bool => ! $one->isOfADay));
        usort($exact, static fn (Event $one, Event $other): int => [$one->at, $place($one), $one->activity] <=> [$other->at, $place($other), $other->activity]);

        for ($i = 1; $i < count($exact); $i++) {
            $exact[$i]->at === $exact[$i - 1]->at && $same++;
        }

        $days = array_values(array_filter($steps, static fn (Event $one): bool => $one->isOfADay));

        if ($days === []) {
            return $exact;
        }

        usort($days, static fn (Event $one, Event $other): int => [$one->at, $place($one), $one->activity] <=> [$other->at, $place($other), $other->activity]);

        foreach ($days as $day) {
            $at = count($exact);

            foreach ($exact as $i => $one) {
                // A later day, or the same one and a step that usually comes after it.
                if ($one->at >= $day->at + 86_400 || ($one->at >= $day->at && $place($one) > $place($day))) {
                    $at = $i;

                    break;
                }
            }

            array_splice($exact, $at, 0, [$day]);
        }

        return $exact;
    }

    /** @param  list<Event>  $told */
    private function canEnd(array $told): bool
    {
        return $this->knowsEnds || $this->template->tellsEnd || array_any($told, static fn (Event $one): bool => $one->isEnd !== null);
    }

    /**
     * The first moment by which everything of one of its ends had been seen.
     *
     * @param  list<Event>  $path
     * @return array{at: int, is_exit: bool}|null
     */
    private function endOf(array $path): ?array
    {
        [$first, $isGoingOn] = [[], array_any($path, static fn (Event $one): bool => $one->isStillGoing)];

        foreach ($path as $one) {
            $first[$one->activity] ??= $one->at;

            if (in_array($one->activity, $this->template->exits, true)) {
                return ['at' => $one->at, 'is_exit' => true];
            }

            if ($one->isEnd === true || ! $isGoingOn && array_any($this->ends, static fn (array $end): bool => array_all($end, static fn (string $step): bool => isset($first[$step])))) {
                return ['at' => max($one->at, $path[0]->at), 'is_exit' => false];
            }
        }

        return null;
    }

    /** Nobody saw how it began: its first step is none a case begins with, or it stands at the very edge of what was read. */
    private function isCut(Event $first): bool
    {
        $starts = array_diff($this->template->starts, $this->template->unseen);

        if ($starts !== []) {
            return ! in_array($first->activity, $starts, true);
        }

        $since = $this->since instanceof Closure ? ($this->since)($first->case) : $this->since;

        return $since !== null && $first->at < $since + 86_400;
    }

    /**
     * Told from its end on: where nobody said what a case begins with, and the first that is known of one is that it was done,
     * it did not take no time, but nobody saw when it began.
     *
     * @param  non-empty-list<Event>  $path
     */
    private function isEndAlone(array $path): bool
    {
        return array_diff($this->template->starts, $this->template->unseen) === [] && (! isset($path[1]) || $path[1]->at > $path[0]->at) && $this->endOf([$path[0]]) !== null;
    }

    /** @param  list<Event>  $path */
    private function variant(array $path, bool $isEnded, ?int $took): void
    {
        $steps = array_map(static fn (Event $one): string => $one->activity, array_slice($path, 0, self::STEPS_KEPT));
        $more = count($path) - count($steps);
        $key = implode(self::THEN, $steps).($more > 0 ? self::THEN.'+'.$more : '');
        $this->variants[$key] ??= ['number' => 0, 'times' => [], 'ended' => 0];
        $this->variants[$key]['number']++;
        $isEnded && $this->variants[$key]['ended']++;
        $took === null || $this->variants[$key]['times'][] = $took;
    }

    /**
     * What passed between two steps that followed each other, and what an open case waits after.
     *
     * @param  list<Event>  $path
     * @param  bool  $wentBack  whether that something was done again is known already
     * @return bool whether something was done again
     */
    private function walk(array $path, bool $isOpen, bool $wentBack): bool
    {
        [$seen, $before] = [[], null];

        foreach ($path as $one) {
            $this->activities[$one->activity] ??= ['number' => 0, 'cases' => 0, 'cost' => [], 'queue' => []];
            $this->activities[$one->activity]['number']++;
            isset($seen[$one->activity]) || $this->activities[$one->activity]['cases']++;

            if ($before !== null) {
                $isBack = isset($seen[$one->activity]) && ! in_array($one->activity, $this->template->repeats, true) || in_array($one->activity, $this->template->fails, true);
                $key = $before->activity.self::THEN.$one->activity.($isBack ? self::THEN : '');
                $this->ways[$key] ??= ['number' => 0, 'times' => [], 'working' => [], 'of_a_day' => false, 'is_back' => $isBack];
                $passed = max(0, $one->at - $before->at);
                $this->ways[$key]['number']++;
                $this->ways[$key]['times'][] = $passed;
                ($working = $this->off->working($before->at, max($before->at, $one->at))) === null || $this->ways[$key]['working'][] = $working;
                $this->ways[$key]['of_a_day'] = $this->ways[$key]['of_a_day'] || $one->isOfADay || $before->isOfADay;
                $wentBack = $wentBack || $isBack;
            }

            if ($one->team !== null) {
                $this->teams[$one->team] ??= ['number' => 0, 'steps' => []];
                $this->teams[$one->team]['number']++;
                $before === null || $this->teams[$one->team]['steps'][] = max(0, $one->at - $before->at);
            }

            $seen[$one->activity] = true;
            $before = $one;
        }

        $wentBack && $this->backCases++;
        $isOpen && $before !== null && $this->activities[$before->activity]['queue'][] = $this->to - $before->at;

        return $wentBack;
    }

    /**
     * Whether everything of the case was right the first time, where whoever tells it would have said if not. Of one that is
     * under way, or was given up, only that something failed is known.
     *
     * @param  non-empty-list<Event>  $told
     */
    private function againOf(array $told, bool $wentBack, bool $isUnfinished): void
    {
        if (! $wentBack && ! array_all($told, static fn (Event $one): bool => $one->showsAgain)) {
            return;
        }

        $this->again['told']++;
        $wentBack || ! $isUnfinished && $this->again['right']++;
        ($wentBack || ! $isUnfinished) && $this->again['judged']++;
    }

    /**
     * How a case differs from how the process is meant. What nobody could see is not missed, and one that ended early or whose
     * beginning nobody saw is not asked for the steps it did not come to.
     *
     * @param  list<Event>  $path
     * @param  array{at: int, is_exit: bool}|null  $end
     * @return list<string>
     */
    private function strays(array $path, ?array $end, bool $isCut): array
    {
        if ($this->template->steps === [] || $end === null || $isCut) {
            return [];
        }

        $first = [];

        foreach ($path as $at => $one) {
            $first[$one->activity] ??= $at;
        }

        $strays = array_map(static fn (string $one): string => 'strange:'.$one, array_keys(array_diff_key($first, $this->template->places)));

        if (! $end['is_exit']) {
            $strays = [...$strays, ...array_map(static fn (string $one): string => 'skipped:'.$one, array_values(array_filter($this->template->required(), static fn (string $one): bool => ! isset($first[$one]))))];
        }

        $highest = -1;

        foreach (array_keys($first) as $activity) {
            $place = $this->template->places[$activity] ?? null;

            if ($place === null || in_array($activity, [...$this->template->loose, ...$this->template->exits, ...$this->template->fails], true)) {
                continue;
            }

            $place < $highest && $strays[] = 'out_of_place:'.$activity;
            $highest = max($highest, $place);
        }

        $this->judged++;
        $strays === [] && $this->asMeant++;

        foreach ($strays as $one) {
            [$kind, $activity] = explode(':', $one, 2);
            $this->strays[$kind][$activity] = ($this->strays[$kind][$activity] ?? 0) + 1;
        }

        return $strays;
    }

    /**
     * Each agreed time, by what was agreed and nothing else. An open case is late once it is past it, and before that it is
     * neither late nor in time.
     *
     * @param  list<Event>  $path
     * @param  array{at: int, is_exit: bool}|null  $end
     */
    private function agreedOn(array $path, ?array $end, bool $isCut, bool $isOpen): void
    {
        foreach ($this->template->agreed as $i => $one) {
            $this->agreed[$i] ??= ['kept' => 0, 'late' => 0, 'open_late' => 0, 'open' => 0, 'not_known' => 0, 'times' => []];
            $begins = $one['from'] === Template::WHOLE ? ($isCut ? null : $path[0]) : array_find($path, static fn (Event $step): bool => $step->activity === $one['from']);

            if ($begins === null || $end !== null && $end['is_exit'] && $one['to'] === Template::WHOLE) {
                continue;
            }

            $until = $one['to'] === Template::WHOLE ? $end['at'] ?? null : array_find($path, static fn (Event $step): bool => $step->activity === $one['to'] && $step->at >= $begins->at)?->at;

            if ($until === null && ! $isOpen) {
                continue;
            }

            $passed = $one['in'] === Template::WORKING_HOURS ? $this->off->working($begins->at, $until ?? $this->to) : ($until ?? $this->to) - $begins->at;

            if ($passed === null) {
                $this->agreed[$i]['not_known']++;

                continue;
            }

            $isIn = bccomp((string) $passed, bcmul($one['hours'], '3600', 4), 4) <= 0;
            $this->agreed[$i][$until === null ? ($isIn ? 'open' : 'open_late') : ($isIn ? 'kept' : 'late')]++;
            $until === null || $this->agreed[$i]['times'][] = $passed;
        }
    }

    /** @param  list<Event>  $path */
    private function paid(array $path, bool $isFinished): void
    {
        $its = [];

        foreach ($path as $one) {
            if ($one->cost === null || $one->currency === null) {
                continue;
            }

            $its[$one->currency] = bcadd($its[$one->currency] ?? '0', $one->cost, 6);
            $this->activities[$one->activity]['cost'][$one->currency] = bcadd($this->activities[$one->activity]['cost'][$one->currency] ?? '0', $one->cost, 6);
        }

        $its === [] || $this->cases['with_cost']++;

        foreach ($its as $currency => $amount) {
            $this->costs[$currency] = ['amount' => bcadd($this->costs[$currency]['amount'] ?? '0', $amount, 6), 'cases' => ($this->costs[$currency]['cases'] ?? 0) + 1];
            // What one under way has cost so far is not what a finished one costs, nor is the end of one whose beginning nobody saw.
            $isFinished && $this->costsOfFinished[$currency] = ['amount' => bcadd($this->costsOfFinished[$currency]['amount'] ?? '0', $amount, 6), 'cases' => ($this->costsOfFinished[$currency]['cases'] ?? 0) + 1];
        }
    }

    /**
     * What is true of a case beside how long it took. Which team had it is not among it: whoever is told what the others took
     * is told what a team took that is too small to be shown.
     *
     * @param  list<Event>  $path
     * @param  list<string>  $strays
     */
    private function marks(array $path, int $took, bool $wentBack, array $strays): void
    {
        $has = $wentBack ? ['back'] : [];

        foreach ($path as $one) {
            array_push($has, ...$one->traits);
        }

        $marks = 0;

        foreach (array_unique([...$has, ...$strays]) as $trait) {
            if (! isset($this->traits[$trait])) {
                if (count($this->traits) >= self::TRAITS_KEPT) {
                    continue;
                }

                $this->traits[$trait] = count($this->traits);
            }

            $marks |= 1 << $this->traits[$trait];
        }

        $this->marked[] = [$took, $marks];
    }

    /** @return list<array{month: string, number: int, median: int}> */
    private function months(): array
    {
        ksort($this->byMonth);

        return array_map(static fn (string $month, array $took): array => ['month' => $month, 'number' => count($took), 'median' => Middle::of($took)], array_keys($this->byMonth), $this->byMonth);
    }

    private function told(): Mined
    {
        uksort($this->variants, fn (string $one, string $other): int => [$this->variants[$other]['number'], $this->variants[$other]['ended'], $one] <=> [$this->variants[$one]['number'], $this->variants[$one]['ended'], $other]);
        $kept = array_slice($this->variants, 0, self::WAYS_KEPT, true);
        $whole = array_filter($this->teams, fn (string $one): bool => $this->template->mayShow($one), ARRAY_FILTER_USE_KEY);

        return new Mined([
            'events' => $this->events,
            'cases' => $this->cases,
            'through' => $this->through,
            'months' => $this->months(),
            'time' => [
                'number' => count($this->done), 'median' => Middle::of($this->done), 'most' => Middle::mostlyUnder($this->done), 'shortest' => $this->done === [] ? null : min($this->done), 'longest' => $this->done === [] ? null : max($this->done),
                'working' => count($this->doneWorking) === count($this->done) ? Middle::of($this->doneWorking) : null, 'with_the_open' => Middle::withTheOpen($this->done, $this->stillOpen),
                'open_number' => count($this->stillOpen), 'open_median' => Middle::of($this->stillOpen), 'open_longest' => $this->stillOpen === [] ? null : max($this->stillOpen), 'of_a_day' => $this->isRough,
            ],
            'variants' => array_map(static fn (string $path, array $one): array => ['path' => explode(self::THEN, $path), 'number' => $one['number'], 'ended' => $one['ended'], 'measured' => count($one['times']), 'median' => Middle::of($one['times'])], array_keys($kept), $kept),
            'other_variants' => ['ways' => count($this->variants) - count($kept), 'number' => array_sum(array_column(array_slice($this->variants, self::WAYS_KEPT, null, true), 'number'))],
            'activities' => array_map(static fn (string $key, array $one): array => ['key' => $key, 'number' => $one['number'], 'cases' => $one['cases'], 'cost' => $one['cost'], 'waiting' => count($one['queue']), 'waiting_median' => Middle::of($one['queue']), 'waiting_longest' => $one['queue'] === [] ? null : max($one['queue'])], array_keys($this->activities), $this->activities),
            'ways' => $this->waysTold(),
            'agreed' => array_map(fn (int $i, array $one): array => ['from' => $this->template->agreed[$i]['from'], 'to' => $this->template->agreed[$i]['to'], 'hours' => $this->template->agreed[$i]['hours'], 'in' => $this->template->agreed[$i]['in'], ...array_diff_key($one, ['times' => 0]), 'median' => Middle::of($one['times'])], array_keys($this->agreed), $this->agreed),
            'back' => $this->backCases,
            'again' => $this->again,
            'meant' => ['is_known' => $this->template->steps !== [], 'judged' => $this->judged, 'as_meant' => $this->asMeant, ...$this->strays],
            'unseen' => $this->template->unseen,
            'costs' => $this->costs,
            'costs_of_finished' => $this->costsOfFinished,
            'teams' => array_map(static fn (string $key, array $one): array => ['key' => $key, 'number' => $one['number'], 'median' => Middle::of($one['steps'])], array_keys($whole), $whole),
            'teams_not_shown' => count($this->teams) - count($whole),
            'people_not_shown' => array_sum(array_map(fn (string|int $one): int => $this->template->teams[$one] ?? 0, array_keys(array_diff_key($this->teams, $whole)))),
            'suspects' => Causes::among($this->marked, array_flip($this->traits)),
        ]);
    }

    /** @return list<array<string, mixed>> the ones most time passes on first */
    private function waysTold(): array
    {
        $ways = [];

        foreach ($this->ways as $key => $one) {
            [$from, $to] = explode(self::THEN, rtrim($key, self::THEN), 2);
            $ways[] = [
                'from' => $from, 'to' => $to, 'number' => $one['number'], 'median' => Middle::of($one['times']), 'most' => Middle::mostlyUnder($one['times']), 'working' => count($one['working']) === $one['number'] ? Middle::of($one['working']) : null,
                'total' => array_sum($one['times']), 'of_a_day' => $one['of_a_day'], 'is_back' => $one['is_back'], 'is' => $this->template->is[$from.'>'.$to] ?? null, 'is_planned' => $one['is_back'] && $this->template->places !== [] ? false : $this->isPlanned($from, $to),
            ];
        }

        usort($ways, static fn (array $one, array $other): int => [$other['total'], $other['number'], $one['from'], $one['to']] <=> [$one['total'], $one['number'], $other['from'], $other['to']]);

        return $ways;
    }

    /** Whether the process is meant to go on like that, or null where nobody said how it is meant. */
    private function isPlanned(string $from, string $to): ?bool
    {
        $places = $this->template->places;

        if ($places === []) {
            return null;
        }

        if (! isset($places[$from], $places[$to])) {
            return false;
        }

        if (array_intersect([$from, $to], [...$this->template->loose, ...$this->template->exits]) !== []) {
            return true;
        }

        $between = array_slice($this->template->steps, $places[$from] + 1, max(0, $places[$to] - $places[$from] - 1));

        return $places[$to] > $places[$from] && array_diff($between, $this->template->loose, $this->template->exits, $this->template->optional, $this->template->fails, $this->template->unseen) === [];
    }
}
