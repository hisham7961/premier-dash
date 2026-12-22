<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\ControlTower;
use App\Domain\Legal\LegalFactKey;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Whether a §24 module applies to a legal entity — applicable, not applicable, or unknown (R24.3).
 *
 * ## The third state is the requirement
 *
 * R24.3: *"expose three distinct states — applicable, not applicable, unknown — so an unresearched
 * obligation can never present as not applicable or as compliant."* That is the owner's own closing
 * sentence of §24, and it rules out the design every applicability engine reaches for first, which
 * is a boolean with a default. A default of false reads as "this country does not require it"; a
 * default of true invents an obligation. Both are answers to a question nobody asked.
 *
 * So this class answers `unknown` unless it can point at something. It is deliberately a
 * narrows-only reader: it concludes `applicable` from recorded, dated, conclusive evidence and
 * nothing else, and it never concludes `not_applicable` from the absence of evidence.
 *
 * ## What "applicable" is concluded from
 *
 * Two kinds of evidence, both already in this module and both dated:
 *
 * - **A registration.** An entity that holds a customs registration is an entity to which customs
 *   compliance applies — the authority that issued it said so. This is the strongest evidence the
 *   platform has and it needs no rule pack to read.
 * - **A conclusive legal fact.** A recorded shareholder makes the KYC module applicable; a recorded
 *   employee count makes employment and labour applicable. `LegalEntityFact::conclusive()` decides
 *   the standard per fact key, which for the activity and market keys §15 names is `verified`
 *   alone — so an AI proposal or an unverified assertion never switches a module on.
 *
 * ## What `not_applicable` is concluded from, which is almost nothing
 *
 * One case: a registration of the module's own kind that has been deregistered, with no other live
 * evidence. An entity that deregistered for VAT and holds nothing else VAT-shaped is an entity to
 * which that module no longer applies, and an authority's deregistration is a positive fact rather
 * than an absence.
 *
 * Every other negative is `unknown`, and that is not a gap in this class — it is the honest answer.
 * Deciding that a country does not require professional indemnity cover for a trading company is a
 * legal conclusion from an official source, and §24's external prerequisites say plainly that the
 * jurisdiction-specific content behind it is not in this repository.
 *
 * ## Coverage first
 *
 * Where the entity's jurisdiction has no published pack, every module is `unknown` with
 * `no_legal_coverage` — the same first branch {@see ControlTower} takes, and for
 * the same reason: a conclusion drawn in a country nobody has researched is a conclusion about
 * nothing.
 */
