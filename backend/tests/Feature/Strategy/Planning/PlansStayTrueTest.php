<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Planning;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Planning\PlansAtWork;
use App\Domain\Strategy\Planning\PlansTold;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\StrategyPlanVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PlansWorld;
use Tests\TestCase;

/** What a plan tells of its goals, its reviews, its approvals and its work stays true when time goes on. */
final class PlansStayTrueTest extends TestCase
{
    use PlansWorld;
    use RefreshDatabase;

    /** One figure that is watched, as an assumption of a plan. */
    private const WATCHED = ['key' => 'hold', 'text' => 'Sales stay', 'metric' => 'net_invoiced_sales', 'over' => 'month', 'expected' => '1000', 'tolerance' => '10'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openThePlans([P::LEGAL_VIEW]);
        $this->weAre();
    }

    /** @return array<string, array{0: array<string, string>, 1: string, 2: string, 3: string, 4: string|null}> sales by month, the day it is asked, state, actual, what came later */
    public static function goalsOfSeptember(): array
    {
        return [
            'reached, and sales fell later' => [['2026-09' => '2100', '2026-10' => '500', '2026-11' => '500'], '2026-12-10', 'reached', '2100.000', '500.000'],
            'missed, and sales rose later' => [['2026-09' => '900', '2026-11' => '2500'], '2026-12-10', 'missed', '900.000', '2500.000'],
            'missed, and no month has ended since' => [['2026-09' => '900'], '2026-10-20', 'missed', '900.000', null],
            'its last day is not over' => [['2026-09' => '900'], '2026-09-30', 'behind', '1000.000', null],
        ];
    }

    /** @param  array<string, string>  $but */
    #[Test]
    #[DataProvider('goalsOfSeptember')]
    public function a_goal_is_judged_by_its_own_month_whatever_came_later(array $but, string $asked, string $state, string $actual, ?string $later): void
    {
        $this->weSold('2026-01-01', '2026-06-30', '1000');
        $goal = $this->aPlan()['objectives'];
        $goal[0]['key_results'][0]['target_on'] = '2026-09-30';
        $plan = $this->inForce(['objectives' => $goal, 'initiatives' => []]);
        $this->travelTo($asked.' 09:00:00');
        $this->weSold('2026-07-01', substr($asked, 0, 8).'01', '1000', $but);

        $line = $this->say('GET', "plans/{$plan}/scorecard")->assertOk()->json('data.lines.0');
        $this->assertSame([$state, $actual, $later], [$line['state']['value'], $line['actual']['value'], $line['later']['metric']['value'] ?? null]);

        // The list says the same, although nobody read the books in the month after the goal.
        $this->unattended($this->ours, fn (): array => app(PlansAtWork::class)->read(app(CompanyKnowledge::class)->of($this->ours), now()->addMinutes(5)->toDateTimeImmutable()));
        $this->assertSame([$state], $this->states());
    }

    #[Test]
    public function a_count_nobody_took_again_is_not_known_everywhere_and_a_review_asks_for_it(): void
    {
        $plan = $this->inForce($this->counted(['baseline' => '1', 'target' => '3', 'target_on' => '2027-06-30']));
        $this->say('POST', "plans/{$plan}/readings", ['key_result' => 'open', 'value' => '2', 'on' => '2026-07-14'])->assertCreated()->assertJsonPath('data.lines.0.state.value', 'on_track');
        $card = fn (string $day): array => $this->readingAs($this->insider, fn (): array => array_values(array_map(static fn ($one): array => [$one->state, $one->asOf], array_filter(app(PlansTold::class)->cards(new TowerAsk(app(CompanyKnowledge::class)->of($this->ours)->without($this->insider), $this->insider, DateRange::of('2026-07-01', $day))), static fn ($one): bool => $one->key === 'plans.goals'))));

        // Six weeks later the count still holds, and the card says the day it is of.
        $this->travelTo('2026-08-28 09:00:00');
        $this->assertSame([['on_track'], [['good', '2026-07-14']]], [$this->states(), $card('2026-08-28')]);

        $this->travelTo('2026-08-29 09:00:00');
        $line = $this->say('GET', "plans/{$plan}/scorecard")->json('data.lines.0');
        $this->assertSame(['not_known', '2', 'unavailable'], [$line['state']['value'], $line['actual']['value'], $line['variance']['state']]);
        $this->assertStringContainsString('Jul 14, 2026', $line['why_not_known']['text']);
        $this->assertSame([['not_known'], [['unknown', '2026-08-29']]], [$this->states(), $card('2026-08-29')]);
        $this->assertStringContainsString('0 of 0', $this->say('GET', 'strategic-health')->json('data.how.goals.text'));

        $this->assertSame(['plans' => 1, 'open' => 1, 'drafts' => 0], $this->looked());
        $this->say('GET', "plans/{$plan}/reviews")->assertJsonPath('data.0.found.0.kind', 'result_not_counted');
        $this->say('POST', "plans/{$plan}/readings", ['key_result' => 'open', 'value' => '2', 'on' => '2026-08-29'])->assertCreated()->assertJsonPath('data.lines.0.state.value', 'on_track');
        $this->assertSame(0, $this->looked()['open']);
    }

