<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Access\AdviserAssignments;
use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\Engagement;
use App\Domain\Access\EngagementInForce;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use App\Domain\Notifications\Channels\ChannelRegistry;
use App\Domain\Notifications\Channels\Channels;
use App\Domain\Notifications\Channels\DeliveryAttempt;
use App\Domain\Notifications\Channels\DeliveryLog;
use App\Domain\Support\PeriodName;
use App\Domain\Support\Redactor;
use App\Jobs\SendNoticeByChannel;
use App\Jobs\SendPushNotification;
use App\Models\Notification;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Turns a detected event into notifications for the people entitled to hear about it.
 *
 * The permission check here is the same one the dashboard uses, so an alert can never tell
 * somebody a figure their own screen would refuse to show them — a notification is a channel
 * out of the application, and it is held to the application's own authorisation rules.
 *
 * Nothing in this class decides *what* happened; detectors do that. This decides who, and
 * whether, and records the result.
 */
final class NotificationDispatcher
{
    /** The place a title has, in letters. */
    private const TITLE = 255;

    /** @var Collection<int, User>|null */
    private ?Collection $users = null;

    /** @var array<string, int> */
    private array $sentPerUserType = [];

    /** @var array<string, int> */
    private array $outcomes = [
        'created' => 0,
        'duplicate' => 0,
        'not_permitted' => 0,
        'disabled' => 0,
        'below_threshold' => 0,
        'capped' => 0,
        'too_old' => 0,
        'backlog' => 0,
        'pushed' => 0,
        'quiet_hours' => 0,
        'unscoped' => 0,
        'turned_off' => 0,
    ];

    /** @var array<int, list<int>> user id => the legal entities they may reach */
    private array $entitiesByUser = [];

    /** @var array<int, list<int>> user id => the Odoo accounts they may be told of by name */
    private array $accountsByUser = [];

    /** @var array<int, array<int, list<string>>> user id => what is open to somebody from outside, by legal entity */
    private array $areasByUser = [];

    public function __construct(
        private readonly RuleResolver $rules,
        private readonly CurrencyConverter $converter,
        private readonly ChannelRegistry $channels,
        private readonly DeliveryLog $deliveries,
        private readonly AuditLogger $audit,
        private readonly PartsAtRest $resting,
        private readonly EngagementInForce $engagements,
        private readonly AdviserAssignments $assignments,
    ) {}

    /**
     * @return array<string, int>
     */
    public function outcomes(): array
    {
        return $this->outcomes;
    }

    public function dispatch(Candidate $candidate, DetectionWindow $window): void
    {
        $now = $window->now;

        // On the very first evaluation every record in the mirror looks new, because there
        // is no previous run to compare it with. Announcing the backlog would mean a
        // thousand notifications about history on the day the owner installs the app, so
        // the first pass raises only the alerts that describe the present — stock, targets,
        // the sync's own health — and the watermark it leaves behind makes everything after
        // it genuinely new. Each detector says for itself which side of that line it is on,
        // because "describes the present" and "is worth announcing all at once" are not the
        // same question: an overdue invoice is both current and, on day one, one of hundreds.
        if ($window->isFirstRun && ! $candidate->announceOnFirstRun) {
            $this->outcomes['backlog']++;

            return;
        }

        if ($this->isTooOld($candidate, $now)) {
            $this->outcomes['too_old']++;

            return;
        }

        /*
         * A notice about a legal entity that does not name one is refused, not delivered widely.
         * With no entity and no company the row reads as "about the platform", and everybody who
         * holds the compliance centre would be told of an entity they may not open.
         */
        if (NotificationTypes::isAboutALegalEntity($candidate->type) && $candidate->legalEntityId === null) {
            $this->outcomes['unscoped']++;

            Log::error('notifications.legal_candidate_without_an_entity', [
                'type' => $candidate->type,
                'dedupe_key' => $candidate->dedupeKey,
            ]);

            return;
        }

        if ($this->resting->silences($candidate->type, $candidate->legalEntityId, $candidate->companyId)) {
            $this->outcomes['turned_off']++;

            return;
        }

        if ($candidate->followsUp && ! self::wasAskedBefore($candidate)) {
            $this->outcomes['backlog']++;

            return;
        }

        $told = $candidate->askedBefore === []
            ? $this->tell($candidate, $this->recipientsFor($candidate), $now, $this->whoTookOn($candidate))
            : $this->askAgain($candidate, $now);

        if ($told > 0) {
            $this->recordThatItWasRaised($candidate, $told);
        }
    }

