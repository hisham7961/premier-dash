<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\Derived\DealingsInTheBooks;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleInputs;
use App\Models\Partner;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsTwoEntities;
use Tests\Support\MirroredBooks;
use Tests\Support\NothingSoldBefore;
use Tests\TestCase;

/**
 * Sales by country, payments across a border and dealings between the owner's own entities, as a
 * rule is told them and as a page shows them.
 */
final class DealingsAsFiguresTest extends TestCase
{
    use HoldsTwoEntities;
    use RefreshDatabase;

    private CarbonImmutable $from;

    private CarbonImmutable $to;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startWithTwoEntities();

        foreach ([$this->company, $this->otherCompany] as $company) {
            (new MirroredBooks($company, 990_000))->readEverything();
        }

        NothingSoldBefore::of((int) $this->entity->id);
        $this->from = CarbonImmutable::parse('2026-01-01');
        $this->to = CarbonImmutable::parse('2026-12-22');
    }

    #[Test]
    public function sales_by_country_are_what_the_data_explorer_answers_for_the_same_days(): void
    {
        $there = $this->party('AE');
        $this->sold($there, '300');
        $this->sold($there, '200');
        $this->sold($there, '50', 'out_refund');
        $this->sold($this->party('SA'), '70');
        $this->sold($this->party(null), '40');
        $this->sold($there, '999', more: ['state' => 'draft']);
        $this->sold($there, '888', date: '2025-12-31');

        $ours = [];

        foreach ($this->books()->sales([(int) $this->company->id], $this->from, $this->to, 'KWD', null) as $row) {
            $ours[(string) $row['country']] = $row['invoiced']->money()->plus($row['credited']->money())->toResponseString();
        }

        app(CompanyContext::class)->resolve($this->both, [(int) $this->company->id]);
        $range = DateRange::of($this->from, $this->to);
        $asked = AnalyticsQuery::fromArray(['metrics' => ['invoiced_total'], 'dimensions' => ['country']], $this->both, $range);
        $engine = [];

        foreach (app(QueryEngine::class)->run($asked, MetricContext::from(app(CompanyContext::class), $range, 'KWD'))->rows as $row) {
            $engine[(string) $row->keys['country']] = $row->metrics['invoiced_total']->money()->toResponseString();
        }

        ksort($ours);
        ksort($engine);
        self::assertSame($engine, $ours);
        // A customer whose country nobody recorded is a line of its own, and not dropped.
        self::assertSame(['', 'AE', 'SA'], array_keys($ours));
    }

    #[Test]
    public function a_sale_with_no_country_leaves_a_rule_open_only_where_it_could_change_the_answer(): void
    {
        $this->sold($this->party('AE'), '150');
        $this->sold($this->party(null), '100');

        self::assertSame(['yes', 'unknown', 'no'], array_map(
            fn (string $limit): string => $this->answer(DealingFigure::SALES_TO_COUNTRY, '>', $limit, ['country' => 'AE'])['answer'],
            ['100', '200', '300'],
        ));
        self::assertSame('some_customers_have_no_country_on_record', $this->answer(DealingFigure::SALES_TO_COUNTRY, '>', '200', ['country' => 'AE'])['gap']);
    }

    #[Test]
    public function a_rule_that_turns_on_the_banks_own_statement_is_unknown_and_says_what_is_missing(): void
    {
        $this->received($this->party('AE'), '500');

        $asked = $this->answer(DealingFigure::BANKED_FROM_ABROAD, '>', '1');

        self::assertSame(['unknown', ['amount'], 'the_statement_lines_do_not_say_where_a_transfer_came_from'], [$asked['answer'], $asked['missing'], $asked['gap']]);

        // The payments answer what they can: that there was at least so much, and never that there was no more.
        self::assertSame('yes', $this->answer(DealingFigure::RECEIVED_FROM_ABROAD, '>', '499')['answer']);
        self::assertSame('unknown', $this->answer(DealingFigure::RECEIVED_FROM_ABROAD, '>', '500')['answer']);
        self::assertSame('unknown', $this->answer(DealingFigure::RECEIVED_FROM_ABROAD, '<', '9000')['answer']);
    }

    #[Test]
    public function a_payment_nobody_classed_is_not_a_nought(): void
    {
        $this->received($this->party('AE'), '500', ['is_internal_transfer' => null]);
        $this->received($this->party('AE'), '700', ['is_internal_transfer' => true]);

        $asked = $this->answer(DealingFigure::RECEIVED_FROM_ABROAD, '<', '100');

        self::assertSame(['unknown', 'odoo_does_not_say_which_payments_are_transfers'], [$asked['answer'], $asked['gap']]);
        self::assertSame(['paid' => 0, 'received' => 1], $this->books()->payments([(int) $this->company->id], $this->from, $this->to, 'KWD')['unsorted']);
    }

    /** Each set of books holds its own half of the sale. Neither figure takes in the other's. */
    #[Test]
    public function what_two_of_the_owners_entities_did_together_is_counted_once_and_from_one_side(): void
    {
        $this->nameEachOther();
        $this->sale('900');
        $this->purchase('900');

        // A second contact in the same books is the same entity, and not another one.
        $second = $this->party('AE', 'Sister, its other branch');
        $this->declareParty($this->entity, $second, 'Synthetic Sister, branch', ['counterparty_legal_entity_id' => $this->sister->id]);
        $this->document($second, '2026-11-12', 'out_invoice', ['amount_untaxed' => '100', 'amount_total' => '100', 'currency_code' => 'KWD']);

        self::assertSame([[(int) $this->sister->id, 'sold', 2, '1000.000']], $this->withOwn($this->entity, (int) $this->company->id));
        self::assertSame([[(int) $this->entity->id, 'bought', 1, '900.000']], $this->withOwn($this->sister, (int) $this->otherCompany->id));
        self::assertSame('yes', $this->answer(DealingFigure::DEALT_WITH_OWN, '>=', '1000')['answer']);
        self::assertSame('unknown', $this->answer(DealingFigure::DEALT_WITH_OWN, '>', '1000')['answer']);
    }

    #[Test]
    public function nobody_named_is_not_the_same_as_nothing_done(): void
    {
        $asked = $this->answer(DealingFigure::SOLD_TO_OWN, '<', '1');

        self::assertSame(['unknown', 'no_other_entity_is_named_among_the_related_parties'], [$asked['answer'], $asked['gap']]);
    }

    #[Test]
    public function a_page_withholds_each_part_from_whoever_may_not_read_it(): void
    {
        $there = $this->party('AE', 'Harbour Supplies');
        $this->sold($there, '311');
        $this->received($there, '277');
        $this->payment($there, '433', 'outbound', more: ['is_internal_transfer' => false]);

        $page = $this->ask($this->both, 'GET', $this->dealings())->assertOk();

        self::assertSame([true, false, false], [$page->json('data.parts.sales.is_open'), $page->json('data.parts.received.is_open'), $page->json('data.parts.paid.is_open')]);
        self::assertSame(['AE', '311.000', null, null], [
            $page->json('data.countries.0.country.code'), $page->json('data.countries.0.sales.amount.value'),
            $page->json('data.countries.0.received'), $page->json('data.countries.0.paid'),
        ]);
        self::assertFigureNowhere('277', $page->getContent());
        self::assertFigureNowhere('433', $page->getContent());

        $this->ask($this->both, 'GET', $this->dealings('/records?of=payments&side=received'))->assertForbidden();
        self::assertSame(['Harbour Supplies'], $this->ask($this->both, 'GET', $this->dealings('/records?of=sales&country=AE'))->assertOk()->json('data.*.party'));

        // Whoever may read receivables is shown what was received, and still not what was paid.
        $clerk = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW_RECEIVABLES], [(int) $this->company->id]);
        $theirs = $this->ask($clerk, 'GET', $this->dealings())->assertOk();
        self::assertSame(['277.000', true], [$theirs->json('data.parts.received.abroad.amount.value'), $theirs->json('data.parts.received.abroad.at_least')]);
        self::assertFigureNowhere('433', $theirs->getContent());
        self::assertSame([null], $this->ask($clerk, 'GET', $this->dealings('/records?of=payments&side=received'))->assertOk()->json('data.*.party'));
    }

    #[Test]
    public function another_of_the_owners_entities_is_not_mentioned_to_somebody_who_may_not_open_it(): void
    {
        $this->nameEachOther();
        $this->sale('900');
        $one = $this->holderOf([$this->company]);

        self::assertSame([$this->sister->name], $this->ask($this->both, 'GET', $this->dealings())->json('data.own_entities.*.entity.name'));

        $page = $this->ask($one, 'GET', $this->dealings())->assertOk();
        self::assertSame([], $page->json('data.own_entities'));
        self::assertStringNotContainsString($this->sister->name, $page->getContent());
        $this->ask($one, 'GET', $this->dealings('/records?of=own_entities&side=sold&other='.$this->sister->id))->assertNotFound();
    }

    // ------------------------------------------------------------------ helpers

    private function books(): DealingsInTheBooks
    {
        return app(DealingsInTheBooks::class);
    }

    /** @param  array<string, mixed>  $more */
    private function sold(Partner $to, string $amount, string $type = 'out_invoice', string $date = '2026-11-10', array $more = []): int
    {
        return $this->document($to, $date, $type, [
            'amount_untaxed' => $amount, 'amount_total' => $amount, 'currency_code' => 'KWD',
            'amount_untaxed_signed' => ($type === 'out_refund' ? '-' : '').$amount, ...$more,
        ]);
    }

    /** @param  array<string, mixed>  $more */
    private function received(Partner $from, string $amount, array $more = []): int
    {
        return $this->payment($from, $amount, more: ['is_internal_transfer' => false, ...$more]);
    }

    /**
     * One question about one figure, over this calendar year.
     *
     * @param  array<string, mixed>  $more
     * @return array{answer: string, gap: string|null, missing: list<string>}
     */
    private function answer(string $figure, string $operator, string $value, array $more = []): array
    {
        $inputs = ['amount' => [
            'type' => RuleInputs::DECIMAL, 'source' => RuleInputs::FROM_DERIVED, 'derived_key' => $figure,
            'unit' => 'currency:KWD', 'period' => 'calendar_year', ...$more,
        ]];
        self::assertSame([], RuleInputs::problemsWith($inputs));

        [$evidence, $gaps] = app(LegalEntityContext::class)->runOnly((int) $this->entity->id, fn (): array => FactEvidence::gather($this->entity, $inputs, $this->to));
        $verdict = RuleEvaluator::evaluate(['compare' => ['input' => 'amount', 'op' => $operator, 'value' => $value]], $inputs, $evidence);

        return ['answer' => $verdict->answer, 'gap' => $gaps['amount'] ?? null, 'missing' => $verdict->missing];
    }

    /** @return list<array{int, string, int, string}> */
    private function withOwn(mixed $entity, int $company): array
    {
        return array_map(
            static fn (array $row): array => [$row['entity_id'], $row['side'], $row['documents'], $row['amount']->money()->toResponseString()],
            $this->books()->ownEntities($entity, [$company], $this->from, $this->to, 'KWD'),
        );
    }

    private function dealings(string $path = ''): string
    {
        return "entities/{$this->entity->id}/dealings".$path.(str_contains($path, '?') ? '&' : '?')."companies={$this->company->id}";
    }
}
