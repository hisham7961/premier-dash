<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Products\ProductSafety;
use App\Models\AuditLog;
use App\Models\ProductAdverseEvent;
use App\Models\ProductComplianceProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsProductFiles;
use Tests\TestCase;

/**
 * The safety file of a product in a market, and the reports that it harmed somebody.
 */
final class ProductSafetyTest extends TestCase
{
    use KeepsProductFiles;
    use RefreshDatabase;

    /** Everything about a person, and not one of these may reach somebody without the permission. */
    private const PERSON = [
        'reporter_name' => 'Fixture Reporter',
        'reporter_contact' => 'reporter@example.test',
        'patient_description' => 'A fixture patient, forty',
        'narrative' => 'A rash on the left arm after one use',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->startWithOneProduct();
        $this->travelTo('2026-12-22 09:00:00');
    }

    private function safetyDocument(int $file, array $values): TestResponse
    {
        return $this->ask($this->clerk, 'POST', "product-files/{$file}/safety-documents", [
            'kind' => 'safety_assessment', 'title' => 'Fixture assessment', 'reviewed_by' => 'A fixture assessor',
            'reviewed_on' => '2026-01-01', ...$values,
        ]);
    }

    private function report(array $more = []): TestResponse
    {
        return $this->ask($this->clerk, 'POST', 'product-adverse-events', [
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->company->id, 'product_id' => $this->product->id,
            'jurisdiction_id' => $this->here->id, 'reported_on' => '2026-12-20', 'occurred_on' => '2026-12-18',
            'source' => 'consumer', 'severity' => 'serious', 'batch' => 'L-7', ...self::PERSON, ...$more,
        ]);
    }

    /** @return array<string, string> kind => state */
    private function safetyFile(int $file): array
    {
        return array_column($this->ask($this->reader, 'GET', "product-files/{$file}")->json('data.safety'), 'state', 'kind');
    }

    #[Test]
    public function each_safety_document_reads_held_stale_or_absent(): void
    {
        $file = $this->openFile();

        self::assertSame(['absent'], array_values(array_unique($this->safetyFile($file))));

        $this->safetyDocument($file, ['review_due_on' => '2027-01-01'])->assertCreated();
        $this->safetyDocument($file, ['kind' => 'stability_report', 'title' => 'Fixture stability', 'review_due_on' => '2026-12-21'])->assertCreated();

        $states = $this->safetyFile($file);
        self::assertSame('held', $states['safety_assessment']);
        self::assertSame('stale', $states['stability_report']);
        self::assertSame('absent', $states['safety_data_sheet']);

        // On the day it falls due it is still good; the day after, it is not.
        $this->travelTo('2027-01-01 09:00:00');
        self::assertSame('held', $this->safetyFile($file)['safety_assessment']);
        $this->travelTo('2027-01-02 09:00:00');
        self::assertSame('stale', $this->safetyFile($file)['safety_assessment']);

        // A fresh review takes the place of the old one.
        $this->safetyDocument($file, ['reviewed_on' => '2027-01-02', 'review_due_on' => '2028-01-02'])->assertCreated();
        self::assertSame('held', $this->safetyFile($file)['safety_assessment']);
    }

    #[Test]
    public function a_safety_document_nobody_reviewed_is_not_accepted(): void
    {
        $file = $this->openFile();

        $this->safetyDocument($file, ['reviewed_by' => null])->assertUnprocessable()->assertJsonValidationErrors('reviewed_by');
        self::assertSame(['a_safety_document_needs_its_reviewer_and_the_date'], app(ProductSafety::class)->recordDocument(
            ProductComplianceProfile::query()->withoutGlobalScopes()->findOrFail($file),
            ['kind' => 'safety_assessment', 'title' => 'Fixture', 'reviewed_by' => ' ', 'reviewed_on' => '2026-01-01'],
            $this->clerk,
        )[1]);
        self::assertSame(['the_end_is_before_the_start'], $this->safetyDocument($file, ['review_due_on' => '2025-12-31'])->assertUnprocessable()->json('problems'));
        self::assertSame('absent', $this->safetyFile($file)['safety_assessment']);
    }

    // ------------------------------------------------------------------ the person who was hurt

    #[Test]
    public function a_reader_sees_that_a_report_exists_and_nothing_about_the_person(): void
    {
        $id = $this->report()->assertCreated()->json('data.id');

        foreach (["product-adverse-events/{$id}", 'product-adverse-events', "products/{$this->product->id}"] as $path) {
            $answer = $this->ask($this->reader, 'GET', $path)->assertOk();

            foreach (self::PERSON as $value) {
                self::assertStringNotContainsString($value, (string) $answer->getContent(), $path);
            }
        }

        $one = $this->ask($this->reader, 'GET', "product-adverse-events/{$id}");
        self::assertSame('serious', $one->json('data.severity'));
        self::assertSame('Kuwait', $one->json('data.market'));
        self::assertTrue($one->json('data.personal_withheld'));

        foreach (ProductAdverseEvent::PERSONAL as $field) {
            self::assertSame(LegalFactKey::MASK, $one->json("data.personal.{$field}"), $field);
        }
    }

