<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\AiTool;
use App\Domain\Ai\Tools\Argument;
use App\Domain\Ai\Tools\LegalGround;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Legal\EntityClock;
use App\Domain\Legal\Workspace\ContractReading;
use App\Domain\Legal\Workspace\DocumentReading;
use App\Domain\Legal\Workspace\GroundingGate;
use App\Domain\Legal\Workspace\LegalDisclosure;
use App\Models\LegalDocument;
use App\Models\LegalEntity;

/**
 * A contract's review: which clauses are in it, where, and whether a person agreed with the reading.
 *
 * The contract's own words stay in it. What a model is given is the list of clauses this platform
 * looked for, so it can say what deserves a second look and on which page, and nothing it could quote.
 */
final class LegalContractReviewTool implements AiTool
{
    public function __construct(
        private readonly ContractReading $contracts,
        private readonly DocumentReading $documents,
    ) {}

    public function key(): string
    {
        return 'legal_contract_review';
    }

    public function purpose(): string
    {
        return 'Reviews one contract on file: every clause this platform looks for, whether it was found, on '
            .'which page, whether it is one that deserves a second look, the date or notice it states, and '
            .'whether a person confirmed the reading. Give the contract’s `document_id`, from the question or '
            .'from legal_documents. The words of the contract are not returned.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['document_id' => ['type' => 'integer', 'description' => 'The number of the contract.']],
            'required' => ['document_id'],
            'additionalProperties' => false,
        ];
    }

    public function ceiling(): string
    {
        return Classification::CONFIDENTIAL;
    }

    public function permission(): ?string
    {
        return Permissions::LEGAL_VIEW;
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        $id = Argument::whole($arguments, 'document_id', 0, 0, PHP_INT_MAX);
        $contract = $id === 0 ? null : $this->contracts->find($id);

        if (! $contract instanceof LegalDocument) {
            // Whether it exists for somebody else is not said.
            throw ToolRefused::badArguments('There is no contract with that number in the legal entities in scope.');
        }

        $arabic = $context->isArabic();
        $say = $arabic ? 'ar' : 'en';
        $why = $this->contracts->refusal($contract);
        $entity = LegalEntity::query()->findOrFail($contract->legal_entity_id);
        $name = ($arabic ? 'العقد رقم ' : 'Contract no. ').$contract->id;
        $clauses = $why === null ? $this->contracts->clauses($contract) : [];
        $unconfirmed = count(array_filter($clauses, static fn (array $one): bool => $one['found'] && $one['review_state'] !== 'confirmed'));

        $citations = [LegalGround::cite('legal_document', (int) $contract->id, $name, (int) $entity->id), LegalGround::citeEntity($entity, $arabic)];

        foreach ($clauses as $one) {
            if ($one['obligation_id'] !== null) {
                $citations['duty-'.$one['obligation_id']] = LegalGround::cite('legal_obligation', $one['obligation_id'], $one['label'][$say], (int) $entity->id);
            }
        }

        // A contract is not law: what is in it is evidence, and no rule stands behind a clause being
        // wise or unwise. So a review is never settled, and it says what would settle it.
        $grounding = [
            'state' => $why === null ? GroundingGate::UNCERTAIN : GroundingGate::REFUSED,
            'reason' => $why ?? ($unconfirmed > 0 ? 'nobody_confirmed_the_reading' : 'a_contract_is_not_a_rule'),
            'said' => ContractReading::WHY[$why] ?? ($unconfirmed > 0 ? [
                'en' => 'The platform read these clauses and nobody has confirmed '.$unconfirmed.' of them. A clause it did not find may still be there.',
                'ar' => 'قرأت المنصة هذه البنود، ولم يؤكد أحد بعضها وعدده '.$unconfirmed.'. وقد يوجد في العقد بند لم تعثر عليه.',
            ] : [
                'en' => 'A person confirmed the clauses that were found. Whether they are acceptable is for a lawyer to say.',
                'ar' => 'أكد شخص البنود التي وُجدت. أما قبولها من عدمه فرأي يبديه محامٍ.',
            ]),
        ];

        $disclosed = LegalGround::disclosure(
            evidence: array_values($citations),
            versions: [],
            grounding: $grounding,
            basis: [
                'en' => 'The clauses this platform looks for in any contract, against the text that was read from this one.',
                'ar' => 'البنود التي تبحث عنها المنصة في أي عقد، قياساً على النص المقروء من هذا العقد.',
            ],
            lawAsOf: (new EntityClock)->today($entity)->toDateString(),
            dataAsOf: $contract->latestExtraction?->created_at?->toIso8601String(),
            assumptions: [[
                'en' => 'Only the text that could be read was looked at. Schedules and pictures may hold more.',
                'ar' => 'اقتصرت المراجعة على النص المقروء. وقد تحتوي الملاحق والصور على غيره.',
            ]],
            missing: $why === null ? null : $grounding['said'],
        );

        return new ToolResult(
            data: [
                'document_id' => (int) $contract->id,
                'reviewed' => $why === null,
                'grounding' => LegalGround::told($grounding, $arabic),
                'columns' => LegalGround::columns(false, [
                    ['clause', 'Clause', 'البند', 'dimension'],
                    ['found', 'In the contract', 'في العقد', 'dimension'],
                    ['where', 'Where', 'الموضع', 'dimension'],
                    ['states', 'Date or notice', 'التاريخ أو الإشعار', 'dimension'],
                    ['look', 'Deserves a second look', 'يستحق المراجعة', 'dimension'],
                    ['state', 'Who read it', 'من قرأه', 'dimension'],
                ]),
                'rows' => array_map(fn (array $one): array => ['group' => [
                    'clause' => $one['label'][$say],
                    'found' => __('legal_answers.'.($one['found'] ? 'found' : 'not_found'), [], $say),
                    'where' => $this->where($one, $say),
                    'states' => $one['stated_on'] ?? ($one['stated_days'] === null ? null : trans_choice('legal_outcomes.says.days', $one['stated_days'], [], $say)),
                    'look' => $one['found'] ? ($one['worth_a_look'] ? ($arabic ? 'نعم' : 'Yes') : ($arabic ? 'لا' : 'No')) : null,
                    'state' => $one['review_state'] === null ? null : __('legal_answers.review_state.'.$one['review_state'], [], $say),
                ], 'metrics' => []], $clauses),
                'findings' => array_map(static fn (array $one): array => array_diff_key($one, ['label' => true, 'finding_id' => true]), $clauses),
                'disclosure' => $disclosed->toArray(),
            ],
            classification: Classification::CONFIDENTIAL,
            // The other side to the contract is learned too, so that a name the reader types later is
            // taken out before it leaves.
            entities: $this->documents->namedIn($contract, $arabic),
            sources: array_values($citations),
            note: LegalDisclosure::statement(),
            direction: 'Say which clauses deserve a second look and on which page, and which were looked for and not found. Do not say '
                .'that the contract is safe, acceptable or valid, and do not quote it: its words were not given to you. A clause '
                .'not found is not a clause that is absent.',
        );
    }

    /** @param array<string, mixed> $one */
    private function where(array $one, string $locale): ?string
    {
        $parts = array_filter([
            $one['section'] === null ? null : (string) $one['section'],
            $one['page'] === null ? null : __('legal_answers.page', ['page' => $one['page']], $locale),
            $one['line'] === null ? null : __('legal_answers.line', ['line' => $one['line']], $locale),
        ]);

        return $parts === [] ? null : implode($locale === 'ar' ? '، ' : ', ', $parts);
    }
}
