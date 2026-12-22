<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Domain\Access\Permissions;
use App\Jobs\SendPushNotification;
use App\Models\DeviceToken;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use App\Models\Notification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ClosesARisk;
use Tests\TestCase;

/**
 * The alert that has to arrive before a statutory deadline — V4 §21 R21.10.
 *
 * The requirement's last clause is the whole design: *"without putting the penalty amount in the
 * push body"*. A push is read on a lock screen, by whoever is holding the phone, and it leaves this
 * platform's permissions behind entirely — so one carrying "KWD 5,000 penalty: late VAT return,
 * Al-X Trading" would publish a figure gated behind `legal.view_financial_exposure` and a party
 * gated behind `legal.view_sensitive_parties` to anybody who glanced at the screen.
 *
 * So the strictest cases here are the ones that read the payload and assert what is *absent*.
 */
final class LegalDeadlineTest extends TestCase
{
    use ClosesARisk;
    use RefreshDatabase;

    private int $companyId = 0;

    private ?LegalEntity $entity = null;

    private ?User $reader = null;

    protected function setUp(): void
    {
        parent::setUp();

        // Mid-morning in Kuwait, and pinned: a push is suppressed during a reader's quiet hours,
        // so without a fixed clock this suite would pass by day and fail every evening.
        $this->travelTo(CarbonImmutable::create(2026, 6, 15, 10, 0, 0, 'Asia/Kuwait'));

        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $this->companyId = (int) $company->id;

        Queue::fake();
    }

    #[Test]
    public function an_approaching_deadline_reaches_a_compliance_reader_and_queues_a_push(): void
    {
        $reader = $this->complianceReader();
        $this->registerDevice($reader);
        $this->riskDueIn(14);

        $this->artisan('notifications:evaluate --type=legal_deadline_approaching')->assertSuccessful();

        $notification = Notification::query()->sole();

        self::assertSame($reader->id, $notification->user_id);
        self::assertSame('legal_deadline_approaching', $notification->type);
        self::assertSame('warning', $notification->severity);
        self::assertStringContainsString('14 days', (string) $notification->title);

        Queue::assertPushed(SendPushNotification::class);
    }

    #[Test]
    public function the_alert_carries_no_penalty_figure_no_title_and_no_counterparty(): void
    {
        /*
         * R21.10 by name, and the two gates beside it. The notification row travels to every
         * client that lists it and the notifications table has no notion of either of the
         * register's narrower grants, so the figure and the words stay behind the authentication
         * — on the screen the deep link opens, where both gates apply.
         */
        $this->registerDevice($this->complianceReader());

        $risk = $this->riskDueIn(3, [
            'title' => 'Al-Rayyan Trading was invoiced without a tax number',
            'title_ar' => 'فُوتِرت شركة الريان للتجارة دون رقم ضريبي',
            'description' => 'The counterparty Al-Rayyan Trading WLL has no tax registration on file.',
            'description_ar' => 'الطرف المقابل شركة الريان للتجارة لا يحمل تسجيلاً ضريبياً.',
            'penalty_amount' => '5000.000000',
            'penalty_currency' => 'KWD',
            'penalty_basis' => 'expected',
        ]);

        $this->artisan('notifications:evaluate --type=legal_deadline_approaching')->assertSuccessful();

        $notification = Notification::query()->sole();
        $everything = implode(' ', [
            (string) $notification->title,
            (string) $notification->title_ar,
            (string) $notification->body,
            (string) $notification->body_ar,
            json_encode($notification->data, JSON_UNESCAPED_UNICODE) ?: '',
        ]);

        foreach (['5000', '5,000', 'KWD', 'Al-Rayyan', 'الريان', 'tax number', 'ضريبي'] as $secret) {
            self::assertStringNotContainsString($secret, $everything, 'the alert leaked "'.$secret.'"');
        }

        // What it does carry: a record id, the date and how long is left.
        self::assertSame((int) $risk->id, $notification->data['legal_risk_id'] ?? null);
        self::assertSame(3, $notification->data['days_remaining'] ?? null);
        self::assertSame('/legal/risks/'.$risk->id.'?entity='.$risk->legal_entity_id, $notification->deep_link);
    }

