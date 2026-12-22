<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceVersion;

/**
 * How one line of a scenario's answer is written, whatever type of scenario it came from.
 *
 * Every line names the jurisdiction, the rule, its version and the accepted text behind it, or says
 * that nobody has written a rule for the thing it is about. There is no third kind of line.
 */
final class ScenarioEntries
{
    public const REGISTRATION = 'registration';

    public const LICENCE = 'licence';

    public const FILING = 'filing';

    public const RECORD_KEEPING = 'record_keeping';

    public const EMPLOYMENT = 'employment';

    public const CUSTOMS = 'customs';

    public const PERMANENT_ESTABLISHMENT = 'permanent_establishment';

    public const INTERCOMPANY = 'intercompany';

    public const TAX = 'tax';

    public const DUTY = 'duty';

    /** Rule-key segments that say a rule is about dealings between companies of one group. */
    private const INTERCOMPANY_KEYS = ['transfer_pricing', 'related_party', 'intercompany'];

    /**
     * What a line is about, in the words a reader groups by.
     *
     * @return array<string, array{en: string, ar: string}>
     */
    public static function categories(): array
    {
        return [
            self::REGISTRATION => ['en' => 'Registrations', 'ar' => 'التسجيلات'],
            self::LICENCE => ['en' => 'Licences and permits', 'ar' => 'الرخص والتصاريح'],
            self::FILING => ['en' => 'Returns and filings', 'ar' => 'الإقرارات والتقديمات'],
            self::RECORD_KEEPING => ['en' => 'Records to keep', 'ar' => 'السجلات الواجب حفظها'],
            self::EMPLOYMENT => ['en' => 'Employer duties', 'ar' => 'واجبات صاحب العمل'],
            self::CUSTOMS => ['en' => 'Customs duties of an importer', 'ar' => 'واجبات المستورد الجمركية'],
            self::PERMANENT_ESTABLISHMENT => ['en' => 'Taxable presence', 'ar' => 'الوجود الخاضع للضريبة'],
            self::INTERCOMPANY => ['en' => 'Dealings inside the group', 'ar' => 'التعاملات داخل المجموعة'],
            self::TAX => ['en' => 'Tax treatment', 'ar' => 'المعاملة الضريبية'],
            self::DUTY => ['en' => 'Other duties', 'ar' => 'واجبات أخرى'],
        ];
    }

    /**
     * What a pack is about, for a sentence that says none of that kind was found.
     *
     * @return array<string, array{en: string, ar: string}>
     */
    public static function topics(): array
    {
        return [
            'corporate_tax' => ['en' => 'tax on profits', 'ar' => 'ضريبة الأرباح'],
            'value_added_tax' => ['en' => 'tax on sales', 'ar' => 'ضريبة المبيعات'],
            'withholding_tax' => ['en' => 'withholding on payments', 'ar' => 'الاستقطاع من المدفوعات'],
            'payroll_and_social' => ['en' => 'payroll and social contributions', 'ar' => 'الرواتب والاشتراكات الاجتماعية'],
            'customs_and_trade' => ['en' => 'customs and trade', 'ar' => 'الجمارك والتجارة'],
            'company_formation' => ['en' => 'forming a company', 'ar' => 'تأسيس الشركات'],
            'licensing' => ['en' => 'licensing', 'ar' => 'الترخيص'],
            'employment' => ['en' => 'employing people', 'ar' => 'توظيف الأشخاص'],
        ];
    }

    /**
     * What every published line carries.
     *
     * The source is the *version* of the text rather than the publication: a citation naming only
     * the gazette resolves to whatever it says today.
     *
     * @return array<string, mixed>
     */
    public static function citation(LegalRule $rule, LegalRuleVersion $version, int $jurisdictionId): array
    {
        $packVersion = $version->packVersion;

        return [
            'jurisdiction_id' => $jurisdictionId,
            'rule_id' => (int) $rule->id,
            'rule_key' => (string) $rule->key,
            'rule_version_id' => (int) $version->id,
            'rule_version_label' => (string) $version->version_label,
            'effective_from' => $version->effective_from?->toDateString(),
            'pack' => $packVersion?->pack?->code,
            'pack_version' => $packVersion?->version_label,
            'source_version_ids' => $version->sourceVersions
                ->map(static fn (LegalSourceVersion $source): int => (int) $source->id)->values()->all(),

            // An active version can never be a model's proposal, so this is false on every line. It
            // is published so that a reader does not have to know that.
            'is_ai_proposed' => $version->isProposal(),
            'title' => (string) $rule->title,
            'title_ar' => (string) $rule->title_ar,
        ];
    }

