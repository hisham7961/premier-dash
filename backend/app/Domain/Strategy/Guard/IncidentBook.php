<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyGuardian;
use App\Models\StrategyGuardRun;
use App\Models\StrategyIncident;
use App\Models\StrategyIncidentStep;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * One incident for one thing, however often it is found and by whatever.
 *
 * What is found again is the same incident with newer figures. It becomes news when it is new, when it got
 * worse, when it comes back after it was over, or when something happened in it that it did not hold yet;
 * everything else is written down and disturbs nobody.
 *
 * Several guardians may see one matter. What each of them saw is a part of its own: the gravest part is what the
 * incident says and whose rights it asks for, and it is over once none of them sees it any more.
 */
final readonly class IncidentBook
{
    public const NEW = 'new';

    public const WORSE = 'worse';

    public const BACK = 'back';

    /** The same matter, and something in it that nobody was told of. */
    public const MORE = 'more';

    /** The day it was put off to has come: whoever put it off is reminded. */
    public const DUE = 'due';

    public const SAME = 'same';

    /** Two parts that read one page tell one move, and seldom on one day. The same figure in as many days is the same move. */
    private const ONE_FIGURE_WITHIN_DAYS = 7;

    /** Where a move has no figure, it is only taken for the same one when both saw it at nearly the same time. */
    private const ONE_MOVE_WITHIN_DAYS = 2;

    /** So many of what is new are named in the history and in the notice. */
    private const NAMED_AT_MOST = 3;

    /** So many times what was judged is not what was judged. */
    private const ANOTHER_FROM = 2;

    /** What is kept of a part beside what the incident itself says. */
    private const OF_THE_PART = ['at' => true, 'digest' => true, 'size' => true, 'judged' => true, 'gone' => true, 'is_whole' => true];

    public function __construct(private Diagnosis $diagnosis, private Questions $questions) {}

    /**
     * @param  list<Finding>  $findings  of one cause, the gravest first
     * @param  list<array<string, mixed>>  $clues
     * @return array{0: StrategyIncident, 1: string} and what it is this time
     */
    public function record(Knowledge $who, StrategyGuardian $guardian, StrategyGuardRun $run, array $findings, array $clues): array
    {
        $first = $findings[0];
        $company = (int) $who->company->id;
        $now = CarbonImmutable::now();

        return DB::transaction(function () use ($who, $guardian, $run, $findings, $clues, $first, $company, $now): array {
            $incident = StrategyIncident::query()->whateverItNeeds()->where('legal_entity_id', $company)->where('key', $first->key($company))->lockForUpdate()->first();
            $isNew = $incident === null;
            $incident ??= new StrategyIncident([
                'legal_entity_id' => $company, 'guardian_id' => $guardian->id, 'guardian' => $guardian->guardian, 'cause' => $first->question->cause,
                'subject' => $first->subject, 'book_id' => $first->bookId, 'key' => $first->key($company), 'state' => StrategyIncident::OPEN,
                'severity' => $first->severity, 'first_severity' => $first->severity, 'opened_at' => $now, 'last_changed_at' => $now, 'seen_times' => 0, 'reopened_times' => 0,
            ]);
            [$events, $more] = self::happened($incident->events, $findings);
            $seen = ($incident->parts ?? [])[$guardian->guardian] ?? [];
            $judged = $seen['judged'] ?? $seen['size'] ?? null;

            // Of what the sources tell of day after day, more of an open matter is that matter. Once it was judged or over it is news.
            if ($first->question->isConnected) {
                $isPast = in_array($incident->state, [StrategyIncident::CLOSED, StrategyIncident::SETTLED], true);
                $hasGrown = $incident->state === StrategyIncident::CLOSED && $first->events === [] && $judged > 0 && $first->size >= $judged * self::ANOTHER_FROM;
                $more = $isPast ? ($hasGrown ? $findings : $more) : [];
                $still = array_column(array_merge(...array_map(static fn (Finding $one): array => $one->events, $findings)), 'id');
                $events = array_values(array_filter($events, static fn (array $one): bool => $isPast || ($one['is_judged'] ?? false) || in_array($one['id'], $still, true) || ! in_array($one['part'], array_map(static fn (Finding $its): string => $its->question->key, $findings), true)));
            }

            $hasMore = ! $isNew && $more !== [];

            // What was judged stays judged. What is new since then is what the incident is about now.
            if ($hasMore && $incident->state === StrategyIncident::CLOSED) {
                [$events] = self::happened(array_map(static fn (array $one): array => [...$one, 'is_judged' => true], $incident->events), $findings);
            }

            $over = array_column(array_filter($events, static fn (array $one): bool => $one['is_judged'] ?? false), 'id');
            $findings = array_values(array_filter($findings, static fn (Finding $one): bool => $one->events === [] || array_diff(array_column($one->events, 'id'), $over) !== [])) ?: $findings;
            $first = $findings[0];
            $was = $isNew ? null : $incident->severity;
            $had = $isNew ? [] : self::partsOf($incident);
            $sawIt = array_keys($had);
            $parts = $this->partsNow($incident, $guardian, $findings, $clues, $now);
            $asBefore = self::ofBefore($parts) === [] ? $incident->as_before ?? self::asBefore($incident, $had, $incident->state === StrategyIncident::SETTLED ? $incident->closed_at : null) : null;
            $gravest = self::gravest($parts, $first->question->owner(), InPart::teller($incident));
            $digest = count($parts) === 1 ? $gravest['digest'] : hash('sha256', implode('|', array_column($parts, 'digest')));
            $changed = $isNew || $digest !== $incident->digest;
            $isWorse = ! $isNew && Watching::rank($gravest['severity']) < Watching::rank($was);
            $what = $isNew ? self::NEW : $this->whatItIsNow($incident, $isWorse, $hasMore, $guardian, $now);

            // What was closed stands as it was judged, so that worse means worse than that and not than yesterday.
            if ($incident->state === StrategyIncident::CLOSED) {
                $parts[$guardian->guardian]['judged'] = $judged ?? $first->size;
                $incident->forceFill(['seen_times' => $incident->seen_times + 1, 'last_seen_at' => $now, 'events' => $events, 'parts' => $parts, 'as_before' => $asBefore])->save();

                return [$incident, $what];
            }

            $incident->forceFill([
                // It stands here until somebody was told, whatever becomes of the look that found it.
                'news' => $what === self::SAME || ($incident->news === self::DUE && ! in_array($what, [self::WORSE, self::MORE], true)) || $incident->news === self::MORE ? $incident->news : $what,
                ...self::told($gravest), 'parts' => $parts, 'as_before' => $asBefore,
                'detectors' => array_values(array_unique([...$incident->detectors ?? [], ...array_map(static fn (Finding $one): string => $one->question->key, $findings)])),
                'digest' => $digest, 'events' => $events,
                'seen_times' => $incident->seen_times + 1, 'last_seen_at' => $now,
                'profile_version_id' => $who->versionId,
                ...($changed ? ['last_changed_at' => $now] : []),
            ])->save();

            if ($changed) {
                $this->keep($incident, $run, $findings);
            }

            $this->write($incident, $what, $was, $hasMore ? $more : []);

            if ($sawIt !== [] && ! in_array($guardian->guardian, $sawIt, true)) {
                self::step($incident, 'part_new', ['guardian' => GuardWords::guardian($guardian->guardian)]);
            }

            return [$incident, $what];
        });
    }

    /**
     * What was not found any more although it was looked for: it is over, until it is found again.
     *
     * @param  list<string>  $causes  that were asked for in full in this look
     * @param  list<int>  $found  incidents that are still there
     * @param  list<array{cause: string, book: int|null, subject: string|null, seen_until?: string|null}>  $open  of what nobody could say whether it is over, null for every
     *                                                                                                            one, and only those not seen since that moment where there is one
     */
    public function settle(StrategyGuardian $guardian, array $causes, array $found, array $open = []): int
    {
        $isLeftOpen = static fn (StrategyIncident $one): bool => array_any($open, static fn (array $of): bool => $of['cause'] === $one->cause
            && ($of['book'] === null || $of['book'] === $one->book_id) && ($of['subject'] === null || $of['subject'] === $one->subject) && (($of['seen_until'] ?? null) === null || $one->last_seen_at->lessThanOrEqualTo(CarbonImmutable::parse($of['seen_until']))));
        $notFound = StrategyIncident::query()->whateverItNeeds()->where('legal_entity_id', $guardian->legal_entity_id)->seenBy($guardian)->whereIn('cause', $causes)->whereKeyNot($found);
        // What was judged and is gone is another time of it when it comes back.
        (Guardians::isConnected($guardian->guardian) ? (clone $notFound)->where('state', StrategyIncident::CLOSED)->whereNotNull('parts')->whereNull('parts->'.$guardian->guardian.'->gone')->get() : collect())->reject($isLeftOpen)
            ->each(static function (StrategyIncident $one) use ($guardian): void {
                $one->forceFill(['parts' => [...$one->parts, $guardian->guardian => [...$one->parts[$guardian->guardian], 'gone' => true]]])->save();
            });

        $over = $notFound
            ->whereIn('state', [StrategyIncident::OPEN, StrategyIncident::TAKEN, StrategyIncident::SNOOZED])
            // Where somebody is at work on it, what came of the work is measured before it is over.
            ->whereDoesntHave('remedies', static fn ($remedies) => $remedies->withoutGlobalScopes()->whereIn('state', ['waiting', 'approved', 'underway', 'done']))
            ->get()
            ->reject($isLeftOpen);

        $settled = 0;

        foreach ($over as $incident) {
            // Another guardian still sees it. One that was turned off or does not ask any more sees nothing, and holds nothing open.
            $left = $this->ofThoseWhoAsk($incident, array_diff_key($incident->parts ?? [], [$guardian->guardian => true]));

            if ($left !== []) {
                $gravest = self::gravest($left, (string) array_key_first($left), InPart::teller($incident));
                $incident->forceFill([...self::told($gravest), 'parts' => $left, 'as_before' => self::ofBefore($left) === [] ? $incident->as_before ?? self::asBefore($incident, self::partsOf($incident), CarbonImmutable::now()) : null, 'digest' => count($left) === 1 ? $gravest['digest'] : hash('sha256', implode('|', array_column($left, 'digest')))])->save();
                self::step($incident, 'part_over', ['guardian' => GuardWords::guardian($guardian->guardian)]);

                continue;
            }

            $incident->forceFill(['state' => StrategyIncident::SETTLED, 'closed_at' => now(), 'closed_why' => 'not_found_any_more', 'quiet_until' => null, 'news' => null])->save();
            self::step($incident, 'settled');
            $settled++;
        }

        return $settled;
    }

    /**
     * What each guardian sees of it now, this one as it was just found.
     *
     * @param  list<Finding>  $findings
     * @param  list<array<string, mixed>>  $clues
     * @return array<string, array<string, mixed>>
     */
    private function partsNow(StrategyIncident $incident, StrategyGuardian $guardian, array $findings, array $clues, CarbonImmutable $now): array
    {
        $first = $findings[0];
        // What is over begins again with whoever found it, and not with what others saw then.
        $others = $incident->state === StrategyIncident::SETTLED ? [] : $this->ofThoseWhoAsk($incident, array_diff_key(self::partsOf($incident), [$guardian->guardian => true]));

        return [...$others, $guardian->guardian => [
            'at' => $now->toIso8601String(), 'severity' => $first->severity, 'digest' => hash('sha256', implode('|', array_map(static fn (Finding $one): string => $one->digest(), $findings))),
            'urgency' => self::urgency($first), 'direction' => $first->direction, 'titled' => $first->titled, 'told' => $first->told,
            'confidence' => $this->diagnosis->confidence($first, $clues, count(array_unique(array_map(static fn (Finding $one): string => $one->question->key, $findings))))->toKept(),
            'diagnosis' => $clues,
            'impact' => array_filter(['of' => $first->question->of, 'key' => $first->subject, 'book' => $first->book, 'figures' => $first->figures], static fn (mixed $one): bool => $one !== null),
            'missing' => self::missing($findings), 'objective' => Said::of('strategy_guard.guardians.'.$guardian->guardian.'.objective')->toKept(),
            'on_day' => $first->days->endDate(), 'data_as_of' => $first->asOf?->toIso8601String(),
            // Whoever may not see one of the figures behind it does not get the incident with its sentence.
            'needs' => array_values(array_unique(array_merge(...array_map(static fn (Finding $one): array => $one->needs, $findings)))),
            'size' => $first->size, 'is_whole' => $first->question->tellsTheWhole,
        ]];
    }

    /** @return array<string, array<string, mixed>> what each guardian saw. A matter from before the parts were kept is one part, that of whoever found it */
    private static function partsOf(StrategyIncident $incident): array
    {
        return $incident->parts ?? ($incident->exists ? [$incident->guardian => [
            'at' => $incident->last_seen_at->toIso8601String(), 'size' => null, 'is_whole' => false,
            'on_day' => $incident->on_day?->toDateString(), 'data_as_of' => $incident->data_as_of?->toIso8601String(),
        ] + $incident->only(['severity', 'digest', 'urgency', 'direction', 'titled', 'told', 'confidence', 'diagnosis', 'impact', 'missing', 'objective', 'needs'])] : []);
    }

    /**
     * @param  array<string, array<string, mixed>>  $parts
     * @return array<string, array<string, mixed>>
     */
    private static function ofBefore(array $parts): array
    {
        return array_filter($parts, static fn (string $by): bool => ! Guardians::isConnected($by), ARRAY_FILTER_USE_KEY);
    }

    /**
     * What the guardians of before last said of a matter only one of a connected area goes on with. A release that knows
     * none but them is told that.
     *
     * @param  array<string, array<string, mixed>>  $parts
     * @param  CarbonImmutable|null  $over  since when none of them sees it, or null where it was open when it was taken over
     * @return array<string, mixed>|null
     */
    private static function asBefore(StrategyIncident $incident, array $parts, ?CarbonImmutable $over): ?array
    {
        if (($theirs = self::ofBefore($parts)) === []) {
            return null;
        }

        $said = self::gravest($theirs, $incident->guardian, null);

        return ['guardian' => array_search($said, $theirs, true), 'digest' => $said['digest'], 'detectors' => $incident->detectors, 'events' => $incident->events]
            + self::told($said)
            + ($over === null ? [] : ['state' => StrategyIncident::SETTLED, 'closed_at' => $over->toIso8601String(), 'closed_why' => 'not_found_any_more', 'quiet_until' => null, 'news' => null]);
    }

    /**
     * Those parts whose guardian is on and still asks about it. What the others saw is of the day they last looked.
     *
     * @param  array<string, array<string, mixed>>  $parts
     * @return array<string, array<string, mixed>>
     */
    private function ofThoseWhoAsk(StrategyIncident $incident, array $parts): array
    {
        return $parts === [] ? [] : array_intersect_key($parts, StrategyGuardian::query()->where('legal_entity_id', $incident->legal_entity_id)->where('is_on', true)->whereIn('guardian', array_keys($parts))->get()
            ->filter(fn (StrategyGuardian $one): bool => in_array($incident->cause, (new Watching($one, $this->questions))->causes(), true))->pluck('guardian', 'guardian')->all());
    }

    /**
     * What the incident says: the gravest part, and among equals that of the guardian whose matter it is, then the one
     * that tells the whole, then the one it was told by until now.
     *
     * @param  non-empty-array<string, array<string, mixed>>  $parts
     * @return array<string, mixed>
     */
    private static function gravest(array $parts, string $owner, ?string $teller): array
    {
        $at = static fn (string $one): array => [Watching::rank($parts[$one]['severity']), $one !== $owner, ! ($parts[$one]['is_whole'] ?? false), $one !== $teller, array_search($one, Guardians::EVERY, true)];
        uksort($parts, static fn (string $one, string $other): int => $at($one) <=> $at($other));

        return $parts[array_key_first($parts)];
    }

    /**
     * @param  array<string, mixed>  $part
     * @return array<string, mixed>
     */
    private static function told(array $part): array
    {
        return array_diff_key($part, self::OF_THE_PART);
    }

    /** @param  array<string, mixed>  $with */
    public static function step(StrategyIncident $incident, string $step, array $with = [], ?User $by = null, ?string $note = null): void
    {
        StrategyIncidentStep::query()->create([
            'legal_entity_id' => $incident->legal_entity_id, 'incident_id' => $incident->id, 'step' => $step,
            'said' => Said::of('strategy_guard.steps.'.$step, $with)->toKept(), 'note' => $note, 'by' => $by?->id, 'needs' => $incident->needs,
        ]);
    }

    public static function severitySaid(string $severity): Said
    {
        return Said::of('strategy_guard.severity.'.$severity);
    }

    /** Turns the state where that is due and says what this is to whoever is told of news. */
    private function whatItIsNow(StrategyIncident $incident, bool $isWorse, bool $hasMore, StrategyGuardian $guardian, CarbonImmutable $now): string
    {
        $isQuiet = $incident->quiet_until !== null && $incident->quiet_until->isAfter($now);

        if ($incident->state === StrategyIncident::MUTED) {
            return self::SAME;
        }

        if ($incident->state === StrategyIncident::SNOOZED && (! $isQuiet || $isWorse || $hasMore)) {
            $incident->forceFill(['state' => $incident->holder_id === null ? StrategyIncident::OPEN : StrategyIncident::TAKEN, 'quiet_until' => null]);

            return $hasMore ? self::MORE : ($isWorse ? self::WORSE : self::DUE);
        }

        if ($incident->state === StrategyIncident::CLOSED) {
            // Somebody said it was no alarm, or that they know. The same thing again is not asked again, and what they never saw is.
            // What was gone for longer than the quiet days and is there again is another time of it.
            $wasGone = ($incident->parts ?? []) !== [] && array_all($incident->parts, static fn (array $one): bool => $one['gone'] ?? false) && $incident->last_seen_at->addDays($guardian->quiet_days)->isBefore($now);
            $isDone = ! $wasGone && in_array($incident->verdict, StrategyIncident::DISMISSED, true);

            if (! $isWorse && ! $hasMore && ($isQuiet || $isDone)) {
                return self::SAME;
            }
        }

        if (in_array($incident->state, [StrategyIncident::CLOSED, StrategyIncident::SETTLED], true)) {
            $wasLately = $incident->state === StrategyIncident::SETTLED && $incident->closed_at?->addDays($guardian->quiet_days)->isAfter($now);
            $incident->forceFill([
                'state' => StrategyIncident::OPEN, 'reopened_times' => $incident->reopened_times + 1, 'closed_at' => null, 'closed_why' => null, 'closed_by' => null,
                'quiet_until' => null, 'escalated_at' => null, ...self::judgedAfresh($incident),
            ]);

            // What comes and goes around its limit is opened again and told once.
            return $hasMore ? self::MORE : ($isWorse ? self::WORSE : ($wasLately && $incident->told_at !== null ? self::SAME : self::BACK));
        }

        return $hasMore ? self::MORE : ($isWorse && $incident->state !== StrategyIncident::SNOOZED ? self::WORSE : self::SAME);
    }

    /**
     * One that is open again was judged by nobody. What was said of it before still teaches the guardian something.
     *
     * @return array<string, mixed>
     */
    public static function judgedAfresh(StrategyIncident $incident): array
    {
        return ['verdict' => null, 'verdict_by' => null, 'verdict_at' => null, 'judged_before' => $incident->verdict === null ? $incident->judged_before
            : [...$incident->judged_before, ['verdict' => $incident->verdict, 'at' => $incident->verdict_at?->toIso8601String(), 'by' => $incident->verdict_by, 'detectors' => $incident->detectors]]];
    }

    /**
     * What this matter holds by now, and what of the findings it did not hold yet.
     *
     * @param  list<array{id: string, part: string, on: string|null, came_to: string|null, is_judged?: bool}>  $held
     * @param  list<Finding>  $findings
     * @return array{list<array{id: string, part: string, on: string|null, came_to: string|null, is_judged?: bool}>, list<Finding>}
     */
    private static function happened(array $held, array $findings): array
    {
        [$events, $more] = [$held, []];

        foreach ($findings as $one) {
            $isMore = false;

            foreach ($one->events as $its) {
                if (in_array($its['id'], array_column($events, 'id'), true)) {
                    continue;
                }

                // Whoever judged the one judged the other: it is one move that two parts saw.
                $twin = array_find($held, static fn (array $other): bool => self::isOneMove($other, $its));
                $events[] = $twin === null ? $its : [...$its, 'is_judged' => $twin['is_judged'] ?? false];
                $isMore = $isMore || $twin === null;
            }

            if ($isMore) {
                $more[] = $one;
            }
        }

        return [$events, $more];
    }

    /**
     * @param  array{id: string, part: string, on: string|null, came_to: string|null}  $one
     * @param  array{id: string, part: string, on: string|null, came_to: string|null}  $other
     */
    private static function isOneMove(array $one, array $other): bool
    {
        if ($one['part'] === $other['part'] || $one['on'] === null || $other['on'] === null) {
            return false;
        }

        $days = abs(CarbonImmutable::parse($one['on'])->diffInDays(CarbonImmutable::parse($other['on'])));

        if ($one['came_to'] === null || $other['came_to'] === null) {
            return $days <= self::ONE_MOVE_WITHIN_DAYS;
        }

        [[$much, $currency], [$muchToo, $currencyToo]] = array_map(static fn (string $came): array => explode(' ', $came, 2), [$one['came_to'], $other['came_to']]);

        return $days <= self::ONE_FIGURE_WITHIN_DAYS && $currency === $currencyToo && bccomp($much, $muchToo, 6) === 0;
    }

    /** @param  list<Finding>  $more  what it did not hold before */
    private function write(StrategyIncident $incident, string $what, ?string $was, array $more): void
    {
        $reopened = $incident->wasChanged('reopened_times');

        match (true) {
            $what === self::NEW => self::step($incident, 'opened'),
            $reopened => self::step($incident, 'reopened'),
            in_array($what, [self::BACK, self::DUE], true) => self::step($incident, 'woke'),
            default => null,
        };

        if ($more !== []) {
            $titles = array_values(array_unique(array_map(static fn (Finding $one): array => $one->titled, $more), SORT_REGULAR));
            $named = static fn (string $locale, string $between): string => implode($between, array_column(array_slice($titles, 0, self::NAMED_AT_MOST), $locale)).(count($titles) > self::NAMED_AT_MOST ? ' (+'.(count($titles) - self::NAMED_AT_MOST).')' : '');
            self::step($incident, self::MORE, ['what' => ['en' => $named('en', '; '), 'ar' => $named('ar', '؛ ')]]);
        }

        if ($was !== null && $was !== $incident->severity) {
            self::step($incident, Watching::rank($incident->severity) < Watching::rank($was) ? 'worse' : 'eased', ['was' => self::severitySaid($was), 'now' => self::severitySaid($incident->severity)]);
        }
    }

    /** @param  list<Finding>  $findings */
    private function keep(StrategyIncident $incident, StrategyGuardRun $run, array $findings): void
    {
        $known = $incident->findings()->withoutGlobalScopes()->orderByDesc('id')->limit(100)->get(['detector', 'digest']);
        [$known, $kept] = [$known->unique('detector')->pluck('digest', 'detector'), $known->pluck('digest')->all()];

        foreach ($findings as $one) {
            // One question that tells several things of one matter keeps each of them once.
            if (($known[$one->question->key] ?? null) === $one->digest() || ($one->events !== [] && in_array($one->digest(), $kept, true))) {
                continue;
            }

            $incident->findings()->create([
                'legal_entity_id' => $incident->legal_entity_id, 'run_id' => $run->id, 'detector' => $one->question->key, 'engine' => $one->question->engine ?? $one->question->key,
                'severity' => $one->severity, 'direction' => $one->direction, 'titled' => $one->titled, 'told' => $one->told, 'method' => $one->method, 'look_at' => $one->lookAt,
                'figures' => $one->figures, 'limits' => $one->limits, 'limitations' => $one->limitations, 'confidence' => $incident->confidence,
                'days_from' => $one->days->startDate(), 'days_to' => $one->days->endDate(), 'data_as_of' => $one->asOf, 'digest' => $one->digest(), 'needs' => $one->needs,
            ]);
        }
    }

    private static function urgency(Finding $finding): string
    {
        return match (true) {
            Watching::rank($finding->severity) <= 1 => 'now',
            $finding->question->isAChance || $finding->severity === 'low' => 'later',
            default => 'soon',
        };
    }

    /**
     * @param  list<Finding>  $findings
     * @return list<array{en: string, ar: string}>
     */
    private static function missing(array $findings): array
    {
        return array_values(array_unique(array_merge(...array_map(static fn (Finding $one): array => $one->limitations, $findings)), SORT_REGULAR));
    }
}
