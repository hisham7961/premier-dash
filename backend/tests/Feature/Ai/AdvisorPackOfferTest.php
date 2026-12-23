<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Answer\Answers;
use App\Domain\Ai\Tools\Definitions\LegalWorkpaperPackTool;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\Permission;
use App\Models\ReportExport;
use App\Models\SyncCheckpoint;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksTheAssistant;
use Tests\Support\LinksALegalEntity;
use Tests\Support\OpensAWorkpaper;
use Tests\TestCase;

/**
 * The assistant can offer a pack for an outside advisor. It cannot make one.
 *
 * What it returns is a button, and the button asks where every pack is asked for, as the reader. So the
 * file is theirs, it says what it covers, and it ends with their access.
 */
final class AdvisorPackOfferTest extends TestCase
{
    use AsksTheAssistant;
    use LinksALegalEntity;
    use OpensAWorkpaper;
    use RefreshDatabase;

    private Company $company;

    private Company $another;

    private LegalEntity $entity;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake((string) config('premier.exports.disk', 'local'));
        $this->seedPermissions();
        [$connection, $this->company, $this->another] = $this->seedCompanies();
        $this->entity = $this->legalEntity($this->company, ['name' => 'Cedarline Trading']);
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $connection->id, 'step_key' => 'invoices', 'model' => 'invoices',
            'last_success_at' => CarbonImmutable::parse('2026-12-01 05:00:00'),
        ]);
        $this->switchTheAssistantOn();
    }

    #[Test]
    public function an_answer_carries_the_offer_and_no_file_until_the_reader_asks_for_one(): void
    {
        $offer = $this->offeredTo($reader = $this->reader());

        self::assertTrue($offer['can_make']);
        self::assertSame(['purpose' => 'tax_review', 'from' => '2026-01-01', 'to' => '2026-06-30'], $offer['parameters']);
        self::assertSame(0, ReportExport::query()->count(), 'the assistant made the file itself');

        $made = $this->actingAs($reader)->postJson('/api/v1'.$offer['path'], $offer['parameters'])->assertCreated();
        $export = ReportExport::query()->sole();
        self::assertSame([$made->json('data.id'), $reader->id], [$export->id, $export->user_id]);

        $index = json_decode($this->filesOf((int) $export->id)['manifest.json'], true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['from' => '2026-01-01', 'to' => '2026-06-30'], $index['period']);
        self::assertSame([$this->entity->id, $this->company->displayName(), 'KWD'], [$index['legal_entity']['id'], $index['companies'], $index['currency']]);
        self::assertNotEmpty($index['generated']);
        self::assertStringStartsWith('2026-12-01', (string) $index['data_arrived']);
    }

    #[Test]
    public function whoever_may_not_have_it_is_told_so_in_the_answer_and_again_where_it_is_made(): void
    {
        $reader = $this->reader([Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]);
        $offer = $this->offeredTo($reader);

        self::assertFalse($offer['can_make']);
        self::assertNotEmpty($offer['why_not']['en']);
        self::assertNotEmpty($offer['why_not']['ar']);

        $this->actingAs($reader)->postJson('/api/v1'.$offer['path'], $offer['parameters'])->assertForbidden();
        self::assertSame(0, ReportExport::query()->count());
    }

    #[Test]
    public function the_file_goes_with_the_access_and_the_refusal_says_which_access(): void
    {
        $reader = $this->reader();
        $offer = $this->offeredTo($reader);
        $file = parse_url((string) $this->actingAs($reader)->postJson('/api/v1'.$offer['path'], $offer['parameters'])->assertCreated()->json('data.download_url'), PHP_URL_PATH);
        $opened = fn () => $this->actingAs($reader->fresh())->getJson((string) $file);
        $opened()->assertOk();

        $reader->permissionOverrides()->detach(Permission::query()->where('key', Permissions::LEGAL_VIEW_SENSITIVE_PARTIES)->pluck('id')->all());
        $opened()->assertForbidden()->assertJsonPath('error', 'not_permitted');

        $this->unlinkCompany($this->entity, $this->company);
        $opened()->assertForbidden()->assertJsonPath('error', 'entity_revoked');

        $reader->companies()->detach($this->company->id);
        $opened()->assertForbidden()->assertJsonPath('error', 'company_revoked');
    }

    /** The button in an answer to somebody who asked for the pack of half a year. @return array<string, mixed> */
    private function offeredTo(User $reader): array
    {
        $this->instance(Answers::class, $this->answererThat(
            [['legal_workpaper_pack' => ['purpose' => 'tax_review', 'from' => '2026-01-01', 'to' => '2026-06-30']]],
            'It can be made with the button below.',
            [app(LegalWorkpaperPackTool::class)],
        ));
        $blocks = $this->actingAs($reader)
            ->postJson('/api/v1/ai/conversations/ask', ['question' => 'Can we have the advisor pack for our accountant, January to June 2026?'])
            ->assertCreated()->json('data.message.blocks');
        $offers = array_values(array_filter($blocks, static fn (array $block): bool => $block['type'] === 'offer'));
        self::assertCount(1, $offers);

        return $offers[0];
    }

    /** @param  list<string>  $without */
    private function reader(array $without = []): User
    {
        return $this->userWith(array_values(array_diff(array_keys(Permissions::catalogue()), $without)), [$this->company->id, $this->another->id]);
    }
}
