<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Notifications\NotificationTypes;
use App\Models\LegalAuthority;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityRegistration;
use App\Models\Notification;
use App\Models\ProductSiteCertificate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsProductFiles;
use Tests\TestCase;

/**
 * The days on a product's papers in the legal calendar and in the control tower's count of what runs
 * out: that none is missing, that a renewed one is not said to run out, and that one company's are
 * never counted for another. Everything here is invented.
 */
final class ProductDatesTest extends TestCase
{
    use KeepsProductFiles;
    use RefreshDatabase;

    private const REGISTRATION = 'Market registration: Synthetic cream 501 (Kuwait)';

    private const GMP = 'Good manufacturing practice (FIXTURE GMP 1)';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-01 09:00:00');
        $this->startWithOneProduct();
        Queue::fake();
    }

    #[Test]
    public function every_day_of_a_products_papers_is_in_the_calendar_and_names_nobody(): void
    {
        $file = $this->registeredFile($this->here, ['expires_on' => '2026-12-20', 'holder_name' => 'Synthetic Holder']);
        $this->certificate($file, 'GMP-1', '2025-12-31', '2026-12-31');
        $this->filed("product-files/{$file}/parties", ['product_party_id' => $this->maker(), 'role' => 'authorised_representative', 'effective_to' => '2026-12-28']);
        $this->filed("product-files/{$file}/safety-documents", [
            'kind' => 'safety_assessment', 'title' => 'Fixture', 'reviewed_by' => 'A fixture assessor', 'reviewed_on' => '2025-12-15', 'review_due_on' => '2026-12-15',
        ]);
        $this->filed("product-files/{$file}/classifications", [
            'scheme' => 'HS', 'code' => '3304.99', 'source_version_id' => $this->acceptedSourceText()->id, 'effective_from' => '2027-01-01',
        ]);
        $this->filed("product-files/{$file}/import-restrictions", [
            'kind' => 'quota', 'summary' => 'A fixture quota', 'effective_from' => '2027-01-02', 'effective_to' => '2027-03-31',
            'legal_rule_version_id' => $this->productRule($this->here, ['subject' => 'import', 'requirement' => 'quota']),
        ]);
        $this->paper($file, ['kind' => 'health_licence', 'number' => 'SYN-HL-1', 'expires_on' => null]);

        $calendar = $this->calendar();

        self::assertSame([
            '2026-12-15 Review by Safety assessment: Synthetic cream 501 (Kuwait)',
            '2026-12-20 Runs out '.self::REGISTRATION,
            '2026-12-28 Ends Authorised representative: Synthetic cream 501 (Kuwait)',
            '2026-12-31 Runs out '.self::GMP,
            '2027-01-01 Begins Classification HS 3304.99: Synthetic cream 501 (Kuwait)',
            '2027-01-02 Takes effect Import quota: Synthetic cream 501 (Kuwait)',
            '2027-03-31 Ends Import quota: Synthetic cream 501 (Kuwait)',
        ], self::said($calendar['entries']));
        // A licence nobody wrote a last day of could run out unheard, and is not taken for one that does not.
        self::assertSame([' Runs out Health licence: Synthetic cream 501 (Kuwait)'], self::said($calendar['undated']));
        self::assertStringNotContainsString('Synthetic Labs', (string) json_encode($calendar));
        self::assertStringNotContainsString('Synthetic Holder', (string) json_encode($calendar));

        $this->travelTo('2026-12-23 09:00:00');
        self::assertSame(['2026-12-15 Review by Safety assessment: Synthetic cream 501 (Kuwait)', '2026-12-20 Runs out '.self::REGISTRATION], self::said($this->calendar()['missed']));
    }

    #[Test]
    public function a_paper_runs_out_until_another_covers_the_days_after_it(): void
    {
        $file = $this->registeredFile($this->here, ['expires_on' => '2026-12-20']);
        $another = LegalAuthority::query()->create(['jurisdiction_id' => $this->here->id, 'code' => 'another', 'kind' => 'regulator', 'name' => 'Another regulator', 'name_ar' => 'جهة أخرى']);

        // Another authority's decision, and one that leaves January without.
        $this->paper($file, ['number' => 'SYN-REG-2', 'authority_id' => $another->id, 'effective_from' => '2026-12-01']);
        $this->paper($file, ['number' => 'SYN-REG-3', 'effective_from' => '2027-02-01']);
        self::assertContains('2026-12-20 Runs out '.self::REGISTRATION, self::said($this->calendar()['entries']));
        self::assertSame([0, 1], $this->counted());

        $this->paper($file, ['number' => 'SYN-REG-4', 'effective_from' => '2026-12-21']);
        self::assertNotContains('2026-12-20 Runs out '.self::REGISTRATION, self::said($this->calendar()['entries']));
        self::assertSame([0, 0], $this->counted());

        $this->travelTo('2027-01-05 09:00:00');
        self::assertSame([], $this->calendar()['missed']);
        self::assertSame([0, 0], $this->counted());
        $this->artisan('notifications:evaluate --type='.NotificationTypes::PRODUCT_PAPER_EXPIRING)->assertSuccessful();
        self::assertSame(0, Notification::query()->count(), 'what was renewed is not told of');
    }

    #[Test]
    public function a_new_certificate_of_a_site_covers_a_market_only_once_somebody_read_it_against_it(): void
    {
        $file = $this->registeredFile();
        $this->certificate($file, 'GMP-1', '2025-12-31', '2026-12-31');
        $new = $this->certificate(null, 'GMP-2', '2026-11-30', '2028-11-30');

        self::assertSame(['2026-12-31 Runs out '.self::GMP], self::said($this->calendar()['entries']));
        self::assertSame([0, 1], $this->counted());

        $this->filed("product-files/{$file}/site-certificates", ['product_site_certificate_id' => $new]);
        self::assertSame([], $this->calendar()['entries']);
        self::assertSame([0, 0], $this->counted());

        $this->ask($this->clerk, 'PATCH', "product-site-certificates/{$new}", ['withdrawn_on' => '2026-12-01', 'withdrawal_reason' => 'Fixture'])->assertSuccessful();
        self::assertSame([0, 1], $this->counted(), 'withdrawn, it covers nothing and the old one is what runs out');
    }

    #[Test]
    public function the_tower_counts_them_beside_the_companys_own_and_leads_to_where_each_is_put_right(): void
    {
        $this->registeredFile($this->here, ['expires_on' => '2026-11-25']);
        $this->registeredFile($this->there, ['expires_on' => '2027-02-15']);

        $tower = $this->tower();
        self::assertSame([['product_papers_expired', 1], ['product_papers_due', 1]], self::asks($tower));
        self::assertStringNotContainsStringIgnoringCase('licence', (string) $tower['attention']['none']['en'], 'no licence of the company is on record, and that is not none run out');
        self::assertSame("/legal/products?entity={$this->entity->id}", $tower['companies'][0]['affairs']['meta']['pages']['licences_in_date']);

        LegalEntityRegistration::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $this->here->id, 'kind' => 'commercial_licence', 'number' => 'EXAMPLE-1',
            'status' => 'active', 'provenance' => 'asserted', 'effective_from' => '2025-12-01', 'effective_to' => '2026-11-30',
        ]);
        $tower = $this->tower();
        $figure = $tower['figures']['licences_to_renew'];

        self::assertSame([3, 2, 1], [$figure['value'], $figure['meta']['expired'], $figure['meta']['due']]);
        self::assertSame([['licences_expired', 1], ['product_papers_expired', 1], ['product_papers_due', 1]], self::asks($tower));
        self::assertSame("/legal/entities/{$this->entity->id}/activities?entity={$this->entity->id}", $tower['attention']['rows'][0]['link']);
        self::assertSame("/legal/products?entity={$this->entity->id}", $tower['attention']['rows'][1]['link']);

        // Asked about one place, only what holds there.
        $elsewhere = $this->ask($this->reader, 'GET', "control-tower?jurisdiction_id={$this->there->id}")->assertOk()->json('data.figures.licences_to_renew.meta');
        self::assertSame([0, 1], [$elsewhere['expired'], $elsewhere['due']]);
    }

    #[Test]
    public function two_companies_of_one_legal_entity_read_each_their_own(): void
    {
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->otherCompany->id, 'odoo_connection_id' => $this->otherCompany->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->userWith([], [], true)->id, 'verified_at' => now(),
        ]);
        $this->registeredFile($this->here, ['expires_on' => '2026-12-20']);

        $theirs = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS], [(int) $this->otherCompany->id]);
        [$this->clerk, $this->company, $this->product] = [$theirs, $this->otherCompany, $this->mirrored($this->otherCompany, 777)];
        $file = $this->registeredFile($this->here, ['expires_on' => '2026-11-10']);
        $this->paper($file, ['kind' => 'conformity_certificate', 'number' => 'SYN-COC-1', 'standard_reference' => 'SYN 1000', 'expires_on' => '2026-12-24']);

        self::assertSame(['2026-12-20 Runs out '.self::REGISTRATION], self::said([...$this->calendar()['missed'], ...$this->calendar()['entries']]));
        self::assertSame([0, 1], $this->counted());

        $seen = $this->calendar($theirs);
        self::assertSame(['Market registration: Synthetic cream 777 (Kuwait)', 'Certificate of conformity (SYN 1000): Synthetic cream 777 (Kuwait)'], array_map(
            static fn (array $entry): string => $entry['title']['en'], [...$seen['missed'], ...$seen['entries']],
        ));
        self::assertSame([1, 1], $this->counted($theirs));

        // Whoever holds neither of them reads nothing at all.
        $stranger = $this->userWith([Permissions::LEGAL_VIEW]);
        self::assertSame([], $this->calendar($stranger)['entries']);
        self::assertSame([0, 0], $this->counted($stranger));
    }

    /** @param  array<string, mixed>  $body */
    private function filed(string $path, array $body): void
    {
        $this->ask($this->clerk, 'POST', $path, $body)->assertCreated();
    }

    /** @param  array<string, mixed>  $paper */
    private function paper(int $file, array $paper): void
    {
        $this->filed("product-files/{$file}/documents", [
            'kind' => 'market_registration', 'status' => 'approved', 'authority_id' => $this->regulator($this->here)->id,
            'decided_on' => '2026-11-30', 'effective_from' => '2026-11-30', 'expires_on' => '2028-12-20', ...$paper,
        ]);
    }

    private function maker(): int
    {
        return $this->makerId ??= (int) $this->ask($this->clerk, 'POST', "entities/{$this->entity->id}/product-parties", [
            'company_id' => $this->company->id, 'name' => 'Synthetic Labs',
        ])->assertCreated()->json('data.id');
    }

    private ?int $makerId = null;

    private ?int $siteId = null;

    /** A certificate of the one site, read against a file where one is named. */
    private function certificate(?int $file, string $number, string $issued, string $until): int
    {
        $this->siteId ??= (int) $this->ask($this->clerk, 'POST', "product-parties/{$this->maker()}/sites", ['name' => 'Plant'])->assertCreated()->json('data.sites.0.id');
        $this->filed("product-sites/{$this->siteId}/certificates", [
            'kind' => 'good_manufacturing_practice', 'standard_reference' => 'FIXTURE GMP 1', 'number' => $number,
            'issued_by' => 'A fixture body', 'issued_on' => $issued, 'expires_on' => $until,
        ]);
        $id = (int) ProductSiteCertificate::query()->withoutGlobalScopes()->where('number', $number)->sole()->id;

        if ($file !== null) {
            $this->filed("product-files/{$file}/parties", ['product_party_id' => $this->maker(), 'role' => 'manufacturer', 'product_site_id' => $this->siteId]);
            $this->filed("product-files/{$file}/site-certificates", ['product_site_certificate_id' => $id]);
        }

        return $id;
    }

    /** @return array<string, mixed> */
    private function calendar(?User $reader = null): array
    {
        return $this->ask($reader ?? $this->reader, 'GET', 'calendar?kinds[]=product&to=2027-06-30')->assertOk()->json('data');
    }

    /** @return array<string, mixed> */
    private function tower(?User $reader = null): array
    {
        return $this->ask($reader ?? $this->reader, 'GET', 'control-tower')->assertOk()->json('data');
    }

    /** @return array{0: int, 1: int} how many papers of products have run out, and how many do within the quarter */
    private function counted(?User $reader = null): array
    {
        $ofProducts = $this->tower($reader)['figures']['licences_to_renew']['meta']['of_products'];

        return [$ofProducts['expired'], $ofProducts['due']];
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @return list<string>
     */
    private static function said(array $entries): array
    {
        return array_map(static fn (array $entry): string => $entry['on'].' '.$entry['moment']['en'].' '.$entry['title']['en'], $entries);
    }

    /**
     * @param  array<string, mixed>  $tower
     * @return list<array{0: string, 1: int}>
     */
    private static function asks(array $tower): array
    {
        return array_map(static fn (array $row): array => [$row['key'], $row['count']], $tower['attention']['rows']);
    }
}
