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
use App\Domain\Legal\Documents\Contracts\ContractBeginnings;
use App\Domain\Legal\Documents\Contracts\ContractStanding;
use App\Domain\Legal\Documents\Contracts\ContractVocabulary;
use App\Domain\Legal\EntityClock;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Workspace\GroundingGate;
use App\Domain\Legal\Workspace\LegalDisclosure;
use App\Models\ComplianceRecord;
use App\Models\LegalContractText;
use App\Models\LegalEntity;

/**
 * Offers a first draft of a contract, from clauses the business wrote and approved. It writes nothing.
 *
 * A model is told which kind of contract it is, its number in the register, and which places would be
 * filled and which would stay open, by the names of the places. What the business calls the contract,
 * and what stands in a place, is shown to the reader and not told.
 */
final class LegalContractDraftTool implements AiTool
{
    /** More under one answer is a page, and there is one. */
    private const MOST_OFFERED = 4;

    private const MOST_PLACES = 8;

    public function __construct(private readonly ContractBeginnings $beginnings) {}

    public function key(): string
    {
        return 'legal_contract_draft';
    }

    public function purpose(): string
    {
        return 'Offers a first draft of a contract, put together from clauses this business wrote and approved and '
            .'from what is on record about the company and the contract. It returns offers the reader can press and '
            .'writes nothing. Give `contract_type` where the reader said which kind, and `record_id` where they '
            .'named a contract by its number in the register.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'contract_type' => ['type' => 'string', 'enum' => ContractVocabulary::TYPES, 'description' => 'Which kind of contract.'],
                'record_id' => ['type' => 'integer', 'description' => 'The number of the contract in the register.'],
                'language' => ['type' => 'string', 'enum' => ContractVocabulary::LANGUAGES, 'description' => 'The language of the draft, where the reader named one.'],
            ],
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
        return Permissions::LEGAL_VIEW;
    }

    public function run(array $arguments, ToolContext $context): ToolResult
    {
        $type = self::oneOf($arguments, 'contract_type', ContractVocabulary::TYPES);
        $language = self::oneOf($arguments, 'language', ContractVocabulary::LANGUAGES);
        $asked = Argument::whole($arguments, 'record_id', 0, 0, PHP_INT_MAX);
        $entities = LegalGround::entities();
        $arabic = $context->isArabic();
        $say = $arabic ? 'ar' : 'en';
        $mayNot = $this->whyNotThisReader($context);
        $offered = $told = $drafting = $unfitted = $citations = [];
        $found = false;

        foreach ($entities as $entity) {
            $templates = $this->beginnings->templates($entity, $type)
                ->filter(static fn (LegalContractText $one): bool => $language === null || in_array($language, ContractBeginnings::languagesOf($one), true));
            $contracts = $this->beginnings->contracts($entity)
                ->filter(static fn (ComplianceRecord $one): bool => ($asked === 0 || (int) $one->id === $asked)
                    && ($type === null || $asked !== 0 || $one->fieldValue('contract_type') === $type));
            $begun = $this->beginnings->draftsOf($contracts);
            $found = $found || $contracts->isNotEmpty();
            $citations[] = LegalGround::citeEntity($entity, $arabic);

            foreach ($contracts as $contract) {
                $citations[] = $this->citeContract($contract, $say);

                if (isset($begun[(int) $contract->id])) {
                    $drafting[] = (int) $contract->id;
                    $citations[] = LegalGround::cite('legal_contract_text', $begun[(int) $contract->id], $this->called($contract, $say), (int) $entity->id);

                    continue;
                }

                $fitting = ContractBeginnings::fitting($templates, $contract->fieldValue('contract_type'));

                if ($fitting->isEmpty()) {
                    $unfitted[] = (int) $contract->id;
                }

                foreach ($fitting as $template) {
                    [$offered[], $told[]] = $this->offer($entity, $template, $contract, $language, $mayNot, $context);
                }
            }

            // One that is in no register yet is begun from its template alone.
            foreach ($asked === 0 ? $templates : [] as $template) {
                [$offered[], $told[]] = $this->offer($entity, $template, null, $language, $mayNot, $context);
            }

            if ($templates->isEmpty() && ($asked === 0 || $contracts->isNotEmpty())) {
                [$offered[], $told[]] = $this->nothingToBeginFrom($entity, $arabic);
            }
        }

        if ($asked !== 0 && ! $found) {
            // Whether it exists for somebody else, or has its paper already, is not said.
            throw ToolRefused::badArguments('There is no contract with that number waiting for its paper in the legal entities in scope.');
        }

        $grounding = [
            'state' => GroundingGate::UNCERTAIN,
            'reason' => 'a_draft_is_words_and_not_a_conclusion',
            'said' => self::both('offer.grounding'),
        ];
        $day = (new EntityClock)->today($entities->first())->toDateString();

        return new ToolResult(
            data: [
                'offered' => array_slice($told, 0, self::MOST_OFFERED),
                'more_on_the_page_of_drafts' => max(0, count($told) - self::MOST_OFFERED),
                'contracts_already_being_drafted' => $drafting,
                'contracts_no_approved_template_fits' => $unfitted,
                'grounding' => LegalGround::told($grounding, $arabic),
                'disclosure' => LegalGround::disclosure(
                    evidence: $citations,
                    versions: [],
                    grounding: $grounding,
                    basis: self::both('offer.basis'),
                    lawAsOf: $day,
                    dataAsOf: null,
                    missing: LegalGround::joined($mayNot, LegalGround::notAllOf(LegalGround::leftOut($entities))),
                )->toArray(),
            ],
            classification: Classification::CONFIDENTIAL,
            entities: LegalGround::identities($entities, $arabic),
            sources: $citations,
            note: LegalDisclosure::statement(),
            direction: 'Say that a draft can be begun with the button below the answer, from which template, what would be filled in '
                .'and what stays open. Do not say that one was written, saved, sent or signed: nothing was. Write no clause yourself '
                .'and do not say what the contract should contain. Where the reader may not begin one, give the reason in the payload.',
            offers: array_slice($offered, 0, self::MOST_OFFERED),
        );
    }

    /**
     * One draft that could be begun: as the reader sees it, and as a model is told of it.
     *
     * @param  array{en: string, ar: string}|null  $mayNot
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function offer(LegalEntity $entity, LegalContractText $template, ?ComplianceRecord $contract, ?string $language, ?array $mayNot, ToolContext $context): array
    {
        $arabic = $context->isArabic();
        $say = $arabic ? 'ar' : 'en';
        $language ??= (string) $template->language;
        $version = (int) ContractStanding::inUse($template)?->version;
        $places = $this->beginnings->places($template, $contract, $context->user, $language);
        $title = static fn (string $in): string => (string) ($in === 'ar' ? ($template->title_ar ?: $template->title) : $template->title);
        $ours = $entity->displayName($say);

        return [
            [
                'key' => 'contract_draft',
                // One address begins them all, so each says which it is.
                'of' => $template->id.'-'.($contract?->id ?? 0),
                'label' => self::both('offer.label'),
                'about' => $contract === null
                    ? $ours
                    : implode($arabic ? '، ' : ', ', [(string) ($arabic ? ($contract->label_ar ?: $contract->label) : $contract->label), $ours]),
                'holds' => array_values(array_filter([
                    ['en' => (string) __('legal_contracts.offer.from', ['title' => $title('en'), 'version' => $version], 'en'), 'ar' => (string) __('legal_contracts.offer.from', ['title' => $title('ar'), 'version' => $version], 'ar')],
                    $contract === null ? self::both('offer.not_in_the_register') : null,
                    self::listed('filled', $places['filled']),
                    self::listed('open', $places['open']),
                    self::both('offer.holds_review'),
                ])),
                'path' => '/legal/entities/'.$entity->id.'/contract-texts',
                'parameters' => ['kind' => ContractVocabulary::DRAFT, 'template_id' => (int) $template->id, 'record_id' => $contract?->id, 'language' => $language],
                'can_make' => $mayNot === null,
                'why_not' => $mayNot,
            ],
            [
                'entity' => $ours,
                'contract' => $contract === null ? null : $this->called($contract, $say),
                'starts_on' => $contract?->starts_on?->toDateString(),
                'template' => ['number' => (int) $template->id, 'version' => $version, 'for' => (string) __('legal_contracts.types.'.$template->contract_type, [], $say)],
                'language' => (string) __('legal_contracts.languages.'.$language, [], $say),
                'filled_from_the_record' => array_column($places['filled'], $say),
                'stays_open' => array_column($places['open'], $say),
                'can_be_begun_by_this_reader' => $mayNot === null,
                'why_not' => $mayNot === null ? null : $mayNot[$say],
            ],
        ];
    }

    /** @return array{0: array<string, mixed>, 1: array<string, mixed>} */
    private function nothingToBeginFrom(LegalEntity $entity, bool $arabic): array
    {
        $say = $arabic ? 'ar' : 'en';
        $why = self::both('offer.why_not.no_template');

        return [
            [
                'key' => 'contract_draft', 'of' => 'none', 'label' => self::both('offer.label'), 'about' => $entity->displayName($say), 'holds' => [],
                'path' => '/legal/entities/'.$entity->id.'/contract-texts', 'parameters' => [], 'can_make' => false, 'why_not' => $why,
            ],
            ['entity' => $entity->displayName($say), 'can_be_begun_by_this_reader' => false, 'why_not' => $why[$say]],
        ];
    }

    /** @return array{en: string, ar: string}|null what the person asking lacks to begin a draft */
    private function whyNotThisReader(ToolContext $context): ?array
    {
        return match (true) {
            ! $context->user->hasPermission(Permissions::LEGAL_MANAGE_DOCUMENTS) => self::both('offer.why_not.cannot_write'),
            ! $context->user->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES) => self::both('offer.why_not.names_kept'),
            default => null,
        };
    }

    /** By its kind and its number. What somebody called it may name whom it is with. */
    private function called(ComplianceRecord $contract, string $say): string
    {
        return (string) __('legal_contracts.offer.by_number', [
            'kind' => (string) __('legal_contracts.types.'.($contract->fieldValue('contract_type') ?? 'other'), [], $say),
            'number' => (int) $contract->id,
        ], $say);
    }

    /** @return array<string, mixed> */
    private function citeContract(ComplianceRecord $contract, string $say): array
    {
        return [
            ...LegalGround::cite('compliance_record', (int) $contract->id, $this->called($contract, $say), (int) $contract->legal_entity_id),
            'href' => RecordPage::of(RecordPage::about($contract), (int) $contract->legal_entity_id),
        ];
    }

    /**
     * @param  list<array{en: string, ar: string}>  $places
     * @return array{en: string, ar: string}|null
     */
    private static function listed(string $what, array $places): ?array
    {
        if ($places === []) {
            return null;
        }

        $said = static function (string $in) use ($what, $places): string {
            $names = implode($in === 'ar' ? '، ' : ', ', array_slice(array_column($places, $in), 0, self::MOST_PLACES));
            $more = count($places) - self::MOST_PLACES;

            return (string) __('legal_contracts.offer.'.$what, ['places' => $more > 0 ? (string) __('legal_contracts.offer.and_more', ['places' => $names, 'count' => $more], $in) : $names], $in);
        };

        return ['en' => $said('en'), 'ar' => $said('ar')];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  list<string>  $known
     *
     * @throws ToolRefused
     */
    private static function oneOf(array $arguments, string $key, array $known): ?string
    {
        $said = Argument::text($arguments, $key);

        if ($said !== null && ! in_array($said, $known, true)) {
            throw ToolRefused::badArguments('`'.$key.'` is one of: '.implode(', ', $known).'. Leave it out where the reader did not say.');
        }

        return $said;
    }

    /** @return array{en: string, ar: string} */
    private static function both(string $key): array
    {
        return ['en' => (string) __('legal_contracts.'.$key, [], 'en'), 'ar' => (string) __('legal_contracts.'.$key, [], 'ar')];
    }
}
