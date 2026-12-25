<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Group;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Legal\RecordPage;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Group\GroupInTheCenter;
use App\Models\LegalEntity;
use App\Models\StrategyCapitalOption;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WeighsCapital;
use Tests\TestCase;

/** What the center tells of the capital a company asks for, and to whom. */
final class CapitalOnTheSurfacesTest extends TestCase
{
    use RefreshDatabase;
    use WeighsCapital;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-10 09:00:00');
        $this->openTheStrategy(self::MAY);
    }

    #[Test]
    public function what_is_asked_for_is_told_to_whoever_may_see_figures_and_to_nobody_else(): void
    {
        $id = $this->ask($this->ours, self::planned())->id;
        $this->ask($this->ours, self::stated('500', 'KWD'));

        $told = $this->tells($this->ours, $this->insider);
        $this->assertSame([2, 'plain'], [$told['cards'][0]->count, $told['cards'][0]->state]);
        $this->assertSame([[$id, '2026-07-10', '2026-09-01', true]], [[$told['waits'][0]->recordId, $told['waits'][0]->since, $told['waits'][0]->dueOn, $told['waits'][0]->isTheirs]]);
        $this->assertSame('/strategy/capital-options/'.$id, $told['found'][1]->link);
        $this->assertSame("/strategy/capital-options/{$id}?entity={$this->ours->id}", RecordPage::about(StrategyCapitalOption::query()->withoutGlobalScopes()->findOrFail($id)));
        $this->assertCount(2, $told['brief']->facts);
        $this->assertSame([P::STRATEGY_VIEW_FINANCE], $told['brief']->facts[0]->needs);
        // 1,000 and 500 in one currency.
        $this->assertSame(['2', '1500.000'], [$told['row']->facts[0]->value, $told['row']->facts[1]->figure->metric->decimal()]);

        $reader = $this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]);
        $told = $this->tells($this->ours, $reader);
        $this->assertSame([[], [], [], null, [], true], [$told['cards'], $told['waits'], $told['found'], $told['brief'], $told['row']->facts, $told['row']->withheld]);
        // The same is said of a company that asks for nothing, so it is no answer to whether it does.
        $this->assertTrue($this->tells($this->ownBooks, $this->letInto($reader, $this->ownBooks))['row']->withheld);
    }

    #[Test]
    public function options_in_two_currencies_are_counted_and_not_added(): void
    {
        $this->ask($this->ours, self::stated('500', 'KWD'));
        $this->ask($this->ours, self::stated('500', 'USD'));
        [$count, $sum] = $this->tells($this->ours, $this->insider)['row']->facts;

        $this->assertSame(['2', null], [$count->value, $sum->figure]);
        $this->assertSame('The options are in several currencies, so they are not added here.', $sum->whyNone->in('en'));
        $this->assertSame('No option for capital is asked for.', $this->tells($this->ownBooks, $this->insider)['row']->facts[1]->whyNone->in('en'));
    }

    /** @return array<string, mixed> */
    private function tells(LegalEntity $company, User $reader): array
    {
        return $this->readingAs($reader, function () use ($company, $reader): array {
            $its = app(GroupInTheCenter::class);
            $who = $this->known($company);
            $days = DateRange::of('2026-07-01', '2026-07-31');

            return [
                'cards' => $its->cards(new TowerAsk($who, $reader, $days)), 'waits' => $its->waiting($company, $reader, new PutOff), 'found' => $its->find($company, $reader, 'second', 5),
                'brief' => $its->part(new BriefAsk($who, $days, $reader)), 'row' => $its->row($company, $reader),
            ];
        });
    }
}
