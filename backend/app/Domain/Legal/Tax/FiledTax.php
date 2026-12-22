<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\Filings\FilingContents;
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
     * @return list<array{filing: LegalFiling, taxes: list<string>, due: Metric, submission: LegalFilingSubmission}>
     */
    public static function of(LegalEntity $entity, int $companyId, string $from, string $to): array
    {
        $filed = app(ReadableBooks::class)->opened([$companyId], static fn (): Collection => LegalFiling::query()
            ->with(['submissions.artifact.figures', 'obligation.determinedByVersion'])
            ->where('legal_entity_id', $entity->id)->where('company_id', $companyId)
            ->whereIn('status', [LegalFiling::SUBMITTED, LegalFiling::ACCEPTED])
            ->whereDate('period_from', '<=', $to)->whereDate('period_to', '>=', $from)
            // An amendment that was handed in stands in the place of what it amends.
            ->whereNotExists(static fn ($later) => $later
                ->from('legal_filings as later')
                ->whereColumn('later.legal_obligation_id', 'legal_filings.legal_obligation_id')
                ->whereColumn('later.company_id', 'legal_filings.company_id')
                ->whereColumn('later.period_from', 'legal_filings.period_from')
                ->whereColumn('later.period_to', 'legal_filings.period_to')
                ->whereColumn('later.version', '>', 'legal_filings.version')
                ->whereIn('later.status', [LegalFiling::SUBMITTED, LegalFiling::ACCEPTED]))
            ->orderBy('period_from')->orderBy('id')
            ->get());

        $found = [];

        foreach ($filed as $filing) {
            $submission = $filing->submissions->first();

            if ($submission instanceof LegalFilingSubmission) {
                [$taxes, $due] = self::read($submission);
                $found[] = ['filing' => $filing, 'taxes' => $taxes, 'due' => $due, 'submission' => $submission];
            }
        }

        return $found;
    }

    /**
     * The day a return for this period was first handed in and not turned down.
     *
     * An amendment says more, later. It does not make the first one late.
     */
    public static function firstHandedInOn(LegalFiling $filing): ?string
    {
        $first = app(ReadableBooks::class)->opened([(int) $filing->company_id], static fn (): ?LegalFilingSubmission => LegalFilingSubmission::query()
            ->whereHas('filing', static fn ($same) => $same
                ->where('legal_obligation_id', $filing->legal_obligation_id)
                ->where('company_id', $filing->company_id)
                ->whereDate('period_from', $filing->period_from->toDateString())
                ->whereDate('period_to', $filing->period_to->toDateString())
                ->whereIn('status', [LegalFiling::SUBMITTED, LegalFiling::ACCEPTED]))
            ->orderBy('submitted_at')
            ->first());

        return $first instanceof LegalFilingSubmission ? self::dayOf($first, $filing) : null;
    }

    /** The day it was handed in where it is owed: an evening in one country is the next day in another. */
    public static function dayOf(LegalFilingSubmission $submission, LegalFiling $filing): string
    {
        return $submission->submitted_at->setTimezone((string) ($filing->obligation?->due_timezone ?: BusinessTime::zone()))->toDateString();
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
