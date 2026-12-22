<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Legal\Workspace\LegalDisclosure;
use App\Domain\Legal\Workspace\ObligationReading;
use App\Domain\Legal\Workspace\RemediationReading;
use App\Domain\Legal\Workspace\StandingReading;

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
 * ## Internal, because a proposal names an act and not a party
 *
 * The gaps it proposes against are a topic, a jurisdiction, an obligation key and a registration
 * kind. The entity id travels; the entity name does not need to, because the proposal is about
 * what to do rather than about whom. Declared `internal` on that basis, which is the honest
 * reading of a payload with no party in it.
 */
final class LegalRemediationTool implements AiTool
{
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
        return Classification::INTERNAL;
    }

    public function permission(): ?string
    {
        // Reading what *could* be done costs `legal.view`. Deciding any of it costs the permission
        // the proposal itself names, on the module's own route, with that route's approval,
        // throttle and audit row — which is the whole point of returning the permission rather
        // than requiring it here.
        return Permissions::LEGAL_VIEW;
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        $standing = $this->standing->read();
        $obligations = $this->obligations->read();
        $proposed = $this->remediation->propose($standing, $obligations);

        $arabic = $context->isArabic();

        $disclosure = new LegalDisclosure(
            evidence: $this->citations($proposed),
            sourceVersion: null,
            assumptions: [[
                'en' => 'Each proposal answers a gap this platform found in its own records. A gap '
                    .'it cannot see is not proposed against.',
                'ar' => 'يعالج كل اقتراح ثغرةً وجدتها هذه المنصة في سجلاتها. والثغرة التي لا '
                    .'تراها لا يُقترَح بشأنها شيء.',
            ]],
            applicabilityBasis: [
                'en' => 'Autonomy level '.RemediationReading::AUTONOMY_LEVEL.': this officer '
                    .'proposes and a person holding the named permission decides. No act is taken '
                    .'from the assistant.',
                'ar' => 'مستوى الاستقلالية '.RemediationReading::AUTONOMY_LEVEL.': يقترح هذا '
                    .'المسؤول ويقرّر شخص يملك الصلاحية المذكورة. ولا يُتَّخذ أي إجراء من المساعد.',
            ],
            freshness: ['law_as_of' => $standing['as_of'], 'data_as_of' => $obligations['as_of']],
            uncertainty: [
                'en' => 'A proposal is not advice that the act is required. Whether it is required '
                    .'is answered by the standing and obligations readings and their own grounding.',
                'ar' => 'الاقتراح ليس إفادةً بأن الإجراء مطلوب. وما إذا كان مطلوباً تجيب عنه '
                    .'قراءتا الموقف والالتزامات واستنادهما.',
            ],
            missingPrerequisite: $standing['coverage_unknown'] === [] ? null : [
                'en' => 'A jurisdiction in scope has no approved rule pack, so the only proposal '
                    .'made for it is to research and approve its rules.',
                'ar' => 'ولاية قضائية ضمن النطاق بلا حزمة قواعد معتمدة، فالاقتراح الوحيد بشأنها هو '
                    .'بحث قواعدها واعتمادها.',
            ],
        );

        return new ToolResult(
            data: [
                'as_of' => $proposed['as_of'],
                'autonomy_level' => $proposed['autonomy_level'],
                'executed' => $proposed['executed'],
                'nothing_to_propose' => $proposed['nothing_to_propose'],
                'columns' => $this->columns(),
                'rows' => $this->rows($proposed, $arabic),
                'findings' => $proposed['proposals'],
                'disclosure' => $disclosure->toArray(),
            ],
            classification: Classification::INTERNAL,
            sources: $this->citations($proposed),
            note: LegalDisclosure::statement(),
            direction: 'Every row is a proposal awaiting a human decision. Name the permission '
                .'each needs. Never write that any of this has been done, filed, sent or '
                .'scheduled, and never offer to do it — you cannot.',
        );
    }

    /** @return list<array<string, mixed>> */
    private function columns(): array
    {
        return [
            ['key' => 'gap', 'label' => 'Gap', 'label_ar' => 'الثغرة', 'kind' => 'dimension'],
            ['key' => 'decides', 'label' => 'Decided by', 'label_ar' => 'يقرّرها', 'kind' => 'dimension'],
            ['key' => 'proposals', 'label' => 'Proposals', 'label_ar' => 'الاقتراحات', 'kind' => 'metric'],
        ];
    }

    /**
     * @param  array<string, mixed>  $proposed
     * @return list<array<string, mixed>>
     */
    private function rows(array $proposed, bool $arabic): array
    {
        $counts = [];

        foreach ((array) $proposed['proposals'] as $proposal) {
            $signature = ((string) $proposal['gap']).'|'.((string) $proposal['approving_permission']);
            $counts[$signature] = ($counts[$signature] ?? 0) + 1;
        }

        ksort($counts);

        $rows = [];

        foreach ($counts as $signature => $count) {
            [$gap, $permission] = explode('|', (string) $signature, 2);

            $rows[] = [
                'group' => [
                    'gap' => $arabic ? $this->gapInArabic($gap) : str_replace('_', ' ', $gap),
                    'decides' => $permission,
                ],
                'metrics' => ['proposals' => ['value' => (string) $count, 'state' => 'ok']],
            ];
        }

        return $rows;
    }

    private function gapInArabic(string $gap): string
    {
        return match ($gap) {
            'registration_lapsed' => 'تسجيل منقضٍ',
            'duty_applies_with_no_registration_on_record' => 'واجب ينطبق بلا تسجيل مُدرَج',
            'obligation_overdue' => 'التزام متأخر',
            'obligation_undecided' => 'التزام تعذّر تقييمه',
            'no_legal_coverage' => 'لا تغطية قانونية',
            default => $gap,
        };
    }

    /**
     * @param  array<string, mixed>  $proposed
     * @return list<array{kind: string, id: int|string, label: string}>
     */
    private function citations(array $proposed): array
    {
        $out = [];

        foreach ((array) $proposed['proposals'] as $proposal) {
            $answers = is_array($proposal['answers_to'] ?? null) ? $proposal['answers_to'] : null;

            if (isset($answers['obligation_id']) && is_numeric($answers['obligation_id'])) {
                $out[] = [
                    'kind' => 'legal_obligation',
                    'id' => (int) $answers['obligation_id'],
                    'label' => (string) ($answers['obligation_key'] ?? ''),
                ];
            }
        }

        return $out;
    }
}
