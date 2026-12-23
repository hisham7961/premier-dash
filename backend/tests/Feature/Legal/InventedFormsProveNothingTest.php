<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Capabilities\PlaceSupport;
use App\Domain\Legal\Capabilities\Prerequisite;
use App\Domain\Legal\Capabilities\TellsWhatIsThere;
use App\Domain\Legal\Filings\FilingChecks;
use App\Domain\Legal\Filings\FilingConnectors;
use App\Domain\Legal\Filings\PublishedLibrary;
use App\Domain\Legal\Filings\TaxonomyValidator;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\AuditLog;
use App\Models\LegalDocument;
use App\Models\LegalFiling;
use App\Models\LegalFilingEndpoint;
use App\Models\LegalFilingSubmission;
use App\Models\LegalFormDefinition;
use App\Models\LegalOfficerStep;
use App\Models\LegalTaxonomy;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PreparesFilings;
use Tests\Support\StandInConnector;
use Tests\TestCase;

/**
 * A form or a taxonomy that was made up to try the software with.
 *
 * It says so wherever it is named and for good, it stands beside the authority's own and is never
 * taken for it, and nothing made with it is called valid, is sent, proves anything or lifts the
 * word for a place. Everything in here is invented; only some of it says so, and that is the point.
 */
final class InventedFormsProveNothingTest extends TestCase
{
    use PreparesFilings;
    use RefreshDatabase;

    private const FORMS = '/api/v1/legal/filing-forms';

