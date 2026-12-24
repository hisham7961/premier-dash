<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\Book;
use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\TaxLedgerRest;
use App\Domain\Legal\Tax\TaxOnRecord;
use App\Domain\Legal\Tax\TaxRecordKind;
use App\Domain\Legal\Tax\TaxRegistrations;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MoneySum;
use App\Domain\Support\PeriodName;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityRegistration;
use App\Models\LegalFiling;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * What stays owed by an entity when one of its tax registers is turned off, and which estimates could stop.
 *
 * It is read before the decision, by whoever takes it. Nothing here says what the law asks of anybody:
 * it lists what is on record, and for each tax that is only estimated whether its registration is itself
 * on record as ended.
 */
final readonly class WhatStaysOwed
{
    public function __construct(
        private TaxBalances $balances,
        private ReadableBooks $books,
        private EntityClock $clock,
    ) {}

    /** @return array<string, mixed> */
    public function of(LegalEntity $entity, User $reader): array
    {
        $today = $this->clock->today($entity);
        $registrations = LegalEntityRegistration::query()->where('legal_entity_id', $entity->id)->whereNotNull('tax_domain')->get();
        $active = $registrations->filter(static fn (LegalEntityRegistration $one): bool => TaxRecordKind::ofRegistration(TaxRegistrations::standsOn($one, $today)) === TaxRecordKind::ACTIVE_REGISTRATION)->count();

        return [
            'entity' => ['id' => (int) $entity->id, 'name' => $entity->name, 'name_ar' => $entity->name_ar],
            'on' => $today->toDateString(),
            'books' => array_map(fn (Company|LegalEntity $book): array => $this->inOneBook($entity, $book, $today, $registrations, $reader), $this->books->withWhatWasKept($entity)),
            // Another company stands behind it whose books this reader may not open, so the list is not the whole of it.
            'is_whole' => EntityBooks::verifiedCompanies($entity) === [] || $this->books->areWhole($entity),
            'registrations' => ['active' => $active, 'inactive' => $registrations->count() - $active],
            'returns' => LegalFiling::query()->where('legal_entity_id', $entity->id)->whereHas('submissions')->count(),
        ];
    }

    /**
     * @param  Collection<int, LegalEntityRegistration>  $registrations
     * @return array<string, mixed>
     */
    private function inOneBook(LegalEntity $entity, Company|LegalEntity $book, CarbonImmutable $today, Collection $registrations, User $reader): array
    {
        $owed = $this->balances->recorded($entity, $book, $today->toDateString(), $reader);

        return [
            'company' => EntityBooks::told($book),
            'owed' => array_map(static fn (array $row): array => array_intersect_key($row, array_flip([
                'place', 'tax', 'label', 'label_ar', 'period', 'owed_on', 'basis', 'kind', 'outstanding', 'counted_how', 'is_the_charge',
            ])), $owed),
            'owed_in_all' => $owed === [] ? null : self::inAll($owed, $book, $today),
            'estimates' => $this->estimates($this->balances->estimatedAfter($entity, $book, $today->toDateString()), $registrations),
        ];
    }

    /**
     * What one company owes on all of them, in the currency of its own books. A period that is counted in
     * another one adds nothing. Books that name no currency are added in the one the first of them is in.
     *
     * @param  list<array<string, mixed>>  $owed
     */
    private static function inAll(array $owed, Company|LegalEntity $book, CarbonImmutable $today): Metric
    {
        $counts = array_values(array_filter(array_column($owed, 'counted')));
        $sum = new MoneySum(EntityBooks::currencyOf($book) ?? (string) (($counts[0] ?? null)?->money()->currency ?? 'XXX'), CurrencyConverter::make());
        $isEstimated = false;

        foreach ($counts as $counted) {
            $money = $counted->money();

            if ($money === null) {
                return $counted->reason === Unavailable::NOT_PERMITTED ? $counted : Metric::missing(
                    Unavailable::WORKED_OUT_FROM_AN_UNKNOWN,
                    'What is left of one of them is not known, so they are not added up.',
                    'لا يُعرف ما بقي من إحداها، فلا يُجمع المستحق عليها.',
                );
            }

            $sum->addMoney($money, $today, Book::of($book)->companyId);
            $isEstimated = $isEstimated || $counted->isEstimated();
        }

        return $isEstimated && $sum->isComplete()
            ? Metric::estimated($sum->total(), 'For some of them no payment is recorded, so all that was due is taken as still owed.', [], 'لا يوجد سداد مسجَّل لبعضها، فيؤخذ كامل المستحق منه على أنه لم يُسدَّد.')
            : Metric::summed($sum);
    }

    /**
     * @param  list<TaxOnRecord>  $taxes
     * @param  Collection<int, LegalEntityRegistration>  $registrations
     * @return list<array<string, mixed>>
     */
    private function estimates(array $taxes, Collection $registrations): array
    {
        $places = Jurisdiction::query()->whereKey(array_unique(array_map(static fn (TaxOnRecord $row): int => $row->place, $taxes)))->get()->keyBy('id');

        return array_map(static function (TaxOnRecord $row) use ($places, $registrations): array {
            $ended = TaxLedgerRest::endedBefore($registrations, $row);

            return [
                'place' => ['id' => $row->place, 'name' => $places[$row->place]?->name, 'name_ar' => $places[$row->place]?->name_ar],
                'tax' => $row->tax,
                'label' => TaxDomain::label($row->tax),
                'label_ar' => TaxDomain::labelAr($row->tax),
                'may_stop' => $ended !== null,
                'because' => $ended !== null
                    ? ['en' => 'Its registration is on record as ended on '.PeriodName::day($ended, 'en').'.', 'ar' => 'تسجيلها مسجَّل أنه انتهى في '.PeriodName::day($ended, 'ar').'.']
                    : ['en' => 'No registration for it is on record as ended, so it goes on being estimated.', 'ar' => 'لا يوجد تسجيل لها مسجَّل أنه انتهى، فيستمر تقديرها.'],
            ];
        }, $taxes);
    }
}
