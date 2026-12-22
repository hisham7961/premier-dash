<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * One thing a scenario asks its author to suppose: what kind of value it is, and what it is called.
 *
 * The kinds are read here and nowhere else, so a value is held to the same reading when it is typed
 * and every time the stored scenario is opened. Each reader answers with the value in its stored form
 * or with a named problem, never with a corrected guess: a percentage of 140 is a question back to
 * the author, not a 100.
 *
 * The labels travel with the catalogue rather than living in each client, so that the web form, the
 * phone form and the list of assumptions beside an answer all use one name for one thing.
 */
final class ScenarioInput
{
    /** An exact, non-negative amount. */
    public const DECIMAL = 'decimal';

    /** A share above nought and up to a hundred. */
    public const PERCENT = 'percent';

    public const CURRENCY = 'currency';

    public const INTEGER = 'integer';

    public const BOOLEAN = 'boolean';

    /** ISO-3166 alpha-2. */
    public const COUNTRY = 'country';

    public const DATE = 'date';

    /** A short identifier the approved rules use: an entity form, a tariff line. */
    public const CODE = 'code';

    /** Several such identifiers, none twice. */
    public const CODES = 'codes';

    /** Goods or a service, in the vocabulary a rate rule reads. */
    public const PRODUCT_KIND = 'product_kind';

    /** A legal entity by id. Read through the reader's own scope, never taken on trust. */
    public const ENTITY = 'entity';

    /** An amount for each jurisdiction the scenario names. */
    public const AMOUNTS = 'amounts_by_jurisdiction';

    /** How many people, and what each is paid a year, band by band. */
    public const BANDS = 'bands';

    public const MAX_CODES = 50;

    public const MAX_BANDS = 20;

    private const CODE_SHAPE = '/^[\p{L}\p{N}][\p{L}\p{N} ._\/\-]{0,63}$/u';

    /**
     * What each input is called, and a sentence of help where the name does not carry it.
     *
     * @return array<string, array{en: string, ar: string, help: string|null, help_ar: string|null}>
     */
    public static function labels(): array
    {
        $label = static fn (string $en, string $ar, ?string $help = null, ?string $helpAr = null): array => [
            'en' => $en, 'ar' => $ar, 'help' => $help, 'help_ar' => $helpAr,
        ];

        return [
            'supposed_turnover' => $label('Supposed turnover', 'الإيراد المفترَض', 'For the whole period the limit is measured over.', 'عن كامل المدة التي يُقاس عليها الحدّ.'),
            'supposed_monthly_turnover' => $label('Supposed sales a month', 'المبيعات المفترَضة شهرياً', 'From the date above onwards. It places the month a limit would be passed.', 'ابتداءً من التاريخ أعلاه. وبه يُحدَّد الشهر الذي يُتجاوَز فيه الحدّ.'),
            'currency' => $label('Currency', 'العملة'),
            'distribution_amount' => $label('Amount to distribute', 'المبلغ المراد توزيعه'),
            'distributable_reserves' => $label('Distributable reserves', 'الاحتياطيات القابلة للتوزيع', 'From the last approved accounts, if you have them.', 'من آخر حسابات معتمدة، إن توفّرت.'),
            'recipient_country' => $label('Country of the shareholder', 'دولة المساهم'),
            'recipient_is_a_business' => $label('The shareholder is a company', 'المساهم شركة'),
            'recipient_share_percent' => $label('Share held by the shareholder', 'حصة المساهم'),
            'entity_form' => $label('Legal form', 'الشكل القانوني', 'As the rules of the jurisdiction name it.', 'كما تسمّيه قواعد الولاية القضائية.'),
            'activity_codes' => $label('Activities', 'الأنشطة', 'The codes the jurisdiction uses.', 'الرموز التي تستعملها الولاية القضائية.'),
            'headcount' => $label('Employees', 'عدد الموظفين'),
            'product_kind' => $label('What is sold', 'ما الذي يُباع'),
            'supply_country' => $label('Country it is supplied from', 'الدولة المورَّد منها'),
            'customers_are_businesses' => $label('The customers are companies', 'العملاء شركات'),
            'sales_by_jurisdiction' => $label('Sales in each destination', 'المبيعات في كل وجهة', 'For the whole period the limit is measured over.', 'عن كامل المدة التي يُقاس عليها الحدّ.'),
            'from_legal_entity_id' => $label('Moves from', 'ينتقل من'),
            'to_legal_entity_id' => $label('Moves to', 'ينتقل إلى'),
            'moved_share_percent' => $label('Share of sales that moves', 'حصة المبيعات المنقولة'),
            'customs_value' => $label('Customs value', 'القيمة الجمركية', 'As the customs authority values the goods, freight and insurance included where it counts them.', 'كما تقدّرها السلطة الجمركية، شاملةً الشحن والتأمين حيث تحتسبهما.'),
            'classification_code' => $label('Tariff classification', 'التصنيف الجمركي', 'Without it no duty is worked out.', 'وبدونه لا يُحتسب رسم.'),
            'origin_country' => $label('Country of origin', 'بلد المنشأ'),
            'salary_bands' => $label('People and salaries', 'الموظفون والرواتب', 'Gross pay for a year, before any contribution.', 'الأجر الإجمالي لسنة، قبل أي اشتراك.'),
            'from_form' => $label('Legal form today', 'الشكل القانوني اليوم'),
            'to_form' => $label('Legal form considered', 'الشكل القانوني قيد الدراسة'),
            'joins_a_tax_group' => $label('It would join a tax group', 'ينضمّ إلى مجموعة ضريبية'),
            'adds_a_holding_company' => $label('A holding company would own it', 'تملكه شركة قابضة'),
            'expected_on' => $label('When it would happen', 'متى يحدث', 'Places the costs on the cash flow. Without it they have no date.', 'يضع التكاليف على التدفق النقدي. وبدونه لا تاريخ لها.'),
        ];
    }

