<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Rules\RatesForEntity;
use App\Domain\Legal\Rules\RecordAttribute;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleName;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Rules\RuleVerdict;
use App\Domain\Legal\Simulation\SuppositionName;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;

/**
 * What the paying country's approved rules take from a payment to a supplier of one country.
 *
 * A rule may say for itself whom it covers: by the entity that pays, by the country of whoever is
 * paid, by what they are paid for. Each is asked, and one that cannot be answered leaves the rate
 * open unless it states the same one. A rule that says nothing about the supplier's country is read
 * as being about suppliers abroad, which is what withholding ordinarily reaches.
 *
 * @phpstan-import-type Stretch from RatesInForce
 *
 * @phpstan-type Asked array{settled: array<string, mixed>|null, covered: bool, why: array{0: string, 1: string}, meta: array<string, mixed>}
 */
final class WithholdingRates
{
    /** A rule that covers some payments and not others. */
    public const BY_PAYMENT = 'by_payment';

    /** @var array<string, Asked> what was answered, so that a thousand documents ask once */
    private array $asked = [];

    /** @param  list<int>  $places  the entity's own, and what it is part of */
    private function __construct(
        private readonly LegalEntity $entity,
        private readonly string $home,
        public readonly RatesInForce $rates,
        private readonly RatesForEntity $rules,
        private readonly array $places,
    ) {}

    public static function over(RulesInForce $rules, LegalEntity $entity, string $from, string $to): self
    {
        return new self(
            $entity,
            strtoupper(trim((string) $entity->country_code)),
            RatesInForce::over($rules, $entity, TaxType::WITHHOLDING, $from, $to),
            new RatesForEntity($rules),
            LawOfAPlace::reaching((int) $entity->jurisdiction_id),
        );
    }

    /** Whether any rule of the period decides by the supplier's country, and so may reach one at home. */
    public function readTheCountry(): bool
    {
        return array_filter($this->rates->governing(), static fn (array $pair): bool => self::reads($pair[1], RecordAttribute::RECIPIENT_COUNTRY)) !== [];
    }

    /** Whether any rule of the period decides by the payment, and not by this entity alone. */
    public function turnOnThePayment(): bool
    {
        return array_filter($this->rates->governing(), static fn (array $pair): bool => self::isAboutAPayment($pair[1])) !== [];
    }

    /**
     * Whether each rate covers this entity, by rule version. One that asks about the payment has a
     * different answer for each, which is on the line of the document.
     *
     * @return array<int, string>
     */
    public function applyTo(): array
    {
        $said = [];

        foreach ($this->rates->governing() as [$rule, $version]) {
            if ($rule->kind === RuleOutcome::RATE) {
                $said[(int) $version->id] = self::isAboutAPayment($version)
                    ? self::BY_PAYMENT
                    : RatesForEntity::askedOf($version, $this->entity, $this->lastDayOf((int) $version->id))->answer;
            }
        }

        return $said;
    }

    /**
     * The part of the period a day is in.
     *
     * @return Stretch
     */
    public function stretchOf(string $date): array
    {
        foreach ($this->rates->stretches as $stretch) {
            if ($date <= $stretch['to']) {
                return $stretch;
            }
        }

        return $this->rates->stretches[array_key_last($this->rates->stretches)];
    }

    /**
     * What is withheld from one kind of payment to a supplier of one country in one stretch.
     *
     * `settled` is the rate, or the relief that stands in its place. Where there is none, `covered`
     * says whether that is an answer (no approved rule reaches the payment) or an open question, and
     * `why` says it in words.
     *
     * @param  Stretch  $stretch
     * @param  string|null  $country  null asks about suppliers abroad in general
     * @param  array<string, mixed>  $more  what else is known of whoever is paid, keyed by {@see RecordAttribute}
     * @return Asked
     */
    public function on(array $stretch, ?string $country, ?string $kind, array $more = []): array
    {
        $about = $more === [] ? '' : json_encode($more, JSON_THROW_ON_ERROR);

        return $this->asked[implode('|', [$stretch['from'], $country, $kind, $about])] ??= $this->ask($stretch, $country, $kind, $more);
    }

