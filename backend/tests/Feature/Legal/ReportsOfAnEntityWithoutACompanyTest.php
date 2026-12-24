<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Closing\ClosingLifecycle;
use App\Domain\Legal\Closing\ClosingWorkspace;
use App\Domain\Legal\Guardrails\GuardedOperation;
use App\Domain\Reporting\Definition\LegalReports;
use App\Domain\Support\Figures;
use App\Http\Guardrails\GuardrailAnswer;
use App\Jobs\RunReportExport;
use App\Models\AuditLog;
use App\Models\ClosingPeriod;
use App\Models\IntercompanyArrangement;
use App\Models\LegalEntity;
use App\Models\LegalGuardrailDecision;
use App\Models\RelatedParty;
use App\Models\ReportExport;
use App\Models\ReportSchedule;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\GuardrailWorld;
use Tests\Support\KeepsBooksByHand;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/**
 * The files of a legal entity that is not on Odoo, for somebody who was let into nothing else.
 *
 * What is on its record leaves by every way a file is made: by hand, through a worker and on a
 * schedule. It is about that entity alone, and no figure of any company comes with it.
 */
final class ReportsOfAnEntityWithoutACompanyTest extends TestCase
{
    use GuardrailWorld;
    use KeepsBooksByHand;
    use RefreshDatabase;
    use WritesDatedLegalRecords;

    private LegalEntity $abroad;

