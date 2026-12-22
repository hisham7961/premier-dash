<?php

declare(strict_types=1);

namespace App\Domain\Legal\Risk;

use App\Domain\Legal\ActivityNames;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\Ordering;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Simulation\SuppositionName;
use App\Domain\Support\Figures;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * The conditions of a rule and what each came to for one risk, in words.
 *
 * A line names the thing and then what the rule asks of it, "Employees: more than 100", because that
 * order reads as a sentence in either language whatever the thing is.
 */
final class ConditionWords
{
    private const GROUPS = [
        RuleExpression::ALL => ['All of these', 'كل ما يلي'],
        RuleExpression::ANY => ['At least one of these', 'واحد على الأقل مما يلي'],
        RuleExpression::NOT => ['Not this', 'ليس ما يلي'],
    ];

    private const COMPARED = [
        '=' => ['{value}', '{value}'],
        '!=' => ['not {value}', 'غير {value}'],
        '<' => ['less than {value}', 'أقل من {value}'],
        '<=' => ['{value} or less', '{value} أو أقل'],
        '>' => ['more than {value}', 'أكثر من {value}'],
        '>=' => ['{value} or more', '{value} أو أكثر'],
    ];

    private const COMPARED_DAYS = [
        '=' => ['{value}', '{value}'],
        '!=' => ['not {value}', 'غير {value}'],
        '<' => ['before {value}', 'قبل {value}'],
        '<=' => ['{value} or before', '{value} أو قبله'],
        '>' => ['after {value}', 'بعد {value}'],
        '>=' => ['{value} or after', '{value} أو بعده'],
    ];

    private const ASKED = [
        RuleExpression::KNOWN => ['on record', 'مسجَّل'],
        RuleExpression::IN => ['one of {values}', 'أحد هذه: {values}'],
        RuleExpression::ANY_IN => ['at least one of {values}', 'واحد على الأقل من {values}'],
        RuleExpression::ALL_IN => ['nothing but {values}', 'لا شيء سوى {values}'],
    ];

    private const RANKED = [
        RuleExpression::ANY_RANKED_IN => [
            Ordering::FROM_HIGHEST => ['of the {take} largest, at least one of {values}', 'من بين الأكبر، وعددها {take}، واحد على الأقل من {values}'],
            Ordering::FROM_LOWEST => ['of the {take} smallest, at least one of {values}', 'من بين الأصغر، وعددها {take}، واحد على الأقل من {values}'],
        ],
        RuleExpression::ALL_RANKED_IN => [
            Ordering::FROM_HIGHEST => ['of the {take} largest, nothing but {values}', 'من بين الأكبر، وعددها {take}، لا شيء سوى {values}'],
            Ordering::FROM_LOWEST => ['of the {take} smallest, nothing but {values}', 'من بين الأصغر، وعددها {take}، لا شيء سوى {values}'],
        ],
    ];

    /** A unit that is not money or a share, where the figure alone would leave it unsaid. */
    private const UNITS = [
        'days' => ['{value} (in days)', '{value} (بالأيام)'],
        'months' => ['{value} (in months)', '{value} (بالأشهر)'],
        'years' => ['{value} (in years)', '{value} (بالسنوات)'],
    ];

    private const NO_CONDITIONS = ['No conditions: it applies to everyone it reaches', 'بلا شروط: تنطبق على كل من تشمله'];

    private const UNREADABLE = ['The rule cannot be read as it is written', 'تعذّرت قراءة القاعدة بصيغتها الحالية'];

    private const ON_RECORD = ['On record: {value}', 'المسجَّل: {value}'];

    private const ANSWERED = ['The answer given: {value}', 'الإجابة المذكورة: {value}'];

    private const ANSWERED_OUT_OF_SIGHT = ['Answered. The answer can name people or companies, so reading it takes that permission.', 'أُجيب عنه. قد تذكر الإجابة أشخاصاً أو شركات، فقراءتها تحتاج إلى صلاحية ذلك.'];

    private const PROTECTED = ['The record behind it is protected, so only the result is shown.', 'السجل الذي يستند إليه محمي، فلا تظهر إلا النتيجة.'];

    public function __construct(private readonly ActivityNames $activities = new ActivityNames) {}

    /**
     * A stored trace, line for line.
     *
     * @param  array<string, mixed>  $line  as {@see RuleEvaluator} wrote it
     * @param  array<string, mixed>  $inputs  what the rule declares
     * @param  array<string, mixed>  $answers  what a person answered, by input
     * @return array{text: array{en: string, ar: string}, state: string, is_a_group: bool, because: array{en: string, ar: string}|null, children: list<array<string, mixed>>}
     */
    public function tree(array $line, array $inputs, array $answers, RiskDisclosure $disclosure): array
    {
        $children = array_values(array_filter((array) ($line['children'] ?? []), is_array(...)));
        $name = (string) ($line['input'] ?? '');
        $spec = is_array($inputs[$name] ?? null) ? $inputs[$name] : [];

        return [
            'text' => $this->asks($line, $name, $spec),
            'state' => RiskConditions::STATES[$line['answer'] ?? ''] ?? RiskConditions::UNKNOWN,
            'is_a_group' => $children !== [],
            'because' => $children === [] ? $this->because($line, $name, $spec, array_key_exists($name, $answers), $disclosure) : null,
            'children' => array_map(fn (array $child): array => $this->tree($child, $inputs, $answers, $disclosure), $children),
        ];
    }

