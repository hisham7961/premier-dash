<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Talk;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Office\BriefMaker;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Workforce\Orders\Stage;
use App\Models\StrategyBrief;
use App\Models\WorkforceOffice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TalkInAnOffice;
use Tests\TestCase;

/** What the workforce adds to the brief of a company, and that without it the brief is what it was. */
final class WorkforceInABriefTest extends TestCase
{
    use RefreshDatabase;
    use TalkInAnOffice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheTalk();
    }

    #[Test]
    public function it_counts_what_was_done_what_holds_up_and_what_comes_next(): void
    {
        $layla = $this->employ($this->oursOffice);

        foreach (['completed', 'completed', 'failed', 'blocked', 'needs_answer', 'queued'] as $stage) {
            $this->order($this->oursOffice, $layla, ['stage' => $stage, 'stage_at' => now(), 'stage_reason' => 'invented']);
        }

        // What an assistant does for its person is counted nowhere.
        $this->order($this->oursOffice, $this->assistantOf($this->insider), ['stage' => 'failed', 'stage_at' => now(), 'stage_reason' => 'invented', 'private_to' => $this->insider->id]);

        $facts = $this->section($this->brief())['facts'];
        $said = array_column(array_column($facts, 'said'), 'with', 'key');
        self::assertEquals([
            'strategy_office.workforce.finished' => ['number' => 2], 'strategy_office.workforce.did_not_succeed' => ['number' => 1], 'strategy_office.workforce.held_up' => ['number' => 1],
            'strategy_office.workforce.waits_for_you' => ['number' => 1], 'strategy_office.workforce.comes_next' => ['number' => 1],
        ], $said);
        self::assertSame([[P::WORKFORCE_VIEW]], array_values(array_unique(array_column($facts, 'needs'), SORT_REGULAR)));
    }

    #[Test]
    public function finished_work_is_counted_on_the_day_it_was_finished_and_closing_it_later_changes_nothing(): void
    {
        $layla = $this->employ($this->oursOffice);
        $finished = fn (): ?int => array_column(array_column($this->section($this->brief())['facts'] ?? [], 'said'), 'with', 'key')['strategy_office.workforce.finished']['number'] ?? null;
        $order = $this->take($this->given($layla));
        $this->complete($order, (int) $this->cameOut($order)->id);
        self::assertSame(1, $finished());

        $this->travel(3)->days();
        self::assertNull($finished());
        self::assertSame([], $this->board()->move($order->refresh(), Stage::Closed, $this->as($this->insider)));
        self::assertNull($finished());
    }

    #[Test]
    public function while_the_center_or_the_office_is_off_the_brief_is_word_for_word_what_it_was(): void
    {
        $this->order($this->oursOffice, $this->employ($this->oursOffice), ['stage' => 'failed', 'stage_at' => now(), 'stage_reason' => 'invented']);
        $told = static fn (StrategyBrief $made): array => [($brief = $made->fresh() ?? $made)->sections, $brief->charts, $brief->coverage, $brief->needs, $brief->severity];

        $with = $told($this->brief());
        $this->turnTheWorkforce(false);
        $centerOff = $told($this->brief());
        $this->turnTheWorkforce(true);
        $this->putOffice($this->oursOffice, WorkforceOffice::OFF);
        $officeOff = $told($this->brief());

        // As it is made where nobody but the parts of the strategic center was ever tagged.
        $this->app->when(BriefMaker::class)->needs('$added')->give([]);
        $before = $told($this->brief());

        self::assertSame($before, $centerOff);
        self::assertSame($before, $officeOff);
        self::assertNotSame($before, $with);
        self::assertSame($before[2]['asked'] + 1, $with[2]['asked']);
    }

    private function brief(): StrategyBrief
    {
        return $this->unattended($this->ours, fn (): StrategyBrief => app(BriefMaker::class)->make(app(CompanyKnowledge::class)->of($this->ours), 'daily', DateRange::of(now(BusinessTime::zone())->toDateString(), now(BusinessTime::zone())->toDateString()), StrategyBrief::BY_A_PERSON));
    }

    /** @return array<string, mixed> */
    private function section(StrategyBrief $brief): array
    {
        return array_values(array_filter($brief->sections, static fn (array $one): bool => $one['section'] === 'workforce'))[0] ?? self::fail('the workforce said nothing');
    }
}