final readonly class ModuleApplicability
{
    public const APPLICABLE = 'applicable';

    public const NOT_APPLICABLE = 'not_applicable';

    public const UNKNOWN = 'unknown';

    /** @var list<string> */
    public const STATES = [self::APPLICABLE, self::NOT_APPLICABLE, self::UNKNOWN];

    /**
     * Which registration kinds, held by the entity, make a module applicable.
     *
     * Read from the registration rather than from a rule, because a registration is an authority's
     * own act: a company holding an excise registration is a company the excise regime applies to,
     * whatever any pack says.
     *
     * @var array<string, list<string>>
     */
    private const REGISTRATION_EVIDENCE = [
        ComplianceModuleRegistry::CUSTOMS => ['customs', 'excise'],
        ComplianceModuleRegistry::EMPLOYMENT_LABOUR => ['payroll', 'social_insurance'],
        ComplianceModuleRegistry::LICENCES_PERMITS => ['commercial_licence', 'chamber_of_commerce'],
        ComplianceModuleRegistry::E_INVOICING => ['vat', 'gst', 'sales_tax'],
        ComplianceModuleRegistry::PRIVACY => ['digital_services'],
    ];

    /**
     * Which conclusive facts, recorded against the entity, make a module applicable.
     *
     * @var array<string, list<string>>
     */
    private const FACT_EVIDENCE = [
        ComplianceModuleRegistry::BANKING_KYC => [
            LegalFactKey::SHAREHOLDER,
            LegalFactKey::ULTIMATE_BENEFICIAL_OWNER,
            LegalFactKey::DIRECTOR,
            LegalFactKey::BANK_ACCOUNT,
        ],
        ComplianceModuleRegistry::SANCTIONS_SCREENING => [
            LegalFactKey::SHAREHOLDER,
            LegalFactKey::ULTIMATE_BENEFICIAL_OWNER,
            LegalFactKey::DIRECTOR,
        ],
        ComplianceModuleRegistry::EMPLOYMENT_LABOUR => [LegalFactKey::EMPLOYEE_COUNT],
        ComplianceModuleRegistry::LICENCES_PERMITS => [LegalFactKey::LICENCE],
        ComplianceModuleRegistry::CUSTOMS => [
            LegalFactKey::SUPPLIER_COUNTRY,
            LegalFactKey::CUSTOMER_COUNTRY,
        ],
        ComplianceModuleRegistry::CONTRACTS => [LegalFactKey::RELATED_PARTY],
    ];

    /**
     * Every module's applicability for one entity.
     *
     * @return array<string, array{state: string, basis: string, basis_ar: string, evidence: list<string>}>
     */
    public function forEntity(LegalEntity $entity, ?CarbonImmutable $asOf = null): array
    {
        $asOf ??= CarbonImmutable::now();
        $covered = $this->jurisdictionHasCoverage($entity);

        $registrations = $this->liveRegistrationKinds($entity, $asOf);
        $deregistered = $this->deregisteredKinds($entity);
        $facts = $this->conclusiveFactKeys($entity, $asOf);

        $answers = [];

        foreach (ComplianceModuleRegistry::keys() as $key) {
            $answers[$key] = $covered
                ? $this->decide($key, $registrations, $deregistered, $facts)
                : $this->unresearched($entity);
        }

        return $answers;
    }

    /**
     * How much of the nineteen is decided either way, as a figure a screen can print.
     *
     * `unknown` is in the denominator and in neither the numerator nor any compliant total, which
     * is R24.3's second half: *"'unknown' is excluded from every compliant count and every coverage
     * percentage."* It is excluded from the numerator, not from the denominator — dropping it from
     * both would make a scope where nothing is known read as fully decided.
     *
     * @param  array<string, array{state: string, basis: string, basis_ar: string, evidence: list<string>}>  $answers
     */
    public function decidedShare(array $answers): Metric
    {
        if ($answers === []) {
            return Metric::unavailable(
                Unavailable::NO_COMPANY_IN_SCOPE,
                'No legal entity is in scope, so no module applicability can be decided.',
                [],
                'لا يوجد كيان قانوني ضمن النطاق، فلا يمكن البتّ في انطباق أي وحدة.',
            );
        }

        $decided = 0;
        $unknown = 0;

        foreach ($answers as $answer) {
            if ($answer['state'] === self::UNKNOWN) {
                $unknown++;

                continue;
            }

            $decided++;
        }

        $percent = BigDecimal::of($decided)
            ->multipliedBy(100)
            ->dividedBy(count($answers), 2, RoundingMode::HalfUp);

        $meta = [
            'numerator' => $decided,
            'denominator' => count($answers),
            'numerator_is' => 'modules whose applicability is decided either way',
            'denominator_is' => 'every module §24 declares',
            'excluded_unknown' => $unknown,
            'excluded_unknown_is' => 'modules nobody has researched for this entity — counted as '
                .'neither applicable nor not applicable',
        ];

        if ($unknown === 0) {
            return Metric::ok($percent, $meta);
        }

        return Metric::estimated(
            $percent,
            sprintf(
                'Covers part of the picture: %d of %d modules have no researched evidence either '
                .'way for this entity and are counted as neither.',
                $unknown,
                count($answers),
            ),
            $meta,
            sprintf(
                'يغطي جزءاً من الصورة: %d من %d وحدة بلا دليل مبحوث في أي اتجاه لهذا الكيان، '
                .'ولا تُحتسب في أي منهما.',
                $unknown,
                count($answers),
            ),
        );
    }

    /**
     * @param  list<string>  $registrations
     * @param  list<string>  $deregistered
     * @param  list<string>  $facts
     * @return array{state: string, basis: string, basis_ar: string, evidence: list<string>}
     */
    private function decide(string $module, array $registrations, array $deregistered, array $facts): array
    {
        $kinds = self::REGISTRATION_EVIDENCE[$module] ?? [];
        $keys = self::FACT_EVIDENCE[$module] ?? [];

        $heldRegistrations = array_values(array_intersect($kinds, $registrations));
        $heldFacts = array_values(array_intersect($keys, $facts));

        if ($heldRegistrations !== []) {
            return [
                'state' => self::APPLICABLE,
                'basis' => 'The entity holds a live registration of kind: '
                    .implode(', ', $heldRegistrations).'.',
                'basis_ar' => 'يحمل الكيان تسجيلاً سارياً من نوع: '.implode('، ', $heldRegistrations).'.',
                'evidence' => array_map(static fn (string $k): string => 'registration:'.$k, $heldRegistrations),
            ];
        }

        if ($heldFacts !== []) {
            return [
                'state' => self::APPLICABLE,
                'basis' => 'A conclusive dated fact is recorded for: '.implode(', ', $heldFacts).'.',
                'basis_ar' => 'توجد واقعة مؤرَّخة قاطعة مسجلة لـ: '.implode('، ', $heldFacts).'.',
                'evidence' => array_map(static fn (string $k): string => 'fact:'.$k, $heldFacts),
            ];
        }

        /*
         * The one negative this class will draw. A deregistration is an authority's own act, so it
         * is positive evidence rather than an absence — but only where nothing else of the module's
         * kind is live, which the two branches above have already established.
         */
        $withdrawn = array_values(array_intersect($kinds, $deregistered));

        if ($withdrawn !== []) {
            return [
                'state' => self::NOT_APPLICABLE,
                'basis' => 'The entity deregistered for: '.implode(', ', $withdrawn)
                    .', and holds no other live evidence that this module applies.',
                'basis_ar' => 'ألغى الكيان تسجيله في: '.implode('، ', $withdrawn)
                    .'، ولا يحمل دليلاً سارياً آخر على انطباق هذه الوحدة.',
                'evidence' => array_map(static fn (string $k): string => 'deregistration:'.$k, $withdrawn),
            ];
        }

        return [
            'state' => self::UNKNOWN,
            'basis' => 'Nothing on record decides whether this module applies to this entity. '
                .'Deciding it needs either a registration, a conclusive dated fact, or a researched '
                .'rule for the jurisdiction — and §24 forbids reading the absence of all three as '
                .'"does not apply".',
            'basis_ar' => 'لا شيء في السجل يبتّ في انطباق هذه الوحدة على هذا الكيان. ويحتاج البتّ '
                .'إلى تسجيل أو واقعة مؤرَّخة قاطعة أو قاعدة مبحوثة للولاية القضائية، ويمنع البند ٢٤ '
                .'قراءة غياب الثلاثة على أنه "لا ينطبق".',
            'evidence' => [],
        ];
    }

    /** @return array{state: string, basis: string, basis_ar: string, evidence: list<string>} */
    private function unresearched(LegalEntity $entity): array
    {
        return [
            'state' => self::UNKNOWN,
            'basis' => sprintf(
                'No published rule pack covers %s, so no module\'s applicability can be concluded '
                .'there. No coverage means unknown, never compliance.',
                (string) $entity->country_code,
            ),
            'basis_ar' => sprintf(
                'لا تغطي أي حزمة قواعد منشورة %s، فلا يمكن استنتاج انطباق أي وحدة هناك. '
                .'وغياب التغطية يعني المجهول لا الامتثال.',
                (string) $entity->country_code,
            ),
            'evidence' => [],
        ];
    }

    private function jurisdictionHasCoverage(LegalEntity $entity): bool
    {
        if ($entity->jurisdiction_id === null) {
            return false;
        }

        $jurisdiction = Jurisdiction::query()->find($entity->jurisdiction_id);

        return $jurisdiction !== null && $jurisdiction->hasCoverage();
    }

    /** @return list<string> */
    private function liveRegistrationKinds(LegalEntity $entity, CarbonImmutable $asOf): array
    {
        return LegalEntityRegistration::query()
            ->where('legal_entity_id', $entity->id)
            ->active()
            ->inForceOn($asOf)
            ->distinct()
            ->pluck('kind')
            ->map(strval(...))
            ->values()
            ->all();
    }

    /**
     * The kinds this entity has deregistered for.
     *
     * `deregistered` only. `suspended` is not a negative — a suspended licence is a licence whose
     * obligations usually continue — and `expired` is the state that most often means nobody
     * renewed rather than that the regime stopped applying.
     *
     * @return list<string>
     */
    private function deregisteredKinds(LegalEntity $entity): array
    {
        return LegalEntityRegistration::query()
            ->where('legal_entity_id', $entity->id)
            ->where('status', 'deregistered')
            ->distinct()
            ->pluck('kind')
            ->map(strval(...))
            ->values()
            ->all();
    }

    /** @return list<string> */
    private function conclusiveFactKeys(LegalEntity $entity, CarbonImmutable $asOf): array
    {
        $keys = [];

        // Per key, because `conclusive()` applies a different standard depending on the key: §15
        // holds the activity and market facts to `verified` alone, and one query over all of them
        // would have to pick a single standard and would pick the looser one.
        foreach (array_unique(array_merge(...array_values(self::FACT_EVIDENCE))) as $key) {
            $present = LegalEntityFact::query()
                ->where('legal_entity_id', $entity->id)
                ->ofKind($key)
                ->conclusive($key)
                ->current()
                ->effectiveOn($asOf)
                ->exists();

            if ($present) {
                $keys[] = $key;
            }
        }

        return $keys;
    }
}
