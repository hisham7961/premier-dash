<?php

declare(strict_types=1);

namespace Tests\Feature\Research;

use App\Domain\Research\BoundedAllowance;
use App\Domain\Research\PageRead;
use App\Domain\Research\SourceKind;
use App\Domain\Research\Statistics\OfficialStatistics;
use App\Domain\Research\Statistics\WorldBank;
use App\Models\ResearchAdapter;
use App\Models\ResearchHost;
use App\Models\ResearchVisit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * An open interface of official statistics. Every answer here was written by hand after its public description, and
 * every number in it is invented. The real one is never asked.
 */
final class OfficialStatisticsTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_is_off_until_somebody_turns_it_on_and_asks_nobody_before(): void
    {
        Http::fake();
        $told = app(OfficialStatistics::class)->of('population', 'KW', BoundedAllowance::forPages(3));

        $this->assertSame(['turned_off', null, []], [$told['why'], $told['read'], $told['numbers']]);
        Http::assertNothingSent();
    }

    #[Test]
    public function a_series_is_read_with_its_years_its_unit_and_the_exact_digits(): void
    {
        $this->answers('SP.POP.TOTL', [['2025', '1234567'], ['2024', 'null'], ['2023', '1200000.125']]);
        $told = $this->asked('population');

        $this->assertSame(PageRead::READ, $told['read']->state);
        $this->assertSame([['1200000.125', '2023-12-31'], ['1234567', '2025-12-31']], array_map(static fn ($one): array => [$one->value, $one->happenedOn], $told['numbers']));
        $first = $told['numbers'][0];
        $this->assertSame(['indicator', 'count', null, 'KW', '2026-11-02', 'measurement', 'series'], [$first->kind, $first->unit, $first->currency, $first->place, $first->publishedOn, $first->nature, $first->method]);
        $this->assertSame(SourceKind::OFFICIAL_STATISTICS, ResearchHost::query()->where('host', WorldBank::HOST)->value('kind'));
    }

    #[Test]
    public function money_is_told_with_its_currency_and_a_large_number_loses_no_digit(): void
    {
        $this->answers('NY.GDP.MKTP.CD', [['2025', '98765432109876.54321'], ['2024', '1.25E11']]);

        $this->assertSame([['125000000000', 'USD'], ['98765432109876.54321', 'USD']], array_map(static fn ($one): array => [$one->value, $one->currency], $this->asked('economy')['numbers']));
    }

    #[Test]
    public function a_country_without_numbers_an_error_and_a_refusal_are_three_different_answers(): void
    {
        $this->turnedOn();
        Http::fake([
            WorldBank::HOST.'/robots.txt' => Http::response('', 404),
            WorldBank::HOST.'/v2/country/KW/indicator/SP.POP.TOTL*' => Http::response('[{"page":0,"pages":0,"per_page":100,"total":0,"lastupdated":"2026-11-02"},null]', 200, ['Content-Type' => 'application/json']),
            WorldBank::HOST.'/v2/country/KW/indicator/NY.GDP.MKTP.CD*' => Http::response('[{"message":[{"id":"120","key":"Invalid value","value":"The provided parameter value is not valid"}]}]', 200, ['Content-Type' => 'application/json']),
            WorldBank::HOST.'/v2/country/KW/indicator/NY.GDP.PCAP.CD*' => Http::response('<html><body>We are working on this service.</body></html>', 200, ['Content-Type' => 'text/html']),
            WorldBank::HOST.'/*' => Http::response('', 403),
        ]);

        $none = $this->asked('population');
        $this->assertSame([true, []], [$none['read']->hasAPage(), $none['numbers']]);
        $this->assertSame([PageRead::FAILED, 'answer_not_understood'], [$this->asked('economy')['read']->state, $this->asked('economy')['why']]);
        $this->assertSame(['answer_not_understood', []], [$this->asked('income_per_head')['why'], $this->asked('income_per_head')['numbers']]);
        $this->assertContains($this->asked('inflation')['read']->state, [PageRead::BLOCKED, PageRead::REFUSED]);
        $this->assertSame('answer_not_understood', ResearchAdapter::query()->where('key', ResearchAdapter::STATISTICS)->value('last_error'));
    }

    #[Test]
    public function it_stands_behind_the_robots_file_the_limits_and_the_pause_like_any_page(): void
    {
        $this->turnedOn();
        Http::fake([WorldBank::HOST.'/robots.txt' => Http::response("User-agent: *\nDisallow: /v2/", 200, ['Content-Type' => 'text/plain']), '*' => Http::response('[]')]);
        $this->assertSame([PageRead::REFUSED, 'robots_file_forbids_it'], [$this->asked('population')['read']->state, $this->asked('population')['why']]);

        config(['premier.research.enabled' => false]);
        $this->assertSame('research_is_off', $this->asked('population')['why']);
        $this->assertSame(0, ResearchVisit::query()->where('state', PageRead::READ)->where('what', ResearchVisit::PAGE)->count());
    }

    #[Test]
    public function a_run_without_anything_left_reads_nothing(): void
    {
        $this->answers('SP.POP.TOTL', [['2025', '10']]);

        $this->assertSame(PageRead::OVER_BUDGET, app(OfficialStatistics::class)->of('population', 'KW', BoundedAllowance::forPages(0))['read']->state);
        Http::assertNotSent(static fn ($request): bool => str_contains($request->url(), '/v2/'));
    }

    /** @param  list<array{string, string}>  $years  year and number as it is written in the answer */
    private function answers(string $series, array $years): void
    {
        $this->turnedOn();
        $rows = implode(',', array_map(static fn (array $one): string => '{"indicator":{"id":"'.$series.'","value":"Invented series"},"country":{"id":"KW","value":"Kuwait"},"countryiso3code":"KWT","date":"'.$one[0].'","value":'.$one[1].',"unit":"","obs_status":"","decimal":0}', $years));
        Http::fake([
            WorldBank::HOST.'/robots.txt' => Http::response('', 404),
            WorldBank::HOST.'/*' => Http::response('[{"page":1,"pages":1,"per_page":100,"total":'.count($years).',"sourceid":"2","lastupdated":"2026-11-02"},['.$rows.']]', 200, ['Content-Type' => 'application/json;charset=utf-8']),
        ]);
    }

    private function turnedOn(): void
    {
        config(['premier.research.seconds_between' => 0]);
        ResearchAdapter::query()->updateOrCreate(['key' => ResearchAdapter::STATISTICS], ['is_on' => true]);
    }

    /** @return array{read: PageRead|null, why: string|null, address: string, numbers: list<mixed>} */
    private function asked(string $series): array
    {
        return app(OfficialStatistics::class)->of($series, 'KW', BoundedAllowance::forPages(20));
    }
}
