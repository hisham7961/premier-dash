<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Center;

use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Center\Areas;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Navigation\PageRegistry;
use App\Domain\Strategy\Said;
use App\Models\ConnectAccount;
use App\Models\User;
use Illuminate\Container\Container;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\CountsWhatIsAsked;
use Tests\Support\EnterpriseWorld;
use Tests\TestCase;

/** What the one address both clients draw the center from says to whom. */
final class TheCenterAnswersTest extends TestCase
{
    use CountsWhatIsAsked;
    use EnterpriseWorld;
    use RefreshDatabase;

    private const array AREAS = ['tower', 'integrations', 'data', 'marketing', 'commerce', 'treasury', 'supply', 'technology', 'excellence'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        $this->openTheEnterprise();
    }

    #[Test]
    public function the_main_menu_has_one_line_of_it_and_the_nine_areas_stand_inside_with_the_tower_first(): void
    {
        $its = array_filter(PageRegistry::all(), static fn ($page): bool => str_starts_with($page->address, '/enterprise'));
        // Pages that stand inside an area come after it. The nine themselves keep their order.
        $areas = ['enterprise', ...array_map(static fn (string $one): string => 'enterprise.'.$one, array_slice(self::AREAS, 1))];
        self::assertSame($areas, array_values(array_intersect(array_keys($its), $areas)));
        self::assertSame('enterprise', array_key_first($its));
        self::assertSame(self::AREAS, array_column($this->told($this->insider)['areas'], 'key'));
        // What is led to is a page of the platform, and the workforce is one of them and no area.
        self::assertSame([], array_values(array_filter(Areas::LEADS_TO, static fn (string $id): bool => PageRegistry::find($id) === null)));
        self::assertContains('workforce', $this->told($this->insider)['leads_to']);
    }

