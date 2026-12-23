<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityRegistration;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * What a particular of a company said before, and who is told.
 *
 * A change is read by people who may see the company and not everything about it, so what each of them
 * is told is held here: an owner, a tax number, a tax registration and a warehouse of another company.
 */
final class WhatARecordSaidBeforeTest extends TestCase
{
    use RecordsALegalEntity;
    use RefreshDatabase;

    private Company $company;

    private Company $other;

    private LegalEntity $entity;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();
        $this->entity = $this->entityOf($this->company);
        $this->clerk = $this->clerkOf($this->company);
    }

    #[Test]
    public function a_change_says_what_a_particular_says_now_and_what_it_said_before_in_both_languages(): void
    {
        $this->says(['tax_residency_country' => 'AE'], '2024-01-01');
        $this->says(['tax_residency_country' => 'KW'], '2024-06-01', 'Example note');

        $change = $this->changes($this->clerk)[0];

        $this->assertSame(['changed', '2024-06-01', 'Example note', $this->clerk->name], [$change['action'], $change['effective_on'], $change['source_note'], $change['recorded_by']]);
        $this->assertSame(['Changed', 'تغيَّر'], array_values($change['action_name']));
        $this->assertSame([[
            'key' => 'tax_residency_country',
            'label' => ['en' => 'Country of tax residence', 'ar' => 'دولة الإقامة الضريبية'],
            'now' => ['kind' => 'text', 'text' => ['en' => 'Kuwait', 'ar' => 'الكويت']],
            'was' => ['kind' => 'text', 'text' => ['en' => 'United Arab Emirates', 'ar' => 'الإمارات العربية المتحدة']],
        ]], $change['said']);

        // The line of the company's life opens on the same.
        $event = collect($this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'timeline'))->assertOk()->json('data.events'))
            ->firstWhere('about.type', 'change');
        $this->assertSame([$change['id'], $change['said']], [$event['change']['id'], $event['change']['said']]);
    }

    #[Test]
    public function a_share_that_was_replaced_is_compared_with_the_one_before_it_and_only_for_who_may_read_owners(): void
    {
        $first = $this->owns('Example Holder', '40', '2024-01-01');
        $this->owns('Example Holder', '55.50', '2024-05-01', $first);

        $change = $this->changes($this->clerk)[0];
        $this->assertSame(['replaced', false, 'Shareholders: Example Holder'], [$change['action'], $change['masked'], $change['about']['name']]);
        $this->assertSame(
            [['percentage', '55.5%', '40%']],
            array_map(static fn (array $line): array => [$line['key'], $line['now']['text']['en'], $line['was']['text']['en']], $change['said']),
        );

        $reader = $this->readerOf($this->company);
        $answer = $this->actingAs($reader)->getJson($this->entityUrl($this->entity, 'changes'))->assertOk();
        $this->assertSame([[true, [], 'Shareholders'], [true, [], 'Shareholders']], array_map(
            static fn (array $row): array => [$row['masked'], $row['said'], $row['about']['name']], $answer->json('data'),
        ));
        $this->assertStringNotContainsString('Example Holder', (string) $answer->getContent());
        $this->assertStringNotContainsString('55.5', (string) $answer->getContent());
    }

    #[Test]
    public function a_tax_number_and_a_tax_registration_are_told_to_who_may_see_registrations(): void
    {
        // Straight into the log: a change of a tax number waits for a second person, which is not what is asked here.
        $this->moved(LegalEntityChange::IDENTITY, null, null, ['tax_identification_number' => null], ['tax_identification_number' => 'EX-TAX-1']);
        $this->moved(LegalEntityChange::IDENTITY, null, null, ['tax_identification_number' => 'EX-TAX-1'], ['tax_identification_number' => 'EX-TAX-2']);
        $vat = LegalEntityRegistration::query()->create([
            'legal_entity_id' => $this->entity->id, 'kind' => 'vat', 'number' => 'EX-VAT-1', 'status' => 'active', 'effective_from' => '2024-02-01',
        ]);
        $this->moved(LegalEntityChange::REGISTRATION, (int) $vat->id, 'vat', null, ['kind' => 'vat', 'number' => 'EX-VAT-1', 'status' => 'active']);

        $seen = (string) $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'changes'))->assertOk()->getContent();
        $this->assertStringContainsString('EX-TAX-1', $seen);
        $this->assertStringContainsString('EX-VAT-1', $seen);

        // Somebody who writes the record and may not see tax registrations.
        $writer = $this->granted([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES], $this->company);
        $answer = $this->actingAs($writer)->getJson($this->entityUrl($this->entity, 'changes'))->assertOk();

        foreach (['EX-TAX-1', 'EX-TAX-2', 'EX-VAT-1', '"vat"'] as $kept) {
            $this->assertStringNotContainsString($kept, (string) $answer->getContent());
        }

        $registration = collect($answer->json('data'))->firstWhere('subject', 'registration');
        $this->assertSame(['Tax registration', [], true], [$registration['about']['name'], $registration['said'], $registration['masked']]);

        // A change that moved the tax number alone is not in the company's life for them either.
        $events = $this->actingAs($writer)->getJson($this->entityUrl($this->entity, 'timeline'))->assertOk()->json('data.events');
        $this->assertNull(collect($events)->firstWhere('about.type', 'change'));
    }

    #[Test]
    public function a_warehouse_of_a_company_the_reader_does_not_hold_is_not_named_in_what_changed(): void
    {
        $this->clerk->companies()->syncWithoutDetaching([$this->other->id]);
        $this->linkTo($this->other);
        $place = $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'establishments'), [
            'kind' => 'warehouse', 'name' => 'Example Depot', 'country_code' => 'AE', 'opened_on' => '2024-01-01',
            'effective_on' => '2024-01-01', 'provenance' => 'asserted', 'warehouse_id' => $this->warehouseOf($this->other, 'Example Stock')->id,
        ])->assertCreated()->json('data.id');

        $named = (string) $this->getJson($this->entityUrl($this->entity, 'changes'))->assertOk()->getContent();
        $this->assertStringContainsString('Example Stock', $named);

        $reader = $this->readerOf($this->company, $this->entity);
        $answer = $this->actingAs($reader)->getJson($this->entityUrl($this->entity, 'changes'))->assertOk();
        $this->assertStringNotContainsString('Example Stock', (string) $answer->getContent());
        $line = collect($answer->json('data'))->firstWhere('subject_id', $place);
        $this->assertSame('Not shown to you', collect($line['said'])->firstWhere('key', 'warehouse_id')['now']['text']['en']);
    }

    #[Test]
    public function the_changes_of_a_company_are_for_who_may_see_that_company(): void
    {
        $this->says(['tax_residency_country' => 'AE'], '2024-01-01');
        $stranger = $this->clerkOf($this->other);

        $this->actingAs($stranger)->getJson($this->entityUrl($this->entity, 'changes'))->assertNotFound();
        $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'changes', 'subject=nothing'))->assertUnprocessable();
    }

    /** @param array<string, mixed> $what */
    private function says(array $what, string $from, ?string $note = null): void
    {
        $this->actingAs($this->clerk)->patchJson($this->entityUrl($this->entity), $what + [
            'effective_on' => $from, 'provenance' => 'asserted', 'source_note' => $note,
        ])->assertOk();
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>  $after
     */
    private function moved(string $subject, ?int $id, ?string $key, ?array $before, array $after): void
    {
        LegalEntityChange::query()->create([
            'legal_entity_id' => $this->entity->id, 'subject' => $subject, 'subject_id' => $id, 'subject_key' => $key,
            'action' => $before === null ? LegalEntityChange::RECORDED : LegalEntityChange::CHANGED, 'before' => $before, 'after' => $after,
            'effective_on' => '2024-02-01', 'provenance' => 'asserted', 'recorded_by' => $this->clerk->id, 'recorded_at' => now(), 'material' => false,
        ]);
    }

    private function owns(string $name, string $percentage, string $from, ?int $instead = null): int
    {
        return (int) $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'facts'), [
            'fact_key' => 'shareholder', 'value' => ['name' => $name, 'percentage' => $percentage],
            'effective_from' => $from, 'provenance' => 'asserted', 'supersedes' => $instead,
        ])->assertCreated()->json('data.id');
    }

    /** @return list<array<string, mixed>> */
    private function changes(User $reader): array
    {
        return $this->actingAs($reader)->getJson($this->entityUrl($this->entity, 'changes'))->assertOk()->json('data');
    }

    private function linkTo(Company $company): void
    {
        $this->entity->companyLinks()->create([
            'company_id' => $company->id, 'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => 'verified', 'verified_by' => $this->clerk->id, 'verified_at' => now(),
        ]);
    }

    private function warehouseOf(Company $company, string $name): Warehouse
    {
        return Warehouse::query()->create([
            'odoo_connection_id' => $company->odoo_connection_id, 'odoo_id' => 71, 'company_id' => $company->id,
            'name' => $name, 'code' => 'EX',
        ]);
    }
}
