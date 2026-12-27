<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Access\Permissions;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyGuardian;
use App\Models\StrategyIncident;

/**
 * Who hears of an incident, and how often.
 *
 * News is told once, to people who may see the company and every figure the incident rests on. More than a
 * few at a time are one notice that says how many.
 */
final readonly class Telling
{
    /** More than this at a time become one notice. */
    private const ONE_BY_ONE = 3;

    private const SAYS = [Severity::CRITICAL => 'danger', Severity::HIGH => 'danger', Severity::MEDIUM => 'warning', Severity::LOW => 'info'];

    public function __construct(private NotificationDispatcher $dispatcher, private Questions $questions) {}

    /**
     * What stands as news on the open incidents of a company. It is read from them and not from the look that
     * found it, so that a look which was cut off leaves nothing untold.
     *
     * @return int how many notices were written up
     */
    public function news(Knowledge $who): int
    {
        $guardians = StrategyGuardian::query()->where('legal_entity_id', $who->company->id)->get()->keyBy('id');
        $owed = StrategyIncident::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->whereNotNull('news')->whereIn('state', StrategyIncident::LIVE)->orderBy('id')->get()
            ->sortBy(static fn (StrategyIncident $one): int => Watching::rank($one->severity));
        $groups = [];
        $told = 0;

        foreach ($owed as $incident) {
            $guardian = $guardians->get($incident->guardian_id);

            if ($guardian === null) {
                continue;
            }

            $isNews = self::isNews($incident, $guardian);
            $isForAll = $isNews && (new Watching($guardian, $this->questions))->tells($incident->severity);
            $wasPutOff = $incident->news === IncidentBook::DUE ? self::whoPutItOff($incident) : null;

            // Whoever named the day is reminded on it, whether or not the others are told again.
            if ($wasPutOff !== null && ! ($isForAll && ($guardian->told_to === [] || in_array($wasPutOff['by'], $guardian->told_to, true)))) {
                $reached = $this->tell($who, $incident->needs, self::alone($incident, $wasPutOff['until']), $wasPutOff['by']);
                $told += $reached;

                if ($reached > 0 && ! $isForAll) {
                    self::wasTold([$incident]);

                    continue;
                }

                $isForAll = $isForAll || $reached === 0;
            }

            if (! $isForAll) {
                // It came back within the quiet days. What is only smaller than this guardian tells of stays news.
                if (! $isNews) {
                    $incident->forceFill(['news' => null])->save();
                }

                continue;
            }

            $needs = $incident->needs;
            sort($needs);
            $groups[json_encode([$needs, $guardian->told_to], JSON_THROW_ON_ERROR)][] = $incident;
        }

        foreach ($groups as $key => $incidents) {
            $to = json_decode((string) $key, true, 8, JSON_THROW_ON_ERROR)[1];
            $candidates = count($incidents) > self::ONE_BY_ONE ? [[self::together($who, $incidents), $incidents]]
                : array_map(static fn (StrategyIncident $one): array => [self::alone($one, $one->news === IncidentBook::DUE ? self::whoPutItOff($one)['until'] ?? null : null), [$one]], $incidents);

            foreach ($candidates as [$given, $of]) {
                $reached = array_sum(array_map(fn (?int $person): int => $this->tell($who, $of[0]->needs, $given, $person), $to === [] ? [null] : $to));

                // The people it was meant for have left or may not see it any more: then it is for everybody who may.
                $reached = $reached > 0 || $to === [] ? $reached : $this->tell($who, $of[0]->needs, $given, null);

                if ($reached > 0) {
                    self::wasTold($of);
                    $told += $reached;
                }
            }
        }

        return $told;
    }

    /**
     * What nobody took is told once more, to whoever runs the center for that company or to those who were named for it.
     *
     * @param  list<int>  $people
     * @param  int  $more  how many other incidents may belong to it
     */
    public function nobodyTookIt(Knowledge $who, StrategyIncident $incident, array $people = [], int $more = 0): int
    {
        $last = LastSeen::in((int) $incident->legal_entity_id);
        $told = $last->said($incident);
        // What nobody can see now is told as what was last known, in its headline too.
        $line = 'strategy_guard.notice.'.($last->isSeen($incident) ? 'nobody_took' : 'nobody_took_last_known');
        $given = [
            'dedupeKey' => "strategy_incident:{$incident->id}:{$incident->reopened_times}:unattended", 'severity' => 'danger', 'level' => 2,
            'title' => (string) __($line, ['title' => $incident->titled['en']], 'en'),
            'titleAr' => (string) __($line, ['title' => $incident->titled['ar']], 'ar'),
            'body' => $told['en'].($more === 0 ? '' : ' '.__('strategy_guard.notice.with_others', ['count' => $more], 'en')),
            'bodyAr' => $told['ar'].($more === 0 ? '' : ' '.__('strategy_guard.notice.with_others', ['count' => $more], 'ar')), 'deepLink' => GuardPages::incident($incident),
        ];
        $reached = array_sum(array_map(fn (int $person): int => $this->tell($who, $incident->needs, $given, $person), $people));

        return $reached > 0 ? $reached : $this->tell($who, [...$incident->needs, Permissions::STRATEGY_ADMINISTER], $given, null);
    }

    /** Whoever has a remedy in hand hears that its day went by. */
    public function isLate(Knowledge $who, StrategyIncident $incident, int $remedy, string $way, int $person): void
    {
        $in = static fn (string $locale): string => (string) __('strategy_guard.notice.late', ['way' => __("strategy_guard.ways.{$way}.name", [], $locale)], $locale);
        $this->tell($who, $incident->needs, [
            'dedupeKey' => "strategy_remedy:{$remedy}:late", 'severity' => 'warning', 'title' => $in('en'), 'titleAr' => $in('ar'),
            'body' => $incident->titled['en'], 'bodyAr' => $incident->titled['ar'], 'deepLink' => GuardPages::incident($incident),
        ], $person);
    }

    /** It is new, it is worse than what was told, or it came back after the quiet days of its guardian, or something happened that was not told. */
    private static function isNews(StrategyIncident $incident, StrategyGuardian $guardian): bool
    {
        return $incident->told_at === null
            || $incident->news === IncidentBook::MORE
            || ($incident->told_severity !== null && Watching::rank($incident->severity) < Watching::rank($incident->told_severity))
            || $incident->told_at->addDays($guardian->quiet_days)->isPast();
    }

    /** @return array{by: int, until: string}|null who put it off last, and to which day */
    private static function whoPutItOff(StrategyIncident $incident): ?array
    {
        $step = $incident->steps()->withoutGlobalScopes()->where('step', 'snoozed')->orderByDesc('id')->first();

        return $step?->by === null ? null : ['by' => (int) $step->by, 'until' => (string) $step->said['with']['until']];
    }

    /** @param  list<StrategyIncident>  $incidents */
    private static function wasTold(array $incidents): void
    {
        foreach ($incidents as $one) {
            $one->forceFill(['told_at' => now(), 'told_severity' => $one->severity, 'news' => null])->save();
        }
    }

    /**
     * @param  string|null  $putOffTo  the day somebody put it off to, where that day is why it is told
     * @return array<string, mixed>
     */
    private static function alone(StrategyIncident $incident, ?string $putOffTo = null): array
    {
        $isMore = $incident->news === IncidentBook::MORE;
        // The headline is the gravest of it. What is new about it is named beside that.
        $more = $isMore ? $incident->steps()->withoutGlobalScopes()->where('step', IncidentBook::MORE)->orderByDesc('id')->first() : null;
        $body = $more === null ? LastSeen::in((int) $incident->legal_entity_id)->said($incident) : ['en' => Said::fromKept($more->said)->in('en'), 'ar' => Said::fromKept($more->said)->in('ar')];

        return [
            'dedupeKey' => "strategy_incident:{$incident->id}:{$incident->reopened_times}:{$incident->severity}".($putOffTo === null ? '' : ':due:'.$putOffTo).($isMore ? ':more:'.count($incident->events) : ''), 'severity' => self::SAYS[$incident->severity],
            'title' => $incident->titled['en'], 'titleAr' => $incident->titled['ar'], 'body' => $body['en'], 'bodyAr' => $body['ar'],
            'deepLink' => GuardPages::incident($incident),
        ];
    }

    /**
     * @param  list<StrategyIncident>  $incidents
     * @return array<string, mixed>
     */
    private static function together(Knowledge $who, array $incidents): array
    {
        $ids = array_map(static fn (StrategyIncident $one): int => (int) $one->id, $incidents);
        sort($ids);
        $worst = $incidents[0]->severity;

        foreach ($incidents as $one) {
            $worst = Watching::rank($one->severity) < Watching::rank($worst) ? $one->severity : $worst;
        }

        $say = static fn (string $line, string $locale): string => (string) __('strategy_guard.notice.'.$line, [
            'count' => (string) count($ids), 'titles' => implode($locale === 'ar' ? '؛ ' : '; ', array_map(static fn (StrategyIncident $one): string => $one->titled[$locale], array_slice($incidents, 0, self::ONE_BY_ONE))),
        ], $locale);

        return [
            'dedupeKey' => 'strategy_incidents:'.$who->company->id.':'.hash('sha256', implode(',', $ids).now()->toDateString()), 'severity' => self::SAYS[$worst],
            'title' => $say('several', 'en'), 'titleAr' => $say('several', 'ar'), 'body' => $say('several_body', 'en'), 'bodyAr' => $say('several_body', 'ar'),
            'deepLink' => GuardPages::incidents($who),
        ];
    }

    /**
     * @param  list<string>  $needs
     * @param  array<string, mixed>  $given
     * @return int how many people it reached
     */
    private function tell(Knowledge $who, array $needs, array $given, ?int $person): int
    {
        $before = $this->dispatcher->outcomes();
        $this->dispatcher->dispatch(new Candidate(...[
            'type' => NotificationTypes::STRATEGY_INCIDENT, 'companyId' => null, 'legalEntityId' => (int) $who->company->id,
            'alsoRequires' => array_values(array_unique($needs)), 'onlyForUserId' => $person, 'ageExempt' => true, 'announceOnFirstRun' => true, ...$given,
        ]), new DetectionWindow(null, now()->toImmutable()));
        $after = $this->dispatcher->outcomes();

        // Somebody who has the notice already was reached as well.
        return (int) array_sum(array_map(static fn (string $one): int => ($after[$one] ?? 0) - ($before[$one] ?? 0), ['created', 'duplicate']));
    }
}
