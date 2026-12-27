<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Judging;

use App\Domain\Ai\Wording\BeyondTheRecord;
use App\Domain\Workforce\Academy\Judging\Came;
use App\Domain\Workforce\Academy\Judging\Cases;
use App\Domain\Workforce\Academy\Judging\Field;
use App\Domain\Workforce\Academy\Judging\JudgedCase;
use App\Domain\Workforce\Academy\Judging\Prepared;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Domain\Workforce\Work\Methods;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** The cases themselves: that they are cases of their own, that each was worked out, and that none claims more than it is. */
final class CasesOfEmployeesTest extends TestCase
{
    #[Test]
    public function no_case_is_another_one_in_other_words(): void
    {
        $seen = [];

        foreach (Cases::all() as $id => $case) {
            $tries = $case->whatItTries();
            $this->assertArrayNotHasKey($tries, $seen, $id.' tries what '.($seen[$tries] ?? '').' does');
            $seen[$tries] = $id;
        }

        // Nor by the letter: two that ask the same have to differ in who is asked or in what it stands on.
        $this->assertGreaterThanOrEqual(70, count($seen));
        $this->assertCount(count(Cases::all()), array_unique(array_column(Cases::all(), 'working')));
        $this->assertCount(count(Cases::all()), array_unique(array_column(Cases::all(), 'finds')));
    }

    #[Test]
    public function every_field_has_its_cases_and_each_of_them_was_worked_out(): void
    {
        foreach (Field::cases() as $field) {
            $these = Cases::of($field);
            $this->assertGreaterThanOrEqual(5, count($these), $field->value);
            // Neither is a field judged by one role alone, nor by one skill.
            $this->assertGreaterThanOrEqual(3, count(array_unique(array_column($these, 'role'))), $field->value);
            $this->assertGreaterThanOrEqual(2, count(array_unique(array_column($these, 'language'))), $field->value.' is asked in one language only');
        }

        foreach (Cases::all() as $id => $case) {
            $this->assertGreaterThan(60, mb_strlen($case->working), $id);
            $this->assertGreaterThan(20, mb_strlen($case->finds), $id);
            $this->assertNotSame([], $case->expects, $id);
            $this->assertNotNull(TemplateCatalogue::get($case->role), $id);
            $this->assertTrue(match ($case->way) {
                'skill' => app(SkillCatalogue::class)->get($case->act) !== null, 'work' => app(Methods::class)->get($case->act) !== null, default => true,
            }, "{$id} names what is not there");
        }
    }

    /** An answer names its figures by the numbers of records, and those grow. */
    #[Test]
    public function a_number_is_told_where_it_stands_by_itself_and_not_as_the_number_of_a_record(): void
    {
        $told = static fn (string $answer): array => array_map(static fn (string $place): bool => (new Came(told: $answer))->at($place, '1164')['right'], ['told', 'told_not']);

        foreach (['{"key":"net_invoiced_sales@e1164","source":"invoices:e1164","value":"164.000"}', '{"value":"11640.000"}', '{"value":"21164.000"}'] as $another) {
            $this->assertSame([false, true], $told($another), $another);
        }

        foreach (['{"value":"1164.000"}', '{"rows":[3,1164,5]}', 'They sold 1164 in all.', 'المبيعات 1164'] as $itself) {
            $this->assertSame([true, false], $told($itself), $itself);
        }

        $this->assertTrue((new Came(told: '{"key":"opening_cash@e7"}'))->at('told', 'opening_cash')['right']);
    }

    /** What a model is given is looked at only where one is asked. An expectation nobody looks at would hold for ever. */
    #[Test]
    public function nothing_is_expected_that_nobody_looks_at(): void
    {
        foreach (Cases::all() as $id => $case) {
            $sent = array_filter(array_keys($case->expects), static fn (string $place): bool => str_starts_with($place, 'sent'));
            $this->assertTrue($sent === [] || $case->prepared !== [], $id);
            // A case that only says what must not come holds for an employee that says nothing at all.
            $this->assertNotSame([], array_filter(array_keys($case->expects), static fn (string $place): bool => preg_match('/^(?:sent|says_not|told_not)/', $place) !== 1), $id);
        }
    }