    #[Test]
    public function what_was_set_aside_stays_aside_until_it_is_worse_or_another_change(): void
    {
        $this->theLawSays(LegalStanding::CLEAR, 'a');
        $plan = $this->watched();
        $this->month('2026-08-10', '850');
        $this->theLawSays(LegalStanding::CLEAR, 'b');
        $this->assertSame(['assumption_off', 'law_changed'], $this->foundIn($plan));
        $this->setAside($plan);

        // 870 is nearer to the 1000 that were expected, and the law is the same one.
        $this->month('2026-09-10', '870');
        $this->assertSame([], $this->foundIn($plan));
        // 750 are more than a tenth below the 850 that somebody let pass.
        $this->month('2026-10-10', '750');
        $this->assertSame(['assumption_off'], $this->foundIn($plan));
        // The figure came back. The same law is not asked about again, and what was suggested goes.
        $this->month('2026-11-10', '1000');
        $this->assertSame([], $this->foundIn($plan));
        $this->assertSame(0, $this->unattended($this->ours, static fn (): int => StrategyPlanVersion::query()->whateverItNeeds()->where('state', StrategyPlanVersion::DRAFT)->count()));

        $this->theLawSays(LegalStanding::CLEAR, 'c');
        $this->assertSame(['law_changed'], $this->foundIn($plan));
    }

    #[Test]
    public function a_draft_nobody_took_up_says_what_its_open_review_says_today(): void
    {
        $plan = $this->watched();
        $this->month('2026-08-10', '800');
        $this->foundIn($plan);
        $this->month('2026-09-10', '300');
        $this->foundIn($plan);

        $review = $this->say('GET', "plans/{$plan}/reviews")->assertJsonCount(1, 'data')->json('data.0');
        $draft = $this->say('GET', "plans/{$plan}?version={$review['draft_version']}")->json('data.version');
        $this->assertSame([2, '300.000 KWD', '300.000 KWD', '300.000'], [$review['draft_version'], $review['found'][0]['now'], $draft['reasons'][0]['now'], $draft['assumptions'][0]['expected']]);

        // One that somebody writes on is theirs.
        $this->say('PATCH', "plans/{$plan}/versions/2", ['revision' => $draft['revision'], 'because' => 'We expect less'])->assertOk();
        $this->month('2026-10-10', '200');
        $this->foundIn($plan);
        $this->say('GET', "plans/{$plan}?version=2")->assertJsonPath('data.version.assumptions.0.expected', '300.000')->assertJsonPath('data.version.because', 'We expect less');
    }

    #[Test]
    public function a_goal_that_begins_elsewhere_or_is_measured_otherwise_is_a_weighty_change_and_named(): void
    {
        $this->weSold('2026-01-01', '2026-06-30', '1000');
        $plan = $this->inForce($this->counted(['baseline' => '10', 'target' => '100']));
        $this->say('POST', "plans/{$plan}/versions")->assertCreated();
        $revision = 1;

        foreach ([[['baseline' => '95'], ['baseline']], [['better' => 'down'], ['better']], [['unit' => 'square metres'], ['unit']]] as [$with, $fields]) {
            $this->say('PATCH', "plans/{$plan}/versions/2", ['revision' => $revision++, ...$this->counted(['baseline' => '10', 'target' => '100', ...$with])])->assertOk();
            $told = $this->say('GET', "plans/{$plan}/difference?from=1&to=2")->assertOk()->json('data');
            $this->assertSame([true, [['key' => 'open', 'name' => 'Shops open', 'fields' => $fields]]], [$told['is_material'], $told['measured_otherwise']]);
        }

        $this->say('PATCH', "plans/{$plan}/versions/2", ['revision' => $revision, ...$this->counted(['baseline' => '10', 'target' => '100'])])->assertOk();
        $this->say('GET', "plans/{$plan}/difference?from=1&to=2")->assertJsonPath('data.changes', [])->assertJsonPath('data.measured_otherwise', []);
    }

