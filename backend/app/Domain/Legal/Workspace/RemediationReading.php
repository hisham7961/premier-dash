<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use Carbon\CarbonImmutable;

/**
 * Corrective actions as **proposals**, each naming the human who must decide it.
 *
 * §27's R27.15: propose corrective actions for a detected gap *"as explicit proposals only — each
 * naming the gap, the obligation or rule it answers to, the evidence that would close it and the
 * human authority required to act — and never execute, schedule or submit any of them from the AI
 * path."* §30's R30.10 says the same thing from the other end: every consequential step stops at
 * a pending approval and no agent or tool in the chain may perform it.
 *
 * ## Autonomy level 3, written down rather than assumed
 *
 * §3 adopted autonomy level 3: the officer proposes and a human decides. The guarantee that holds
 * it up is structural and sits below this class — `AiTool` declares one method, `run()`, which
 * returns a `ToolResult`, so there is no shape a tool could take to write anything. This class
 * cannot weaken that and does not try to. What it adds is the part a structural guarantee cannot
 * supply: *who* has to decide. A proposal that says "renew the licence" without saying that
 * `legal.approve_actions` is the authority for it leaves the reader to guess, and a reader
 * guessing at an authority is how an unauthorised filing gets made by a willing colleague.
 *
 * ## Why the permission is declared per gap kind and not per proposal
 *
 * The permission is a property of the *act*, not of the gap's severity or of who happened to be
 * reading. Recording the renewed registration on this platform is `legal.manage_entities`;
 * submitting anything to an authority is `legal.approve_actions`, which the catalogue describes
 * as *"the one key with an effect outside this platform: a filing, a submission, a
 * correspondence. Nothing leaves without it."* Mapping them here, in one table, means the
 * assistant's answer and the module's own route name the same authority for the same act.
 *
 * ## It proposes nothing it cannot ground
 *
 * A gap whose jurisdiction has no approved rule pack produces exactly one proposal — research the
 * law — and never a remediation step, because *"an AI suggestion is not law"* and a corrective
 * action for an obligation nobody has established is an invented obligation with a to-do list
 * attached.
 */
final class RemediationReading
{
    /** The owner's adopted level: the officer proposes, a human decides, nothing acts. */
    public const AUTONOMY_LEVEL = 3;

    /**
     * Gap kind => the authority that must decide the act answering it.
     *
     * @var array<string, string>
     */
    private const AUTHORITY = [
        'registration_lapsed' => Permissions::LEGAL_APPROVE_ACTIONS,
        'duty_applies_with_no_registration_on_record' => Permissions::LEGAL_APPROVE_ACTIONS,
        'obligation_overdue' => Permissions::LEGAL_APPROVE_ACTIONS,
        'obligation_undecided' => Permissions::LEGAL_MANAGE_ENTITIES,
        'no_legal_coverage' => Permissions::LEGAL_APPROVE_RULES,
        'no_jurisdiction_on_record' => Permissions::LEGAL_MANAGE_ENTITIES,
    ];

    /**
     * Turn what the two readings found into proposals.
     *
     * Takes the readings' own output rather than querying again, so a proposal can never name a
     * gap that the standing or obligation answer did not show the reader. Two surfaces disagreeing
     * about whether a gap exists is worse than either of them being wrong.
     *
     * @param  array<string, mixed>  $standing  the output of `StandingReading::read()`
     * @param  array<string, mixed>  $obligations  the output of `ObligationReading::read()`
     * @return array{as_of: string, autonomy_level: int, executed: bool,
     *               proposals: list<array<string, mixed>>, nothing_to_propose: bool}
     */
    public function propose(array $standing, array $obligations, ?CarbonImmutable $asOf = null): array
    {
        $asOf ??= BusinessTime::today();
        $proposals = [];

        foreach ((array) ($standing['coverage_unknown'] ?? []) as $uncovered) {
            if (($uncovered['jurisdiction_id'] ?? null) === null) {
                $proposals[] = $this->proposal(
                    gap: 'no_jurisdiction_on_record',
                    answersTo: null,
                    legalEntityId: is_numeric($uncovered['legal_entity_id'] ?? null) ? (int) $uncovered['legal_entity_id'] : null,
                    closes: [
                        'en' => 'The country or zone the entity is registered in, on its own record.',
                        'ar' => 'الدولة أو المنطقة المسجَّل فيها الكيان، مدوَّنةً في سجله.',
                    ],
                    act: [
                        'en' => 'Record where the entity is registered. Until then no law can be held against it, and nothing here says what is required of it.',
                        'ar' => 'سجّل مكان تسجيل الكيان. وحتى ذلك الحين لا يمكن قياسه على أي قانون، ولا شيء هنا يقرّر ما هو مطلوب منه.',
                    ],
                );

                continue;
            }

            $proposals[] = $this->proposal(
                gap: 'no_legal_coverage',
                answersTo: null,
                legalEntityId: is_numeric($uncovered['legal_entity_id'] ?? null)
                    ? (int) $uncovered['legal_entity_id']
                    : null,
                closes: [
                    'en' => 'An approved rule pack for this jurisdiction, with its source version '
                        .'accepted.',
                    'ar' => 'حزمة قواعد معتمدة لهذه الولاية القضائية، مع قبول نسخة مصدرها.',
                ],
                act: [
                    'en' => 'Research and approve this jurisdiction\'s rules before any position '
                        .'is stated for it. Until then nothing here says what is required.',
                    'ar' => 'ابحث قواعد هذه الولاية القضائية واعتمدها قبل تقرير أي موقف بشأنها. '
                        .'وحتى ذلك الحين لا شيء هنا يقرّر ما هو مطلوب.',
                ],
            );
        }

        foreach ((array) ($standing['gaps'] ?? []) as $gap) {
            $kind = (string) ($gap['gap'] ?? '');

            if (! array_key_exists($kind, self::AUTHORITY)) {
                continue;
            }

            $proposals[] = $this->proposal(
                gap: $kind,
                answersTo: null,
                legalEntityId: is_numeric($gap['legal_entity_id'] ?? null) ? (int) $gap['legal_entity_id'] : null,
                closes: $kind === 'registration_lapsed'
                    ? [
                        'en' => 'A current registration record for this kind, with its renewed '
                            .'validity dates.',
                        'ar' => 'سجل تسجيل سارٍ لهذا النوع، بتواريخ صلاحيته المجدَّدة.',
                    ]
                    : [
                        'en' => 'A registration on record in this jurisdiction, or a recorded '
                            .'exemption from the duty.',
                        'ar' => 'تسجيل مُدرَج في هذه الولاية القضائية، أو إعفاء مُسجَّل من الواجب.',
                    ],
                act: [
                    'en' => 'Confirm the position with the authority and record the outcome. '
                        .'Nothing is submitted from here.',
                    'ar' => 'أكّد الموقف لدى الجهة وسجّل النتيجة. ولا يُقدَّم شيء من هنا.',
                ],
                topic: isset($gap['topic']) && is_string($gap['topic']) ? $gap['topic'] : null,
                jurisdiction: isset($gap['jurisdiction']) && is_string($gap['jurisdiction'])
                    ? $gap['jurisdiction']
                    : null,
            );
        }

        foreach ((array) ($obligations['overdue'] ?? []) as $overdue) {
            $proposals[] = $this->proposalForObligation($overdue, 'obligation_overdue', [
                'en' => 'The filing itself, recorded against this obligation as evidence.',
                'ar' => 'الإقرار نفسه، مُسجَّلاً مقابل هذا الالتزام دليلاً.',
            ]);
        }

        foreach ((array) ($obligations['undecided'] ?? []) as $undecided) {
            $proposals[] = $this->proposalForObligation($undecided, 'obligation_undecided', [
                'en' => 'The inputs the determination could not read, recorded as dated facts.',
                'ar' => 'المدخلات التي تعذّر على التحديد قراءتها، مُسجَّلة وقائعَ مؤرَّخة.',
            ]);
        }

        return [
            'as_of' => $asOf->toDateString(),
            'autonomy_level' => self::AUTONOMY_LEVEL,
            // Stated on the payload rather than implied by its absence. A client rendering a
            // checklist should be able to show "none of this has been done" without inferring it.
            'executed' => false,
            'proposals' => $proposals,
            'nothing_to_propose' => $proposals === [],
        ];
    }

