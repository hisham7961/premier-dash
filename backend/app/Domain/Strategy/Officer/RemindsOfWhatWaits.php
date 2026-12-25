<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Officer;

use App\Domain\Access\EntityClock;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Strategy\Center\Inbox;
use App\Domain\Strategy\Center\InboxEntry;
use App\Domain\Strategy\Center\InTurn;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\Notification;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Once a day whoever hears of the officer is reminded of what waits for them longer than the mandate allows.
 *
 * Each person is told of what they may see themselves, as their inbox has it, and only how much it is: the page
 * says the rest to whoever may still open it. What they put off until a day is left alone until then. The same
 * matter is told again when as many days have passed once more, and not before. In the quiet hours nobody is
 * told, and the first look after them does it.
 */
final readonly class RemindsOfWhatWaits implements TakesATurn
{
    public const NAME = 'strategy.officer.remind';

    public function __construct(
        private Inbox $inbox,
        private Mandates $mandates,
        private EntityClock $clock,
        private InTurn $inTurn,
        private NotificationDispatcher $dispatcher,
    ) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function queue(): string
    {
        return 'strategy';
    }

    public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
    {
        return $this->mandates->of((int) $company->id)->terms->isQuietAt($now) ? null : $now->toDateString();
    }

    public function take(Turn $turn): TurnTold
    {
        $company = $turn->company;
        $now = CarbonImmutable::now($this->clock->zoneOf($company)['zone']);
        $terms = $this->mandates->of((int) $company->id)->terms;

        if ($terms->isQuietAt($now)) {
            return new TurnTold(TurnTold::REFUSED, couldNot: [Said::of('strategy_cso.turn.quiet')]);
        }

        [$told, $missed] = [0, false];

        foreach (Mandates::whoHears((int) $company->id, $terms) as $person) {
            if (! $turn->hasTimeLeft()) {
                return new TurnTold(TurnTold::PARTLY, couldNot: [Said::of('strategy_cso.turn.no_time')]);
            }

            [$late, $isNew, $hasMore, $isWhole] = $this->late($company, $person, $now->toDateString(), $terms->limits['remind_after_days']);
            $missed = $missed || ! $isWhole;
            $told += $isNew ? $this->tell($company, $person, $late, $now->toDateString(), $hasMore, $isWhole) : 0;
        }

        return new TurnTold(
            match (true) {
                $missed => TurnTold::PARTLY,
                $told > 0 => TurnTold::DONE,
                default => TurnTold::NOTHING,
            },
            $told > 0 ? [Said::of('strategy_cso.turn.reminded')] : [],
            $missed ? [Said::of('strategy_cso.turn.not_all_asked')] : [],
            ['reminded' => $told],
        );
    }

    /**
     * How much waits for one person longer than it should, as they see it themselves.
     *
     * @return array{0: int, 1: bool, 2: bool, 3: bool} whether any of it became late since they were last told, whether others wait
     *                                                  behind any of it that were not counted, and whether every part answered
     */
    private function late(LegalEntity $company, User $person, string $today, int $after): array
    {
        $last = Notification::query()->where('user_id', $person->id)->where('type', NotificationTypes::STRATEGY_REMINDER)->where('legal_entity_id', $company->id)->max('created_at');
        $last = $last === null ? null : CarbonImmutable::parse($last)->setTimezone($this->clock->zoneOf($company)['zone'])->toDateString();

        return $this->inTurn->in($company, $person, function () use ($company, $person, $today, $after, $last): array {
            $told = $this->inbox->of($company, $person);
            [$late, $isNew, $hasMore] = [0, false, false];

            foreach ($told['entries'] as $one) {
                $day = $one->isTheirs && $one->putOffUntil === null ? self::becameLateOn($one, $today, $after) : null;
                $late += $day === null ? 0 : 1;
                $isNew = $isNew || ($day !== null && ($last === null || $day > $last));
                $hasMore = $hasMore || ($day !== null && $one->moreBehind !== []);
            }

            return [$late, $isNew, $hasMore, $told['could_not_say'] === 0];
        });
    }

    /** The last day on which this became due to be told: the day after its own, or each time so many days have passed. */
    private static function becameLateOn(InboxEntry $one, string $today, int $after): ?string
    {
        $since = CarbonImmutable::parse(substr($one->first->since, 0, 10));
        $times = intdiv(max(0, (int) $since->diffInDays(CarbonImmutable::parse($today), false)), $after);
        $days = array_filter([
            $times > 0 ? $since->addDays($times * $after)->toDateString() : null,
            $one->dueOn !== null && $one->dueOn < $today ? CarbonImmutable::parse($one->dueOn)->addDay()->toDateString() : null,
        ]);

        return $days === [] ? null : max($days);
    }

    private function tell(LegalEntity $company, User $person, int $late, string $today, bool $hasMore, bool $isWhole): int
    {
        $before = $this->dispatcher->outcomes();
        $in = static fn (string $line, string $language): string => trans_choice('strategy_cso.notice.'.$line, $late, ['count' => (string) $late], $language);
        $this->dispatcher->dispatch(new Candidate(
            type: NotificationTypes::STRATEGY_REMINDER, companyId: null,
            dedupeKey: 'strategy_reminder:'.$company->id.':'.$person->id.':'.$today, severity: 'info',
            title: $in($hasMore ? 'title_more' : 'title', 'en'), titleAr: $in($hasMore ? 'title_more' : 'title', 'ar'), body: $in($isWhole ? 'body' : 'body_not_all', 'en'), bodyAr: $in($isWhole ? 'body' : 'body_not_all', 'ar'),
            deepLink: OfficerPages::officer((int) $company->id), onlyForUserId: (int) $person->id, ageExempt: true, announceOnFirstRun: true, legalEntityId: (int) $company->id,
        ), new DetectionWindow(null, now()->toImmutable()));

        return ($this->dispatcher->outcomes()['created'] ?? 0) > ($before['created'] ?? 0) ? 1 : 0;
    }
}