    /** @return array<string, mixed> */
    public static function cite(RuleReading $reading): array
    {
        return self::citation($reading->rule, $reading->version, $reading->jurisdictionId);
    }

    /**
     * One duty a rule states, and whether it would fall on the situation supposed.
     *
     * @return array<string, mixed>
     */
    public static function duty(RuleReading $reading, ?string $side = null): array
    {
        $outcome = $reading->outcome();

        return [
            ...self::cite($reading),
            'kind' => $reading->kind(),
            'topic' => $reading->topic(),
            'category' => self::categoryOf($reading),
            'side' => $side,
            'applies' => $reading->answer(),
            ...self::said($reading->kind(), $outcome),
            ...self::why($reading),
        ];
    }

    /**
     * How a rule reached its answer: what it rested on, what it is waiting for, and the trace.
     *
     * @return array<string, mixed>
     */
    public static function why(RuleReading $reading): array
    {
        return [
            'rests_on' => $reading->basis,
            'waiting_for' => $reading->verdict->missing,
            'refused' => $reading->verdict->refused,
            'trace' => $reading->verdict->trace,
        ];
    }

    /**
     * A thing nobody has written an approved rule for, published as what it is.
     *
     * @return array<string, mixed>
     */
    public static function unknown(
        int $jurisdictionId,
        string $kind,
        string $en,
        string $ar,
        ?string $category = null,
        ?string $side = null,
    ): array {
        return [
            'jurisdiction_id' => $jurisdictionId,
            'rule_id' => null,
            'rule_key' => null,
            'rule_version_id' => null,
            'rule_version_label' => null,
            'effective_from' => null,
            'pack' => null,
            'pack_version' => null,
            'source_version_ids' => [],
            'is_ai_proposed' => false,
            'kind' => $kind,
            'category' => $category,
            'side' => $side,
            'applies' => RuleEvaluator::UNKNOWN,
            'unavailable' => SimulatedBasis::noCoverage($en, $ar),
            'note' => $en,
            'note_ar' => $ar,
        ];
    }

    /**
     * No approved rule on a whole subject the question turns on.
     *
     * @return array<string, mixed>
     */
    public static function uncovered(int $jurisdictionId, string $topic, string $asOf, ?string $category = null): array
    {
        $label = self::topics()[$topic] ?? ['en' => str_replace('_', ' ', $topic), 'ar' => str_replace('_', ' ', $topic)];

        return [
            ...self::unknown(
                $jurisdictionId,
                'coverage',
                'No approved rule here covers '.$label['en'].' on '.$asOf.'. What it would require is '
                    .'unknown, which is not the same as nothing.',
                'لا توجد هنا قاعدة معتمدة عن '.$label['ar'].' في '.$asOf.'. وما تقتضيه غير معروف، '
                    .'وهذا ليس كعدم اقتضاء شيء.',
                $category,
            ),
            'topic' => $topic,
        ];
    }

    public static function categoryOf(RuleReading $reading): string
    {
        if ($reading->isAbout(self::PERMANENT_ESTABLISHMENT)) {
            return self::PERMANENT_ESTABLISHMENT;
        }

        if (self::isIntercompany($reading)) {
            return self::INTERCOMPANY;
        }

        return match ($reading->kind()) {
            RuleOutcome::REGISTRATION_THRESHOLD => self::REGISTRATION,
            RuleOutcome::FILING_REQUIREMENT => self::FILING,
            RuleOutcome::RECORD_KEEPING => self::RECORD_KEEPING,
            default => match ($reading->topic()) {
                'licensing' => self::LICENCE,
                'company_formation' => self::REGISTRATION,
                'employment', 'payroll_and_social' => self::EMPLOYMENT,
                'customs_and_trade' => self::CUSTOMS,
                'corporate_tax', 'value_added_tax', 'withholding_tax' => self::TAX,
                default => self::DUTY,
            },
        };
    }

