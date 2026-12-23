<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Access\Book;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\Filings\FilingContents;
use App\Domain\Legal\Filings\FilingSubmissions;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalFilingSubmission;
use Illuminate\Database\Eloquent\Collection;

/**
 * What the returns an entity handed in say is due, read from the document that was handed in.
 *
 * Not worked out again. A return that was handed in and not turned down says what it says, whatever
 * the books and the rules have become since.
 */
final class FiledTax
{
    /**
     * The line that states what is due, by tax. A statement of what the books recorded has one of its
     * own, and it is read as what it is: the net that was handed in.
     *
     * @var array<string, list<string>>
     */
    public const DUE = [
        TaxType::VAT => [VatReturn::KIND.'.'.VatReturn::NET, FilingContents::POSITION.'net_tax_recorded'],
        TaxType::GST => [VatReturn::KIND.'.'.VatReturn::NET, FilingContents::POSITION.'net_tax_recorded'],
        TaxType::SALES => [SalesTaxByPlace::KIND.'.'.SalesTaxByPlace::TOTAL],
        TaxType::CORPORATE_INCOME => [CorporateTaxComputation::KIND.'.'.CorporateTaxComputation::DUE],
        TaxType::WITHHOLDING => [WithholdingReturn::KIND.'.'.WithholdingReturn::TOTAL],
    ];

    /**
     * The last version of each return that was handed in and not turned down.
     *
     * @param  ?string  $asOf  as things stood on this day: what was handed in later is not there yet, and what was turned down later still stands
     * @return list<array{filing: LegalFiling, taxes: list<string>, due: Metric, submission: LegalFilingSubmission}>
     */
    public static function of(LegalEntity $entity, Book|int $book, string $from, string $to, ?string $asOf = null): array
    {
        $found = [];

        foreach (self::declared($entity, $book, $from, $to, $asOf) as $one) {
            if ($one['stands']) {
                $found[] = ['filing' => $one['filing'], 'taxes' => $one['taxes'], 'due' => $one['due'], 'submission' => $one['submission']];
            }
        }

        return $found;
    }

    /**
     * The same, with every return that was turned down and has nothing in its place yet.
     *
     * Refusing a return ends what it states. It does not end the tax, which the entity said it owes.
     *
     * @return list<array{filing: LegalFiling, taxes: list<string>, due: Metric, submission: LegalFilingSubmission, stands: bool}>
     */
    public static function declared(LegalEntity $entity, Book|int $book, string $from, string $to, ?string $asOf = null): array
    {
        $book = Book::of($book);
        $filed = app(ReadableBooks::class)->opened($book->companyIds(), static fn (): Collection => $book->narrow(LegalFiling::query())
            ->with(['submissions.artifact.figures', 'obligation.determinedByVersion'])
            ->where('legal_entity_id', $entity->id)
            ->whereIn('status', LegalFiling::FILED)
            ->whereDate('period_from', '<=', $to)->whereDate('period_to', '>=', $from)
            ->orderBy('period_from')->orderBy('id')
            ->get());

        /** @var array<string, array{filing: LegalFiling, submission: LegalFilingSubmission, stands: bool}> $last */
        $last = [];

        foreach ($filed as $filing) {
            $submission = $filing->submissions->first();

            if (! $submission instanceof LegalFilingSubmission || ($asOf !== null && self::dayOf($submission, $filing) > $asOf)) {
                continue;
            }

            $stands = $filing->status !== LegalFiling::REJECTED || ($asOf !== null && self::answeredOn($submission) > $asOf);
            $period = implode('|', [$filing->legal_obligation_id, $filing->period_from->toDateString(), $filing->period_to->toDateString()]);
            $held = $last[$period] ?? null;

            // An amendment that was handed in stands in the place of what it amends, and one that was turned down does not.
            if ($held === null || [$stands, (int) $filing->version] > [$held['stands'], (int) $held['filing']->version]) {
                $last[$period] = ['filing' => $filing, 'submission' => $submission, 'stands' => $stands];
            }
        }

        return array_values(array_map(static function (array $one): array {
            [$taxes, $due] = self::read($one['submission']);

            return ['filing' => $one['filing'], 'taxes' => $taxes, 'due' => $due, 'submission' => $one['submission'], 'stands' => $one['stands']];
        }, $last));
    }

    /** The day the authority answered, or the day somebody wrote its answer down. */
    private static function answeredOn(LegalFilingSubmission $submission): string
    {
        return ($submission->outcome_on ?? $submission->outcome_recorded_at)?->toDateString() ?? '';
    }

    /**
     * The day a return for this period was first handed in and not turned down.
     *
     * An amendment says more, later. It does not make the first one late.
     */
    public static function firstHandedInOn(LegalFiling $filing): ?string
    {
        $book = $filing->book();
        $first = app(ReadableBooks::class)->opened($book->companyIds(), static fn (): ?LegalFilingSubmission => LegalFilingSubmission::query()
            ->whereHas('filing', static fn ($same) => $book->narrow($same)
                ->where('legal_obligation_id', $filing->legal_obligation_id)
                ->whereDate('period_from', $filing->period_from->toDateString())
                ->whereDate('period_to', $filing->period_to->toDateString())
                ->whereIn('status', [LegalFiling::SUBMITTED, LegalFiling::ACCEPTED]))
            ->orderBy('submitted_at')
            ->first());

        return $first instanceof LegalFilingSubmission ? self::dayOf($first, $filing) : null;
    }

    public static function dayOf(LegalFilingSubmission $submission, LegalFiling $filing): string
    {
        return FilingSubmissions::handedInOn($submission, $filing);
    }

    /** @return array{0: list<string>, 1: Metric} */
    private static function read(LegalFilingSubmission $submission): array
    {
        $lines = $submission->artifact?->figures?->answer()['lines'] ?? [];

        foreach (self::DUE as $names) {
            foreach ($names as $name) {
                $stated = array_values(array_filter($lines, static fn (array $line): bool => ($line['from'] ?? null) === $name));

                if ($stated === []) {
                    continue;
                }

                $taxes = array_keys(array_filter(self::DUE, static fn (array $known): bool => in_array($name, $known, true)));
                $value = $stated[0]['value'] ?? null;
                $currency = $stated[0]['currency'] ?? null;

                return [$taxes, $value === null || $currency === null ? self::notStated() : Metric::ok(Money::of((string) $value, (string) $currency))];
            }
        }

        return [[], self::notStated()];
    }

    private static function notStated(): Metric
    {
        return Metric::unavailable(
            Unavailable::DATA_NOT_AVAILABLE,
            'The return that was handed in states no figure for the tax due.',
            [],
            'لا يذكر الإقرار المقدَّم رقماً للضريبة المستحقة.',
        );
    }
}