    /**
     * @param  Collection<int, User>  $people
     * @param  array{acknowledged_at?: mixed, acknowledged_by?: mixed}  $takenOn
     * @param  bool  $first  whether they are asked before anybody else, because they have it
     * @return int how many of them were told
     */
    private function tell(Candidate $candidate, Collection $people, CarbonImmutable $now, array $takenOn = [], bool $first = false): int
    {
        $told = 0;

        foreach ($people as $user) {
            $told += $this->deliver($candidate, $user, $now, $takenOn, $first) ? 1 : 0;
        }

        return $told;
    }

    /**
     * Ask about something that is still open, first of whoever has it.
     *
     * Taking it on was a promise and not the end of it. Where nobody who has it can be told, because they
     * turned the notice off or may no longer read it, it is everybody's question again. Silence climbs
     * from either, as it does from any other notice.
     */
    private function askAgain(Candidate $candidate, CarbonImmutable $now): int
    {
        $said = Notification::query()->where('dedupe_key', $candidate->dedupeKey);

        if ((clone $said)->where('data->asked_first', true)->exists()) {
            $this->outcomes['duplicate']++;

            return 0;
        }

        $people = $this->recipientsFor($candidate);
        $holders = [...$candidate->firstTo, (int) ($this->whoTookOn($candidate)['acknowledged_by'] ?? 0)];
        // Everybody was asked this on an earlier run of the same day, because nobody who has it could be.
        $told = $said->exists() ? 0 : $this->tell($candidate, $people->whereIn('id', $holders), $now, first: true);

        return $told > 0 ? $told : $this->tell($candidate, $people, $now);
    }

    private static function wasAskedBefore(Candidate $candidate): bool
    {
        return Notification::query()->whereIn('matter', $candidate->askedBefore)->exists();
    }

    /**
     * The first line of the trail, for the notices somebody has to answer.
     *
     * Notifications are deleted once past their retention window, so the fact that a deadline was
     * raised, and how many people were told, is kept where nothing is deleted.
     */
    private function recordThatItWasRaised(Candidate $candidate, int $told): void
    {
        if (NotificationTypes::escalatesTo($candidate->type) === null) {
            return;
        }

        $this->audit->log(
            $candidate->level > 1 ? 'legal.notice_escalated' : 'legal.notice_raised',
            context: [
                'type' => $candidate->type,
                'event' => $candidate->dedupeKey,
                'level' => $candidate->level,
                'legal_entity_id' => $candidate->legalEntityId,
                'people_told' => $told,
            ],
            companyId: $candidate->companyId,
        );
    }

    /**
     * Whether somebody already has the matter this is another reminder of.
     *
     * The reminder is still sent, because the date is still coming. It says who has it, and is not
     * raised a level for want of an answer that was given two weeks ago. What is raised a level was
     * asked and not answered, whoever took an earlier question on.
     *
     * @return array{acknowledged_at?: mixed, acknowledged_by?: mixed}
     */
    private function whoTookOn(Candidate $candidate): array
    {
        $matters = $candidate->askedBefore === [] ? array_filter([$candidate->matter]) : $candidate->askedBefore;

        if ($matters === [] || $candidate->level > 1) {
            return [];
        }

        $answered = Notification::query()
            ->whereIn('matter', $matters)
            ->whereNotNull('acknowledged_at')
            ->orderByDesc('acknowledged_at')
            ->first(['id', 'acknowledged_at', 'acknowledged_by']);

        return $answered === null
            ? []
            : ['acknowledged_at' => $answered->acknowledged_at, 'acknowledged_by' => $answered->acknowledged_by];
    }

    /**
     * An event the owner would have to scroll past a day of history to reach is not news.
     * Digests — a stock position, a target's progress — describe now, so they never age out.
     */
    private function isTooOld(Candidate $candidate, CarbonImmutable $now): bool
    {
        if ($candidate->isDigest() || $candidate->occurredAt === null) {
            return false;
        }

        $maxAge = (int) config('premier.notifications.max_event_age_hours', 48);

        return $candidate->occurredAt->lessThan($now->subHours($maxAge));
    }

    /**
     * @return Collection<int, User>
     */
    private function recipientsFor(Candidate $candidate): Collection
    {
        $needed = array_values(array_filter([
            NotificationTypes::permissionFor($candidate->type),
            ...$candidate->alsoRequires,
            // An unanswered notice goes to the people who can act on the matter, and the owner
            // holds every permission, so they are always among them.
            $candidate->level > 1 ? NotificationTypes::escalatesTo($candidate->type) : null,
        ]));

        return $this->allUsers()
            ->when(
                $candidate->onlyForUserId !== null,
                fn (Collection $users): Collection => $users->where('id', $candidate->onlyForUserId),
            )
            ->when(
                $candidate->notForUserIds !== [],
                fn (Collection $users): Collection => $users->whereNotIn('id', $candidate->notForUserIds),
            )
            ->filter(function (User $user) use ($candidate, $needed): bool {
                if (! $this->mayHear($candidate, $user, $needed)) {
                    $this->outcomes['not_permitted']++;

                    return false;
                }

                return true;
            })
            ->values();
    }

