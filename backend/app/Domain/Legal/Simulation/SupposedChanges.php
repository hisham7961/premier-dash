<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Expansion\ExpansionDimension;
use App\Models\LegalEntity;
use Closure;

/**
 * What each kind of scenario would bring a company and cost it, as far as anybody has said.
 *
 * Taken from what its author typed and from what the answer already worked out by approved rules or
 * read from research. Nothing is estimated in their place. What is missing is named with the field
 * of the form that states it, so that a profit which cannot be given says what would give it.
 *
 * More sales and a move of sales are not here: those start from the books and the what-if engine
 * has worked them out already.
 */
final class SupposedChanges
{
    /** What is said of an input nobody typed. */
    private const NOT_STATED = [
        'supposed_turnover' => ['What it would sell in a year is not stated.', 'ما سيبيعه في سنة غير مذكور.'],
        'running_costs' => ['What running it costs in a year is not stated.', 'تكلفة تشغيله في سنة غير مذكورة.'],
        'added_sales' => ['What it would add to sales in a year is not stated.', 'ما سيضيفه إلى المبيعات في سنة غير مذكور.'],
        'resale_value' => ['What the goods would be sold for is not stated.', 'ثمن بيع البضاعة غير مذكور.'],
        'classification_code' => ['What duty the goods pay is not known, because they have no tariff classification.', 'الرسم على البضاعة غير معروف، لأن ليس لها تصنيف جمركي.'],
        'import_tax_is_recovered' => ['Whether the tax on importing is recovered is not stated, so the profit is given with it and without it.', 'استرداد ضريبة الاستيراد غير مذكور، فيُعطى الربح معها ومن دونها.'],
        'other_costs' => ['Other costs that would come with it are not stated and are not in this profit.', 'التكاليف الأخرى التي تأتي معه غير مذكورة، وليست في هذا الربح.'],
    ];

    /** What is said where one half of a profit was typed for a company that has books of its own. */
    private const ONE_HALF = [
        'supposed_turnover' => ['What it would sell in a year is not stated, so no profit is worked out from the costs typed here.', 'ما سيبيعه في سنة غير مذكور، فلا يُحتسب ربح من التكاليف المكتوبة هنا.'],
        'running_costs' => ['What running it costs in a year is not stated, so no profit is worked out from the turnover typed here.', 'تكلفة تشغيله في سنة غير مذكورة، فلا يُحتسب ربح من الإيراد المكتوب هنا.'],
    ];

    /** What is said of a cost that is neither typed, researched nor stated by a rule. */
    private const NOT_KNOWN = [
        ExpansionDimension::FORMATION_COST => ['What forming it costs is neither stated nor researched.', 'تكلفة التأسيس غير مذكورة ولم يبحثها أحد.'],
        ExpansionDimension::OPERATING_AND_RENEWAL_COSTS => ['What its licence and other official fees cost in a year is neither stated nor researched.', 'تكلفة رخصته ورسومه الرسمية الأخرى في سنة غير مذكورة ولم يبحثها أحد.'],
        ScenarioCosts::LICENCE_FEE => ['What the licence costs is not stated.', 'تكلفة الرخصة غير مذكورة.'],
        ScenarioCosts::LICENCE_RENEWAL => ['What renewing the licence costs is not stated.', 'تكلفة تجديد الرخصة غير مذكورة.'],
    ];

