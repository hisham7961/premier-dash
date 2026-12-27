<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\GivesManifests;
use App\Models\Approval;
use App\Models\ConnectAccount;
use App\Models\ConnectManifest;
use App\Models\Scopes\ApprovalScope;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The connectors written here, for whoever reads by them: those of a company itself, and those of another one that
 * whoever administers the center has shared. What was approved is what is handed out: the text is held against its
 * digest and against the digest somebody approved, each time.
 */
final class WrittenManifests implements GivesManifests
{
    public function __construct(private readonly LegalEntityContext $entities) {}

    public function origin(): string
    {
        return ConnectAccount::WRITTEN;
    }

    public function all(?int $company = null): array
    {
        $all = [];

        foreach ($this->among($company, static fn (Builder $its): Collection => $its->whereIn('state', ConnectManifest::USED)->orderByRaw("state = 'in_force' desc")->orderByDesc('version')->get()) as $one) {
            // The one in force; of another company the newest of those it shares.
            if (isset($all[$one->key]) || ($one->legal_entity_id === $company && $one->state !== ConnectManifest::IN_FORCE)) {
                continue;
            }

            $this->isAsApproved($one) && $all[$one->key] = $one->told;
        }

        return array_values($all);
    }

    public function find(string $provider, ?int $version, int $company): ?array
    {
        $one = $this->among($company, static fn (Builder $its): ?ConnectManifest => $its->where('key', $provider)->whereIn('state', ConnectManifest::USED)
            ->when($version !== null, static fn (Builder $of): Builder => $of->where('version', $version))
            ->orderByRaw("state = 'in_force' desc")->orderByDesc('version')->first());

        // A company of its own begins a new account with the version in force or with none.
        if ($one === null || ($version === null && $one->legal_entity_id === $company && $one->state !== ConnectManifest::IN_FORCE)) {
            return null;
        }

        return $this->isAsApproved($one) ? $one->told : null;
    }

    /** Whether these are the very words somebody approved. */
    public function isAsApproved(ConnectManifest $one): bool
    {
        // Who may look at a request is not asked: only whether these words are the ones it was about comes out.
        $approved = $one->approval_id === null ? null : Approval::query()->withoutGlobalScope(ApprovalScope::class)->whereKey($one->approval_id)->where('legal_entity_id', $one->legal_entity_id)->first(['id', 'payload'])?->payload;

        return hash_equals((string) $one->digest, self::digestOf($one->told)) && is_array($approved) && hash_equals((string) ($approved['digest'] ?? ''), (string) $one->digest);
    }

    /** @param  array<string, mixed>  $told */
    public static function digestOf(array $told): string
    {
        return hash('sha256', (string) json_encode($told, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /**
     * Looks among the versions a company reaches: its own, and those another company shares with every company of the
     * center. A version holds words about a provider and nothing of a company, and nothing is written here.
     *
     * @template T
     *
     * @param  Closure(Builder<ConnectManifest>): T  $ask
     * @return T
     */
    public function among(?int $company, Closure $ask): mixed
    {
        return $this->entities->runUnscoped(static fn (): mixed => $ask(ConnectManifest::query()->where(static fn (Builder $its): Builder => $its
            ->whereNotNull('shared_at')->when($company !== null, static fn (Builder $or): Builder => $or->orWhere('legal_entity_id', $company)))));
    }
}