    /**
     * @param  Stretch  $stretch
     * @param  array<string, mixed>  $more
     * @return Asked
     */
    private function ask(array $stretch, ?string $country, ?string $kind, array $more): array
    {
        $record = $more + [
            RecordAttribute::PAYER_COUNTRY => $this->home === '' ? null : $this->home,
            RecordAttribute::RECIPIENT_COUNTRY => $country,
            RecordAttribute::PAYMENT_KIND => $kind,
        ];
        $isAtHome = $country !== null && $country === $this->home;
        $said = [];
        $turnsOnThePayment = false;

        foreach ($stretch['governing'] as [$rule, $version]) {
            $id = (int) $version->id;

            if ($rule->kind !== RuleOutcome::RATE || ($isAtHome && ! self::reads($version, RecordAttribute::RECIPIENT_COUNTRY))) {
                continue;
            }

            $said[$id] = RatesForEntity::askedOf($version, $this->entity, $this->lastDayOf($id), $record);
            $turnsOnThePayment = $turnsOnThePayment || self::isAboutAPayment($version);
        }

        if ($isAtHome && $said === []) {
            return self::notCovered([
                'The supplier is in this entity\'s own country, and no approved rule here withholds from one at home.',
                'المورّد في دولة الكيان نفسها، ولا توجد هنا قاعدة معتمدة تستقطع من مورّد داخلها.',
            ]);
        }

        $relief = $this->rules->reliefOn($this->entity, $this->places, $stretch['to'], TaxType::WITHHOLDING, $record);

        if ($relief instanceof Metric) {
            return self::open([(string) $relief->detail, (string) ($relief->detailAr ?? $relief->detail)], $relief->meta);
        }

        if ($relief !== null) {
            return self::settled(RatesForEntity::under($relief, RateTerms::of([], TaxType::WITHHOLDING)));
        }

        return self::rateOver($stretch, $said, $turnsOnThePayment);
    }

    /**
     * The one rate that governed a stretch for this payment, or why there is no one rate.
     *
     * Two rates that both cover it are left unsettled. Picking one would be guessing a tax
     * liability, which is the most dangerous number this product could print.
     *
     * @param  Stretch  $stretch
     * @param  array<int, RuleVerdict>  $said
     * @return Asked
     */
    private static function rateOver(array $stretch, array $said, bool $turnsOnThePayment): array
    {
        $covering = [];
        $notCovering = [];

        /** @var array<string, list<array<string, mixed>>> $open what the rules that could not answer would charge */
        $open = RatesInForce::contestedRates(TaxType::WITHHOLDING, $stretch['ambiguous']);
        $missing = [];
        $called = [];

        foreach ($stretch['governing'] as [$rule, $version]) {
            if (! isset($said[(int) $version->id])) {
                continue;
            }

            $rate = self::stated($rule, $version);
            $verdict = $said[$rate['rule_version_id']];

            if ($verdict->isYes()) {
                $covering[] = $rate;
            } elseif ($verdict->isUnknown()) {
                $open[$rate['rule_key']] = [$rate];
                $missing[$rate['rule_key']] = $verdict->missing;
                $called[$rate['rule_key']] = SuppositionName::each($verdict->missing, $version->inputs);
            } else {
                $notCovering[] = $rate;
            }
        }

        $first = $covering[0] ?? null;
        $another = static fn (array $rates): bool => $first !== null && array_filter(
            $rates,
            static fn (string $rate): bool => ! RatesInForce::isTheSameRate($rate, $first['rate']),
        ) !== [];
        $disagree = $another(array_column($covering, 'rate'));

        // Beside a rate that covers the payment, a rule that could not answer matters only where it
        // states a different one.
        $open = $first === null
            ? $open
            : array_filter($open, static fn (array $versions): bool => $another(array_column($versions, 'rate')));

        if ($first !== null && ! $disagree && $open === []) {
            return self::settled($first);
        }

        [$covers, $coversAr] = RuleName::withRates(array_chunk($covering, 1));
        [$doesNot, $doesNotAr] = RuleName::withRates(array_chunk($notCovering, 1));
        [$asked, $askedAr] = RuleName::withRates($open);

        if ($first === null && $open === [] && $notCovering !== [] && $turnsOnThePayment) {
            return self::notCovered([
                'The approved rules that state a rate for this tax say they do not cover this payment: '.$doesNot.'.',
                'القواعد المعتمدة التي تنصّ على نسبة لهذه الضريبة تقول إنها لا تشمل هذه الدفعة: '.$doesNotAr.'.',
            ]);
        }

        $why = match (true) {
            $disagree => [
                'Several approved rules state a rate for this tax and nothing in the records decides between them: '.$covers.'.',
                'تنصّ عدة قواعد معتمدة على نسبة لهذه الضريبة، ولا شيء في السجلات يحسم بينها: '.$coversAr.'.',
            ],
            $first !== null => [
                $covers.' covers this company, and whether another approved rate does as well could not be answered from what is recorded: '.$asked.'.',
                'تشمل '.$coversAr.' هذه الشركة، وتعذّرت من السجلات معرفة هل تشملها أيضاً نسبة معتمدة أخرى: '.$askedAr.'.',
            ],
            $open !== [] => [
                'Whether an approved rate covers this company could not be answered from what is recorded: '.$asked.'.',
                'تعذّرت من السجلات معرفة هل تشمل هذه الشركة نسبة معتمدة: '.$askedAr.'.',
            ],
            $notCovering !== [] => [
                'The approved rules that state a rate for this tax say they do not cover this company: '.$doesNot.'.',
                'القواعد المعتمدة التي تنصّ على نسبة لهذه الضريبة تقول إنها لا تشمل هذه الشركة: '.$doesNotAr.'.',
            ],
            default => [
                'No approved rule states a rate for this tax on these dates.',
                'لا توجد قاعدة معتمدة تنصّ على نسبة لهذه الضريبة في هذه التواريخ.',
            ],
        };

        $missing = array_values(array_unique(array_merge(...array_values(array_intersect_key($missing, $open)))));

        if ($missing !== [] && ! $disagree) {
            [$needed, $neededAr] = SuppositionName::listed(array_merge(...array_values(array_intersect_key($called, $open))));

            $why = [$why[0].' Not on record: '.$needed.'.', $why[1].' غير مسجَّل: '.$neededAr.'.'];
        }

        return self::open($why, [
            'rates' => count($covering),
            'rule_version_ids' => array_column($covering, 'rule_version_id'),
            'not_on_record' => $missing,
        ]);
    }