    /**
     * One for each company the scenario changes, in each of the places it compares.
     *
     * @param  array<string, mixed>  $outcome  as `ScenarioOutcome::for()` gives it
     * @return list<SupposedChange>
     */
    public function of(ScenarioRun $run, array $outcome, BooksInHand $books): array
    {
        $each = fn (Closure $of): array => array_map(static fn (int $place): SupposedChange => $of($place), $run->places());
        $begin = $this->beginning($run, $outcome, $books);

        return match ($run->definition->type) {
            LegalScenarioType::NEW_ENTITY => $each(fn (int $place): SupposedChange => $this->company($run, $outcome, $begin($place, SupposedChange::PLANNED))),
            LegalScenarioType::NEW_BRANCH => $each(fn (int $place): SupposedChange => $this->branch($run, $outcome, $begin($place))),
            LegalScenarioType::NEW_ACTIVITY => $each(fn (int $place): SupposedChange => $this->activity($run, $outcome, $begin($place))),
            LegalScenarioType::STRUCTURE_CHANGE => $each(fn (int $place): SupposedChange => $this->structure($run, $outcome, $begin($place))),
            LegalScenarioType::IMPORT => $each(fn (int $place): SupposedChange => $this->import($run, $outcome, $begin($place))),
            LegalScenarioType::HIRING => $each(fn (int $place): SupposedChange => $this->hiring($run, $outcome, $begin($place))),
            LegalScenarioType::NEW_MARKET, LegalScenarioType::CROSS_BORDER_SAAS => [$this->market($run, $begin(null))],
            LegalScenarioType::DIVIDENDS => [$this->distribution($run, $outcome, $begin(null))],
            LegalScenarioType::THRESHOLD_CROSSING => [$this->turnover($run, $begin(null))],
            default => [],
        };
    }

    /**
     * A change with nothing in it yet, in the money its author typed.
     *
     * @param  array<string, mixed>  $outcome
     * @return Closure(int|null, string|null): SupposedChange
     */
    private function beginning(ScenarioRun $run, array $outcome, BooksInHand $books): Closure
    {
        $researched = array_values(array_filter(array_column($outcome['costs']['items'] ?? [], 'currency')));
        $currency = $run->definition->currency() ?? $researched[0] ?? $books->groupCurrency;

        $inItsMoney = static function (SupposedAmount $amount, SupposedChange $change) use ($run, $books): SupposedAmount {
            $rate = StatedRate::onFile($run->record, (string) $amount->currency, $change->currency, $books->to, $books->companiesOf($change->entity));

            if ($rate === null) {
                return $change->lacks(null, [
                    'Part of this is in '.$amount->currency.' and the rest in '.$change->currency.', and no exchange rate between the two is on file.',
                    'بعض هذا بعملة '.$amount->currency.' وبقيته بعملة '.$change->currency.'، ولا يوجد سعر صرف محفوظ بينهما.',
                ], 'rate_from_'.strtolower((string) $amount->currency));
            }

            $change->rates[$rate->from.$rate->to] = $rate;

            return $rate->convert($amount);
        };

        return static function (?int $place, ?string $whose = null) use ($run, $currency, $inItsMoney): SupposedChange {
            // A company nobody has formed has no books, and one on file as planned lends it a name.
            $entity = $whose === SupposedChange::PLANNED && $run->entity?->isPlanned() !== true ? null : $run->entity;

            return new SupposedChange(
                $whose ?? ($entity instanceof LegalEntity ? SupposedChange::COMPANY : SupposedChange::UNNAMED),
                $entity,
                $place,
                $currency,
                $inItsMoney,
            );
        };
    }

    /** @param  array<string, mixed>  $outcome */
    private function company(ScenarioRun $run, array $outcome, SupposedChange $change): SupposedChange
    {
        $this->trading($run, $outcome, $change);
        $change->isTheWhole = true;
        $change->taxedIn = $change->place;
        $change->shape = EstablishmentScenario::shapes($run)['company'];

        return $change;
    }

    /**
     * A branch is the company itself in another place, so its profit is part of the company's.
     *
     * Where the place is the company's own, one rule charges all of it. Anywhere else the place
     * charges what the branch makes there, and what the company's own country does about that is a
     * question of its own.
     *
     * @param  array<string, mixed>  $outcome
     */
    private function branch(ScenarioRun $run, array $outcome, SupposedChange $change): SupposedChange
    {
        $this->trading($run, $outcome, $change);

        if ($change->entity === null || (int) $change->entity->jurisdiction_id !== $change->place) {
            $change->taxedIn = $change->place;
            $change->shape = EstablishmentScenario::shapes($run)['branch'];
        }

        return $change;
    }

