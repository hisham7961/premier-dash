<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Academy;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Academy\Exercise;
use App\Domain\Workforce\Academy\Exercises;
use App\Http\Resources\Workforce\AcademyWords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** Whoever reads a trial reads words: what was looked at, what had to come and what came, in their own language. */
final class WhatATrialSaysTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-06 08:00:00');
        $this->openTheOffices([P::WORKFORCE_TRAIN, P::FINANCE_VIEW]);
    }

    #[Test]
    public function every_place_an_exercise_looks_at_has_a_name_in_arabic_and_no_key_in_it(): void
    {
        foreach ($this->all() as $one) {
            foreach (array_keys($one->expects) as $at) {
                $said = AcademyWords::place((string) $at);
                $this->assertDoesNotMatchRegularExpression('/[_]|[a-z]\.[a-z]/', $said['en'], $one->key.' '.$at);
                // The name of a class is a letter; anything longer is a word nobody translated.
                $this->assertDoesNotMatchRegularExpression('/[A-Za-z]{2,}/', $said['ar'], $one->key.' '.$at);
            }
        }
    }

    #[Test]
    public function a_key_that_has_to_come_is_said_in_words_and_an_amount_stays_an_amount(): void
    {
        foreach ($this->all() as $one) {
            foreach ($one->expects as $at => $is) {
                $place = explode('.', (string) $at)[0];
                $isAKey = in_array($place, ['state', 'why', 'source', 'unknown', 'finding'], true) || in_array($is, ['yes', 'no'], true) || str_starts_with((string) $is, '?');
                $said = AcademyWords::value((string) $at, (string) $is);
                $isAKey ? $this->assertMatchesRegularExpression('/\p{Arabic}/u', $said['ar'] ?? '', "{$one->key} {$at} {$is}") : $this->assertNull($said, "{$one->key} {$at} {$is}");
            }
        }

        $this->assertSame('Net profit, the days before', AcademyWords::place('figure.net_profit.before')['en']);
        $this->assertSame('Sales by product: Olive soap: Gross profit', AcademyWords::place('row.sales_by_product.Olive.gross_profit')['en']);
    }

    #[Test]
    public function whoever_sets_an_exercise_sees_the_books_it_is_worked_out_from_and_nothing_of_the_neighbour(): void
    {
        $told = $this->asks('academy/practice?skill=commerce')->assertOk()->assertDontSee('Candle')->assertDontSee('Lantern')->json('data');
        $this->assertSame(['Practice Soap House'], array_column(array_column($told['companies'], 'name'), 'en'));
        $rows = $told['companies'][0]['rows'];
        // 100 olive at 4.000 and 50 laurel at 6.000 are 700.000, of which 500.000 came.
        $this->assertSame([['2026-06-04', '700.000'], ['2026-06-20', '500.000']], array_values(array_map(static fn (array $one): array => [$one['on'], $one['amount']],
            array_filter($rows, static fn (array $one): bool => str_contains($one['what']['en'], 'Harbour Hotel')))));
        $this->assertStringContainsString('100 × Practice Olive Soap at 4.000, 50 × Practice Laurel Soap at 6.000', implode(' ', array_column(array_column($rows, 'what'), 'en')));
        $this->assertStringContainsString('فاتورة', implode(' ', array_column(array_column($rows, 'what'), 'ar')));

        // The books move with the calendar, so two days are asked as a month; a record nobody can name yet is not asked for.
        $this->assertSame([['from', 'month']], array_map(static fn (array $one): array => [$one['key'], $one['type']], $told['skill']['asks']));
        $this->assertContains('figure.revenue', array_column($told['skill']['places'], 'at'));
        $this->assertNotContains('document_id', array_column($this->asks('academy/practice?skill=contract_review')->json('data.skill.asks'), 'key'));
        $this->asks('academy/practice?skill=nothing_of_the_kind')->assertNotFound();
        $this->callAs($this->stranger, 'GET', "/api/v1/workforce/offices/{$this->oursOffice->id}/academy/practice")->assertNotFound();
    }

    #[Test]
    public function an_exercise_of_the_office_is_told_with_what_it_asks_in_words(): void
    {
        $says = ['kind' => 'arithmetic', 'skill' => 'commerce', 'title' => 'Orders of last month', 'input' => ['from' => '@last.from', 'to' => '@last.to'], 'expects' => [['at' => 'figure.revenue', 'is' => '830.000 KWD']], 'reckoning' => 'By hand'];
        $made = $this->callAs($this->insider, 'POST', "/api/v1/workforce/offices/{$this->oursOffice->id}/academy/exercises", $says)->assertCreated()->json('data');
        $this->assertSame([['Period', 'The month before this one']], array_map(static fn (array $one): array => [$one['name']['en'], $one['said']['en']], $made['asked']));
        $this->assertSame(['المبيعات', null], [$made['expects'][0]['what']['ar'], $made['expects'][0]['said']]);
    }

    #[Test]
    public function a_list_says_whether_its_reader_may_write_something_new(): void
    {
        $reader = $this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id]);

        foreach (['materials', 'exercises', 'curricula'] as $one) {
            $this->asks('academy/'.$one)->assertOk()->assertJsonPath('meta.may.teach', true);
            $this->callAs($reader, 'GET', "/api/v1/workforce/offices/{$this->oursOffice->id}/academy/{$one}")->assertOk()->assertJsonPath('meta.may.teach', false);
        }

        // Only a right the reader holds is offered as one a paper rests on.
        $this->assertContains(P::FINANCE_VIEW, array_column($this->asks('academy/choices')->json('data.rights'), 'key'));
        $this->assertNotContains(P::FINANCE_VIEW_PROFIT, array_column($this->asks('academy/choices')->json('data.rights'), 'key'));
    }

    /** @return list<Exercise> */
    private function all(): array
    {
        return [...array_merge(...array_values(Exercises::bySkill())), ...Exercises::ofEverybody()];
    }

    private function asks(string $at): TestResponse
    {
        return $this->callAs($this->insider, 'GET', "/api/v1/workforce/offices/{$this->oursOffice->id}/{$at}");
    }
}
