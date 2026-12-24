<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Engagement;
use App\Domain\Legal\Advisers\AdviceSubject;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\ComplianceRequirement;
use App\Models\Jurisdiction;
use App\Models\LegalAdviceReview;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use App\Models\ReportExport;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\PreparesFilings;
use Tests\TestCase;

/**
 * What an adviser says of a duty, a return, a rule or a report.
 *
 * It is kept with their name, the moment and the version they read. It closes nothing, hands nothing
 * in and puts nothing in force, and nobody here can say it in their place.
 */
final class AdviserReviewsTest extends TestCase
{
    use EngagesAnAdviser;
    use PreparesFilings;
    use RefreshDatabase;

    private User $adviser;

    private UserLegalEntityAccess $engagement;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAFilingDesk();
        // The business is in the country whose rules these are.
        $this->entity->forceFill(['country_code' => 'ZZ'])->save();
        $this->adviser = $this->adviserFromOutside();
        $this->vouchedFor($this->adviser);
        $this->engagement = $this->engage($this->adviser, $this->entity, [
            'areas' => Engagement::AREAS, 'opens_accounting' => true, 'may_take_copies' => true, 'granted_by' => $this->owner->id,
        ]);
    }

    // ── A duty and a return ───────────────────────────────────────────────────────────

    #[Test]
    public function what_an_adviser_says_of_a_duty_is_kept_and_settles_nothing(): void
    {
        $review = $this->askedAbout(AdviceSubject::OBLIGATION, (int) $this->duty->id, ['question' => 'Is the period right?', 'wanted_by' => '2026-12-20']);

        // It is on the list of the one who was asked, and of no other adviser of the same business.
        self::assertSame([$review], $this->callAs($this->adviser, 'GET', $this->portal('reviews'))->assertOk()->json('data.*.id'));
        $another = $this->adviserFromOutside('external_lawyer', 'Birch Adviser');
        $this->engage($another, $this->entity);
        self::assertSame([], $this->callAs($another, 'GET', $this->portal('reviews'))->assertOk()->json('data'));
        $this->callAs($another, 'GET', $this->portal('reviews/'.$review))->assertNotFound();

        $this->says($review, 'queried')->assertUnprocessable()->assertJsonPath('problems', ['query_says_nothing']);
        $this->says($review, 'queried', 'The second sale of the month is missing.')->assertOk();
        $this->says($review, 'accepted')->assertUnprocessable()->assertJsonPath('problems', ['review_is_settled']);

        $kept = $this->kept($review);
        self::assertSame([(int) $this->adviser->id, 'answered', 'queried', 'The second sale of the month is missing.'], [(int) $kept->reviewer_id, $kept->state, $kept->verdict, $kept->remarks]);
        self::assertTrue($kept->answered_at->equalTo(now()));
        self::assertSame($kept->asked_digest, $kept->answered_digest);
        self::assertSame((int) $this->adviser->id, (int) AuditLog::query()->where('action', 'advisor.reviewed')->sole()->user_id);

        $read = $this->asTheBusinessReadsIt($review);
        self::assertSame(['Lantern Adviser', 'queried', 'The second sale of the month is missing.'], [$read['adviser']['name'], $read['verdict'], $read['remarks']]);
        self::assertSame($kept->answered_at->toIso8601String(), $read['answered_at']);

        // The duty is where it was, and moving it is for whoever looks after duties here.
        self::assertGreaterThan(5, $this->refusedEveryWriteUnder('legal/obligations/{obligation}', (int) $this->duty->id));
        $this->duty->refresh();
        self::assertSame([LegalObligation::UNKNOWN, LegalObligation::DRAFT], [$this->duty->compliance_status, $this->duty->lifecycle_state]);
    }

    #[Test]
    public function a_verdict_on_a_return_is_about_the_draft_they_read_and_hands_nothing_in(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $filing = $this->filledFiling();
        $this->made($filing)->assertCreated();
        $review = $this->askedAbout(AdviceSubject::FILING, $filing);

        $this->callAs($this->adviser, 'GET', self::FILINGS.'/'.$filing)->assertOk()->assertJsonPath('data.status', 'draft');
        $this->says($review, 'reviewed', 'It agrees with the ledger.')->assertOk();

        $kept = $this->kept($review);
        self::assertSame('reviewed', $kept->verdict);
        self::assertSame((string) $this->lastDocumentOf($filing)->content_sha256, ((array) $kept->answered_facts)['document_sha256']);
        self::assertFalse($this->asTheBusinessReadsIt($review)['versions']['moved_since_answered']);

        // The draft goes on being worked on, and the verdict stays with the one it was about.
        $this->callAs($this->owner, 'PUT', self::FILINGS.'/'.$filing.'/answers', ['answers' => ['C1' => 'Somebody else']])->assertOk();
        $versions = $this->asTheBusinessReadsIt($review)['versions'];
        self::assertSame([$kept->answered_digest, true], [$versions['answered'], $versions['moved_since_answered']]);
        self::assertNotSame($versions['answered'], $versions['now']);

        self::assertGreaterThan(5, $this->refusedEveryWriteUnder('legal/filings/{filing}', $filing));
        self::assertSame('draft', $this->statusOf($filing));
        Http::assertNothingSent();
    }

    #[Test]
    public function only_what_the_engagement_opens_is_put_to_them(): void
    {
        $this->engagement->update(['areas' => ['obligations'], 'may_take_copies' => false]);
        $ask = fn (string $kind, int $id, array $with = [], ?User $by = null): array => (array) $this
            ->asks($kind, $id, $with, $by)
            ->assertUnprocessable()
            ->json('problems');

        // One of another business is not there, whoever asks.
        $theirs = $this->dutyIn($this->jurisdiction, $this->anEntityOwning(Company::query()->where('name', 'Second Company')->sole(), 'Pebble Fixture FZ-LLC'));
        self::assertSame(['subject_unknown'], $ask(AdviceSubject::OBLIGATION, (int) $theirs->id));

        self::assertSame(['area_not_opened:rules'], $ask(AdviceSubject::RULE_VERSION, (int) $this->draftOfARule()->id));
        self::assertSame(['wanted_after_the_end'], $ask(AdviceSubject::OBLIGATION, (int) $this->duty->id, ['wanted_by' => '2027-06-30']));

        $report = $this->report();
        self::assertSame(['report_needs_more'], $ask(AdviceSubject::REPORT, (int) $report->id));
        // A report is its maker's until they put it forward.
        self::assertSame(['subject_unknown'], $ask(AdviceSubject::REPORT, (int) $report->id, by: $this->userWithEverything([(int) $this->company->id])));

        $review = $this->askedAbout(AdviceSubject::OBLIGATION, (int) $this->duty->id);
        self::assertSame(['already_asked_this'], $ask(AdviceSubject::OBLIGATION, (int) $this->duty->id));
        $this->callAs($this->owner, 'POST', $this->desk('/reviews/'.$review.'/withdrawal'))->assertOk();
        $this->says($review, 'reviewed')->assertUnprocessable()->assertJsonPath('problems', ['review_is_settled']);
    }

    #[Test]
    public function a_report_given_to_them_goes_by_its_name_and_is_the_file_and_nothing_else(): void
    {
        [$given, $kept] = [$this->report(), $this->report()];
        $this->callAs($this->owner, 'POST', $this->desk('/assignments'), ['kind' => 'report', 'subject_ids' => [(int) $given->id]])->assertCreated();

        $listed = $this->callAs($this->owner, 'GET', $this->desk('/assignments'))->assertOk()->json('data');
        self::assertStringContainsString('Compliance report', (string) json_encode($listed));
        $file = $this->callAs($this->adviser, 'GET', $this->portal('reports/'.$given->id.'/file'))->assertOk();
        self::assertStringContainsString('Compliance report-', (string) $file->headers->get('content-disposition'));
        self::assertSame($given->content_sha256, hash('sha256', $file->streamedContent()));

        $this->callAs($this->adviser, 'GET', $this->portal('reports/'.$kept->id.'/file'))->assertNotFound();
        $this->engagement->update(['may_take_copies' => false]);
        $this->callAs($this->adviser, 'GET', $this->portal('reports/'.$given->id.'/file'))->assertForbidden();
    }

    // ── A name under a rule or a report ───────────────────────────────────────────────

    #[Test]
    public function a_signature_on_a_rule_puts_nothing_in_force(): void
    {
        $licence = $this->licensed($this->adviser);
        $version = $this->draftOfARule();
        $review = $this->askedAbout(AdviceSubject::RULE_VERSION, (int) $version->id, ['question' => 'Is this what the law says?']);

        // They read what they sign, though it is not in force. Accepting it is a signature, and costs the password again.
        $this->callAs($this->adviser, 'GET', '/api/v1/legal/rule-versions/'.$version->id)->assertOk();
        $this->says($review, 'accepted')->assertUnprocessable()->assertJsonPath('problems', ['needs_a_signature']);
        $this->signs($review, freshPassword: false)->assertForbidden()->assertJsonPath('error', 'reauth_required');
        $this->signs($review)->assertOk()->assertJsonPath('data.signed_as', 'Synthetic Institute of Accountants, SYN-'.$this->adviser->id.', Fixtureland');

        $kept = $this->kept($review);
        self::assertSame([(int) $version->id, (int) $licence->id], [(int) $kept->subject_id, (int) $kept->standing_id]);
        self::assertSame($kept->asked_digest, $this->approvalOf($review)->subject_version);
        self::assertSame(LegalRuleVersion::REVIEWED, $version->fresh()->status);

        // Putting it in force is another act, of somebody who may, and takes a decision of its own.
        $rule = '/api/v1/legal/packs/'.$version->rule->country_pack_id.'/rules/'.$version->legal_rule_id.'/versions/'.$version->id;
        $this->callAs($this->adviser, 'POST', $rule.'/activation')->assertForbidden();
        $this->callAs($this->adviser, 'POST', $rule.'/activate', ['approval_id' => $kept->approval_id])->assertForbidden();
        $this->callAs($this->ruleCurator(), 'POST', $rule.'/activation')->assertForbidden();
        // Their yes to the wording is no approval of that act, so it is answered as one that is not there.
        $this->callAs($this->colleague(), 'POST', $rule.'/activate', ['approval_id' => $kept->approval_id])->assertNotFound()->assertJsonPath('problems', ['unknown:approval']);
        self::assertSame(LegalRuleVersion::REVIEWED, $version->fresh()->status);

        $asked = $this->callAs($this->owner, 'POST', $rule.'/activation')->assertCreated()->json('data');
        $this->callAs($this->colleague(), 'POST', '/api/v1/legal/approvals/'.$asked['approval_id'].'/approval', ['seen_digest' => $asked['payload_digest'], 'qualification' => 'Fixture lawyer'])->assertOk();
        $this->callAs($this->colleague(), 'POST', $rule.'/activate', ['approval_id' => $asked['approval_id']])->assertOk();
        self::assertSame(LegalRuleVersion::ACTIVE, $version->fresh()->status);

        // What was signed is what is in force, so the signature is still about it.
        self::assertFalse($this->asTheBusinessReadsIt($review)['versions']['moved_since_answered']);
    }

    /** The approval of a report is of that file, by its digest. The next one made is another report. */
    #[Test]
    public function an_approval_stays_with_the_file_it_was_given_for(): void
    {
        $this->licensed($this->adviser);
        $line = $this->aLineInTheReport();
        $first = $this->report();
        $review = $this->askedAbout(AdviceSubject::REPORT, (int) $first->id);

        $file = $this->callAs($this->adviser, 'GET', $this->portal('reviews/'.$review.'/file'))->assertOk()->streamedContent();
        self::assertSame((string) $first->content_sha256, hash('sha256', $file));
        self::assertSame((string) $first->content_sha256, AuditLog::query()->where('action', 'advisor.report_downloaded')->sole()->context['sha256']);

        $this->signs($review)->assertOk()->assertJsonPath('data.verdict', 'accepted');
        $approval = $this->approvalOf($review);
        $signed = (string) $this->kept($review)->answered_digest;
        self::assertSame(Approval::APPROVED, $approval->status);
        self::assertSame([(int) $first->id, $signed], [(int) $approval->payload['subject_id'], $approval->payload['version_sha256']]);

        // What it reports moves, and it is made again. Nobody has approved that one.
        $line->update(['due_on' => '2027-02-28']);
        $second = $this->report();
        self::assertNotSame($first->content_sha256, $second->content_sha256);
        self::assertSame(Approval::PENDING, $this->approvalOf($this->askedAbout(AdviceSubject::REPORT, (int) $second->id))->status);

        // Put in the place of the first, it does not take over its approval. Both versions are named.
        $first->update(['content_sha256' => $second->content_sha256, 'file_path' => $second->file_path]);
        $versions = $this->asTheBusinessReadsIt($review)['versions'];
        self::assertSame([$signed, true], [$versions['answered'], $versions['moved_since_answered']]);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $versions['now']);
        self::assertNotSame($signed, $versions['now']);
        $this->callAs($this->adviser, 'GET', $this->portal('reviews/'.$review.'/file'))->assertStatus(409)->assertJsonPath('problems', ['record_moved']);
    }

    #[Test]
    public function what_changed_after_the_question_is_not_signed_by_answering_it(): void
    {
        $this->licensed($this->adviser);
        $line = $this->aLineInTheReport();
        $first = $this->report();
        $review = $this->askedAbout(AdviceSubject::REPORT, (int) $first->id);
        $asked = $this->seenOf($review);

        $line->update(['due_on' => '2027-02-28']);
        $second = $this->report();
        $first->update(['content_sha256' => $second->content_sha256, 'file_path' => $second->file_path]);
        $now = $this->seenOf($review);

        self::assertNotSame($asked, $now);
        $this->signs($review, seen: $asked)->assertUnprocessable()->assertJsonPath('problems', ['record_moved']);
        $this->signs($review, seen: $now)->assertUnprocessable()->assertJsonPath('problems', ['moved_since_asked']);
        self::assertSame([LegalAdviceReview::OPEN, Approval::PENDING], [$this->kept($review)->state, $this->approvalOf($review)->status]);

        // Saying what is wrong with it needs no signature, and closes the request for one.
        $this->says($review, 'queried', 'Ask me about the file as it is now.')->assertOk();
        self::assertNotContains($this->approvalOf($review)->status, [Approval::PENDING, Approval::APPROVED]);
    }

    /** The one who asks is never the one who decides, and neither is anybody else on this side of the table. */
    #[Test]
    public function nobody_here_signs_in_the_place_of_an_adviser(): void
    {
        $this->licensed($this->adviser);

        foreach ([$this->askedToSignARule(), $this->askedToApproveAReport()] as $review) {
            $waiting = $this->approvalOf($review);
            $decision = ['seen_digest' => $waiting->payload_digest, 'qualification' => 'Fixture accountant'];
            $address = '/api/v1/legal/approvals/'.$waiting->id.'/approval';

            self::assertSame((int) $this->owner->id, (int) $waiting->requested_by);
            self::assertContains('needs_a_second_person', $this->callAs($this->owner, 'POST', $address, $decision)->assertForbidden()->json('problems'));
            $this->callAs($this->userWithEverything([(int) $this->company->id]), 'POST', $address, $decision)->assertForbidden();
            self::assertSame([Approval::PENDING, LegalAdviceReview::OPEN], [$waiting->fresh()->status, $this->kept($review)->state]);

            $this->signs($review)->assertOk();
            self::assertSame((int) $this->adviser->id, (int) $waiting->fresh()->decided_by);
        }
    }

    /** @return iterable<string, array{0: array<string, mixed>|null, 1?: string}> */
    public static function whatIsNoGroundToSignOn(): iterable
    {
        yield 'none on record' => [null];
        yield 'one that ended yesterday' => [['valid_until' => '2026-12-09']];
        yield 'one that begins tomorrow' => [['valid_from' => '2026-12-11']];
        yield 'one that was taken off the record' => [['withdrawn_at' => '2026-12-09 10:00:00', 'withdrawn_reason' => 'It was somebody else\'s.']];
        yield 'one of another profession' => [['discipline' => 'law']];
        yield 'one from another country' => [[], 'YY'];
    }

    /** @param  array<string, mixed>|null  $licence */
    #[Test]
    #[DataProvider('whatIsNoGroundToSignOn')]
    public function nothing_is_signed_without_a_licence_that_holds_today_and_there(?array $licence, ?string $country = null): void
    {
        if ($licence !== null) {
            $this->licensed($this->adviser, terms: $licence + ($country === null ? [] : ['jurisdiction_id' => Jurisdiction::query()->create([
                'code' => $country, 'level' => 'country', 'country_code' => $country, 'name' => 'Elsewhereland', 'name_ar' => 'بلاد أخرى', 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
            ])->id]));
        }

        foreach ([$this->askedToSignARule(), $this->askedToApproveAReport()] as $review) {
            self::assertSame(['no_current_standing'], $this->callAs($this->adviser, 'GET', $this->portal('reviews/'.$review))->assertOk()->json('meta.cannot_sign.*.key'));
            $this->signs($review)->assertUnprocessable()->assertJsonPath('problems', ['no_current_standing']);

            $kept = $this->kept($review);
            self::assertSame([LegalAdviceReview::OPEN, null, null], [$kept->state, $kept->standing_id, $kept->signed_as]);
            self::assertSame(Approval::PENDING, $this->approvalOf($review)->status);
        }
    }

    #[Test]
    public function a_signature_goes_on_naming_the_licence_it_was_given_on(): void
    {
        // The last day of a licence is one of its days, and one of a part of the country is of the country.
        $region = $this->placeCalled('ZZ-1', 'region', 'Fixture Region', 'إقليم تجريبي', $this->jurisdiction);
        $licence = $this->licensed($this->adviser, terms: ['number' => 'SYN-77', 'valid_until' => '2026-12-10', 'jurisdiction_id' => $region->id]);
        $named = 'Synthetic Institute of Accountants, SYN-77, Fixture Region';

        $review = $this->askedToSignARule();
        $this->signs($review)->assertOk()->assertJsonPath('data.signed_as', $named);
        self::assertSame($named, $this->approvalOf($review)->decider_qualification);

        $this->callAs($this->owner, 'POST', '/api/v1/legal/advisors/'.$this->adviser->id.'/credentials/'.$licence->id.'/withdrawal', ['reason' => 'It was given up.'])->assertOk();
        self::assertSame([$named, (int) $licence->id], [$this->asTheBusinessReadsIt($review)['signed_as'], (int) $this->kept($review)->standing_id]);
        $this->signs($this->askedToApproveAReport())->assertUnprocessable()->assertJsonPath('problems', ['no_current_standing']);
    }

    // ── What they are asked about ─────────────────────────────────────────────────────

    /** A version somebody reviewed and nobody put in force. */
    private function draftOfARule(): LegalRuleVersion
    {
        static $made = 0;

        return $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::RATE,
            ['rate' => '6', 'unit' => 'percent', 'tax' => TaxType::SALES],
            key: 'sales.draft_'.++$made,
            packCode: 'FIX.sales',
            topic: 'sales_tax',
            activate: false,
            publish: false,
        );
    }

    private function aLineInTheReport(): ComplianceRequirement
    {
        return ComplianceRequirement::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'module_key' => 'privacy', 'source_class' => 'guidance', 'title' => 'Fixture requirement',
            'issuer' => 'Fixture issuer', 'is_binding' => false, 'due_on' => '2027-01-31',
        ]);
    }

    private function report(): ReportExport
    {
        $made = $this->callAs($this->owner, 'POST', '/api/v1/legal/entities/'.$this->entity->id.'/compliance-reports/exports', ['dataset' => 'requirements', 'format' => 'csv'])->assertCreated();

        return ReportExport::query()->findOrFail($made->json('data.id'));
    }

    private function askedToSignARule(): int
    {
        return $this->askedAbout(AdviceSubject::RULE_VERSION, (int) $this->draftOfARule()->id);
    }

    private function askedToApproveAReport(): int
    {
        return $this->askedAbout(AdviceSubject::REPORT, (int) $this->report()->id);
    }

    // ── The two sides of the table ────────────────────────────────────────────────────

    private function desk(string $rest = ''): string
    {
        return '/api/v1/legal/entities/'.$this->entity->id.'/engagements/'.$this->engagement->id.$rest;
    }

    private function portal(string $rest): string
    {
        return '/api/v1/legal/portal/entities/'.$this->entity->id.'/'.$rest;
    }

    /** @param  array<string, mixed>  $with */
    private function asks(string $kind, int $id, array $with = [], ?User $by = null): TestResponse
    {
        return $this->callAs($by ?? $this->owner, 'POST', $this->desk('/reviews'), ['kind' => $kind, 'subject_id' => $id, ...$with]);
    }

    /** @param  array<string, mixed>  $with */
    private function askedAbout(string $kind, int $id, array $with = []): int
    {
        return (int) $this->asks($kind, $id, $with)->assertCreated()->json('data.id');
    }

    /** The version in front of the adviser, which every answer names. */
    private function seenOf(int $review): string
    {
        return (string) $this->callAs($this->adviser, 'GET', $this->portal('reviews/'.$review))->assertOk()->json('data.versions.now');
    }

    private function says(int $review, string $verdict, ?string $remarks = null): TestResponse
    {
        $seen = $this->seenOf($review);

        return $this->callAs($this->adviser, 'POST', $this->portal('reviews/'.$review.'/verdict'), ['verdict' => $verdict, 'remarks' => $remarks, 'seen' => $seen]);
    }

    private function signs(int $review, ?string $seen = null, bool $freshPassword = true): TestResponse
    {
        $seen ??= $this->seenOf($review);
        $door = $this->kept($review)->subject_kind === AdviceSubject::REPORT ? 'report-approval' : 'rule-signature';

        return $this->callAs($this->adviser, 'POST', $this->portal('reviews/'.$review.'/'.$door), ['seen' => $seen], $freshPassword);
    }

    private function kept(int $review): LegalAdviceReview
    {
        return LegalAdviceReview::query()->withoutLegalEntityScope()->findOrFail($review);
    }

    private function approvalOf(int $review): Approval
    {
        return Approval::query()->withoutGlobalScopes()->findOrFail($this->kept($review)->approval_id);
    }

    /** @return array<string, mixed> */
    private function asTheBusinessReadsIt(int $review): array
    {
        return collect($this->callAs($this->owner, 'GET', $this->desk())->assertOk()->json('data.reviews'))->firstWhere('id', $review);
    }

    /** How many addresses under a record write something. Each of them turns an adviser away. */
    private function refusedEveryWriteUnder(string $record, int $id): int
    {
        $tried = 0;

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/'.$record) || in_array('GET', $route->methods(), true)) {
                continue;
            }

            $address = '/'.preg_replace('/\{\w+\??\}/', '1', str_replace($record, preg_replace('/\{\w+\}/', (string) $id, $record), $route->uri()));
            $this->callAs($this->adviser, $route->methods()[0], $address)->assertForbidden()->assertJsonPath('error', 'outside_engagement');
            $tried++;
        }

        return $tried;
    }
}