    /**
     * Read one value of a declared kind.
     *
     * @param  list<int>  $jurisdictionIds  the jurisdictions the scenario names, for a per-place amount
     * @return array{0: mixed, 1: array{code: string, en: string, ar: string}|null}
     */
    public static function read(string $kind, string $name, mixed $raw, array $jurisdictionIds = []): array
    {
        return match ($kind) {
            self::CURRENCY => is_string($raw) && preg_match('/^[A-Za-z]{3}$/', $raw) === 1
                ? [mb_strtoupper($raw), null]
                : [null, self::problem(
                    'a_currency_is_not_a_code',
                    'The stored currency of this scenario is not a three-letter code.',
                    'عملة هذا السيناريو المحفوظة ليست رمزاً من ثلاثة أحرف.',
                )],
            self::DECIMAL => self::decimal($name, $raw),
            self::PERCENT => self::percent($name, $raw),
            self::INTEGER => self::integer($name, $raw),
            self::BOOLEAN => is_bool($raw)
                ? [$raw, null]
                : [null, self::wrong('an_input_is_not_a_yes_or_no', $name, 'is not a yes or a no', 'ليست نعم أو لا')],
            self::COUNTRY => is_string($raw) && preg_match('/^[A-Za-z]{2}$/', $raw) === 1
                ? [mb_strtoupper($raw), null]
                : [null, self::wrong('an_input_is_not_a_country', $name, 'is not a two-letter country code', 'ليست رمز دولة من حرفين')],
            self::DATE => self::date($name, $raw),
            self::CODE => self::code($name, $raw),
            self::CODES => self::codes($name, $raw),
            self::PRODUCT_KIND => in_array($raw, ['goods', 'service'], true)
                ? [$raw, null]
                : [null, self::wrong('an_input_is_not_a_product_kind', $name, 'is neither goods nor a service', 'ليست سلعة ولا خدمة')],
            self::ENTITY => (is_int($raw) || (is_string($raw) && ctype_digit($raw))) && (int) $raw > 0
                ? [(int) $raw, null]
                : [null, self::wrong('an_input_is_not_an_entity', $name, 'does not name a legal entity', 'لا تسمّي كياناً قانونياً')],
            self::AMOUNTS => self::amounts($name, $raw, $jurisdictionIds),
            self::BANDS => self::bands($name, $raw),
            default => [null, self::wrong('an_input_kind_is_not_known', $name, 'is of a kind this platform does not read', 'من نوع لا تقرؤه المنصّة')],
        };
    }

