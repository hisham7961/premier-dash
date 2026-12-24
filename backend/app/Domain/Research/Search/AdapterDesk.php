<?php

declare(strict_types=1);

namespace App\Domain\Research\Search;

use App\Domain\Access\AuditLogger;
use App\Models\ResearchAdapter;
use App\Models\User;

/** Keeps how each way to the web stands. What a person changes goes into the trail, and a key never does. */
final class AdapterDesk
{
    /** On from the start: they cost nothing and ask nobody who has to be paid. */
    private const FREE = [ResearchAdapter::BROWSER, ResearchAdapter::LISTS, ResearchAdapter::NAMED];

    public function __construct(private readonly AuditLogger $audit) {}

    public function of(string $key): ResearchAdapter
    {
        return ResearchAdapter::query()->firstOrCreate(['key' => $key], ['is_on' => in_array($key, self::FREE, true)]);
    }

    /** @param  array{is_on?: bool, service?: ?string, secret?: ?string, price?: ?string, searches_a_day?: ?int}  $said */
    public function change(string $key, array $said, User $by): ResearchAdapter
    {
        $one = $this->of($key);
        $before = $one->getAttributes();

        // The key of one service is no key of another.
        if (array_key_exists('service', $said) && $said['service'] !== $one->service && ! isset($said['secret'])) {
            $said['secret'] = null;
        }

        $one->fill($said);

        if (! in_array($key, self::FREE, true) && $one->is_on && ($one->isDirty() || $one->payer_id === null)) {
            $one->payer_id = $by->id;
        }

        $isAnother = $one->isDirty('secret');
        $one->save();
        $this->audit->logChange('research.adapter_changed', $one, $before, $by, unsaid: ['secret']);

        if ($isAnother) {
            $this->audit->log($one->secret === null ? 'research.key_forgotten' : 'research.key_kept', $one, [], ['service' => $one->service], $by);
        }

        return $one;
    }

    /** Counts one asking towards the day, and says no when the day has had as many as are allowed. */
    public function counts(string $key): bool
    {
        $one = $this->of($key);
        $today = now()->toDateString();
        ResearchAdapter::query()->whereKey($one->id)->where(static fn ($query) => $query->whereNull('day')->orWhere('day', '!=', $today))
            ->update(['day' => $today, 'asked_that_day' => 0]);

        return ResearchAdapter::query()->whereKey($one->id)
            ->where(static fn ($query) => $query->whereNull('searches_a_day')->orWhereColumn('asked_that_day', '<', 'searches_a_day'))
            ->increment('asked_that_day') === 1;
    }

    public function wentWell(string $key): void
    {
        ResearchAdapter::query()->whereKey($this->of($key)->id)->update(['last_success_at' => now()]);
    }

    public function wentWrong(string $key, string $why): void
    {
        ResearchAdapter::query()->whereKey($this->of($key)->id)->update(['last_error_at' => now(), 'last_error' => $why]);
    }
}
