<?php

declare(strict_types=1);

namespace Tests\Feature\Legal\Modules;

use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\Sanctions\SanctionsVocabulary;
use App\Models\AuditLog;
use App\Models\SanctionsListEntry;
use App\Models\SanctionsPotentialMatch;
use App\Models\SanctionsScreeningRun;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorksWithComplianceModules;
use Tests\TestCase;

/** Names on the entity's file, compared with lists a person uploads. Never "clear". */
final class SanctionsListsTest extends TestCase
{
    use RefreshDatabase;
    use WorksWithComplianceModules;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 09:00:00');
    }

    #[Test]
    public function with_no_list_nothing_is_compared_and_nobody_is_cleared(): void
    {
        $run = $this->compare('Fixture Holdings Limited')->assertCreated()->json('data.0');

        self::assertSame('blocked', $run['outcome']);
        self::assertNull($run['potential_matches'], 'a comparison that did not happen found a number of things');
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $run['because_ar']);

        $page = $this->actingAs($this->manager())->getJson($this->url('sanctions-runs'))->assertOk();
        self::assertSame('unavailable', $page->json('meta.position.state'));
        self::assertNull($page->json('meta.position.value'));
        self::assertStringNotContainsStringIgnoringCase('clear', (string) json_encode($page->json('data')));
    }

    #[Test]
    public function a_likeness_is_shown_to_a_person_who_decides_and_says_why(): void
    {
        $this->upload([['L-1', 'Example Trading House', 'Trading Example Co;بيت التجارة', 'organisation'], ['L-2', 'Somebody Unrelated', '', 'person']])->assertCreated();

        $run = $this->compare('Exemple Trading House')->json('data.0');
        self::assertSame(['completed', 1], [$run['outcome'], $run['potential_matches']]);
        $match = $run['matches'][0];
        self::assertSame(['L-1', 'pending'], [$match['reference'], $match['adjudication']]);
        self::assertGreaterThan(0.45, (float) $match['likeness']);
        self::assertLessThan(1.0, (float) $match['likeness']);

        self::assertSame(1, $this->waitingIn('sanctions_screening')['waiting']['names']);
        $other = $this->entityIn($this->country(), 'Second Fixture LLC');
        $this->grant($this->manager(), $other);
        self::assertSame(0, $this->waitingIn('sanctions_screening', $other)['waiting']['names'], 'a neighbour was told of a name that is not theirs');

        $url = $this->url('sanctions-matches/'.$match['id']);
        $decision = ['adjudication' => 'dismissed', 'reason' => 'Another company with another registration number.'];

        // Whoever ran it holds no authority to decide, and a decision needs a password said again.
        $this->actingAs($this->manager())->patchJson($url, $decision)->assertForbidden();
        $this->decide($url, $decision, confirmed: false)->assertForbidden()->assertJsonPath('error', 'reauth_required');
        $this->decide($url, ['adjudication' => 'dismissed'])->assertUnprocessable();
        $this->decide($url, $decision)->assertOk()->assertJsonPath('data.decided_by', $this->signer()->name);
        self::assertSame(0, $this->waitingIn('sanctions_screening')['waiting']['names']);
        $this->decide($url, [...$decision, 'adjudication' => 'confirmed'])->assertUnprocessable()->assertJsonPath('problems.0', 'already_decided');
    }

    #[Test]
    public function somebody_not_on_the_list_is_nothing_alike_and_not_cleared(): void
    {
        $this->upload([['L-1', 'Example Trading House', '', 'organisation']]);
        $run = $this->compare('Quartz Bakery')->json('data.0');

        self::assertSame(['completed', 0, []], [$run['outcome'], $run['potential_matches'], $run['matches']]);
        self::assertNotNull($run['list']['published_on'], 'the date of the list is part of the answer');
    }

    #[Test]
    public function an_arabic_name_is_not_compared_with_a_list_that_has_none(): void
    {
        $this->upload([['L-1', 'Example Trading House', '', 'organisation']]);
        $run = $this->compare('بيت التجارة المثال')->json('data.0');

        self::assertNotSame('completed', $run['outcome'], 'nothing could be compared and it said it had been');
        self::assertNull($run['potential_matches']);

        $this->upload([['L-1', 'Example Trading House', 'بيت التجاره المثال', 'organisation']], ['published_on' => '2026-06-14']);
        self::assertSame('L-1', $this->compare('بيت التجارة المثال')->json('data.0.matches.0.reference'), 'two spellings of one letter hid a name');
    }

    #[Test]
    public function an_old_or_undated_list_is_not_a_comparison(): void
    {
        $this->upload([['L-1', 'Example Trading House', '', 'organisation']], ['published_on' => '2026-05-15'])
            ->assertCreated()->assertJsonPath('data.usable', false);
        self::assertSame('stale', $this->compare('Example Trading House')->json('data.0.outcome'));

        $this->upload([['L-2', 'Example Trading House', '', 'organisation']], ['list_key' => 'undated', 'published_on' => null])
            ->assertCreated()->assertJsonPath('data.usable', false);
        self::assertSame(['stale'], array_values(array_unique(array_column($this->compare('Example Trading House')->json('data'), 'outcome'))));
    }

    #[Test]
    public function everybody_the_file_names_is_compared_with_every_list(): void
    {
        $this->upload([['L-1', 'Example Trading House', '', 'organisation']]);
        $this->upload([['M-1', 'Ada Example', '', 'person']], ['list_key' => 'other.list']);
        $this->fact(LegalFactKey::SHAREHOLDER, ['name' => 'Ada Example', 'percentage' => '60']);
        $this->fact(LegalFactKey::DIRECTOR, ['name' => 'Grace Example']);

        $made = $this->actingAs($this->manager())->postJson($this->url('sanctions-runs'), ['everybody_on_file' => true])->assertCreated();
        self::assertSame(2, $made->json('meta.names'));
        self::assertCount(4, $made->json('data'), 'two people and two lists are four comparisons');

        // The log says how many and never whom.
        $log = AuditLog::query()->where('action', 'legal.sanctions.compared')->sole();
        self::assertStringNotContainsString('Example', $log->toJson());
        self::assertSame(2, $log->context['names'] ?? null);
    }

    #[Test]
    public function names_are_for_those_who_may_read_them(): void
    {
        $this->actingAs($this->reader())->getJson($this->url('sanctions-runs'))->assertForbidden();
        $this->postJson($this->url('sanctions-runs'), ['subject_kind' => 'bank', 'subject_label' => 'A Bank'])->assertForbidden();
        $this->postJson('/api/v1/legal/sanctions-lists', [])->assertForbidden();
        $this->getJson('/api/v1/legal/sanctions-lists')->assertOk()->assertJsonCount(0, 'data');
    }

    #[Test]
    public function only_references_and_names_are_taken_from_a_file_and_never_what_somebody_is(): void
    {
        $file = $this->csv([['reference', 'name', 'type', 'nationality', 'religion'], ['L-1', 'Example Person', 'person', 'Atlantis', 'None of our business']]);
        $taken = $this->uploadFile($file)->assertCreated();

        self::assertEqualsCanonicalizing(['nationality', 'religion'], $taken->json('meta.ignored_columns'));
        self::assertStringNotContainsString('Atlantis', SanctionsListEntry::query()->get()->toJson());

        $this->compare('Example Person');
        $criteria = array_keys((array) SanctionsScreeningRun::query()->withoutLegalEntityScope()->sole()->criteria);
        self::assertSame([], array_intersect($criteria, SanctionsVocabulary::PROTECTED_CHARACTERISTICS));
    }

    #[Test]
    public function a_file_with_a_hole_in_it_is_not_taken_in_short(): void
    {
        $this->uploadFile($this->csv([['reference', 'name'], ['L-1', 'Example Person'], ['L-2', '']]))->assertUnprocessable()->assertJsonPath('problems.0', 'unreadable_line:3');
        $this->uploadFile($this->csv([['id', 'title'], ['L-1', 'Example Person']]))->assertUnprocessable()->assertJsonPath('problems.0', 'missing_column:reference');
        // A workbook, and one that only calls itself a CSV file. Real files, because a made-up one is
        // taken for whatever its name says.
        $workbook = (string) tempnam(sys_get_temp_dir(), 'list');
        file_put_contents($workbook, "PK\x03\x04".str_repeat("\0", 60));

        foreach (['list.xlsx', 'list.csv'] as $name) {
            $this->uploadFile(new UploadedFile($workbook, $name, null, null, true))
                ->assertUnprocessable()->assertJsonPath('problems.0', 'holds_no_rows:file');
        }

        unlink($workbook);
        self::assertSame(0, SanctionsListEntry::query()->count());

        $this->upload([['L-1', 'Example Person', '', 'person']])->assertCreated();
        $this->upload([['L-1', 'Example Person', '', 'person']])->assertUnprocessable()->assertJsonPath('problems.0', 'already_uploaded:file');
    }

    #[Test]
    public function a_likeness_of_one_entity_is_not_decided_from_another(): void
    {
        $this->upload([['L-1', 'Example Trading House', '', 'organisation']]);
        $id = $this->compare('Example Trading House')->json('data.0.matches.0.id');
        $other = $this->entityIn($this->country(), 'Second Fixture LLC');
        $this->grant($this->signer(), $other);

        $this->decide($this->url('sanctions-matches/'.$id, $other), ['adjudication' => 'dismissed', 'reason' => 'x'])->assertNotFound();
        self::assertSame('pending', SanctionsPotentialMatch::query()->withoutLegalEntityScope()->findOrFail($id)->adjudication);
    }

    // ── Helpers ─────────────────────────────────────────────────────────────────────────────

    /** @param  array<string, mixed>  $decision */
    private function decide(string $url, array $decision, bool $confirmed = true): TestResponse
    {
        return $this->signedInAs($this->signer(), 'PATCH', $url, $decision, $confirmed);
    }

    private function compare(string $name): TestResponse
    {
        return $this->actingAs($this->manager())->postJson($this->url('sanctions-runs'), ['subject_kind' => 'counterparty', 'subject_label' => $name]);
    }

    /**
     * @param  list<array{0: string, 1: string, 2: string, 3: string}>  $rows
     * @param  array<string, mixed>  $about
     */
    private function upload(array $rows, array $about = []): TestResponse
    {
        return $this->uploadFile($this->csv([['reference', 'name', 'aliases', 'type'], ...$rows]), $about);
    }

    /** @param  array<string, mixed>  $about */
    private function uploadFile(UploadedFile $file, array $about = []): TestResponse
    {
        return $this->actingAs($this->manager())->post('/api/v1/legal/sanctions-lists', array_filter([
            'file' => $file, 'list_key' => 'fixture.list', 'publisher' => 'Fixture Council', 'publisher_ar' => 'مجلس تجريبي', 'published_on' => '2026-06-10', ...$about,
        ], static fn (mixed $value): bool => $value !== null), ['Accept' => 'application/json']);
    }

    /** @param  list<list<string>>  $rows */
    private function csv(array $rows): UploadedFile
    {
        $lines = array_map(static fn (array $row): string => implode(',', array_map(static fn (string $cell): string => '"'.str_replace('"', '""', $cell).'"', $row)), $rows);

        return UploadedFile::fake()->createWithContent('list.csv', implode("\n", $lines)."\n");
    }
}
