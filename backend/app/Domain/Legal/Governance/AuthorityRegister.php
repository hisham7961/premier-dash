<?php

declare(strict_types=1);

namespace App\Domain\Legal\Governance;

use App\Models\LegalGovernanceAct;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Who could bind a company on a day: its signatories and those it delegated to.
 *
 * Read from the decisions that gave the authority and the ones that ended it, and kept nowhere
 * else. A list of signatories beside the decisions would be a second answer to one question, and
 * the day the two differed nobody could say which had been signed.
 *
 * This is authority in law. What somebody may do on this platform is a permission, and nothing here
 * is read by anything that grants one.
 */
final class AuthorityRegister
{
    public const IN_FORCE = 'in_force';

    public const NOT_YET = 'not_yet';

    public const ENDED = 'ended';

    /** Recorded before a mandate had to say since when. It answers for no day. */
    public const UNDATED = 'undated';

    public const STATES = [self::IN_FORCE, self::NOT_YET, self::ENDED, self::UNDATED];

    public const BY_ITS_TERM = 'term';

    public const BY_REVOCATION = 'revoked';

    public const BY_ANOTHER = 'replaced';

    public const ENDINGS = [self::BY_ITS_TERM, self::BY_REVOCATION, self::BY_ANOTHER];

    /** What stands on record. A draft gave nobody anything, and one taken back never did. */
    private const ON_RECORD = [LegalGovernanceAct::RECORDED, LegalGovernanceAct::SUPERSEDED];

    /**
     * Every authority ever recorded, and where each one stood on the day.
     *
     * @return list<array{act: LegalGovernanceAct, state: string, from: ?string, to: ?string,
     *     because: ?string, ended_by: ?LegalGovernanceAct}>
     */
    public static function on(int $entityId, string $date): array
    {
        $given = LegalGovernanceAct::query()
            ->where('legal_entity_id', $entityId)
            ->whereIn('kind', ActReferences::AUTHORITIES)
            ->whereIn('record_state', self::ON_RECORD)
            ->with('authorisedBy')
            ->orderBy('operative_from')->orderBy('id')
            ->get();

        $after = LegalGovernanceAct::query()
            ->where('legal_entity_id', $entityId)
            ->whereIn('supersedes_act_id', $given->modelKeys())
            ->whereIn('record_state', self::ON_RECORD)
            ->orderBy('id')
            ->get()
            ->toBase()
            ->groupBy('supersedes_act_id');

        return $given->toBase()
            ->map(static fn (LegalGovernanceAct $act): array => self::standing($act, $after->get($act->id) ?? collect(), $date))
            ->values()->all();
    }

    /**
     * @param  Collection<int, LegalGovernanceAct>  $after  what ended it or took its place
     * @return array{act: LegalGovernanceAct, state: string, from: ?string, to: ?string, because: ?string, ended_by: ?LegalGovernanceAct}
     */
    private static function standing(LegalGovernanceAct $act, Collection $after, string $date): array
    {
        $from = self::since($act);
        $to = $act->operative_to?->toDateString();
        $because = $to === null ? null : self::BY_ITS_TERM;
        // The first of them to take effect. What happened to it after that happened to nothing.
        $next = $after->sortBy(static fn (LegalGovernanceAct $later): string => self::since($later) ?? '')->first();
        $began = $next === null ? null : self::since($next);
        $last = $began === null ? null : CarbonImmutable::parse($began)->subDay()->toDateString();
        // Ended on a day nobody wrote down. Somebody whose authority may be gone is not shown as
        // holding it.
        $undatedEnd = $next !== null && $began === null;

        if ($undatedEnd || ($last !== null && ($to === null || $last < $to))) {
            $to = $last;
            $because = $next->kind === GovernanceActKind::AUTHORITY_REVOCATION ? self::BY_REVOCATION : self::BY_ANOTHER;
        } else {
            $next = null;
        }

        return [
            'act' => $act,
            'state' => match (true) {
                $from === null => self::UNDATED,
                $undatedEnd, $to !== null && $to < $date => self::ENDED,
                $from > $date => self::NOT_YET,
                default => self::IN_FORCE,
            },
            'from' => $from,
            'to' => $to,
            'because' => $because,
            'ended_by' => $next,
        ];
    }

    private static function since(LegalGovernanceAct $act): ?string
    {
        return ($act->operative_from ?? $act->decided_on)?->toDateString();
    }
}
