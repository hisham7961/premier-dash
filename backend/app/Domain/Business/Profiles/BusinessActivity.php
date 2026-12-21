<?php

declare(strict_types=1);

namespace App\Domain\Business\Profiles;

/**
 * One kind of business a company does — V3 §15.
 *
 * §15 asks for configurable business profiles per company, with multiple activity modules
 * enabled within the same company and no permanent binding to one preset. So what a company
 * carries is a **set** of these, not one of them, and "mixed business activities" is what we
 * call a company that has more than one rather than a tenth kind of business.
 *
 * An activity declares what is *relevant* to that kind of business: which groups of figures,
 * which parts of the navigation, which analytical dimensions, which figures are worth
 * forecasting, which AI specialists to reach for first, and what the business calls things.
 *
 * ## The one rule this type exists to enforce
 *
 * **An activity can only narrow.** Everything here is a relevance filter applied *after*
 * permission and *after* the mirror's own availability. Enabling an activity never makes a
 * figure appear that the data does not support, never grants a permission, and never changes an
 * accounting fact (§15: "It must not change accounting facts"; §58: "Never invent unsupported
 * Odoo capabilities"). A company with no activities set shows everything, which is what every
 * install did before this existed.
 *
 * Relevance is not a security boundary and is not treated as one. A reader who asks for a
 * permitted figure that is outside their company's profile still gets the figure — a saved
 * report must not stop working because the owner reclassified the business — and the answer
 * says it was outside the profile. Permissions and company scope are the boundary; this is the
 * shape of the product.
 *
 * ## The legal dimension — V4 §15
 *
 * V4 asks that compliance vary by what a company actually does, and binds that to this machinery
 * rather than to a parallel industry-profile table: *"add legal compliance activity tags to the
 * existing business-profile system"*. So an activity also declares the topics of law it brings
 * into play, the Legal Center sections it opens, and the words its legal screens should use.
 *
 * An **obligation family** is what §15 calls a topic of law. That vocabulary already exists:
 * every obligation carries `legal_obligations.topic`, whose closed list is `CountryPack::TOPICS`.
 * So an activity names families out of that one list rather than opening a second — §15's word
 * and the column's word are the same thing.
 *
 * **What `obligationFamilies` is NOT.** It is not a statement that the activity is subject to those laws
 * in any jurisdiction. It is a statement that those topics are worth researching for a company
 * that does this — the question an owner should be asked, not the answer. Applicability is
 * decided by approved rules evaluated against the entity's own verified facts, and §15 is
 * explicit that it must be resolved from the legal entity's facts and never from this profile:
 * a cosmetics importer in a country with no researched cosmetics rules is `unknown`, not
 * `not applicable`, and nothing here may turn that round.
 */
final class BusinessActivity
{
    /**
     * @param  list<string>  $metricGroups  Groups from `MetricRegistry`, by `$group`.
     * @param  list<string>  $sections  Navigation sections, by the route each one lives at.
     * @param  list<string>  $dimensions  Dimension ids from `DimensionRegistry` that matter here.
     * @param  list<string>  $forecastMetrics  Metric ids worth projecting for this activity.
     * @param  list<string>  $agents  AI specialist keys from `AgentRegistry`, most relevant first.
     * @param  array<string, string>  $terminology  Term key → the word this business uses, English.
     * @param  array<string, string>  $terminologyAr  The same, Arabic.
     * @param  list<string>  $obligationFamilies  Topics from `CountryPack::TOPICS` worth
     *                                            researching for this activity. A question,
     *                                            never a conclusion.
     * @param  list<string>  $legalSections  Legal Center modules this activity opens, by the key
     *                                       `legalModules.js` and `LegalModule` both use.
     * @param  array<string, string>  $legalTerminology  Term key → the word this activity's legal
     *                                                   screens use, English. A key here must be
     *                                                   one both clients resolve, so a word
     *                                                   arrives with the screen that renders it
     *                                                   and never before.
     * @param  array<string, string>  $legalTerminologyAr  The same, Arabic.
     */
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $labelAr,
        public readonly string $description,
        public readonly string $descriptionAr,
        public readonly array $metricGroups,
        public readonly array $sections,
        public readonly array $dimensions,
        public readonly array $forecastMetrics,
        public readonly array $agents,
        public readonly array $terminology = [],
        public readonly array $terminologyAr = [],
        public readonly array $obligationFamilies = [],
        public readonly array $legalSections = [],
        public readonly array $legalTerminology = [],
        public readonly array $legalTerminologyAr = [],
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'label_ar' => $this->labelAr,
            'description' => $this->description,
            'description_ar' => $this->descriptionAr,
            'metric_groups' => $this->metricGroups,
            'sections' => $this->sections,
            'dimensions' => $this->dimensions,
            'forecast_metrics' => $this->forecastMetrics,
            'agents' => $this->agents,
            'terminology' => $this->terminology,
            'terminology_ar' => $this->terminologyAr,
            'obligation_families' => $this->obligationFamilies,
            'legal_sections' => $this->legalSections,
            'legal_terminology' => $this->legalTerminology,
            'legal_terminology_ar' => $this->legalTerminologyAr,
        ];
    }
}
