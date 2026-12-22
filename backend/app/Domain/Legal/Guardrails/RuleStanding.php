<?php

declare(strict_types=1);

namespace App\Domain\Legal\Guardrails;

use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use App\Models\LegalSourceVersion;

/**
 * Whether a rule version may still be leaned on, and whether it could ever be refused over.
 *
 * Two questions that sound alike. A version can be good law today and still be no ground for
 * refusing anybody, because nobody official published it; and one that was a good ground when the
 * policy was approved can go out of force the next morning.
 */
final class RuleStanding
{
    public const NOT_ACTIVE = 'rule_version_no_longer_active';

    public const NOT_IN_FORCE = 'rule_version_not_in_force_on_this_date';

    public const SOURCE_QUIET = 'rule_source_not_checked_recently';

    public const SOURCE_GONE = 'rule_source_unreachable_or_withdrawn';

    /** @var list<string> */
    public const STALENESS = [self::NOT_ACTIVE, self::NOT_IN_FORCE, self::SOURCE_QUIET, self::SOURCE_GONE];

    /** The states of a source under which its text can no longer be vouched for. */
    private const LOST = ['unreachable', 'withdrawn'];

    /** Why this version should not be leaned on today, or null where it may. */
    public static function staleness(LegalRuleVersion $version, string $date): ?string
    {
        if (! $version->isActive()) {
            return self::NOT_ACTIVE;
        }

        if (! $version->spokeOn($date)) {
            return self::NOT_IN_FORCE;
        }

        foreach (self::sources($version) as $source) {
            if (in_array((string) $source->monitoring_state, self::LOST, true)) {
                return self::SOURCE_GONE;
            }

            if ($source->isStale()) {
                return self::SOURCE_QUIET;
            }
        }

        return null;
    }

    /**
     * Why this version may not be the ground for refusing an operation, or an empty list.
     *
     * The assistant's reading is refused by name whatever its status says. The database keeps such a
     * version from ever becoming active, and this does not rest on that: the two say the same thing
     * in two places because it is the one that matters most.
     *
     * @return list<string>
     */
    public static function problemsAsGrounds(?LegalRuleVersion $version, string $date): array
    {
        if ($version === null) {
            return ['refusing_needs_a_rule_version'];
        }

        $problems = [];

        if ($version->isProposal()) {
            $problems[] = 'rule_version_is_the_assistants_reading';
        }

        if (! $version->isActive() || $version->approval_id === null) {
            $problems[] = 'rule_version_is_not_approved';
        }

        // Approved by the same steps as the law, and nobody's law.
        if ($version->rule?->pack?->isSynthetic() === true) {
            $problems[] = 'rule_version_is_invented';
        }

        if (! self::hasOfficialSource($version)) {
            $problems[] = 'rule_version_cites_no_official_source';
        }

        if ($problems === [] && ($stale = self::staleness($version, $date)) !== null) {
            $problems[] = $stale;
        }

        return $problems;
    }

    public static function hasOfficialSource(LegalRuleVersion $version): bool
    {
        foreach ($version->sourceVersions()->with('source')->get() as $cited) {
            /** @var LegalSourceVersion $cited */
            if ($cited->isCitable() && $cited->source instanceof LegalSource && $cited->source->trust_tier === 'official') {
                return true;
            }
        }

        return false;
    }

    /** @return list<LegalSource> */
    private static function sources(LegalRuleVersion $version): array
    {
        $sources = [];

        foreach ($version->sourceVersions()->with('source')->get() as $cited) {
            if ($cited->source instanceof LegalSource) {
                $sources[(int) $cited->source->id] = $cited->source;
            }
        }

        return array_values($sources);
    }
}
