<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Guard;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\KpiCacheVersion;
use App\Domain\Intelligence\Forecast\ForecastMethod;
use App\Domain\Intelligence\Insights\AnswersNobody;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\Detectors\RevenueShift;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Research\Rules\KillSwitch;
use App\Domain\Strategy\Center\Changes;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Guard\GuardianDesk;
use App\Domain\Strategy\Guard\Guardians;
use App\Domain\Strategy\Guard\IncidentDesk;
use App\Domain\Strategy\Guard\Questions;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\StrategyFinding;
use App\Models\StrategyForecast;
use App\Models\StrategyGuardian;
use App\Models\StrategyGuardRun;
use App\Models\StrategyIncident;
use App\Models\StrategyRemedy;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GuardedCompany;
use Tests\TestCase;

/** The look of the guardians, from the turn that is due to the incident that comes of it. */
final class GuardiansLookTest extends TestCase
{
    use GuardedCompany;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Nothing of all this asks a model or an address outside.
        Http::preventStrayRequests();
        $this->guardFrom();
    }

    #[Test]
    public function sales_that_fall_become_one_incident_with_what_speaks_for_it_and_ways_to_go_on(): void
    {
        $this->salesThatFall();
        $turn = $this->look();

        $this->assertSame('done', $turn->came_to['state'], (string) json_encode($turn->came_to));
        $found = $this->incident('sales_fall');
        $this->assertSame(['open', 'revenue', ['revenue_shift', 'slowing_sales']], [$found->state, $found->guardian, $found->detectors]);
        $this->assertContains('strategy.view_finance', $found->needs);
        // Fewer orders speak for it. What cannot be known is said to be that.
        $roles = array_column($found->diagnosis, 'role', 'key');
        $this->assertSame(['supports', 'unknown'], [$roles['order_count'], $roles['invoiced_revenue']]);

        $this->unattended($this->ours, function () use ($found): void {
            $this->assertSame(2, StrategyFinding::query()->where('incident_id', $found->id)->count());
            $this->assertSame('do_nothing', $found->remedies()->orderByDesc('rank')->value('way'));
            $this->assertSame([StrategyRemedy::OFFERED], $found->remedies()->pluck('state')->unique()->all());
            $this->assertSame(count(Guardians::ALL), StrategyGuardRun::query()->where('state', 'done')->count());
        });
        $this->assertNull($this->look(), 'What was looked at is not due again.');
    }

    #[Test]
    public function a_forecast_is_kept_and_read_with_the_name_and_the_version_of_its_method(): void
    {
        $this->salesThatFall();
        $this->look();

        $kept = $this->unattended($this->ours, static fn () => StrategyForecast::query()->where('metric', 'revenue')->orderBy('days_to')->firstOrFail());
        $this->assertSame(ForecastMethod::VERSIONS[$kept->method], $kept->method_version);

        $told = collect($this->callAs($this->insider, 'GET', $this->guardAt('/forecasts'))->assertOk()->json('data.forecasts'))->firstWhere('id', $kept->id);
        $this->assertSame([$kept->method_version, ForecastMethod::named($kept->method, '1')], [$told['method_version'], $told['method_label']]);
        $this->assertStringEndsWith('version 1', $told['method_label']['en']);

        // One that was kept before methods had numbers names the method, and no number that nobody knows.
        $this->unattended($this->ours, static fn () => $kept->forceFill(['method_version' => null])->save());
        $told = collect($this->callAs($this->insider, 'GET', $this->guardAt('/forecasts'))->assertOk()->json('data.forecasts'))->firstWhere('id', $kept->id);
        $this->assertSame(ForecastMethod::label($kept->method), $told['method_label']);
    }

    #[Test]
    public function the_books_are_watched_while_everything_outside_is_closed(): void
    {
        app(KillSwitch::class)->pause($this->userWith([], isOwner: true));
        config(['ai.default' => null, 'premier.research.enabled' => false]);
        Http::fake(['*' => Http::response('Down for repairs', 503)]);
        $this->salesThatFall();

        $this->assertSame('done', $this->look()?->came_to['state']);
        $found = $this->incident('sales_fall');
        $this->assertSame('open', $found?->state);
        $this->assertGreaterThan(1, $this->unattended($this->ours, static fn (): int => $found->remedies()->count()));
        Http::assertNothingSent();
    }

    #[Test]
    public function the_same_thing_found_again_stays_one_incident_and_one_that_is_over_comes_back_as_itself(): void
    {
        $this->salesThatFall();
        $this->look();
        $first = $this->incident('sales_fall');

        $this->laterBy(1);
        $this->look();
        $again = $this->incident('sales_fall');
        $this->assertSame([(int) $first->id, $first->seen_times + 1, 'open'], [(int) $again->id, $again->seen_times, $again->state]);

        // More comes in than ever, and it is over by itself.
        $this->sold('2026-06-29', '5000.000');

        $this->laterBy(1);
        $this->look();
        $this->assertSame('settled', $this->incident('sales_fall')->state);

        // It is found a third time: the same incident, open again.
        DB::table('sales_orders')->where('amount_untaxed', '5000')->update(['state' => 'cancel']);
        $this->laterBy(1);
        $this->look();
        $back = $this->incident('sales_fall');
        $this->assertSame([(int) $first->id, 'open', 1], [(int) $back->id, $back->state, $back->reopened_times]);
        $this->assertSame(1, $this->unattended($this->ours, fn () => StrategyIncident::query()->where('cause', 'sales_fall')->count()));
    }

    #[Test]
    public function nothing_is_concluded_from_books_that_were_not_read_and_that_is_said_once(): void
    {
        $this->salesThatFall();
        $this->look();
        $open = $this->incident('sales_fall');

        $this->laterBy(5, readAgain: false);
        $this->look();
        $this->assertSame('high', $this->incident('data_late')->severity);
        $this->assertSame(['held'], array_values(array_unique(array_intersect_key($this->checks('revenue'), ['revenue_shift' => 1, 'slowing_sales' => 1]))));
        $still = $this->incident('sales_fall');
        $this->assertSame(['open', $open->seen_times], [$still->state, $still->seen_times], 'What could not be looked at is not over.');

        $this->laterBy(1);
        $this->look();
        $this->assertSame('settled', $this->incident('data_late')->state);
        $this->assertSame('found', $this->checks('revenue')['revenue_shift']);
    }

    #[Test]
    public function what_somebody_muted_or_called_a_false_alarm_stays_silent(): void
    {
        $this->salesThatFall();
        $this->look();
        $desk = app(IncidentDesk::class);
        $this->readingAs($this->insider, fn () => $this->assertSame([], $desk->mute($this->incident('sales_fall'), $this->insider, 'We know')));

        $this->laterBy(1);
        $this->look();
        $this->assertSame('muted', $this->incident('sales_fall')->state);

        $this->readingAs($this->insider, function () use ($desk): void {
            $this->assertSame([], $desk->wake($this->incident('sales_fall'), $this->insider));
            $this->assertSame([], $desk->close($this->incident('sales_fall'), $this->insider, 'false_alarm', 'A holiday', 14));
        });
        $this->laterBy(1);
        $this->look();
        $this->assertSame('closed', $this->incident('sales_fall')->state);
    }

    #[Test]
    public function an_incident_that_was_put_off_comes_back_on_its_day(): void
    {
        $this->salesThatFall();
        $this->look();
        $this->readingAs($this->insider, fn () => app(IncidentDesk::class)->snooze($this->incident('sales_fall'), $this->insider, CarbonImmutable::parse('2026-07-08'), null));

        $this->laterBy(1);
        $this->look();
        $this->assertSame('snoozed', $this->incident('sales_fall')->state);

        $this->laterBy(2);
        $this->follow();
        $this->assertSame('open', $this->incident('sales_fall')->state);
    }

    #[Test]
    public function a_question_that_breaks_takes_nothing_else_with_it(): void
    {
        $this->salesThatFall();
        $this->app->bind(RevenueShift::class, fn (): AnswersNobody => new class implements AnswersNobody, Detector
        {
            public function key(): string
            {
                return 'revenue_shift';
            }

            public function permission(): ?string
            {
                return null;
            }

            public function usual(): array
            {
                return [];
            }

            public function scales(): array
            {
                return [];
            }

            public function tuned(array $limits): static
            {
                return $this;
            }

            public function alsoNeeds(Insight $found): array
            {
                return [];
            }

            public function detect(MetricContext $context, ?User $user): array
            {
                throw new \RuntimeException('a figure of 4711 broke');
            }
        });
        $turn = $this->look();

        $checks = $this->checks('revenue');
        $this->assertSame(['failed', 'found'], [$checks['revenue_shift'], $checks['slowing_sales']], (string) json_encode($turn->came_to));
        $this->assertNotNull($this->incident('sales_fall'));
        $kept = (string) json_encode($this->unattended($this->ours, fn () => StrategyGuardRun::query()->get()->toArray()));
        self::assertFigureNowhere('4711', $kept, 'What broke is not told with what stood in it.');
        $this->assertSame(1, $this->guardian('revenue')->struggles['revenue_shift']['times']);
    }

    #[Test]
    public function a_look_that_ran_out_of_time_goes_on_where_it_stopped(): void
    {
        $this->salesThatFall();
        $ended = 0;
        StrategyGuardRun::updated(function (StrategyGuardRun $run) use (&$ended): void {
            if ($run->state === StrategyGuardRun::DONE && ++$ended === 3) {
                $this->travel(10)->minutes();
            }
        });
        $first = $this->look();
        $looked = $this->unattended($this->ours, fn () => StrategyGuardRun::query()->where('state', 'done')->count());
        $this->assertSame(['partly', 3], [$first->came_to['state'], $looked]);

        $this->look();
        $this->unattended($this->ours, function (): void {
            $this->assertSame(count(Guardians::ALL), StrategyGuardRun::query()->where('state', 'done')->count());
            $this->assertSame(count(Guardians::ALL), StrategyGuardRun::query()->distinct()->count('guardian'));
        });
    }

    #[Test]
    public function new_figures_make_a_guardian_look_once_they_have_rested_and_not_at_every_reading(): void
    {
        $this->salesThatFall();
        $this->look();
        $this->sold('2026-07-04', '50.000');
        $this->mirror('ours')->readEverything();
        $this->assertNull($this->look(), 'It looked an instant ago.');

        $this->travel(13)->hours();
        $this->mirror('ours')->readEverything();
        $this->tellOfAReading();
        $this->travel(11)->minutes();
        $this->assertNull($this->look(), 'The books were read again and nothing in them is new.');

        KpiCacheVersion::raise((int) $this->books['ours']->odoo_connection_id);
        $this->tellOfAReading();
        $this->assertNull($this->look(), 'It has only just heard of it.');

        $this->travel(11)->minutes();
        $this->look();
        $this->assertSame('change', $this->unattended($this->ours, fn () => StrategyGuardRun::query()->where('guardian', 'revenue')->orderByDesc('id')->value('because')));
    }

    #[Test]
    public function one_company_is_looked_at_with_its_own_books_and_no_other(): void
    {
        $this->salesThatFall('theirs');
        $this->mirror('ours');
        $this->look($this->theirs);
        $this->look($this->ours);

        $this->assertNotNull($this->incident('sales_fall', $this->theirs));
        $this->assertNull($this->incident('sales_fall', $this->ours));
        $this->unattended($this->ours, fn () => $this->assertSame([(int) $this->ours->id], StrategyIncident::query()->pluck('legal_entity_id')->push((int) $this->ours->id)->unique()->values()->all()));
    }

    #[Test]
    public function a_company_with_nothing_in_the_mirror_is_told_what_cannot_be_looked_at(): void
    {
        foreach ([$this->ownBooks, $this->planned] as $company) {
            $turn = $this->look($company);
            $this->assertSame('done', $turn->came_to['state'], (string) json_encode($turn->came_to));
            $this->assertNotContains('found', $this->checks('revenue', $company), $company->name);
            $this->assertNotContains('failed', $this->checks('revenue', $company), $company->name);
            $this->assertNull($this->incident('data_late', $company), 'Books that are kept elsewhere are not late.');
        }
    }

    #[Test]
    public function two_books_in_two_currencies_are_watched_one_by_one_and_never_added(): void
    {
        $this->salesThatFall('gulf');
        $this->mirror('riyadh');
        $this->look($this->twoBooks);

        $found = $this->incident('sales_fall', $this->twoBooks);
        $this->assertNotNull($found, (string) json_encode($this->checks('revenue', $this->twoBooks)));
        $this->assertSame((int) $this->books['gulf']->id, (int) $found->book_id);
    }

    #[Test]
    public function while_the_center_is_off_for_a_company_or_a_guardian_is_off_nothing_looks(): void
    {
        $this->salesThatFall();
        $this->unattended($this->ours, function (): void {
            $revenue = app(GuardianDesk::class)->one(app(CompanyKnowledge::class)->of($this->ours), 'revenue');
            $this->assertSame([], app(GuardianDesk::class)->set($revenue, ['is_on' => false], 'Not now', $this->owner)[1]);
        });
        $this->look();
        $this->assertNull($this->incident('sales_fall'));
        $this->assertSame(0, $this->unattended($this->ours, fn () => StrategyGuardRun::query()->where('guardian', 'revenue')->count()));

        app(StrategySwitch::class)->turn($this->ours, false, $this->owner, 'Not now');
        $this->laterBy(1);
        $this->assertFalse(app(StrategySwitch::class)->worksFor($this->ours));
        $this->assertSame(7, $this->unattended($this->ours, fn () => StrategyGuardRun::query()->count()));
    }

    #[Test]
    public function every_guardian_has_its_questions_and_every_question_somebody_who_answers(): void
    {
        $questions = app(Questions::class);

        foreach (Guardians::ALL as $guardian) {
            $this->assertNotSame([], $questions->of($guardian), $guardian);
        }

        $this->look();
        $this->unattended($this->ours, function () use ($questions): void {
            foreach (StrategyGuardian::query()->get() as $one) {
                $asked = array_column(StrategyGuardRun::query()->where('guardian_id', $one->id)->firstOrFail()->checks, 'question');
                $this->assertSame([], array_diff(array_column($questions->of($one->guardian), 'key'), [...$asked, Questions::SOURCES, 'own_income_falls', 'own_costs_outgrow_income']), $one->guardian);
            }
        });
    }

    /** Two questions about one customer are one thing that happened, and each customer is a thing of its own. */
    #[Test]
    public function two_questions_about_the_same_customer_come_to_one_incident(): void
    {
        [$big, $steady] = [$this->mirror('ours')->partner('Lantern Traders'), $this->mirror('ours')->partner('Harbour Goods')];

        for ($day = CarbonImmutable::parse('2026-01-04'); $day->lessThan('2026-07-04'); $day = $day->addWeek()) {
            $this->sold($day->toDateString(), '100.000', $steady);

            if ($day->lessThan('2026-05-20')) {
                $this->sold($day->toDateString(), '300.000', $big);
            }
        }

        $this->look();
        $its = $this->unattended($this->ours, fn () => StrategyIncident::query()->where('cause', 'customer_buys_less')->get());
        $this->assertSame([['customer_inactivity', 'important_customers_buy_less']], $its->map(fn (StrategyIncident $one): array => collect($one->detectors)->sort()->values()->all())->all(), (string) json_encode($this->checks('customer')));
        $this->assertStringEndsWith(':'.$big, (string) $its[0]->subject);
        $this->assertContains('sales.view_customers', $its[0]->needs);
    }

    private function tellOfAReading(): void
    {
        $this->unattended($this->ours, fn () => app(Changes::class)->tell($this->ours, new Change(Change::SYNC, now()->toDateTimeImmutable())));
    }
}
