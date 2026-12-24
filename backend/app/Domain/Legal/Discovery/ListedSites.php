<?php

declare(strict_types=1);

namespace App\Domain\Legal\Discovery;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\PublicUrl;
use App\Models\LegalHostRule;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The sites somebody named: one that a public body of a place publishes on, or one that is never read for law.
 *
 * And the limits under which law is looked for where no company asked. All of it is the installation's, is changed by
 * whoever answers for its settings, and is written on the trail with what stood before.
 */
final readonly class ListedSites
{
    public const LIMITS_SET = 'legal.law_research.limits_set';

    public const LISTED = 'legal.host_rule.listed';

    public const REMOVED = 'legal.host_rule.removed';

    private const TRAILED = ['host', 'with_subdomains', 'standing', 'jurisdiction_id', 'start_address'];

    public function __construct(private AuditLogger $audit) {}

    /** @return Collection<int, LegalHostRule> */
    public function all(): Collection
    {
        return LegalHostRule::query()->with(['jurisdiction:id,name,name_ar', 'setter:id,name'])->orderBy('host')->get();
    }

    /**
     * @param  array<string, mixed>  $said  as LawResearchController checked it
     * @return array{0: ?LegalHostRule, 1: list<string>}
     */
    public function list(array $said, User $by): array
    {
        $named = mb_strtolower(trim((string) $said['host']));
        $host = PublicUrl::hostOf('https://'.$named.'/');
        $start = filled($said['start_address'] ?? null) ? trim((string) $said['start_address']) : null;

        $problem = match (true) {
            $host === null, $host !== $named, preg_match('/^[a-z0-9_-]+(\.[a-z0-9_-]+)+$/', $host) !== 1 => 'not_a_site',
            $start !== null && (! str_starts_with($start, 'https://') || self::bare(PublicUrl::hostOf($start)) !== self::bare($host)) => 'not_a_site',
            $said['standing'] === LegalHostRule::OFFICIAL && ($said['jurisdiction_id'] ?? null) === null => 'site_needs_a_place',
            default => null,
        };

        if ($problem !== null) {
            return [null, [$problem]];
        }

        try {
            $rule = DB::transaction(static fn (): LegalHostRule => LegalHostRule::query()->create([
                'host' => self::bare($host), 'with_subdomains' => (bool) ($said['with_subdomains'] ?? false), 'standing' => $said['standing'],
                'jurisdiction_id' => $said['jurisdiction_id'] ?? null, 'start_address' => $start,
                'note' => filled($said['note'] ?? null) ? trim((string) $said['note']) : null, 'set_by' => $by->id,
            ]));
        } catch (UniqueConstraintViolationException) {
            return [null, ['site_is_listed']];
        }

        $this->audit->log(self::LISTED, $rule, [], $rule->only(self::TRAILED), $by);

        return [$rule->load(['jurisdiction:id,name,name_ar', 'setter:id,name']), []];
    }

    public function remove(LegalHostRule $rule, User $by): void
    {
        $this->audit->log(self::REMOVED, $rule, $rule->only(self::TRAILED), [], $by);
        $rule->delete();
    }

    /** @param  array<string, int>  $limits  only those that change */
    public function setLimits(bool $isUnattended, array $limits, User $by): void
    {
        $before = LawLimits::now();
        LawLimits::set($isUnattended, array_map(intval(...), [...$before->limits, ...$limits]), (int) $by->id);
        $this->audit->log(self::LIMITS_SET, null, ['is_unattended' => $before->isUnattended, ...$before->limits], ['is_unattended' => $isUnattended, ...LawLimits::now()->limits], $by);
    }

    private static function bare(?string $host): string
    {
        return (string) preg_replace('/^www\./', '', (string) $host);
    }
}
