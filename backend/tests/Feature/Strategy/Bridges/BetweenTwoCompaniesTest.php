<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Bridges;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\User;
use App\Providers\Strategy\BridgesProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsAgreements;
use Tests\TestCase;

/** What the center is told of dealings between two companies of the group. Everything is invented. */
final class BetweenTwoCompaniesTest extends TestCase
{
    use HoldsAgreements;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(BridgesProvider::class);
    }

    #[Test]
    public function two_companies_nobody_recorded_anything_of_are_not_researched(): void
    {
        $this->startWithTwoEntities();
        $standing = $this->askedBy($this->both);

        $this->assertSame(LegalStanding::NOT_RESEARCHED, $standing->state);
        $this->assertSame(['strategy_bridges.between.not_linked'], $this->keys($standing));
    }

    #[Test]
    public function an_agreement_is_told_with_its_sides_its_days_and_where_it_is_kept(): void
    {
        $this->startWithAgreements();
        $agreement = $this->agree(CrossBorderVocabulary::LOAN);
        $standing = $this->askedBy($this->both);
        $said = collect($standing->conditions)->first(static fn (Said $one): bool => $one->key === 'strategy_bridges.between.agreed');

        $this->assertSame(LegalStanding::PARTLY_KNOWN, $standing->state);
        $this->assertStringContainsString('Loan, recorded by '.$this->entity->displayName().' with Synthetic Sister, since 1 January 2026.', (string) $said?->in('en'));
        $this->assertStringContainsString('قرض', (string) $said?->in('ar'));
        $this->assertSame([['agreement', $agreement]], array_map(static fn ($one): array => [$one->type, $one->id], $standing->references));
        $this->assertNotNull($standing->references[0]->link);

        // The two may be asked for in either order.
        $this->assertEquals($this->keys($standing), $this->keys($this->askedBy($this->both, $this->sister, $this->entity)));
    }

    #[Test]
    public function an_agreement_that_ended_is_no_agreement_and_leaves_it_open(): void
    {
        $this->startWithAgreements();
        $this->agree(CrossBorderVocabulary::LOAN, ['effective_to' => '2026-03-31']);
        $keys = $this->keys($this->askedBy($this->both));

        $this->assertContains('strategy_bridges.between.ended', $keys);
        $this->assertNotContains('strategy_bridges.between.agreed_until', $keys);
    }

    #[Test]
    public function a_price_file_nobody_approved_is_told_as_a_draft(): void
    {
        $this->startWithAgreements();
        $this->sale('1000');
        $this->ask($this->both, 'POST', "entities/{$this->entity->id}/transfer-pricing", [
            'related_party_id' => $this->party, 'category' => 'goods', 'period_from' => '2026-11-01', 'period_to' => '2026-11-30',
            'method' => 'cost_plus', 'method_reason' => 'The other side adds nothing of its own.', 'tested_party' => 'theirs',
            'benchmark_source' => 'An invented study of invented companies.', 'range_unit' => 'percent', 'range_low' => '4', 'range_high' => '8.5',
            'tested_result' => '6', 'conclusion' => 'The margin is inside the range.',
        ])->assertCreated();
        $standing = $this->askedBy($this->both);

        $this->assertContains('strategy_bridges.between.price_waits', $this->keys($standing));
        $this->assertSame('transfer_price', $standing->references[0]->type);
    }

    #[Test]
    public function a_link_that_was_approved_leaves_nothing_said_about_it(): void
    {
        $this->startWithAgreements();
        $this->linkTheTwo();

        $this->assertNotContains('strategy_bridges.between.not_linked', $this->keys($this->askedBy($this->both)));
    }

    #[Test]
    public function whoever_holds_one_of_the_two_learns_nothing_nor_does_work_nobody_attends(): void
    {
        $this->startWithAgreements();
        $this->agree(CrossBorderVocabulary::LOAN);

        foreach ([[[$this->company], []], [[$this->otherCompany], []], [[$this->company, $this->otherCompany], [Permissions::LEGAL_VIEW]]] as [$companies, $without]) {
            $standing = $this->askedBy($this->holderOf($companies, $without));
            $this->assertSame(LegalStanding::NOT_PERMITTED, $standing->state);
            $this->assertSame([[], [], [], []], [$standing->blockers, $standing->conditions, $standing->costs, $standing->references]);
        }

        $unattended = app(CompanyContext::class)->runOver([(int) $this->company->id], fn () => app(LegalEntityContext::class)->runOnly(
            (int) $this->entity->id, fn (): LegalStanding => app(ReadsTheLaw::class)->between($this->entity, $this->sister),
        ));
        $this->assertSame(LegalStanding::NOT_PERMITTED, $unattended->state);
    }

    #[Test]
    public function two_companies_asked_for_together_are_read_and_no_third_and_the_page_stands_where_it_stood(): void
    {
        $this->startWithTwoEntities();
        $third = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => 'Synthetic Third', 'country_code' => 'KW']);
        DB::table('user_legal_entity_access')->insert([
            'user_id' => $this->both->id, 'legal_entity_id' => $third->id, 'granted_by' => $this->both->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($this->both);
        $scope = app(LegalEntityContext::class);
        app(CompanyContext::class)->resolve($this->both, [(int) $this->company->id]);
        $scope->resolve($this->both, [(int) $this->entity->id]);
        $asked = [(int) $this->entity->id, (int) $this->sister->id];

        $this->assertEqualsCanonicalizing($asked, $scope->runOverThese($this->both, $asked, $scope->ids(...)));
        $this->assertSame([[(int) $this->entity->id], [(int) $this->company->id]], [$scope->ids(), app(CompanyContext::class)->ids()]);
        $this->assertContains((int) $third->id, $scope->runOverGranted($this->both, $scope->ids(...)));

        // One the reader was not given is left out, and never becomes another one they were given.
        $half = $this->holderOf([$this->company]);
        $this->assertSame([], $scope->runOverThese($half, [(int) $this->sister->id], $scope->ids(...)));
        $this->assertSame([], $scope->runOverThese($half, [(int) $this->sister->id], app(CompanyContext::class)->ids(...)));
    }

    private function askedBy(User $reader, ?LegalEntity $one = null, ?LegalEntity $other = null): LegalStanding
    {
        $this->actingAs($reader);
        app(CompanyContext::class)->resolve($reader);
        app(LegalEntityContext::class)->resolveAll($reader);
        $first = $one ?? $this->entity;

        // The page the question comes from stands on one of the two.
        return app(LegalEntityContext::class)->runOnly((int) $first->id, fn (): LegalStanding => app(ReadsTheLaw::class)->between($first, $other ?? $this->sister));
    }

    /** @return list<string> */
    private function keys(LegalStanding $standing): array
    {
        $keys = array_map(static fn (Said $one): string => $one->key, $standing->conditions);
        sort($keys);

        return $keys;
    }
}