    /** After an area was named otherwise on purpose: `WRITE_AREAS=1`, and both clients. */
    #[Test]
    public function the_web_and_the_phone_are_tried_with_the_names_of_the_areas_as_they_are_sent(): void
    {
        $file = base_path('tests/Fixtures/enterprise/areas.json');
        $sent = json_encode(array_map(static fn (array $one): array => Arr::only($one, ['key', 'title', 'about']), $this->told($this->insider)['areas']), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";

        if (getenv('WRITE_AREAS')) {
            file_put_contents($file, $sent);
        }

        self::assertStringEqualsFile($file, $sent);
    }

    #[Test]
    public function an_area_without_its_right_is_closed_and_says_which_and_one_without_a_view_is_empty(): void
    {
        // Two views and no others, whatever the areas of the center have by now.
        $only = new Container;
        $only->bind('a.view', fn (): View => $this->aView('marketing.course', 'marketing', [P::ENTERPRISE_VIEW_MARKETING]));
        $only->bind('a.closed.view', fn (): View => $this->aView('marketing.profit', 'marketing', [P::FINANCE_VIEW_PROFIT]));
        $only->tag(['a.view', 'a.closed.view'], Areas::VIEWS);
        $this->app->instance(Areas::class, new Areas($only));

        $before = array_column($this->told($this->insider)['areas'], null, 'key');
        self::assertSame(['empty', 'closed'], [$before['tower']['state'], $before['marketing']['state']]);
        self::assertSame([], $before['marketing']['views']);
        self::assertStringContainsString('marketing', mb_strtolower($before['marketing']['needs']['en']));
        self::assertNotSame($before['marketing']['needs']['en'], $before['marketing']['needs']['ar']);

        $may = $this->userWith([P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_MARKETING], [$this->books['ours']->id]);
        $after = array_column($this->told($may)['areas'], null, 'key');
        self::assertSame(['ready', null], [$after['marketing']['state'], $after['marketing']['needs']]);
        self::assertSame(['marketing.course'], array_column($after['marketing']['views'], 'key'));
        self::assertSame('closed', $after['treasury']['state']);
    }

    #[Test]
    public function each_company_says_whether_it_is_open_why_not_and_how_many_sources_it_was_given(): void
    {
        $given = $this->sources($this->ours);
        $this->sources($this->theirs);
        // Held by ours, and read for own books.
        $this->giveSource($given['ads']->account()->withoutGlobalScopes()->sole(), $this->ownBooks, 'ad_account', 'act-9');

        $mine = array_column($this->told($this->insider)['companies'], null, 'id');
        self::assertSame([
            (int) $this->ours->id => [true, 'on', 9], (int) $this->twoBooks->id => [false, 'off', null],
            (int) $this->ownBooks->id => [true, 'on', 1], (int) $this->planned->id => [false, 'off', null],
        ], array_map(static fn (array $one): array => [$one['on'], $one['state'], $one['sources']], $mine));

        $half = array_column($this->told($this->half)['companies'], null, 'id');
        self::assertSame([null, 'part_of_the_books', null], [$half[$this->twoBooks->id]['on'], $half[$this->twoBooks->id]['state'], $half[$this->twoBooks->id]['sources']]);
        self::assertSame([(int) $this->ours->id], array_column($this->told($this->ofOne)['companies'], 'id'));
        self::assertSame([(int) $this->theirs->id], array_column($this->told($this->stranger)['companies'], 'id'));
    }

    #[Test]
    public function of_the_sources_given_to_a_company_it_says_how_many_stand_behind_an_active_account(): void
    {
        foreach (ConnectAccount::STATES as $at => $state) {
            $this->giveSource($this->accountOf($this->ours, 'invented_shop_'.$at, ['state' => $state]), $this->ours, 'store', 'store-'.$at);
        }
        // Held by a company that is not in view of its own, and given to another.
        $this->giveSource($this->accountOf($this->twoBooks, 'invented_shop'), $this->ownBooks, 'store', 'held-elsewhere');
        $its = fn (): array => array_map(static fn (array $one): array => [$one['sources'], $one['sources_active']], array_column($this->told($this->insider)['companies'], null, 'id'));

        self::assertSame([9, 1], $its()[$this->ours->id]);
        self::assertSame([1, 1], $its()[$this->ownBooks->id]);
        self::assertSame([null, null], $its()[$this->twoBooks->id]);

        // The right is taken back at the account, and its source stays given.
        ConnectAccount::query()->withoutLegalEntityScope()->where('state', ConnectAccount::ACTIVE)->update(['state' => ConnectAccount::NEEDS_AUTHORITY]);
        self::assertSame([9, 0], $its()[$this->ours->id]);
    }

    #[Test]
    public function it_asks_no_more_the_more_companies_and_sources_there_are(): void
    {
        $few = count($this->statements('/api/v1/enterprise/center'));

        for ($n = 0; $n < 5; $n++) {
            $company = $this->legalEntity(null, ['name' => 'Invented '.$n, 'name_ar' => 'شركة '.$n]);
            $this->turnTheEnterprise(true, $company);
            $this->sources($company);
        }

        self::assertSame($few, count($this->statements('/api/v1/enterprise/center')));
    }

    /** @return array<string, mixed> */
    private function told(User $reader): array
    {
        return $this->actingAs($reader)->getJson('/api/v1/enterprise/center')->assertOk()->json('data');
    }

    /** @param  list<string>  $permissions */
    private function aView(string $key, string $area, array $permissions): View
    {
        return new class($key, $area, $permissions) implements View
        {
            /** @param  list<string>  $permissions */
            public function __construct(private readonly string $key, private readonly string $area, private readonly array $permissions) {}

            public function definition(): ViewDefinition
            {
                return new ViewDefinition($this->key, $this->area, Said::of('enterprise_base.areas.marketing.title'), Said::of('enterprise_base.areas.marketing.about'), $this->permissions, [], []);
            }

            public function answer(Ask $ask): Answer
            {
                return new Answer([]);
            }
        };
    }
}