    /**
     * Whether a rule is about dealings between companies of one group.
     *
     * By what the rule reads or by what its curator called it, never by its title: a title is prose.
     */
    public static function isIntercompany(RuleReading $reading): bool
    {
        if ($reading->isAbout(...self::INTERCOMPANY_KEYS)) {
            return true;
        }

        foreach ($reading->declared as $name => $spec) {
            if (in_array($name, [SuppositionName::HAS_RELATED_PARTY_DEALINGS, SuppositionName::RELATED_PARTY_VALUE], true)) {
                return true;
            }

            if (is_array($spec) && ($spec['source'] ?? null) === RuleInputs::FROM_FACT && ($spec['fact_key'] ?? null) === 'related_party') {
                return true;
            }
        }

        return false;
    }

    /**
     * How many lines there are of each kind, and the rule versions behind each number.
     *
     * Only lines a rule is behind are counted. An unknown is listed and not counted as a duty, and a
     * duty nobody could settle is counted apart from the ones a rule says would apply.
     *
     * @param  list<array<string, mixed>>  $entries
     * @return list<array<string, mixed>>
     */
    public static function counts(array $entries): array
    {
        $counts = [];

        foreach ($entries as $entry) {
            $category = $entry['category'] ?? null;

            if (! is_string($category) || ($entry['rule_version_id'] ?? null) === null) {
                continue;
            }

            $counts[$category] ??= ['would_apply' => [], 'not_settled' => []];

            match ($entry['applies'] ?? null) {
                RuleEvaluator::YES => $counts[$category]['would_apply'][] = (int) $entry['rule_version_id'],
                RuleEvaluator::UNKNOWN => $counts[$category]['not_settled'][] = (int) $entry['rule_version_id'],
                default => null,
            };
        }

        $rows = [];

        foreach (self::categories() as $category => $label) {
            if (! isset($counts[$category]) || ($counts[$category]['would_apply'] === [] && $counts[$category]['not_settled'] === [])) {
                continue;
            }

            $rows[] = [
                'category' => $category,
                'label' => $label['en'],
                'label_ar' => $label['ar'],
                'would_apply' => count($counts[$category]['would_apply']),
                'would_apply_rule_version_ids' => $counts[$category]['would_apply'],
                'not_settled' => count($counts[$category]['not_settled']),
                'not_settled_rule_version_ids' => $counts[$category]['not_settled'],
            ];
        }

        return $rows;
    }

    /**
     * The conclusion a rule states, in the fields its kind has.
     *
     * @param  array<string, mixed>  $outcome
     * @return array<string, mixed>
     */
    private static function said(string $kind, array $outcome): array
    {
        return match ($kind) {
            RuleOutcome::FILING_REQUIREMENT => [
                'form' => isset($outcome['form']) ? (string) $outcome['form'] : null,
                'frequency' => isset($outcome['frequency']) ? (string) $outcome['frequency'] : null,
                'channel' => $outcome['channel'] ?? null,
                'dated_by' => $outcome['dated_by'] ?? null,

                // A date needs a period that has begun, and a supposed company has none.
                'deadline' => null,
                'note' => 'A return this rule would require. It has no deadline here: a date comes from '
                    .'the dating rule it names, applied to a period that has begun.',
                'note_ar' => 'إقرارٌ تقتضيه هذه القاعدة. ولا موعد نهائي له هنا: فالتاريخ يأتي من قاعدة '
                    .'التأريخ التي يسمّيها، مطبَّقةً على مدة بدأت.',
            ],
            RuleOutcome::RECORD_KEEPING => [
                'years' => $outcome['years'] ?? null,
                'months' => $outcome['months'] ?? null,
                'scope' => $outcome['scope'] ?? null,
            ],
            default => [],
        };
    }
}