    #[Test]
    public function a_passed_deadline_is_a_danger_alert_and_keeps_being_said(): void
    {
        // A statutory deadline that has gone is a breach in progress, whatever the severity of the
        // risk behind it — and it stays said while the risk is open, because the thing that makes
        // it stop being true is somebody closing it.
        $this->registerDevice($this->complianceReader());
        $this->riskDueIn(-5, ['severity' => 'low']);

        $this->artisan('notifications:evaluate --type=legal_deadline_approaching')->assertSuccessful();

        $notification = Notification::query()->sole();

        self::assertSame('danger', $notification->severity);
        self::assertStringContainsString('has passed', (string) $notification->title);
        self::assertSame(-5, $notification->data['days_remaining'] ?? null);
    }

    #[Test]
    public function a_closed_risk_raises_nothing(): void
    {
        // The deadline on a resolved risk is history. Saying it would put a decision in front of
        // somebody who has already made it.
        $this->registerDevice($this->complianceReader());
        // `legal_risks_a_closure_is_attributed`: a closed risk names who closed it and when.
        $this->riskDueIn(7, [
            'remediation_state' => 'resolved',
            'closed_by' => $this->complianceReader()->id,
            'closed_at' => now(),
            'closure_note' => 'Filed and the penalty paid.',
            'closure_approval_id' => $this->spentClosure((int) $this->entity()->id, $this->complianceReader()),
        ]);

        $this->artisan('notifications:evaluate --type=legal_deadline_approaching')->assertSuccessful();

        self::assertSame(0, Notification::query()->count());
    }

    #[Test]
    public function a_models_proposal_raises_nothing(): void
    {
        /*
         * R21.19 reaching the notification path. A model's reading of a document is a proposal
         * until a person says otherwise, and a push is the least reviewable place in the platform
         * for one to surface — an owner acting on a deadline a model inferred has acted on
         * something nobody checked.
         */
        $this->registerDevice($this->complianceReader());
        $this->riskDueIn(7, [
            'provenance' => 'ai_proposed',
            'legal_rule_version_id' => $this->citedRuleVersion(),
        ]);

        $this->artisan('notifications:evaluate --type=legal_deadline_approaching')->assertSuccessful();

        self::assertSame(0, Notification::query()->count());
    }

    #[Test]
    public function a_reader_without_the_compliance_centre_hears_nothing(): void
    {
        $reader = $this->complianceReader();
        $salesperson = $this->userWith([Permissions::SALES_VIEW], [$this->companyId]);

        $this->riskDueIn(7);
        $this->artisan('notifications:evaluate --type=legal_deadline_approaching')->assertSuccessful();

        self::assertSame([$reader->id], Notification::query()->pluck('user_id')->all());
        self::assertSame(0, Notification::query()->where('user_id', $salesperson->id)->count());
    }

    #[Test]
    public function an_entity_with_no_verified_company_raises_nothing(): void
    {
        /*
         * The dispatcher decides an audience with `canAccessCompany()` and knows nothing about
         * legal entities, so a candidate with no company would reach every `legal.view` holder in
         * the business — including those with no access to the entity the deadline belongs to.
         * Silence is the honest outcome: the risk is still on the register, where a reader of that
         * entity sees it.
         */
        $this->registerDevice($this->complianceReader());

        $this->riskDueIn(7);
        DB::table('legal_entity_companies')->update(['link_state' => 'proposed']);

        $this->artisan('notifications:evaluate --type=legal_deadline_approaching')->assertSuccessful();

        self::assertSame(0, Notification::query()->count());
    }

    #[Test]
    public function running_twice_in_a_day_does_not_nag(): void
    {
        $this->registerDevice($this->complianceReader());
        $this->riskDueIn(7);

        $this->artisan('notifications:evaluate --type=legal_deadline_approaching')->assertSuccessful();
        $this->artisan('notifications:evaluate --type=legal_deadline_approaching')->assertSuccessful();

        self::assertSame(1, Notification::query()->count());
    }