    #[Test]
    public function a_plan_from_a_question_tells_no_figure_to_whoever_may_not_see_it_and_assumes_nothing_of_it(): void
    {
        $this->weSold('2025-07-01', '2026-06-30', '1000');
        $made = $this->say('POST', 'plans/from-question', ['question' => 'Sell much more in a year', 'language' => 'en', 'metric' => 'net_invoiced_sales', 'over' => 'twelve_months', 'how' => 'value', 'by' => '24000', 'until' => '2027-07-15'])->assertCreated()->assertJsonPath('data.version.assumptions', []);
        $reader = $this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]);

        foreach (['plans/'.$made->json('data.id'), 'plans/'.$made->json('data.id').'/roadmap'] as $where) {
            $this->assertStringContainsString('24000', (string) $this->say('GET', $where)->getContent());
            $told = $this->say('GET', $where, by: $reader)->assertOk();
            // The number of a person on record can hold the same digits as the figure.
            $this->assertDoesNotMatchRegularExpression('/24[,]?000|1[2-9]\d{3}\.\d/', (string) preg_replace('/"id":\d+/', '', (string) $told->getContent()));
        }
    }

    #[Test]
    public function money_is_approved_only_with_the_work_of_its_own_plan_and_up_to_what_was_approved(): void
    {
        $plan = $this->inForce();
        $other = $this->begun(['name' => 'Another plan']);
        $bare = $this->begun(['name' => 'A plan without that work', 'initiatives' => []]);
        $id = (int) $this->say('POST', 'analyses', ['kind' => 'capital', 'name' => 'Uses of money'])->json('data.id');
        $ask = fn (int $of, string $amount, string $currency) => $this->say('POST', "analyses/{$id}/items", ['place' => 'option', 'language' => 'en', 'text' => 'An option', 'says' => ['use' => 'expansion', 'amount' => $amount, 'currency' => $currency, 'basis' => 'assumed', 'plan_id' => $of, 'initiative_key' => 'campaign']]);

        $ask($bare, '500', 'KWD')->assertStatus(422)->assertJsonPath('problems.0', 'initiative_not_there');
        $at = 0;

        foreach ([[$plan, '500', 'KWD', $plan], [$other, '500', 'KWD', null], [$plan, '501', 'KWD', null], [$plan, '500', 'USD', null]] as [$of, $amount, $currency, $with]) {
            $told = $ask($of, $amount, $currency)->assertCreated()->json('data.drawn.options.'.$at++);
            $this->assertSame($with, $told['approved_with']['plan_id'] ?? null, "{$amount} {$currency} of plan {$of}");
        }

        $this->assertSame('strategy_plans.capital.approved_another_amount', $told['said']['key']);
        $this->assertStringContainsString('500 KWD', $told['said']['text']);
    }

    #[Test]
    public function a_watched_figure_says_what_is_expected_and_a_plan_that_cannot_be_looked_at_holds_up_no_other(): void
    {
        $bare = array_diff_key(self::WATCHED, ['expected' => 1, 'tolerance' => 1]);
        $this->say('POST', 'plans', $this->aPlan(['assumptions' => [$bare]]))->assertStatus(422)->assertJsonValidationErrors(['assumptions.0.expected', 'assumptions.0.tolerance']);
        $this->say('POST', 'plans', $this->aPlan(['assumptions' => [[...$bare, 'expected' => null, 'tolerance' => null]]]))->assertStatus(422)->assertJsonValidationErrors(['assumptions.0.expected', 'assumptions.0.tolerance']);

        // A row of an older day, that says less than a form lets through now.
        $first = $this->begun(['name' => 'An older plan', 'assumptions' => [self::WATCHED]]);
        DB::table('strategy_plan_versions')->where('strategy_plan_id', $first)->update(['assumptions' => json_encode([[...self::WATCHED, 'expected' => '', 'basis' => 'assumed', 'evidence_ids' => [], 'needs' => []]])]);
        $this->approved($first, 1);
        $second = $this->watched();
        $this->month('2026-08-10', '500');
        $this->assertSame(['plans' => 1, 'open' => 1, 'drafts' => 1, 'failed' => 1], $this->looked());
        $this->say('GET', "plans/{$second}/reviews")->assertJsonPath('data.0.found.0.kind', 'assumption_off');
    }

    #[Test]
    public function what_may_come_takes_its_own_permission_on_the_scorecard_and_in_a_review(): void
    {
        $this->weSold('2024-07-01', '2026-06-30', '1000');
        $plan = $this->inForce();
        $this->month('2026-08-10', '1000');
        $this->looked();
        $reader = $this->userWith([P::STRATEGY_VIEW, P::STRATEGY_VIEW_FINANCE, P::FINANCE_VIEW], [$this->books['ours']->id]);
        $effect = fn ($by): string => array_column($this->say('GET', "plans/{$plan}/reviews", by: $by)->json('data.0.found'), 'effect', 'kind')['result_behind']['key'];

        $this->say('GET', "plans/{$plan}/scorecard")->assertJsonPath('data.lines.0.forecast.state', 'estimated');
        $this->assertSame('strategy_plans.review.effect.forecast', $effect($this->insider));
        $this->say('GET', "plans/{$plan}/scorecard", by: $reader)->assertJsonPath('data.lines.0.forecast.reason', 'not_permitted')->assertJsonPath('data.lines.0.forecast_against_target.value', null)->assertJsonPath('data.lines.0.actual.value', '1000.000');
        $this->assertSame('strategy_plans.review.effect.forecast_not_shown', $effect($reader));
    }

    #[Test]
    public function where_less_is_better_a_review_asks_for_less(): void
    {
        $plan = $this->inForce($this->counted(['name' => 'Complaints', 'unit' => 'complaints', 'baseline' => '100', 'target' => '40', 'better' => 'down', 'target_on' => '2027-06-30']));
        $this->travelTo('2026-12-31 09:00:00');
        $this->say('POST', "plans/{$plan}/readings", ['key_result' => 'open', 'value' => '100', 'on' => '2026-12-30'])->assertCreated();
        $this->looked();
        // 60 have to go in the five whole months that are left.
        $way = $this->say('GET', "plans/{$plan}/reviews")->json('data.0.found.0.ways.0');
        $this->assertSame(['strategy_plans.review.ways.keep_the_target_less', 'Keep the target: from now on about 12 less every month.'], [$way['key'], $way['text']]);
        $this->assertStringContainsString('خفض', $way['text_ar']);
    }

    #[Test]
    public function a_published_share_takes_a_source_that_holds_and_the_picture_says_what_it_rests_on(): void
    {
        $id = (int) $this->say('POST', 'analyses', ['kind' => 'bcg', 'name' => 'Matrix'])->json('data.id');
        $paper = fn (string $standing, ?int $instead = null): int => $this->unattended($this->ours, fn (): int => (int) app(EvidenceDesk::class)->keep($this->ours, new EvidenceDraft(EvidenceKind::DOCUMENT, ['attachment_id' => 1], $standing, Said::of('strategy_plans.in_words', ['words' => 'Invented study '.$standing.$instead]), supersedes: $instead))->id);
        $add = fn (int $on) => $this->say('POST', "analyses/{$id}/items", ['place' => 'offer', 'language' => 'en', 'text' => 'Rose cream', 'evidence_ids' => [$on], 'says' => ['basis' => 'published', 'definition' => 'Creams', 'quote' => 'Rose holds 60%', 'year' => 1991, 'growth' => '12', 'our_share' => '60', 'largest_rival_share' => '20']]);
        $old = $paper(Standing::OBSERVED_PUBLIC);
        $new = $paper(Standing::OBSERVED_PUBLIC, $old);

        foreach ([$paper(Standing::CONFLICTING), $paper(Standing::UNKNOWN), $old] as $weak) {
            $add($weak)->assertStatus(422)->assertJsonPath('problems.0', 'source_does_not_hold');
        }

        $drawn = $add($new)->assertCreated()->json('data.drawn');
        $this->assertSame([Standing::OBSERVED_PUBLIC, 'Rose holds 60%', ['strategy_plans.matrix.old_year']], [$drawn['drawn'][0]['standing'], $drawn['drawn'][0]['words_of_the_source'], array_column($drawn['notes'], 'key')]);
    }

    #[Test]
    public function a_brief_names_the_work_of_the_plan_it_was_done_in_as_it_was_approved(): void
    {
        $plan = $this->inForce(['name' => 'One plan', 'initiatives' => [['key' => 'step-1', 'name' => 'Open the harbour shop']]]);
        $this->begun(['name' => 'Another plan', 'initiatives' => [['key' => 'step-1', 'name' => 'Close the online shop']]]);
        $this->say('POST', "plans/{$plan}/versions")->assertCreated();
        $this->say('PATCH', "plans/{$plan}/versions/2", ['revision' => 1, 'initiatives' => [['key' => 'step-1', 'name' => 'Open two shops']]])->assertOk();
        $this->say('POST', "plans/{$plan}/steps", ['initiative' => 'step-1', 'state' => 'done', 'on' => '2026-07-14'])->assertCreated();

        $part = $this->unattended($this->ours, fn () => app(PlansTold::class)->part(new BriefAsk(app(CompanyKnowledge::class)->of($this->ours), DateRange::of('2026-07-01', '2026-07-31'))));
        $this->assertContains('Work done: Open the harbour shop', array_map(static fn ($one): string => $one->said->in('en'), $part->facts));
        $this->assertCount(2, $part->facts);
    }

    /** A plan that rests on one figure that is watched. Its goal is over within a month, so that no review speaks of it. */
    private function watched(): int
    {
        $this->weSold('2026-01-01', '2026-06-30', '1000');

        return $this->inForce(['name' => 'A plan that is watched', 'objectives' => $this->counted(['baseline_on' => '2026-07-01', 'baseline' => '3', 'target' => '3', 'target_on' => '2026-07-31'])['objectives'], 'initiatives' => [], 'assumptions' => [self::WATCHED]]);
    }

    /** @param  array<string, string>  $with */
    private function counted(array $with): array
    {
        return ['objectives' => [['key' => 'shops', 'name' => 'Open shops', 'key_results' => [['key' => 'open', 'name' => 'Shops open', 'measure' => 'counted', 'unit' => 'shops', 'baseline_on' => '2026-07-01', 'target_on' => '2027-06-30', ...$with]]]], 'initiatives' => []];
    }

    /** A day on which the month before it is over, and what was sold in that month. */
    private function month(string $day, string $sold): void
    {
        $this->travelTo($day.' 09:00:00');
        $month = now()->subMonthNoOverflow()->format('Y-m');
        $this->weSold($month.'-01', $month.'-01', $sold);
    }

    /** @return array<string, int> */
    private function looked(): array
    {
        return $this->unattended($this->ours, fn (): array => app(PlansAtWork::class)->review(app(CompanyKnowledge::class)->of($this->ours), now()->addMinutes(5)->toDateTimeImmutable()));
    }

    /** @return list<string> what the open review of a plan holds after another look */
    private function foundIn(int $plan): array
    {
        $this->looked();
        $newest = $this->say('GET', "plans/{$plan}/reviews")->json('data.0');

        return ($newest['state']['value'] ?? null) === 'open' ? array_column($newest['found'], 'kind') : [];
    }

    private function setAside(int $plan): void
    {
        $id = $this->say('GET', "plans/{$plan}/reviews")->json('data.0.id');
        $this->say('POST', "plans/{$plan}/reviews/{$id}/set-aside", ['because' => 'A small matter'])->assertOk();
    }

    /** @return list<string> how the goals of the first plan stand in the list of plans */
    private function states(): array
    {
        return array_values(array_map(static fn (array $one): string => $one['state']['value'], array_filter($this->say('GET', 'plans')->json('data.0.results'), static fn (array $one): bool => $one['count'] > 0)));
    }
}