    /** @return array{0: string|null, 1: array{code: string, en: string, ar: string}|null} */
    private static function decimal(string $name, mixed $raw): array
    {
        // An exact decimal string from here on: a figure that will multiply money does not pass
        // through a float on its way out of a jsonb column. Bounded in length as well as in shape,
        // because `1E999999999` is a number to a parser and a machine's whole memory to an adder.
        $text = is_scalar($raw) && ! is_bool($raw) ? trim((string) $raw) : '';

        if (preg_match('/^-?\d{1,18}(\.\d{1,8})?$/', $text) !== 1) {
            return [null, self::wrong('an_input_is_not_a_number', $name, 'is not a number this platform can work with', 'ليست رقماً يمكن العمل به')];
        }

        $decimal = BigDecimal::of($text);

        if ($decimal->isNegative()) {
            // Taking the absolute value would answer a different question.
            return [null, self::problem(
                'an_input_is_negative',
                'The stored "'.$name.'" of this scenario is negative, and there is no reading of '
                    .'this scenario under which it can be.',
                'القيمة المحفوظة «'.$name.'» في هذا السيناريو سالبة، ولا قراءة لهذا السيناريو '
                    .'تحتملها.',
            )];
        }

        return [(string) $decimal, null];
    }

    /** @return array{0: string|null, 1: array{code: string, en: string, ar: string}|null} */
    private static function percent(string $name, mixed $raw): array
    {
        [$value, $problem] = self::decimal($name, $raw);

        if ($value === null) {
            return [null, $problem];
        }

        $decimal = BigDecimal::of($value);

        return $decimal->isZero() || $decimal->isGreaterThan(100)
            ? [null, self::wrong('an_input_is_not_a_share', $name, 'is not a share between nought and a hundred', 'ليست حصةً بين صفر ومئة')]
            : [$value, null];
    }

    /** @return array{0: int|null, 1: array{code: string, en: string, ar: string}|null} */
    private static function integer(string $name, mixed $raw): array
    {
        return is_int($raw) && $raw >= 0 || is_string($raw) && preg_match('/^\d{1,9}$/', $raw) === 1
            ? [(int) $raw, null]
            : [null, self::wrong('an_input_is_not_a_count', $name, 'is not a whole number', 'ليست عدداً صحيحاً')];
    }

    /** @return array{0: string|null, 1: array{code: string, en: string, ar: string}|null} */
    private static function date(string $name, mixed $raw): array
    {
        if (is_string($raw) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return [CarbonImmutable::parse($raw)->toDateString(), null];
        }

        return [null, self::wrong('an_input_is_not_a_date', $name, 'is not a date in the calendar', 'ليست تاريخاً في التقويم')];
    }

    /** @return array{0: string|null, 1: array{code: string, en: string, ar: string}|null} */
    private static function code(string $name, mixed $raw): array
    {
        $value = is_scalar($raw) && ! is_bool($raw) ? trim((string) $raw) : '';

        return preg_match(self::CODE_SHAPE, $value) === 1
            ? [$value, null]
            : [null, self::wrong('an_input_is_not_a_code', $name, 'is not a code this platform can match against a rule', 'ليست رمزاً يمكن مطابقته بقاعدة')];
    }