    /**
     * What one line asks.
     *
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $spec
     * @return array{en: string, ar: string}
     */
    private function asks(array $line, string $name, array $spec): array
    {
        $operator = (string) ($line['op'] ?? '');

        if (isset(self::GROUPS[$operator])) {
            return self::both(self::GROUPS[$operator]);
        }

        if ($name === '') {
            return self::both($operator === RuleExpression::ALWAYS ? self::NO_CONDITIONS : self::UNREADABLE);
        }

        // A comparison is written down under its own sign and not under the word for comparing.
        $compared = ($spec['type'] ?? null) === RuleInputs::DATE ? self::COMPARED_DAYS : self::COMPARED;
        $asked = $compared[$operator] ?? self::ASKED[$operator] ?? self::RANKED[$operator][$line['from'] ?? ''] ?? null;

        if ($asked === null) {
            return self::both(self::UNREADABLE);
        }

        [$label, $labelAr] = SuppositionName::called($name, $spec);
        $value = $this->value($line['value'] ?? '', $name, $spec);
        $values = array_map(fn (mixed $one): array => $this->value($one, $name, $spec), (array) ($line['values'] ?? []));
        $taken = (string) ($line['places_asked_for'] ?? '');

        return [
            'en' => Figures::name(ucfirst($label)).': '.strtr($asked[0], ['{value}' => $value['en'], '{take}' => $taken, '{values}' => implode(', ', array_column($values, 'en'))]),
            'ar' => Figures::name($labelAr).': '.strtr($asked[1], ['{value}' => $value['ar'], '{take}' => $taken, '{values}' => implode('، ', array_column($values, 'ar'))]),
        ];
    }

    /**
     * What settled a line, or what kept it open.
     *
     * Nothing where nobody recorded the thing: that is listed once beneath the conditions, with who
     * can put it right, and saying it on every line that reads it would bury the ones that are not
     * missing.
     *
     * @param  array<string, mixed>  $line
     * @param  array<string, mixed>  $spec
     * @return array{en: string, ar: string}|null
     */
    private function because(array $line, string $name, array $spec, bool $isAnswered, RiskDisclosure $disclosure): ?array
    {
        if (($line['answer'] ?? null) === RuleEvaluator::UNKNOWN) {
            $reason = (string) ($line['reason'] ?? '');

            return in_array($reason, ['', 'no_evidence'], true) ? null : [
                'en' => (string) __('legal.rule_trace_'.$reason, [], 'en'),
                'ar' => (string) __('legal.rule_trace_'.$reason, [], 'ar'),
            ];
        }

        if (! array_key_exists('evidence', $line)) {
            return null;
        }

        if (($line['evidence_is_protected'] ?? false) === true) {
            return self::both(self::PROTECTED);
        }

        if ($isAnswered && ! $disclosure->parties) {
            return self::both(self::ANSWERED_OUT_OF_SIGHT);
        }

        $value = $this->value($line['evidence'], $name, $spec);
        $said = $isAnswered ? self::ANSWERED : self::ON_RECORD;

        return ['en' => strtr($said[0], ['{value}' => $value['en']]), 'ar' => strtr($said[1], ['{value}' => $value['ar']])];
    }

    /**
     * One value a rule compares with or read, as a person would write it.
     *
     * @param  array<string, mixed>  $spec
     * @return array{en: string, ar: string}
     */
    private function value(mixed $value, string $name, array $spec): array
    {
        $type = (string) ($spec['type'] ?? '');
        $written = is_scalar($value) ? (string) $value : '';

        if ($type === RuleInputs::BOOLEAN) {
            return self::both(in_array($value, [true, 'true'], true) ? ['yes', 'نعم'] : ['no', 'لا']);
        }

        $said = SuppositionName::says($name, $spec, $written);

        if ($said['says'] !== null) {
            return ['en' => $said['says'], 'ar' => (string) $said['says_ar']];
        }

        return match ($type) {
            RuleInputs::DECIMAL => self::figure($written, (string) ($spec['unit'] ?? '')),
            RuleInputs::INTEGER => self::same(Figures::group($written)),
            RuleInputs::DATE => self::day($written),
            RuleInputs::STRING => in_array($spec['fact_key'] ?? null, [LegalFactKey::LICENSED_ACTIVITY, LegalFactKey::ACTUAL_ACTIVITY], true)
                || in_array($name, [SuppositionName::ACTIVITY_CODE, SuppositionName::ACTIVITY_CODES], true)
                    ? $this->activities->of([$written])[$written]
                    : self::same(str_replace('_', ' ', $written)),
            default => self::same($written),
        };
    }

    /** @return array{en: string, ar: string} */
    private static function figure(string $written, string $unit): array
    {
        if (! is_numeric($written)) {
            return self::same($written);
        }

        if (str_starts_with($unit, 'currency:')) {
            return self::same((string) Figures::money($written, substr($unit, 9)));
        }

        $figure = Figures::group((string) BigDecimal::of($written)->strippedOfTrailingZeros());

        if ($unit === 'percent') {
            return self::same($figure.'%');
        }

        $said = self::UNITS[$unit] ?? null;

        return $said === null
            ? self::same($figure)
            : ['en' => strtr($said[0], ['{value}' => $figure]), 'ar' => strtr($said[1], ['{value}' => $figure])];
    }

    /** @return array{en: string, ar: string} */
    private static function day(string $written): array
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $written) !== 1) {
            return self::same($written);
        }

        $on = CarbonImmutable::parse($written);

        return ['en' => $on->locale('en')->isoFormat('D MMMM YYYY'), 'ar' => $on->locale('ar')->isoFormat('D MMMM YYYY')];
    }

    /**
     * @param  array{0: string, 1: string}  $said
     * @return array{en: string, ar: string}
     */
    private static function both(array $said): array
    {
        return ['en' => $said[0], 'ar' => $said[1]];
    }

    /** @return array{en: string, ar: string} */
    private static function same(string $written): array
    {
        return ['en' => $written, 'ar' => $written];
    }
}