    /**
     * The companies it takes to be told: those it names, and every one behind the legal entity where what it
     * says is about that entity as one. Kept with the notice, so it is asked again whenever it is read.
     *
     * @return list<int>
     */
    private static function needsCompanies(Candidate $candidate): array
    {
        $isOfTheWhole = $candidate->legalEntityId !== null && array_any(
            [NotificationTypes::permissionFor($candidate->type), ...$candidate->alsoRequires],
            CompanyAuthority::isAboutTheWhole(...),
        );

        return array_values(array_unique([
            ...$candidate->needsCompanies, ...($isOfTheWhole ? CompanyAuthority::companiesBehind((int) $candidate->legalEntityId) : []),
        ]));
    }

    /** @param  list<string>  $needed */
    private function mayHear(Candidate $candidate, User $user, array $needed): bool
    {
        if ($user->isFromOutside() && ! $this->isOpenedTo($user, $candidate)) {
            return false;
        }

        foreach ($needed as $permission) {
            if (! self::holds($user, $permission, $candidate)) {
                return false;
            }
        }

        // The name of an account is a thing of the owner's business, and it is told where its page opens.
        if ($candidate->odooAccountId !== null && ! in_array($candidate->odooAccountId, $this->accountsFor($user), true)) {
            return false;
        }

        // What several companies' books say together is told to whoever holds all of them. The owner
        // holds them all, the ones they have archived or taken out of view as well.
        foreach ($user->is_owner ? [] : self::needsCompanies($candidate) as $company) {
            if (! $user->canAccessCompany($company)) {
                return false;
            }
        }

        // A legal entity's own grant decides, and not the company beside it: a reader who holds
        // the second of an entity's two companies is as entitled to its deadline as the first.
        // Unless what it says came out of one company's books, which costs that company as well.
        if ($candidate->legalEntityId !== null) {
            return in_array($candidate->legalEntityId, $this->entitiesFor($user), true)
                && (! $candidate->companyDecides || ($candidate->companyId !== null && $user->canAccessCompany($candidate->companyId)));
        }

        // A company-less alert (an expiring API key, say) is about the platform and
        // goes to anyone holding the permission. A company-bound one does not.
        return $candidate->companyId === null || $user->canAccessCompany($candidate->companyId);
    }

    /**
     * Whether an engagement opens this to somebody from outside: what is theirs, and the days of the parts
     * it names. What nobody took on is a question for the business, and is never put to them.
     */
    private function isOpenedTo(User $adviser, Candidate $candidate): bool
    {
        $areas = $this->areasByUser[(int) $adviser->id] ??= $this->engagements->areasOf($adviser);
        $record = $candidate->data['kind'] ?? null;
        $number = $candidate->data['record_id'] ?? null;

        // A day of a record is told to whoever was given that record. Work is theirs by its own name.
        if (in_array($candidate->type, Engagement::TELL_OF_A_DAY, true) && $record !== Engagement::WORK
            && ! (is_string($record) && is_numeric($number) && $this->assignments->opensDay($adviser, $record, (int) $number, $candidate->legalEntityId))) {
            return false;
        }

        return $candidate->level === 1 && Engagement::tells(
            $candidate->type,
            is_string($record) ? $record : null,
            $areas[$candidate->legalEntityId ?? 0] ?? [],
            $candidate->onlyForUserId === (int) $adviser->id,
        );
    }

    /**
     * Whether they hold it for what the notice is about. One given for a named company counts for a
     * notice about that company, or about a legal entity all of whose companies it was given for.
     */
    private static function holds(User $user, string $permission, Candidate $candidate): bool
    {
        return array_filter(Permissions::figuresNeed($permission), static fn (string $one): bool => ! $user->hasPermission($one) && ! match (true) {
            $candidate->legalEntityId !== null => CompanyAuthority::coversEntity($user, $one, $candidate->legalEntityId),
            $candidate->companyId !== null => CompanyAuthority::holds($user, $one, $candidate->companyId),
            default => false,
        }) === [];
    }

    /** @return list<int> */
    private function accountsFor(User $user): array
    {
        return $this->accountsByUser[(int) $user->id] ??= CompanyContext::accountsKnownTo($user);
    }