    /** @return array{0: list<string>|null, 1: array{code: string, en: string, ar: string}|null} */
    private static function codes(string $name, mixed $raw): array
    {
        if (! is_array($raw) || $raw === [] || count($raw) > self::MAX_CODES) {
            return [null, self::wrong('an_input_is_not_a_list_of_codes', $name, 'is not a list of codes', 'ليست قائمة رموز')];
        }

        $codes = [];

        foreach (array_values($raw) as $entry) {
            [$code, $problem] = self::code($name, $entry);

            if ($code === null) {
                return [null, $problem];
            }

            $codes[$code] = true;
        }

        return [array_map(strval(...), array_keys($codes)), null];
    }

    /**
     * @param  list<int>  $jurisdictionIds
     * @return array{0: array<string, string>|null, 1: array{code: string, en: string, ar: string}|null}
     */
    private static function amounts(string $name, mixed $raw, array $jurisdictionIds): array
    {
        if (! is_array($raw) || $raw === []) {
            return [null, self::wrong('an_input_is_not_an_amount_per_place', $name, 'does not state an amount for a destination', 'لا تذكر مبلغاً لوجهة')];
        }

        $amounts = [];

        foreach ($raw as $jurisdictionId => $amount) {
            if (! in_array((int) $jurisdictionId, $jurisdictionIds, true)) {
                // An amount for a place the scenario does not ask about would sit in the row and
                // reach no answer, and nothing on the screen would say so.
                return [null, self::wrong('an_amount_names_a_place_that_is_not_asked_about', $name, 'gives an amount for a place this scenario does not name', 'تعطي مبلغاً لمكان لا يسمّيه هذا السيناريو')];
            }

            if ($amount === null || $amount === '') {
                continue;
            }

            [$value, $problem] = self::decimal($name, $amount);

            if ($value === null) {
                return [null, $problem];
            }

            $amounts[(string) (int) $jurisdictionId] = $value;
        }

        return $amounts === []
            ? [null, self::wrong('an_input_is_not_an_amount_per_place', $name, 'does not state an amount for a destination', 'لا تذكر مبلغاً لوجهة')]
            : [$amounts, null];
    }

    /** @return array{0: list<array{headcount: int, annual_salary: string}>|null, 1: array{code: string, en: string, ar: string}|null} */
    private static function bands(string $name, mixed $raw): array
    {
        if (! is_array($raw) || $raw === [] || count($raw) > self::MAX_BANDS) {
            return [null, self::wrong('an_input_is_not_a_list_of_salaries', $name, 'is not a list of people and salaries', 'ليست قائمة موظفين ورواتب')];
        }

        $bands = [];

        foreach (array_values($raw) as $band) {
            [$people, $problem] = self::integer($name, is_array($band) ? ($band['headcount'] ?? null) : null);

            if ($people === null || $people === 0) {
                return [null, $problem ?? self::wrong('a_salary_is_for_nobody', $name, 'has a salary that is paid to nobody', 'فيها راتب لا يتقاضاه أحد')];
            }

            [$salary, $problem] = self::decimal($name, $band['annual_salary'] ?? null);

            if ($salary === null) {
                return [null, $problem];
            }

            $bands[] = ['headcount' => $people, 'annual_salary' => $salary];
        }

        return [$bands, null];
    }

    /** @return array{code: string, en: string, ar: string} */
    private static function wrong(string $code, string $name, string $en, string $ar): array
    {
        $label = self::labels()[$name] ?? ['en' => $name, 'ar' => $name];

        return self::problem(
            $code,
            'The stored "'.$label['en'].'" of this scenario '.$en.'.',
            'القيمة المحفوظة «'.$label['ar'].'» في هذا السيناريو '.$ar.'.',
        );
    }

    /** @return array{code: string, en: string, ar: string} */
    private static function problem(string $code, string $en, string $ar): array
    {
        return ['code' => $code, 'en' => $en, 'ar' => $ar];
    }
}
