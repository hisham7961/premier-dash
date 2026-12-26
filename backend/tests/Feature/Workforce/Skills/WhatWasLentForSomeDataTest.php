<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Skills;

use App\Domain\Access\Permissions as P;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Grants;
use App\Domain\Workforce\Governance\FieldsLent;
use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\SkillResult;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceGrant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsLegalDocuments;
use Tests\Support\SkillWorld;
use Tests\TestCase;

/** A permission lent for some kinds of data opens those and no other, and the answer names what is not in it. */
final class WhatWasLentForSomeDataTest extends TestCase
{
    use KeepsLegalDocuments;
    use RefreshDatabase;
    use SkillWorld;

    private const MAY = ['from' => '2026-05-01', 'to' => '2026-05-31'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheSkills();
        $this->mirror('ours')->invoice('S/1', '2026-05-04', ['untaxed' => '1000.500']);
    }

    #[Test]
    public function an_answer_read_with_it_is_given_without_the_other_kinds_and_says_which(): void
    {
        $one = $this->employeeWith($this->oursOffice, ['financial_analysis'], [P::REPORTS_VIEW]);
        self::assertSame('beyond_its_terms', $this->useAs($one, $this->oursOffice, 'financial_analysis', self::MAY)->why);

        $grant = $this->lend($one, ['numbers', 'days']);
        $result = $this->useAs($one, $this->oursOffice, 'financial_analysis', self::MAY);
        self::assertSame(SkillResult::DONE, $result->state);
        self::assertStringNotContainsString('1000.5', (string) json_encode([$result->figures, $result->tables, $result->findings, $result->words]));
        self::assertContains('left_out_money', $result->unknown);
        self::assertSame([], $result->findings);

        // Whoever cannot leave the other kinds out, like what the company remembers, is not told that it holds it.
        $beside = fn (): array => app(Grants::class)->besideTheCeiling(ActingFor::employee($one, $this->insider, $this->oursOffice, self::MAY));
        self::assertSame([], $beside());

        // Lent once more without a limit, or named in its terms, nothing is held back.
        $this->pastTheDoors(static fn () => $grant->forceFill(['fields' => []])->save());
        self::assertSame([P::FINANCE_VIEW], $beside());
        self::assertStringContainsString('1000.5', (string) json_encode($this->useAs($one, $this->oursOffice, 'financial_analysis', self::MAY)->tables));
        $this->pastTheDoors(static fn () => $grant->forceFill(['fields' => ['days']])->save());
        self::assertStringNotContainsString('1000.5', (string) json_encode($this->useAs($one, $this->oursOffice, 'financial_analysis', self::MAY)->tables));
        $this->pastTheDoors(static function () use ($one): void {
            $next = $one->version->replicate()->forceFill(['number' => 2, 'terms' => ['permissions' => [P::REPORTS_VIEW, P::FINANCE_VIEW]] + $one->version->terms]);
            $next->save();
            $one->forceFill(['version_id' => $next->id])->save();
        });
        self::assertStringContainsString('1000.5', (string) json_encode($this->useAs($one, $this->oursOffice, 'financial_analysis', self::MAY)->tables), 'Its terms name it by now.');
    }

    #[Test]
    public function what_leaves_something_behind_is_not_done_with_a_part_of_a_permission(): void
    {
        $one = $this->employeeWith($this->oursOffice, ['decision_draft'], [P::STRATEGY_VIEW]);
        $grant = $this->lend($one, ['names'], P::STRATEGY_PREPARE);
        self::assertSame('beyond_its_terms', $this->useAs($one, $this->oursOffice, 'decision_draft', self::somethingFor('decision_draft'))->why);
        $this->pastTheDoors(static fn () => $grant->forceFill(['fields' => []])->save());
        self::assertSame(SkillResult::DONE, $this->useAs($one, $this->oursOffice, 'decision_draft', self::somethingFor('decision_draft'))->state);
    }

    #[Test]
    public function each_kind_is_told_by_its_cells_and_a_figure_without_a_unit_is_taken_for_both(): void
    {
        $label = ['en' => 'Invented', 'ar' => 'مبتكر'];
        $cell = static fn (string $value, ?string $unit, ?string $currency = null): array => ['value' => $value, 'unit' => $unit, 'currency' => $currency];
        $column = static fn (string $key, string $kind): array => ['key' => $key, 'kind' => $kind, 'label' => $label];
        $result = new SkillResult(
            SkillResult::DONE,
            figures: [new Figure('sold', $label, '12.5', 'money', 'KWD'), new Figure('orders', $label, '3', 'count'), new Figure('odd', $label, '7')],
            tables: [['key' => 'buyers', 'title' => $label, 'columns' => [$column('buyer', 'text'), $column('on', 'day'), $column('sum', 'figure'), $column('pieces', 'figure')],
                'rows' => [['buyer' => 'Huda Trading', 'on' => '2026-05-04', 'sum' => $cell('9', 'money', 'KWD'), 'pieces' => $cell('2', 'count')]]]],
            findings: [['key' => 'most', 'words' => ['en' => 'Huda Trading bought for 9 KWD', 'ar' => 'مبتكر'], 'severity' => null, 'rests_on' => []]],
            sources: [['kind' => 'customer', 'id' => 5, 'title' => 'Huda Trading', 'as_of' => null]],
        );

        $only = FieldsLent::only($result, ['numbers', 'days']);
        self::assertSame(['orders'], array_map(static fn (Figure $one): string => $one->key, $only->figures));
        self::assertSame([['on' => '2026-05-04', 'pieces' => $cell('2', 'count')]], $only->tables[0]['rows']);
        self::assertSame(['on', 'pieces'], array_column($only->tables[0]['columns'], 'key'));
        self::assertSame(['left_out_money', 'left_out_names', 'left_out_sentences'], $only->unknown);
        self::assertStringNotContainsString('Huda', (string) json_encode($only));
        self::assertSame($result, FieldsLent::only($result, FieldsLent::ALL));
    }

