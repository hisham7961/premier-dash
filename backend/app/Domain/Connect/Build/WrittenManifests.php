<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

use App\Domain\Connect\Contracts\GivesManifests;
use App\Models\Approval;
use App\Models\ConnectAccount;
use App\Models\ConnectManifest;
use Illuminate\Database\Eloquent\Builder;

/**
 * The connectors written here, for whoever reads by them: those of a company itself, and those of another one that
 * whoever administers the center has shared. What was approved is what is handed out: the text is held against its
 * digest and against the digest somebody approved, each time.
 */
final class WrittenManifests implements GivesManifests
{
    public function origin(): string
    {
        return ConnectAccount::WRITTEN;
    }

    public function all(?int $company = null): array
    {
        $all = [];

        foreach (self::reachedBy($company)->whereIn('state', ConnectManifest::USED)->orderByRaw("state = 'in_force' desc")->orderByDesc('version')->get() as $one) {
            // The one in force; of another company the newest of those it shares.
            if (isset($all[$one->key]) || ($one->legal_entity_id === $company && $one->state !== ConnectManifest::IN_FORCE)) {
                continue;
            }

            self::isAsApproved($one) && $all[$one->key] = $one->told;
        }

        return array_values($all);
    }

    public function find(string $provider, ?int $version, int $company): ?array
    {
        $one = self::reachedBy($company)->where('key', $provider)->whereIn('state', ConnectManifest::USED)
            ->when($version !== null, static fn (Builder $its): Builder => $its->where('version', $version))
            ->orderByRaw("state = 'in_force' desc")->orderByDesc('version')->first();

        // A company of its own begins a new account with the version in force or with none.
        if ($one === null || ($version === null && $one->legal_entity_id === $company && $one->state !== ConnectManifest::IN_FORCE)) {
            return null;
        }

        return self::isAsApproved($one) ? $one->told : null;
    }

    /** Whether these are the very words somebody approved. */
    public static function isAsApproved(ConnectManifest $one): bool
    {
        $approved = $one->approval_id === null ? null : Approval::query()->withoutGlobalScopes()->whereKey($one->approval_id)->where('legal_entity_id', $one->legal_entity_id)->value('payload');
        $approved = is_string($approved) ? json_decode($approved, true) : $approved;

        return hash_equals((string) $one->digest, self::digestOf($one->told)) && is_array($approved) && hash_equals((string) ($approved['digest'] ?? ''), (string) $one->digest);
    }

    /** @param  array<string, mixed>  $told */
    public static function digestOf(array $told): string
    {
        return hash('sha256', (string) json_encode($told, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** @return Builder<ConnectManifest> */
    public static function reachedBy(?int $company): Builder
    {
        return ConnectManifest::query()->withoutLegalEntityScope()->where(static fn (Builder $its): Builder => $its
            ->whereNotNull('shared_at')->when($company !== null, static fn (Builder $or): Builder => $or->orWhere('legal_entity_id', $company)));
    }
}
