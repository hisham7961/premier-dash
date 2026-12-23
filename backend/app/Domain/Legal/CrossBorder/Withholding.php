<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Rules\RecordAttribute;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\TaxTreaty;
use App\Models\TaxTreatyRate;
use App\Models\TaxTreatyVersion;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;

/**
 * What the paying country withholds from a payment, and what a treaty takes off it.
 *
 * The rate of the paying country comes from its approved rules. A treaty can only lower it, only
 * from a version somebody approved, and only once every condition the article sets is met by a
 * record somebody verified. Where one is not, the domestic figure is given and the answer is for a
 * person: a relief nobody proved is a tax the payer still owes.
 *
 * Of a payment this business receives, {@see ReliefAtHome} adds what its own country gives back.
 */
final readonly class Withholding
{
    public function __construct(private AskedRules $rules, private ReliefAtHome $atHome = new ReliefAtHome) {}

    /** @return array<string, mixed> */
    public function put(Payment $payment, LegalEntity $entity): array
    {
        $payer = $payment->values[RecordAttribute::PAYER_COUNTRY];
        $recipient = $payment->values[RecordAttribute::RECIPIENT_COUNTRY];
        $where = self::country($payer)?->id;
        $home = $payment->isOurs && $payer !== $recipient ? self::country($recipient) : null;

        $asked = $where === null
            ? ['asked' => [], 'ambiguous' => [], 'silent' => []]
            : $this->rules->put(
                RuleOutcome::RATE,
                static fn (LegalRuleVersion $version): bool => TaxType::of((array) $version->outcome, (string) $version->rule?->key) === TaxType::WITHHOLDING
                    && ($version->outcome['unit'] ?? null) === 'percent',
                [$where],
                $payment->values,
                $entity,
                $payment->on,
            );

        $treaties = $payer === null || $recipient === null || $payer === $recipient
            ? collect()
            : self::treatiesBetween($payer, $recipient)
                ->flatMap(static fn (TaxTreaty $treaty): Collection => $treaty->versions()->governingOn($payment->on)->orderBy('id')->get());

        return [
            'question' => CrossBorderVocabulary::WITHHOLDING,
            'kind' => $payment->kind,
            'gross' => $payment->gross,
            'currency' => $payment->currency,
            // Who holds how much, and whose income it is, are named by the row they are in.
            'values' => array_diff_key($payment->values, array_flip([
                RecordAttribute::RECIPIENT_SHAREHOLDING, RecordAttribute::RECIPIENT_IS_BENEFICIAL_OWNER,
            ])),
            'sources' => $payment->sources,
            'unverified' => $payment->unverified,
            'jurisdiction_id' => $where,
            'treaty_version_ids' => $treaties->pluck('id')->map(intval(...))->values()->all(),
            ...$asked,
            // Asked only of a payment this business receives, so a case about any other stands as it was kept.
            ...($payment->costs === null ? [] : ['costs' => $payment->costs]),
            ...($home === null ? [] : ['at_home' => $this->atHome->put($entity, $home, $payment->on->toDateString())]),
        ];
    }

    /**
     * @param  array<string, mixed>  $case
     * @param  Collection<int, LegalRuleVersion>  $versions  keyed by id
     * @param  Collection<int, TaxTreatyVersion>  $treaties  keyed by id, with their rates
     * @param  array<string, mixed>  $protected  read again from the rows the case names
     */
    public static function decide(array $case, Collection $versions, Collection $treaties, array $protected): Decision
    {
        $where = $case['jurisdiction_id'];

        if ($where === null) {
            return Decision::open([['key' => 'the_paying_country_is_not_known']], reviewer: Permissions::TAX_PREPARE_CALCULATIONS);
        }

        if ($case['ambiguous'] !== []) {
            return Decision::forReview([[
                'key' => 'two_versions_of_a_rule_both_claim_the_date',
                'names' => array_column($case['ambiguous'], 'rule_key'),
            ]], null, $where, [], Permissions::LEGAL_APPROVE_RULES);
        }

        if ($case['asked'] === []) {
            return Decision::open([['key' => 'no_approved_rate_in_the_paying_country']], [], $where, Permissions::LEGAL_APPROVE_RULES);
        }

        [$domestic, $stopped] = self::domesticRate($case, $versions);

        if ($stopped instanceof Decision || $domestic === null) {
            return $stopped ?? Decision::open([['key' => 'no_approved_rule_covers_it']], [], $where, Permissions::LEGAL_APPROVE_RULES);
        }

        $gross = Money::of($case['gross'], $case['currency']);
        $before = self::figures($gross, $domestic['rate'], $domestic['rate']) + [
            'rule_version_id' => $domestic['rule_version_id'],
            'domestic_rate' => $domestic['rate'],
        ];

        if (BigDecimal::of($domestic['rate'])->isZero()) {
            return Decision::settled('nothing_is_withheld', $where, $before);
        }

        if (! isset($case['values'][RecordAttribute::RECIPIENT_COUNTRY])) {
            return Decision::forReview([self::unproved($case, RecordAttribute::RECIPIENT_COUNTRY)], null, $where, $before, Permissions::TAX_REVIEW_CALCULATIONS);
        }

        if (count($case['treaty_version_ids']) > 1) {
            return Decision::forReview([['key' => 'more_than_one_treaty_version_governs_the_date']], null, $where, $before, Permissions::LEGAL_APPROVE_RULES);
        }

        $version = $treaties->get($case['treaty_version_ids'][0] ?? 0);

        if (! $version instanceof TaxTreatyVersion) {
            return Decision::settled('domestic_rate_applies', $where, [...$before, 'treaty' => 'none_on_record', ...self::relieved($case, $before, $versions, null)]);
        }

        [$article, $unproved] = self::articleFor($case, $version, $protected);

        if ($unproved !== []) {
            return Decision::forReview(
                array_map(static fn (string $field): array => self::unproved($case, $field), $unproved),
                null, $where, [...$before, 'treaty_version_id' => (int) $version->id], Permissions::TAX_REVIEW_CALCULATIONS,
            );
        }

        if (! $article instanceof TaxTreatyRate || ! BigDecimal::of($article->rate_percent)->isLessThan($domestic['rate'])) {
            return Decision::settled('domestic_rate_applies', $where, [
                ...$before,
                'treaty' => $article instanceof TaxTreatyRate ? 'no_lower_rate' : 'no_rate_for_this_payment',
                'treaty_version_id' => (int) $version->id,
                // The treaty stands although it lowers no rate, and so does what it says about paying twice.
                'residence_relief' => self::namedBy($version),
                ...self::relieved($case, $before, $versions, $version),
            ]);
        }

        $figures = self::figures($gross, $domestic['rate'], (string) $article->rate_percent);

        return Decision::settled('treaty_rate_applies', $where, [
            ...$before,
            ...$figures,
            'treaty_rate' => (string) $article->rate_percent,
            'treaty_version_id' => (int) $version->id,
            'treaty_rate_id' => (int) $article->id,
            'article' => $article->article,
            // How the recipient's own country relieves what is still withheld. The amount of it only
            // where the recipient is this business: another's tax comes out of another's profit.
            'residence_relief' => self::namedBy($version),
            ...self::relieved($case, $figures, $versions, $version),
        ]);
    }

    /**
     * What the country of the business gives back of the tax held back on what it receives.
     *
     * @param  array<string, mixed>  $case
     * @param  array<string, mixed>  $figures
     * @param  Collection<int, LegalRuleVersion>  $versions
     * @return array{residence_relief?: array<string, mixed>}
     */
    private static function relieved(array $case, array $figures, Collection $versions, ?TaxTreatyVersion $treaty): array
    {
        return ! isset($case['at_home']) ? [] : ['residence_relief' => [
            ...(($treaty === null ? null : self::namedBy($treaty)) ?? ['method' => null, 'article' => null]),
            'at_home' => ReliefAtHome::decide(
                $case, Money::of($case['gross'], $case['currency']), Money::of($figures['withheld'], $case['currency']), $versions, $treaty?->relief_method,
            ),
        ]];
    }

    /** @return array{method: string, article: string|null}|null */
    private static function namedBy(TaxTreatyVersion $treaty): ?array
    {
        return $treaty->relief_method === null ? null : ['method' => $treaty->relief_method, 'article' => $treaty->relief_article];
    }

    /**
     * The treaties two countries are both party to.
     *
     * @return Collection<int, TaxTreaty>
     */
    public static function treatiesBetween(string $one, string $other): Collection
    {
        $binds = static fn (string $code) => static fn ($q) => $q->where('country_code', $code)->where('level', 'country');

        return TaxTreaty::query()
            ->whereHas('countries', $binds($one))
            ->whereHas('countries', $binds($other))
            ->orderBy('id')
            ->get();
    }

    /**
     * The one rate the paying country's own rules give, or why there is none.
     *
     * @param  array<string, mixed>  $case
     * @param  Collection<int, LegalRuleVersion>  $versions
     * @return array{0: array{rate: string, rule_version_id: int}|null, 1: Decision|null}
     */
    private static function domesticRate(array $case, Collection $versions): array
    {
        $where = $case['jurisdiction_id'];
        $rates = [];
        $needs = [];
        $unanswered = false;

        foreach ($case['asked'] as $asked) {
            if ($asked['answer'] === RuleEvaluator::UNKNOWN) {
                $unanswered = true;
                $needs = [...$needs, ...$asked['needs']];
            }

            if ($asked['answer'] === RuleEvaluator::YES) {
                $rate = (string) BigDecimal::of((string) ($versions->get($asked['rule_version_id'])?->outcome['rate'] ?? '0'))->strippedOfTrailingZeros();
                $rates[$rate] ??= ['rate' => $rate, 'rule_version_id' => (int) $asked['rule_version_id']];
            }
        }

        if ($unanswered) {
            $unverified = array_values(array_intersect($case['unverified'], $needs));

            return [null, match (true) {
                $needs === [] => Decision::open([['key' => 'a_rule_could_not_be_run']], [], $where, Permissions::TAX_PREPARE_CALCULATIONS),
                $unverified !== [] => Decision::forReview(
                    array_map(static fn (string $field): array => self::unproved($case, $field), $unverified), null, $where, [], Permissions::TAX_REVIEW_CALCULATIONS,
                ),
                default => Decision::open([['key' => 'something_is_not_recorded', 'names' => array_values(array_unique($needs))]], [], $where, Permissions::TAX_PREPARE_CALCULATIONS),
            }];
        }

        if (count($rates) > 1) {
            return [null, Decision::forReview([[
                'key' => 'the_rules_state_different_rates', 'names' => array_map(strval(...), array_keys($rates)),
            ]], null, $where, [], Permissions::LEGAL_APPROVE_RULES)];
        }

        return [array_values($rates)[0] ?? null, null];
    }

    /**
     * The lowest rate whose every condition is proved, or the conditions that are not.
     *
     * A lower rate that might apply is not passed over for a higher one that does: which of the two
     * the recipient is entitled to is exactly what somebody has to find out.
     *
     * @param  array<string, mixed>  $case
     * @param  array<string, mixed>  $protected
     * @return array{0: TaxTreatyRate|null, 1: list<string>}
     */
    private static function articleFor(array $case, TaxTreatyVersion $version, array $protected): array
    {
        $holding = $protected[RecordAttribute::RECIPIENT_SHAREHOLDING]['value'] ?? '';
        $isOwner = $protected[RecordAttribute::RECIPIENT_IS_BENEFICIAL_OWNER] ?? null;

        // Recorded is not enough. A figure nobody checked is treated as one nobody has.
        $known = static fn (string $field): bool => isset($case['sources'][$field]) && ! in_array($field, $case['unverified'], true);

        $rates = $version->rates->where('payment_kind', $case['kind'])->sortBy([
            static fn (TaxTreatyRate $a, TaxTreatyRate $b): int => BigDecimal::of($a->rate_percent)->compareTo($b->rate_percent),
            static fn (TaxTreatyRate $a, TaxTreatyRate $b): int => $a->id <=> $b->id,
        ]);

        foreach ($rates as $rate) {
            $unproved = [];

            if ($rate->requires_beneficial_owner && ! $known(RecordAttribute::RECIPIENT_IS_BENEFICIAL_OWNER)) {
                $unproved[] = RecordAttribute::RECIPIENT_IS_BENEFICIAL_OWNER;
            }

            if ($rate->minimum_shareholding_percent !== null && ! $known(RecordAttribute::RECIPIENT_SHAREHOLDING)) {
                $unproved[] = RecordAttribute::RECIPIENT_SHAREHOLDING;
            }

            if ($unproved !== []) {
                return [null, $unproved];
            }

            $refused = ($rate->requires_beneficial_owner && $isOwner !== true)
                || ($rate->minimum_shareholding_percent !== null
                    && BigDecimal::of($holding === '' ? '0' : $holding)->isLessThan($rate->minimum_shareholding_percent));

            if (! $refused) {
                return [$rate, []];
            }
        }

        return [null, []];
    }

    /**
     * @param  array<string, mixed>  $case
     * @return array{key: string, names: list<string>}
     */
    private static function unproved(array $case, string $field): array
    {
        return [
            'key' => in_array($field, $case['unverified'], true) ? 'a_record_is_not_verified' : 'something_is_not_recorded',
            'names' => [$field],
        ];
    }

    /**
     * Gross, what the paying country's own rate would take, what a treaty takes off, and the rest.
     *
     * Each tax is multiplied out in full and rounded once, and the relief is the difference of the
     * two, so the figures always add up to the gross to the last decimal of the currency.
     *
     * @return array{gross: string, withholding: string, relief: string, withheld: string, net: string, applied_rate: string}
     */
    private static function figures(Money $gross, string $domestic, string $applied): array
    {
        $tax = static fn (string $rate): Money => Money::of(
            $gross->amount->multipliedBy($rate)->dividedBy(100, CurrencyPrecision::for($gross->currency), RoundingMode::HalfUp),
            $gross->currency,
        )->rounded();
        $withheld = $tax($applied);

        return [
            'gross' => $gross->rounded()->toDecimalString(),
            'withholding' => $tax($domestic)->toDecimalString(),
            'relief' => $tax($domestic)->minus($withheld)->toDecimalString(),
            'withheld' => $withheld->toDecimalString(),
            'net' => $gross->rounded()->minus($withheld)->toDecimalString(),
            'applied_rate' => $applied,
        ];
    }

    private static function country(?string $code): ?Jurisdiction
    {
        return $code === null ? null : Jurisdiction::query()->where('country_code', $code)->where('level', 'country')->first();
    }
}
