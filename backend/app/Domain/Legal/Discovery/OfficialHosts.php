<?php

declare(strict_types=1);

namespace App\Domain\Legal\Discovery;

use App\Domain\Legal\Fetch\SourceFetcher;
use App\Domain\Legal\PublicUrl;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalHostRule;
use App\Models\LegalSource;
use App\Models\LegalSourceVersion;

/**
 * The sites that are known to be a public body's.
 *
 * A page is official by who publishes it, and never by what it says or by the letters its address ends in. So a
 * site is known here only by a public body an approved text names, by a source a reviewer accepted, or by a
 * person who may say so. What anybody says of a site can be taken back: a refused one is official to nobody.
 */
final class OfficialHosts
{
    /** @var array<string, OfficialHost>|null */
    private ?array $known = null;

    /** @var list<array{host: string, with_subdomains: bool, standing: string, jurisdiction_id: ?int, start: ?string}>|null */
    private ?array $rules = null;

    public function of(string $host): ?OfficialHost
    {
        $host = self::bare($host);

        if ($this->isRefused($host)) {
            return null;
        }

        $rule = $this->ruleFor($host);

        return $rule === null
            ? $this->known()[$host] ?? null
            : new OfficialHost($host, OfficialHost::LISTED_SITE, (int) $rule['jurisdiction_id'], $this->known()[$host]->authorityId ?? null, $rule['start']);
    }

    public function isOfficial(string $host): bool
    {
        return $this->of($host) !== null;
    }

    /** Whether a public body of the place, or of one it lies in, publishes there. */
    public function publishesFor(string $host, Jurisdiction $place): bool
    {
        $official = $this->of($host);

        return $official !== null && in_array($official->jurisdictionId, array_map(static fn (Jurisdiction $one): int => (int) $one->id, $place->lineage()), true);
    }

    /** A person said the law is not read there, or the operator did not name it where he named others. */
    public function isRefused(string $host): bool
    {
        return ($this->ruleFor(self::bare($host))['standing'] ?? null) === LegalHostRule::REFUSED
            || (! SourceFetcher::mayReach($host) && ! SourceFetcher::mayReach(self::bare($host)));
    }

    /**
     * The sites of one place, in the order they are walked: those a person listed, then the rest.
     *
     * @return list<OfficialHost>
     */
    public function ofPlace(int $jurisdictionId): array
    {
        $hosts = [
            ...array_column(array_filter($this->rules(), static fn (array $rule): bool => $rule['standing'] === LegalHostRule::OFFICIAL), 'host'),
            ...array_keys($this->known()),
        ];
        $found = array_filter(array_map($this->of(...), array_values(array_unique($hosts))));

        return array_values(array_filter($found, static fn (OfficialHost $one): bool => $one->jurisdictionId === $jurisdictionId));
    }

    /** @return list<int> the places a public site is known of */
    public function places(): array
    {
        return array_values(array_unique(array_filter([
            ...array_map(static fn (OfficialHost $one): int => $one->jurisdictionId, array_values($this->known())),
            ...array_map(static fn (array $rule): int => (int) $rule['jurisdiction_id'], $this->rules()),
        ])));
    }

    public function forget(): void
    {
        $this->known = $this->rules = null;
    }

    /** @return array{host: string, with_subdomains: bool, standing: string, jurisdiction_id: ?int, start: ?string}|null */
    private function ruleFor(string $host): ?array
    {
        $best = null;

        foreach ($this->rules() as $rule) {
            $fits = $rule['host'] === $host || ($rule['with_subdomains'] && str_ends_with($host, '.'.$rule['host']));

            // The one that says most about this host is the one that holds.
            if ($fits && ($best === null || strlen($rule['host']) > strlen($best['host']))) {
                $best = $rule;
            }
        }

        return $best;
    }

    /** @return list<array{host: string, with_subdomains: bool, standing: string, jurisdiction_id: ?int, start: ?string}> */
    private function rules(): array
    {
        return $this->rules ??= array_values(LegalHostRule::query()->orderBy('host')->get()->map(static fn (LegalHostRule $rule): array => [
            'host' => self::bare($rule->host), 'with_subdomains' => $rule->with_subdomains, 'standing' => $rule->standing,
            'jurisdiction_id' => $rule->jurisdiction_id, 'start' => $rule->start_address,
        ])->all());
    }

    /** @return array<string, OfficialHost> */
    private function known(): array
    {
        if ($this->known !== null) {
            return $this->known;
        }

        $known = [];

        $sources = LegalSource::query()->where('review_state', LegalSource::ACCEPTED)->whereIn('trust_tier', LegalSource::AUTHORITATIVE_TIERS)
            ->whereNotNull('fetch_host')->whereNotNull('jurisdiction_id')->orderBy('id')->get(['fetch_host', 'jurisdiction_id', 'authority_id']);

        foreach ($sources as $source) {
            $host = self::bare((string) $source->fetch_host);
            $known[$host] ??= new OfficialHost($host, OfficialHost::ACCEPTED_SOURCE, (int) $source->jurisdiction_id, $source->authority_id);
        }

        $bodies = LegalAuthority::query()->whereNotNull('website')->whereNotNull('jurisdiction_id')
            ->whereHas('sourceVersion', static fn ($text) => $text->whereIn('status', LegalSourceVersion::CITABLE))
            ->orderBy('id')->get(['id', 'jurisdiction_id', 'website']);

        foreach ($bodies as $body) {
            $host = PublicUrl::hostOf((string) $body->website);

            if ($host !== null) {
                $known[self::bare($host)] = new OfficialHost(self::bare($host), OfficialHost::NAMED_AUTHORITY, (int) $body->jurisdiction_id, (int) $body->id);
            }
        }

        return $this->known = $known;
    }

    private static function bare(string $host): string
    {
        return (string) preg_replace('/^www\./', '', mb_strtolower(trim($host)));
    }
}
