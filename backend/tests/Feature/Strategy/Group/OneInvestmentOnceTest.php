<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Group;

use App\Domain\Access\Permissions as P;
use App\Models\StrategyCapitalOption;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WeighsCapital;
use Tests\TestCase;

/** One investment is counted once wherever capital is added, and what is kept tells of no company outside it. */
final class OneInvestmentOnceTest extends TestCase
{
    use RefreshDatabase;
    use WeighsCapital;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-10 09:00:00');
        $this->openTheStrategy([...self::MAY, P::FINANCE_VIEW_BANK_BALANCES]);
        $this->actingAs($this->insider);
    }

    #[Test]
    public function what_went_ahead_in_one_company_takes_nothing_more_in_another(): void
    {
        $stands = ['same_investment' => ['counted_with', 'It is the same investment as an option that already went ahead, so nothing more is taken for it.'],
            'instead_of' => ['not_beside', 'It cannot stand beside an option that already went ahead.'], 'conflicts' => ['not_beside', 'It cannot stand beside an option that already went ahead.']];

        foreach ($stands as $kind => [$state, $said]) {
            [$one, $two] = [$this->ask($this->ours, self::stated('100', 'KWD')), $this->ask($this->ownBooks, self::stated('100', 'KWD'))];
            $this->tie($one, $two, $kind);
            $this->goes($this->ownBooks, $two, 'went_ahead');

            foreach ([[$one->id], [$one->id, $two->id]] as $ids) {
                $laid = $this->laid($ids);
                $this->assertSame([$state, $said, [$two->id], '0.000', [$two->id]], [$laid['rows'][0]['state'], $laid['rows'][0]['said']['text'], $laid['rows'][0]['because'], $laid['taken']['value'], array_column($laid['outside'], 'id')], $kind);
            }
        }

        // What was turned down is not there, and nothing is counted with it.
        [$one, $two] = [$this->ask($this->ours, self::stated('100', 'KWD')), $this->ask($this->ownBooks, self::stated('100', 'KWD'))];
        $this->tie($one, $two, 'same_investment');
        $this->goes($this->ownBooks, $two, 'turned_down');
        $this->assertSame(['fits', '100.000'], [$this->laid([$one->id])['rows'][0]['state'], $this->laid([$one->id])['taken']['value']]);
    }

    /** One is two and two is three, so one is three; and what cannot stand beside two cannot stand beside one. */
    #[Test]
    public function an_investment_is_followed_over_options_nobody_chose(): void
    {
        [$one, $two, $three, $four] = [
            $this->ask($this->ours, self::stated('100', 'KWD')), $this->ask($this->ownBooks, self::stated('100', 'KWD')), $this->ask($this->twoBooks, self::stated('100', 'KWD')), $this->ask($this->ours, self::stated('70', 'KWD')),
        ];
        $this->tie($one, $two, 'same_investment');
        $this->tie($two, $three, 'same_investment');
        $this->tie($two, $four, 'instead_of');

        foreach ([[$one->id, $two->id, $three->id], [$one->id, $three->id]] as $ids) {
            $laid = $this->laid($ids);
            $this->assertSame(['fits', 'counted_with', '100.000'], [$laid['rows'][0]['state'], $laid['rows'][1]['state'], $laid['taken']['value']]);
        }

        $laid = $this->laid([$one->id, $four->id]);
        $this->assertSame([['fits', []], ['not_beside', [$one->id]], '100.000'], [[$laid['rows'][0]['state'], $laid['rows'][0]['because']], [$laid['rows'][1]['state'], $laid['rows'][1]['because']], $laid['taken']['value']]);

        // Somebody who may not know of the second in between is told of two, and that is all they may see.
        $reader = $this->letInto($this->userWith([P::STRATEGY_VIEW, ...self::MAY], [$this->books['ours']->id, $this->books['gulf']->id, $this->books['riyadh']->id]));
        $laid = $this->actingAs($reader)->postJson($this->group('capital/laid'), ['currency' => 'KWD', 'available' => '1000', 'option_ids' => [$one->id, $three->id]])->assertOk()->json('data');
        $this->assertSame([['fits', 'fits'], [], []], [array_column($laid['rows'], 'state'), $laid['ties'], $laid['outside']]);
    }

    /** 1,000 written twice is 1,000. */
    #[Test]
    public function a_company_asks_for_one_investment_once_and_no_sum_is_told_of_what_does_not_go_together(): void
    {
        [$one, $two] = [$this->ask($this->ours, self::planned()), $this->ask($this->ours, self::stated('1000', 'KWD'))];
        $this->assertSame(['2000.000', null], $this->askedFor());
        $tie = $this->tie($one, $two, 'same_investment');
        $this->assertSame(['1000.000', 'strategy_group.capital.counted_once'], $this->askedFor());

        $third = $this->ask($this->ours, self::stated('300', 'KWD'));
        $this->assertSame('1300.000', $this->askedFor()[0]);
        $this->tie($third, $two, 'instead_of');
        $this->assertSame([null, 'strategy_group.capital.not_all_together'], $this->askedFor());

        $this->goes($this->ours, $third, 'withdrawn');
        $this->goes($this->ours, $two, 'went_ahead');
        $this->assertSame(['0.000', 'strategy_group.capital.counted_once'], $this->askedFor());
        $this->deleteJson($this->group("capital/ties/{$tie}"), ['because' => 'Two shops'])->assertOk();
        $this->assertSame(['1000.000', null], $this->askedFor());

        $other = $this->ask($this->ours, self::stated('900', 'KWD'));
        $this->tie($one, $other, 'same_investment');
        $this->assertSame([null, 'strategy_group.capital.one_with_two_amounts'], $this->askedFor());
    }

    /** Each plan needs 1,000 and leaves 600 in the end. */
    #[Test]
    public function a_what_if_adds_only_what_is_open_and_each_investment_once(): void
    {
        [$one, $two, $three] = [$this->ask($this->ours, self::planned()), $this->ask($this->ours, self::planned()), $this->ask($this->ours, self::planned())];
        $choice = static fn (StrategyCapitalOption $of, string $case = 'base'): array => ['option_id' => $of->id, 'case' => $case, 'later_months' => 0];
        $id = $this->postJson($this->group('records/scenario'), ['name' => 'All', 'language' => 'en', 'company_ids' => [$this->ours->id, $this->ownBooks->id], 'choices' => [$choice($one), $choice($two), $choice($three)]])->assertCreated()->json('data.id');
        $told = function () use ($id): array {
            $its = $this->getJson($this->group("records/{$id}"))->assertOk()->json('data.companies_then.0');

            return [$its['together'][0]['need']['value'] ?? null, $its['together'][0]['net_cash']['value'] ?? null, array_map(static fn (array $left): array => [$left['option_id'], $left['reason']], $its['left_out_because']), $its['together_none']['key'] ?? null];
        };
        $this->assertSame(['3000.000', '1800.000', [], null], $told());

        $tie = $this->tie($one, $two, 'same_investment');
        $this->assertSame(['2000.000', '1200.000', [[$two->id, 'counted_with']], null], $told());
        $this->tie($two, $three, 'conflicts');
        $this->assertSame([null, null, [[$two->id, 'counted_with']], 'strategy_group.scenario.not_both'], $told());

        $this->goes($this->ours, $three, 'turned_down');
        $this->assertSame(['1000.000', '600.000', [[$two->id, 'counted_with'], [$three->id, 'turned_down']], null], $told());
        $this->goes($this->ours, $two, 'went_ahead');
        $this->assertSame([null, null, [[$one->id, 'is_there_already'], [$two->id, 'went_ahead'], [$three->id, 'turned_down']], null], $told());
        $this->deleteJson($this->group("capital/ties/{$tie}"), ['because' => 'Two shops'])->assertOk();
        $this->assertSame(['1000.000', '600.000', [[$two->id, 'went_ahead'], [$three->id, 'turned_down']], null], $told());

        // A plan by months that does not say this case is not told as one without a plan.
        $worst = $this->postJson($this->group('records/scenario'), ['name' => 'Worst', 'language' => 'en', 'company_ids' => [$this->ours->id, $this->ownBooks->id], 'choices' => [$choice($one, 'worst')]])->assertCreated()->json('data.companies_then.0');
        $this->assertSame([1, 'not_this_case', 'The plan of “A second shop” does not say how the chosen case would go.'], [$worst['left_out'], $worst['left_out_because'][0]['reason'], $worst['left_out_because'][0]['said']['text']]);
    }

    /** The first waits for one in a third company. Two readers hold the two companies of the record, one of them the third as well. */
    #[Test]
    public function a_kept_proposal_rests_on_the_companies_of_its_record_and_tells_of_no_other(): void
    {
        [$one, $two, $third] = [$this->ask($this->ours, self::stated('100', 'KWD')), $this->ask($this->ownBooks, self::stated('200', 'KWD')), $this->ask($this->twoBooks, self::stated('300', 'KWD', ['title' => 'Kiln in the harbour']))];
        $this->tie($one, $third, 'depends_on');
        $id = $this->comparison(['option_ids' => [$one->id, $two->id]]);
        $kept = $this->postJson($this->group("records/{$id}/state"), ['to' => 'proposed', 'version' => 1])->assertOk()->json('data');
        $order = static fn (array $proposal): array => array_map(static fn (array $row): array => [$row['option_id'], $row['state'], $row['because']], $proposal['order']);
        $fits = [[$one->id, 'fits', []], [$two->id, 'fits', []]];

        // Whoever knows the third sees in the order of now that one waits, and is not told that this is a change.
        $this->assertSame([$fits, [], 'waits_for'], [$order($kept['proposal']), $kept['proposal']['since'], collect($kept['worked']['rows'])->firstWhere('option.id', $one->id)['state']]);

        $reader = $this->letInto($this->userWith([P::STRATEGY_VIEW, ...self::MAY], [$this->books['ours']->id]), $this->ownBooks);
        $body = $this->actingAs($reader)->getJson($this->group("records/{$id}"))->assertOk();
        $this->assertSame([$fits, [], ['fits', 'fits'], []], [$order($body->json('data.proposal')), $body->json('data.proposal.since'), array_column($body->json('data.worked.rows'), 'state'), $body->json('data.worked.outside')]);
        $versions = $this->getJson($this->group("records/{$id}/versions"))->assertOk();
        $this->assertSame($fits, $order($versions->json('data.0.content.proposal')));
        $this->assertStringNotContainsString('Kiln', $body->getContent().$versions->getContent());
    }

    #[Test]
    public function a_proposal_says_what_stands_otherwise_since_and_what_was_not_in_it(): void
    {
        [$one, $two] = [$this->ask($this->ours, self::stated('100', 'KWD')), $this->ask($this->ownBooks, self::stated('200', 'KWD'))];
        $id = $this->comparison();
        $this->postJson($this->group("records/{$id}/state"), ['to' => 'proposed', 'version' => 1])->assertOk()->assertJsonPath('data.proposal.since', []);

        $this->tie($one, $two, 'conflicts');
        $later = $this->ask($this->ownBooks, self::stated('50', 'KWD'));
        $body = $this->getJson($this->group("records/{$id}"))->assertOk()->json('data');
        $this->assertSame([['option_id' => $two->id, 'what' => 'stands_otherwise'], ['option_id' => $later->id, 'what' => 'new']], $body['proposal']['since']);
        $this->assertSame(['fits', 'fits'], array_column($body['proposal']['order'], 'state'));
    }

    #[Test]
    public function without_a_sum_an_option_is_not_said_to_fit_into_one(): void
    {
        $this->ask($this->ours, self::stated('100', 'KWD'));
        $said = fn (array $with): string => $this->postJson($this->group('capital/laid'), ['currency' => 'KWD', ...$with])->assertOk()->json('data.rows.0.said.text');

        $this->assertSame('Nothing stands in its way. No sum was named, so whether there is enough for it is not told.', $said([]));
        $this->assertSame('It fits into what is there.', $said(['available' => '100']));
    }

    /** @param  list<int>  $ids @return array<string, mixed> */
    private function laid(array $ids): array
    {
        return $this->postJson($this->group('capital/laid'), ['currency' => 'KWD', 'available' => '1000', 'option_ids' => $ids])->assertOk()->json('data');
    }

    private function tie(StrategyCapitalOption $one, StrategyCapitalOption $other, string $kind): int
    {
        return $this->postJson($this->group('capital/ties'), ['option_id' => $one->id, 'other_option_id' => $other->id, 'kind' => $kind, 'because' => 'One building', 'language' => 'en'])->assertCreated()->json('data.id');
    }

    private function goes($company, StrategyCapitalOption $option, string $to): void
    {
        $this->postJson($this->optionsOf($company, "/{$option->id}/state"), ['to' => $to, 'version' => 2, 'because' => 'Decided'])->assertOk();
    }

    private function comparison(array $with = []): int
    {
        return $this->postJson($this->group('records/comparison'), ['name' => 'Both', 'language' => 'en', 'company_ids' => [$this->ours->id, $this->ownBooks->id], 'currency' => 'KWD', 'available' => '1000', ...$with])->assertCreated()->json('data.id');
    }

    /** @return array{0: string|null, 1: string|null} the sum the overview tells of this company, and what it says beside it */
    private function askedFor(): array
    {
        $line = collect($this->getJson($this->group('overview', $this->ours))->assertOk()->json('data.lines'))->firstWhere('key', 'group.capital_asked');
        $fact = $line['of'][0]['fact'] ?? null;

        return [$fact['figure']['metric']['value'] ?? null, $fact['why_none']['key'] ?? $line['of'][0]['why_none']['key'] ?? null];
    }
}
