<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\LegalGround;
use App\Domain\Ai\Tools\OpensMore;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Domain\Legal\Workspace\GroundingGate;
use App\Domain\Legal\Workspace\LegalDisclosure;
use App\Domain\Legal\Workspace\ObligationReading;
use App\Domain\Legal\Workspace\RemediationReading;
use App\Domain\Legal\Workspace\StandingReading;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use Illuminate\Support\Collection;

/**
 * "What should we do about it?" — a checklist of proposals, each naming who must decide it.
 *
 * §27's R27.15 and §30's R30.10. Every row is a proposal: it carries the gap, the obligation or
 * rule it answers to, the evidence that would close it, and the permission whose holder must
 * decide the act. Nothing here creates a task, assigns one, schedules one or submits one — and it
 * is worth being precise about why that is safe rather than merely intended.
 *
 * `AiTool` declares one execution method, `run()`, and its return type is `ToolResult`. There is
 * no shape a tool could take that writes. So the owner's autonomy level 3 — *the officer proposes
 * and a human decides* — is not enforced by this class's good behaviour; it is enforced by the
 * interface, and this class could not break it if it tried. What this class adds is the
 * information a human needs in order to be the one who decides: which authority the act requires.
 *
 * ## It reads the other two tools' answers rather than asking its own questions
 *
 * `StandingReading` and `ObligationReading` found the gaps and the reader has been shown them. A
 * remediation tool that went back to the database and found a *different* set of gaps would be
 * proposing work for a problem the answer above it did not report, and a reader cannot audit that.
 *
 * ## Confidential, because a proposal says whose gap it answers
 *
 * A list of what is to be done with nobody's name on it is one entity's work read as another's.
 */
final class LegalRemediationTool implements AiTool, OpensMore
{
    /** As many as an answer lists. The payload holds them all. */
    private const MOST_ROWS = 40;

    public function __construct(
        private readonly StandingReading $standing,
        private readonly ObligationReading $obligations,
        private readonly RemediationReading $remediation,
    ) {}

    public function key(): string
    {
        return 'legal_remediation_proposals';
    }

