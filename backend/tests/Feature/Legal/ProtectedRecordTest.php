<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Tools\Definitions\LegalStandingTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Odoo\ProviderFactory;
use App\Http\Support\EntityRecords;
use App\Jobs\SyncOdooStep;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalRuleVersion;
use App\Models\OdooConnection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\PerConnectionProviderFactory;
use Tests\Support\RecordsALegalEntity;
use Tests\Support\TableOdooProvider;
use Tests\TestCase;

/**
 * Who owns a company, where its money is and who advises it: read by whoever may, and nowhere else.
 */
final class ProtectedRecordTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RecordsALegalEntity;
    use RefreshDatabase;

    /** Words that are nowhere in this application, so that finding one means it got out. */
    private const NAMES = ['Zephyrine Quillfeather', 'Marrowgate Holdings', 'Bank of Nowhere Isle', 'Thistledown and Partners'];

    private OdooConnection $connection;

    private Company $company;

    private LegalEntity $entity;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$this->connection, $this->company] = $this->seedCompanies();
        $this->entity = $this->entityOf($this->company, ['jurisdiction_id' => $this->placeOnTheMap('AE')->id]);
        $this->clerk = $this->clerkOf($this->company);
    }

    #[Test]
    public function a_protected_value_is_in_no_log_no_trail_no_search_and_nothing_a_model_reads(): void
    {
        $logged = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $said) use (&$logged): void {
            $logged[] = $said->message.' '.json_encode($said->context);
        });

        $this->protectedFacts();
        $this->artisan('premier:evaluate-obligations')->assertSuccessful();
        $this->artisan('premier:licence-renewals')->assertSuccessful();

        // Everything this application kept besides the register itself.
        $kept = '';

        foreach (DB::table('information_schema.tables')->where('table_schema', 'public')->where('table_type', 'BASE TABLE')->pluck('table_name') as $table) {
            if ($table !== 'legal_entity_facts') {
                $kept .= DB::table($table)->get()->toJson();
            }
        }

        // What was typed beside each of them is kept with it, and read from there by whoever may.
        $changes = $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'changes'))->json('data');
        $this->assertContains('Seen on the register of '.self::NAMES[1], array_column($changes, 'source_note'));

        // The owner, who may read all of it, searches: a search finds business records and not this.
        $owner = User::factory()->create(['is_owner' => true, 'is_active' => true])->refresh();
        $found = '';

        foreach (self::NAMES as $name) {
            $found .= json_encode($this->actingAs($owner)->getJson('/api/v1/search?q='.urlencode(explode(' ', $name)[0]))->assertOk()->json('data'));
        }

        // And the owner asks the assistant. What it is handed says that these are on record.
        app(CompanyContext::class)->resolve($owner, null);
        app(LegalEntityContext::class)->resolve($owner);
        $handed = (string) json_encode((new ToolRegistry([app(LegalStandingTool::class)]))
            ->invoke('legal_standing', [], new ToolContext($owner, app(CompanyContext::class), 'en'))->payload());
        $this->assertStringContainsString('shareholder', $handed);

        foreach ([...self::NAMES, 'AE-IBAN-778899'] as $word) {
            $this->assertStringNotContainsString($word, implode("\n", $logged), 'the log');
            $this->assertStringNotContainsString($word, $kept, 'a table that is not the register');
            $this->assertStringNotContainsString($word, $found, 'a search');
            $this->assertStringNotContainsString($word, $handed, 'what a model reads');
        }
    }

    #[Test]
    public function every_page_that_lists_them_masks_them_and_keeps_its_shape(): void
    {
        $this->protectedFacts();
        $reader = $this->granted([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES], $this->company);

        foreach (['', 'facts', 'twin', 'completeness', 'changes', 'timeline', 'ownership', 'capital', 'onboarding'] as $page) {
            $full = $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, $page));
            $masked = $this->actingAs($reader)->getJson($this->entityUrl($this->entity, $page));
            $this->assertSame($full->status(), $masked->status(), $page);

            foreach (self::NAMES as $name) {
                $this->assertStringNotContainsString($name, (string) $masked->getContent(), $page);
            }

            if ($page === 'facts') {
                $this->assertStringContainsString(self::NAMES[0], (string) $full->getContent(), 'and whoever may read them does');
                $this->assertSame(
                    array_map(static fn (array $row): array => array_keys($row['value']), $full->json('data')),
                    array_map(static fn (array $row): array => array_keys($row['value']), $masked->json('data')),
                );
            }
        }
    }

    #[Test]
    public function work_nobody_is_signed_in_for_sees_them_masked(): void
    {
        $this->protectedFacts();
        $written = app(LegalEntityContext::class)->runOnly((int) $this->entity->id, static fn (): array => EntityRecords::for(null)->facts(
            LegalEntityFact::query()->orderBy('id')->get(),
        ));

        $this->assertCount(4, $written);

        foreach ($written as $row) {
            $this->assertTrue($row['masked']);
            $this->assertSame([LegalFactKey::MASK], array_values(array_unique(array_values($row['value']))));
        }
    }

    #[Test]
    public function an_advisor_on_record_opens_nothing_and_ending_it_shows_at_once(): void
    {
        $advisor = $this->granted([Permissions::LEGAL_VIEW]);
        $body = fn (User $who): array => [
            'fact_key' => LegalFactKey::ASSIGNED_ADVISOR, 'effective_from' => '2026-01-01',
            'value' => ['name' => 'Example Advisor', 'role' => 'lawyer', 'user_id' => $who->id],
        ];
        $id = $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'facts'), $body($advisor))->assertCreated()->json('data.id');

        // Somebody with an account is named by it, and an account that does not exist is refused.
        $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'facts'), [
            ...$body($advisor), 'value' => ['name' => 'Nobody', 'user_id' => 999999],
        ])->assertUnprocessable()->assertJsonPath('problems', ['unknown:user_id']);

        // Being an advisor on record is a statement about the company. It lets nobody in.
        $this->actingAs($advisor)->getJson($this->entityUrl($this->entity))->assertNotFound();
        $this->actingAs($advisor)->getJson($this->entityUrl($this->entity, 'facts'))->assertNotFound();
        $this->assertSame(0, DB::table('user_legal_entity_access')->where('user_id', $advisor->id)->count());
        $this->assertFalse($advisor->refresh()->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES));

        $advisors = fn (): array => array_values(array_filter(
            $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'facts'))->json('data'),
            static fn (array $row): bool => $row['fact_key'] === LegalFactKey::ASSIGNED_ADVISOR,
        ));
        $this->assertCount(1, $advisors());
        $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'facts/'.$id.'/end'), [
            'effective_to' => BusinessTime::today()->subDay()->toDateString(), 'source_note' => 'The engagement ended',
        ])->assertOk();
        $this->assertSame([], $advisors());
    }

    #[Test]
    public function an_owner_is_beneficial_by_a_threshold_that_was_approved(): void
    {
        $place = $this->placeOnTheMap('AE');
        $outcome = ['rate' => '30', 'unit' => 'percent'];
        $draft = $this->approvedRule($place, RuleOutcome::RATE, $outcome, 'fixture.threshold.draft', activate: false, publish: false);
        $approved = $this->approvedRule($place, RuleOutcome::RATE, $outcome, 'fixture.threshold');
        $this->assertSame([LegalRuleVersion::REVIEWED, LegalRuleVersion::ACTIVE], [$draft->status, $approved->status]);

        $name = fn (int $version) => $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'facts'), [
            'fact_key' => LegalFactKey::ULTIMATE_BENEFICIAL_OWNER, 'effective_from' => '2026-01-01',
            'value' => ['name' => 'Example Person', 'percentage' => '40', 'basis' => 'ownership', 'threshold_rule_version_id' => $version],
        ]);

        // The share that makes somebody one is a rule of a place. No number stands in for it.
        $name((int) $draft->id)->assertUnprocessable();
        $name(999999)->assertUnprocessable();
        $this->assertSame((int) $approved->id, (int) $name((int) $approved->id)->assertCreated()->json('data.value.threshold_rule_version_id'));
    }

    #[Test]
    public function a_sync_changes_what_odoo_says_and_not_where_the_company_is_registered(): void
    {
        $emirate = $this->placeOnTheMap('AE-DU', 'AE', 'emirate', $this->placeOnTheMap('AE'));
        $this->actingAs($this->clerk)->patchJson($this->entityUrl($this->entity), [
            'jurisdiction_id' => $emirate->id, 'effective_on' => '2024-01-01', 'source_note' => 'The licence',
            'correction' => true, 'reason' => 'The licence names the emirate',
        ])->assertOk();
        $before = $this->entity->refresh()->getAttributes();
        $facts = DB::table('legal_entity_facts')->count();

        $this->app->instance(ProviderFactory::class, new PerConnectionProviderFactory([
            $this->connection->id => new TableOdooProvider(['res.company' => [[
                'id' => $this->company->odoo_id, 'name' => 'Renamed In Odoo', 'currency_id' => [1, 'AED'], 'country_id' => [2, 'Saudi Arabia'],
                'parent_id' => false, 'vat' => 'EX-NEW', 'email' => false, 'phone' => false, 'active' => true, 'sequence' => 1,
                'write_date' => '2026-12-01 10:00:00', 'create_date' => '2024-01-01 10:00:00',
            ]]]),
        ]));
        (new SyncOdooStep(connectionId: $this->connection->id, stepKey: 'companies', mode: 'initial'))->handle();

        $this->assertSame('Renamed In Odoo', $this->company->refresh()->name, 'the sync did run');
        $this->assertSame($before, $this->entity->refresh()->getAttributes());
        $this->assertSame($facts, DB::table('legal_entity_facts')->count());
    }

    #[Test]
    public function the_paper_behind_a_decision_keeps_its_versions_and_leaves_only_with_a_trace(): void
    {
        Storage::fake('local');
        $keeper = $this->granted([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_DOCUMENTS], $this->company);
        $file = fn (string $title, ?int $after = null): int => (int) $this->actingAs($keeper)->post($this->entityUrl($this->entity, 'documents'), array_filter([
            'file' => UploadedFile::fake()->createWithContent($title.'.pdf', "%PDF-1.4\n%".$title."\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF"),
            'classification' => 'incorporation_document', 'title' => $title, 'title_ar' => 'شهادة مثال', 'supersedes_id' => $after,
        ]), ['Accept' => 'application/json'])->assertCreated()->json('data.id');

        $first = $file('Certificate as issued');
        $act = $this->recordedAct($this->entity, 'incorporation', ['entity_form' => 'example_company', 'jurisdiction_code' => 'AE']);
        $this->proofOf($act, '2024-02-10', LegalDocument::query()->withoutGlobalScopes()->findOrFail($first));
        $second = $file('Certificate as corrected', $first);

        $shown = $this->actingAs($keeper)->getJson($this->entityUrl($this->entity, 'governance-acts/'.$act->id))->assertOk();
        $this->assertStringContainsString('Certificate as issued', (string) $shown->getContent(), 'a proof names the paper it was, and not the one that came after');
        $this->assertDoesNotMatchRegularExpression('/https?:|signature=|storage\\\\\/|"path"/', (string) $shown->getContent(), 'no address of a file is given out');

        // Both versions can still be fetched, by whoever may, and each time says so.
        foreach ([$first, $second] as $paper) {
            $this->actingAs($keeper)->get($this->entityUrl($this->entity, 'documents/'.$paper.'/download'))->assertOk();
        }

        $this->assertSame(2, AuditLog::query()->where('action', 'legal.document.downloaded')->count());
        $elsewhere = $this->entityOf(null, ['name' => 'Example Components']);
        $stranger = $this->granted([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_DOCUMENTS], $elsewhere);
        $this->actingAs($stranger)->get($this->entityUrl($this->entity, 'documents/'.$first.'/download'))->assertNotFound();
        $this->actingAs($stranger)->get($this->entityUrl($elsewhere, 'documents/'.$first.'/download'))->assertNotFound();
        $this->assertSame(2, AuditLog::query()->where('action', 'legal.document.downloaded')->count());
    }

    private function protectedFacts(): void
    {
        [$person, $holding, $bank, $firm] = self::NAMES;

        foreach ([
            [LegalFactKey::SHAREHOLDER, ['name' => $holding, 'percentage' => '100', 'is_entity' => true]],
            [LegalFactKey::ULTIMATE_BENEFICIAL_OWNER, ['name' => $person, 'percentage' => '100', 'basis' => 'ownership']],
            [LegalFactKey::BANK_ACCOUNT, ['bank_name' => $bank, 'currency' => 'AED', 'identifier' => 'AE-IBAN-778899']],
            [LegalFactKey::ASSIGNED_ADVISOR, ['name' => $firm, 'role' => 'lawyer']],
        ] as [$key, $value]) {
            $this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'facts'), [
                'fact_key' => $key, 'effective_from' => '2024-01-01', 'value' => $value,
                'source_note' => 'Seen on the register of '.$value[array_key_first($value)],
            ])->assertCreated();
        }
    }
}
