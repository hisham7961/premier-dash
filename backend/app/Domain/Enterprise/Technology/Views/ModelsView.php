<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Contracts\AiCost;
use App\Domain\Enterprise\Contracts\TellsWhatAiCost;
use App\Domain\Enterprise\Technology\CostFigures;
use App\Domain\Enterprise\Technology\CostPart;
use App\Domain\Enterprise\Technology\Costs;
use App\Domain\Enterprise\Technology\Exchange;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Economics\UnitEconomics;
use App\Domain\Intelligence\Technology\BillAgainstLedger;
use App\Domain\Money\Money;
use App\Domain\Support\ReadOnce;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/** What models cost: the own ledger by provider, model and purpose, and beside it what each provider charged for the same days. */
final class ModelsView implements OffersItsOwn, View
{
    use OfTechnology;

    public function __construct(private readonly TellsWhatAiCost $ledger, private readonly Costs $costs, private readonly Exchange $exchange) {}

    public function definition(): ViewDefinition
    {
        return self::defined('models', [P::ENTERPRISE_VIEW_TECHNOLOGY], ['D07.08', 'S10.1.4'], ['cost_lines', 'usage_days'], hasProjects: false);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);

        if (! $this->ledger->isOpenTo($ask->reader)) {
            // A bill of a provider says what the ledger does, so it is withheld with it on this page.
            return Building::for($ask)->block('at_a_glance', self::say('blocks.at_a_glance'), static fn (): ?Figures => null, P::WORKFORCE_VIEW_COSTS)->answer(self::coverage($ask, ['cost_lines']), method: self::say('models.method'));
        }

        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), fn (): Figures|Table => $this->atAGlance($ask, $companies))
            ->block('against_bills', self::say('blocks.against_bills'), fn (): ?Table => $this->againstBills($ask, $companies))
            ->block('by_model', self::say('blocks.by_model'), fn (): ?Table => $this->by($ask, $companies, 'by_model', static fn (AiCost $one): array => [$one->provider, $one->model]))
            ->block('by_purpose', self::say('blocks.by_purpose'), fn (): ?Table => $this->by($ask, $companies, 'by_purpose', static fn (AiCost $one): array => [null, $one->purpose]))
            ->block('look_at', self::say('blocks.look_at'), fn (): ?Sentences => $this->lookAt($ask, $companies))
            ->answer(self::coverage($ask, ['cost_lines']), method: self::say('models.method'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function atAGlance(Ask $ask, array $companies): Figures|Table
    {
        return self::glance('models', $companies, array_map(function (LegalEntity $company) use ($ask): array {
            $all = $this->ledger->of($company, $ask->days);
            $spent = $this->worth($ask, $company, $all);
            $calls = Metric::ok(array_sum(array_map(static fn (AiCost $one): int => $one->calls, $all)));

            return ['ledger' => $spent, 'model_calls' => $calls, 'tokens_in' => Metric::ok(array_sum(array_map(static fn (AiCost $one): int => $one->tokensIn, $all))), 'tokens_out' => Metric::ok(array_sum(array_map(static fn (AiCost $one): int => $one->tokensOut, $all))), 'each_call' => UnitEconomics::perOne($spent, $calls)];
        }, $companies), bad: ['ledger', 'each_call']);
    }

    /**
     * The ledger and the bill tell of one sum. They stand beside each other and are not added.
     *
     * @param  array<int, LegalEntity>  $companies
     */
    private function againstBills(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            foreach ($this->compared($ask, $company) as [$month, $provider, $told]) {
                $rows[] = self::row("bill-{$id}-{$month}-".md5($provider), ['company' => self::whose($company), 'provider' => self::named($provider), 'month' => $month, 'ledger' => $told->ledger, 'bill' => $told->bill, 'difference' => $told->difference,
                    'agrees' => Column::state(self::say('models.'.$told->state), match ($told->state) {
                        BillAgainstLedger::AGREES => Block::GOOD, BillAgainstLedger::BILL_IS_MORE, BillAgainstLedger::BILL_IS_LESS => Block::ACT, default => Block::UNKNOWN,
                    })]);
            }
        }

        return self::table($ask, 'against_bills', [self::whoseColumn($ask), self::column('provider', isMain: true), self::column('month', Column::DAY), self::column('ledger', Column::FIGURE), self::column('bill', Column::FIGURE), self::column('difference', Column::FIGURE, true), self::column('agrees', Column::STATE)], $rows, self::say('models.against_how'));
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  callable(AiCost): array{0: ?string, 1: ?string}  $of
     */
    private function by(Ask $ask, array $companies, string $block, callable $of): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            $groups = [];

            foreach ($this->ledger->of($company, $ask->days) as $one) {
                $groups[implode('|', $of($one))][] = $one;
            }

            foreach ($groups as $key => $its) {
                [$provider, $name] = $of($its[0]);
                $spent = $this->worth($ask, $company, $its);
                $calls = Metric::ok(array_sum(array_map(static fn (AiCost $one): int => $one->calls, $its)));
                $rows[] = self::row($block.'-'.$id.'-'.md5($key), ['company' => self::whose($company), 'name' => $name === null ? self::say('models.no_name') : self::named($block === 'by_purpose' ? str_replace('_', ' ', $name) : $name), 'provider' => $provider === null ? null : self::named($provider), 'model_calls' => $calls,
                    'tokens_in' => Metric::ok(array_sum(array_map(static fn (AiCost $one): int => $one->tokensIn, $its))), 'tokens_out' => Metric::ok(array_sum(array_map(static fn (AiCost $one): int => $one->tokensOut, $its))), 'ledger' => $spent, 'each_call' => UnitEconomics::perOne($spent, $calls)]);
            }
        }

        return self::table($ask, $block, [self::whoseColumn($ask), self::column('name', isMain: true), $block === 'by_model' ? self::column('provider') : null, self::column('ledger', Column::FIGURE, true), self::column('model_calls', Column::FIGURE), self::column('tokens_in', Column::FIGURE), self::column('tokens_out', Column::FIGURE), self::column('each_call', Column::FIGURE)], $rows);
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function lookAt(Ask $ask, array $companies): ?Sentences
    {
        $said = [];

        foreach ($companies as $id => $company) {
            foreach ($this->compared($ask, $company) as [$month, $provider, $told]) {
                in_array($told->state, [BillAgainstLedger::BILL_IS_MORE, BillAgainstLedger::BILL_IS_LESS], true) && $said[] = ['said' => self::say('models.look.'.$told->state, ['provider' => $provider, 'day' => $month, 'amount' => self::inWords(Metric::ok($told->difference->money()->abs()))]), 'tone' => Block::ACT, 'link' => null];
            }

            $sources = $this->providers($id);
            $told = array_unique(array_filter(array_map(static fn (CostPart $one): ?string => $one->category === 'ai' ? ($sources[$one->source] ?? null) : null, $this->costs->of($company, $ask->days, $this->currency($ask)) ?? [])));
            // A gateway of the own house counts the calls that a provider bills: both are one sum.
            in_array('litellm', $told, true) && count($told) > 1 && $said[] = ['said' => self::say('models.look.told_twice'), 'tone' => Block::WATCH, 'link' => '/enterprise/integrations'];
            $unpriced = array_sum(array_map(static fn (AiCost $one): int => $one->unpriced, $this->ledger->of($company, $ask->days)));
            $unpriced > 0 && $said[] = ['said' => self::say('models.look.unpriced', ['n' => $unpriced, 'company' => self::whose($company)]), 'tone' => Block::UNKNOWN, 'link' => null];
        }

        return self::sentences('look_at', $said);
    }

    /** @return list<array{0: string, 1: string, 2: BillAgainstLedger}> month, provider and both words for it, the last month first */
    private function compared(Ask $ask, LegalEntity $company): array
    {
        $currency = $this->currency($ask);
        $sources = $this->providers((int) $company->id);
        $found = [];

        foreach ($this->ledger->of($company, $ask->days) as $one) {
            $one->provider !== null && $found[$one->month][$one->provider]['ledger'][] = $one;
        }

        for ($month = CarbonImmutable::parse($ask->days->startDate())->startOfMonth(); $month->toDateString() <= $ask->days->endDate(); $month = $month->addMonth()) {
            $days = DateRange::of(max($month->toDateString(), $ask->days->startDate()), min($month->endOfMonth()->toDateString(), $ask->days->endDate()));

            foreach (array_filter($this->costs->of($company, $days, $currency) ?? [], static fn (CostPart $one): bool => $one->category === 'ai') as $one) {
                $found[$month->toDateString()][$sources[$one->source] ?? $one->service]['bill'][] = $one;
            }
        }

        krsort($found);
        $all = [];

        foreach ($found as $month => $providers) {
            ksort($providers);

            foreach ($providers as $provider => $its) {
                $ledger = isset($its['ledger']) ? $this->worth($ask, $company, $its['ledger'])->money() : null;
                $bill = isset($its['bill']) ? CostFigures::sum($its['bill'], $currency) : null;
                $isOpen = CarbonImmutable::parse($month)->endOfMonth()->toDateString() >= now()->toDateString() || ($bill?->isEstimated() ?? false);
                $all[] = [$month, $provider, BillAgainstLedger::of($ledger, array_any($its['ledger'] ?? [], static fn (AiCost $one): bool => $one->unpriced > 0), $bill?->money(), $isOpen)];
            }
        }

        return $all;
    }

    /** @param  list<AiCost>  $all */
    private function worth(Ask $ask, LegalEntity $company, array $all): Metric
    {
        $sum = BigDecimal::zero();
        $currency = $this->currency($ask);

        foreach ($all as $one) {
            $amount = $this->exchange->turn($company, $one->amount, $one->currency, $currency, min(CarbonImmutable::parse($one->month)->endOfMonth()->toDateString(), now()->toDateString()));

            if ($amount === null) {
                return Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE);
            }

            $sum = $sum->plus($amount);
        }

        $unpriced = array_sum(array_map(static fn (AiCost $one): int => $one->unpriced, $all));
        $sum = Metric::ok(Money::of($sum, $currency));

        return $unpriced === 0 ? $sum : $sum->doubted((string) __('enterprise_tech.untold.unpriced', ['n' => $unpriced], 'en'), (string) __('enterprise_tech.untold.unpriced', ['n' => $unpriced], 'ar'));
    }

    /** The ledger is kept in one currency, and providers charge in it: nothing is turned over unless a reader asks for it. */
    private function currency(Ask $ask): string
    {
        return $ask->currency ?? 'USD';
    }

    /** @return array<int, string> by what service each source is told */
    private function providers(int $company): array
    {
        return ReadOnce::of('providers of company '.$company, static fn (): array => ConnectSource::query()->join('connect_accounts as a', 'a.id', '=', 'connect_sources.connect_account_id')->where('connect_sources.legal_entity_id', $company)->pluck('a.provider', 'connect_sources.id')->all());
    }
}