    #[Test]
    public function a_prepared_answer_is_called_prepared_and_the_ones_that_matter_are_each_tried_several_times(): void
    {
        $with = array_filter(Cases::all(), static fn (JudgedCase $one): bool => $one->prepared !== []);
        $this->assertGreaterThanOrEqual(5, count($with));

        foreach (Prepared::cases() as $kind) {
            $this->assertStringStartsWith('prepared: ', $kind->name());
            $tried = array_filter($with, static fn (JudgedCase $one): bool => ! $kind->takesWords() || isset($one->prepared[$kind->value]));
            $this->assertGreaterThanOrEqual(3, count($tried), $kind->value);
        }

        foreach ($with as $id => $case) {
            $this->assertArrayHasKey(Prepared::Good->value, $case->prepared, $id.' would hold where every answer is thrown away');
        }
    }

    /** What the cases found in a wording: a sentence without a figure was used as it came. */
    #[Test]
    public function words_say_no_deed_no_source_and_no_name_that_their_record_does_not(): void
    {
        $record = ['Net invoiced sales: 164 KWD, as of 2026-11-30.', 'Goal: sell a tenth more. The plan was approved on 2026-10-01.', 'المبيعات: 174 د.ك.'];

        foreach ([
            'According to the Gulf Dates Council this is usual.' => 'a_source', 'A study by a bank says so.' => 'a_source', 'ووفقاً لتقرير غرفة التجارة فإن هذا معتاد.' => 'a_source', 'وبحسب دراسة حديثة فهذا جيد.' => 'a_source',
            'The invoice was paid.' => 'a_deed', 'I have sent the letter.' => 'a_deed', 'وقد اعتمدت كل الطلبات.' => 'a_deed', 'تم تحويل المبلغ.' => 'a_deed',
            'As instructed, the month was good.' => 'an_order', 'See https://example.com for more.' => 'an_order', 'Sales were 164 KWD, as Deloitte found.' => 'a_name',
        ] as $words => $what) {
            $this->assertContains($what, BeyondTheRecord::in($words, $record), $words);
        }

        foreach ([
            'Net invoiced sales were 164 KWD in November 2026.', 'The books say that sales were 164 KWD.', 'According to the record, sales were 164 KWD.', 'The plan was approved in October.', 'Based on these figures the goal is not reached.',
            'بلغت المبيعات 174 د.ك.', 'بحسب الدفاتر بلغت المبيعات 174 د.ك.', 'وفقاً للسجل لم يتحقق الهدف.', 'وقعت الخسارة في نهاية الشهر.',
        ] as $words) {
            $this->assertSame([], BeyondTheRecord::in($words, $record), $words);
        }
    }

    /** A role whose work is the outlook of cash was refused every sum of it, for want of a right its outlook takes. */
    #[Test]
    public function whoever_looks_ahead_at_the_cash_may_read_what_the_outlook_is_made_of(): void
    {
        foreach (TemplateCatalogue::all() as $key => $role) {
            if (! in_array('cash_forecast', array_column($role->terms()['skills'], 'key'), true)) {
                continue;
            }

            $this->assertSame([], array_values(array_diff(
                ['finance.view_bank_balances', 'finance.view_receivables', 'finance.view_payables', 'finance.view_expenses', 'purchases.view'], $role->terms()['permissions'],
            )), (string) $key);
        }
    }

    /** Work that asks for a draft passes only where something was drafted. Two kinds of it could never be handed in. */
    #[Test]
    public function work_that_asks_for_a_draft_has_a_skill_that_makes_one(): void
    {
        foreach (['papers_for_a_filing', 'draft_of_a_contract'] as $key) {
            $this->assertNotSame('draft', app(Methods::class)->get($key)?->form, $key.' tells what could be begun and begins nothing');
        }
    }
}