    // ── fixtures ──────────────────────────────────────────────────────────────────────────────

    /**
     * The reader who holds the centre, created once.
     *
     * Memoised on the instance, because `userWith()` makes a new row on every call and the entity
     * fixture needs this user too: without it each case had two `legal.view` holders and every
     * count was double.
     */
    private function complianceReader(): User
    {
        return $this->reader ??= $this->userWith([Permissions::LEGAL_VIEW], [$this->companyId]);
    }

    private function registerDevice(User $user): void
    {
        DeviceToken::query()->create([
            'user_id' => $user->id,
            'token_hash' => hash('sha256', 'device-'.$user->id),
            'token' => 'device-'.$user->id,
            'platform' => 'ios',
            'device_name' => 'Owner iPhone',
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function riskDueIn(int $days, array $overrides = []): LegalRisk
    {
        /** @var LegalRisk $risk */
        $risk = LegalRisk::query()->withoutLegalEntityScope()->create($overrides + [
            'legal_entity_id' => $this->entity()->id,
            'title' => 'The quarterly return was filed late',
            'title_ar' => 'قُدِّم الإقرار الربع سنوي متأخراً',
            'description' => 'The return was filed after the statutory date.',
            'description_ar' => 'قُدِّم الإقرار بعد الموعد النظامي.',
            'severity' => 'high',
            'likelihood' => 'likely',
            'provenance' => 'observed',
            'determination' => 'possible',
            'remediation_state' => 'open',
            'detected_on' => CarbonImmutable::now()->subDays(30)->toDateString(),
            'statutory_deadline' => CarbonImmutable::now()->addDays($days)->toDateString(),
            'recorded_at' => now(),
        ]);

        return $risk;
    }

    private function entity(): LegalEntity
    {
        if ($this->entity !== null) {
            return $this->entity;
        }

        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Cedarline Trading FZ-LLC',
            'name_ar' => 'سيدارلاين للتجارة',
            'country_code' => 'KW',
            'status' => 'active',
        ]);

        DB::table('legal_entity_companies')->insert([
            'legal_entity_id' => $entity->id,
            'company_id' => $this->companyId,
            'odoo_connection_id' => DB::table('companies')->where('id', $this->companyId)->value('odoo_connection_id'),
            'link_state' => 'verified',
            // `legal_entity_companies_verified_is_attributed`: a verification names who made it.
            'verified_by' => $this->complianceReader()->id,
            'verified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $this->entity = $entity;
    }

    /** A rule version an `ai_proposed` risk can cite — R21.22 requires one. */
    private function citedRuleVersion(): int
    {
        $jurisdiction = DB::table('jurisdictions')->insertGetId([
            'code' => 'KW',
            'level' => 'country',
            'country_code' => 'KW',
            'name' => 'Kuwait',
            'name_ar' => 'الكويت',
            'coverage_status' => 'unknown',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $packId = (int) DB::table('country_packs')->insertGetId([
            'jurisdiction_id' => $jurisdiction,
            'topic' => 'penalties',
            'code' => 'KW.vat.penalties',
            'title' => 'Penalties',
            'title_ar' => 'الغرامات',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $packVersionId = (int) DB::table('country_pack_versions')->insertGetId([
            'country_pack_id' => $packId,
            'version_label' => '1.0.0',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ruleId = (int) DB::table('legal_rules')->insertGetId([
            'country_pack_id' => $packId,
            'key' => 'late_filing_penalty',
            'kind' => 'penalty',
            'title' => 'Penalty for filing late',
            'title_ar' => 'غرامة التأخير',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int) DB::table('legal_rule_versions')->insertGetId([
            'legal_rule_id' => $ruleId,
            'country_pack_version_id' => $packVersionId,
            'version_label' => '1.0.0',
            'status' => 'draft',
            'expression' => json_encode(['all' => []]),
            'expression_digest' => hash('sha256', 'late_filing_penalty'),
            'inputs' => json_encode([]),
            'outcome' => json_encode(['penalty' => 'fixed']),
            'provenance' => 'human',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