    private LegalEntity $strangers;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake((string) config('premier.exports.disk', 'local'));
        $this->buildGuardrailWorld();
        $this->abroad = $this->notOnOdoo('Harborview Holdings');
        $this->strangers = $this->notOnOdoo('Saltmarsh Holdings');
        $this->registration($this->abroad, '2027-06-30', ['number' => 'HV-100']);
        $this->registration($this->strangers, '2027-06-30', ['number' => 'SM-200']);
        $this->registration($this->entity, '2027-06-30', ['number' => 'CT-300']);
    }

    #[Test]
    public function its_registers_are_exported_by_hand_and_nothing_of_the_business_is(): void
    {
        $reader = $this->letInto($this->abroad);

        $made = $this->actingAs($reader)->postJson('/api/v1/exports', ['report' => 'legal_licences', 'format' => 'csv', 'mode' => 'sync'])->assertCreated();
        self::assertSame([(int) $this->abroad->id], $made->json('data.filters.legal_entity_ids'));
        self::assertArrayNotHasKey('companies', $made->json('data.filters'));
        $this->isAboutTheEntityAbroadAlone((string) $this->get((string) $made->json('data.download_url'))->assertOk()->streamedContent());

        $this->postJson('/api/v1/exports', ['report' => 'products', 'format' => 'csv', 'mode' => 'sync'])->assertForbidden()->assertJsonPath('error', 'no_companies');
        self::assertSame(1, ReportExport::query()->count());

        // Whoever was let into nothing at all is refused the registers as well.
        $this->actingAs($this->letInto())->postJson('/api/v1/exports', ['report' => 'legal_licences', 'format' => 'csv', 'mode' => 'sync'])
            ->assertForbidden()->assertJsonPath('error', 'no_companies');
    }

    #[Test]
    public function a_worker_makes_it_about_what_was_asked_and_not_about_what_was_given_since(): void
    {
        Queue::fake();
        $reader = $this->letInto($this->abroad);
        $waiting = (int) $this->actingAs($reader)->postJson('/api/v1/exports', ['report' => 'legal_licences', 'format' => 'csv', 'mode' => 'async'])->assertAccepted()->json('data.id');

        // A company, and a second entity, that nobody had when the report was asked for.
        $reader->companies()->sync([$this->company->id]);
        $this->let($reader, $this->strangers);

        $made = $this->worked($waiting);
        self::assertSame([ReportExport::COMPLETED, null], [$made->status, $made->error]);
        self::assertSame([[], [(int) $this->abroad->id]], [app(CompanyContext::class)->ids(), app(LegalEntityContext::class)->ids()]);
        $this->isAboutTheEntityAbroadAlone($this->contentOf($made));

        // And once the entity is no longer theirs there is no file of it.
        $again = (int) $this->actingAs($reader->fresh())->postJson('/api/v1/exports', ['report' => 'legal_licences', 'format' => 'csv', 'mode' => 'async', 'entities' => [$this->abroad->id]])
            ->assertAccepted()->json('data.id');
        UserLegalEntityAccess::query()->where(['user_id' => $reader->id, 'legal_entity_id' => $this->abroad->id])->delete();
        self::assertSame(ReportExport::FAILED, $this->worked($again)->status);
    }

    #[Test]
    public function a_schedule_delivers_its_registers_and_says_why_it_cannot_deliver_the_business(): void
    {
        $reader = $this->letInto($this->abroad);
        $registers = $this->schedule($reader, 'legal_licences');
        $business = $this->schedule($reader, 'products');

        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();

        self::assertSame('delivered', $registers->refresh()->last_status, (string) $registers->last_reason);
        $this->isAboutTheEntityAbroadAlone($this->contentOf(ReportExport::query()->findOrFail($registers->last_export_id)));
        self::assertSame(['skipped', null], [$business->refresh()->last_status, $business->last_export_id]);
        self::assertSame('This account has no company access.', $business->last_reason);
    }

    #[Test]
    public function a_policy_on_it_holds_the_file_although_it_has_no_company(): void
    {
        // Whoever approves a policy on it has to reach it as well.
        $this->let($this->officer(), $this->abroad);
        $this->policyInForce($this->about(over: ['legal_entity_id' => $this->abroad->id]), self::says('approval', ['trigger' => 'every_time']));
        $reader = $this->letInto($this->abroad);

        $this->actingAs($reader)->postJson('/api/v1/exports', ['report' => 'legal_licences', 'format' => 'csv', 'mode' => 'sync'])
            ->assertStatus(409)->assertJsonPath('error', GuardrailAnswer::HELD);
        $scheduled = $this->schedule($reader, 'legal_licences');
        $this->artisan('premier:deliver-scheduled-reports')->assertSuccessful();

        self::assertSame(['skipped', 0], [$scheduled->refresh()->last_status, ReportExport::query()->count()]);
        self::assertSame([(int) $this->abroad->id], LegalGuardrailDecision::query()->withoutGlobalScopes()->distinct()->pluck('legal_entity_id')->map(intval(...))->all());
    }

    /** What was handed out for it, and the steps of its books, are found by its own name as the gate knows it. */
    #[Test]
    public function a_policy_on_it_is_tried_on_what_was_really_done_for_it(): void
    {
        foreach ([$this->abroad, $this->strangers] as $entity) {
            $this->actingAs($this->letInto($entity))->postJson('/api/v1/exports', ['report' => 'legal_licences', 'format' => 'csv', 'mode' => 'sync'])->assertCreated();

            foreach ([[ClosingWorkspace::STATE_MOVED, ['to' => ClosingLifecycle::IN_REVIEW]], [ClosingWorkspace::REOPENED, []]] as [$action, $changes]) {
                AuditLog::query()->create([
                    'action' => $action, 'legal_entity_id' => $entity->id, 'subject_type' => ClosingPeriod::class, 'subject_id' => '1', 'changes' => $changes,
                ]);
            }
        }

        $writer = $this->staff([Permissions::LEGAL_MANAGE_SETTINGS], []);
        $this->let($writer, $this->abroad);

        foreach ([GuardedOperation::EXPORT, GuardedOperation::CLOSING, GuardedOperation::REOPENING] as $operation) {
            $tried = $this->actingAs($writer)->postJson('/api/v1/legal/guardrails/dry-run', $this->about($operation, ['legal_entity_id' => $this->abroad->id])
                + self::says('approval', ['trigger' => 'every_time']))->assertOk();

            self::assertSame(1, $tried->json('data.past.looked_at'), $operation);
            self::assertSame(1, $tried->json('data.past.by_operation.0.tried.held'), $operation);
            self::assertStringNotContainsString('Saltmarsh', (string) $tried->getContent());
        }
    }

    /** Both are in view unasked, so a file about both is no group and takes no permission to combine. */
    #[Test]
    public function whoever_was_let_into_two_of_them_opens_the_file_that_was_made_for_them(): void
    {
        $reader = $this->letInto($this->abroad, $this->strangers);

        $made = $this->actingAs($reader)->postJson('/api/v1/exports', ['report' => 'legal_licences', 'format' => 'csv', 'mode' => 'sync'])->assertCreated();
        self::assertEqualsCanonicalizing([(int) $this->abroad->id, (int) $this->strangers->id], $made->json('data.filters.legal_entity_ids'));

        $file = (string) $this->get((string) $made->json('data.download_url'))->assertOk()->streamedContent();
        self::assertStringContainsString('HV-100', $file);
        self::assertStringContainsString('SM-200', $file);
        self::assertStringNotContainsString('CT-300', $file);
    }

    /** No entry of its own books says with whom, and that is told. What was agreed is on its own record. */
    #[Test]
    public function the_reports_about_related_parties_say_why_nothing_of_its_books_is_in_them(): void
    {
        $reader = $this->readsDealingsOf($this->abroad);
        // Books of its own, so that it is not for want of any.
        $writes = $this->bookPerson(Permissions::BOOKS_PREPARE, $this->abroad);
        $this->counted($this->actingAs($writes)->postJson("/api/v1/legal/entities/{$this->abroad->id}/books/entries", [
            'entry_date' => '2026-06-02', 'amount' => '400', 'currency' => 'KWD', 'source_note' => 'Receipt',
            'debit_name' => 'Bank', 'debit_type' => 'asset', 'credit_name' => 'Fees', 'credit_type' => 'income',
        ]), $writes);

        $undeclared = $this->reportOf($reader, LegalReports::TRANSFER_PRICING)['meta'];
        self::assertSame([false, true], [$undeclared['available'], str_contains($undeclared['unavailable_reason'], 'Nobody was declared')]);

        $this->agreedWith($this->abroad, 'Fee of the one abroad');
        $this->agreedWith($this->strangers, 'Fee of the strangers');

        $dealings = $this->reportOf($reader, LegalReports::RELATED_PARTY)['meta'];
        self::assertFalse($dealings['available']);
        self::assertStringContainsString('not on Odoo', $dealings['unavailable_reason']);
        self::assertStringContainsString('أودو', $dealings['unavailable_reason_ar']);

        $answer = $this->reportOf($reader, LegalReports::TRANSFER_PRICING);
        $lines = array_map(Figures::plain(...), [...array_column($answer['data']['rows'], 'line'), ...array_filter(array_column($answer['data']['rows'], 'note'))]);

        self::assertTrue($answer['meta']['available']);
        self::assertSame([$this->abroad->name], array_values(array_unique(array_column($answer['data']['rows'], 'company'))));
        self::assertStringContainsString('not on Odoo', $lines[0]);
        self::assertContains('Agreement: Fee of the one abroad', $lines);

        // And the file of it names the entity it speaks of, which is what its opening is asked by.
        $made = $this->actingAs($reader->fresh())->postJson('/api/v1/exports', [
            'report' => LegalReports::TRANSFER_PRICING, 'format' => 'csv', 'mode' => 'sync', 'from' => '2026-01-01', 'to' => '2026-12-31', 'locale' => 'en',
        ])->assertCreated();
        self::assertSame([(int) $this->abroad->id], $made->json('data.filters.legal_entity_ids'));
        $file = (string) $this->get((string) $made->json('data.download_url'))->assertOk()->streamedContent();
        self::assertStringContainsString('Fee of the one abroad', $file);
        self::assertStringNotContainsString('Fee of the strangers', $file);
        self::assertStringNotContainsString($this->strangers->name, $file);
    }

    /** Its company keeps books. They are not open to this reader, and that is what is said. */
    #[Test]
    public function an_entity_whose_company_is_not_open_to_the_reader_is_not_called_one_without_books(): void
    {
        $answer = $this->reportOf($this->readsDealingsOf($this->entity), LegalReports::RELATED_PARTY);

        self::assertFalse($answer['meta']['available']);
        self::assertStringContainsString('not open to you', $answer['meta']['unavailable_reason']);
        self::assertStringNotContainsString($this->company->displayName(), (string) json_encode($answer));
    }

    /** An empty list of what is wrong with somebody's books would read as books with nothing wrong. */
    #[Test]
    public function a_report_of_the_business_says_on_the_screen_that_there_is_no_company_to_read(): void
    {
        $reader = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW, Permissions::SALES_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH,
        ]);
        $this->let($reader, $this->abroad);

        foreach (['data_quality', 'products', 'sales_orders'] as $report) {
            $answer = $this->reportOf($reader, $report);

            self::assertSame([false, ['company'], []], [$answer['meta']['available'], $answer['meta']['missing_requirements'], $answer['data']['rows']], $report);
            self::assertStringContainsString('companies from Odoo', $answer['meta']['unavailable_reason']);
        }

        // Both lists a report is chosen from say the same, and leave the registers of the entity open.
        $onScreen = collect($this->getJson('/api/v1/reports')->assertOk()->json('data'))->flatMap(static fn (array $shelf): array => $shelf['reports'])->pluck('available', 'id');
        $asFiles = collect($this->getJson('/api/v1/exports')->assertOk()->json('data.reports'))->pluck('available', 'key');

        self::assertSame([false, true], [$onScreen['data_quality'], $onScreen['legal_licences']]);
        self::assertSame([false, true], [$asFiles['data_quality'], $asFiles['legal_licences']]);
    }

    private function isAboutTheEntityAbroadAlone(string $file): void
    {
        self::assertStringContainsString('HV-100', $file);
        self::assertStringNotContainsString('SM-200', $file);
        self::assertStringNotContainsString('CT-300', $file);
        self::assertStringNotContainsString($this->company->displayName(), $file);
    }

    /** @return array{data: array<string, mixed>, meta: array<string, mixed>} */
    private function reportOf(User $reader, string $report): array
    {
        return $this->actingAs($reader->fresh())->getJson("/api/v1/reports/{$report}?range=custom&start=2026-01-01&end=2026-12-31&locale=en")->assertOk()->json();
    }

    /** Somebody who holds no company, and may read what this entity did with its related parties. */
    private function readsDealingsOf(LegalEntity $entity): User
    {
        $reader = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES, Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT, Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_EXPENSES, Permissions::FINANCE_VIEW_PAYROLL_EXPENSES, Permissions::FINANCE_VIEW_PROFIT,
            Permissions::FINANCE_VIEW_RECEIVABLES, Permissions::FINANCE_VIEW_PAYABLES, Permissions::FINANCE_VIEW_BANK_BALANCES,
            Permissions::FINANCE_VIEW_TAX, Permissions::INVENTORY_VIEW_VALUATION, ...Permissions::overJournals(),
            Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
        ]);
        $this->let($reader, $entity);

        return $reader;
    }

    private function agreedWith(LegalEntity $entity, string $title): void
    {
        $party = RelatedParty::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'name' => 'Synthetic Related', 'basis' => 'common_ownership', 'effective_from' => '2026-01-01', 'provenance' => 'asserted',
            'recorded_at' => now(),
        ]);
        IntercompanyArrangement::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'related_party_id' => $party->id, 'kind' => 'management_fee', 'our_side' => 'receiver', 'title' => $title,
            'currency_code' => 'KWD', 'effective_from' => '2026-01-01', 'price_basis' => 'share_of_revenue', 'price_rate_percent' => '5', 'covers' => 'What it is paid for.',
        ]);
    }

    private function notOnOdoo(string $name): LegalEntity
    {
        return LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name, 'country_code' => 'XA', 'jurisdiction_id' => $this->country->id, 'status' => 'active',
        ]);
    }

    /** Somebody who holds no company, and these entities by name. */
    private function letInto(LegalEntity ...$entities): User
    {
        $reader = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW, Permissions::TAX_VIEW_REGISTRATIONS,
        ]);
        array_map(fn (LegalEntity $entity) => $this->let($reader, $entity), $entities);

        return $reader;
    }

    private function let(User $user, LegalEntity $entity): void
    {
        UserLegalEntityAccess::query()->create(['user_id' => $user->id, 'legal_entity_id' => $entity->id, 'granted_by' => $this->owner->id]);
    }

    private function schedule(User $owner, string $report): ReportSchedule
    {
        return ReportSchedule::query()->create([
            'user_id' => $owner->id, 'name' => 'Every morning: '.$report, 'format' => 'csv', 'cadence' => ReportSchedule::DAILY, 'hour' => 0, 'enabled' => true,
            'definition' => ['report' => $report, 'range' => 'last_30_days'], 'definition_version' => 1,
        ]);
    }

    /** A worker begins with nobody's scope. */
    private function worked(int $export): ReportExport
    {
        $this->app->forgetScopedInstances();
        $this->app->call([new RunReportExport($export), 'handle']);

        return ReportExport::query()->findOrFail($export);
    }

    private function contentOf(ReportExport $export): string
    {
        return (string) $export->file()?->contents();
    }
}