    /** @param  array<string, mixed>  $outcome */
    private function activity(ScenarioRun $run, array $outcome, SupposedChange $change): SupposedChange
    {
        $change->brings('added_sales', 'Sales it would add', 'المبيعات التي يضيفها', $this->typed($run, $change, 'added_sales'));
        $change->costs('running_costs', 'Running it', 'تشغيله', $this->typed($run, $change, 'running_costs'), ScenarioCosts::YEARLY, ScenarioCosts::BY_AUTHOR);
        $this->listed($outcome, $change);

        return $change;
    }

    /**
     * One profit under two legal forms, and what the change costs once.
     *
     * The profit is the one in the books unless the author states both halves of another.
     *
     * @param  array<string, mixed>  $outcome
     */
    private function structure(ScenarioRun $run, array $outcome, SupposedChange $change): SupposedChange
    {
        $shapes = EstablishmentScenario::shapes($run);
        $change->taxedIn = $change->place;
        [$change->shapeBefore, $change->shape] = [$shapes['before'], $shapes['after']];

        $turnover = $run->definition->decimal('supposed_turnover');
        $costs = $run->definition->decimal('running_costs');

        if ($turnover !== null && $costs !== null) {
            $change->profitEitherWay = SupposedAmount::of($turnover, $change->currency)->minus(SupposedAmount::of($costs, $change->currency));
        } elseif ($change->entity === null) {
            $change->profitEitherWay = $this->typed($run, $change, $turnover === null ? 'supposed_turnover' : 'running_costs');
        } elseif ($turnover !== null || $costs !== null) {
            $missing = $turnover === null ? 'supposed_turnover' : 'running_costs';
            $change->lacks($missing, self::ONE_HALF[$missing]);
        }

        $this->listed($outcome, $change);

        return $change;
    }

    /** @param  array<string, mixed>  $outcome */
    private function import(ScenarioRun $run, array $outcome, SupposedChange $change): SupposedChange
    {
        $change->recurs = false;
        $change->brings('resale_value', 'Selling the goods', 'بيع البضاعة', $this->typed($run, $change, 'resale_value'), ScenarioCosts::ONE_OFF);
        $change->costs('goods', 'The goods, at their customs value', 'البضاعة، بقيمتها الجمركية', $this->typed($run, $change, 'customs_value'), ScenarioCosts::ONE_OFF, ScenarioCosts::BY_AUTHOR);

        foreach ($outcome['tax']['components'] ?? [] as $part) {
            if ($part['jurisdiction_id'] !== $change->place) {
                continue;
            }

            $amount = SupposedAmount::read($part['amount']);

            if ($part['component'] === 'import_tax') {
                $amount = $this->asFarAsItIsACost($run, $change, $amount);
            } elseif (! $amount->isKnown() && $run->definition->text('classification_code') === null) {
                $amount = $change->lacks('classification_code', self::NOT_STATED['classification_code']);
            }

            if ($amount !== null) {
                $change->costs((string) $part['component'], (string) $part['label'], (string) $part['label_ar'], $amount, ScenarioCosts::ONE_OFF, ScenarioCosts::BY_RULE);
            }
        }

        $this->others($run, $change, ScenarioCosts::ONE_OFF);

        return $change;
    }

    /** A tax that comes back is no cost, one that does not is, and one nobody spoke of lies between. */
    private function asFarAsItIsACost(ScenarioRun $run, SupposedChange $change, SupposedAmount $amount): ?SupposedAmount
    {
        $comesBack = $run->definition->boolean('import_tax_is_recovered');

        if ($comesBack === true) {
            return null;
        }

        if ($comesBack === false || ! $amount->isKnown() || $amount->isNought()) {
            return $amount;
        }

        $change->lacks('import_tax_is_recovered', self::NOT_STATED['import_tax_is_recovered']);

        return SupposedAmount::between(SupposedAmount::of(0, $change->currency)->low, $amount->high, (string) $amount->currency);
    }

