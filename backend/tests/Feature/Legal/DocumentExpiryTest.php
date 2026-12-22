<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentExpiry;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * An expiry date is a fact about paper, and these cases are what stops it becoming an obligation.
 *
 * The boundary cases are here because an off-by-one on the last day of a licence is the difference
 * between "renew today" and "you have been trading unlicensed since yesterday".
 */
final class DocumentExpiryTest extends TestCase
{
    use RefreshDatabase;

    private ?LegalEntity $entityRow = null;

    #[Test]
    public function the_last_day_of_a_licence_is_still_a_day_it_is_valid(): void
    {
        // The boundary. A licence stating 2027-03-01 is valid *on* the first; it has not lapsed
        // until the second. A `<=` here instead of a `<` would report an entity as unlicensed on
        // the last day it was licensed, which is the worst day to be wrong about.
        $document = $this->licence('2027-03-01');

        $onTheDay = (new DocumentExpiry)->of($document, CarbonImmutable::parse('2027-03-01 09:00:00'));

        self::assertSame(DocumentExpiry::LAPSING, $onTheDay['position']);
        self::assertSame(0, $onTheDay['days_remaining']->value);

        $theNextDay = (new DocumentExpiry)->of($document, CarbonImmutable::parse('2027-03-02 09:00:00'));

        self::assertSame(DocumentExpiry::LAPSED, $theNextDay['position']);
        self::assertSame(-1, $theNextDay['days_remaining']->value);
    }

    #[Test]
    public function the_edge_of_the_window_is_inside_it_and_one_day_past_is_not(): void
    {
        $document = $this->licence('2027-03-01');

        // 2027 is not a leap year, so 2027-01-30 is exactly 30 days before 2027-03-01 and
        // 2027-01-29 is 31. Counted rather than assumed: the first draft of this case assumed
        // January-to-March was 31 days and asserted the opposite of what the engine does.
        $atTheEdge = (new DocumentExpiry)->of($document, CarbonImmutable::parse('2027-01-30'), 30);
        self::assertSame(30, $atTheEdge['days_remaining']->value);
        self::assertSame(DocumentExpiry::LAPSING, $atTheEdge['position'], '30 days out is inside a 30-day window');

        $justOutside = (new DocumentExpiry)->of($document, CarbonImmutable::parse('2027-01-29'), 30);
        self::assertSame(31, $justOutside['days_remaining']->value);
        self::assertSame(DocumentExpiry::CURRENT, $justOutside['position'], '31 days out is not');
    }

    #[Test]
    public function no_answer_anywhere_tells_the_owner_to_renew_anything(): void
    {
        /*
         * The requirement this file exists for. §35 forbids inventing an obligation or a deadline,
         * and the place that would actually reach the owner is the sentence on the screen. So every
         * position's sentence is read, in both languages, and the word is looked for.
         *
         * `renewal_obligation` is asserted present-and-null rather than absent: a key that is not
         * there reads as an oversight and invites the next engineer to add it.
         */
        $cases = [
            $this->licence('2027-03-01'),
            $this->licence('2026-01-01'),
            $this->licence(null),
            $this->document(DocumentCategory::AUDIT_REPORT, null),
        ];

        foreach ($cases as $document) {
            $answer = (new DocumentExpiry)->of($document, CarbonImmutable::parse('2027-01-01'));

            self::assertArrayHasKey('renewal_obligation', $answer);
            self::assertNull($answer['renewal_obligation']);

            foreach (['note', 'note_ar'] as $field) {
                self::assertStringNotContainsStringIgnoringCase('renew', (string) $answer[$field]);
                self::assertStringNotContainsString('جدّد', (string) $answer[$field]);
                self::assertStringNotContainsString('تجديد', (string) $answer[$field]);
            }

            self::assertStringNotContainsStringIgnoringCase('must', (string) $answer['note']);
        }
    }

    #[Test]
    public function a_document_with_no_expiry_date_is_unknown_and_never_expired(): void
    {
        // §35: missing is not zero. A licence with no recorded end date must not read as lapsed,
        // which is what a null-is-the-epoch comparison would produce.
        $answer = (new DocumentExpiry)->of($this->licence(null), CarbonImmutable::parse('2027-01-01'));

        self::assertSame(DocumentExpiry::UNKNOWN, $answer['position']);
        self::assertFalse($answer['days_remaining']->isAvailable());
        // The books have nothing to do with it: a reader told the figure is missing from their Odoo
        // database goes looking for it there.
        self::assertSame(Unavailable::NO_ACTIVITY, $answer['days_remaining']->reason);
        self::assertNotSame('', trim((string) $answer['note_ar']));
    }

