<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Access\Permissions;
use App\Domain\Notifications\NotificationTypes;
use App\Models\LegalEntityCompany;
use App\Models\Notification;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsProductFiles;
use Tests\TestCase;

/**
 * Somebody hears that a product's paper is about to run out, once for each step of the countdown.
 */
final class ProductPaperExpiryTest extends TestCase
{
    use KeepsProductFiles;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->on('2026-06-15');
        $this->startWithOneProduct();
        Queue::fake();
    }

    private function on(string $day): void
    {
        $this->travelTo(CarbonImmutable::parse($day.' 10:00:00', 'Asia/Kuwait'));
    }

    private function evaluate(): void
    {
        $this->artisan('notifications:evaluate --type='.NotificationTypes::PRODUCT_PAPER_EXPIRING)->assertSuccessful();
    }

    /** @return list<int> the days left each alert to this reader was raised at, oldest first */
    private function heardAt(?int $userId = null): array
    {
        return Notification::query()->where('user_id', $userId ?? $this->reader->id)->orderBy('id')->get()
            ->map(static fn (Notification $alert): int => (int) $alert->data['days_remaining'])->all();
    }

    #[Test]
    public function a_registration_is_announced_once_for_each_step_and_once_when_it_lapses(): void
    {
        $this->registeredFile(paper: ['expires_on' => '2026-10-13']);   // 120 days away
        $this->evaluate();
        self::assertSame([], $this->heardAt());

        // Every day of the countdown and a month past it, twice a day.
        for ($day = CarbonImmutable::parse('2026-06-16'); $day->lte(CarbonImmutable::parse('2026-11-12')); $day = $day->addDay()) {
            $this->on($day->toDateString());
            $this->evaluate();
            $this->evaluate();
        }

        self::assertSame([90, 60, 30, 14, 7, 1, 0, -1], $this->heardAt());

        // And the same number for everybody else who holds the company and the permission.
        self::assertSame([90, 60, 30, 14, 7, 1, 0, -1], $this->heardAt((int) $this->clerk->id));
    }

    #[Test]
    public function a_platform_that_was_down_does_not_catch_up_with_one_alert_a_step(): void
    {
        $this->registeredFile(paper: ['expires_on' => '2026-06-20']);
        $this->evaluate();

        // Five days left on the first look. The five steps before it have passed and are not news.
        self::assertSame([5], $this->heardAt());
    }

    #[Test]
    public function the_alert_names_no_product_no_market_and_nobody(): void
    {
        $file = $this->registeredFile(paper: ['expires_on' => '2026-06-25', 'holder_name' => 'Synthetic Holder Co']);
        $this->evaluate();

        $alert = Notification::query()->where('user_id', $this->reader->id)->sole();
        $words = implode(' ', [$alert->title, $alert->title_ar, $alert->body, $alert->body_ar, json_encode($alert->data)]);

        foreach (['Synthetic', 'Kuwait', 'الكويت', 'SYN-'] as $private) {
            self::assertStringNotContainsString($private, $words);
        }

        self::assertSame('/legal/products/files/'.$file, $alert->deep_link);
        self::assertSame('danger', $alert->severity);
        self::assertStringContainsString('10 days', (string) $alert->title);
        self::assertStringContainsString('25 يونيو 2026', (string) $alert->body_ar);
    }

    #[Test]
    public function every_kind_of_dated_paper_counts_down_and_a_replaced_one_does_not(): void
    {
        $file = $this->registeredFile(paper: ['expires_on' => '2026-06-25']);
        $safety = fn (string $reviewed, string $due) => $this->ask($this->clerk, 'POST', "product-files/{$file}/safety-documents", [
            'kind' => 'safety_assessment', 'title' => 'Fixture', 'reviewed_by' => 'A fixture assessor',
            'reviewed_on' => $reviewed, 'review_due_on' => $due,
        ])->assertCreated();

        $safety('2025-06-20', '2026-06-20');

        $party = (int) $this->ask($this->clerk, 'POST', "entities/{$this->entity->id}/product-parties", [
            'company_id' => $this->company->id, 'name' => 'Synthetic Labs',
        ])->json('data.id');
        $this->ask($this->clerk, 'POST', "product-files/{$file}/parties", [
            'product_party_id' => $party, 'role' => 'authorised_representative', 'effective_to' => '2026-06-28',
        ])->assertCreated();

        $site = (int) $this->ask($this->clerk, 'POST', "product-parties/{$party}/sites", ['name' => 'Plant'])->json('data.sites.0.id');
        $this->ask($this->clerk, 'POST', "product-sites/{$site}/certificates", [
            'kind' => 'good_manufacturing_practice', 'standard_reference' => 'FIXTURE GMP 1', 'number' => 'GMP-1',
            'issued_by' => 'A fixture body', 'issued_on' => '2025-01-01', 'expires_on' => '2026-07-01',
        ])->assertCreated();

        $this->evaluate();

        $papers = fn () => Notification::query()->where('user_id', $this->reader->id)->get()
            ->map(static fn (Notification $alert): string => (string) $alert->data['paper'])->sort()->values()->all();

        self::assertSame(['document', 'party', 'safety_document', 'site_certificate'], $papers());
        // A certificate of a site stands with the makers. Everything else is in the file of the product.
        self::assertEqualsCanonicalizing(['/legal/products/files/'.$file, '/legal/products/parties'], Notification::query()->distinct()->pluck('deep_link')->all());

        // Reviewed again. The old review's date says nothing any more, and the new one is a year off.
        Notification::query()->delete();
        $safety('2026-06-15', '2027-06-15');
        $this->on('2026-06-16');
        $this->evaluate();

        self::assertNotContains('safety_document', $papers());
    }

    #[Test]
    public function a_renewal_counts_down_again_and_a_refused_application_never_does(): void
    {
        $file = $this->registeredFile(paper: ['expires_on' => '2026-06-20']);
        $this->evaluate();
        self::assertSame([5], $this->heardAt());

        $paper = $this->ask($this->clerk, 'GET', "product-files/{$file}")->json('data.documents.0.id');
        $this->ask($this->clerk, 'PATCH', "product-files/{$file}/documents/{$paper}", ['expires_on' => '2027-06-20'])->assertOk();

        $this->on('2026-06-20');
        $this->evaluate();
        self::assertSame([5], $this->heardAt());

        $this->on('2027-06-13');
        $this->evaluate();
        self::assertSame([5, 7], $this->heardAt());

        $this->ask($this->clerk, 'PATCH', "product-files/{$file}/documents/{$paper}", ['status' => 'withdrawn'])->assertOk();
        $this->on('2027-06-20');
        $this->evaluate();
        self::assertSame([5, 7], $this->heardAt());
    }

    #[Test]
    public function only_those_who_hold_the_company_and_the_centre_hear_it_and_only_while_the_link_stands(): void
    {
        $outsider = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->otherCompany->id]);
        $seller = $this->userWith([Permissions::SALES_VIEW], [(int) $this->company->id]);

        $this->registeredFile(paper: ['expires_on' => '2026-06-20']);

        LegalEntityCompany::query()->withoutLegalEntityScope()->update(['link_state' => 'proposed']);
        $this->evaluate();
        self::assertSame(0, Notification::query()->count());

        LegalEntityCompany::query()->withoutLegalEntityScope()->update(['link_state' => 'verified']);
        $this->evaluate();

        self::assertSame([5], $this->heardAt());
        self::assertSame([], $this->heardAt((int) $outsider->id));
        self::assertSame([], $this->heardAt((int) $seller->id));
    }

    /** Two companies can stand behind one entity, and a file opens for the one that keeps it. */
    #[Test]
    public function another_company_of_the_entity_is_not_told_and_whoever_holds_both_is_led_to_the_one_that_keeps_the_paper(): void
    {
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->otherCompany->id, 'odoo_connection_id' => $this->otherCompany->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->userWith([], [], true)->id, 'verified_at' => now(),
        ]);
        $theirs = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->otherCompany->id]);
        $both = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id, (int) $this->otherCompany->id]);

        $this->registeredFile(paper: ['expires_on' => '2026-06-20']);
        $this->evaluate();

        self::assertSame([[], [5]], [$this->heardAt((int) $theirs->id), $this->heardAt((int) $both->id)]);
        $this->actingAs($both)->getJson('/api/v1/notifications?companies='.$this->otherCompany->id)
            ->assertOk()->assertJsonPath('data.0.companies', [(int) $this->company->id]);
    }
}
