<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentExpiry;
use App\Models\LegalDocument;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsLegalDocuments;
use Tests\TestCase;

/**
 * Finding a document, and what finding one may not give away.
 */
final class DocumentSearchTest extends TestCase
{
    use KeepsLegalDocuments;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keepLegalDocuments();
    }

    #[Test]
    public function a_word_inside_a_document_finds_it_and_the_answer_does_not_repeat_the_words(): void
    {
        $contract = $this->file($this->contractPaper(), 'a.pdf', ['classification' => DocumentCategory::CONTRACT, 'title' => 'Northern route']);
        $this->file($this->licencePaper(), 'b.pdf', ['classification' => DocumentCategory::COMMERCIAL_LICENCE, 'title' => 'Trade licence']);

        $answer = $this->search(['q' => 'liquidated damages']);
        self::assertSame([$contract['id']], array_column($answer['data'], 'id'));
        self::assertSame(['text'], $answer['data'][0]['matched_in']);
        self::assertStringNotContainsStringIgnoringCase('liquidated damages', (string) json_encode($answer));

        self::assertSame(['title'], $this->search(['q' => 'northern'])['data'][0]['matched_in']);
        self::assertSame([], $this->search(['q' => 'nothing of the kind'])['data']);
    }

    #[Test]
    public function a_name_is_found_however_its_letters_and_digits_were_written(): void
    {
        $filed = $this->actingAs($this->clerk())->postJson($this->documentsUrl(), [
            'classification' => DocumentCategory::COMMERCIAL_LICENCE,
            'title' => 'Licence 2027',
            'title_ar' => 'رخصة إدارة الأغذية رقم ٢٠٢٧/٥٥',
            'reference' => 'KW.55/2027',
        ])->assertCreated()->json('data');

        foreach (['رخصه اداره الاغذيه', 'رقم 2027/55', 'kw.55/2027', 'kw.٥٥/٢٠٢٧', 'LICENCE  2027', 'LICENCE ۲۰۲۷'] as $typed) {
            self::assertSame([$filed['id']], array_column($this->search(['q' => $typed])['data'], 'id'), $typed);
        }

        // A full stop in a reference is a full stop.
        self::assertSame([], $this->search(['q' => 'kwx55'])['data']);
        self::assertSame([], $this->search(['q' => 'k..55'])['data']);
    }

    #[Test]
    public function what_a_person_wrote_in_place_of_a_misread_number_is_found_too(): void
    {
        $filed = $this->file($this->licencePaper(), 'licence.pdf', ['classification' => DocumentCategory::COMMERCIAL_LICENCE, 'reference' => 'kept as it is']);
        $number = collect($filed['values'])->firstWhere('kind', 'licence');
        $this->actingAs($this->clerk())->postJson($this->documentsUrl().'/'.$filed['id'].'/values/'.$number['id'].'/confirmation', [
            'value_sha256' => $number['value_sha256'], 'corrected' => ['number' => 'CN-7654321'],
        ])->assertOk();

        self::assertSame(['value'], $this->search(['q' => 'CN-7654321'])['data'][0]['matched_in']);
    }

    #[Test]
    public function a_reader_who_may_not_see_the_words_is_told_the_search_skipped_them(): void
    {
        $this->file($this->contractPaper(), 'a.pdf', ['classification' => DocumentCategory::CONTRACT, 'title' => 'Northern route']);
        $this->file($this->licencePaper(), 'b.pdf', ['classification' => DocumentCategory::COMMERCIAL_LICENCE, 'title' => 'Trade licence']);

        // Asked for by a word of its title and by a word of its text: neither says it is there.
        foreach (['northern', 'distributor'] as $word) {
            $answer = $this->search(['q' => $word], $this->onlooker());
            self::assertSame([], $answer['data'], $word);
            self::assertSame(1, $answer['meta']['not_searched_count']);
            self::assertFalse($answer['meta']['parties_visible']);
        }

        self::assertCount(1, $this->search(['q' => 'licence'], $this->onlooker())['data'], 'and the ones that name nobody are searched');
    }

    /** "Nothing found" over papers nobody could read is not "it is in none of them". */
    #[Test]
    public function a_search_says_how_many_papers_have_no_words_to_look_through(): void
    {
        $this->file($this->licencePaper(), 'a.pdf', ['title' => 'Trade licence']);
        $this->file($this->scannedPdf(), 'b.pdf', ['title' => 'Stamped page']);

        $answer = $this->search(['q' => 'guarantee']);
        self::assertSame([[], 1], [$answer['data'], $answer['meta']['without_words_count']]);

        // Its title is still looked at, and a list nobody searched has nothing to admit.
        self::assertSame(['title'], $this->search(['q' => 'stamped'])['data'][0]['matched_in']);
        self::assertSame(0, $this->search([])['meta']['without_words_count']);
        self::assertSame(0, $this->search(['q' => 'guarantee'], $this->onlooker())['meta']['without_words_count'],
            'one the reader was already told was not searched is not counted twice');
    }

    #[Test]
    public function a_document_of_a_company_since_lost_is_counted_and_never_matched(): void
    {
        $lost = $this->file($this->contractPaper(), 'a.pdf', ['classification' => DocumentCategory::CONTRACT, 'title' => 'Northern route']);
        $this->file($this->licencePaper(), 'b.pdf', ['classification' => DocumentCategory::COMMERCIAL_LICENCE, 'title' => 'Trade licence']);
        DB::table('ai_attachments')->where('id', DB::table('legal_documents')->where('id', $lost['id'])->value('ai_attachment_id'))
            ->update(['company_ids' => json_encode([(int) $this->cedarBooks->id, (int) $this->harbourBooks->id])]);

        // In the plain list it stands withheld in its place.
        $list = $this->search([]);
        self::assertSame(1, $list['meta']['withheld_count']);
        self::assertSame([true], array_column(array_filter($list['data'], static fn (array $row): bool => $row['id'] === $lost['id']), 'withheld'));

        // Asked for by its title, by its words, or by what kind of paper it is, it does not come back:
        // its coming back would be the answer.
        foreach ([['q' => 'northern'], ['q' => 'liquidated'], ['classification' => 'contract'], ['state' => 'active', 'classification' => 'contract']] as $filters) {
            $answer = $this->search($filters);
            self::assertSame([], $answer['data'], (string) json_encode($filters));
            self::assertSame(0, $answer['meta']['total']);
            self::assertSame(1, $answer['meta']['withheld_count'], 'and the count does not move with the filter');
        }
    }

    #[Test]
    public function another_legal_persons_documents_are_not_there_at_all(): void
    {
        $theirs = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_DOCUMENTS], $this->harbour, $this->harbourBooks);
        $filed = $this->actingAs($theirs)->postJson($this->documentsUrl($this->harbour), [
            'file' => $this->paper($this->contractPaper(), 'x.pdf'), 'classification' => 'contract', 'title' => 'Harbour side agreement',
        ])->assertCreated()->json('data');

        foreach ([[], ['q' => 'harbour'], ['classification' => 'contract']] as $filters) {
            $answer = $this->search($filters);
            self::assertSame([], $answer['data']);
            self::assertSame(0, $answer['meta']['total']);
            self::assertSame(0, $answer['meta']['withheld_count']);
            self::assertSame(0, $answer['meta']['summary']['total']);
        }

        foreach (['', '/download'] as $tail) {
            $this->actingAs($this->clerk())->getJson($this->documentsUrl($this->harbour).'/'.$filed['id'].$tail)->assertNotFound();
            // Under an entity the reader does hold, the number is still nobody's.
            $this->actingAs($this->clerk())->getJson($this->documentsUrl().'/'.$filed['id'].$tail)->assertNotFound();
        }
    }

    #[Test]
    public function somebody_with_two_entities_searches_both_and_is_told_which_is_which(): void
    {
        $both = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::REPORTS_VIEW_COMBINED], [(int) $this->cedarBooks->id, (int) $this->harbourBooks->id]);
        foreach ([$this->cedar, $this->harbour] as $entity) {
            UserLegalEntityAccess::query()->create(['user_id' => $both->id, 'legal_entity_id' => $entity->id]);
        }
        foreach ([$this->cedar, $this->harbour] as $entity) {
            $this->actingAs($both)->postJson($this->documentsUrl($entity).'?entities=all', ['classification' => 'commercial_licence', 'title' => 'Licence of '.$entity->name])->assertCreated();
        }

        self::assertEqualsCanonicalizing([(int) $this->cedar->id, (int) $this->harbour->id], array_column($this->search(['q' => 'licence of', 'entities' => 'all'], $both)['data'], 'legal_entity_id'));

        $one = $this->actingAs($both)->getJson($this->documentsUrl($this->harbour).'?q=licence&entities=all')->json();
        self::assertSame([(int) $this->harbour->id], array_column($one['data'], 'legal_entity_id'));
        self::assertSame(1, $one['meta']['total']);
    }

    #[Test]
    public function every_position_the_filter_offers_is_the_one_the_row_shows(): void
    {
        $this->travelTo('2026-12-20T09:00:00Z');

        foreach ([['2026-12-19', 'asserted'], ['2026-12-20', 'asserted'], ['2027-02-03', 'asserted'], ['2028-01-01', 'asserted'], ['2026-12-25', 'ai_proposed'], [null, null]] as [$ends, $by]) {
            $this->actingAs($this->clerk())->postJson($this->documentsUrl(), array_filter([
                'classification' => 'commercial_licence', 'title' => 'Ends '.($ends ?? 'never said'), 'expires_on' => $ends, 'expiry_provenance' => $by,
                'expiry_citation' => $by === 'ai_proposed' ? 'line 4' : null, 'expiry_confidence' => $by === 'ai_proposed' ? 0.8 : null,
            ]))->assertCreated();
        }

        $seen = 0;

        foreach (DocumentExpiry::POSITIONS as $position) {
            foreach ($this->search(['expiry' => $position])['data'] as $row) {
                self::assertSame($position, $row['expiry']['position'], $row['title']);
                $seen++;
            }
        }

        self::assertSame(count($this->search([])['data']), $seen, 'every document is in exactly one position');
    }

    #[Test]
    public function the_list_is_paged_and_its_summary_is_about_all_of_it(): void
    {
        foreach (range(1, 7) as $n) {
            $this->actingAs($this->clerk())->postJson($this->documentsUrl(), ['classification' => 'tax_certificate', 'title' => 'Certificate '.$n])->assertCreated();
        }
        $this->file($this->licencePaper(), 'licence.pdf');

        $second = $this->search(['per_page' => 3, 'page' => 2]);
        self::assertCount(3, $second['data']);
        self::assertSame([8, 3, 2], [$second['meta']['total'], $second['meta']['last_page'], $second['meta']['current_page']]);
        self::assertSame(['total' => 8, 'current' => 8, 'awaiting_review' => 1, 'on_hold' => 0], array_intersect_key($second['meta']['summary'], array_flip(['total', 'current', 'awaiting_review', 'on_hold'])));

        $first = array_column($this->search(['per_page' => 3])['data'], 'id');
        self::assertSame([], array_intersect($first, array_column($second['data'], 'id')));
    }

    #[Test]
    public function each_figure_above_the_list_opens_exactly_the_papers_it_counted(): void
    {
        $licence = ['classification' => DocumentCategory::COMMERCIAL_LICENCE];
        $dated = fn (string $ends): int => $this->actingAs($this->clerk())
            ->postJson($this->documentsUrl(), $licence + ['title' => 'Ends '.$ends, 'expires_on' => $ends, 'expiry_provenance' => 'asserted'])
            ->assertCreated()->json('data.id');

        $dated(now()->subDays(3)->toDateString());
        $dated(now()->addDays(20)->toDateString());
        $held = $dated(now()->addYears(2)->toDateString());
        $this->actingAs($this->clerk())->postJson($this->documentsUrl().'/'.$held.'/hold', ['legal_hold' => true, 'reason' => 'A synthetic question'])->assertOk();
        // Read off the paper and confirmed by nobody: in the queue, and in no count of days.
        $this->file($this->pdf(["TRADE LICENCE\nExpiry Date: 31/01/2027"]), 'licence.pdf', $licence);

        $summary = $this->search([])['meta']['summary'];
        $opens = [
            'total' => [],
            'current' => ['state' => 'active'],
            'lapsed' => ['state' => 'active', 'expiry' => 'lapsed', 'authoritative_expiry' => 1],
            'lapsing' => ['state' => 'active', 'expiry' => 'lapsing', 'authoritative_expiry' => 1],
            'awaiting_review' => ['state' => 'active', 'awaiting_review' => 1],
            'on_hold' => ['held' => 1],
        ];

        self::assertSame(array_keys($opens), array_keys($summary), 'a new figure needs the rows it opens');

        foreach ($opens as $figure => $filter) {
            self::assertSame($summary[$figure], $this->search($filter)['meta']['total'], $figure);
            self::assertGreaterThan(0, $summary[$figure], $figure.' has to count something here');
        }
    }

    #[Test]
    public function what_nobody_has_looked_at_can_be_asked_for_and_leaves_the_queue_when_somebody_has(): void
    {
        $filed = $this->file($this->pdf(["TRADE LICENCE\nExpiry Date: 31/01/2027"]), 'licence.pdf', ['classification' => DocumentCategory::COMMERCIAL_LICENCE]);
        self::assertSame([$filed['id']], array_column($this->search(['awaiting_review' => 1])['data'], 'id'));

        foreach ($filed['values'] as $value) {
            $this->actingAs($this->clerk())->postJson($this->documentsUrl().'/'.$filed['id'].'/values/'.$value['id'].'/confirmation', ['value_sha256' => $value['value_sha256']])->assertOk();
        }

        self::assertSame([], $this->search(['awaiting_review' => 1])['data']);
        self::assertSame(0, $this->search([])['meta']['summary']['awaiting_review']);
    }

    #[Test]
    public function each_row_says_how_much_of_the_paper_waits_for_somebody(): void
    {
        $contract = $this->file($this->contractPaper(), 'agreement.pdf', ['classification' => DocumentCategory::CONTRACT]);
        $found = array_values(array_filter($contract['clauses'], static fn (array $clause): bool => $clause['found']));
        self::assertGreaterThan(0, count($contract['clauses']) - count($found), 'the paper has to lack a clause that was looked for');

        $waiting = fn (): int => $this->search([])['data'][0]['to_check'];
        // A clause that is not in the paper asks nothing of anybody.
        self::assertSame(count($contract['values']) + count($found), $waiting());

        $this->actingAs($this->clerk())
            ->postJson($this->documentsUrl().'/'.$contract['id'].'/clauses/'.$found[0]['id'].'/review', ['confirmed' => false])
            ->assertOk();
        self::assertSame(count($contract['values']) + count($found) - 1, $waiting());

        // A kind that was only suggested is one more thing to settle.
        $guessed = $this->file($this->pdf(["TRADE LICENCE\nLicence No: EX-9"]), 'guessed.pdf');
        self::assertTrue($guessed['classification_is_suggested']);
        self::assertSame(count($guessed['values']) + 1, $waiting());
    }

    #[Test]
    public function a_reader_without_the_legal_centre_is_refused(): void
    {
        $this->file($this->licencePaper(), 'licence.pdf');
        $outsider = $this->userWith([], [(int) $this->cedarBooks->id]);

        $this->actingAs($outsider)->getJson('/api/v1/legal/documents?q=licence')->assertForbidden();
        $this->actingAs($outsider)->getJson($this->documentsUrl())->assertForbidden();
        self::assertSame(1, LegalDocument::query()->withoutLegalEntityScope()->count());
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function search(array $filters, ?User $by = null): array
    {
        return $this->actingAs($by ?? $this->clerk())
            ->getJson('/api/v1/legal/documents?'.http_build_query($filters))
            ->assertOk()
            ->json();
    }
}