    /**
     * @param  array<string, mixed>  $obligation
     * @param  array{en: string, ar: string}  $closes
     * @return array<string, mixed>
     */
    private function proposalForObligation(array $obligation, string $kind, array $closes): array
    {
        $version = is_array($obligation['rule_version'] ?? null) ? $obligation['rule_version'] : null;

        return $this->proposal(
            gap: $kind,
            answersTo: [
                'obligation_id' => is_numeric($obligation['obligation_id'] ?? null)
                    ? (int) $obligation['obligation_id']
                    : null,
                'obligation_key' => isset($obligation['obligation_key']) && is_string($obligation['obligation_key'])
                    ? $obligation['obligation_key']
                    : null,
                'rule_version_id' => isset($version['version_id']) && is_numeric($version['version_id'])
                    ? (int) $version['version_id']
                    : null,
                'rule_key' => isset($version['rule_key']) && is_string($version['rule_key'])
                    ? $version['rule_key']
                    : null,
            ],
            legalEntityId: is_numeric($obligation['legal_entity_id'] ?? null)
                ? (int) $obligation['legal_entity_id']
                : null,
            closes: $closes,
            act: $kind === 'obligation_overdue'
                ? [
                    'en' => 'File it with the authority and record the filing. This platform '
                        .'submits nothing.',
                    'ar' => 'قدّمه إلى الجهة وسجّل التقديم. وهذه المنصة لا تقدّم شيئاً.',
                ]
                : [
                    'en' => 'Record the missing inputs so the duty can be evaluated. Until it is, '
                        .'it is unknown and not satisfied.',
                    'ar' => 'سجّل المدخلات الناقصة ليتسنّى تقييم الواجب. وإلى أن يُقيَّم فهو غير '
                        .'معلوم لا مستوفى.',
                ],
            topic: isset($obligation['topic']) && is_string($obligation['topic']) ? $obligation['topic'] : null,
            jurisdiction: isset($obligation['jurisdiction']) && is_string($obligation['jurisdiction'])
                ? $obligation['jurisdiction']
                : null,
        );
    }

    /**
     * @param  array<string, mixed>|null  $answersTo
     * @param  array{en: string, ar: string}  $closes
     * @param  array{en: string, ar: string}  $act
     * @return array<string, mixed>
     */
    private function proposal(
        string $gap,
        ?array $answersTo,
        ?int $legalEntityId,
        array $closes,
        array $act,
        ?string $topic = null,
        ?string $jurisdiction = null,
    ): array {
        return [
            'gap' => $gap,
            'legal_entity_id' => $legalEntityId,
            'topic' => $topic,
            'jurisdiction' => $jurisdiction,
            'answers_to' => $answersTo,
            'evidence_that_would_close_it' => $closes,
            'proposed_act' => $act,
            'approving_permission' => self::AUTHORITY[$gap],
            // Three fields a client must not have to infer. A proposal is not a task, has no
            // assignee and has not been scheduled: §30's shared approval primitive is where an
            // accepted proposal becomes work, and that transition is a reader's own request.
            'is_proposal_only' => true,
            'scheduled' => false,
            'submitted' => false,
        ];
    }
}
