<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\LegalRuleRegistry;
use App\Domain\Legal\Rules\RuleWords;
use App\Models\Approval;
use App\Models\CountryPackVersion;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * How far a rule or a pack has come towards being law here, and the one thing to do next.
 *
 * Each step is a different person's: writing, checking against the text and trying out belong to
 * whoever keeps the law, and answering for a model's draft, approving and putting in force belong to
 * whoever may sign. Saying which step is next, and whose it is, is what keeps a finished draft from
 * waiting for somebody who does not know that it waits.
 *
 * Nothing is decided here. The registries refuse what is not ready, whatever this says.
 */
final readonly class PathToForce
{
    public const DONE = 'done';

    public const NOW = 'now';

    public const LATER = 'later';

    /** Not asked of it when it was put in force, and worth having. */
    public const OPEN = 'open';

    private const KEEPER = Permissions::LEGAL_MANAGE_JURISDICTIONS;

    private const SIGNER = Permissions::LEGAL_APPROVE_RULES;

    public function __construct(
        private LegalRuleRegistry $rules,
        private CountryPackRegistry $packs,
        private RuleCases $cases,
    ) {}

    /**
     * @return array{steps: list<array<string, mixed>>, next: ?array<string, mixed>, approval: ?array<string, mixed>}
     */
    public function ofRule(LegalRuleVersion $version): array
    {
        $version->loadMissing(['rule.pack.jurisdiction', 'packVersion.activator', 'recorder', 'reviewer', 'approval.decider']);
        $pack = $version->rule?->pack;
        $place = $pack?->jurisdiction;
        $published = $version->packVersion;
        $readable = $version->isReadable();
        $approval = $readable ? null : self::approvalFor(
            ApprovalOperation::RULE_ACTIVATE,
            'legal_rule_version',
            (int) $version->id,
            $this->rules->activationPayload($version),
        );
        $cases = $version->cases ?? [];
        $tried = $place === null || $cases === [] ? null : $this->cases->run($version, $place);
        $approver = $version->approval?->decider;

        return self::told([
            self::step('written', true, self::KEEPER, $version->recorder, $version->recorded_at),
            ...($version->isProposal() ? [self::step('claimed', false, self::SIGNER)] : []),
            ...($pack?->isSynthetic() === true ? [] : [self::step('cited', $readable || self::cites($version), self::KEEPER)]),
            self::step('dated', $version->effective_from !== null, self::KEEPER),
            $cases === [] && $readable
                ? ['step' => 'tested', 'state' => self::OPEN, 'permission' => self::KEEPER, 'by' => null, 'at' => null]
                : self::step('tested', $cases !== [] && ($tried['failed'] ?? 0) === 0, self::KEEPER),
            self::step(
                'reviewed',
                $readable || in_array($version->status, [LegalRuleVersion::VERIFIED, LegalRuleVersion::REVIEWED], true),
                self::KEEPER,
                $version->reviewer,
                $version->reviewed_at,
            ),
            self::step('asked', $readable || $approval !== null, self::SIGNER, $approval?->requester, $approval?->requested_at),
            self::step(
                'approved',
                $readable || $approval?->isApproved() === true,
                self::SIGNER,
                $approval !== null ? $approval->decider : $approver,
                $approval !== null ? $approval->decided_at : $version->approval?->decided_at,
            ),
            self::step('in_force', $readable, self::SIGNER, null, $version->activated_at),
            self::step('published', $published?->isReadable() === true, self::SIGNER, $published?->activator, $published?->activated_at),
        ], $approval);
    }

    /**
     * @return array{steps: list<array<string, mixed>>, next: ?array<string, mixed>, approval: ?array<string, mixed>}
     */
    public function ofPack(CountryPackVersion $version): array
    {
        $version->loadMissing(['pack', 'recorder', 'reviewer', 'activator', 'approval.decider']);
        $readable = $version->isReadable();
        $approval = $readable ? null : self::approvalFor(
            ApprovalOperation::COUNTRY_PACK_PUBLISH,
            'country_pack_version',
            (int) $version->id,
            $this->packs->publicationPayload($version),
        );
        $rules = $version->ruleVersions()->count();
        $tried = $readable || ($rules > 0 && PackDryRuns::problemsWith($version) === []);
        $run = PackDryRuns::last($version);

        return self::told([
            self::step('written', true, self::KEEPER, $version->recorder, $version->recorded_at),
            self::step('filled', $readable || $rules > 0, self::KEEPER),
            self::step('dated', $version->effective_from !== null, self::KEEPER),
            self::step('tried_out', $tried, self::KEEPER, $tried ? $run?->runner : null, $tried ? $run?->ran_at : null),
            self::step(
                'reviewed',
                $readable || in_array($version->status, [CountryPackVersion::VERIFIED, CountryPackVersion::REVIEWED], true),
                self::KEEPER,
                $version->reviewer,
                $version->reviewed_at,
            ),
            self::step('asked', $readable || $approval !== null, self::SIGNER, $approval?->requester, $approval?->requested_at),
            self::step(
                'approved',
                $readable || $approval?->isApproved() === true,
                self::SIGNER,
                $approval !== null ? $approval->decider : $version->approval?->decider,
                $approval !== null ? $approval->decided_at : $version->approval?->decided_at,
            ),
            self::step('put_out', $readable, self::SIGNER, $version->activator, $version->activated_at),
        ], $approval);
    }

    /** Whether it names at least one text somebody has accepted. */
    private static function cites(LegalRuleVersion $version): bool
    {
        return $version->sourceVersions()
            ->whereIn('legal_source_versions.status', LegalSourceVersion::CITABLE)
            ->exists();
    }

    /**
     * The approval that still stands for this wording: asked for or given, not spent, not run out.
     *
     * One given for an earlier wording is not this one's, and saying "approved" of it would send
     * somebody to a door that is shut.
     *
     * @param  array<string, mixed>  $payload
     */
    private static function approvalFor(string $operation, string $type, int $id, array $payload): ?Approval
    {
        $approval = Approval::query()
            ->forOperation($operation)
            ->forSubject($type, $id)
            ->whereIn('status', [Approval::PENDING, Approval::APPROVED])
            ->whereNull('consumed_at')
            ->with(['requester:id,name', 'decider:id,name'])
            ->orderByDesc('id')
            ->first();

        return $approval instanceof Approval
            && ! $approval->hasExpired()
            && hash_equals((string) $approval->payload_digest, ApprovalDigest::of($payload))
                ? $approval
                : null;
    }

    /** @return array<string, mixed> */
    private static function step(string $step, bool $done, string $permission, ?User $by = null, ?CarbonInterface $at = null): array
    {
        return [
            'step' => $step,
            'state' => $done ? self::DONE : self::LATER,
            'permission' => $permission,
            'by' => $done ? $by?->name : null,
            'at' => $done ? $at?->toIso8601String() : null,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $steps
     * @return array{steps: list<array<string, mixed>>, next: ?array<string, mixed>, approval: ?array<string, mixed>}
     */
    private static function told(array $steps, ?Approval $approval): array
    {
        $next = null;

        foreach ($steps as $place => $step) {
            if ($step['state'] === self::LATER && $next === null) {
                $steps[$place]['state'] = self::NOW;
                $next = ['step' => $step['step'], 'permission' => $step['permission'], ...RuleWords::say('next.'.$step['step'])];
            }

            $steps[$place]['name'] = RuleWords::say('step.'.$step['step']);
        }

        return [
            'steps' => $steps,
            'next' => $next,
            'approval' => $approval === null ? null : [
                'id' => (int) $approval->id,
                'status' => $approval->status,
                'expires_at' => $approval->expires_at?->toIso8601String(),
            ],
        ];
    }
}