    #[Test]
    public function a_kind_that_does_not_expire_says_so_rather_than_counting_to_nothing(): void
    {
        $answer = (new DocumentExpiry)->of(
            $this->document(DocumentCategory::AUDIT_REPORT, null),
            CarbonImmutable::parse('2027-01-01'),
        );

        self::assertSame(DocumentExpiry::UNKNOWN, $answer['position']);
        self::assertSame(
            DocumentCategory::AUDIT_REPORT,
            $answer['days_remaining']->meta['classification'] ?? null,
        );
    }

    #[Test]
    public function an_extracted_date_nobody_verified_is_shown_but_never_counted(): void
    {
        /*
         * R22.8, at the point where it would actually fail: the position is still reported, so a
         * review queue can show "this scan appears to expire next week", but the countdown a red
         * banner is drawn from is withheld. A platform that counted from an unverified extraction
         * would be telling an owner a date a model read off a blurred photograph.
         */
        $document = $this->licence('2027-03-01', LegalDocument::AI_PROPOSED, '0.7200');

        $answer = (new DocumentExpiry)->of($document, CarbonImmutable::parse('2027-02-25'));

        self::assertSame(DocumentExpiry::LAPSING, $answer['position']);
        self::assertTrue($answer['proposed']);
        self::assertFalse($answer['days_remaining']->isAvailable());
        self::assertSame(Unavailable::NOT_YET_MEASURED, $answer['days_remaining']->reason);
        self::assertSame('2027-03-01', $answer['days_remaining']->meta['extracted_date'] ?? null);
        self::assertFalse($document->expiryIsAuthoritative());
        // Nor in words: a count in the sentence is the same count.
        self::assertDoesNotMatchRegularExpression('/\d/', $answer['note'].$answer['note_ar']);
    }

    #[Test]
    public function the_sentence_counts_days_as_each_language_counts_them(): void
    {
        $document = $this->licence('2027-03-01');

        foreach ([
            '2027-02-28' => ['This document expires in 1 day.', 'بقي على انتهاء هذا المستند يوم واحد.'],
            '2027-02-27' => ['This document expires in 2 days.', 'بقي على انتهاء هذا المستند يومان.'],
            '2027-02-24' => ['This document expires in 5 days.', 'بقي على انتهاء هذا المستند 5 أيام.'],
            '2027-03-01' => ['This document expires today.', 'ينتهي هذا المستند اليوم.'],
            '2027-03-15' => ['This document expired 14 days ago.', 'مضى على انتهاء هذا المستند 14 يوماً.'],
        ] as $on => $said) {
            $answer = (new DocumentExpiry)->of($document, CarbonImmutable::parse($on));
            self::assertSame($said, [$answer['note'], $answer['note_ar']]);
        }
    }

    #[Test]
    public function the_authoritative_scope_excludes_proposals_by_default(): void
    {
        // The asymmetry `LegalEntityFact` establishes: the default is safe, and a caller that wants
        // the queue asks for it by name. A default that included proposals would put a model's
        // reading into every deadline computed downstream.
        $this->licence('2027-03-01', LegalDocument::OBSERVED);
        $this->licence('2027-04-01', LegalDocument::AI_PROPOSED, '0.5000');

        self::assertSame(2, LegalDocument::query()->withoutLegalEntityScope()->count());
        self::assertSame(
            1,
            LegalDocument::query()->withoutLegalEntityScope()->withAuthoritativeExpiry()->count(),
        );
    }

    private function licence(?string $expiresOn, string $provenance = LegalDocument::OBSERVED, ?string $confidence = null): LegalDocument
    {
        return $this->document(DocumentCategory::COMMERCIAL_LICENCE, $expiresOn, $provenance, $confidence);
    }

    private function document(
        string $classification,
        ?string $expiresOn,
        string $provenance = LegalDocument::OBSERVED,
        ?string $confidence = null,
    ): LegalDocument {
        /** @var LegalDocument $document */
        $document = LegalDocument::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity()->id,
            'classification' => $classification,
            'title' => 'Trade licence',
            'title_ar' => 'الرخصة التجارية',
            'expires_on' => $expiresOn,
            'expiry_provenance' => $expiresOn === null ? null : $provenance,
            'expiry_confidence' => $confidence,
        ]);

        return $document;
    }

    private function entity(): LegalEntity
    {
        if ($this->entityRow !== null) {
            return $this->entityRow;
        }

        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Cedarline Trading FZ-LLC',
            'name_ar' => 'سيدارلاين للتجارة',
            'country_code' => 'KW',
            'status' => 'active',
            'functional_currency' => 'KWD',
        ]);

        return $this->entityRow = $entity;
    }
}
