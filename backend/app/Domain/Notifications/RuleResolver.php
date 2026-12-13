<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Models\NotificationRule;
use Illuminate\Support\Collection;

/**
 * Which rule applies to a person, a company and an alert type.
 *
 * Precedence, most specific first:
 *
 *   1. this user, this company
 *   2. this user, any company        (user_id set, company_id null)
 *   3. any user, this company        (user_id null, company_id set — an owner-wide default)
 *   4. any user, any company         (both null — the platform default)
 *   5. the built-in default
 *
 * The rows are read once per run and resolved in memory: an evaluation touches every user
 * and every company, and one query is better than four per pair.
 */
final class RuleResolver
{
    /** @var Collection<int, NotificationRule>|null */
    private ?Collection $rules = null;

    public function preload(): void
    {
        $this->rules = NotificationRule::query()->get();
    }

    public function for(int $userId, ?int $companyId, string $type): EffectiveRule
    {
        if ($this->rules === null) {
            $this->preload();
        }

        /** @var Collection<int, NotificationRule> $candidates */
        $candidates = $this->rules->where('type', $type);

        $row = $this->pick($candidates, $userId, $companyId)
            ?? $this->pick($candidates, $userId, null)
            ?? $this->pick($candidates, null, $companyId)
            ?? $this->pick($candidates, null, null);

        $configurable = in_array($type, NotificationTypes::configurable(), true);

        if ($row === null) {
            return $this->fallback($configurable);
        }

        return new EffectiveRule(
            // An operational warning about the platform itself cannot be switched off: a
            // dashboard that has stopped updating is worse than useless if it can also stop
            // saying so. The row is still honoured for thresholds and channels.
            enabled: $configurable ? (bool) $row->enabled : true,
            channels: $this->channels($row),
            thresholdAmount: $row->threshold_amount !== null ? (string) $row->threshold_amount : null,
            thresholdCurrency: $row->threshold_currency !== null ? strtoupper((string) $row->threshold_currency) : null,
            thresholdQty: $row->threshold_qty !== null ? (string) $row->threshold_qty : null,
            thresholdDays: $row->threshold_days !== null ? (int) $row->threshold_days : null,
            quietHoursStart: $row->quiet_hours_start !== null ? (string) $row->quiet_hours_start : $this->defaultQuietStart(),
            quietHoursEnd: $row->quiet_hours_end !== null ? (string) $row->quiet_hours_end : $this->defaultQuietEnd(),
            maxPerDay: (int) ($row->max_per_day ?? 50),
        );
    }

    /**
     * @param  Collection<int, NotificationRule>  $candidates
     */
    private function pick(Collection $candidates, ?int $userId, ?int $companyId): ?NotificationRule
    {
        return $candidates->first(
            fn (NotificationRule $rule): bool => ($rule->user_id === null ? null : (int) $rule->user_id) === $userId
                && ($rule->company_id === null ? null : (int) $rule->company_id) === $companyId
        );
    }

    /**
     * @return list<string>
     */
    private function channels(NotificationRule $rule): array
    {
        $channels = $rule->channels;

        if (! is_array($channels) || $channels === []) {
            return ['in_app', 'push'];
        }

        return array_values(array_filter(
            array_map(strval(...), $channels),
            static fn (string $channel): bool => in_array($channel, ['in_app', 'push'], true),
        ));
    }

    private function fallback(bool $configurable): EffectiveRule
    {
        return new EffectiveRule(
            enabled: true,
            channels: ['in_app', 'push'],
            thresholdAmount: null,
            thresholdCurrency: null,
            thresholdQty: null,
            thresholdDays: null,
            quietHoursStart: $this->defaultQuietStart(),
            quietHoursEnd: $this->defaultQuietEnd(),
            maxPerDay: 50,
        );
    }

    private function defaultQuietStart(): ?string
    {
        $value = config('premier.notifications.default_quiet_hours.start');

        return is_string($value) ? $value : null;
    }

    private function defaultQuietEnd(): ?string
    {
        $value = config('premier.notifications.default_quiet_hours.end');

        return is_string($value) ? $value : null;
    }
}
