<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\CrossBorderDetermination;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\LegalTaxCredit;
use App\Models\LegalTaxPayment;
use App\Models\LegalTaxPeriodResult;
use App\Models\LegalTaxProvision;
use App\Models\LegalTaxRefundClaim;
use Carbon\CarbonImmutable;

/**
 * How far each matter of the tax centre can be answered for one entity on a day.
 *
 * Every matter has a row, the ones nothing is known about included. "Not covered" is a statement
 * about this platform and never about the law: no approved rule speaks to it in the places the
 * entity answers to, and whether one of them asks something of it is not known.
 */
final readonly class DomainCoverage
{
    /** An approved rule speaks to it today. */
    public const RULE_IN_FORCE = 'rule_in_force';

    /** No approved rule does. */
    public const NOT_COVERED = 'not_covered';

    /** What it would be worked out from is not kept here, whatever the rules say. */
    public const NO_SOURCE = 'no_source';

    /** Something is on record that a person decided or approved. */
    public const ON_RECORD = 'on_record';

    /** Nobody has recorded or decided anything about it. */
    public const NOTHING_RECORDED = 'nothing_recorded';

    /** @var list<string> */
    public const STATES = [self::RULE_IN_FORCE, self::NOT_COVERED, self::NO_SOURCE, self::ON_RECORD, self::NOTHING_RECORDED];

    private const KINDS = [
        RuleOutcome::RATE, RuleOutcome::EXEMPTION, RuleOutcome::REGISTRATION_THRESHOLD, RuleOutcome::LOSS_RELIEF,
        RuleOutcome::FILING_REQUIREMENT, RuleOutcome::PENALTY, RuleOutcome::CROSS_BORDER_TREATMENT, RuleOutcome::DOUBLE_TAX_RELIEF,
    ];

    public function __construct(private RulesInForce $rules = new RulesInForce) {}

    /** @return list<array<string, mixed>> */
    public function of(LegalEntity $entity, CarbonImmutable $on): array
    {
        $speaking = $this->rulesOn($entity, $on);
        $recorded = self::onRecord($entity);

        return array_map(static function (string $domain) use ($speaking, $recorded): array {
            $rules = $speaking[$domain] ?? [];
            $waitsFor = TaxDomain::waitsFor($domain);
            $missing = $waitsFor === TaxDomain::A_SOURCE ? TaxType::whyNotEstimable($domain) : null;

            return [
                'domain' => $domain,
                'label' => TaxDomain::label($domain),
                'label_ar' => TaxDomain::labelAr($domain),
                'group' => TaxDomain::group($domain),
                'waits_for' => $waitsFor,
                'state' => match (true) {
                    $missing !== null => self::NO_SOURCE,
                    $waitsFor === TaxDomain::A_PERSON => ($recorded[$domain] ?? 0) > 0 ? self::ON_RECORD : self::NOTHING_RECORDED,
                    default => $rules === [] ? self::NOT_COVERED : self::RULE_IN_FORCE,
                },
                // Named where the source is what is missing. The other states say all there is to say.
                'why' => $missing['reason'] ?? null,
                'why_ar' => $missing['reason_ar'] ?? null,
                'rules' => $rules,
                'recorded' => $recorded[$domain] ?? null,
            ];
        }, TaxDomain::ALL);
    }

    /**
     * What each approved rule in the entity's places speaks to, by matter.
     *
     * A rule two approved versions both claim is still a rule somebody approved, so it is listed and
     * marked: it covers the matter and settles nothing about it.
     *
     * @return array<string, list<array{rule_key: string, title: string, title_ar: string|null, rule_version_id: int|null, place: string, place_ar: string|null, contested: bool}>>
     */
    private function rulesOn(LegalEntity $entity, CarbonImmutable $on): array
    {
        $speaking = [];

        foreach (EntityJurisdictions::idsOn($entity, $on->toDateString()) as $id) {
            $place = Jurisdiction::query()->find($id);
            $found = $this->rules->governingOn($id, $on->toDateString(), self::KINDS);

            foreach ($found['governing'] as [$rule, $version]) {
                foreach (TaxDomain::ofRule($rule, $version, $place) as $domain) {
                    $speaking[$domain][] = self::row($rule, $version, $place, false);
                }
            }

            foreach ($found['ambiguous'] as $clash) {
                $version = LegalRuleVersion::query()->with('rule')->whereKey($clash['version_ids'])->orderBy('id')->first();

                foreach ($version?->rule === null ? [] : TaxDomain::ofRule($version->rule, $version, $place) as $domain) {
                    $speaking[$domain][] = self::row($version->rule, null, $place, true);
                }
            }
        }

        return $speaking;
    }

    /** @return array{rule_key: string, title: string, title_ar: string|null, rule_version_id: int|null, place: string, place_ar: string|null, contested: bool} */
    private static function row(LegalRule $rule, ?LegalRuleVersion $version, ?Jurisdiction $place, bool $contested): array
    {
        return [
            'rule_key' => (string) $rule->key,
            'title' => (string) $rule->title,
            'title_ar' => $rule->title_ar,
            'rule_version_id' => $version === null ? null : (int) $version->id,
            'place' => (string) $place?->name,
            'place_ar' => $place?->name_ar,
            'contested' => $contested,
        ];
    }

    /**
     * How many entries a person approved or concluded, for the matters a person settles.
     *
     * A count and no figure, so it costs a reader nothing that opening the register would.
     *
     * @return array<string, int>
     */
    private static function onRecord(LegalEntity $entity): array
    {
        $concluded = CrossBorderDetermination::query()
            ->where('legal_entity_id', $entity->id)
            ->standing()->whereNotNull('conclusion')
            ->whereIn('question', [CrossBorderVocabulary::PERMANENT_ESTABLISHMENT, ...CrossBorderVocabulary::STANDING])
            ->selectRaw('question, count(*) as n')->groupBy('question')->pluck('n', 'question');

        $books = app(ReadableBooks::class);
        $counts = $books->opened($books->of($entity), static fn (): array => [
            TaxDomain::CREDITS => LegalTaxCredit::query()->where('legal_entity_id', $entity->id)->current()->count(),
            TaxDomain::PROVISIONS => LegalTaxProvision::query()->where('legal_entity_id', $entity->id)->current()->count(),
            TaxDomain::LOSSES => LegalTaxPeriodResult::query()->where('legal_entity_id', $entity->id)->current()->count(),
            TaxDomain::PAYMENTS => LegalTaxPayment::query()->where('legal_entity_id', $entity->id)->standing()->count(),
            TaxDomain::REFUNDS => LegalTaxRefundClaim::query()->where('legal_entity_id', $entity->id)->count(),
        ]);

        foreach (TaxDomain::QUESTION_OF as $domain => $question) {
            $counts[$domain] = (int) ($concluded[$question] ?? 0);
        }

        return $counts;
    }
}