    /** @param  array<string, mixed>  $outcome */
    private function hiring(ScenarioRun $run, array $outcome, SupposedChange $change): SupposedChange
    {
        $change->brings('added_sales', 'Sales they would add', 'المبيعات التي يضيفونها', $this->typed($run, $change, 'added_sales'));

        foreach ($outcome['employment'] ?? [] as $cost) {
            if ($cost['jurisdiction_id'] === $change->place) {
                $change->costs('salaries', 'Salaries', 'الرواتب', SupposedAmount::read($cost['salaries']), ScenarioCosts::YEARLY, ScenarioCosts::BY_AUTHOR);
                $change->costs('employer_contributions', 'Employer contributions', 'اشتراكات صاحب العمل', SupposedAmount::read($cost['employer_contributions']), ScenarioCosts::YEARLY, ScenarioCosts::BY_RULE);
            }
        }

        $this->others($run, $change, ScenarioCosts::YEARLY);

        return $change;
    }

    /** Every destination at once: a business that enters three markets enters all three. */
    private function market(ScenarioRun $run, SupposedChange $change): SupposedChange
    {
        $change->brings('sales', 'Sales there', 'المبيعات هناك', $this->everywhere($run, $change, 'sales_by_jurisdiction', [
            'What would be sold in a year is not stated for :places.', 'ما سيُباع في سنة غير مذكور لـ: :places.',
        ]));
        $change->costs('costs', 'Costs of selling there', 'تكاليف البيع هناك', $this->everywhere($run, $change, 'costs_by_jurisdiction', [
            'What selling there costs in a year is not stated for :places.', 'تكلفة البيع هناك في سنة غير مذكورة لـ: :places.',
        ]), ScenarioCosts::YEARLY, ScenarioCosts::BY_AUTHOR);
        $change->costs(ScenarioCosts::ENTRY_COST, 'Cost of entering', 'تكلفة الدخول', $this->everywhere($run, $change, 'entry_cost_by_jurisdiction', [
            'What entering costs is not stated for :places.', 'تكلفة الدخول غير مذكورة لـ: :places.',
        ]), ScenarioCosts::ONE_OFF, ScenarioCosts::BY_AUTHOR);
        $change->note(
            'The tax is the one of the company\'s own place. Whether a place it sells into charges this profit as well is answered with the duties of that place, and no amount is worked out for it.',
            'الضريبة هي ضريبة مكان الشركة نفسها. أما هل يفرض مكان تبيع فيه ضريبة على هذا الربح أيضاً فيُجاب عنه مع واجبات ذلك المكان، ولا يُحتسب له مبلغ.',
        );

        return $change;
    }

    /**
     * Profits paid out are neither sales nor a cost. All of it leaves the company, whatever part of
     * it the law withholds on the way.
     *
     * @param  array<string, mixed>  $outcome
     */
    private function distribution(ScenarioRun $run, array $outcome, SupposedChange $change): SupposedChange
    {
        $change->recurs = false;
        $change->paidOut = $this->typed($run, $change, 'distribution_amount');

        $withheld = SupposedAmount::read($outcome['tax']['liability']);
        $received = array_column($outcome['legal_impact'], 'net_to_shareholder')[0] ?? null;
        $parts = $withheld->isKnown() && $received instanceof Metric && $received->isAvailable()
            ? [['to_the_owners', 'Paid to the owners', 'المدفوع للملاك', SupposedAmount::read($received)], ['withholding', 'Tax withheld from it', 'الضريبة المستقطعة منه', $withheld]]
            : [['to_the_owners', 'Paid out, with any tax withheld from it', 'المدفوع، شاملاً ما يُستقطع منه من ضريبة', $change->paidOut]];

        foreach ($parts as [$key, $en, $ar, $amount]) {
            $change->madeOf[] = ['key' => $key, 'label' => $en, 'label_ar' => $ar, 'amount' => $amount, 'paid' => ScenarioCosts::ONE_OFF, 'adds' => false, 'stated_by' => null];
        }

        return $change;
    }

    private function turnover(ScenarioRun $run, SupposedChange $change): SupposedChange
    {
        $change->isTheWhole = true;
        $change->recurs = false;
        $change->brings('sales', 'Sales', 'المبيعات', $this->typed($run, $change, 'supposed_turnover'));
        $change->costs('running_costs', 'Everything it costs', 'كل ما يكلّفه', $this->typed($run, $change, 'running_costs'), ScenarioCosts::YEARLY, ScenarioCosts::BY_AUTHOR);

        return $change;
    }