    #[Test]
    public function an_empty_report_is_masked_the_same_way_as_a_full_one(): void
    {
        $empty = $this->report(array_fill_keys(array_keys(self::PERSON), null))->assertCreated()->json('data.id');
        $full = $this->report()->assertCreated()->json('data.id');

        // Otherwise the mask itself says whether somebody wrote a name down.
        self::assertSame(
            $this->ask($this->reader, 'GET', "product-adverse-events/{$full}")->json('data.personal'),
            $this->ask($this->reader, 'GET', "product-adverse-events/{$empty}")->json('data.personal'),
        );
    }

    #[Test]
    public function whoever_opens_the_person_s_details_leaves_a_trace_that_does_not_repeat_them(): void
    {
        $id = $this->report()->assertCreated()->json('data.id');
        $assessor = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_ADVERSE_EVENTS], [(int) $this->company->id]);

        $this->ask($this->reader, 'GET', "product-adverse-events/{$id}")->assertOk();
        self::assertSame(0, AuditLog::query()->where('action', 'legal.product_adverse_event_opened')->count());

        $opened = $this->ask($assessor, 'GET', "product-adverse-events/{$id}")->assertOk();
        self::assertSame(self::PERSON['narrative'], $opened->json('data.personal.narrative'));
        self::assertFalse($opened->json('data.personal_withheld'));
        self::assertSame(1, AuditLog::query()->where('action', 'legal.product_adverse_event_opened')->where('user_id', $assessor->id)->count());

        $trail = AuditLog::query()->get()->toJson();

        foreach (self::PERSON as $value) {
            self::assertStringNotContainsString($value, $trail);
        }
    }

    #[Test]
    public function what_was_written_about_the_person_is_not_readable_in_the_database(): void
    {
        $id = $this->report()->assertCreated()->json('data.id');
        $row = (array) DB::table('product_adverse_events')->where('id', $id)->sole();

        foreach (array_keys(self::PERSON) as $field) {
            self::assertStringNotContainsString(self::PERSON[$field], (string) $row[$field], $field);
        }
    }

    #[Test]
    public function a_report_moves_one_step_at_a_time_and_an_assessment_has_a_conclusion(): void
    {
        $id = $this->report()->assertCreated()->json('data.id');
        $move = fn (array $body) => $this->ask($this->clerk, 'PATCH', "product-adverse-events/{$id}", $body);

        // Keeping the register is not enough to read or write a conclusion about a person.
        $move(['state' => 'under_assessment'])->assertForbidden();

        $this->clerk = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::LEGAL_VIEW_ADVERSE_EVENTS,
        ], [(int) $this->company->id]);

        self::assertSame(['a_report_does_not_move_from_there_to_there'], $move(['state' => 'assessed', 'assessment' => 'Early.'])->assertUnprocessable()->json('problems'));

        // Dropping it unread is a decision too, and has to be written down like one.
        self::assertSame(['an_assessment_needs_its_conclusion'], $move(['state' => 'closed'])->assertUnprocessable()->json('problems'));

        $move(['state' => 'under_assessment'])->assertOk();
        self::assertSame(['an_assessment_needs_its_conclusion'], $move(['state' => 'assessed'])->assertUnprocessable()->json('problems'));
        $move(['state' => 'assessed', 'assessment' => LegalFactKey::MASK])->assertUnprocessable();
        self::assertSame('Not caused by the product.', $move(['state' => 'assessed', 'assessment' => 'Not caused by the product.'])->assertOk()->json('data.personal.assessment'));

        self::assertSame(LegalFactKey::MASK, $this->ask($this->reader, 'GET', "product-adverse-events/{$id}")->json('data.personal.assessment'));

        // Assessed is not closed: it is still on the list of what is open until somebody closes it.
        $listed = fn (int $open): array => $this->ask($this->reader, 'GET', "product-adverse-events?open={$open}")->assertOk()->json('data.*.id');
        self::assertSame([[$id], []], [$listed(1), $listed(0)]);
        $move(['state' => 'closed'])->assertOk();
        self::assertSame([[], [$id]], [$listed(1), $listed(0)]);
    }

    #[Test]
    public function a_report_cannot_come_before_what_it_reports_and_belongs_to_one_company(): void
    {
        self::assertSame(['it_was_reported_before_it_happened'], $this->report(['occurred_on' => '2026-12-21'])->assertUnprocessable()->json('problems'));

        $id = $this->report()->assertCreated()->json('data.id');
        $stranger = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_ADVERSE_EVENTS], [(int) $this->otherCompany->id]);

        $this->ask($stranger, 'GET', "product-adverse-events/{$id}")->assertNotFound();
        self::assertSame([], $this->ask($stranger, 'GET', 'product-adverse-events')->json('data'));
    }

    #[Test]
    public function references_are_numbered_in_order_for_each_entity(): void
    {
        $first = $this->report()->json('data.reference');
        $second = $this->report()->json('data.reference');

        self::assertSame(['AE-2026-0001', 'AE-2026-0002'], [$first, $second]);
    }
}
