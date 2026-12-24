<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\LegalRuleRegistry;
use App\Domain\Legal\Rules\RuleWords;
use App\Models\Approval;
use App\Models\CountryPackVersion;
use App\Models\LegalRuleVersion;
use App\Models\LegalRuleVersionSource;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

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

    private const RULE_LOADS = ['rule.pack.jurisdiction', 'packVersion.activator', 'recorder', 'reviewer', 'approval.decider'];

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
        return $this->ofRules([$version])[(int) $version->id];
    }

    /**
     * The same for a list of them, asked of the database once.
     *
     * @param  iterable<LegalRuleVersion>  $versions
     * @return array<int, array{steps: list<array<string, mixed>>, next: ?array<string, mixed>, approval: ?array<string, mixed>}>
     */
    public function ofRules(iterable $versions): array
    {
        $versions = (new Collection($versions))->loadMissing(self::RULE_LOADS);
        $ids = $versions->modelKeys();
        $approvals = self::standing(ApprovalOperation::RULE_ACTIVATE, 'legal_rule_version', $ids);
        // By rule: whether every accepted text it quotes has been compared with the original. A rule
        // that quotes none is not among them.
        $texts = LegalRuleVersionSource::query()
            ->join('legal_source_versions as text', 'text.id', '=', 'legal_rule_version_sources.legal_source_version_id')
            ->whereIn('legal_rule_version_id', $ids)
            ->whereIn('text.status', LegalSourceVersion::CITABLE)
            ->groupBy('legal_rule_version_id')
            ->selectRaw('legal_rule_version_id, bool_and(premier_text_is_verified(text.id)) as compared')
            ->toBase()
            ->pluck('compared', 'legal_rule_version_id');
        $paths = [];

        foreach ($versions as $version) {
            $asked = $version->isReadable() ? null : $approvals->get($version->id);
            $paths[(int) $version->id] = $this->pathOf(
                $version,
                $asked !== null && self::isAbout($asked, $this->rules->activationPayload($version)) ? $asked : null,
                $texts->has($version->id),
                $texts->get($version->id) === true,
            );
        }

        return $paths;
    }

    /** @return array{steps: list<array<string, mixed>>, next: ?array<string, mixed>, approval: ?array<string, mixed>} */
    private function pathOf(LegalRuleVersion $version, ?Approval $approval, bool $cites, bool $compared): array
    {
        $pack = $version->rule?->pack;
        $place = $pack?->jurisdiction;
        $published = $version->packVersion;
        $readable = $version->isReadable();
        $cases = $version->cases ?? [];
        $tried = $place === null || $cases === [] ? null : $this->cases->run($version, $place);
        $approver = $version->approval?->decider;

        $path = self::told([
            self::step('written', true, self::KEEPER, $version->recorder, $version->recorded_at),
            ...($version->isProposal() ? [self::step('claimed', false, self::SIGNER)] : []),
            ...($pack?->isSynthetic() === true ? [] : [
                self::step('cited', $readable || $cites, self::KEEPER),
                // In force, its texts are still to be compared. Replaced since, it only says that they were not.
                $compared || ! $readable || ($cites && $version->isActive())
                    ? self::step('compared', $compared, self::KEEPER)
                    : self::notAskedThen('compared'),
            ]),
            self::step('dated', $version->effective_from !== null, self::KEEPER),
            $cases === [] && $readable
                ? self::notAskedThen('tested')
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

        // One whose law could not be had waits for nothing. It is taken up again by saying so.
        return in_array($version->status, LegalRuleVersion::WITHOUT_LAW, true) ? self::givenUp($path) : $path;
    }

    /**
     * @param  array{steps: list<array<string, mixed>>, next: ?array<string, mixed>, approval: ?array<string, mixed>}  $path
     * @return array{steps: list<array<string, mixed>>, next: null, approval: ?array<string, mixed>}
     */
    private static function givenUp(array $path): array
    {
        return [
            ...$path,
            'steps' => array_map(static fn (array $step): array => $step['state'] === self::NOW ? [...$step, 'state' => self::LATER] : $step, $path['steps']),
            'next' => null,
        ];
    }

    /**
     * @return array{steps: list<array<string, mixed>>, next: ?array<string, mixed>, approval: ?array<string, mixed>}
     */
    public function ofPack(CountryPackVersion $version): array
    {
        $version->loadMissing(['pack', 'recorder', 'reviewer', 'activator', 'approval.decider']);
        $readable = $version->isReadable();
        $approval = $readable ? null : self::standing(ApprovalOperation::COUNTRY_PACK_PUBLISH, 'country_pack_version', [(int) $version->id])->first();
        $approval = $approval !== null && self::isAbout($approval, $this->packs->publicationPayload($version)) ? $approval : null;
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

    /**
     * The approvals that still stand: asked for or given, not spent, not run out. By what they are about.
     *
     * @param  list<int>  $ids
     * @return Collection<int, Approval>
     */
    private static function standing(string $operation, string $type, array $ids): Collection
    {
        return Approval::query()
            ->forOperation($operation)
            ->where('subject_type', $type)
            ->whereIn('subject_id', $ids)
            ->whereIn('status', [Approval::PENDING, Approval::APPROVED])
            ->whereNull('consumed_at')
            ->with(['requester:id,name', 'decider:id,name'])
            // The last one asked for stands in for the ones before it.
            ->orderBy('id')
            ->get()
            ->filter(static fn (Approval $approval): bool => ! $approval->hasExpired() && ($approval->isPending() || app(ApprovalGate::class)->stillGivenBy($approval)))
            ->keyBy('subject_id');
    }

    /**
     * One given for an earlier wording is not this one's, and saying "approved" of it would send
     * somebody to a door that is shut.
     *
     * @param  array<string, mixed>  $payload
     */
    private static function isAbout(Approval $approval, array $payload): bool
    {
        return hash_equals((string) $approval->payload_digest, ApprovalDigest::of($payload));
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
     * What is asked of a rule today and was not when this one was put in force. It stays in force.
     *
     * @return array<string, mixed>
     */
    private static function notAskedThen(string $step): array
    {
        return ['step' => $step, 'state' => self::OPEN, 'permission' => self::KEEPER, 'by' => null, 'at' => null, 'note' => RuleWords::say('not_asked_then.'.$step)];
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