    /**
     * What a new company or branch would sell, what running it costs, and what forming and keeping
     * it costs.
     *
     * @param  array<string, mixed>  $outcome
     */
    private function trading(ScenarioRun $run, array $outcome, SupposedChange $change): void
    {
        $change->brings('sales', 'Sales', 'المبيعات', $this->typed($run, $change, 'supposed_turnover'));
        $change->costs('running_costs', 'Running it', 'تشغيله', $this->typed($run, $change, 'running_costs'), ScenarioCosts::YEARLY, ScenarioCosts::BY_AUTHOR);
        $this->listed($outcome, $change);
    }

    /**
     * The costs the answer lists for this place. What is paid on leaving is no cost of coming, and
     * where its amount is known it is said that it was not taken off.
     *
     * @param  array<string, mixed>  $outcome
     */
    private function listed(array $outcome, SupposedChange $change): void
    {
        foreach ($outcome['costs']['items'] ?? [] as $item) {
            if ($item['jurisdiction_id'] !== $change->place) {
                continue;
            }

            $amount = SupposedAmount::read($item['amount']);

            if ($item['paid'] === ScenarioCosts::ON_LEAVING) {
                if ($amount->isKnown()) {
                    $change->note(
                        $item['label'].' is listed with the costs and is not taken off here, because whether this change needs it is not settled.',
                        $item['label_ar'].' مذكورة مع التكاليف ولا تُطرح هنا، لأنه لم يُبَتّ في حاجة هذا التغيير إليها.',
                    );
                }

                continue;
            }

            // A cost this reader may not see is there, and says so itself.
            if (! $amount->isKnown() && $item['amount']->reason !== Unavailable::NOT_PERMITTED) {
                $amount = $change->lacks($item['field'], self::NOT_KNOWN[$item['dimension']] ?? [(string) $item['amount']->detail, (string) $item['amount']->detailAr], (string) $item['dimension']);
            }

            $change->costs((string) $item['dimension'], (string) $item['label'], (string) $item['label_ar'], $amount, (string) $item['paid'], $item['stated_by']);
        }
    }

    /** What its author may add to what is worked out here. Left unsaid it is named, and the profit stands without it. */
    private function others(ScenarioRun $run, SupposedChange $change, string $paid): void
    {
        if ($run->definition->decimal('other_costs') === null) {
            $change->lacks('other_costs', self::NOT_STATED['other_costs']);

            return;
        }

        $change->costs('other_costs', 'Other costs', 'تكاليف أخرى', $this->typed($run, $change, 'other_costs'), $paid, ScenarioCosts::BY_AUTHOR);
    }

    private function typed(ScenarioRun $run, SupposedChange $change, string $field): SupposedAmount
    {
        $amount = $run->definition->decimal($field);
        $currency = $run->definition->currency();

        return $amount === null || $currency === null
            ? $change->lacks($field, self::NOT_STATED[$field])
            : SupposedAmount::of($amount, $currency);
    }

    /**
     * An amount typed for each destination, added up only where every one of them has it.
     *
     * @param  array{0: string, 1: string}  $says  with the destinations that lack it for `:places`
     */
    private function everywhere(ScenarioRun $run, SupposedChange $change, string $field, array $says): SupposedAmount
    {
        $sum = SupposedAmount::of(0, $change->currency);
        $without = [];

        foreach ($run->places() as $place) {
            $amount = $run->definition->currency() === null ? null : $run->definition->amountFor($field, $place);

            if ($amount === null) {
                $without[] = $run->place($place);
            } else {
                $sum = $sum->plus(SupposedAmount::of($amount, (string) $run->definition->currency()));
            }
        }

        if ($without === []) {
            return $sum;
        }

        return $change->lacks($field, [
            strtr($says[0], [':places' => implode(', ', array_map(static fn ($place): string => (string) $place?->name, $without))]),
            strtr($says[1], [':places' => implode('، ', array_map(static fn ($place): string => (string) ($place?->name_ar ?? $place?->name), $without))]),
        ]);
    }
}
