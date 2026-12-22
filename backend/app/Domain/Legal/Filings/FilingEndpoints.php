<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\PublicUrl;
use App\Models\LegalAuthority;
use App\Models\LegalFilingEndpoint;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * The addresses authorities take filings at, and which of them this platform may talk to.
 *
 * Recording an address allows nothing. It is confirmed to be the authority's own, with where that
 * was seen, and allowed separately, and changing it undoes both.
 */
final class FilingEndpoints
{
    public const RECORDED = 'legal.filing_address_recorded';

    public const VERIFIED = 'legal.filing_address_verified';

    public const HOST_APPROVED = 'legal.filing_address_allowed';

    public const REMOVED = 'legal.filing_address_removed';

    public function __construct(
        private readonly FilingConnectors $connectors,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /**
     * Every authority on record, and how far a connection to it has come.
     *
     * @return list<array{authority: LegalAuthority, endpoint: ?LegalFilingEndpoint, state: string}>
     */
    public function all(): array
    {
        /** @var Collection<int, Collection<int, LegalFilingEndpoint>> $recorded */
        $recorded = LegalFilingEndpoint::query()->orderByRaw('verified_at is null')->orderBy('id')->get()->groupBy('authority_id');

        return LegalAuthority::query()
            ->with('jurisdiction')
            ->orderBy('jurisdiction_id')
            ->orderBy('name')
            ->get()
            ->flatMap(fn (LegalAuthority $authority): array => ($recorded->get($authority->id) ?? collect([null]))
                ->map(fn (?LegalFilingEndpoint $endpoint): array => [
                    'authority' => $authority, 'endpoint' => $endpoint, 'state' => $this->connectors->stateOf($endpoint),
                ])->all())
            ->values()
            ->all();
    }

    /**
     * @param  array{authority_id: int, connector: string, url: string, environment: string}  $input
     * @return array{0: ?LegalFilingEndpoint, 1: list<string>}
     */
    public function record(array $input, User $by): array
    {
        $problems = array_values(array_filter([
            LegalAuthority::query()->whereKey($input['authority_id'])->exists() ? null : 'unknown:authority',
            self::isPublic($input['url']) ? null : 'address_not_public',
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        $endpoint = LegalFilingEndpoint::query()->firstOrNew([
            'authority_id' => $input['authority_id'], 'connector' => $input['connector'], 'environment' => $input['environment'],
        ]);

        if ($endpoint->exists && $endpoint->url === $input['url']) {
            return [$endpoint, []];
        }

        $endpoint->forceFill([
            'url' => $input['url'],
            'verified_at' => null, 'verified_by' => null, 'verified_from' => null,
            'host_approved_at' => null, 'host_approved_by' => null,
            'created_by' => $by->id,
        ])->save();

        $this->audit->log(self::RECORDED, $endpoint, [
            'authority_id' => (int) $endpoint->authority_id, 'host' => PublicUrl::hostOf((string) $endpoint->url),
        ], actor: $by);

        return [$endpoint, []];
    }

    /** @return list<string> */
    public function verify(LegalFilingEndpoint $endpoint, string $seenAt, User $by): array
    {
        if (trim($seenAt) === '') {
            return ['verification_without_a_source'];
        }

        $endpoint->forceFill(['verified_at' => now(), 'verified_by' => $by->id, 'verified_from' => trim($seenAt)])->save();
        $this->audit->log(self::VERIFIED, $endpoint, ['host' => PublicUrl::hostOf((string) $endpoint->url)], actor: $by);

        return [];
    }

    /** Let this platform talk to the address. @return list<string> */
    public function allow(LegalFilingEndpoint $endpoint, User $by): array
    {
        if (! $endpoint->isVerified()) {
            return ['endpoint_not_verified'];
        }

        $endpoint->forceFill(['host_approved_at' => now(), 'host_approved_by' => $by->id])->save();
        $this->audit->log(self::HOST_APPROVED, $endpoint, ['host' => PublicUrl::hostOf((string) $endpoint->url)], actor: $by);

        return [];
    }

    public function remove(LegalFilingEndpoint $endpoint, User $by): void
    {
        $this->audit->log(self::REMOVED, $endpoint, ['host' => PublicUrl::hostOf((string) $endpoint->url)], actor: $by);
        $endpoint->delete();
    }

    public static function isPublic(string $url): bool
    {
        return str_starts_with(strtolower($url), 'https://') && PublicUrl::hostOf($url) !== null;
    }
}
