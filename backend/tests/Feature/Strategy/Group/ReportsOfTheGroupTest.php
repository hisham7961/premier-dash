<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Group;

use App\Domain\Access\Permissions as P;
use App\Models\AppSetting;
use App\Models\ConsolidationRun;
use App\Models\LegalEntity;
use App\Models\StrategyCompany;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ConsolidatesAGroup;
use Tests\Support\LinksALegalEntity;
use Tests\TestCase;

/** What several companies come to together: said by a finished report of a group, and by nothing else. */
final class ReportsOfTheGroupTest extends TestCase
{
    use ConsolidatesAGroup;
    use LinksALegalEntity;
    use RefreshDatabase;

    /** @var array<string, LegalEntity> */
    private array $entities;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openAGroup();
        $this->tradeForAQuarter();
        $this->approveTheBasis();
        $this->entities = [
            'head' => $this->legalEntity($this->head, ['name' => 'Head']), 'dollars' => $this->legalEntity($this->dollars, ['name' => 'Dollars']), 'riyals' => $this->legalEntity($this->riyals, ['name' => 'Riyals']),
        ];
        AppSetting::set('strategy.center', ['on' => true, 'since' => now()->toIso8601String(), 'by' => null, 'reason' => null], 'strategy');

        foreach ($this->entities as $one) {
            StrategyCompany::query()->withoutLegalEntityScope()->create(['legal_entity_id' => $one->id, 'is_on' => true, 'turned_at' => now()]);
        }
    }

    #[Test]
    public function a_finished_report_adds_and_says_what_kind_it_is_and_which_companies_are_in_it(): void
    {
        $formal = $this->report();
        $this->report(ConsolidationRun::COMBINED);
        $body = $this->reports($this->reader([$this->head, $this->dollars, $this->riyals]))->assertOk()->json('data');

        $this->assertSame('told', $body['state']);
        $said = collect($body['reports'])->keyBy('kind.code');
        $this->assertCount(2, $said);
        $one = collect($body['reports'])->firstWhere('id', $formal->id);
        $this->assertEqualsCanonicalizing(array_map(static fn (LegalEntity $its): int => (int) $its->id, array_values($this->entities)), $one['company_ids']);
        $this->assertStringContainsString('accounting standard', $one['said']['text']);
        $this->assertSame([], [...$one['in_part_ids'], ...$one['not_in_it_ids']]);
        $this->assertNotEmpty($one['totals']);
    }

    #[Test]
    public function a_report_that_holds_another_company_is_not_there_and_does_not_hint_at_it(): void
    {
        $this->report();
        $body = $this->reports($this->reader([$this->head, $this->dollars]))->assertOk();
        $this->assertSame(['no_report', []], [$body->json('data.state'), $body->json('data.reports')]);
        $this->assertStringNotContainsString('Riyals', $body->getContent());

        // The same for whoever may see all three and looks at two of them.
        $two = $this->actingAs($this->reader([$this->head, $this->dollars, $this->riyals]))->getJson('/api/v1/strategy/group/reports?entities='.$this->entities['head']->id.','.$this->entities['dollars']->id)->assertOk();
        $this->assertSame('no_report', $two->json('data.state'));
    }

    #[Test]
    public function combining_companies_elsewhere_does_not_open_a_report_of_the_group(): void
    {
        $this->report();
        $body = $this->reports($this->reader([$this->head, $this->dollars, $this->riyals], [P::FINANCE_VIEW_CONSOLIDATION]))->assertOk();
        $this->assertSame(['not_permitted', []], [$body->json('data.state'), $body->json('data.reports')]);
        $this->assertNotEmpty($body->json('data.needs'));
    }

    /** @param  list<string>  $without */
    private function reader(array $companies, array $without = []): User
    {
        return $this->userWith(array_values(array_diff([P::STRATEGY_VIEW, P::STRATEGY_VIEW_PORTFOLIO, P::REPORTS_VIEW_COMBINED, P::STRATEGY_VIEW_FINANCE, ...self::READS], $without)), array_map(static fn ($one): int => (int) $one->id, $companies));
    }

    private function reports(User $reader)
    {
        return $this->actingAs($reader)->getJson('/api/v1/strategy/group/reports?entities=all');
    }
}
