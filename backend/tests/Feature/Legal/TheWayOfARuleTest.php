<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Approval;
use App\Models\ApprovalEvent;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\RecordsALegalEntity;
use Tests\Support\SignsInAfresh;
use Tests\Support\WorksTheQueue;
use Tests\TestCase;

/**
 * A rule through its real addresses, from an empty pack to the duty a worker finds with it: written
 * by one person, put in force by another who typed the password again, and by nobody else.
 *
 * The place, the authority, its text and the return are invented.
 */
final class TheWayOfARuleTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RecordsALegalEntity;
    use RefreshDatabase;
    use SignsInAfresh;
    use WorksTheQueue;

    private const PACKS = '/api/v1/legal/packs';

    private const A_RULE = ['kind' => RuleOutcome::FILING_REQUIREMENT, 'title' => 'An invented return', 'title_ar' => 'إقرار مخترع'];

    private Company $company;

    private Company $another;

    private Jurisdiction $place;

    private LegalEntity $entity;

    private User $curator;

    private User $approver;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-22 09:00:00');
        $this->seedPermissions();
        [, $this->company, $this->another] = $this->seedCompanies();
        $this->place = $this->placeOnTheMap('ZZ', 'ZZ');
        $this->place->forceFill(['timezone' => 'Asia/Dubai'])->save();
        $this->entity = $this->entityOf($this->company, ['jurisdiction_id' => $this->place->id]);
        $this->curator = $this->ruleCurator();
        $this->approver = $this->ruleApprover();
        $this->reader = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);
    }

    #[Test]
    public function it_is_written_by_one_person_put_in_force_by_another_and_found_by_a_worker(): void
    {
        $this->workWaits();
        [$pack, $packVersion, $rule, $version] = $this->written();

        $this->assertDatabaseHas('legal_rule_versions', [
            'id' => $version, 'legal_rule_id' => $rule, 'country_pack_version_id' => $packVersion,
            'status' => LegalRuleVersion::REVIEWED, 'reviewed_by' => $this->curator->id, 'approval_id' => null,
        ]);
        $this->assertDatabaseHas('legal_rule_version_sources', ['legal_rule_version_id' => $version, 'article_note' => 'Article 1']);

        // Asked for, agreed to by a person who read these very words, and used.
        $on = $pack.'/rules/'.$rule.'/versions/'.$version;
        $asked = $this->callAs($this->approver, 'POST', $on.'/activation')->assertCreated()
            ->assertJsonStructure(['data' => ['approval_id', 'operation', 'payload_digest', 'status']])
            ->assertJsonPath('data.operation', 'legal.rule_version.activate')->assertJsonPath('data.status', Approval::PENDING)
            ->json('data');
        $this->agreed($asked);
        $this->callAs($this->approver, 'POST', $on.'/activate', ['approval_id' => $asked['approval_id']])->assertOk()
            ->assertJsonPath('data.status', LegalRuleVersion::ACTIVE);

        $edition = $pack.'/versions/'.$packVersion;
        $this->callAs($this->curator, 'POST', $edition.'/status', ['status' => CountryPackVersion::REVIEWED])->assertOk();
        $this->callAs($this->curator, 'POST', $edition.'/dry-run')->assertCreated();
        $asked = $this->callAs($this->approver, 'POST', $edition.'/publication')->assertCreated()
            ->assertJsonPath('data.operation', 'legal.country_pack.publish')->json('data');
        $this->agreed($asked);
        $this->callAs($this->approver, 'POST', $edition.'/publish', ['approval_id' => $asked['approval_id']])->assertOk()
            ->assertJsonPath('data.status', CountryPackVersion::ACTIVE);

        $this->assertDatabaseHas('legal_rule_versions', ['id' => $version, 'status' => LegalRuleVersion::ACTIVE]);
        $this->assertDatabaseHas('country_pack_versions', ['id' => $packVersion, 'status' => CountryPackVersion::ACTIVE, 'approval_id' => $asked['approval_id']]);
        // Each stands for this very version and is not used up by it. That it was acted on is in its history.
        self::assertSame(2, ApprovalEvent::query()->where('action', ApprovalEvent::CONSUMED)->count());

        // In force, and nobody has asked it anything yet: once for the rule, once for its pack.
        self::assertSame(['ReevaluateLegalEntity', 'ReevaluateLegalEntity'], $this->waitingWork());
        self::assertSame(0, LegalObligation::query()->withoutGlobalScopes()->count());

        $this->aWorkerComes();

        $duty = LegalObligation::query()->withoutGlobalScopes()->sole();
        self::assertSame(
            [(int) $this->entity->id, $version, LegalObligation::DERIVED, '2026-Q4'],
            [(int) $duty->legal_entity_id, (int) $duty->determined_rule_version_id, $duty->origin, $duty->period_key],
        );
        $this->assertDatabaseHas('legal_monitoring_runs', ['legal_entity_id' => $this->entity->id, 'cause' => 'rule_change', 'state' => 'finished', 'found' => 1]);

        // The law is everybody's to read. What it asks of a company is not.
        $this->callAs($this->reader, 'GET', '/api/v1/legal/obligations/'.$duty->id)->assertOk()->assertJsonPath('data.determined_rule_version_id', $version);
        $stranger = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->another->id]);
        $this->callAs($stranger, 'GET', $pack.'/rules/'.$rule)->assertOk()
            ->assertJsonPath('data.versions.0.id', $version)->assertJsonPath('data.versions.0.is_active', true);
        $this->callAs($stranger, 'GET', '/api/v1/legal/obligations/'.$duty->id)->assertNotFound();

        $wrote = ['legal.rule_version.cited', 'legal.rule_version.marked'];
        $decided = ['legal.rule_version.activation_requested', 'legal.rule_version.activated', 'legal.country_pack_version.publication_requested', 'legal.country_pack_version.published'];
        self::assertSame(
            [...array_map(fn (string $step): array => [$step, $this->curator->id], $wrote), ...array_map(fn (string $step): array => [$step, $this->approver->id], $decided)],
            AuditLog::query()->whereIn('action', [...$wrote, ...$decided])->orderBy('id')->get()->map(static fn (AuditLog $entry): array => [$entry->action, $entry->user_id])->all(),
        );
    }

    #[Test]
    public function a_reader_writes_nothing_and_whoever_writes_a_rule_does_not_put_it_in_force(): void
    {
        $this->callAs($this->reader, 'POST', self::PACKS, $this->aPack())->assertForbidden()->assertJsonStructure(['error', 'message', 'message_ar']);
        [$pack, $packVersion, $rule, $version] = $this->written();
        $on = $pack.'/rules/'.$rule.'/versions/'.$version;
        $counted = $this->counted();

        foreach ([$this->reader, $this->approver] as $noWriter) {
            $this->callAs($noWriter, 'POST', $pack.'/versions', ['version_label' => '2026.02', 'effective_from' => '2026-02-01'])->assertForbidden();
            $this->callAs($noWriter, 'POST', $pack.'/rules', ['key' => 'duty.other'] + self::A_RULE)->assertForbidden();
            $this->callAs($noWriter, 'POST', $pack.'/rules/'.$rule.'/versions', $this->words($packVersion))->assertForbidden();
            $this->callAs($noWriter, 'POST', $on.'/status', ['status' => LegalRuleVersion::DRAFT])->assertForbidden();
        }

        foreach ([$this->reader, $this->curator] as $noApprover) {
            $this->callAs($noApprover, 'POST', $on.'/activation')->assertForbidden();
            $this->callAs($noApprover, 'POST', $on.'/activate')->assertForbidden();
            $this->callAs($noApprover, 'POST', $pack.'/versions/'.$packVersion.'/publication')->assertForbidden();
            $this->callAs($noApprover, 'POST', $pack.'/versions/'.$packVersion.'/publish')->assertForbidden();
        }

        $asked = $this->callAs($this->approver, 'POST', $on.'/activation')->assertCreated()->json('data');
        $this->decides($this->curator, $asked)->assertForbidden()->assertJsonPath('problems', ['not_permitted']);

        self::assertSame($counted, $this->counted());
        self::assertSame(LegalRuleVersion::REVIEWED, LegalRuleVersion::query()->findOrFail($version)->status);
    }

    #[Test]
    public function it_enters_into_force_only_on_an_approval_and_a_password_typed_just_now(): void
    {
        [$pack, , $rule, $version] = $this->written();
        $on = $pack.'/rules/'.$rule.'/versions/'.$version;
        $asked = $this->callAs($this->approver, 'POST', $on.'/activation')->assertCreated()->json('data');

        $this->callAs($this->approver, 'POST', $on.'/activate')->assertUnprocessable();
        $this->callAs($this->approver, 'POST', $on.'/activate', ['approval_id' => $asked['approval_id']])->assertUnprocessable()->assertJsonPath('problems', ['not_approved']);
        $this->decides($this->approver, $asked, ['seen_digest' => hash('sha256', 'other words')])->assertUnprocessable()->assertJsonPath('problems', ['digest_mismatch']);
        self::assertSame(Approval::PENDING, Approval::query()->withoutGlobalScopes()->findOrFail($asked['approval_id'])->status);

        $this->agreed($asked);
        $this->callAs($this->approver, 'POST', $on.'/activate', ['approval_id' => $asked['approval_id']], freshPassword: false)
            ->assertForbidden()->assertJsonPath('error', 'reauth_required');
        self::assertSame(LegalRuleVersion::REVIEWED, LegalRuleVersion::query()->findOrFail($version)->status);

        $this->callAs($this->approver, 'POST', $on.'/activate', ['approval_id' => $asked['approval_id']])->assertOk();
        self::assertSame(LegalRuleVersion::ACTIVE, LegalRuleVersion::query()->findOrFail($version)->status);
    }

    /** @return array<string, mixed> */
    private function aPack(): array
    {
        return ['jurisdiction_id' => $this->place->id, 'topic' => 'licensing', 'code' => 'FIX.licensing', 'title' => 'Fixture pack', 'title_ar' => 'حزمة اختبارية'];
    }

    /** @return array<string, mixed> */
    private function words(int $packVersion): array
    {
        return [
            'country_pack_version_id' => $packVersion, 'version_label' => '2026.01', 'effective_from' => '2026-01-01',
            'expression' => ['always' => true], 'inputs' => [], 'outcome' => ['form' => 'EXAMPLE-1', 'frequency' => 'quarter'],
            'cases' => [['name' => 'Nothing on record', 'evidence' => [], 'expects' => 'yes']],
        ];
    }

    /**
     * Written, cited and reviewed by the curator, each step at its own address.
     *
     * @return array{string, int, int, int} the pack's address, its version, the rule and the rule's version
     */
    private function written(): array
    {
        $pack = self::PACKS.'/'.$this->callAs($this->curator, 'POST', self::PACKS, $this->aPack())->assertCreated()->assertJsonPath('data.code', 'FIX.licensing')->json('data.id');
        $packVersion = (int) $this->callAs($this->curator, 'POST', $pack.'/versions', ['version_label' => '2026.01', 'effective_from' => '2026-01-01'])
            ->assertCreated()->assertJsonPath('data.status', CountryPackVersion::DRAFT)->json('data.id');
        $rule = (int) $this->callAs($this->curator, 'POST', $pack.'/rules', ['key' => 'duty.return'] + self::A_RULE)->assertCreated()->json('data.id');
        $version = (int) $this->callAs($this->curator, 'POST', $pack.'/rules/'.$rule.'/versions', $this->words($packVersion))->assertCreated()
            ->assertJsonPath('data.status', LegalRuleVersion::DRAFT)->assertJsonPath('data.digest_matches', true)->assertJsonPath('data.provenance', 'human')
            ->json('data.id');

        $on = $pack.'/rules/'.$rule.'/versions/'.$version;
        $this->callAs($this->curator, 'POST', $on.'/citations', ['legal_source_version_id' => $this->acceptedSourceText()->id, 'article_note' => 'Article 1'])->assertCreated();
        $this->callAs($this->curator, 'POST', $on.'/status', ['status' => LegalRuleVersion::REVIEWED])->assertOk()->assertJsonPath('data.status', LegalRuleVersion::REVIEWED);

        return [$pack, $packVersion, $rule, $version];
    }

    /** @param  array<string, mixed>  $asked */
    private function agreed(array $asked): void
    {
        $this->decides($this->approver, $asked)->assertOk()->assertJsonPath('data.status', Approval::APPROVED);
    }

    /**
     * @param  array<string, mixed>  $asked
     * @param  array<string, mixed>  $said
     */
    private function decides(User $who, array $asked, array $said = []): TestResponse
    {
        return $this->callAs($who, 'POST', '/api/v1/legal/approvals/'.$asked['approval_id'].'/approval', $said + ['seen_digest' => $asked['payload_digest'], 'qualification' => 'Adviser']);
    }

    /** @return array<string, int> */
    private function counted(): array
    {
        return array_map(static fn (string $table): int => DB::table($table)->count(), [
            'packs' => 'country_packs', 'versions' => 'country_pack_versions', 'rules' => (new LegalRule)->getTable(), 'words' => 'legal_rule_versions',
        ]);
    }
}
