<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\Jurisdiction;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\ProductComplianceProfile;
use App\Models\ProductComplianceRecord;
use App\Models\ProductFormulationIngredient;
use App\Models\ProductImportRestriction;
use App\Models\ProductLabel;
use App\Models\ProductMarketParty;
use App\Models\ProductSafetyDocument;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What the approved rules of a market ask of one product, held against what is in its file.
 *
 * This is the only place on the platform that says a market requires something of a product, and it
 * can say so only by naming the rule version that does. With no approved rule there is no
 * requirement to show, and {@see self::of()} reports that nothing is researched rather than that
 * nothing is needed.
 *
 * Computed on every read and stored nowhere. A certificate lapses by the clock, and a requirement
 * marked met last month would still say so this morning.
 */
final readonly class ProductRequirements
{
    /** The file holds what the rule asks for. */
    public const MET = 'met';

    /** It held it, and it has run out. */
    public const LAPSED = 'lapsed';

    /** What is recorded is not what the rule asks for. */
    public const NOT_MET = 'not_met';

    /** The rule asks for it and nobody has recorded anything about it. */
    public const NOT_RECORDED = 'not_recorded';

    /** Whether the rule applies, or whether it is met, cannot be decided from what is recorded. */
    public const UNKNOWN = 'unknown';

    /** The rule was asked about this product and answered no. */
    public const DOES_NOT_APPLY = 'does_not_apply';

    /** The rule is about something only a person can match: which claim, which consignment. */
    public const FOR_A_PERSON = 'for_a_person';

    /** @var list<string> */
    public const STATES = [
        self::MET, self::LAPSED, self::NOT_MET, self::NOT_RECORDED, self::UNKNOWN,
        self::DOES_NOT_APPLY, self::FOR_A_PERSON,
    ];

    /** The states that leave something to do. @var list<string> */
    public const OUTSTANDING = [self::LAPSED, self::NOT_MET, self::NOT_RECORDED, self::UNKNOWN];

    public function __construct(private RulesInForce $rules) {}

    /**
     * @return array{
     *     researched: bool,
     *     requirements: list<array<string, mixed>>,
     *     ambiguous: list<array{rule_key: string, title: string, title_ar: string, rule_id: int, version_ids: list<int>}>,
     *     schemes: list<string>
     * } `schemes` are the ways of classing a product that these rules name
     */
    public function of(ProductComplianceProfile $file, CarbonImmutable $asOf): array
    {
        [$governing, $ambiguous] = $this->governing((int) $file->jurisdiction_id, $asOf);

        $file->loadMissing([
            'legalEntity', 'records', 'parties', 'siteCertificateCoverages', 'labels', 'safetyDocuments',
            'importRestrictions', 'formulation.ingredients', 'classifications',
        ]);

        return [
            'researched' => $governing !== [] || $ambiguous !== [],
            'requirements' => array_map(fn (array $pair): array => $this->ask($file, $pair[0], $pair[1], $asOf), $governing),
            'ambiguous' => $ambiguous,
            'schemes' => collect($governing)->flatMap(static fn (array $pair): array => ClassARuleReads::schemesNamedBy($pair[1]))
                ->unique(static fn (string $scheme): string => mb_strtolower($scheme))->values()->all(),
        ];
    }

    /**
     * What these rules ask of a registration or a licence of one file, and nothing else they ask.
     *
     * For a long list of files, which looks the rules of a market up once: {@see self::governing()}.
     *
     * @param  list<array{0: LegalRule, 1: LegalRuleVersion}>  $governing
     * @return list<array<string, mixed>>
     */
    public function onPapers(ProductComplianceProfile $file, array $governing, CarbonImmutable $asOf): array
    {
        $about = array_filter($governing, static fn (array $pair): bool => in_array(
            $pair[1]->outcome['subject'] ?? null,
            [ProductRequirement::REGISTRATION, ProductRequirement::LICENCE],
            true,
        ));

        return array_values(array_map(fn (array $pair): array => $this->ask($file, $pair[0], $pair[1], $asOf), $about));
    }

    /**
     * The product rules in force in a market, its own and those of the country above it.
     *
     * @return array{0: list<array{0: LegalRule, 1: LegalRuleVersion}>, 1: list<array{rule_key: string, title: string, title_ar: string, rule_id: int, version_ids: list<int>}>}
     */
    public function governing(int $jurisdictionId, CarbonImmutable $asOf): array
    {
        $governing = [];
        $ambiguous = [];

        foreach (self::lineageOf($jurisdictionId) as $id) {
            $found = $this->rules->governingOn($id, $asOf->toDateString(), [RuleOutcome::PRODUCT_REQUIREMENT]);

            $governing = [...$governing, ...$found['governing']];
            $ambiguous = [...$ambiguous, ...$found['ambiguous']];
        }

        return [$governing, $ambiguous];
    }

    /**
     * The rule version in force that says this, or null.
     *
     * Used to hold a person's record to the rule it cites: a restriction or a verdict that names a
     * draft, a superseded version or another country's rule is refused.
     */
    public function governingVersion(int $jurisdictionId, int $versionId, CarbonImmutable $asOf): ?LegalRuleVersion
    {
        foreach ($this->governing($jurisdictionId, $asOf)[0] as [, $version]) {
            if ((int) $version->id === $versionId) {
                return $version;
            }
        }

        return null;
    }

    /** @return list<int> */
    public static function lineageOf(int $jurisdictionId): array
    {
        $market = Jurisdiction::query()->find($jurisdictionId);

        return $market === null ? [] : array_map(static fn ($node): int => (int) $node->id, $market->lineage());
    }

    /** @return array<string, mixed> */
    private function ask(ProductComplianceProfile $file, LegalRule $rule, LegalRuleVersion $version, CarbonImmutable $asOf): array
    {
        $asked = ClassARuleReads::ask($version, $file, $asOf);

        /** @var array<string, mixed> $outcome */
        $outcome = is_array($version->outcome) ? $version->outcome : [];

        [$state, $finding, $evidence] = match (true) {
            $asked['verdict']->isUnknown() => [self::UNKNOWN, 'the_file_does_not_say_whether_the_rule_applies', null],
            $asked['verdict']->isNo() => [self::DOES_NOT_APPLY, 'the_rule_does_not_apply_to_this_product', null],
            default => $this->held($file, $outcome, (int) $version->id, $asOf),
        };

        return [
            'rule_id' => (int) $rule->id,
            'rule_key' => $rule->key,
            'rule_version_id' => (int) $version->id,
            'title' => $rule->title,
            'title_ar' => $rule->title_ar,
            'effective_from' => $version->effective_from?->toDateString(),
            'subject' => (string) ($outcome['subject'] ?? ''),
            'requirement' => (string) ($outcome['requirement'] ?? ''),
            'names' => $outcome['names'] ?? null,
            'limit' => isset($outcome['limit']) ? (string) $outcome['limit'] : null,
            'unit' => $outcome['unit'] ?? null,
            'state' => $state,
            'finding' => $finding,
            'evidence' => $evidence,
            'gaps' => $asked['gaps'],
        ];
    }

    /**
     * What the file holds against a rule that applies.
     *
     * @param  array<string, mixed>  $outcome
     * @return array{0: string, 1: string, 2: array{type: string, id: int}|null}
     */
    private function held(ProductComplianceProfile $file, array $outcome, int $versionId, CarbonImmutable $asOf): array
    {
        $names = isset($outcome['names']) ? (string) $outcome['names'] : null;

        return match ($outcome['subject'] ?? null) {
            ProductRequirement::REGISTRATION => $this->paper($file, ProductComplianceVocabulary::MARKET_REGISTRATION, null, $asOf),
            ProductRequirement::LICENCE => $this->paper($file, ProductComplianceVocabulary::HEALTH_LICENCE, null, $asOf),
            ProductRequirement::CONFORMITY_CERTIFICATE => $this->paper($file, ProductComplianceVocabulary::CONFORMITY_CERTIFICATE, $names, $asOf),
            ProductRequirement::SITE_CERTIFICATE => $this->site($file, $names, $asOf),
            ProductRequirement::PARTY => $this->party($file, (string) $names, $asOf),
            ProductRequirement::LABEL_ELEMENT, ProductRequirement::LABEL_LANGUAGE,
            ProductRequirement::LABEL_PHRASE => $this->label($file, $outcome),
            ProductRequirement::INGREDIENT => $this->ingredient($file, $outcome),
            ProductRequirement::SAFETY_DOCUMENT => $this->safetyDocument($file, (string) $names, $asOf),
            ProductRequirement::IMPORT => $this->import($file, $versionId, $asOf),
            ProductRequirement::CLAIM => [self::FOR_A_PERSON, 'a_person_decides_which_claims_this_reaches', null],
            default => [self::UNKNOWN, 'the_rule_says_something_this_platform_does_not_read', null],
        };
    }

    /** @return array{0: string, 1: string, 2: array{type: string, id: int}|null} */
    private function paper(ProductComplianceProfile $file, string $kind, ?string $standard, CarbonImmutable $asOf): array
    {
        $papers = $file->records->filter(fn (ProductComplianceRecord $record): bool => $record->kind === $kind
            && ($standard === null || SiteCertification::sameName($standard, (string) $record->standard_reference)));

        if ($papers->isEmpty()) {
            return [self::NOT_RECORDED, 'the_paper_is_not_in_the_file', null];
        }

        $inForce = $papers->first(fn (ProductComplianceRecord $record): bool => $record->isInForceOn($asOf));

        if ($inForce instanceof ProductComplianceRecord) {
            $evidence = ['type' => 'document', 'id' => (int) $inForce->id];

            return match ($inForce->versionBindingAgainst($file)) {
                ProductComplianceRecord::VERSIONS_DIFFER => [self::NOT_MET, 'the_paper_was_granted_for_another_version_of_the_product', $evidence],
                ProductComplianceRecord::VERSION_BINDING_UNKNOWN => [self::UNKNOWN, 'the_file_does_not_show_that_the_paper_covers_what_is_sold', $evidence],
                default => [self::MET, 'the_paper_is_in_the_file_and_in_force', $evidence],
            };
        }

        $lapsed = $papers->first(fn (ProductComplianceRecord $record): bool => ProductComplianceVocabulary::isDecidedInFavour((string) $record->status)
            || $record->status === ProductComplianceVocabulary::EXPIRED);

        return $lapsed instanceof ProductComplianceRecord
            ? [self::LAPSED, 'the_paper_has_run_out', ['type' => 'document', 'id' => (int) $lapsed->id]]
            : [self::NOT_MET, 'the_paper_is_in_the_file_and_not_approved', ['type' => 'document', 'id' => (int) $papers->first()->id]];
    }

    /** @return array{0: string, 1: string, 2: array{type: string, id: int}|null} */
    private function site(ProductComplianceProfile $file, ?string $standard, CarbonImmutable $asOf): array
    {
        $covered = SiteCertification::of($file, $asOf, $standard);

        $evidence = $covered['certificate_id'] === null
            ? null
            : ['type' => 'site_certificate', 'id' => $covered['certificate_id']];

        return [match ($covered['state']) {
            SiteCertification::COVERED => self::MET,
            SiteCertification::LAPSED => self::LAPSED,
            default => self::NOT_RECORDED,
        }, $covered['reason'], $evidence];
    }

    /** @return array{0: string, 1: string, 2: array{type: string, id: int}|null} */
    private function party(ProductComplianceProfile $file, string $role, CarbonImmutable $asOf): array
    {
        $holders = $file->parties->filter(fn (ProductMarketParty $party): bool => $party->role === $role);
        $current = $holders->first(fn (ProductMarketParty $party): bool => $party->isInForceOn($asOf));

        return match (true) {
            $current instanceof ProductMarketParty => [self::MET, 'somebody_holds_this_role', ['type' => 'party', 'id' => (int) $current->id]],
            $holders->isNotEmpty() => [self::LAPSED, 'nobody_holds_this_role_any_more', ['type' => 'party', 'id' => (int) $holders->first()->id]],
            default => [self::NOT_RECORDED, 'nobody_is_recorded_in_this_role', null],
        };
    }

    /**
     * @param  array<string, mixed>  $outcome
     * @return array{0: string, 1: string, 2: array{type: string, id: int}|null}
     */
    private function label(ProductComplianceProfile $file, array $outcome): array
    {
        $edition = LabelReview::currentEdition($file);

        if ($edition->isEmpty()) {
            return [self::NOT_RECORDED, 'no_label_is_recorded', null];
        }

        $names = (string) ($outcome['names'] ?? '');
        $evidence = ['type' => 'label', 'id' => (int) $edition->first()->id];

        if ($outcome['subject'] === ProductRequirement::LABEL_LANGUAGE) {
            return $edition->contains(fn (ProductLabel $label): bool => $label->language === $names)
                ? [self::MET, 'the_label_carries_that_language', $evidence]
                : [self::NOT_MET, 'the_label_does_not_carry_that_language', $evidence];
        }

        if ($outcome['subject'] === ProductRequirement::LABEL_PHRASE) {
            return $this->phrase($edition, $names);
        }

        // Any language of the edition: the pack is one pack, and the batch number is printed on it once.
        $shows = $edition->contains(fn (ProductLabel $label): bool => in_array($names, (array) $label->elements, true));
        $required = $outcome['requirement'] === ProductRequirement::REQUIRED;

        return match (true) {
            $required && $shows => [self::MET, 'the_label_shows_it', $evidence],
            $required => [self::NOT_MET, 'the_label_does_not_show_it', $evidence],
            $shows => [self::NOT_MET, 'the_label_shows_something_prohibited', $evidence],
            default => [self::MET, 'the_label_does_not_show_what_is_prohibited', $evidence],
        };
    }

    /**
     * @param  Collection<int, ProductLabel>  $edition
     * @return array{0: string, 1: string, 2: array{type: string, id: int}|null}
     */
    private function phrase(Collection $edition, string $phrase): array
    {
        $found = $edition->first(fn (ProductLabel $label): bool => $label->text !== null
            && mb_stripos((string) $label->text, $phrase) !== false);

        if ($found instanceof ProductLabel) {
            return [self::NOT_MET, 'the_label_says_a_prohibited_phrase', ['type' => 'label', 'id' => (int) $found->id]];
        }

        // A phrase can only be ruled out of words somebody typed in. One language with no text
        // recorded is one language nobody has checked.
        return $edition->contains(fn (ProductLabel $label): bool => $label->text === null || trim((string) $label->text) === '')
            ? [self::UNKNOWN, 'the_words_on_the_label_are_not_recorded', ['type' => 'label', 'id' => (int) $edition->first()->id]]
            : [self::MET, 'the_label_does_not_say_the_prohibited_phrase', ['type' => 'label', 'id' => (int) $edition->first()->id]];
    }

    /**
     * @param  array<string, mixed>  $outcome
     * @return array{0: string, 1: string, 2: array{type: string, id: int}|null}
     */
    private function ingredient(ProductComplianceProfile $file, array $outcome): array
    {
        $formulation = $file->formulation;

        if ($formulation === null) {
            return [self::NOT_RECORDED, 'no_formulation_is_recorded', null];
        }

        $evidence = ['type' => 'formulation', 'id' => (int) $formulation->id];
        $names = (string) ($outcome['names'] ?? '');

        $found = $formulation->ingredients->first(fn (ProductFormulationIngredient $ingredient): bool => SiteCertification::sameName($names, (string) $ingredient->name)
            || ($ingredient->identifier !== null && SiteCertification::sameName($names, (string) $ingredient->identifier)));

        if (! $found instanceof ProductFormulationIngredient) {
            return [self::MET, 'the_formulation_does_not_list_it', $evidence];
        }

        if ($outcome['requirement'] === ProductRequirement::PROHIBITED) {
            return [self::NOT_MET, 'the_formulation_lists_something_prohibited', $evidence];
        }

        if ($found->percentage === null || ($outcome['unit'] ?? null) !== 'percent') {
            return [self::UNKNOWN, 'the_share_of_that_ingredient_is_not_recorded', $evidence];
        }

        return BigDecimal::of((string) $found->percentage)->isGreaterThan((string) $outcome['limit'])
            ? [self::NOT_MET, 'the_formulation_goes_over_the_limit', $evidence]
            : [self::MET, 'the_formulation_is_within_the_limit', $evidence];
    }

    /** @return array{0: string, 1: string, 2: array{type: string, id: int}|null} */
    private function safetyDocument(ProductComplianceProfile $file, string $kind, CarbonImmutable $asOf): array
    {
        $held = SafetyFile::newest($file, $kind);

        if (! $held instanceof ProductSafetyDocument) {
            return [self::NOT_RECORDED, 'the_safety_document_is_absent', null];
        }

        $evidence = ['type' => 'safety_document', 'id' => (int) $held->id];

        return SafetyFile::stateOf($held, $asOf) === ProductSafetyVocabulary::STALE
            ? [self::LAPSED, 'the_safety_document_is_past_its_review', $evidence]
            : [self::MET, 'the_safety_document_is_held', $evidence];
    }

    /** @return array{0: string, 1: string, 2: array{type: string, id: int}|null} */
    private function import(ProductComplianceProfile $file, int $versionId, CarbonImmutable $asOf): array
    {
        $recorded = $file->importRestrictions->first(fn (ProductImportRestriction $row): bool => (int) $row->legal_rule_version_id === $versionId
            && $row->isInForceOn($asOf));

        return [self::FOR_A_PERSON, $recorded instanceof ProductImportRestriction
            ? 'the_restriction_is_recorded_against_this_product'
            : 'a_person_decides_whether_this_restriction_reaches_the_product',
            $recorded instanceof ProductImportRestriction ? ['type' => 'import_restriction', 'id' => (int) $recorded->id] : null];
    }
}
