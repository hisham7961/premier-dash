<?php

declare(strict_types=1);

namespace Tests\Feature\Legal\Modules;

use App\Domain\Legal\LegalFactKey;
use App\Models\AuditLog;
use App\Models\ComplianceNotice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorksWithComplianceModules;
use Tests\TestCase;

/** When an incident or a request has to be answered, and the drafts that answer it. */
final class NoticesAndClocksTest extends TestCase
{
    use RefreshDatabase;
    use WorksWithComplianceModules;

    private const TEXT = 'To the authority: on 10 June an account of Example Person was read by somebody else.';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 09:00:00');
    }

    // ── The clock ───────────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_deadline_is_the_rules_own_days_counted_from_when_the_business_knew(): void
    {
        $rule = $this->clock('privacy.breach_notice', 3);

        // 21:30 on the 12th in London is already the 13th in Dubai, whose rule this is.
        $id = $this->breach(['aware_at' => '2026-06-12T21:30:00+00:00']);
        $line = $this->read($id)->json('data.deadlines.0');

        self::assertSame('dated', $line['state']);
        self::assertSame('2026-06-16', $line['due_on']);
        self::assertSame((int) $rule->id, $line['rule']['version_id']);
        self::assertSame('Asia/Dubai', $line['timezone']);

        // It is on the due list with the days that are left, and says a law asks for it.
        $due = collect($this->getJson($this->url('compliance-due-items'))->json('data'))->firstWhere('subject_id', $id);
        self::assertSame(['2026-06-16', 1, (int) $rule->id], [$due['due_on'], $due['days_left'], $due['rule_version_id']]);

        // The business having known a day earlier moves it a day earlier.
        $this->actingAs($this->manager())->patchJson($this->url('compliance-records/'.$id), ['fields' => ['aware_at' => '2026-06-11T21:30:00+00:00']])->assertOk();
        self::assertSame('2026-06-15', $this->read($id)->json('data.deadlines.0.due_on'));
    }

    #[Test]
    public function a_country_with_no_approved_rule_has_no_deadline_and_says_which(): void
    {
        $other = $this->country('KW', 'Kuwait', 'Asia/Kuwait');
        $this->clock('privacy.breach_notice', 3);

        $id = $this->breach(['jurisdictions' => [(int) $this->country()->id, (int) $other->id]]);
        $lines = collect($this->read($id)->json('data.deadlines'))->keyBy('jurisdiction.id');

        self::assertSame('dated', $lines[$this->country()->id]['state']);
        self::assertSame('no_approved_rule', $lines[$other->id]['state']);
        self::assertNull($lines[$other->id]['due_on']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $lines[$other->id]['because_ar']);
    }

    #[Test]
    public function the_rule_in_force_on_the_day_it_was_known_is_the_one_that_counts(): void
    {
        $first = $this->clock('privacy.breach_notice', 3);
        $id = $this->breach();

        $this->supersedeApprovedRule($first, ['anchor' => 'notice_date', 'offset_days' => 1], effectiveFrom: '2026-06-13');
        $this->actingAs($this->manager())->patchJson($this->url('compliance-records/'.$id), ['fields' => ['containment' => 'Password changed']])->assertOk();

        $line = $this->read($id)->json('data.deadlines.0');
        self::assertSame([(int) $first->id, '2026-06-15'], [$line['rule']['version_id'], $line['due_on']]);
    }

    #[Test]
    public function two_versions_of_the_rule_that_disagree_give_no_deadline_and_say_so(): void
    {
        $this->contestedBy($this->clock('privacy.breach_notice', 3), ['anchor' => 'notice_date', 'offset_days' => 30]);

        $line = $this->read($this->breach())->json('data.deadlines.0');

        self::assertSame(['undated', null], [$line['state'], $line['due_on']]);
        self::assertStringContainsString('Two approved versions', $line['because']);
        self::assertStringContainsString('نسختان معتمدتان', $line['because_ar']);
    }

    #[Test]
    public function nobody_having_said_when_it_was_known_starts_no_clock(): void
    {
        $this->clock('privacy.breach_notice', 3);
        $id = $this->breach(['aware_at' => null, 'subject_count' => null]);
        $read = $this->read($id);

        self::assertSame([], $read->json('data.deadlines'));
        self::assertContains('aware_at', $read->json('data.missing'));

        // Not counted yet is missing, and never a nought.
        self::assertContains('subject_count', $read->json('data.missing'));
        self::assertNull(self::fieldOf($read, 'subject_count'));
    }

    #[Test]
    public function a_request_from_a_person_is_answered_by_the_day_the_rule_gives(): void
    {
        $this->clock('privacy.data_subject_request', 30);
        $id = $this->request();

        self::assertSame('2026-07-10', $this->read($id)->json('data.deadlines.0.due_on'));

        // On the list everybody reads, it is a request and not a person.
        $due = $this->actingAs($this->reader())->getJson($this->url('compliance-due-items'))->assertOk();
        self::assertStringNotContainsString('Example Person', (string) $due->getContent());
        self::assertSame([$id], array_column($due->json('data'), 'subject_id'));
    }

    // ── The draft ───────────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_notice_is_drafted_approved_by_somebody_else_and_given_by_a_person_and_nothing_leaves(): void
    {
        Mail::fake();
        Queue::fake();
        Http::fake();

        $notice = $this->notice($this->breach());
        self::assertSame('draft', $notice['state']);

        // Not approved, so it cannot be recorded as given.
        $this->handover($notice['id'])->assertUnprocessable()->assertJsonPath('problems.0', 'not_approved:draft');

        $asked = $this->actingAs($this->manager())->postJson($this->url("compliance-notices/{$notice['id']}/approval-request"))->assertCreated();
        $asked->assertJsonPath('data.state', 'awaiting_approval');
        $this->handover($notice['id'])->assertUnprocessable()->assertJsonPath('problems.0', 'not_approved:awaiting_approval');

        $this->approve($asked->json('data.approval.id'));
        $this->actingAs($this->manager())->getJson($this->url('compliance-notices/'.$notice['id']))->assertJsonPath('data.state', 'approved');

        $this->travel(1)->hours();
        $given = $this->handover($notice['id'])->assertOk();
        $given->assertJsonPath('data.state', 'given');
        $given->assertJsonPath('data.given_by_name', 'A Lawyer');

        // The approval is spent, and the row can no longer change.
        $this->handover($notice['id'])->assertUnprocessable();
        $this->patchJson($this->url('compliance-notices/'.$notice['id']), ['body' => 'Something else'])->assertUnprocessable()->assertJsonPath('problems.0', 'already_given');

        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    #[Test]
    public function an_approval_covers_the_words_it_was_given_for_and_no_others(): void
    {
        $notice = $this->notice($this->breach());
        $asked = $this->actingAs($this->manager())->postJson($this->url("compliance-notices/{$notice['id']}/approval-request"))->assertCreated();
        $this->approve($asked->json('data.approval.id'));

        // One word more, and it is a draft again.
        $changed = $this->actingAs($this->manager())->patchJson($this->url('compliance-notices/'.$notice['id']), ['body' => self::TEXT.' Again.'])->assertOk();
        $changed->assertJsonPath('data.state', 'draft');
        $this->travel(1)->hours();
        $this->handover($notice['id'])->assertUnprocessable()->assertJsonPath('problems.0', 'not_approved:draft');

        // Somebody else as the recipient is a different notice too.
        $this->patchJson($this->url('compliance-notices/'.$notice['id']), ['body' => self::TEXT])->assertOk()->assertJsonPath('data.state', 'approved');
        $this->patchJson($this->url('compliance-notices/'.$notice['id']), ['recipient' => 'Somebody else'])->assertOk()->assertJsonPath('data.state', 'draft');
    }

    #[Test]
    public function the_words_are_for_those_who_may_read_names_and_are_nowhere_in_plain_sight(): void
    {
        $id = $this->breach();
        $notice = $this->notice($id);
        $asked = $this->actingAs($this->manager())->postJson($this->url("compliance-notices/{$notice['id']}/approval-request"))->assertCreated();

        $seen = $this->actingAs($this->reader())->getJson($this->url('compliance-notices/'.$notice['id']))->assertOk();
        $seen->assertJsonPath('data.body', LegalFactKey::MASK)->assertJsonPath('data.withheld', true);
        self::assertStringNotContainsString('Example Person', (string) $this->getJson($this->url('compliance-records/'.$id))->getContent());
        $this->postJson($this->url("compliance-records/{$id}/notices"), $this->draft())->assertForbidden();

        $places = [
            'compliance_notices' => DB::table('compliance_notices')->get(),
            'approvals' => DB::table('approvals')->where('id', $asked->json('data.approval.id'))->get(),
            'audit_logs' => AuditLog::query()->get(),
        ];

        foreach ($places as $table => $rows) {
            self::assertStringNotContainsString('Example Person', $rows->toJson(JSON_UNESCAPED_UNICODE), $table);
        }

        self::assertGreaterThan(0, ComplianceNotice::query()->withoutLegalEntityScope()->count());
    }

    #[Test]
    public function a_register_offers_only_the_notices_it_declares_and_a_closed_entry_takes_none(): void
    {
        $id = $this->breach();
        $this->actingAs($this->manager())->postJson($this->url("compliance-records/{$id}/notices"), $this->draft(['purpose' => 'request_answer']))
            ->assertUnprocessable()->assertJsonPath('problems.0', 'unknown:purpose');

        $this->patchJson($this->url("compliance-records/{$id}/status"), ['status' => 'closed'])->assertOk();
        $this->postJson($this->url("compliance-records/{$id}/notices"), $this->draft())
            ->assertUnprocessable()->assertJsonPath('problems.0', 'not_open:closed');
    }

    #[Test]
    public function a_notice_nobody_gave_in_time_is_withdrawn_with_a_reason(): void
    {
        $notice = $this->notice($this->breach());
        $asked = $this->actingAs($this->manager())->postJson($this->url("compliance-notices/{$notice['id']}/approval-request"))->assertCreated();

        $this->postJson($this->url("compliance-notices/{$notice['id']}/withdrawal"), ['withdrawn_because' => 'It turned out to be nothing.'])
            ->assertOk()->assertJsonPath('data.state', 'withdrawn');

        // What waited for a signature no longer does.
        self::assertSame('superseded', DB::table('approvals')->where('id', $asked->json('data.approval.id'))->value('status'));
    }

    // ── Helpers ─────────────────────────────────────────────────────────────────────────────

    /** @param  array<string, mixed>  $fields */
    private function breach(array $fields = []): int
    {
        return $this->record('breach', 'Account read by somebody else', array_filter([
            'detected_at' => '2026-06-10T08:00:00+00:00', 'aware_at' => '2026-06-12T06:00:00+00:00', 'data_categories' => ['contact'],
            'subject_count' => 14, 'severity' => 'medium', 'containment' => 'Session ended', ...$fields,
        ], static fn (mixed $value): bool => $value !== null));
    }

    private function request(): int
    {
        return $this->record('data_subject_request', '', [
            'request_type' => 'access', 'received_at' => '2026-06-10T08:00:00+00:00', 'identity_check' => 'confirmed', 'person_name' => 'Example Person',
        ], ['retain_until' => '2027-06-10']);
    }

    private function read(int $id): TestResponse
    {
        return $this->actingAs($this->manager())->getJson($this->url('compliance-records/'.$id))->assertOk();
    }

    /** @return array<string, mixed> */
    private function notice(int $record): array
    {
        return $this->actingAs($this->manager())->postJson($this->url("compliance-records/{$record}/notices"), $this->draft())->assertCreated()->json('data');
    }

    /** @return array<string, mixed> */
    private function draft(array $changes = []): array
    {
        return ['purpose' => 'authority_notice', 'language' => 'en', 'recipient' => 'Fixture Data Office', 'body' => self::TEXT, ...$changes];
    }

    private function handover(int $notice): TestResponse
    {
        return $this->actingAs($this->manager())->postJson($this->url("compliance-notices/{$notice}/handover"), [
            'given_at' => now()->toIso8601String(), 'given_by_name' => 'A Lawyer', 'given_how' => 'official_portal', 'given_reference' => 'REF-9',
        ]);
    }
}
