<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Exchange\PublishedRates;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\ExchangeRates;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use JsonSerializable;

/**
 * The currency a tax is worked out in, and the day whose exchange rate brings an amount into it.
 *
 * A country taxes in its own money, which need not be the money the books are kept in and is not the
 * reader's. The approved rate says which it is. Where it does not, the tax is worked out in the
 * currency of the books and the working says that no rule stated one, because the books' currency is
 * a choice of the business and not evidence of what an authority asks to be paid in.
 */
final readonly class TaxCurrency implements JsonSerializable
{
    /**
     * @param  list<string>  $statedBy  the rules that name the currency or the day, by key
     * @param  Jurisdiction|null  $publishedIn  whose authority's rates it is, where a rule asks for those
     */
    private function __construct(
        public string $code,
        public string $conversion,
        public string $periodEnd,
        public bool $isStated,
        public bool $conversionIsStated,
        public array $statedBy,
        public ?Jurisdiction $publishedIn = null,
    ) {}

    public static function ofTheBooks(string $code, string $periodEnd): self
    {
        return new self(strtoupper($code), RateTerms::ON_THE_DAY, $periodEnd, false, false, []);
    }

    /**
     * What the rates that governed a period say, or that they do not agree.
     *
     * One rule that names the currency speaks for the ones beside it that say nothing. Two that name
     * different ones are not settled by taking the first.
     *
     * @param  list<array{0: LegalRule, 1: LegalRuleVersion}>  $governing  over the whole period
     */
    public static function statedBy(array $governing, string $books, string $periodEnd): self|Metric
    {
        $currencies = [];
        $conversions = [];
        $askingForPublished = [];

        foreach ($governing as [$rule, $version]) {
            $outcome = (array) $version->outcome;

            if ($rule->kind !== RuleOutcome::RATE) {
                continue;
            }

            if (isset($outcome['tax_currency'])) {
                $currencies[(string) $outcome['tax_currency']][] = (string) $rule->key;
            }

            if (isset($outcome['conversion_basis'])) {
                $conversions[(string) $outcome['conversion_basis']][] = (string) $rule->key;

                if (in_array($outcome['conversion_basis'], RateTerms::BY_THE_AUTHORITY, true)) {
                    $askingForPublished[(int) $rule->country_pack_id] = true;
                }
            }
        }

        if (count($currencies) > 1) {
            $named = implode(', ', array_keys($currencies));
            $namedAr = implode('، ', array_keys($currencies));

            return Metric::unavailable(
                Unavailable::RULES_DO_NOT_SETTLE_IT,
                'The approved rules of this period name more than one currency for this tax: '.$named.'. Which of them it is worked out in is for the rules to settle.',
                [],
                'تسمّي القواعد المعتمدة لهذه الفترة أكثر من عملة لهذه الضريبة: '.$namedAr.'. وأيّها تُحتسب بها أمر تحسمه القواعد.',
            );
        }

        if (count($conversions) > 1) {
            return Metric::unavailable(
                Unavailable::RULES_DO_NOT_SETTLE_IT,
                'The approved rules of this period do not agree on which day\'s exchange rate this tax is worked out at.',
                [],
                'لا تتفق القواعد المعتمدة لهذه الفترة على اليوم الذي تُحتسب هذه الضريبة بسعر صرفه.',
            );
        }

        $publishedIn = self::closestOf(array_keys($askingForPublished));

        return $publishedIn instanceof Metric ? $publishedIn : new self(
            strtoupper((string) (array_key_first($currencies) ?? $books)),
            (string) (array_key_first($conversions) ?? RateTerms::ON_THE_DAY),
            $periodEnd,
            $currencies !== [],
            $conversions !== [],
            array_values(array_unique(array_merge(...array_values($currencies), ...array_values($conversions)))),
            $publishedIn,
        );
    }

    /** The day whose exchange rate an amount dated this day is brought in at. */
    public function dayFor(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse(in_array($this->conversion, RateTerms::ON_THE_LAST_DAY, true) ? $this->periodEnd : $date);
    }

    /** The exchange rates it is worked out at: those of the books, unless the rule asks for the authority's own. */
    public function rates(?ExchangeRates $ofTheBooks = null): ExchangeRates
    {
        return $this->isPublished() ? PublishedRates::of($this->publishedIn) : $ofTheBooks ?? CurrencyConverter::make();
    }

    public function isPublished(): bool
    {
        return in_array($this->conversion, RateTerms::BY_THE_AUTHORITY, true);
    }

    /**
     * Why these amounts cannot be brought into it whatever rates the books hold, or null.
     *
     * An authority that says "at the rates we publish" does not mean the rates in the books, and
     * using those would give a figure that looks exact and is on another footing. So a currency none
     * of the authority's rates are recorded for has none.
     *
     * @param  iterable<string>  $currencies  of the amounts
     */
    public function refusal(iterable $currencies): ?Metric
    {
        if (! $this->isPublished()) {
            return null;
        }

        $foreign = [];
        $published = PublishedRates::of($this->publishedIn);

        foreach ($currencies as $currency) {
            if ($currency !== '' && strtoupper($currency) !== $this->code && ! $published->knows($currency, $this->code)) {
                $foreign[strtoupper($currency)] = true;
            }
        }

        if ($foreign === []) {
            return null;
        }

        ksort($foreign);

        return Metric::unavailable(
            Unavailable::MISSING_EXCHANGE_RATE,
            'The approved rule takes the exchange rates the authority publishes, and none of them are on record here for '.implode(', ', array_keys($foreign)).'.',
            [],
            'تعتمد القاعدة المعتمدة أسعار الصرف التي تنشرها الجهة الضريبية، ولا يوجد شيء منها مسجَّلاً هنا لعملة '.implode('، ', array_keys($foreign)).'.',
        );
    }

    /**
     * The place of the rules that ask for an authority's own rates.
     *
     * One of a state and one of its country are the state's: it takes its country's rates where it
     * has none of its own. Two places beside each other publish two lists, and nobody said which.
     *
     * @param  list<int>  $packs
     */
    private static function closestOf(array $packs): Jurisdiction|Metric|null
    {
        if ($packs === []) {
            return null;
        }

        $places = CountryPack::query()->whereKey($packs)->with('jurisdiction')->get()->pluck('jurisdiction')->filter()->unique('id')->values();
        $closest = $places->sortByDesc(static fn (Jurisdiction $one): int => count($one->lineage()))->first();
        $above = $closest === null ? [] : array_map(static fn (Jurisdiction $one): int => (int) $one->id, $closest->lineage());

        return $places->every(static fn (Jurisdiction $one): bool => in_array((int) $one->id, $above, true)) ? $closest : Metric::unavailable(
            Unavailable::RULES_DO_NOT_SETTLE_IT,
            'The approved rules of this period ask for the exchange rates published in more than one place.', [],
            'تطلب القواعد المعتمدة لهذه الفترة أسعار الصرف المنشورة في أكثر من مكان.',
        );
    }

    /** @return array{code: string, is_stated: bool, conversion: string, conversion_is_stated: bool, stated_by: list<string>} */
    public function jsonSerialize(): array
    {
        return [
            'code' => $this->code,
            'is_stated' => $this->isStated,
            'conversion' => $this->conversion,
            'conversion_is_stated' => $this->conversionIsStated,
            'stated_by' => $this->statedBy,
        ];
    }
}