    #[Test]
    public function with_the_names_of_things_the_words_of_a_paper_are_not_given_and_that_is_said(): void
    {
        Storage::fake('local');
        [$this->cedar, $this->cedarBooks] = [$this->ours, $this->books['ours']];
        $paper = (int) $this->file($this->pdf(["TAX REGISTRATION CERTIFICATE\nReference: TRN-5550001\nPrice 48250.000 KWD each month from 2026-03-01."]), 'paper.pdf', ['classification' => DocumentCategory::TAX_CERTIFICATE])['id'];
        $one = $this->employeeWith($this->oursOffice, ['read_document'], [P::REPORTS_VIEW]);
        $grants = array_map(fn (string $right): WorkforceGrant => $this->lend($one, ['names'], $right), [P::LEGAL_VIEW, P::LEGAL_VIEW_SENSITIVE_PARTIES, P::LEGAL_VIEW_PRIVILEGED, P::LEGAL_VIEW_FINANCIAL_EXPOSURE]);

        $read = $this->useAs($one, $this->oursOffice, 'read_document', ['document_id' => $paper]);
        self::assertStringNotContainsString('48250', (string) json_encode($read));
        self::assertContains('left_out_sentences', $read->unknown);

        array_walk($grants, fn (WorkforceGrant $grant) => $this->pastTheDoors(static fn () => $grant->forceFill(['fields' => []])->save()));
        self::assertStringContainsString('48250', (string) json_encode($this->useAs($one, $this->oursOffice, 'read_document', ['document_id' => $paper])->tables));
    }

    #[Test]
    public function a_text_is_a_name_only_where_its_column_holds_names_and_the_day_of_a_figure_is_a_day(): void
    {
        $label = ['en' => 'Invented', 'ar' => 'مبتكر'];
        $column = static fn (string $key, string $kind): array => ['key' => $key, 'kind' => $kind, 'label' => $label];
        $result = new SkillResult(
            SkillResult::DONE,
            figures: [new Figure('orders', $label, '3', 'count', asOf: '2026-05-31')],
            tables: [['key' => 'risks', 'title' => $label, 'columns' => [$column('customer', 'text'), $column('reason', 'text'), $column('path', 'link'), $column('month', 'link'), $column('odd', 'figure')],
                'rows' => [['customer' => 'Huda Trading', 'reason' => 'Owes 9 KWD since May', 'path' => '/customers/5', 'month' => '/sales?from=2026-05-01', 'odd' => 'nine dinars']]]],
            sources: [['kind' => 'paper', 'id' => 5, 'title' => 'A paper', 'as_of' => '2026-05-31']],
            coverage: ['covered' => 0, 'of' => 31, 'what' => 'days'],
        );

        $only = FieldsLent::only($result, ['names', 'numbers']);
        self::assertSame([['customer' => 'Huda Trading', 'path' => '/customers/5']], $only->tables[0]['rows']);
        self::assertSame(['3', null], [$only->figures[0]->value, $only->figures[0]->asOf]);
        self::assertSame(['kind' => 'paper', 'id' => 5, 'title' => 'A paper', 'as_of' => null], array_replace(['kind' => null, 'id' => null, 'title' => null], $only->sources[0]));
        self::assertSame(['left_out_days', 'left_out_sentences'], $only->unknown);
        // How much was read is said whatever was lent.
        self::assertSame($result->coverage, $only->coverage);
        self::assertSame('2026-05-31', FieldsLent::only($result, ['days'])->sources[0]['as_of']);
    }

    /** @param  list<string>  $fields */
    private function lend(WorkforceDeployment $to, array $fields, string $permission = P::FINANCE_VIEW): WorkforceGrant
    {
        $where = "/api/v1/workforce/offices/{$this->oursOffice->id}/";
        $asked = $this->callAs($this->insider, 'POST', $where."governance/employees/{$to->id}/grants", ['permissions' => [$permission], 'fields' => $fields, 'purpose' => 'Invented', 'because' => 'Invented', 'days' => 2])->assertCreated()->json('data');
        $digest = $this->callAs($this->owner, 'GET', $where.'approvals/'.$asked['approval_id'])->assertOk()->json('data.digest');
        $this->callAs($this->owner, 'POST', $where."approvals/{$asked['approval_id']}/approve", ['digest' => $digest])->assertOk();

        return $this->pastTheDoors(static fn (): WorkforceGrant => WorkforceGrant::query()->findOrFail($asked['id']));
    }
}
