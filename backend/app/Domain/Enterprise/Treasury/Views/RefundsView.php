<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Treasury\Holdings;
use App\Domain\Enterprise\Treasury\OpenCases;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Liquidity\Ageing;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** What was given back and what customers dispute: what waits for an answer, what is lost, what came back, and what it cost. */
final class RefundsView implements OffersItsOwn, View
{
    use OfMoney;

    public const KEY = 'treasury.refunds';

    private const FIGURES = ['payments_refunded', 'payment_refunds', 'disputes_waiting', 'disputes_lost', 'disputes_recovered', 'dispute_fees'];

    private const STATES = ['open', 'in_review', 'won', 'lost', 'closed', 'unknown'];

    private const MOST = 2_000;

    public function __construct(private readonly Holdings $holdings) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'treasury', self::say('refunds.title'), self::say('refunds.about'), [P::ENTERPRISE_VIEW_TREASURY], ['D05.10', 'S8.1.4'], ['charges', 'refunds', 'disputes'], [Filter::STATE]);
    }

    public function choices(User $reader, array $companies): array
    {
        return [Filter::STATE => array_map(static fn (string $one): array => ['value' => $one, 'title' => self::say('dispute_states.'.$one)], self::STATES)];
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $today = $this->holdings->today($ask->companies);
        $disputes = self::disputes($ask);
        $waiting = self::waiting($ask);
        $cases = OpenCases::of($ask->companies, 'refund');

        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), static fn (): Figures|Table => self::glance($ask, $companies, self::FIGURES, 'refunds', ['disputes_recovered']))
            ->block('look_at', self::say('blocks.look_at'), static fn (): ?Sentences => self::lookAt($disputes, $companies, $today))
            ->block('dispute', self::say('blocks.dispute'), static fn (): ?Table => self::rows($ask, $companies, $disputes, $today))
            ->block('ageing', self::say('blocks.refund_ageing'), static fn (): ?Table => self::byAge(array_reduce($waiting, static function (array $open, object $one): array {
                $open[(int) $one->legal_entity_id][] = ['amount' => Money::fromDatabase($one->amount, $one->currency), 'due' => $one->on_day];

                return $open;
            }, []), $companies, $today, self::say('refunds.ageing_says'), self::say('blocks.refund_ageing')))
            ->block('cases', self::say('blocks.refund_cases'), static fn (): ?Table => self::cases($ask, $companies, $cases))
            ->answer(self::coverage($ask, ['charges', 'refunds', 'disputes']), [
                ...count($disputes) < self::MOST ? [] : [self::say('gaps.too_many_disputes', ['n' => self::MOST])], ...count($cases) < OpenCases::MOST ? [] : [self::say('gaps.too_many_cases', ['n' => OpenCases::MOST])],
            ], method: self::say('refunds.method'));
    }

    /**
     * Those of the days and every older one that nobody decided yet.
     *
     * @return list<object>
     */
    private static function disputes(Ask $ask): array
    {
        $state = $ask->only(Filter::STATE);

        return DB::table('fabric_disputes as d')->join('connect_sources as s', 's.id', '=', 'd.connect_source_id')->whereIn('d.legal_entity_id', $ask->companies)->whereNull('d.gone_at')
            ->where(static fn ($some) => $some->whereIn('d.state', ['open', 'in_review'])->orWhereBetween('d.on_day', [$ask->days->startDate(), $ask->days->endDate()]))->when($state !== null, static fn ($some) => $some->where('d.state', (string) $state))
            ->orderByRaw("case when d.state in ('open', 'in_review') then 0 else 1 end, d.answer_by nulls last, d.id desc")->limit(self::MOST)
            ->get(['d.id', 'd.legal_entity_id', 'd.connect_source_id', 'd.key', 'd.charge_key', 'd.amount', 'd.currency', 'd.fee', 'd.recovered', 'd.state', 'd.on_day', DB::raw("(d.answer_by at time zone coalesce(s.zone, 'Asia/Kuwait'))::date::text as answer_by"), 's.name'])->all();
    }

    /** @return list<object> refunds that were asked for and that no payment company says it has paid, added up for each day */
    private static function waiting(Ask $ask): array
    {
        return DB::table('fabric_refunds')->whereIn('legal_entity_id', $ask->companies)->whereNull('gone_at')->where('state', 'asked')->groupBy('legal_entity_id', 'currency', 'on_day')->orderBy('on_day')->selectRaw('legal_entity_id, currency, on_day, sum(amount) as amount')->get()->all();
    }

    /**
     * @param  list<object>  $disputes
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, string>  $today
     */
    private static function lookAt(array $disputes, array $companies, array $today): ?Sentences
    {
        $said = [];

        foreach ($disputes as $one) {
            $late = $one->state === 'open' && $one->answer_by !== null ? Ageing::late($one->answer_by, $today[(int) $one->legal_entity_id]) : null;

            if ($late !== null && $late >= -7) {
                $said[] = ['said' => self::say($late > 0 ? 'dispute_look.over' : 'dispute_look.soon', ['amount' => self::inWords(Money::fromDatabase($one->amount, $one->currency)), 'company' => self::whose($companies[(int) $one->legal_entity_id]), 'payer' => $one->name, 'day' => $one->answer_by]), 'tone' => $late > 0 ? Block::ACT : Block::WATCH, 'link' => self::linkOf($one)];
            }
        }

        return $said === [] ? null : new Sentences('look_at', self::say('blocks.look_at'), array_slice($said, 0, 6), self::say('refunds.answered_there'));
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  list<object>  $disputes
     * @param  array<int, string>  $today
     */
    private static function rows(Ask $ask, array $companies, array $disputes, array $today): ?Table
    {
        return $disputes === [] ? null : self::table($ask, 'dispute', [
            self::column('dispute', isMain: true), $ask->isAboutOne() ? null : self::column('company'), self::column('payer'), self::column('state', Column::STATE), self::column('amount', Column::FIGURE), self::column('fee', Column::FIGURE), self::column('recovered', Column::FIGURE), self::column('day', Column::DAY), self::column('answer_by', Column::DAY), self::column('open_days', Column::FIGURE),
        ], array_map(static fn (object $one): array => self::row('dispute-'.$one->id, ['dispute' => $one->key] + ($ask->isAboutOne() ? [] : ['company' => self::whose($companies[(int) $one->legal_entity_id])]) + [
            'payer' => $one->name, 'state' => Column::state(self::say('dispute_states.'.$one->state), $one->state === 'open' ? Block::ACT : null), 'amount' => self::money($one->amount, $one->currency), 'fee' => self::money($one->fee, $one->currency), 'recovered' => self::money($one->recovered, $one->currency),
            'day' => $one->on_day, 'answer_by' => $one->answer_by, 'open_days' => in_array($one->state, ['open', 'in_review'], true) ? Metric::ok(max(0, Ageing::late($one->on_day, $today[(int) $one->legal_entity_id]) ?? 0)) : null,
        ], self::linkOf($one)), $disputes));
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  list<array<string, mixed>>  $cases
     */
    private static function cases(Ask $ask, array $companies, array $cases): ?Table
    {
        return $cases === [] ? null : new Table('cases', self::say('blocks.refund_cases'), array_values(array_filter([self::column('refund', isMain: true), $ask->isAboutOne() ? null : self::column('company'), self::column('state', Column::STATE), self::column('expected', Column::FIGURE), self::column('arrived', Column::FIGURE), self::column('day', Column::DAY)])),
            array_map(static fn (array $one): array => self::row('case-'.$one['id'], ['refund' => $one['key']] + ($ask->isAboutOne() ? [] : ['company' => self::whose($companies[$one['company']])]) + [
                'state' => Column::state(Said::of('enterprise_ties.states.'.$one['state']), $one['state'] === 'explained' ? null : Block::ACT), 'expected' => $one['expected'], 'arrived' => $one['observed'], 'day' => $one['day'],
            ], self::caseOf($one['id'], $one['company'])), array_slice($cases, 0, 20)), all: count($cases), says: self::say('refunds.cases_say'));
    }

    private static function linkOf(object $one): ?string
    {
        return $one->charge_key === null ? null : self::wayOf('payment', (int) $one->connect_source_id, $one->charge_key, (int) $one->legal_entity_id);
    }
}
