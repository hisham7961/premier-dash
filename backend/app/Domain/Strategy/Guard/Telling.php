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
     * @param  list<array{incident: StrategyIncident, what: string}>  $news
     * @return int how many notices were written up
     */
    public function news(Knowledge $who, array $news): int
    {
        $guardians = StrategyGuardian::query()->where('legal_entity_id', $who->company->id)->get()->keyBy('id');
        $groups = [];

        foreach ($news as $one) {
            $incident = $one['incident'];
            $guardian = $guardians->get($incident->guardian_id);

            if ($guardian === null || ! in_array($incident->state, StrategyIncident::LIVE, true) || ! (new Watching($guardian, $this->questions))->tells($incident->severity)
                || ! self::isNews($incident, $guardian, $one['what'])) {
                continue;
            }

            $needs = $incident->needs;
            sort($needs);
            $groups[json_encode([$needs, $guardian->told_to], JSON_THROW_ON_ERROR)][] = $incident;
        }

        $told = 0;

        foreach ($groups as $key => $incidents) {
            $to = json_decode((string) $key, true, 8, JSON_THROW_ON_ERROR)[1];
            $candidates = count($incidents) > self::ONE_BY_ONE ? [self::together($who, $incidents)] : array_map(static fn (StrategyIncident $one): array => self::alone($one), $incidents);

            foreach ($candidates as $given) {
                foreach ($to === [] ? [null] : $to as $person) {
                    $this->tell($who, $incidents[0]->needs, $given, $person);
                    $told++;
                }
            }

            StrategyIncident::query()->whateverItNeeds()->whereKey(array_map(static fn (StrategyIncident $one): int => (int) $one->id, $incidents))->get()
                ->each(static fn (StrategyIncident $one) => $one->forceFill(['told_at' => now(), 'told_severity' => $one->severity])->save());
        }

        return $told;
    }

    /** What nobody took is told once more, to whoever runs the center for that company. */
    public function nobodyTookIt(Knowledge $who, StrategyIncident $incident): void
    {
        $this->tell($who, [...$incident->needs, Permissions::STRATEGY_ADMINISTER], [
            'dedupeKey' => "strategy_incident:{$incident->id}:{$incident->reopened_times}:unattended", 'severity' => 'danger', 'level' => 2,
            'title' => (string) __('strategy_guard.notice.nobody_took', ['title' => $incident->titled['en']], 'en'),
            'titleAr' => (string) __('strategy_guard.notice.nobody_took', ['title' => $incident->titled['ar']], 'ar'),
            'body' => $incident->told['en'], 'bodyAr' => $incident->told['ar'], 'deepLink' => GuardPages::incident($incident),
        ], null);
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

    /** It is new, it is worse than what was told, or it came back after the quiet days of its guardian. */
    private static function isNews(StrategyIncident $incident, StrategyGuardian $guardian, string $what): bool
    {
        return $incident->told_at === null
            || ($incident->told_severity !== null && Watching::rank($incident->severity) < Watching::rank($incident->told_severity))
            || ($what !== IncidentBook::SAME && $incident->told_at->addDays($guardian->quiet_days)->isPast());
    }

    /** @return array<string, mixed> */
    private static function alone(StrategyIncident $incident): array
    {
        return [
            'dedupeKey' => "strategy_incident:{$incident->id}:{$incident->reopened_times}:{$incident->severity}", 'severity' => self::SAYS[$incident->severity],
            'title' => $incident->titled['en'], 'titleAr' => $incident->titled['ar'], 'body' => $incident->told['en'], 'bodyAr' => $incident->told['ar'],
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
     */
    private function tell(Knowledge $who, array $needs, array $given, ?int $person): void
    {
        $this->dispatcher->dispatch(new Candidate(...[
            'type' => NotificationTypes::STRATEGY_INCIDENT, 'companyId' => null, 'legalEntityId' => (int) $who->company->id,
            'alsoRequires' => array_values(array_unique($needs)), 'onlyForUserId' => $person, 'ageExempt' => true, 'announceOnFirstRun' => true, ...$given,
        ]), new DetectionWindow(null, now()->toImmutable()));
    }
}