    /** @return list<int> */
    private function entitiesFor(User $user): array
    {
        return $this->entitiesByUser[(int) $user->id] ??= LegalEntityContext::grantedTo($user);
    }

    /**
     * @return Collection<int, User>
     */
    private function allUsers(): Collection
    {
        // Soft-deleted accounts are excluded by the model's own scope.
        return $this->users ??= User::query()
            ->where('is_active', true)
            ->with(['role.permissions', 'permissionOverrides', 'companyAccess'])
            ->get();
    }

    /** A title holds the names of what it is about, and names have no limit. Its place has one. */
    private static function asLongAsATitle(?string $title): ?string
    {
        return $title === null || mb_strlen($title) <= self::TITLE ? $title : rtrim(mb_substr($title, 0, self::TITLE - 1)).'…';
    }

    /**
     * @param  array{acknowledged_at?: mixed, acknowledged_by?: mixed}  $takenOn
     * @return bool whether this person was told, which a duplicate or a silenced type is not
     */
    private function deliver(Candidate $candidate, User $user, CarbonImmutable $now, array $takenOn, bool $first): bool
    {
        $rule = $this->rules->for((int) $user->id, $candidate->companyId, $candidate->type);

        if (! $rule->enabled) {
            $this->outcomes['disabled']++;

            return false;
        }

        $threshold = $this->thresholdVerdict($candidate, $rule);

        if ($threshold === 'below') {
            $this->outcomes['below_threshold']++;

            return false;
        }

        // What has to be stopped tonight is no use tomorrow morning.
        $urgent = NotificationTypes::isUrgent($candidate->type);

        if (! $urgent && $this->isCapped($candidate, $user, $rule, $now)) {
            $this->outcomes['capped']++;

            return false;
        }

        $quiet = ! $urgent && $rule->isQuietAt($now->setTimezone($user->effectiveTimezone()));

        $data = $candidate->data + ($first ? ['asked_first' => true] : []);

        if ($threshold === 'uncomparable') {
            // The threshold could not be applied, so the alert goes out rather than being
            // dropped: a missing rate is itself worth knowing, and silence would read as
            // "nothing happened". The payload says the filter did not run.
            $data['threshold_applied'] = false;
            $data['threshold_note'] = sprintf(
                'No %s to %s rate for %s, so your amount filter could not be applied to this one.',
                (string) $candidate->amountCurrency,
                (string) $rule->thresholdCurrency,
                $candidate->amountDate === null ? 'that date' : PeriodName::day($candidate->amountDate->toDateString(), 'en'),
            );
        }

        try {
            $notification = Notification::query()->firstOrCreate(
                [
                    'user_id' => $user->id,
                    'dedupe_key' => $candidate->dedupeKey,
                ],
                [
                    'company_id' => $this->companyShownTo($user, $candidate),
                    'legal_entity_id' => $candidate->legalEntityId,
                    'type' => $candidate->type,
                    'severity' => $candidate->severity,
                    'level' => $candidate->level,
                    'title' => self::asLongAsATitle($candidate->title),
                    'title_ar' => self::asLongAsATitle($candidate->titleAr),
                    'body' => $candidate->body,
                    'body_ar' => $candidate->bodyAr,
                    'data' => $data,
                    'deep_link' => $candidate->deepLink,
                    'push_result' => $quiet ? 'quiet_hours' : null,
                    'also_requires' => $candidate->alsoRequires,
                    'company_decides' => $candidate->companyDecides,
                    'needs_companies' => self::needsCompanies($candidate),
                    'matter' => $candidate->matter,
                    ...$takenOn,
                ],
            );
        } catch (UniqueConstraintViolationException $e) {
            // Two runners raced on the unique index. The other one wrote it; that is the
            // dedupe doing its job, not a failure.
            $this->outcomes['duplicate']++;

            Log::debug('notification.race', [
                'dedupe_key' => $candidate->dedupeKey,
                'error' => Redactor::string($e->getMessage()),
            ]);

            return false;
        }

        if (! $notification->wasRecentlyCreated) {
            $this->outcomes['duplicate']++;

            return false;
        }

        $this->outcomes['created']++;
        $this->countTowardsCap($candidate, $user);
        $this->attempt($notification, Channels::IN_APP, $user);

        if ($quiet) {
            // The in-app record stands; the push waits for morning rather than arriving at
            // 03:00. It is not queued later either — the notification is already readable,
            // and a push about something hours old is noise. Written down as held back, so that
            // nobody counting deliveries counts this one.
            $this->outcomes['quiet_hours']++;

            foreach ($rule->outwardChannels() as $channel) {
                $this->deliveries->record($notification, $this->channels->get($channel), DeliveryAttempt::quietHours());
            }

            return true;
        }

        foreach ($urgent ? $this->everyWayOut() : $rule->outwardChannels() as $channel) {
            if ($channel === Channels::PUSH) {
                SendPushNotification::dispatch((int) $notification->id)->afterCommit();
                $this->outcomes['pushed']++;

                continue;
            }

            SendNoticeByChannel::dispatch((int) $notification->id, $channel);
        }

        return true;
    }

