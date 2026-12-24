<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Center;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Contracts\Found;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Standing;
use App\Models\LegalEntity;
use App\Models\StrategyProfileVersion;
use App\Models\StrategySavedView;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** What stands above every page of the center: which company, what it is narrowed to, the search and the saved views. */
final class CenterViewTest extends TestCase
{
    use RefreshDatabase;
    use StrategyWorld;

    private const CENTER = '/api/v1/strategy/center/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();
    }

    #[Test]
    public function somebody_chooses_between_their_own_companies_and_is_told_which_are_closed_to_them_and_which_are_off(): void
    {
        $this->turnFor($this->ownBooks, false);
        $halfHeld = $this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id, $this->books['gulf']->id]);

        $all = $this->callAs($this->insider, 'GET', self::CENTER.'companies')->assertOk()->assertJsonPath('data.is_on', true)->json('data.companies');
        $this->assertSame([$this->ours->id, $this->twoBooks->id, $this->ownBooks->id, $this->planned->id], array_column($all, 'id'));
        $this->assertSame([true, true, false, true], array_column($all, 'is_on'));
        $this->assertSame([null, null, null, null], array_column($all, 'closed'));
        $this->assertSame([[$this->books['ours']->id], [$this->books['gulf']->id, $this->books['riyadh']->id], [], []], array_column($all, 'books'));

        $half = $this->callAs($halfHeld, 'GET', self::CENTER.'companies')->assertOk()->json('data.companies');
        $this->assertSame([[$this->ours->id, null], [$this->twoBooks->id, 'part_of_the_books']], array_map(static fn (array $one): array => [$one['id'], $one['closed']], $half));
        $this->assertSame([$this->books['gulf']->id], $half[1]['books'], 'the book they do not hold is not named by its number either');

        $this->callAs($this->userWith([], [$this->books['ours']->id]), 'GET', self::CENTER.'companies')->assertForbidden();
    }

    #[Test]
    public function a_page_can_be_narrowed_to_what_the_approved_profile_names_and_this_reader_may_see(): void
    {
        $this->assertSame([], $this->callAs($this->insider, 'GET', $this->at('choices'))->assertOk()->json('data.brand'));

        $this->unattended($this->ours, fn () => StrategyProfileVersion::make($this->ours, [
            Section::BRANDS => [
                new Statement('brand:1', ['id' => 1, 'name' => 'Rosalie', 'name_ar' => 'روزالي', 'role' => 'owner'], Standing::OWNER_STATED),
                new Statement('brand:2', ['id' => 2, 'name' => 'Not For Everybody', 'role' => 'agent'], Standing::OWNER_STATED, needs: [P::STRATEGY_VIEW_FINANCE]),
            ],
            Section::MARKETS => [new Statement('market:OM', ['country' => 'OM', 'state' => 'planned'], Standing::OWNER_STATED)],
        ], $this->owner));

        $choices = $this->callAs($this->insider, 'GET', $this->at('choices'))->assertOk()->json('data');
        $this->assertSame([['value' => 'brand:1', 'name' => 'Rosalie', 'name_ar' => 'روزالي']], $choices['brand']);
        $this->assertSame([['market:OM', 'OM', true]], array_map(static fn (array $one): array => [$one['value'], $one['country'], $one['is_planned']], $choices['market']));
        $this->assertSame([], $this->callAs($this->insider, 'GET', $this->at('choices', $this->twoBooks))->assertOk()->json('data.brand'));
    }

    #[Test]
    public function the_search_asks_every_part_about_the_company_in_view_and_groups_what_they_find(): void
    {
        $part = new class implements IsFoundBySearch
        {
            public function find(LegalEntity $company, User $reader, string $words, int $limit): array
            {
                return [new Found('invented_kind', 3, $company->name.' '.$words, '/strategy/invented/3?entity='.$company->id)];
            }
        };
        $this->app->instance('invented-part', $part);
        $this->app->tag(['invented-part'], IsFoundBySearch::class);

        $groups = $this->callAs($this->insider, 'GET', $this->at('search').'?q=harbour')->assertOk()->json('data.groups');
        $mine = array_values(array_filter($groups, static fn (array $group): bool => $group['type'] === 'invented_kind'));
        $this->assertSame('Records of the center', $mine[0]['label']);
        $this->assertSame(['Rosalie Trading harbour', '/strategy/invented/3?entity='.$this->ours->id], [$mine[0]['results'][0]['title'], $mine[0]['results'][0]['to']]);

        $this->callAs($this->insider, 'GET', $this->at('search').'?q=h')->assertUnprocessable();
        $this->callAs($this->insider, 'GET', $this->at('search', $this->theirs).'?q=h')->assertNotFound();
    }

    #[Test]
    public function a_saved_view_is_its_owners_and_belongs_to_one_company(): void
    {
        $view = ['name' => 'Oman', 'page' => 'strategy.settings', 'view' => ['country' => 'OM', 'range' => 'this_year']];
        $colleague = $this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]);

        $made = $this->callAs($this->insider, 'POST', $this->at('views'), $view)->assertCreated()->json('data');
        $this->assertSame(['country' => 'OM', 'range' => 'this_year'], $made['view']);
        $this->callAs($this->insider, 'POST', $this->at('views'), $view)->assertUnprocessable()->assertJsonPath('message', 'A view of this company has that name already. Choose another name.');
        $this->callAs($this->insider, 'POST', $this->at('views', $this->twoBooks), $view)->assertCreated();
        $this->callAs($this->insider, 'POST', $this->at('views', $this->theirs), [])->assertNotFound();

        $this->assertSame([], $this->callAs($colleague, 'GET', $this->at('views'))->assertOk()->json('data'));
        $this->callAs($colleague, 'DELETE', $this->at('views/'.$made['id']))->assertNotFound();
        $this->callAs($this->insider, 'DELETE', $this->at('views/'.$made['id'], $this->twoBooks))->assertNotFound();
        $this->assertSame(['Oman'], array_column($this->callAs($this->insider, 'GET', $this->at('views'))->json('data'), 'name'));

        $this->callAs($this->insider, 'DELETE', $this->at('views/'.$made['id']))->assertNoContent();
        $this->assertSame([$this->twoBooks->id], StrategySavedView::query()->withoutLegalEntityScope()->pluck('legal_entity_id')->all());
    }

    #[Test]
    public function a_view_holds_a_page_of_the_center_and_the_filters_it_knows_and_nothing_else(): void
    {
        foreach ([
            ['page' => 'sales', 'view' => []],
            ['page' => 'strategy.nowhere', 'view' => []],
            ['page' => 'strategy.settings', 'view' => ['entities' => '7,8']],
            ['page' => 'strategy.settings', 'view' => ['brand' => ['a', 'b']]],
        ] as $wrong) {
            $this->callAs($this->insider, 'POST', $this->at('views'), ['name' => 'Wrong', ...$wrong])->assertUnprocessable();
        }
    }

    #[Test]
    public function what_each_permission_lets_somebody_do_is_told_to_whoever_administers_the_center(): void
    {
        $this->callAs($this->insider, 'GET', self::CENTER.'settings')->assertForbidden();

        $told = $this->callAs($this->owner, 'GET', self::CENTER.'settings')->assertOk()->json('data.permissions');
        $this->assertContains(P::STRATEGY_APPROVE, array_column($told, 'key'));
        $this->assertSame([], array_filter($told, static fn (array $one): bool => $one['does'] === '' || $one['does_ar'] === ''));
    }

    private function at(string $path, ?LegalEntity $company = null): string
    {
        return '/api/v1/strategy/companies/'.($company ?? $this->ours)->id.'/'.$path;
    }
}
