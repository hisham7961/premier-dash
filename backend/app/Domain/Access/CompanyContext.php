<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The resolved company scope for the current request or job.
 *
 * This is the ONLY place a company scope is decided. It is always the intersection of
 * what the caller asked for and what the authenticated user is allowed to see — the
 * request can narrow the scope but can never widen it. Frontend filtering is a
 * convenience; this is the security boundary.
 *
 * Registered as a scoped singleton, so one request has exactly one scope and every query,
 * cache key, export and notification in that request agrees on it.
 */
final class CompanyContext
{
    /** @var list<int>|null */
    private ?array $companyIds = null;

    private ?User $user = null;

    private bool $unscoped = false;

    /**
     * Resolve the scope for a user and an optional requested subset.
     *
     * @param  list<int>|null  $requestedIds  null means "all companies I may see"
     */
    public function resolve(?User $user, ?array $requestedIds = null): self
    {
        $this->user = $user;
        $this->unscoped = false;

        $allowed = $this->allowedIdsFor($user);

        if ($requestedIds === null || $requestedIds === []) {
            $this->companyIds = $allowed;

            return $this;
        }

        $requested = array_values(array_unique(array_map('intval', $requestedIds)));

        // Intersection, server-side. A company the user may not see simply disappears.
        $this->companyIds = array_values(array_intersect($allowed, $requested));

        return $this;
    }

    /**
     * @return list<int>
     */
    private function allowedIdsFor(?User $user): array
    {
        if ($user === null) {
            return [];
        }

        // The owner sees every company discovered from Odoo, including ones added later,
        // with no configuration change.
        if ($user->is_owner) {
            return Company::query()->where('is_active', true)->orderBy('sequence')->pluck('id')->all();
        }

        return $user->companyAccess()->pluck('company_id')->map(intval(...))->values()->all();
    }

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        return $this->companyIds ?? [];
    }

    public function isEmpty(): bool
    {
        return $this->ids() === [];
    }

    public function isSingle(): bool
    {
        return count($this->ids()) === 1;
    }

    public function first(): ?int
    {
        return $this->ids()[0] ?? null;
    }

    public function user(): ?User
    {
        return $this->user;
    }

    public function allows(int $companyId): bool
    {
        return in_array($companyId, $this->ids(), true);
    }

    /**
     * @return Collection<int, Company>
     */
    public function companies(): Collection
    {
        if ($this->isEmpty()) {
            return collect();
        }

        return Company::query()->whereIn('id', $this->ids())->orderBy('sequence')->get();
    }

    /**
     * Part of the cache key, so a cached figure can never cross a scope boundary.
     */
    public function cacheFingerprint(): string
    {
        $ids = $this->ids();
        sort($ids);

        return substr(hash('sha256', implode(',', $ids).'|'.($this->user?->id ?? 'guest')), 0, 16);
    }

    /**
     * Used ONLY by the sync engine, which legitimately writes across all companies.
     * Every call site is reviewed; nothing in the HTTP layer may call this.
     */
    public function runUnscoped(callable $callback): mixed
    {
        $previous = $this->unscoped;
        $this->unscoped = true;

        try {
            return $callback();
        } finally {
            $this->unscoped = $previous;
        }
    }

    public function isUnscoped(): bool
    {
        return $this->unscoped;
    }
}
