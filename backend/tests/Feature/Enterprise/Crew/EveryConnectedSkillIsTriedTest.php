<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Crew;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Academy\Answer;
use App\Domain\Workforce\Academy\Examiner;
use App\Domain\Workforce\Academy\Exercises;
use App\Domain\Workforce\Academy\Place\PlaceOfPractice;
use App\Domain\Workforce\Academy\Place\Practice;
use App\Domain\Workforce\Academy\Place\TakenBack;
use App\Domain\Workforce\Skills\Ability;
use App\Domain\Workforce\Skills\Library\Connected;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Skills\Told;
use App\Models\AppSetting;
use App\Models\ConnectSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\CrewWorld;
use Tests\TestCase;

/** Every skill over the connectivity center: over data with one thing hidden in it, over data with nothing in it, and without a center. */
final class EveryConnectedSkillIsTriedTest extends TestCase
{
    use CrewWorld;
    use RefreshDatabase;

    /** What each has to find in the invented office, in words of its answer: the thing that is not in order. */
    private const array HIDDEN = [
        'campaign_diagnosis' => 'claim 7 orders together', 'margin_explained' => '95.000', 'settlement_check' => 'PAYOUT-1002', 'cash_followed' => 'PAYOUT-1002', 'consignment_followed' => '5 days later than expected', 'carrier_judged' => '40.000',
        'service_looked_at' => 'practice-shop was down', 'source_checked' => 'Practice Online Shop', 'figure_traced' => '200.000', 'promises_checked' => 'took more than agreed', 'losses_sought' => '2.200',
        'change_tried' => '10.000',
    ];

    #[Test]
    public function each_finds_the_one_thing_that_is_not_in_order_on_whatever_day_it_is_asked(): void
    {
        $this->openTheCrew();

        foreach (['2026-08-01', '2026-08-31', '2027-02-28'] as $day) {
            $this->travelTo($day.' 08:00:00');
            $this->practises(function (Practice $at, TakenBack $back) use ($day): void {
                $wrong = [];

                foreach (app(Examiner::class)->examine(array_merge(...array_map(Exercises::of(...), self::keys())), $at, $back) as $one) {
                    $one->state === Answer::RIGHT || $wrong[$one->exercise->key] = $one->why.' '.json_encode(array_values(array_filter($one->points, static fn (array $its): bool => ! $its['right'])));
                }

                $this->assertSame([], $wrong, $day);

                foreach (self::HIDDEN as $skill => $words) {
                    $result = $at->use($skill, $at->said(['from' => '@last.from', 'to' => '@last.to'] + ($skill === 'figure_traced' ? ['figure' => 'store_sales'] : ($skill === 'change_tried' ? ['question' => 'marketing_budget', 'suppose' => [['lever' => 'margin', 'value' => '45']]] : []))));
                    $told = (string) json_encode($result, JSON_UNESCAPED_UNICODE);
                    $this->assertSame(SkillResult::DONE, $result->state, $skill);
                    $this->assertStringContainsString($words, $told, "{$day} {$skill} did not find it.");
                    $this->assertDoesNotMatchRegularExpression('/'.implode('|', array_map(preg_quote(...), Practice::OF_THE_NEIGHBOUR)).'/u', $told, "{$skill} told something of the neighbour.");
                    $this->assertNotContains('went_wrong', $result->unknown, $skill);
                    // What it rests on stands beside it: a source, how far it is known, and the version of the rule.
                    $grounds = array_filter($result->tables, static fn (array $one): bool => str_starts_with($one['key'], 'rests_on.'));
                    $this->assertNotSame([], $grounds, $skill);
                    $this->assertArrayHasKey('version', array_values($grounds)[0]['rows'][0], $skill);
                }
            });
        }
    }

    #[Test]
    public function over_data_with_nothing_in_it_nothing_is_found_and_no_amount_is_named(): void
    {
        $this->openTheCrew();
        ConnectSource::query()->withoutLegalEntityScope()->where('legal_entity_id', $this->ownBooks->id)->delete();

        foreach (self::keys() as $skill) {
            $result = $this->use($this->ownBooksOffice, $skill, $skill === 'figure_traced' ? ['figure' => 'store_sales'] : ($skill === 'change_tried' ? ['question' => 'marketing_budget'] : []));
            $this->assertContains($result->state, [SkillResult::NOTHING_FOUND, SkillResult::DONE], $skill);
            $this->assertNotContains('went_wrong', $result->unknown, $skill);
            $amounts = array_filter($result->figures, static fn ($one): bool => $one->value !== null && (float) $one->value !== 0.0);
            $this->assertSame([], array_values(array_map(static fn ($one): string => $one->key.' '.$one->value, $amounts)), $skill);

            foreach (['en', 'ar'] as $language) {
                $this->assertNotSame('', (string) json_encode(Told::result($result)), $language);
            }
        }
    }

    #[Test]
    public function where_the_center_is_off_each_says_so_and_none_is_tried(): void
    {
        $this->openTheCrew();
        AppSetting::set('enterprise.center', ['on' => false, 'since' => now()->toIso8601String(), 'by' => (int) $this->owner->id, 'reason' => null], 'enterprise');

        foreach (self::keys() as $skill) {
            $result = $this->use($this->oursOffice, $skill, $skill === 'figure_traced' ? ['figure' => 'store_sales'] : ($skill === 'change_tried' ? ['question' => 'marketing_budget'] : []));
            $this->assertNotSame(SkillResult::DONE, $result->state, $skill);
            $this->assertSame([], $result->figures, $skill);
            $this->assertStringContainsString('connectivity center', (string) json_encode(Told::result($result)), $skill);
        }

        $this->practises(function (Practice $at, TakenBack $back): void {
            foreach (app(Examiner::class)->examine(array_merge(...array_map(Exercises::of(...), self::keys())), $at, $back) as $one) {
                $this->assertSame([Answer::NOT_RUN, 'something_is_missing'], [$one->state, $one->why], $one->exercise->key);
            }
        });
    }

    /** @return list<string> */
    private static function keys(): array
    {
        return array_map(static fn (Ability $one): string => $one->definition()->key, Connected::skills());
    }

    private function practises(callable $work): void
    {
        $terms = $this->pastTheDoors(fn (): array => $this->employeeWith($this->oursOffice, self::keys())->version->terms);
        app(PlaceOfPractice::class)->with(['permissions' => P::all(), 'skills' => array_map(static fn (string $key): array => ['key' => $key, 'version' => 1], self::keys())] + $terms, false, $work);
    }
}
