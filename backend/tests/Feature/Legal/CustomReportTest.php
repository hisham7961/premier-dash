<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\MetricRegistry;
use App\Models\Company;
use App\Models\ReportExport;
use App\Models\SavedAnalysis;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsBooks;
use Tests\TestCase;

/** A report put together for an authority: kept as a question, answered for whoever asks. */
class CustomReportTest extends TestCase
{
    use KeepsBooks;
    use RefreshDatabase;

    private Company $first;

    private Company $second;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [, $this->first, $this->second] = $this->seedCompanies();
        $this->second->update(['currency_code' => 'KWD']);
        $this->author = $this->userWithEverything([$this->first->id, $this->second->id]);

        foreach ([[$this->first, '100.000', '5.000'], [$this->second, '40.000', '2.000']] as [$company, $untaxed, $tax]) {
            $this->document($company, '2026-11-10', $untaxed, $tax);
        }
    }

    #[Test]
    public function a_colleague_is_answered_for_their_own_companies(): void
    {
        $id = $this->saved(['shared' => true]);
        $colleague = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::REPORTS_VIEW, Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE,
        ], [$this->second->id]);

        $mine = $this->actingAs($this->author)->getJson($this->acrossCompanies("/api/v1/legal/custom-reports/{$id}/run"))->assertOk();
        self::assertSame(['First Company', 'Second Company'], array_column($mine->json('data.rows'), 0));

        $theirs = $this->actingAs($colleague)->getJson("/api/v1/legal/custom-reports/{$id}/run")->assertOk();
        self::assertSame(['Second Company'], array_column($theirs->json('data.rows'), 0));
        self::assertSame('2.000', $theirs->json('data.rows.0.1'));
        self::assertSame('draft', $theirs->json('meta.artifact_class'));

        // Theirs to run and not theirs to change.
        $this->actingAs($colleague)->deleteJson("/api/v1/legal/custom-reports/{$id}")->assertNotFound();
        SavedAnalysis::query()->whereKey($id)->update(['shared' => false]);
        $this->actingAs($colleague)->getJson("/api/v1/legal/custom-reports/{$id}/run")->assertNotFound();
    }

    #[Test]
    public function a_figure_that_was_withdrawn_stops_the_report_and_is_named(): void
    {
        $id = $this->saved();
        $row = SavedAnalysis::query()->findOrFail($id);
        $definition = $row->definition;
        $definition['figures'][] = 'a_figure_of_last_year';
        $definition['names']['a_figure_of_last_year'] = ['en' => 'Stamp duty charged', 'ar' => 'رسم الطوابع المحصّل'];
        $row->update(['definition' => $definition]);

        $answer = $this->actingAs($this->author)->getJson($this->acrossCompanies("/api/v1/legal/custom-reports/{$id}/run"))->assertOk();
        self::assertSame([], $answer->json('data.rows'));
        self::assertFalse($answer->json('meta.report.may_be_run'));
        self::assertSame('a_figure_was_withdrawn', $answer->json('meta.report.problems.0.code'));
        self::assertStringContainsString('Stamp duty charged', $answer->json('meta.report.problems.0.message'));
        self::assertStringContainsString('رسم الطوابع المحصّل', $answer->json('meta.report.problems.0.message_ar'));
        self::assertCount(2, $answer->json('meta.report.figures'), 'the withdrawn figure is still listed');

        $this->postJson("/api/v1/legal/custom-reports/{$id}/export")->assertUnprocessable()->assertJsonPath('error', 'unrunnable');
        self::assertSame(0, ReportExport::query()->count());

        // Nor can it be saved again with the figure still in it.
        $this->putJson("/api/v1/legal/custom-reports/{$id}", ['name' => 'Levies', 'figures' => $definition['figures']])
            ->assertUnprocessable()->assertJsonPath('details.0.en', $answer->json('meta.report.problems.0.message'));
    }

    #[Test]
    public function a_figure_a_reader_may_not_see_is_not_named_to_them(): void
    {
        $id = $this->saved(['shared' => true, 'name' => 'Figures for the registry']);
        $reader = $this->userWith([Permissions::LEGAL_VIEW, Permissions::REPORTS_VIEW], [$this->first->id]);

        $answer = $this->actingAs($reader)->getJson("/api/v1/legal/custom-reports/{$id}/run")->assertOk();
        self::assertSame('not_all_yours_to_read', $answer->json('meta.report.problems.0.code'));
        self::assertSame([null], array_column($answer->json('meta.report.figures'), 'label'));
        self::assertStringNotContainsStringIgnoringCase('tax', (string) $answer->getContent());
    }

    #[Test]
    public function the_file_is_the_same_table_and_says_it_is_a_draft(): void
    {
        Storage::fake((string) config('premier.exports.disk'));
        $id = $this->saved();
        $shown = $this->actingAs($this->author)->getJson($this->acrossCompanies("/api/v1/legal/custom-reports/{$id}/run"))->json('data.rows');

        $made = $this->postJson($this->acrossCompanies("/api/v1/legal/custom-reports/{$id}/export"))->assertCreated();
        $export = ReportExport::query()->findOrFail($made->json('data.id'));
        $file = (string) $export->file()?->contents();

        self::assertSame('draft', $export->artifact_class);
        self::assertStringContainsString('submitted to nobody', $file);
        // The list of exports calls the file by the report's name, which the report may outlive.
        self::assertSame('Levies', $export->filters['report_name']);
        self::assertSame('Levies', $this->getJson($this->acrossCompanies('/api/v1/exports'))->json('data.recent.0.name'));

        foreach ($shown as [$company, $tax]) {
            self::assertMatchesRegularExpression('/'.$company.'"?,"?'.preg_quote($tax, '/').'/', $file);
        }

        $this->get($made->json('data.download_url'))->assertOk();
    }

    #[Test]
    public function what_cannot_be_answered_is_not_kept(): void
    {
        $this->actingAs($this->author);

        foreach ([
            'no_figure_chosen' => ['figures' => array_slice(MetricRegistry::ids(), 0, 13)],
            'a_figure_was_withdrawn' => ['figures' => ['nothing_by_this_name']],
            'a_figure_does_not_split_that_way' => ['figures' => ['tax_collected'], 'grouping' => ['warehouse']],
            'period_not_readable' => ['figures' => ['tax_collected'], 'range' => 'custom', 'start' => '2026-02-30', 'end' => '2026-03-01'],
            // A package holds several tables, and a report is one.
            'unknown_format' => ['figures' => ['tax_collected'], 'format' => 'zip'],
        ] as $code => $input) {
            $this->postJson('/api/v1/legal/custom-reports', ['name' => 'Levies', ...$input])
                ->assertUnprocessable()->assertJsonPath('problems.0', $code);
        }

        self::assertSame(0, SavedAnalysis::query()->count());
    }

    private function saved(array $with = []): int
    {
        return (int) $this->actingAs($this->author)->postJson('/api/v1/legal/custom-reports', [
            'name' => 'Levies', 'figures' => ['tax_collected'], 'grouping' => ['company'],
            'range' => 'custom', 'start' => '2026-11-01', 'end' => '2026-11-30', 'format' => 'csv', ...$with,
        ])->assertCreated()->json('data.id');
    }
}