    /** @return array<string, mixed> */
    private static function stated(LegalRule $rule, LegalRuleVersion $version): array
    {
        $outcome = (array) $version->outcome;

        return [
            'rate' => (string) $outcome['rate'],
            'rule_key' => (string) $rule->key,
            'rule_version_id' => (int) $version->id,
            'pack_version' => (string) $version->packVersion?->version_label,
            'title' => (string) $rule->title,
            'title_ar' => (string) ($rule->title_ar ?? $rule->title),
            'terms' => RateTerms::of($outcome, TaxType::WITHHOLDING),
            'relief' => null,
        ];
    }

    /** The last day of the period a version governed. What it asks of the entity is asked of that day. */
    private function lastDayOf(int $versionId): string
    {
        return array_column($this->rates->listed(), 'to', 'rule_version_id')[$versionId];
    }

    private static function isAboutAPayment(LegalRuleVersion $version): bool
    {
        return RecordAttribute::subjectAskedOf((array) $version->inputs) === RecordAttribute::PAYMENT;
    }

    private static function reads(LegalRuleVersion $version, string $attribute): bool
    {
        foreach ((array) $version->inputs as $input) {
            if (is_array($input) && ($input['source'] ?? null) === RuleInputs::FROM_RECORD && ($input['record_key'] ?? null) === $attribute) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $rate
     * @return Asked
     */
    private static function settled(array $rate): array
    {
        return ['settled' => $rate, 'covered' => true, 'why' => ['', ''], 'meta' => []];
    }

    /**
     * @param  array{0: string, 1: string}  $why
     * @return Asked
     */
    private static function notCovered(array $why): array
    {
        return ['settled' => null, 'covered' => false, 'why' => $why, 'meta' => []];
    }

    /**
     * @param  array{0: string, 1: string}  $why
     * @param  array<string, mixed>  $meta
     * @return Asked
     */
    private static function open(array $why, array $meta): array
    {
        return ['settled' => null, 'covered' => true, 'why' => $why, 'meta' => $meta];
    }
}
