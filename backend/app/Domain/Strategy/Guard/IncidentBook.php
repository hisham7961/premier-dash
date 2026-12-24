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
 * worse, or when it comes back after it was over; everything else is written down and disturbs nobody.
 */
final readonly class IncidentBook
{
    public const NEW = 'new';

    public const WORSE = 'worse';

    public const BACK = 'back';

    /** The day it was put off to has come: whoever put it off is reminded. */
    public const DUE = 'due';

    public const SAME = 'same';

    public function __construct(private Diagnosis $diagnosis) {}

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
            $was = $isNew ? null : $incident->severity;
            $digest = hash('sha256', implode('|', array_map(static fn (Finding $one): string => $one->digest(), $findings)));
            $changed = $isNew || $digest !== $incident->digest;
            $isWorse = ! $isNew && Watching::rank($first->severity) < Watching::rank($was);
            $what = $isNew ? self::NEW : $this->whatItIsNow($incident, $isWorse, $guardian, $now);

            // What was closed stands as it was judged, so that worse means worse than that and not than yesterday.
            if ($incident->state === StrategyIncident::CLOSED) {
                $incident->forceFill(['seen_times' => $incident->seen_times + 1, 'last_seen_at' => $now])->save();

                return [$incident, $what];
            }

            $incident->forceFill([
                // It stands here until somebody was told, whatever becomes of the look that found it.
                'news' => $what === self::SAME || ($incident->news === self::DUE && $what !== self::WORSE) ? $incident->news : $what,
                'severity' => $first->severity,
                'urgency' => self::urgency($first),
                'direction' => $first->direction,
                'titled' => $first->titled, 'told' => $first->told,
                'confidence' => $this->diagnosis->confidence($first, $clues, count(array_unique(array_map(static fn (Finding $one): string => $one->question->key, $findings))))->toKept(),
                'diagnosis' => $clues,
                'impact' => array_filter(['of' => $first->question->of, 'key' => $first->subject, 'book' => $first->book, 'figures' => $first->figures], static fn (mixed $one): bool => $one !== null),
                'missing' => self::missing($findings),
                'objective' => Said::of('strategy_guard.guardians.'.$guardian->guardian.'.objective')->toKept(),
                'detectors' => array_values(array_unique([...$incident->detectors ?? [], ...array_map(static fn (Finding $one): string => $one->question->key, $findings)])),
                'digest' => $digest, 'on_day' => $first->days->endDate(), 'data_as_of' => $first->asOf,
                'seen_times' => $incident->seen_times + 1, 'last_seen_at' => $now,
                'profile_version_id' => $who->versionId,
                // Whoever may not see one of the figures behind it does not get the incident with its sentence.
                'needs' => array_values(array_unique(array_merge(...array_map(static fn (Finding $one): array => $one->needs, $findings)))),
                ...($changed ? ['last_changed_at' => $now] : []),
            ])->save();

            if ($changed) {
                $this->keep($incident, $run, $findings);
            }

            $this->write($incident, $what, $was);

            return [$incident, $what];
        });
    }

    /**
     * What was not found any more although it was looked for: it is over, until it is found again.
     *
     * @param  list<string>  $causes  that were asked for in full in this look
     * @param  list<int>  $found  incidents that are still there
     * @param  list<array{cause: string, book: int|null, subject: string|null}>  $open  of what nobody could say whether it is over, null for every one
     */
    public function settle(StrategyGuardian $guardian, array $causes, array $found, array $open = []): int
    {
        $over = StrategyIncident::query()->whateverItNeeds()->where('guardian_id', $guardian->id)->whereIn('cause', $causes)->whereKeyNot($found)
            ->whereIn('state', [StrategyIncident::OPEN, StrategyIncident::TAKEN, StrategyIncident::SNOOZED])
            // Where somebody is at work on it, what came of the work is measured before it is over.
            ->whereDoesntHave('remedies', static fn ($remedies) => $remedies->withoutGlobalScopes()->whereIn('state', ['waiting', 'approved', 'underway', 'done']))
            ->get()
            ->reject(static fn (StrategyIncident $one): bool => array_filter($open, static fn (array $of): bool => $of['cause'] === $one->cause
                && ($of['book'] === null || $of['book'] === $one->book_id) && ($of['subject'] === null || $of['subject'] === $one->subject)) !== []);

        foreach ($over as $incident) {
            $incident->forceFill(['state' => StrategyIncident::SETTLED, 'closed_at' => now(), 'closed_why' => 'not_found_any_more', 'quiet_until' => null, 'news' => null])->save();
            self::step($incident, 'settled');
        }

        return $over->count();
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
    private function whatItIsNow(StrategyIncident $incident, bool $isWorse, StrategyGuardian $guardian, CarbonImmutable $now): string
    {
        $isQuiet = $incident->quiet_until !== null && $incident->quiet_until->isAfter($now);

        if ($incident->state === StrategyIncident::MUTED) {
            return self::SAME;
        }

        if ($incident->state === StrategyIncident::SNOOZED && (! $isQuiet || $isWorse)) {
            $incident->forceFill(['state' => $incident->holder_id === null ? StrategyIncident::OPEN : StrategyIncident::TAKEN, 'quiet_until' => null]);

            return $isWorse ? self::WORSE : self::DUE;
        }

        if ($incident->state === StrategyIncident::CLOSED) {
            // Somebody said it was no alarm, or that they know. The same thing again is not asked again.
            $isDone = in_array($incident->verdict, [StrategyIncident::FALSE_ALARM, StrategyIncident::KNOWN], true);

            if (! $isWorse && ($isQuiet || $isDone)) {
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
            return $isWorse ? self::WORSE : ($wasLately && $incident->told_at !== null ? self::SAME : self::BACK);
        }

        return $isWorse && $incident->state !== StrategyIncident::SNOOZED ? self::WORSE : self::SAME;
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

    private function write(StrategyIncident $incident, string $what, ?string $was): void
    {
        $reopened = $incident->wasChanged('reopened_times');

        match (true) {
            $what === self::NEW => self::step($incident, 'opened'),
            $reopened => self::step($incident, 'reopened'),
            in_array($what, [self::BACK, self::DUE], true) => self::step($incident, 'woke'),
            default => null,
        };

        if ($was !== null && $was !== $incident->severity) {
            self::step($incident, Watching::rank($incident->severity) < Watching::rank($was) ? 'worse' : 'eased', ['was' => self::severitySaid($was), 'now' => self::severitySaid($incident->severity)]);
        }
    }

    /** @param  list<Finding>  $findings */
    private function keep(StrategyIncident $incident, StrategyGuardRun $run, array $findings): void
    {
        $known = $incident->findings()->withoutGlobalScopes()->orderByDesc('id')->limit(20)->get(['detector', 'digest'])->unique('detector')->pluck('digest', 'detector');

        foreach ($findings as $one) {
            if (($known[$one->question->key] ?? null) === $one->digest()) {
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
