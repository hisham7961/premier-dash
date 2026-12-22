<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\ReportExport;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A finished file about a legal entity, asked for by somebody whose access has changed.
 *
 * A file is kept for days after it was made. Holding the company behind it does not decide this:
 * access to a legal entity can be personal, and can end while every company stays.
 */
final class LegalExportScopeTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private LegalEntity $entity;

    private LegalEntity $other;

    private User $adviser;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->entity = $this->entityNamed('Falconry Holding');
        $this->other = $this->entityNamed('Saltmarsh Holding');
        $this->adviser = $this->reader();
        $this->allow($this->adviser, $this->entity);
    }

    #[Test]
    public function a_file_about_an_entity_goes_with_the_access_and_the_trail_says_whose_it_was(): void
    {
        $file = $this->fileOf($this->adviser, ['legal_entity_id' => $this->entity->id]);

        $this->download($this->adviser, $file)->assertOk();
        self::assertSame((int) $this->entity->id, (int) AuditLog::query()->where('action', 'export.downloaded')->sole()->legal_entity_id);

        UserLegalEntityAccess::query()->update(['revoked_at' => now(), 'revoked_by' => $this->adviser->id, 'revoked_reason' => 'The review is finished']);

        $this->download($this->adviser, $file)->assertForbidden()->assertJson(['error' => 'entity_revoked']);
        self::assertSame(1, AuditLog::query()->where('action', 'export.downloaded')->count());

        // And the list stops offering it.
        $listed = $this->actingAs($this->adviser->fresh())->getJson('/api/v1/exports')->assertOk()->json('data.recent.0');
        self::assertSame(['entity_revoked', null], [$listed['revoked'], $listed['download_url']]);
    }

    #[Test]
    public function a_file_about_several_entities_needs_each_of_them_and_the_permission_to_combine(): void
    {
        $both = ['legal_entity_ids' => [$this->entity->id, $this->other->id]];

        $this->download($this->adviser, $this->fileOf($this->adviser, $both))->assertForbidden()->assertJson(['error' => 'entity_revoked']);

        $this->allow($this->adviser, $this->other);
        $this->download($this->adviser, $this->fileOf($this->adviser, $both))->assertForbidden()->assertJson(['error' => 'combined_not_permitted']);

        $combiner = $this->reader([Permissions::REPORTS_VIEW_COMBINED]);
        $this->allow($combiner, $this->entity);
        $this->allow($combiner, $this->other);
        $this->download($combiner, $this->fileOf($combiner, $both))->assertOk();
    }

    /** Both clients draw the reason from a key made of its code, which no scan for keys can see. */
    #[Test]
    public function every_reason_a_file_is_withheld_for_has_words_on_both_clients(): void
    {
        $source = (string) file_get_contents(app_path('Http/Controllers/Api/V1/ExportController.php'));
        $method = substr($source, (int) strpos($source, 'private function noLongerPermitted'));
        $method = substr($method, 0, (int) strpos($method, "\n    }\n"));
        preg_match_all("/(?:return|:|\\?) '([a-z_]+)'/", $method, $reasons);

        self::assertContains('entity_revoked', $reasons[1]);

        foreach (array_unique($reasons[1]) as $reason) {
            foreach (['resources/js/i18n/en.js', 'resources/js/i18n/ar.js', '../mobile/lib/l10n/strings.dart'] as $words) {
                self::assertStringContainsString("revoked_{$reason}", (string) file_get_contents(base_path($words)), "{$words} cannot say {$reason}");
            }
        }
    }

    /** @param  list<string>  $also */
    private function reader(array $also = []): User
    {
        return $this->userWith([Permissions::REPORTS_EXPORT, Permissions::PRODUCTS_VIEW, Permissions::LEGAL_VIEW, ...$also], [$this->company->id]);
    }

    private function entityNamed(string $name): LegalEntity
    {
        return LegalEntity::query()->withoutLegalEntityScope()->create(['name' => $name, 'country_code' => 'KW']);
    }

    private function allow(User $user, LegalEntity $entity): void
    {
        UserLegalEntityAccess::query()->create([
            'user_id' => $user->id, 'legal_entity_id' => $entity->id, 'granted_by' => $user->id, 'kind' => 'advisor',
            'purpose' => 'To review the filings of one year', 'expires_at' => now()->addMonth(),
        ]);
    }

    /** @param  array<string, mixed>  $about */
    private function fileOf(User $user, array $about): ReportExport
    {
        Storage::disk('local')->put($path = 'exports/'.Str::random(8).'.csv', "a,b\n1,2\n");

        return ReportExport::query()->create([
            'user_id' => $user->id, 'report_key' => 'products', 'format' => 'csv', 'status' => ReportExport::COMPLETED, 'file_path' => $path,
            'download_token' => Str::random(40), 'expires_at' => now()->addDays(2), 'filters' => ['companies' => [$this->company->id], ...$about],
        ]);
    }

    private function download(User $user, ReportExport $file): TestResponse
    {
        return $this->actingAs($user->fresh())->get("/api/v1/exports/download/{$file->download_token}");
    }
}
