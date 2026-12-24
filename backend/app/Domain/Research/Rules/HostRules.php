<?php

declare(strict_types=1);

namespace App\Domain\Research\Rules;

use App\Domain\Access\AuditLogger;
use App\Domain\Research\PageRead;
use App\Domain\Research\SourceKind;
use App\Domain\Research\Way\Address;
use App\Domain\Research\Why;
use App\Models\ResearchHost;
use App\Models\User;
use InvalidArgumentException;

/** Which sites may be read, which not, and how gently. What a person decides is noted with who decided it. */
final class HostRules
{
    /** What may be said of a host beside whether it is open. */
    private const SAID = ['with_subdomains', 'closed_paths', 'may_render', 'kind', 'publisher', 'licence', 'terms_address',
        'excerpt_length', 'keep_days', 'keeps_wording', 'seconds_between', 'pages_a_day'];

    public function __construct(private readonly OwnSystems $own, private readonly AuditLogger $audit) {}

    public function of(string $host): ResearchHost
    {
        return ResearchHost::query()->firstOrCreate(['host' => $host], ['kind' => SourceKind::known($host)]);
    }

    /**
     * Why an address may not be read, as far as we decide it ourselves.
     *
     * @return array{string, string}|null state and reason
     */
    public function whyNot(Address $address): ?array
    {
        foreach ($this->own->doors() as $host => $paths) {
            if ($address->host === $host && array_any($paths, static fn (string $path): bool => self::isUnder($address->path, $path))) {
                return [PageRead::REFUSED, Why::OWN_SYSTEM];
            }
        }

        foreach ((array) config('premier.research.never_hosts') as $never) {
            if ($address->host === $never || str_ends_with($address->host, '.'.$never)) {
                return [PageRead::REFUSED, Why::EXCLUDED];
            }
        }

        foreach ($this->rulesFor($address->host) as $rule) {
            $no = match (true) {
                $rule->standing === ResearchHost::EXCLUDED => [PageRead::REFUSED, Why::EXCLUDED],
                $rule->standing === ResearchHost::PAUSED => [PageRead::PAUSED, Why::HOST_PAUSED],
                array_any((array) $rule->closed_paths, static fn (string $path): bool => self::isUnder($address->path, $path)) => [PageRead::REFUSED, Why::PATH_CLOSED],
                default => null,
            };

            if ($no !== null) {
                return $no;
            }
        }

        return null;
    }

    public function exclude(ResearchHost $host, string $because, User $by): void
    {
        $this->stand($host, ResearchHost::EXCLUDED, $because, $by);
    }

    public function pause(ResearchHost $host, string $because, User $by): void
    {
        $this->stand($host, ResearchHost::PAUSED, $because, $by);
    }

    /** Open again, and without the rest it was given after errors. */
    public function open(ResearchHost $host, User $by): void
    {
        $this->stand($host, ResearchHost::OPEN, null, $by, ['failures' => 0, 'rests_until' => null]);
    }

    /** @param  array<string, mixed>  $said  of {@see self::SAID} */
    public function describe(ResearchHost $host, array $said, User $by): void
    {
        $unknown = array_diff(array_keys($said), self::SAID);

        if ($unknown !== [] || ! in_array($said['kind'] ?? SourceKind::UNKNOWN, SourceKind::all(), true)) {
            throw new InvalidArgumentException('That is nothing that can be said of a host: '.implode(', ', $unknown));
        }

        $before = $host->getAttributes();
        $host->update($said);
        $this->audit->logChange('research.host_changed', $host, $before, $by);
    }

    /** @param  array<string, mixed>  $with */
    private function stand(ResearchHost $host, string $standing, ?string $because, User $by, array $with = []): void
    {
        if ($standing !== ResearchHost::OPEN && ! in_array($because, ResearchHost::REASONS, true)) {
            throw new InvalidArgumentException('A host is closed for one of the known reasons.');
        }

        $before = $host->getAttributes();
        $host->update(['standing' => $standing, 'standing_because' => $because, 'standing_since' => now(), ...$with]);
        $this->audit->logChange('research.host_changed', $host, $before, $by);
    }

    /** @return list<ResearchHost> the host itself, and those above it whose rule was said to reach down */
    private function rulesFor(string $host): array
    {
        $above = [];

        for ($rest = $host; ($dot = strpos($rest, '.')) !== false;) {
            $rest = substr($rest, $dot + 1);
            $above[] = $rest;
        }

        return array_values(ResearchHost::query()->where('host', $host)
            ->orWhere(static fn ($query) => $query->whereIn('host', $above)->where('with_subdomains', true))->get()->all());
    }

    /** `/shop` is `/shop` and what is under it, not `/shopping`. */
    private static function isUnder(string $path, string $beginning): bool
    {
        $beginning = '/'.trim($beginning, '/');
        $path = mb_strtolower(rawurldecode($path));

        return $beginning === '/' || $path === mb_strtolower($beginning)
            || array_any(['/', '?'], static fn (string $next): bool => str_starts_with($path, mb_strtolower($beginning).$next));
    }
}