    private const TAXONOMIES = '/api/v1/legal/taxonomies';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAFilingDesk();
        StandInConnector::reset();
        // Any request to anywhere fails the test it happens in.
        Http::preventStrayRequests();
        Http::fake();
    }

    #[Test]
    public function an_invented_version_says_so_wherever_it_is_named(): void
    {
        $invented = $this->adoptedForm(with: ['test_only' => true]);
        // The authority's own of the same number stands beside it.
        $own = $this->adoptedForm();

        foreach ([true, false] as $mark) {
            $this->callAs($this->owner, 'POST', self::FORMS, [
                'authority_id' => $this->authority->id, 'code' => 'FX-1', 'version' => '2026.1', 'title' => 'Again', 'title_ar' => 'مرة أخرى',
                'published_at' => 'x', 'effective_from' => '2026-01-01', 'test_only' => $mark,
            ])->assertUnprocessable()->assertJsonPath('problems', ['version_exists']);
        }

        $listed = array_column($this->callAs($this->owner, 'GET', self::FORMS)->assertOk()->json('data'), 'test_only', 'id');
        self::assertTrue($listed[$invented]);
        self::assertFalse($listed[$own]);
        $offered = $this->callAs($this->owner, 'GET', '/api/v1/legal/entities/'.$this->entity->id.'/filing-options')->assertOk()->json('data.obligations.0.authorities.0.forms');
        self::assertSame([$invented => true, $own => false], collect($offered)->sortBy('id')->pluck('test_only', 'id')->all());

        // On the filing, in both languages, and in the file that leaves here.
        $id = $this->filledFiling($invented);
        $seen = $this->filingSeenBy($this->owner, $id);
        self::assertSame(['Fixture return, version 2026.1, invented for trying the software', 'إقرار تجريبي، الإصدار 2026.1، مخترع لتجربة البرنامج'], [$seen['form'], $seen['form_ar']]);
        self::assertTrue($this->made($id, 'json')->assertCreated()->json('data.documents.0.validation.invented'));
        self::assertStringContainsString('invented for trying the software', $this->bytesOf($this->lastDocumentOf($id)));

        $theirs = $this->filingSeenBy($this->owner, (int) $this->opening(['legal_obligation_id' => $this->dutyIn($this->jurisdiction, from: '2026-10-01', to: '2026-10-31')->id, 'form_definition_id' => $own])->assertCreated()->json('data.id'));
        self::assertSame('Fixture return, version 2026.1', $theirs['form']);
    }

    /** It is part of what a version is, like its number. Whoever approves it reads it, and nobody changes it. */
    #[Test]
    public function what_was_invented_does_not_become_the_authoritys_own(): void
    {
        $id = $this->describedForm(with: ['test_only' => true]);
        $this->callAs($this->owner, 'PATCH', self::FORMS.'/'.$id, ['title' => 'Fixture return, read again', 'test_only' => false])
            ->assertOk()->assertJsonPath('data.test_only', true);

        $this->callAs($this->owner, 'POST', self::FORMS.'/'.$id.'/approval')->assertCreated();
        $asked = $this->waitingOn(LegalFormDefinition::class, $id);
        self::assertTrue($asked->payload['test_only']);
        $words = (string) json_encode($this->callAs($this->colleague(), 'GET', '/api/v1/legal/approvals/'.$asked->id)->assertOk()->json('data'), JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString('It is invented, for trying the software.', $words);
        self::assertStringContainsString('مخترع لتجربة البرنامج', $words);
        // And where it was published is a place, and not a day.
        self::assertStringContainsString('Page 3 of the fixture gazette', $words);

        $described = AuditLog::query()->where('subject_type', LegalFormDefinition::class)->where('subject_id', $id)->where('action', PublishedLibrary::DESCRIBED)->sole();
        self::assertTrue($described->changes['test_only']);

        // Not by an update typed into the database either.
        $this->decideWaiting(LegalFormDefinition::class, $id);
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('an_invented_one_proves_nothing');
        LegalFormDefinition::query()->findOrFail($id)->forceFill(['proven_on' => '2026-12-10'])->save();
    }

    /** Somebody looked at the document. They held it against something nobody published. */
    #[Test]
    public function no_validator_makes_a_document_in_an_invented_taxonomy_valid(): void
    {
        $this->maintainedValidator();
        $id = $this->filledFiling();
        $document = $this->made($id, 'xbrl', $this->adoptedTaxonomy(['test_only' => true]))->assertCreated()->json('data.documents.0');

        self::assertSame([FilingChecks::NOT_VALIDATED, true, 'Fixture taxonomy, version 2026, invented for trying the software'], [
            $document['validation']['outcome'], $document['validation']['invented'], $document['taxonomy'],
        ]);
        $this->asked($id, 'review')->assertUnprocessable()->assertJsonPath('problems', ['held_by_validation']);

        // The same bytes in the authority's own are.
        $this->travel(1)->minutes();
        $document = $this->made($id, 'xbrl', $this->adoptedTaxonomy())->assertCreated()->json('data.documents.0');
        self::assertSame([FilingChecks::VALID, false], [$document['validation']['outcome'], $document['validation']['invented']]);
    }

    /** With sending turned on, an address confirmed, a connection made and the filing approved. */
    #[Test]
    public function nothing_made_on_an_invented_form_is_sent(): void
    {
        $id = $this->approvedFiling($this->adoptedForm(with: ['test_only' => true]));
        $this->connected();
        $missing = $this->callAs($this->owner, 'GET', self::FILINGS.'/'.$id.'/submission')->assertOk()->json('data.missing');
        self::assertSame(['invented_is_not_sent', 'sending_not_approved'], array_column($missing, 'code'));
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $missing[0]['message_ar']);

        foreach (['external-approval', 'submit'] as $act) {
            self::assertContains('invented_is_not_sent', $this->callAs($this->owner, 'POST', self::FILINGS.'/'.$id.'/'.$act)->assertUnprocessable()->json('problems'), $act);
        }

        self::assertSame([], StandInConnector::$received);
        self::assertSame('approved', $this->statusOf($id));
        Http::assertNothingSent();
    }

    /**
     * A person may write down that it was handed in and accepted, which is their own statement. It
     * proves no form and counts for no place.
     */
    #[Test]
    public function an_acceptance_of_something_invented_proves_nothing(): void
    {
        self::assertSame(['forms' => ['none', false], 'taxonomies' => ['none', false]], $this->standing());

        $form = $this->adoptedForm(with: ['test_only' => true]);
        $id = $this->approvedFiling($form);
        $this->acceptedOnPaper($id);

        self::assertSame('accepted', $this->statusOf($id));
        self::assertNull($this->callAs($this->owner, 'GET', self::FORMS.'/'.$form)->assertOk()->json('data.proven_on'));
        self::assertSame(['invented', false], $this->standing()['forms']);
        self::assertSame(0, $this->acceptedHere());
        self::assertFalse($this->isThere());

        // The same on the authority's own form is what it takes.
        $own = $this->adoptedForm();
        self::assertSame(['described', false], $this->standing()['forms']);
        self::assertTrue($this->isThere());
        $this->travel(1)->minutes();
        $this->duty = $this->dutyIn($this->jurisdiction, from: '2026-11-01', to: '2026-11-30');
        $second = $this->filledFiling($own);
        $this->made($second)->assertCreated();
        foreach (['review', 'approval'] as $stage) {
            $this->asked($second, $stage)->assertCreated();
            $this->decided($second, $stage)->assertOk();
        }
        $this->acceptedOnPaper($second);

        self::assertSame(['proven', true], $this->standing()['forms']);
        self::assertSame(1, $this->acceptedHere());
    }

    /** What a place is said to support in a taxonomy rests on the authority's own, and on nothing said of its forms. */
    #[Test]
    public function a_place_backed_only_by_an_invented_taxonomy_is_not_verified(): void
    {
        $this->adoptedTaxonomy(['test_only' => true]);
        $url = '/api/v1/legal/jurisdictions/'.$this->jurisdiction->id.'/coverage';
        $said = $this->callAs($this->owner, 'GET', $url)->assertOk()->json('data.published.taxonomies');

        self::assertSame(['invented', false], [$said['code'], $said['verified']]);
        self::assertStringStartsWith('Not verified.', $said['en']);
        self::assertStringStartsWith('غير متحقَّق منها.', $said['ar']);
        self::assertFalse($this->isThere());

        // Described from the authority's own and approved by somebody here is still not verified.
        $this->adoptedTaxonomy();
        self::assertSame(['forms' => ['none', false], 'taxonomies' => ['described', false]], $this->standing());

        // Whoever may read about the law here reads this. What a business files on is nothing for an adviser from outside.
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]);
        self::assertSame('described', $this->callAs($reader, 'GET', $url)->assertOk()->json('data.published.taxonomies.code'));
    }

    /** The form a rule names is the authority's own. One that was made up under its name is not it. */
    #[Test]
    public function the_officer_opens_no_filing_on_an_invented_form(): void
    {
        $rule = $this->approvedRule($this->jurisdiction, RuleOutcome::FILING_REQUIREMENT, ['form' => 'FX-1', 'frequency' => 'month'], key: 'fixture.filing', packCode: 'FIX.filings', topic: 'governance_and_filings');
        $this->duty->forceFill([
            'determined_rule_version_id' => $rule->id, 'due_rule_version_id' => $rule->id, 'due_on' => '2026-12-28', 'due_timezone' => 'Asia/Kuwait',
        ])->save();
        $this->adoptedForm(with: ['test_only' => true]);
        $officer = '/api/v1/legal/entities/'.$this->entity->id.'/officer';
        $this->callAs($this->owner, 'PUT', $officer.'/leave', ['operations' => [AutonomyCatalogue::PREPARE_FILINGS], 'cadence' => 'daily', 'hour' => 6])->assertOk();

        $this->callAs($this->owner, 'POST', $officer.'/runs')->assertAccepted();
        self::assertSame(0, LegalFiling::query()->withoutGlobalScopes()->count());
        self::assertSame([['code' => 'the_form_is_not_approved_here', 'count' => 1]], $this->lastStep()->left_undone);

        // Once the authority's own is here it opens a draft on that one, though the other has the same number.
        $own = $this->adoptedForm();
        $this->travel(2)->minutes();
        $this->callAs($this->owner, 'POST', $officer.'/runs')->assertAccepted();
        self::assertSame([$own], LegalFiling::query()->withoutGlobalScopes()->pluck('form_definition_id')->map(intval(...))->all());
        self::assertSame([], $this->lastStep()->left_undone);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    /** Somebody else's program that finds nothing wrong with anything. */
    private function maintainedValidator(): void
    {
        $this->app->instance(TaxonomyValidator::class, new class implements TaxonomyValidator
        {
            public function check(string $bytes, string $format, LegalTaxonomy $taxonomy): ?array
            {
                return ['validator' => 'Fixture validator', 'version' => '7.2', 'findings' => []];
            }
        });
    }

    /** @return array{forms: array{0: string, 1: bool}, taxonomies: array{0: string, 1: bool}} */
    private function standing(): array
    {
        return array_map(static fn (array $said): array => [$said['code'], $said['verified']], PlaceSupport::published((int) $this->jurisdiction->id));
    }

    /** How many filings an authority there took, as this reader is told of it. */
    private function acceptedHere(): int
    {
        $this->reading();

        return app(PlaceSupport::class)->ofAll()[(int) $this->jurisdiction->id]['accepted_filings'];
    }

    /** Whether this installation says it holds an official form at all. */
    private function isThere(): bool
    {
        // What it found is kept for the request it was asked in.
        $this->app->forgetScopedInstances();
        $this->reading();

        return app(TellsWhatIsThere::class)->has(Prerequisite::OFFICIAL_FORMS);
    }

    /** As the owner, with everything they hold in view. */
    private function reading(): void
    {
        $this->actingAs($this->owner);
        app(CompanyContext::class)->resolve($this->owner, null);
        app(LegalEntityContext::class)->resolve($this->owner, null);
    }

    private function acceptedOnPaper(int $filing): void
    {
        $this->handedIn($filing)->assertCreated();
        $answer = LegalDocument::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'classification' => 'government_correspondence',
            'title' => 'Answer of the fixture authority', 'title_ar' => 'رد الجهة التجريبية',
        ]);
        $submission = LegalFilingSubmission::query()->withoutGlobalScopes()->where('legal_filing_id', $filing)->sole();
        $this->callAs($this->owner, 'PUT', self::FILINGS.'/submissions/'.$submission->id.'/outcome', [
            'outcome' => 'accepted', 'outcome_on' => '2026-12-10', 'source' => 'authority_evidence', 'document_id' => $answer->id,
        ])->assertOk();
    }

    /** Everything a sending needs but the filing: turned on, an address that was confirmed, and a stand-in for a connection. */
    private function connected(): TestResponse
    {
        config(['premier.legal.external_submission' => true]);
        app(FilingConnectors::class)->register('standin', StandInConnector::class);
        $url = '/api/v1/legal/filing-connections';
        $this->callAs($this->owner, 'POST', $url, ['authority_id' => $this->authority->id, 'connector' => 'standin', 'url' => 'https://portal.example.com/file', 'environment' => 'live'])->assertCreated();
        $endpoint = LegalFilingEndpoint::query()->sole();
        $this->callAs($this->owner, 'POST', $url.'/'.$endpoint->id.'/verification', ['verified_from' => 'The authority\'s own developer page'])->assertOk();

        return $this->callAs($this->owner, 'POST', $url.'/'.$endpoint->id.'/permission')->assertOk();
    }

    /** What the officer's last turn says of its step over filings. */
    private function lastStep(): LegalOfficerStep
    {
        return LegalOfficerStep::query()->withoutGlobalScopes()->where('step', 'filings')->latest('id')->firstOrFail();
    }
}
