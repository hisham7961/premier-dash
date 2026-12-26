<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Support\AWrittenView;
use Tests\Support\EnterpriseWorld;
use Tests\TestCase;

/** What a page says of itself before anybody believes it, which rows it stands on, and for how long it is kept. */
final class HowAViewStandsTest extends TestCase
{
    use EnterpriseWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-26 09:00:00');
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_COMMERCE]);
    }

    #[Test]
    public function a_page_with_a_part_of_which_no_figure_is_known_is_not_told_as_whole(): void
    {
        $none = Metric::unavailable('not_synced');
        $known = Metric::ok(Money::of('12.500', 'KWD'));

        foreach (['one' => [[$none, $none], 'partial'], 'two' => [[$none, $known], 'ready'], 'three' => [[$known], 'ready']] as $name => [$figures, $state]) {
            AWrittenView::named($name, static fn (Ask $ask): Answer => Building::for($ask)->add(self::title('at_a_glance'), static fn (): Figures => self::tiles(...$figures))->answer());
            $this->assertSame($state, $this->told('tower.'.$name)['state'], $name);
        }

        // What it was before says nothing of what it is.
        AWrittenView::named('before', static fn (Ask $ask): Answer => Building::for($ask)->add(self::title('at_a_glance'), static fn (): Figures => new Figures('at_a_glance', self::title('at_a_glance'), [new Tile('a', self::title('name'), $none, $known)]))->answer());
        $this->assertSame('partial', $this->told('tower.before')['state']);
    }

    #[Test]
    public function a_page_of_which_nothing_is_open_to_its_reader_says_that_and_names_each_part(): void
    {
        $fails = false;
        AWrittenView::named('closed_parts', static function (Ask $ask) use (&$fails): Answer {
            return Building::for($ask)
                ->add(self::title('at_a_glance'), static fn (): ?Figures => $fails ? throw new RuntimeException('x') : null)
                ->block('margin', self::title('table'), static fn (): Figures => self::tiles(Metric::ok(1)), P::FINANCE_VIEW_PROFIT)->answer();
        });

        $told = $this->told('tower.closed_parts');
        $this->assertSame(['withheld', [], ['margin']], [$told['state'], $told['blocks'], array_column($told['withheld'], 'block')]);
        $this->assertSame('ready', $this->actingAs($this->owner)->getJson('/api/v1/enterprise/views/tower.closed_parts?companies='.$this->ours->id)->json('data.state'));

        // A part that failed is known by its key as well, and is another thing than one that is closed.
        $fails = true;
        $this->travel(11)->minutes();
        $told = $this->told('tower.closed_parts');
        $this->assertSame(['partial', ['at_a_glance']], [$told['state'], array_column($told['gaps'], 'block')]);
    }

    #[Test]
    public function asked_for_the_silent_sources_alone_a_page_does_not_say_that_nothing_is_connected(): void
    {
        $sources = $this->sources($this->ours);
        $this->assertSame('unavailable', $this->told(with: ['state' => 'never'])['state'], 'not one of them has answered');

        $this->answered($sources['store']);
        $told = $this->told(with: ['state' => 'never']);
        $this->assertSame(['partial', count($sources) - 1], [$told['state'], $told['blocks'][1]['all']]);
        $this->assertSame('ready', $this->told(with: ['state' => 'answers'])['state']);
        $this->assertSame('empty', $this->told(with: ['search' => 'nothing is called this'])['state']);
    }

    #[Test]
    public function rows_past_the_last_page_are_answered_with_the_last_page_there_is(): void
    {
        $this->sources($this->ours);
        $told = $this->told(with: ['page' => 9]);
        $this->assertSame([1, 1, 1, $told['blocks'][1]['all']], [$told['asked']['page'], $told['blocks'][1]['page'], $told['blocks'][1]['pages'], count($told['blocks'][1]['rows'])]);

        // Of two tables the longer one is followed, and the other ended before: that is not told as nothing there.
        $rows = static fn (string $key, int $all): Closure => static fn (Ask $ask): Table => new Table($key, self::title($key), [new Column('name', self::title('name'))], array_map(
            static fn (int $nth): array => ['key' => (string) $nth, 'cells' => ['name' => 'An invented row '.$nth], 'link' => null, 'tone' => null],
            array_slice(range(1, $all), ($ask->page - 1) * $ask->size, $ask->size),
        ), $ask->page, (int) ceil($all / $ask->size), $all);
        AWrittenView::named('two_tables', static fn (Ask $ask): Answer => Building::for($ask)
            ->add(self::title('seen'), static fn (): Table => $rows('seen', 12)($ask))->add(self::title('stands'), static fn (): Table => $rows('stands', 4)($ask))->answer());
        $told = $this->told('tower.two_tables', ['page' => 7, 'size' => 10]);
        $this->assertSame(['ready', 2, [2, 0]], [$told['state'], $told['asked']['page'], array_map(static fn (array $one): int => count($one['rows']), $told['blocks'])]);
    }

    #[Test]
    public function sources_that_move_in_one_second_each_move_the_kept_page(): void
    {
        $sources = $this->sources($this->ours);
        $answering = fn (): int => $this->told()['blocks'][0]['tiles'][0]['value']['value'];

        $this->answered($sources['store']);
        $first = $answering();
        $this->answered($sources['ads']);
        $this->assertSame($first + 1, $answering());

        ConnectAccount::query()->withoutGlobalScopes()->whereKey($sources['store']->connect_account_id)->update(['failing_since' => now(), 'failing_why' => 'no_answer']);
        $this->assertSame(1, $answering(), 'every source of that account stands still, and the other one answers');
    }

    private static function tiles(Metric ...$figures): Figures
    {
        return new Figures('at_a_glance', self::title('at_a_glance'), array_map(static fn (Metric $one, int $at): Tile => new Tile('t'.$at, self::title('name'), $one), $figures, array_keys($figures)));
    }

    private static function title(string $of): Said
    {
        return Said::of('enterprise_ground.sources_today.'.$of);
    }

    private function answered(ConnectSource $source): void
    {
        ConnectAccount::query()->withoutGlobalScopes()->findOrFail($source->connect_account_id)->forceFill(['answered_at' => now()])->save();
    }

    /**
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private function told(string $view = 'integrations.sources_today', array $with = []): array
    {
        return $this->actingAs($this->insider)->getJson('/api/v1/enterprise/views/'.$view.'?'.http_build_query($with + ['companies' => $this->ours->id]))->assertOk()->json('data');
    }
}