    public function purpose(): string
    {
        return 'Turns the gaps this platform found — a lapsed registration, a duty with no '
            .'registration on record, an overdue obligation, an obligation that could not be '
            .'evaluated, a jurisdiction with no approved rule pack — into proposals. Each names '
            .'the gap, what it answers to, the evidence that would close it and the permission '
            .'whose holder must decide it. These are proposals and nothing else: nothing has been '
            .'created, assigned, scheduled or submitted, and this platform cannot do any of those '
            .'from here. Present them as proposals for a person to decide, name the permission '
            .'each one needs, and never say that something has been filed, sent, scheduled or '
            .'actioned. Do not add a proposal the payload does not contain.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => new \stdClass,
            'required' => [],
            'additionalProperties' => false,
        ];
    }

    public function ceiling(): string
    {
        return Classification::CONFIDENTIAL;
    }

    public function permission(): ?string
    {
        // Reading what *could* be done costs `legal.view`. Deciding any of it costs the permission
        // the proposal itself names, on the module's own route, with that route's approval,
        // throttle and audit row — which is the whole point of returning the permission rather
        // than requiring it here.
        return Permissions::LEGAL_VIEW;
    }

    public function opens(array $arguments): array
    {
        // Which tax a lapsed registration is for. Without it the proposal says only that there is one.
        return [Permissions::TAX_VIEW_REGISTRATIONS];
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        LegalGround::oneOrTogether();
        $standing = $this->standing->read(taxes: RegistrationDisclosure::visibleTo($context->user));
        $obligations = $this->obligations->read();
        $proposed = $this->remediation->propose($standing, $obligations);

        $arabic = $context->isArabic();
        $entities = LegalEntity::query()->whereKey(array_filter(array_column($proposed['proposals'], 'legal_entity_id')))->orderBy('id')->get()->keyBy('id');
        $versions = LegalGround::versions(array_map(static fn (array $one): ?int => $one['answers_to']['rule_version_id'] ?? null, $proposed['proposals']));
        $citations = $this->citations($proposed, $entities, $versions, $arabic);

        // Whether an act is required is what the two readings above answer. This one only proposes, so
        // it is never more than uncertain, whatever rule the gap came from.
        $grounding = [
            'state' => GroundingGate::UNCERTAIN,
            'reason' => 'a_proposal_is_not_a_requirement',
            'said' => [
                'en' => 'A proposal does not say that the act is required. The standing and the duties say that, each with its own rule.',
                'ar' => 'الاقتراح لا يعني أن الإجراء مطلوب. فذلك ما يبيّنه الموقف والالتزامات، ولكل منها قاعدته.',
            ],
        ];

        $disclosure = LegalGround::disclosure(
            evidence: $citations,
            versions: $versions,
            grounding: $grounding,
            basis: [
                'en' => 'The assistant proposes, and a person who holds the permission named decides. No act is taken from here.',
                'ar' => 'يقترح المساعد، ويقرّر شخص يملك الصلاحية المذكورة. ولا يُتَّخذ أي إجراء من هنا.',
            ],
            lawAsOf: $standing['as_of'],
            dataAsOf: $obligations['as_of'],
            assumptions: [[
                'en' => 'Each proposal answers a gap found in the records here. A gap that cannot be seen here is not proposed against.',
                'ar' => 'يعالج كل اقتراح نقصاً وُجد في السجلات هنا. وما لا يُرى هنا لا يُقترَح بشأنه شيء.',
            ]],
            missing: $standing['coverage_unknown'] === [] ? null : [
                'en' => 'A place in scope has no approved rules, or an entity has no place on record, so all that is proposed for it is to settle that first.',
                'ar' => 'يوجد ضمن النطاق مكان بلا قواعد معتمدة أو كيان لم يُسجَّل مكانه، فلا يُقترح بشأنه إلا حسم ذلك أولاً.',
            ],
        );

        return new ToolResult(
            data: [
                'as_of' => $proposed['as_of'],
                'autonomy_level' => $proposed['autonomy_level'],
                'executed' => $proposed['executed'],
                'nothing_to_propose' => $proposed['nothing_to_propose'],
                'grounding' => LegalGround::told($grounding, $arabic),
                'columns' => LegalGround::columns($entities->count() > 1, [
                    ['gap', 'Gap', 'النقص', 'dimension'],
                    ['act', 'What is proposed', 'المقترح', 'dimension'],
                    ['closes', 'What would close it', 'ما يغلقه', 'dimension'],
                    ['decides', 'Who decides', 'صاحب القرار', 'dimension'],
                ]),
                'rows' => $this->rows($proposed, $entities, $arabic),
                'findings' => $proposed['proposals'],
                'disclosure' => $disclosure->toArray(),
            ],
            classification: Classification::CONFIDENTIAL,
            entities: LegalGround::identities($entities, $arabic),
            sources: $citations,
            note: LegalDisclosure::statement(),
            direction: 'Every row is a proposal awaiting a human decision. Name the permission '
                .'each needs. Never write that any of this has been done, filed, sent or '
                .'scheduled, and never offer to do it — you cannot.',
        );
    }

    /**
     * @param  array<string, mixed>  $proposed
     * @param  Collection<int, LegalEntity>  $entities
     * @return list<array<string, mixed>>
     */
    private function rows(array $proposed, Collection $entities, bool $arabic): array
    {
        $say = $arabic ? 'ar' : 'en';
        $catalogue = Permissions::catalogue();

        return array_map(static function (array $proposal) use ($entities, $catalogue, $say): array {
            $permission = $catalogue[$proposal['approving_permission']] ?? null;

            return ['group' => [
                'entity' => $entities->get($proposal['legal_entity_id'])?->displayName($say),
                'gap' => __('legal_answers.gap.'.$proposal['gap'], [], $say),
                'act' => $proposal['proposed_act'][$say],
                'closes' => $proposal['evidence_that_would_close_it'][$say],
                // By the name an administrator gives it out under. The key says nothing to a reader.
                'decides' => $permission === null ? $proposal['approving_permission'] : $permission[$say === 'ar' ? 2 : 1],
            ], 'metrics' => []];
        }, array_slice($proposed['proposals'], 0, self::MOST_ROWS));
    }

    /**
     * @param  array<string, mixed>  $proposed
     * @param  Collection<int, LegalEntity>  $entities
     * @param  Collection<int, LegalRuleVersion>  $versions
     * @return list<array<string, mixed>>
     */
    private function citations(array $proposed, Collection $entities, Collection $versions, bool $arabic): array
    {
        $out = $entities->map(static fn (LegalEntity $entity): array => LegalGround::citeEntity($entity, $arabic))->values()->all();
        $asked = array_filter(array_column(array_column($proposed['proposals'], 'answers_to'), 'obligation_id'));

        foreach (LegalObligation::query()->with('rule')->whereKey($asked)->orderBy('id')->get() as $duty) {
            $out[] = LegalGround::cite('legal_obligation', (int) $duty->id, trim($duty->calledWithoutTypedWords()[$arabic ? 'ar' : 'en'].' '.$duty->period_key), (int) $duty->legal_entity_id);
        }

        return [...$out, ...LegalGround::citeRules($versions, $arabic)];
    }
}
