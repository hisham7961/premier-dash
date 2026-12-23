<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Access\Book;
use App\Domain\Legal\LegalFactKey;
use App\Models\Company;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityFact;
use Carbon\CarbonImmutable;

/**
 * Where a company's fiscal year opens, and the refusal when nobody has said — V4 §12 R12.2.
 *
 * R12.2 asks for bounds "resolved from the company's fiscal-year anchor". There is no such column
 * on `companies`, and this class deliberately does not add one. The anchor already exists in this
 * codebase: it is the legal entity's dated `fiscal_period` fact, with `start_month` and
 * `start_day`, which `ObligationPeriod::financialYearOf()` (in `Domain\Legal\Obligations`) reads to
 * place a fiscal-year filing window. A second anchor on the company would be a second answer to one
 * question, and the first time the two disagreed the close and the filing deadline would be for
 * different years.
 *
 * So a company's anchor is *its verified legal entity's* anchor. A company with no verified link to
 * a legal entity has no anchor, and neither does an entity that has recorded no `fiscal_period`
 * fact.
 *
 * ## Verified, not proposed
 *
 * Only a `verified` link counts, for the reason `EntityBooks` (in `Domain\Legal`) already gives
 * about tax figures: a proposed link is somebody or something saying a company probably belongs to
 * this entity, and resolving a closing period from a probably means closing the wrong three months.
 *
 * ## The refusal is the feature
 *
 * `for()` answers null rather than January. §1 forbids inventing the date an obligation starts;
 * assuming a calendar fiscal year is exactly that invention, and it is the kind that looks right
 * for the eleven companies out of twelve whose year does open in January. The caller turns the null
 * into a named reason — {@see ClosingWorkspace} refuses to open a quarter or a year and says which
 * fact is missing — so the owner is told what to record rather than given a span nobody chose.
 *
 * ## Two companies of one entity share an anchor, and that is not consolidation
 *
 * Reading the anchor from the entity means two companies linked to one legal person resolve the
 * same bounds. No figure crosses between them: each close is its own company-scoped record over its
 * own books, and nothing here sums anything. What is shared is the *calendar*, which is a property
 * of the legal person that files, not of the ledger.
 */
final readonly class FiscalAnchor
{
    private function __construct(
        public int $month,
        public int $day,
        /** The legal entity whose fact supplied it, so a payload can say where the span came from. */
        public int $legalEntityId,
    ) {}

    /**
     * Rebuild an anchor already pinned on a stored closing period.
     *
     * The stored month and day are what resolved that period's bounds. Reading them back rather
     * than re-deriving from the entity is the whole point of pinning them: a fiscal fact
     * superseded after a close would otherwise silently re-span it.
     */
    public static function pinned(int $month, int $day, int $legalEntityId): self
    {
        return new self($month, $day, $legalEntityId);
    }

    /**
     * The anchor in force for this company on this day, or null if nobody has recorded one.
     *
     * `$asOf` dates the lookup because the fact is dated: §8 keeps legal-effective time apart from
     * the system clock, and a fiscal year changed in 2027 did not change what 2026 was closed
     * against.
     */
    public static function for(Company $company, CarbonImmutable $asOf): ?self
    {
        $link = LegalEntityCompany::query()
            ->verified()
            ->where('company_id', '=', $company->id)
            // Ordered so that two verified links — which the schema permits and §5 calls a
            // correction in progress — resolve to one answer rather than to whichever row
            // Postgres returned first.
            ->orderBy('legal_entity_id')
            ->first();

        if (! $link instanceof LegalEntityCompany) {
            return null;
        }

        return self::ofEntity((int) $link->legal_entity_id, $asOf);
    }

    /** The year of these books: of the entity itself where they are its own, else of the company's. */
    public static function of(Book $book, CarbonImmutable $asOf): ?self
    {
        if ($book->isOwn()) {
            return self::ofEntity((int) $book->entityId, $asOf);
        }

        $company = Company::query()->find($book->companyId);

        return $company instanceof Company ? self::for($company, $asOf) : null;
    }

    /** The year this legal entity reports by on that day, or null where nobody recorded one. */
    public static function ofEntity(int $entityId, CarbonImmutable $asOf): ?self
    {
        $fact = LegalEntityFact::query()
            ->where('legal_entity_id', '=', $entityId)
            ->ofKind(LegalFactKey::FISCAL_PERIOD)
            ->authoritative()
            ->effectiveOn($asOf)
            ->orderByDesc('effective_from')
            ->orderByDesc('id')
            ->first();

        if (! $fact instanceof LegalEntityFact) {
            return null;
        }

        /** @var array<string, mixed> $value */
        $value = is_array($fact->value) ? $fact->value : [];

        $month = self::wholeNumber($value['start_month'] ?? null);
        $day = self::wholeNumber($value['start_day'] ?? null);

        if ($month === null || $day === null) {
            return null;
        }

        if ($month < 1 || $month > 12 || $day < 1 || $day > 31) {
            return null;
        }

        return new self($month, $day, $entityId);
    }

    /**
     * The legal entity a company belongs to, verified, or null.
     *
     * Published separately because a filing names the legal entity and a close names the company,
     * and the two surfaces need the same answer to "whose books are these". Returning the id rather
     * than the model keeps this from being a second directory.
     */
    public static function legalEntityIdFor(Company $company): ?int
    {
        $link = LegalEntityCompany::query()
            ->verified()
            ->where('company_id', '=', $company->id)
            ->orderBy('legal_entity_id')
            ->first();

        return $link instanceof LegalEntityCompany ? (int) $link->legal_entity_id : null;
    }

    private static function wholeNumber(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^\d{1,2}$/', trim($value)) === 1) {
            return (int) trim($value);
        }

        return null;
    }
}
