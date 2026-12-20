<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use App\Domain\Support\Redactor;
use App\Jobs\SendPushNotification;
use App\Models\Notification;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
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
    ];

    public function __construct(
        private readonly RuleResolver $rules,
        private readonly CurrencyConverter $converter,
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

        foreach ($this->recipientsFor($candidate) as $user) {
            $this->deliver($candidate, $user, $now);
        }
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
        $permission = NotificationTypes::permissionFor($candidate->type);

        return $this->allUsers()
            ->when(
                $candidate->onlyForUserId !== null,
                fn (Collection $users): Collection => $users->where('id', $candidate->onlyForUserId),
            )
            ->filter(function (User $user) use ($candidate, $permission): bool {
                if ($permission !== null && ! $user->hasPermission($permission)) {
                    $this->outcomes['not_permitted']++;

                    return false;
                }

                // A company-less alert (an expiring API key, say) is about the platform and
                // goes to anyone holding the permission. A company-bound one does not.
                if ($candidate->companyId !== null && ! $user->canAccessCompany($candidate->companyId)) {
                    $this->outcomes['not_permitted']++;

                    return false;
                }

                return true;
            })
            ->values();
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

    private function deliver(Candidate $candidate, User $user, CarbonImmutable $now): void
    {
        $rule = $this->rules->for((int) $user->id, $candidate->companyId, $candidate->type);

        if (! $rule->enabled) {
            $this->outcomes['disabled']++;

            return;
        }

        $threshold = $this->thresholdVerdict($candidate, $rule);

        if ($threshold === 'below') {
            $this->outcomes['below_threshold']++;

            return;
        }

        if ($this->isCapped($candidate, $user, $rule, $now)) {
            $this->outcomes['capped']++;

            return;
        }

        $quiet = $rule->isQuietAt($now->setTimezone($user->effectiveTimezone()));

        $data = $candidate->data;

        if ($threshold === 'uncomparable') {
            // The threshold could not be applied, so the alert goes out rather than being
            // dropped: a missing rate is itself worth knowing, and silence would read as
            // "nothing happened". The payload says the filter did not run.
            $data['threshold_applied'] = false;
            $data['threshold_note'] = sprintf(
                'No %s to %s rate for %s, so your amount filter could not be applied to this one.',
                (string) $candidate->amountCurrency,
                (string) $rule->thresholdCurrency,
                $candidate->amountDate?->toDateString() ?? 'that date',
            );
        }

        try {
            $notification = Notification::query()->firstOrCreate(
                [
                    'user_id' => $user->id,
                    'dedupe_key' => $candidate->dedupeKey,
                ],
                [
                    'company_id' => $candidate->companyId,
                    'type' => $candidate->type,
                    'severity' => $candidate->severity,
                    'title' => $candidate->title,
                    'title_ar' => $candidate->titleAr,
                    'body' => $candidate->body,
                    'body_ar' => $candidate->bodyAr,
                    'data' => $data,
                    'deep_link' => $candidate->deepLink,
                    'push_result' => $quiet ? 'quiet_hours' : null,
                ],
            );
        } catch (QueryException $e) {
            // Two runners raced on the unique index. The other one wrote it; that is the
            // dedupe doing its job, not a failure.
            $this->outcomes['duplicate']++;

            Log::debug('notification.race', [
                'dedupe_key' => $candidate->dedupeKey,
                'error' => Redactor::string($e->getMessage()),
            ]);

            return;
        }

        if (! $notification->wasRecentlyCreated) {
            $this->outcomes['duplicate']++;

            return;
        }

        $this->outcomes['created']++;
        $this->countTowardsCap($candidate, $user);

        if ($quiet) {
            // The in-app record stands; the push waits for morning rather than arriving at
            // 03:00. It is not queued later either — the notification is already readable,
            // and a push about something hours old is noise.
            $this->outcomes['quiet_hours']++;

            return;
        }

        if ($rule->wantsPush()) {
            SendPushNotification::dispatch((int) $notification->id);
            $this->outcomes['pushed']++;
        }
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
