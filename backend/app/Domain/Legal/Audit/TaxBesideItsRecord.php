<?php

declare(strict_types=1);

namespace App\Domain\Legal\Audit;

use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;

/**
 * What a tax comes to by the rules of then, set beside what is on record of it for the same days.
 *
 * Done in one place for every tax there is a return for, so that two of them do not come to say the same
 * thing in two ways. The two amounts agree, or differ, or nothing is on record, which is said also where
 * no tax came out, or they cannot be set
 * beside each other and the reason is given. Neither is ever said to be the right one.
 */
final readonly class TaxBesideItsRecord
{
    /** What the amount on record was read from. */
    public const RETURNS = 'returns';

    public const DOCUMENTS = 'documents';

    /**
     * @param  string  $stands  one of {@see ComparedLine}'s
     * @param  array{code: string, en: string, ar: string}|null  $reason  why they were not compared
     */
    private function __construct(
        public string $stands,
        public ?string $beside = null,
        public ?AuditFinding $finding = null,
        public ?array $reason = null,
    ) {}

    /**
     * @param  Money  $asked  what the rules give
     * @param  Money|null  $onDocuments  what the documents themselves show of it, for a tax that is on them
     * @param  list<array<string, mixed>>  $rules  the rates it was worked out at, with their days
     * @param  array<string, mixed>  $scope
     * @param  array{en: string, ar: string}  $whereNothing  what somebody could do where nothing is on record
     * @param  array<string, int>  $about  the company and the place, where it is about one of several
     */
    public static function of(
        Money $asked,
        RecordOfATax $record,
        ?Money $onDocuments,
        string $tax,
        array $rules,
        AuditPeriod $period,
        array $scope,
        array $whereNothing,
        array $about = [],
    ): self {
        [$amount, $beside] = match (true) {
            $record->amount !== null => [$record->amount, self::RETURNS],
            $onDocuments !== null && ! $onDocuments->isZero() => [$onDocuments, self::DOCUMENTS],
            default => [null, null],
        };

        $evidence = [
            'period_key' => $period->key, 'tax' => $tax, ...$about,
            'rule_version_ids' => array_column($rules, 'rule_version_id'), 'rules' => HistoricalAudit::whenEachGoverned($rules),
        ];
        $versions = array_values(array_unique(array_column($rules, 'rule_version_id')));

        if ($amount === null) {
            return match (true) {
                $record->stands !== RecordOfATax::NOTHING => new self(ComparedLine::NOT_SETTLED, reason: self::whyNotBeside($record)),
                $asked->isZero() => new self(ComparedLine::NO_TAX_CAME_OUT),
                default => new self(ComparedLine::NOTHING_ON_RECORD, finding: new AuditFinding(
                    type: FindingType::NOTHING_ON_RECORD_OF_A_TAX,
                    scope: $scope,
                    evidence: [['kind' => 'tax_without_a_record', ...$evidence]],
                    methodologyByLocale: FindingType::describe(FindingType::NOTHING_ON_RECORD_OF_A_TAX),
                    confidence: FindingConfidence::INCOMPLETE_EVIDENCE,
                    affectedPeriods: [$period->key],
                    remediation: $whereNothing,
                    figures: ['tax_estimated' => $asked->toDecimalString()],
                    ruleVersionIds: $versions,
                    currency: $asked->currency,
                )),
            };
        }

        if ($amount->currency !== $asked->currency) {
            return new self(ComparedLine::NOT_SETTLED, $beside, reason: [
                'code' => Unavailable::UNITS_DO_NOT_CONVERT,
                'en' => 'The rules give this tax in '.$asked->currency.' and what is on record of it is in '.$amount->currency.', so the two were not set beside each other.',
                'ar' => 'تعطي القواعد هذه الضريبة بعملة '.$asked->currency.' والمسجَّل منها بعملة '.$amount->currency.'، فلم يوضع أحدهما بجانب الآخر.',
            ]);
        }

        $agrees = $beside === self::RETURNS
            ? $record->agreesWith($asked)
            : $amount->minus($asked)->abs()->compareTo(Money::of(1, $asked->currency)) < 0;

        return $agrees ? new self(ComparedLine::ON_RECORD, $beside) : new self(ComparedLine::DIFFERS, $beside, new AuditFinding(
            type: FindingType::TAX_ON_RECORD_DIFFERS_FROM_THE_RULES_OF_THEN,
            scope: $scope,
            evidence: [[
                'kind' => 'tax_beside_its_record', ...$evidence,
                'beside' => $beside, 'records' => $record->records, 'company_ids_with_a_record' => $record->companies,
            ]],
            methodologyByLocale: FindingType::describe(FindingType::TAX_ON_RECORD_DIFFERS_FROM_THE_RULES_OF_THEN),
            confidence: FindingConfidence::RULE_APPLIED,
            affectedPeriods: [$period->key],
            remediation: [
                'en' => 'Open the return of these days beside the working on the tax page, and check the rule named here against the text it cites. The difference can come from either side: entries posted after the return was handed in, an adjustment the return made that is not recorded here, or a rule that was read wrongly.',
                'ar' => 'افتح إقرار هذه الأيام بجانب الاحتساب في صفحة الضريبة، وراجع القاعدة المذكورة هنا مقابل النص الذي تستند إليه. وقد يأتي الفرق من أي من الجانبين: قيود رُحّلت بعد تقديم الإقرار، أو تعديل أجراه الإقرار وغير مسجَّل هنا، أو قاعدة قُرئت خطأً.',
            ],
            figures: [
                'tax_recorded' => $amount->toDecimalString(),
                'tax_estimated' => $asked->toDecimalString(),
                'difference' => $amount->minus($asked)->toDecimalString(),
            ],
            ruleVersionIds: $versions,
            currency: $asked->currency,
        ));
    }

    /** @return array{code: string, en: string, ar: string} */
    private static function whyNotBeside(RecordOfATax $record): array
    {
        return ['code' => Unavailable::NOTHING_TO_COMPARE, ...($record->stands === RecordOfATax::OF_OTHER_DAYS
            ? [
                'en' => 'What is on record of this tax is for other days than these, or for some of them only, so the two cannot be set beside each other. Choose periods as long as those of the returns.',
                'ar' => 'المسجَّل من هذه الضريبة لأيام غير هذه، أو لبعضها فقط، فلا يمكن وضع أحدهما بجانب الآخر. اختر فترات بطول فترات الإقرارات.',
            ]
            : [
                'en' => 'What is on record of this tax for these days states no amount that could be read, or amounts in several currencies.',
                'ar' => 'المسجَّل من هذه الضريبة لهذه الأيام لا يذكر مبلغاً يمكن قراءته، أو يذكر مبالغ بعملات عدة.',
            ])];
    }
}
