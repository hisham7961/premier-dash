<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Center;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Research\Allowance;
use App\Domain\Research\PageReader;
use App\Domain\Research\SearchRequest;
use App\Domain\Research\WebSearch;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Ports\OwnBooksFigures;
use App\Domain\Strategy\Ports\PutsIntoWords;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Domain\Strategy\Ports\StrategyTasks;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Domain\Strategy\Scoring\ScoreModel;
use App\Domain\Strategy\Scoring\ScoreModels;
use App\Providers\StrategyServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** Where a part is not there, the center says so. It puts no number and no assurance in its place. */
final class NobodyBehindItTest extends TestCase
{
    use RefreshDatabase;
    use StrategyWorld;

    #[Test]
    public function every_port_has_an_answer_and_every_provider_there_is_one_of_the_parts(): void
    {
        foreach ([ReadsTheLaw::class, BooksOfACompany::class, OwnBooksFigures::class, StrategyTasks::class, PutsIntoWords::class, PageReader::class, WebSearch::class] as $port) {
            $this->assertInstanceOf($port, app($port));
        }

        $there = array_map(static fn (string $file): string => basename($file, 'Provider.php'), glob(app_path('Providers/Strategy/*Provider.php')) ?: []);
        $this->assertSame([], array_diff($there, StrategyServiceProvider::PARTS));
        $this->assertIsArray(iterator_to_array(app()->tagged(TellsTheTower::class)));
    }

    #[Test]
    public function a_score_of_which_too_little_is_known_has_its_parts_and_no_value(): void
    {
        $this->openTheStrategy();
        app(ScoreModels::class)->register(new ScoreModel('brand.health', ['reach' => '60', 'trust' => '40'], '70', 'strategy_core.score'));

        $score = $this->unattended($this->ours, fn () => app(ScoreDesk::class)->work('brand.health', ['reach' => '80'], $this->ours));

        $this->assertNull($score->value);
        $this->assertNotNull($score->whyNone);
        $this->assertCount(2, $score->parts);
        $this->assertTrue(app(StrategySwitch::class)->isOnFor($this->ours));
    }

    #[Test]
    public function a_figure_a_page_and_a_search_are_told_as_not_there_with_the_reason(): void
    {
        $this->openTheStrategy();
        $days = DateRange::of('2027-01-01', '2027-01-31');
        $figure = $this->unattended($this->ours, fn () => app(CompanyFigures::class)->metric($this->ours, 'sales.net', $days));

        $this->assertFalse($figure->metric->isAvailable());

        $refuses = new class implements Allowance
        {
            public function take(string $unit, int $amount): bool
            {
                return false;
            }

            public function why(): ?string
            {
                return 'research_is_off';
            }
        };
        $answer = app(WebSearch::class)->find(new SearchRequest('fragrance shops', 'en', 'KW'), $refuses);

        $this->assertSame([], $answer->hits);
        $this->assertSame('research_is_off', $answer->reason);
    }
}
