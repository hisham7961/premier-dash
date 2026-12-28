<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Views;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Business\Profiles\BusinessProfile;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Models\ConnectSource;
use App\Models\Permission;
use App\Models\StrategyBrand;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\AWrittenView;
use Tests\Support\EnterpriseWorld;
use Tests\Support\InventedBlocks;
use Tests\TestCase;

/** One way to a view: who may ask it, for whom, with which words, and how long its answer stands. */
final class AViewIsAskedTest extends TestCase
{
    use EnterpriseWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_COMMERCE, P::REPORTS_EXPORT]);
    }

    #[Test]
    public function a_view_tells_its_answer_with_its_question(): void
    {
        $this->sources($this->ours);
        $told = $this->look('integrations.sources_today')->assertOk()->json('data');

        $this->assertSame(['view', 'asked', 'choices', 'state', 'blocks', 'coverage', 'gaps', 'withheld', 'as_of', 'method'], array_keys($told));
        $this->assertSame([['id' => $this->ours->id, 'name' => $this->ours->displayName('en'), 'name_ar' => $this->ours->displayName('ar')]], $told['asked']['companies']);
        $this->assertSame(['figures', 'table', 'trust'], array_column($told['blocks'], 'kind'));
        $this->assertSame('unavailable', $told['state'], 'nothing has answered yet');
        $this->assertContains('invented_shop', array_column($told['choices']['provider'], 'value'));
        $this->assertContains('KWD', array_column($told['choices']['currency'], 'value'));
    }

    #[Test]
    public function what_a_view_does_not_know_is_refused_and_named(): void
    {
        foreach ([
            ['colour' => 'blue'], ['brand' => 3], ['range' => 'someday'], ['range' => 'custom', 'start' => '2026-13-01', 'end' => '2026-01-01'], ['start' => '2026-02-02', 'end' => '2026-02-01'],
            ['start' => '2001-01-01', 'end' => '2026-01-01'], ['against' => 'the_future'], ['currency' => 'ABC'], ['tax_basis' => 'some'], ['page' => 0], ['size' => 1000], ['sort' => 'colour'], ['state' => 'happy'],
            ['search' => str_repeat('a', 101)], ['search' => ['a']],
        ] as $wrong) {
            $answer = $this->look('integrations.sources_today', $wrong)->assertStatus(422);
            $this->assertNotSame([], array_intersect(array_keys($answer->json('errors')), array_keys($wrong + ['end' => 1])), json_encode($wrong));
        }

        $this->look('integrations.sources_today', ['sort' => '-seen', 'size' => 10, 'currency' => 'kwd', 'against' => 'last_year', 'search' => ' in  vented '])->assertOk()->assertJsonPath('data.asked.only.search', 'in vented')->assertJsonPath('data.asked.currency', 'KWD');
    }

    #[Test]
    public function a_brand_a_source_and_a_project_of_another_company_are_not_there(): void
    {
        AWrittenView::named('narrowed', static fn (): Answer => new Answer([]), ['filters' => [Filter::BRAND, Filter::SOURCE, Filter::PROJECT, Filter::CHANNEL, Filter::PROVIDER]]);
        [$ours, $theirs] = [$this->sources($this->ours), $this->sources($this->theirs)];
        $brand = fn (object $company): StrategyBrand => StrategyBrand::query()->withoutGlobalScopes()->create(['legal_entity_id' => $company->id, 'name' => 'Invented', 'name_ar' => null, 'folded' => 'invented', 'origin' => 'stated']);
        [$our, $their] = [$brand($this->ours), $brand($this->theirs)];

        foreach (['brand' => [$our, $their], 'source' => [$ours['store'], $theirs['store']], 'channel' => [$ours['store'], $theirs['store']], 'project' => [$ours['project'], $theirs['project']]] as $filter => [$own, $foreign]) {
            $this->look('tower.narrowed', [$filter => $own->id])->assertOk()->assertJsonPath('data.asked.only.'.$filter, $own->id);
            $refused = $this->look('tower.narrowed', [$filter => $foreign->id])->assertNotFound()->json();
            $this->assertSame($refused, $this->look('tower.narrowed', [$filter => 987654])->assertNotFound()->json(), 'somebody else has it, and nobody has it, are told alike');
        }

        // One of another kind is no project, and what was only seen in an account is nobody's yet.
        $this->look('tower.narrowed', ['project' => $ours['store']->id])->assertNotFound();
        ConnectSource::query()->withoutGlobalScopes()->whereKey($ours['store']->id)->update(['state' => ConnectSource::FOUND, 'given_at' => null, 'given_by' => null]);
        $this->look('tower.narrowed', ['source' => $ours['store']->id])->assertNotFound();
    }

    #[Test]
    public function two_companies_need_the_right_to_see_them_together_and_a_view_that_takes_several(): void
    {
        AWrittenView::named('of_one', static fn (): Answer => new Answer([]), ['takesSeveral' => false]);
        $both = ['companies' => $this->ours->id.','.$this->ownBooks->id];
        $this->look('integrations.sources_today', $both)->assertOk()->assertJsonCount(2, 'data.asked.companies');
        $this->look('tower.of_one', $both)->assertStatus(422)->assertJsonValidationErrorFor('companies');

        $this->turnTheEnterprise(false, $this->ownBooks);
        $this->look('integrations.sources_today', $both)->assertOk()->assertJsonPath('data.asked.left_out.0.id', $this->ownBooks->id)->assertJsonPath('data.asked.left_out.0.why', 'off')
            ->assertJsonStructure(['data' => ['asked' => ['left_out' => [array_keys(InventedBlocks::all()['said']->asked['left_out'][0])]]]]);

        $this->turnTheEnterprise(true, $this->ownBooks);
        $this->insider = $this->takeAway($this->insider, P::REPORTS_VIEW_COMBINED);
        $this->look('integrations.sources_today', $both)->assertForbidden();
        $this->look('integrations.sources_today')->assertOk();
    }

    #[Test]
    public function what_a_reader_may_not_see_is_named_and_not_worked_out(): void
    {
        $asked = 0;
        AWrittenView::named('withheld', static fn (Ask $ask): Answer => Building::for($ask)
            ->add(self::title('at_a_glance'), static fn (): Figures => self::figures(1))
            ->add(self::title('table'), static function () use (&$asked): Figures {
                $asked++;

                return self::figures(2);
            }, P::FINANCE_VIEW_PROFIT)->answer());

        $told = $this->look('tower.withheld')->assertOk()->json('data');
        $this->assertSame([1, 0, 'The sources', 'table'], [count($told['blocks']), $asked, $told['withheld'][0]['text'], $told['withheld'][0]['block']]);
        $this->assertCount(2, $this->look('tower.withheld', as: $this->owner)->json('data.blocks'));
        $this->look('integrations.sources_today', as: $this->stranger)->assertNotFound();

        AWrittenView::named('closed', static fn (): Answer => new Answer([]), ['area' => 'treasury', 'key' => 'treasury.closed']);
        $this->look('treasury.closed')->assertForbidden()->assertJsonPath('message_ar', MissingPermission::of(P::ENTERPRISE_VIEW_TREASURY)->arabic);
        $this->look('tower.no_such')->assertNotFound();
        $this->assertNotContains('treasury.closed', array_column($this->offered()['views'], 'key'));
    }

    #[Test]
    public function a_block_that_throws_harms_itself_and_a_view_that_throws_harms_its_page(): void
    {
        $fails = true;
        $harmed = AWrittenView::named('harmed', static function (Ask $ask) use (&$fails): Answer {
            return Building::for($ask)->add(self::title('at_a_glance'), static fn (): Figures => self::figures(1))
                ->add(self::title('table'), static fn (): Figures => $fails ? throw new RuntimeException('The secret amount is 9,731.') : self::figures(2))->answer();
        });
        $told = $this->look('tower.harmed')->assertOk();
        $told->assertJsonPath('data.state', 'partial')->assertJsonCount(1, 'data.blocks')->assertJsonPath('data.gaps.0.text', '“The sources” could not be worked out just now. The rest of the page stands.');
        $this->assertStringNotContainsString('9,731', $told->content());

        // It was not kept: whoever asks next has the whole of it.
        $fails = false;
        $this->look('tower.harmed')->assertJsonPath('data.state', 'ready')->assertJsonCount(2, 'data.blocks');
        $this->look('tower.harmed');
        $this->assertSame(2, $harmed->workedOut);

        AWrittenView::named('broken', static fn (): Answer => throw new RuntimeException('The secret amount is 9,731.'));
        $broken = $this->look('tower.broken')->assertStatus(500)->assertJsonPath('error', 'view_failed');
        $this->assertStringNotContainsString('9,731', $broken->content());
        $this->look('tower.harmed')->assertOk();
        $this->assertContains('tower.broken', array_column($this->offered()['views'], 'key'));
    }

    #[Test]
    public function an_answer_is_kept_until_something_it_rests_on_moves(): void
    {
        $view = AWrittenView::named('kept', static fn (): Answer => new Answer([self::figures(1)], coverage: [new Covered(1, 'connect', null, self::title('table'), Covered::COMPLETE, seenAt: now()->toImmutable())]), ['filters' => [Filter::SOURCE], 'datasets' => ['orders']]);
        $source = $this->sources($this->ours)['store'];
        $again = function (string $why, bool $isAnother = true, array $with = [], ?User $as = null) use ($view): void {
            $before = $view->workedOut;
            $this->look('tower.kept', $with, $as)->assertOk()->assertJsonPath('data.state', 'ready');
            $this->assertSame($isAnother ? 1 : 0, $view->workedOut - $before, $why);
        };

        $again('the first time');
        $again('nothing moved', false);
        $again('another reader with the same rights', as: $this->ofOne);
        $again('other days', with: ['range' => 'last_7_days']);
        $again('one source', with: ['source' => $source->id]);
        $again('the same as at first', false);

        $this->travel(1)->minutes();
        $source->account()->withoutGlobalScopes()->first()->forceFill(['answered_at' => now()])->save();
        $again('a source answered again');
        $again('and nothing since', false);

        $order = ['key' => '1', 'seen_at' => '2026-03-02T10:00:00Z', 'number' => self::SAME_ORDER, 'placed_at' => '2026-03-02T09:00:00Z', 'state' => 'placed', 'currency' => 'KWD', 'goods' => '10', 'total' => '10', 'children' => ['order_lines' => [['key' => 'a', 'sku' => 'ABC', 'quantity' => 2, 'unit_price' => '5', 'total' => '10']]]];
        $this->takeIn($source, 'orders', [$order]);
        $again('the shop told of an order');
        $this->takeIn($source, 'orders', [$order]);
        $again('it told the same again', false);
        $this->takeIn($source, 'orders', [[...$order, 'seen_at' => '2026-03-02T11:00:00Z', 'state' => 'confirmed']]);
        $again('the order is another one, taken in at the same moment');

        $this->inCompany($this->ours, $this->owner, fn () => app(AuditLogger::class)->log('enterprise.invented_decision', $this->ours));
        $again('a person decided something');
        KpiCacheVersion::bump();
        $again('something in Odoo is another one');
        $this->insider = $this->takeAway($this->insider, P::REPORTS_EXPORT);
        $again('the reader has other rights');
        $this->travelTo(now()->addDay()->startOfDay()->addHours(9));
        $again('it is another day');
        $again('and nothing since', false);
        Cache::flush();
        $again('it is gone from where it is kept');
    }

    #[Test]
    public function the_kind_of_business_decides_what_is_offered_and_never_what_may_be_seen(): void
    {
        AWrittenView::named('for_shops', static fn (): Answer => new Answer([self::figures(1)]), ['fits' => ['retail']]);
        AWrittenView::named('for_makers', static fn (): Answer => new Answer([self::figures(1)]), ['fits' => ['software']]);
        $this->assertSame([], array_filter($this->offered()['views'], static fn (array $one): bool => ! $one['fits']), 'nobody has told what this company does');

        BusinessProfile::set($this->books['ours']->fresh(), ['retail'], $this->owner);
        $offered = array_column($this->offered()['views'], 'fits', 'key');
        $this->assertSame([true, false], [$offered['tower.for_shops'], $offered['tower.for_makers']]);
        $this->assertSame('tower.for_makers', array_key_last($offered), 'what does not fit stands last');
        $this->look('tower.for_makers')->assertOk()->assertJsonCount(1, 'data.blocks');
    }

    private static function title(string $what): Said
    {
        return Said::of('enterprise_ground.sources_today.'.$what);
    }

    private static function figures(int $value): Figures
    {
        return new Figures('figures', self::title('at_a_glance'), [new Tile('one', self::title('name'), Metric::ok(Money::of((string) $value, 'KWD')))]);
    }

    /** @return array<string, mixed> */
    private function offered(): array
    {
        return $this->actingAs($this->insider)->getJson('/api/v1/enterprise/views?companies='.$this->ours->id)->assertOk()->json('data');
    }

    /** @param  array<string, mixed>  $with */
    private function look(string $view, array $with = [], ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->insider)->getJson('/api/v1/enterprise/views/'.$view.'?'.http_build_query($with + ['companies' => $this->ours->id]));
    }

    private function takeAway(User $person, string $permission): User
    {
        $person->permissionOverrides()->syncWithoutDetaching([Permission::query()->where('key', $permission)->value('id') => ['granted' => false]]);

        return $person->fresh(['companies', 'permissionOverrides']);
    }
}
