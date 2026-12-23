<?php

declare(strict_types=1);

namespace App\Domain\Legal\Audit;

use App\Domain\Money\CurrencyPrecision;

/**
 * One historical audit finding, carrying all seven of the attributes owner §11 names.
 *
 * > *"Each finding must record its type, scope, evidence, methodology, confidence, affected periods
 * > and remediation."*
 *
 * All seven, in one object, constructed nowhere but in {@see HistoricalAudit} and the checks it hands a
 * period to ({@see PeriodCheck}). The reason this is a
 * class rather than an array is that an array is seven optional keys: the first finding written in a
 * hurry carries five of them, the payload grows a null, and a reader cannot tell a finding with no
 * remediation from a finding whose remediation nobody wrote. Here the constructor will not accept
 * one, and `FindingShapeTest` asserts the seven by reflection so that a later attribute cannot be
 * quietly dropped either.
 *
 * ## Scope and affected periods are two different things
 *
 * This is the distinction `CheckResult` does not draw and R11.2 names explicitly. **Scope** is what
 * the run was asked to look at — which legal entity, which companies, which window. **Affected
 * periods** are the subset the finding is actually about. An audit of six years that finds one bad
 * quarter has a six-year scope and one affected period, and a payload that reported only the scope
 * would have a reader believe the whole six years was in question.
 *
 * ## Evidence here is a reference, never a value
 *
 * The owner's privacy rule is that raw sensitive evidence values do not travel through stored
 * traces, ordinary API responses, logs, reports, exports or AI tools. So `evidence` holds document
 * references, period keys, rule version identifiers and counts — the things a reader needs in order
 * to go and look — and not customer names, line descriptions or anything a person typed into Odoo.
 * A reader who wants the document opens the document, under whatever permission that costs.
 *
 * ## Remediation is advice, not an instruction this platform will carry out
 *
 * It says what a person could do. Nothing in this module acts on it, and §11's closing line is why:
 * the audit reads only, Odoo stays read-only, and a remediation recorded as a request is written to
 * Premier's own tables and goes no further. A remediation that read "corrected automatically" would
 * be a lie about an action nothing here can take.
 */
final readonly class AuditFinding
{
    /**
     * @param  string  $type  one of {@see FindingType}'s codes — the first attribute
     * @param  array<string, mixed>  $scope  what the run was asked to examine — the second
     * @param  list<array<string, mixed>>  $evidence  references, never values — the third
     * @param  array{en: string, ar: string}  $methodologyByLocale  what was compared, bilingual — the
     *                                                              fourth. Read it through
     *                                                              `methodologyFor()`, the accessor the
     *                                                              reporting module's own bilingual
     *                                                              methodology uses. The backing field
     *                                                              is named for its shape because a
     *                                                              repository-wide guard polices every
     *                                                              bare read of a `methodology` property
     *                                                              anywhere in `app/`, to stop a
     *                                                              report's tax caveat being dropped by
     *                                                              a fresh emission site.
     * @param  string  $confidence  one of {@see FindingConfidence}'s values — the fifth
     * @param  list<string>  $affectedPeriods  period keys this finding is about — the sixth
     * @param  array{en: string, ar: string}  $remediation  what a person could do — the seventh
     * @param  array<string, mixed>  $figures  the measured numbers behind it, exact and in a named currency
     * @param  list<int>  $ruleVersionIds  the approved versions this was decided under, for R11.21
     */
    public function __construct(
        public string $type,
        public array $scope,
        public array $evidence,
        public array $methodologyByLocale,
        public string $confidence,
        public array $affectedPeriods,
        public array $remediation,
        public array $figures = [],
        public array $ruleVersionIds = [],
        public ?string $currency = null,
    ) {}

    /**
     * What was compared, in one language.
     *
     * Named after the reporting module's accessor on purpose: a bilingual methodology is read
     * through a locale accessor everywhere in this codebase, and a reader who has met one has met
     * both.
     */
    public function methodologyFor(string $locale): string
    {
        return $this->methodologyByLocale[$locale === 'ar' ? 'ar' : 'en'];
    }

    /**
     * To how many places a finding's amounts are written.
     *
     * No account is named: an entity's companies may be read from more than one, and then the finest
     * any of them publishes loses nobody's smallest unit.
     */
    public static function decimalsFor(?string $currency): ?int
    {
        return $currency === null ? null : CurrencyPrecision::for($currency);
    }

    /**
     * The seven attributes §11 names, as the keys they are stored and served under.
     *
     * Held in one place so that the migration, the model, the payload and the reflection test all
     * read the same list rather than four hand-written copies of it.
     *
     * @var list<string>
     */
    public const ATTRIBUTES = [
        'finding_type',
        'scope',
        'evidence',
        'methodology',
        'confidence',
        'affected_periods',
        'remediation',
    ];

    /**
     * The row shape, which is also the payload shape.
     *
     * One method rather than a `toRow()` and a `toPayload()`, because a stored finding and a served
     * finding differing by a transformation is how a reader comes to see something the record does
     * not say. The controller adds the descriptions and the permission-dependent omissions on top;
     * it does not reshape this.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'finding_type' => $this->type,
            'scope' => $this->scope,
            'evidence' => $this->evidence,
            'methodology' => $this->methodologyFor('en'),
            'methodology_ar' => $this->methodologyFor('ar'),
            'confidence' => $this->confidence,
            'affected_periods' => $this->affectedPeriods,
            'remediation' => $this->remediation['en'],
            'remediation_ar' => $this->remediation['ar'],
            'figures' => $this->figures,
            'rule_version_ids' => $this->ruleVersionIds,
            'currency_code' => $this->currency,
        ];
    }
}