    /**
     * The push, whose job says so itself where no service is connected, and whatever else is.
     *
     * @return list<string>
     */
    private function everyWayOut(): array
    {
        return array_values(array_filter(
            array_diff(Channels::ALL, [Channels::IN_APP]),
            fn (string $channel): bool => $channel === Channels::PUSH || $this->channels->get($channel)->isConfigured(),
        ));
    }

    private function attempt(Notification $notification, string $channel, User $user): void
    {
        $through = $this->channels->get($channel);

        foreach ($through->send($notification, $user) as $attempt) {
            $this->deliveries->record($notification, $through, $attempt);
        }
    }

    /**
     * The company printed beside a legal notice, for this reader.
     *
     * An entity's grant reaches a reader through any one of its companies, so the company the
     * detector chose may be one they do not hold. They are told of the matter without it.
     */
    private function companyShownTo(User $user, Candidate $candidate): ?int
    {
        if ($candidate->companyId === null || $candidate->legalEntityId === null) {
            return $candidate->companyId;
        }

        return $user->canAccessCompany($candidate->companyId) ? $candidate->companyId : null;
    }

    /**
     * 'pass' | 'below' | 'uncomparable'
     *
     * Amounts are compared in the rule's own currency, at the date the event belongs to.
     * A rate from today would quietly re-price a week-old invoice, so the event's date is
     * used and a missing rate is reported rather than assumed.
     */
    private function thresholdVerdict(Candidate $candidate, EffectiveRule $rule): string
    {
        if ($candidate->days !== null && $rule->thresholdDays !== null) {
            $passes = $candidate->daysComparison === 'at_least'
                ? $candidate->days >= $rule->thresholdDays
                : $candidate->days <= $rule->thresholdDays;

            if (! $passes) {
                return 'below';
            }
        }

        if ($candidate->quantity !== null && $rule->thresholdQty !== null) {
            $comparison = BigDecimal::of($candidate->quantity)
                ->compareTo(BigDecimal::of($rule->thresholdQty));

            $passes = $candidate->quantityComparison === 'at_least'
                ? $comparison >= 0
                : $comparison <= 0;

            if (! $passes) {
                return 'below';
            }
        }

        if ($candidate->amount === null || $rule->thresholdAmount === null) {
            return 'pass';
        }

        $currency = $candidate->amountCurrency ?? $rule->thresholdCurrency;

        if ($currency === null || $rule->thresholdCurrency === null) {
            return 'pass';
        }

        try {
            $amount = $this->converter->convert(
                Money::of($candidate->amount, $currency),
                $rule->thresholdCurrency,
                $candidate->amountDate ?? CarbonImmutable::now(),
                $candidate->companyId,
            );
        } catch (MissingExchangeRateException) {
            return 'uncomparable';
        }

        $threshold = Money::of($rule->thresholdAmount, $rule->thresholdCurrency);

        return $amount->abs()->compareTo($threshold) >= 0 ? 'pass' : 'below';
    }

    /**
     * A cap is per person, per type, per day — so one runaway detector cannot bury the
     * other eleven kinds of alert.
     */
    private function isCapped(Candidate $candidate, User $user, EffectiveRule $rule, CarbonImmutable $now): bool
    {
        if ($rule->maxPerDay <= 0) {
            return false;
        }

        $key = "{$user->id}:{$candidate->type}";

        if (! array_key_exists($key, $this->sentPerUserType)) {
            $dayStart = $now->setTimezone($user->effectiveTimezone())->startOfDay()->utc();

            $this->sentPerUserType[$key] = Notification::query()
                ->where('user_id', $user->id)
                ->where('type', $candidate->type)
                ->where('created_at', '>=', $dayStart)
                ->count();
        }

        return $this->sentPerUserType[$key] >= $rule->maxPerDay;
    }

    private function countTowardsCap(Candidate $candidate, User $user): void
    {
        $key = "{$user->id}:{$candidate->type}";
        $this->sentPerUserType[$key] = ($this->sentPerUserType[$key] ?? 0) + 1;
    }
}
