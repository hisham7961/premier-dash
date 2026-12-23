<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Book;
use App\Domain\Legal\EntityBooks;
use App\Domain\Money\CurrencyPrecision;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalTaxPlaceFigure;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What somebody recorded about one place for a period: the profit earned there, or how much of the
 * sales, the wages, the property or the people was there.
 *
 * One answer stands at a time for each of them. A correction is a new row that says why, and the
 * earlier one stays with it.
 */
final readonly class PlaceFigures
{
    /** A number of people can be an average over the period, to this many places. */
    private const PLACES_OF_A_NUMBER = 2;

    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  Book|int  $book  whose books: a company's by its number, or an entity's own
     * @return Collection<int, LegalTaxPlaceFigure>
     */
    public static function standing(LegalEntity $entity, Book|int $book, string $from, string $to): Collection
    {
        return Book::of($book)->narrow(LegalTaxPlaceFigure::query())
            ->with(['recorder', 'jurisdiction'])
            ->where('legal_entity_id', $entity->id)
            ->whereDate('period_from', $from)
            ->whereDate('period_to', $to)
            ->standing()
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array{company_id?: ?int, period_from: string, period_to: string, jurisdiction_id: int, measure: string, here: string, everywhere?: ?string, basis: string, instead_of?: ?int, reason?: ?string}  $input
     * @return array{0: ?LegalTaxPlaceFigure, 1: list<string>}
     */
    public function record(LegalEntity $entity, array $input, User $by): array
    {
        $whose = EntityBooks::named($entity, $input['company_id'] ?? null);

        if ($whose === null) {
            return [null, ['not_these_books']];
        }

        $isANumber = $input['measure'] === PlaceMeasure::PEOPLE;
        $currency = EntityBooks::currencyOf($whose);

        if (! $isANumber && $currency === null) {
            return [null, ['currency_not_said']];
        }

        $problems = self::problemsWith($input, $isANumber ? self::PLACES_OF_A_NUMBER : CurrencyPrecision::for($currency));

        if ($problems !== []) {
            return [null, $problems];
        }

        $book = Book::of($whose);

        return DB::transaction(function () use ($entity, $book, $input, $isANumber, $currency, $by): array {
            // Whoever records two at once is answered one after the other.
            LegalEntity::query()->whereKey($entity->id)->lockForUpdate()->first();

            $stands = self::standing($entity, $book, $input['period_from'], $input['period_to'])->first(
                static fn (LegalTaxPlaceFigure $row): bool => (int) $row->jurisdiction_id === (int) $input['jurisdiction_id'] && $row->measure === $input['measure'],
            );
            $corrected = $input['instead_of'] ?? null;

            if ($stands?->id !== ($corrected === null ? null : (int) $corrected)) {
                return [null, [$corrected === null ? 'already_recorded' : 'no_longer_stands']];
            }

            if ($stands !== null) {
                self::takeOut($stands, $by, (string) $input['reason']);
            }

            $row = LegalTaxPlaceFigure::query()->create([
                'legal_entity_id' => $entity->id,
                'company_id' => $book->companyId,
                'jurisdiction_id' => (int) $input['jurisdiction_id'],
                'period_from' => $input['period_from'],
                'period_to' => $input['period_to'],
                'measure' => $input['measure'],
                'here' => $input['here'],
                'everywhere' => $input['everywhere'] ?? null,
                'currency_code' => $isANumber ? null : $currency,
                'basis' => trim($input['basis']),
                'recorded_by' => $by->id,
                'recorded_at' => CarbonImmutable::now(),
            ]);

            $this->audit->log($stands === null ? 'legal.tax_place_figure_recorded' : 'legal.tax_place_figure_corrected', $row, context: [
                'legal_entity_id' => (int) $entity->id, 'jurisdiction_id' => (int) $row->jurisdiction_id, 'measure' => $row->measure,
                ...($stands === null ? [] : ['instead_of' => (int) $stands->id]),
            ], actor: $by, companyId: $book->companyId);

            return [$row, []];
        });
    }

    /** Taken out of the working, and kept with who took it out and why. */
    public function remove(LegalTaxPlaceFigure $figure, User $by, string $reason): bool
    {
        return DB::transaction(function () use ($figure, $by, $reason): bool {
            $row = LegalTaxPlaceFigure::query()->lockForUpdate()->find($figure->id);

            if (! $row instanceof LegalTaxPlaceFigure || $row->removed_at !== null) {
                return false;
            }

            self::takeOut($row, $by, $reason);

            $this->audit->log('legal.tax_place_figure_removed', $row, context: [
                'legal_entity_id' => (int) $row->legal_entity_id, 'jurisdiction_id' => (int) $row->jurisdiction_id, 'measure' => $row->measure,
            ], actor: $by, companyId: $row->book()->companyId);

            return true;
        });
    }

    private static function takeOut(LegalTaxPlaceFigure $row, User $by, string $reason): void
    {
        $row->forceFill(['removed_by' => $by->id, 'removed_at' => CarbonImmutable::now(), 'removal_reason' => trim($reason)])->save();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private static function problemsWith(array $input, int $places): array
    {
        $isAProfit = $input['measure'] === PlaceMeasure::PROFIT;
        $here = BigDecimal::of($input['here']);
        $everywhere = isset($input['everywhere']) ? BigDecimal::of($input['everywhere']) : null;
        $problems = [];

        // A place that is switched off has no rules, and what was earned there is still a fact.
        if (! Jurisdiction::query()->whereKey((int) $input['jurisdiction_id'])->exists()) {
            $problems[] = 'not_a_place';
        }

        if ($isAProfit && $everywhere !== null) {
            $problems[] = 'the_whole_profit_is_in_the_books';
        }

        if (! $isAProfit && $everywhere === null) {
            $problems[] = 'needs_the_whole';
        }

        if (! $isAProfit && ($here->isNegative() || $everywhere?->isNegative() === true)) {
            $problems[] = 'below_nought';
        }

        if (! $isAProfit && $everywhere !== null && $here->isGreaterThan($everywhere)) {
            $problems[] = 'more_than_the_whole';
        }

        foreach (array_filter([$here, $everywhere]) as $figure) {
            if ($figure->strippedOfTrailingZeros()->getScale() > $places) {
                $problems[] = $input['measure'] === PlaceMeasure::PEOPLE ? 'people_to_two_places' : 'more_decimals_than_the_currency_has';
            }
        }

        if (isset($input['instead_of']) && trim((string) ($input['reason'] ?? '')) === '') {
            $problems[] = 'a_correction_says_why';
        }

        return array_values(array_unique($problems));
    }
}
