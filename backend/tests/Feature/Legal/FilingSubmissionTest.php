<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Filings\FilingConnectors;
use App\Domain\Legal\Filings\FilingSubmissions;
use App\Domain\Legal\Filings\SubmissionGate;
use App\Domain\Legal\Filings\TaxonomyValidator;
use App\Domain\Support\ArtifactClass;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalFilingEndpoint;
use App\Models\LegalFilingSubmission;
use App\Models\LegalTaxonomy;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PreparesFilings;
use Tests\Support\StandInConnector;
use Tests\TestCase;

/**
 * What happens to a filing outside this platform, and what this platform may say about it.
 *
 * It says "submitted" when a person writes down that they handed it in, and "accepted" when somebody
 * writes down that the authority said so. It sends nothing by itself, and as it is shipped it sends
 * nothing at all.
 */
final class FilingSubmissionTest extends TestCase
{
    use PreparesFilings;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAFilingDesk();
        StandInConnector::reset();
        // Any request to anywhere fails the test it happens in.
        Http::preventStrayRequests();
        Http::fake();
    }

    // ── As it is shipped ──────────────────────────────────────────────────────────────

    /** Everything else in place, and it is still off. */
    #[Test]
    public function as_shipped_every_way_of_sending_refuses_and_says_why(): void
    {
        self::assertFalse(SubmissionGate::isOpen());
        $id = $this->approvedFiling();
        $this->connected(open: false);

        foreach (['submit', 'external-approval'] as $act) {
            $refused = $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$id.'/'.$act)->assertUnprocessable();
            self::assertContains('sending_is_off', $refused->json('problems'), $act);
            $said = $refused->json('details.0');
            self::assertSame('sending_is_off', $said['code']);
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $said['ar']);
            self::assertNotEmpty($said['en']);
        }

        $gate = $this->callAs($this->owner, 'GET', self::FILINGS.'/'.$id.'/submission')->assertOk()->json('data');
        self::assertFalse($gate['may_be_sent']);
        self::assertSame(['sending_is_off', 'sending_not_approved'], array_column($gate['missing'], 'code'));

        self::assertSame('approved', $this->statusOf($id));
        self::assertSame([], StandInConnector::$received);
        Http::assertNothingSent();
    }

    /** Nobody is asked for a password only to be told that sending is off. */
    #[Test]
    public function the_reasons_come_before_the_password(): void
    {
        $id = $this->approvedFiling();
        $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$id.'/submit', freshPassword: false)
            ->assertUnprocessable()->assertJsonPath('problems.0', 'sending_is_off');
    }

    /** With nothing recorded about the authority, each thing that is missing is named. */
    #[Test]
    public function what_is_missing_is_named_one_by_one(): void
    {
        config(['premier.legal.external_submission' => true]);
        $id = $this->filledFiling();

        $missing = $this->callAs($this->owner, 'GET', self::FILINGS.'/'.$id.'/submission')->assertOk()->json('data.missing');
        self::assertSame(['no_endpoint', 'no_connector', 'not_approved', 'sending_not_approved'], array_column($missing, 'code'));
        $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$id.'/submit')->assertUnprocessable();
        Http::assertNothingSent();
    }

    /** Making a document, reviewing it and approving it hand nothing to anybody. */
    #[Test]
    public function a_finished_document_leaves_the_filing_where_it_was(): void
    {
        $id = $this->filledFiling();
        $this->made($id)->assertCreated();
        self::assertSame('draft', $this->statusOf($id));
        self::assertSame(ArtifactClass::DRAFT, $this->exportOf($this->lastDocumentOf($id))->artifact_class);

        $this->signedPeriod($this->owner, $this->company, 'month', '2026-11-30');
        foreach (['review', 'approval'] as $stage) {
            $this->asked($id, $stage)->assertCreated();
            $this->decided($id, $stage)->assertOk();
        }

        self::assertSame('approved', $this->statusOf($id));
        self::assertSame(0, LegalFilingSubmission::query()->withoutGlobalScopes()->count());
        self::assertSame(ArtifactClass::DRAFT, $this->exportOf($this->lastDocumentOf($id))->artifact_class);
    }

    /**
     * One class says that something was submitted or decided, and no export or command calls it. The page
     * asks whether there is anybody to ask, and the one job that reaches it can do nothing but ask.
     */
    #[Test]
    public function only_a_recorded_submission_can_say_submitted(): void
    {
        $says = [];
        $calls = [];

        /** @var iterable<\SplFileInfo> $files */
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $source = (string) file_get_contents($file->getPathname());
            $path = str_replace(app_path().'/', '', $file->getPathname());

            // A status of a filing written down, whether by its name or by the word itself.
            if (str_contains($source, 'LegalFiling') && preg_match("/'status'\s*=>[^\n]*(LegalFiling::(SUBMITTED|ACCEPTED|REJECTED)|'(submitted|accepted|rejected)')/", $source) === 1) {
                $says[] = $path;
            }

            if (preg_match('/(FilingSubmissions|SubmissionGate)\s+\$|(FilingSubmissions|SubmissionGate)::class/', $source) === 1) {
                $calls[] = $path;
            }
        }

        sort($says);
        sort($calls);
        self::assertSame(['Domain/Legal/Filings/FilingSubmissions.php'], $says);
        self::assertSame(['Domain/Legal/Filings/SubmissionGate.php', 'Http/Controllers/Api/V1/Legal/FilingSubmissionController.php', 'Http/Support/FilingPresenter.php', 'Jobs/AskAboutFiling.php'], $calls);

        foreach (['Http/Support/FilingPresenter.php' => 'whyNotAsked', 'Jobs/AskAboutFiling.php' => 'askInTurn'] as $path => $only) {
            preg_match_all('/\$(?:this->sending|gate)->(\w+)\(/', (string) file_get_contents(app_path($path)), $called);
            self::assertSame([$only], array_values(array_unique($called[1])), $path);
        }
    }

    // ── Written down by a person ──────────────────────────────────────────────────────

    #[Test]
    public function a_submission_somebody_made_is_written_down_with_its_reference_and_receipt(): void
    {
        $id = $this->filledFiling();
        $this->made($id)->assertCreated();
        $this->handedIn($id)->assertUnprocessable()->assertJsonPath('problems', ['not_approved']);

        $id = $this->approvedFilingOf($id);
        $this->handedIn($id, ['submitted_at' => '2026-12-11T08:00:00+03:00'])->assertUnprocessable()->assertJsonPath('problems', ['submitted_in_the_future']);
        $theirs = $this->paper($this->anEntityOwning($this->anotherCompany(), 'Somebody else'));
        $this->handedIn($id, ['receipt_document_id' => $theirs->id])->assertUnprocessable()->assertJsonPath('problems', ['unknown:document']);

        $seen = $this->handedIn($id)->assertCreated()->json('data');
        self::assertSame(['submitted', 'handed_in', '2026-12-10T05:30:00+00:00'], [$seen['status'], $seen['readiness']['state'], $seen['submissions'][0]['submitted_at']]);
        self::assertSame(['manual', 'FX-REF-77', null, null], array_map(static fn (string $key) => $seen['submissions'][0][$key], ['channel', 'reference', 'receipt', 'outcome']));

        // The receipt came later.
        $receipt = $this->paper($this->entity);
        $submission = $seen['submissions'][0]['id'];
        $this->callAs($this->owner, 'PUT', self::FILINGS.'/submissions/'.$submission.'/receipt', ['receipt_document_id' => $receipt->id])
            ->assertOk()->assertJsonPath('data.submissions.0.receipt.id', (int) $receipt->id);

        // Another paper does not take the place of the one on record.
        $this->callAs($this->owner, 'PUT', self::FILINGS.'/submissions/'.$submission.'/receipt', ['receipt_document_id' => $this->paper($this->entity)->id])
            ->assertUnprocessable()->assertJsonPath('problems', ['receipt_already_recorded']);

        $this->handedIn($id)->assertUnprocessable()->assertJsonPath('problems.0', 'already_filed');
    }

    /** Somebody's word is taken for it, and only where they say that it is their word and nothing else. */
    #[Test]
    public function without_a_number_and_without_a_receipt_somebody_says_that_they_have_neither(): void
    {
        $id = $this->approvedFiling();
        $bare = ['submission_reference' => ' '];
        $this->handedIn($id, $bare)->assertUnprocessable()->assertJsonPath('problems', ['nothing_to_show_for_it']);
        $this->handedIn($id, $bare + ['nothing_to_show' => false])->assertUnprocessable()->assertJsonPath('problems', ['nothing_to_show_for_it']);
        self::assertSame('approved', $this->statusOf($id), 'nothing was recorded');

        $seen = $this->handedIn($id, $bare + ['nothing_to_show' => true])->assertCreated()->json('data.submissions.0');
        self::assertSame([null, null, true], [$seen['reference'], $seen['receipt'], $seen['nothing_to_show']]);
        self::assertTrue(AuditLog::query()->where('action', FilingSubmissions::RECORDED)->sole()->changes['said_nothing_to_show'] ?? null);

        // What comes later stands beside what was said that day.
        $receipt = $this->paper($this->entity);
        $this->callAs($this->owner, 'PUT', self::FILINGS.'/submissions/'.$seen['id'].'/receipt', ['receipt_document_id' => $receipt->id])
            ->assertOk()->assertJsonPath('data.submissions.0.receipt.id', (int) $receipt->id)->assertJsonPath('data.submissions.0.nothing_to_show', true);
    }

    /** What stands in for the authority's number and its receipt is not kept where one of them is there. */
    #[Test]
    public function a_number_or_a_receipt_is_worth_more_than_saying_there_is_none(): void
    {
        $id = $this->approvedFiling();

        $seen = $this->handedIn($id, ['submission_reference' => null, 'receipt_document_id' => $this->paper($this->entity)->id, 'nothing_to_show' => true])
            ->assertCreated()->json('data.submissions.0');

        self::assertFalse($seen['nothing_to_show']);
    }

    /** Somebody who writes down only the day means the day where the business is. */
    #[Test]
    public function a_day_is_the_day_where_the_business_is(): void
    {
        $id = $this->approvedFiling();
        // Half past midnight in Kuwait, and still the day before in Greenwich.
        $this->travelTo(CarbonImmutable::parse('2026-12-20 00:30:00', 'Asia/Kuwait'));
        $this->handedIn($id, ['submitted_at' => '2026-12-21'])->assertUnprocessable()->assertJsonPath('problems', ['submitted_in_the_future']);

        $seen = $this->handedIn($id, ['submitted_at' => '2026-12-20'])->assertCreated()->json('data.submissions.0');
        self::assertSame('2026-12-19T21:00:00+00:00', $seen['submitted_at']);

        $say = fn (string $on): TestResponse => $this->callAs($this->owner, 'PUT', self::FILINGS.'/submissions/'.$seen['id'].'/outcome', [
            'outcome' => 'accepted', 'outcome_on' => $on, 'source' => 'manual_entry',
        ]);
        $say('2026-12-19')->assertUnprocessable()->assertJsonPath('problems', ['outcome_before_submission']);
        $say('2026-12-21')->assertUnprocessable()->assertJsonPath('problems', ['outcome_in_the_future']);
        $say('2026-12-20')->assertOk()->assertJsonPath('data.submissions.0.outcome_on', '2026-12-20');
    }

    /** What is kept here has to be what was handed in, or the record says something untrue. */
    #[Test]
    public function a_stored_file_that_changed_is_not_recorded_as_handed_in(): void
    {
        $id = $this->approvedFiling();
        $export = $this->exportOf($this->lastDocumentOf($id));
        Storage::disk((string) config('premier.exports.disk'))->put((string) $export->file_path, 'Something else');

        $this->handedIn($id)->assertUnprocessable()->assertJsonPath('problems', ['file_not_as_approved']);
        self::assertSame('approved', $this->statusOf($id));
    }

    /** The authority was given Monday's document, whatever the books have done by Wednesday. */
    #[Test]
    public function a_document_that_was_approved_can_be_recorded_after_the_books_moved(): void
    {
        $id = $this->approvedFiling();
        $document = $this->lastDocumentOf($id);
        $this->document($this->company, '2026-11-25', '200.000', '10.000');
        // Taken back to a draft, with another document made from what the books say now.
        $this->travel(1)->minutes();
        $this->made($id)->assertCreated()->assertJsonPath('data.status', 'draft');
        $newer = $this->lastDocumentOf($id);

        $this->handedIn($id, ['document_id' => $newer->id])->assertUnprocessable()->assertJsonPath('problems', ['not_approved']);
        $seen = $this->handedIn($id, ['document_id' => $document->id])->assertCreated()->json('data');

        self::assertSame((int) $document->id, $seen['submissions'][0]['document_id']);
        self::assertSame(['as_filed', '45.000'], [$seen['lines_are'], array_column($seen['lines'], null, 'key')['B1']['value']]);
    }

    /** Either on the authority's own paper, or as somebody was told, and marked as which. */
    #[Test]
    public function what_the_authority_decided_is_recorded_with_where_it_was_learned(): void
    {
        $id = $this->approvedFiling();
        $submission = (int) $this->handedIn($id)->assertCreated()->json('data.submissions.0.id');
        $say = fn (array $with): TestResponse => $this->callAs($this->owner, 'PUT', self::FILINGS.'/submissions/'.$submission.'/outcome', [
            'outcome' => 'accepted', 'outcome_on' => '2026-12-10', 'source' => 'authority_evidence', ...$with,
        ]);

        $say([])->assertUnprocessable()->assertJsonPath('problems', ['evidence_not_named']);
        $say(['outcome' => 'rejected', 'source' => 'manual_entry'])->assertUnprocessable()->assertJsonPath('problems', ['rejection_without_a_reason']);
        $say(['source' => 'manual_entry', 'outcome_on' => '2026-12-01'])->assertUnprocessable()->assertJsonPath('problems', ['outcome_before_submission']);
        self::assertSame('submitted', $this->statusOf($id));

        $paper = $this->paper($this->entity);
        $seen = $say(['document_id' => $paper->id])->assertOk()->json('data');
        self::assertSame(['accepted', 'authority_evidence', (int) $paper->id], [$seen['status'], $seen['submissions'][0]['outcome_source'], $seen['submissions'][0]['outcome_paper']['id']]);

        // Only now is the file an accepted submission, and its bytes are the ones that were approved.
        $document = $this->lastDocumentOf($id);
        self::assertSame(ArtifactClass::ACCEPTED_SUBMISSION, $this->exportOf($document)->artifact_class);
        self::assertSame($document->content_sha256, hash('sha256', $this->bytesOf($document)));
        $say(['source' => 'manual_entry'])->assertUnprocessable()->assertJsonPath('problems', ['outcome_already_recorded']);
    }

    #[Test]
    public function what_somebody_was_only_told_stays_marked_as_that(): void
    {
        $id = $this->approvedFiling();
        $submission = (int) $this->handedIn($id)->assertCreated()->json('data.submissions.0.id');
        $seen = $this->callAs($this->owner, 'PUT', self::FILINGS.'/submissions/'.$submission.'/outcome', [
            'outcome' => 'rejected', 'outcome_on' => '2026-12-10', 'source' => 'manual_entry', 'outcome_reason' => 'The tax number was not found.',
        ])->assertOk()->json('data');

        self::assertSame(['rejected', 'manual_entry', null, 'The tax number was not found.'], [
            $seen['status'], $seen['submissions'][0]['outcome_source'], $seen['submissions'][0]['outcome_paper'], $seen['submissions'][0]['outcome_reason'],
        ]);
        // A rejection does not make the file an accepted one.
        self::assertSame(ArtifactClass::DRAFT, $this->exportOf($this->lastDocumentOf($id))->artifact_class);
        self::assertTrue($seen['may']['amend']);
    }

    /** Approving a form here says that somebody read it, and not that the authority takes what is made on it. */
    #[Test]
    public function a_form_is_proven_only_by_what_its_authority_accepted(): void
    {
        $form = $this->adoptedForm();
        $said = fn (User $by): array => $this->callAs($by, 'GET', '/api/v1/legal/filing-forms/'.$form)->assertOk()->json('data');
        self::assertSame(['approved', null, []], [$said($this->owner)['status'], $said($this->owner)['proven_on'], $said($this->owner)['proven_by']]);

        $id = $this->approvedFiling($form);
        $this->handedIn($id)->assertCreated();
        self::assertNull($said($this->owner)['proven_on'], 'handed in is not accepted');

        $this->acceptedBy($id, 'authority_evidence');
        $proven = $said($this->owner);
        self::assertSame(['2026-12-10', [$id]], [$proven['proven_on'], array_column($proven['proven_by'], 'id')]);
        self::assertSame('2026-12-10', $this->callAs($this->owner, 'GET', '/api/v1/legal/filing-forms')->assertOk()->json('data.0.proven_on'));

        // The form is everybody's to read. Whose filing proved it is not.
        $stranger = $said($this->userWithEverything([(int) $this->anotherCompany()->id]));
        self::assertSame(['2026-12-10', []], [$stranger['proven_on'], $stranger['proven_by']]);
        self::assertStringNotContainsString($this->entity->name, (string) json_encode($stranger));
    }

    #[Test]
    public function an_acceptance_somebody_was_only_told_of_proves_no_form(): void
    {
        $form = $this->adoptedForm();
        $id = $this->approvedFiling($form);
        $this->handedIn($id)->assertCreated();
        $this->acceptedBy($id, 'manual_entry');

        self::assertSame('accepted', $this->statusOf($id));
        self::assertNull($this->callAs($this->owner, 'GET', '/api/v1/legal/filing-forms/'.$form)->assertOk()->json('data.proven_on'));
    }

    /** It takes both: a maintained validator that found the document valid, and the authority's word. */
    #[Test]
    public function a_taxonomy_is_proven_by_a_valid_document_that_was_accepted(): void
    {
        $this->app->instance(TaxonomyValidator::class, new class implements TaxonomyValidator
        {
            public function check(string $bytes, string $format, LegalTaxonomy $taxonomy): ?array
            {
                return ['validator' => 'Fixture validator', 'version' => '7.2', 'findings' => []];
            }
        });
        $form = $this->adoptedForm();
        $id = $this->filledFiling($form);
        $taxonomy = $this->adoptedTaxonomy();
        $this->made($id, 'xbrl', $taxonomy)->assertCreated();
        $this->approvedFilingOf($id);
        $said = fn (string $what): array => $this->callAs($this->owner, 'GET', '/api/v1/legal/'.$what)->assertOk()->json('data');
        self::assertNull($said('taxonomies/'.$taxonomy)['proven_on'], 'a validator alone does not prove it');

        $this->handedIn($id)->assertCreated();
        $this->acceptedBy($id, 'authority_evidence');

        self::assertSame(['2026-12-10', [$id]], [$said('taxonomies/'.$taxonomy)['proven_on'], array_column($said('taxonomies/'.$taxonomy)['proven_by'], 'id')]);
        // What the authority took was the file, and not the form.
        self::assertNull($said('filing-forms/'.$form)['proven_on']);
    }

    /** Not by a slip in the code, and not by an update typed into the database. */
    #[Test]
    public function no_file_is_called_an_accepted_submission_without_its_acceptance(): void
    {
        $id = $this->approvedFiling();
        $this->handedIn($id)->assertCreated();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('only once its acceptance is recorded');
        $this->exportOf($this->lastDocumentOf($id))->forceFill(['artifact_class' => ArtifactClass::ACCEPTED_SUBMISSION])->save();
    }

    // ── A connection ──────────────────────────────────────────────────────────────────

    #[Test]
    public function every_authority_is_listed_with_how_far_a_connection_has_come(): void
    {
        $url = '/api/v1/legal/filing-connections';
        $states = fn (): array => array_column($this->callAs($this->owner, 'GET', $url)->assertOk()->json('data'), 'state');
        self::assertSame([FilingConnectors::NO_VERIFIED_ENDPOINT], $states());

        foreach (['http://portal.example.invalid/file', 'https://127.0.0.1/file', 'https://localhost/file', 'https://10.0.0.8/file'] as $address) {
            $this->callAs($this->owner, 'POST', $url, ['authority_id' => $this->authority->id, 'connector' => 'standin', 'url' => $address, 'environment' => 'live'])
                ->assertUnprocessable()->assertJsonPath('problems', ['address_not_public']);
        }

        $this->recorded('https://portal.example.com/file')->assertCreated();
        $endpoint = LegalFilingEndpoint::query()->sole();
        // Recorded is not confirmed.
        self::assertSame([FilingConnectors::NO_VERIFIED_ENDPOINT], $states());

        $this->callAs($this->owner, 'POST', $url.'/'.$endpoint->id.'/permission')->assertUnprocessable()->assertJsonPath('problems', ['endpoint_not_verified']);
        $this->callAs($this->owner, 'POST', $url.'/'.$endpoint->id.'/verification', ['verified_from' => 'The authority\'s own developer page'])->assertOk();
        self::assertSame([FilingConnectors::HOST_NOT_APPROVED], $states());

        $this->callAs($this->owner, 'POST', $url.'/'.$endpoint->id.'/permission', freshPassword: false)->assertForbidden()->assertJsonPath('error', 'reauth_required');
        $this->callAs($this->owner, 'POST', $url.'/'.$endpoint->id.'/permission')->assertOk();
        self::assertSame([FilingConnectors::NO_CONNECTOR], $states());

        app(FilingConnectors::class)->register('standin', StandInConnector::class);
        self::assertSame([FilingConnectors::CONNECTED], $states());

        // Another address is another place, and what was confirmed about the old one says nothing of it.
        $this->recorded('https://other.example.com/file')->assertCreated();
        self::assertSame([FilingConnectors::NO_VERIFIED_ENDPOINT], $states());

        $curator = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS], [(int) $this->company->id]);
        $this->callAs($curator, 'POST', $url.'/'.$endpoint->id.'/permission')->assertForbidden();
        Http::assertNothingSent();
    }

    /** Whoever agreed to the sending has left the business before it goes out. */
    #[Test]
    public function a_return_does_not_go_out_on_the_word_of_somebody_who_was_shut_out_since(): void
    {
        $id = $this->approvedFiling();
        $this->connected();
        $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$id.'/external-approval')->assertCreated();
        $asked = $this->waitingOn(LegalFiling::class, $id);
        $this->decideWaiting(LegalFiling::class, $id)->assertOk();
        $agreed = User::query()->findOrFail($asked->refresh()->decided_by);
        self::assertFalse($agreed->is_owner);
        $agreed->forceFill(['is_active' => false])->save();
        $agreed->permissionOverrides()->detach();

        $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$id.'/submit')->assertUnprocessable()
            ->assertJsonPath('problems', ['sending_not_approved']);
        self::assertSame([], StandInConnector::$received);

        // It can be asked for again, and goes out on the word of somebody who may give it.
        $agreed->forceFill(['is_active' => true])->save();
        $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$id.'/external-approval')->assertCreated();
    }

    /** The whole way, with something in the authority's place that has no network. */
    #[Test]
    public function a_filing_goes_out_once_on_an_approval_of_its_own(): void
    {
        $id = $this->approvedFiling();
        $this->connected();
        $submit = fn (bool $fresh = true): TestResponse => $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$id.'/submit', freshPassword: $fresh);

        // Approving a filing is not approving that it is sent.
        $submit()->assertUnprocessable()->assertJsonPath('problems', ['sending_not_approved']);

        $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$id.'/external-approval')->assertCreated();
        $asked = Approval::query()->withoutGlobalScopes()->forOperation(ApprovalOperation::FILING_SUBMIT_EXTERNAL)->sole();
        self::assertSame('portal.example.com', $asked->recipient);
        $this->decideWaiting(LegalFiling::class, $id);

        $submit(false)->assertForbidden()->assertJsonPath('error', 'reauth_required');
        self::assertSame([], StandInConnector::$received);

        $seen = $submit()->assertCreated()->json('data');
        $document = $this->lastDocumentOf($id);
        self::assertCount(1, StandInConnector::$received);
        self::assertSame($this->bytesOf($document), StandInConnector::$received[0]->bytes);
        self::assertSame($document->content_sha256, StandInConnector::$received[0]->sha256);

        // It arrived. Whatever word their system uses for that, it has not been accepted.
        self::assertSame(['submitted', 'connector', 'STANDIN-1', null], [$seen['status'], $seen['submissions'][0]['channel'], $seen['submissions'][0]['reference'], $seen['submissions'][0]['outcome']]);

        // Pressed again, it does not go out again.
        $submit()->assertUnprocessable();
        self::assertCount(1, StandInConnector::$received);
        self::assertTrue($asked->refresh()->wasConsumed());

        $check = fn (): TestResponse => $this->callAs($this->owner, 'POST', self::FILINGS.'/submissions/'.$seen['submissions'][0]['id'].'/check');
        $check()->assertOk()->assertJsonPath('data.status', 'submitted');

        StandInConnector::$decision = ['outcome' => 'looks fine', 'on' => '2026-12-10', 'reason' => null, 'answer' => []];
        $check()->assertUnprocessable()->assertJsonPath('problems', ['answer_not_understood']);
        self::assertSame('submitted', $this->statusOf($id));

        StandInConnector::$decision = ['outcome' => 'accepted', 'on' => '2026-12-10', 'reason' => null, 'answer' => ['code' => 'A-1']];
        $check()->assertOk()->assertJsonPath('data.status', 'accepted')->assertJsonPath('data.submissions.0.outcome_source', 'authority_evidence');
        Http::assertNothingSent();
    }

    /** Sending it is answered for by somebody who did not prepare it, whoever asked. */
    #[Test]
    public function whoever_prepared_a_filing_does_not_let_it_be_sent(): void
    {
        $id = $this->approvedFiling();
        $this->connected();
        $this->callAs($this->signatory(), 'POST', self::FILINGS.'/'.$id.'/external-approval')->assertCreated();
        $asked = $this->waitingOn(LegalFiling::class, $id);

        $this->callAs($this->owner, 'POST', '/api/v1/legal/approvals/'.$asked->id.'/approval', ['seen_digest' => $asked->payload_digest, 'qualification' => 'Tax agent'])
            ->assertUnprocessable()->assertJsonPath('problems', ['you_prepared_it']);
        $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$id.'/submit')->assertUnprocessable()->assertJsonPath('problems', ['sending_not_approved']);
        self::assertSame([], StandInConnector::$received);
    }

    /** Permission to send Monday's document is not permission to send the one made on Tuesday. */
    #[Test]
    public function an_approval_of_sending_goes_with_the_document_it_was_given_for(): void
    {
        $id = $this->approvedFiling();
        $this->connected();
        $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$id.'/external-approval')->assertCreated();
        $this->decideWaiting(LegalFiling::class, $id);

        $this->travel(1)->minutes();
        $this->callAs($this->owner, 'PUT', self::FILINGS.'/'.$id.'/answers', ['answers' => ['C1' => 'Said another way']])->assertOk();
        $this->made($id)->assertCreated();

        foreach (['review', 'approval'] as $stage) {
            $this->asked($id, $stage)->assertCreated();
            $this->decided($id, $stage)->assertOk();
        }

        self::assertSame('approved', $this->statusOf($id));
        $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$id.'/submit')->assertUnprocessable()->assertJsonPath('problems', ['sending_not_approved']);
        self::assertSame([], StandInConnector::$received);
    }

    /** Nobody knows whether it arrived, so nobody says that it was submitted. */
    #[Test]
    public function no_answer_is_not_a_submission(): void
    {
        $id = $this->approvedFiling();
        $this->connected();
        $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$id.'/external-approval')->assertCreated();
        $this->decideWaiting(LegalFiling::class, $id);
        StandInConnector::$answers = false;

        $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$id.'/submit')->assertUnprocessable()->assertJsonPath('problems', ['no_answer']);
        self::assertSame('approved', $this->statusOf($id));
        self::assertSame(0, LegalFilingSubmission::query()->withoutGlobalScopes()->count());
        self::assertSame(1, AuditLog::query()->where('action', SubmissionGate::FAILED)->count());

        // And the approval was spent. Trying again is a new decision, taken by somebody who knows.
        StandInConnector::$answers = true;
        $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$id.'/submit')->assertUnprocessable()->assertJsonPath('problems', ['earlier_sending_unanswered', 'sending_not_approved']);
        $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$id.'/external-approval')->assertUnprocessable()->assertJsonPath('problems', ['earlier_sending_unanswered']);
        self::assertSame([], StandInConnector::$received);

        // Somebody found out and closed the task. Whoever decides now is told of the first sending.
        $task = Task::query()->withoutGlobalScopes()->where('kind', Task::OUTWARD_ANSWER)->sole();
        $task->forceFill(['state' => Task::DONE, 'completed_at' => now(), 'completed_by' => $this->owner->id])->save();
        $asked = $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$id.'/external-approval')->assertCreated();
        $waiting = $this->waitingOn(LegalFiling::class, $id);
        self::assertSame(now()->toDateString(), $waiting->payload['sent_without_an_answer_on'] ?? null);
        self::assertContains('Sent before, with no answer', data_get($this->callAs($this->signatory(), 'GET', '/api/v1/legal/approvals/'.$waiting->id)->assertOk()->json(), 'data.summary.*.label.en') ?? []);
        self::assertSame(201, $asked->status());
        $this->decideWaiting(LegalFiling::class, $id);
        $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$id.'/submit')->assertCreated();
        self::assertCount(1, StandInConnector::$received);
    }

    /** Both had the page open before either had written anything. */
    #[Test]
    public function two_people_who_record_the_same_hand_in_record_it_once(): void
    {
        $id = $this->approvedFiling();
        [$one, $other] = [LegalFiling::query()->withoutGlobalScopes()->findOrFail($id), LegalFiling::query()->withoutGlobalScopes()->findOrFail($id)];
        $record = fn (LegalFiling $filing, string $number): array => app(CompanyContext::class)->runOver([(int) $this->company->id], fn (): array => app(LegalEntityContext::class)->runOnly(
            (int) $this->entity->id,
            fn (): array => app(FilingSubmissions::class)->record($filing, ['submitted_at' => now()->toIso8601String(), 'submission_reference' => $number], $this->owner),
        ));

        self::assertSame([], $record($one, 'FX-1')[1]);
        self::assertSame([null, ['already_filed']], $record($other, 'FX-2'));
        self::assertSame('FX-1', LegalFilingSubmission::query()->withoutGlobalScopes()->where('legal_filing_id', $id)->sole()->submission_reference);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    /** From a document that was made to a final approval, for a filing that is already open. */
    private function approvedFilingOf(int $id): int
    {
        $this->signedPeriod($this->owner, $this->company, 'month', '2026-11-30');

        foreach (['review', 'approval'] as $stage) {
            $this->asked($id, $stage)->assertCreated();
            $this->decided($id, $stage)->assertOk();
        }

        return $id;
    }

    /** What the authority said of the one time it was handed in, and how that is known. */
    private function acceptedBy(int $filing, string $source): void
    {
        $submission = LegalFilingSubmission::query()->withoutGlobalScopes()->where('legal_filing_id', $filing)->sole();
        $this->callAs($this->owner, 'PUT', self::FILINGS.'/submissions/'.$submission->id.'/outcome', array_filter([
            'outcome' => 'accepted', 'outcome_on' => '2026-12-10', 'source' => $source,
            'document_id' => $source === 'authority_evidence' ? $this->paper($this->entity)->id : null,
        ]))->assertOk();
    }

    private function recorded(string $url): TestResponse
    {
        return $this->callAs($this->owner, 'POST', '/api/v1/legal/filing-connections', [
            'authority_id' => $this->authority->id, 'connector' => 'standin', 'url' => $url, 'environment' => 'live',
        ]);
    }

    private function paper(LegalEntity $entity): LegalDocument
    {
        return LegalDocument::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'classification' => 'government_correspondence',
            'title' => 'Receipt of the fixture authority', 'title_ar' => 'إيصال الجهة التجريبية',
        ]);
    }

    private function anotherCompany(): Company
    {
        return Company::query()->whereKeyNot($this->company->id)->firstOrFail();
    }
}
