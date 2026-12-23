<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Legal\Rules\RecordAttribute;
use App\Models\CrossBorderFact;
use App\Models\Invoice;
use Carbon\CarbonImmutable;

/**
 * One supply, or one transfer of data, as far as anybody knows it.
 *
 * What a person recorded wins over what the books say, field by field, and each value keeps where
 * it came from. A field nobody answered is `null` here and stays so in every answer built on it.
 */
final readonly class Supply
{
    /** Said by the mirrored document and nobody else. */
    public const FROM_THE_BOOKS = 'invoices';

    /**
     * @param  array<string, mixed>  $values  keyed by `RecordAttribute`
     * @param  array<string, array{table: string, id: int, provenance: string}>  $sources
     */
    private function __construct(
        public string $about,
        public int $id,
        public CarbonImmutable $on,
        public ?string $home,
        public ?string $moves,
        public array $values,
        public array $sources,
        public ?string $statedPlace,
        public string $direction,
    ) {}

    /**
     * A mirrored document with whatever was recorded about it.
     *
     * @param  array{kind: string|null, id: int|null, provenance: string|null}  $classification  what the products on it were classified as, where they all agree
     * @param  bool|null  $isToABusiness  whether the other party is a business, or null where the books do not say
     */
    public static function onAnInvoice(Invoice $invoice, ?CrossBorderFact $fact, array $classification, ?string $home, ?bool $isToABusiness): self
    {
        $isASale = in_array($invoice->move_type, Invoice::CUSTOMER_TYPES, true);
        $ours = self::country($invoice->company?->country_code);
        $theirs = self::country($invoice->partner?->country_code);

        $values = array_fill_keys(CrossBorderFact::RECORDED, null);
        $sources = [];

        $books = [
            RecordAttribute::SUPPLIER_COUNTRY => $isASale ? $ours : $theirs,
            RecordAttribute::CUSTOMER_COUNTRY => $isASale ? $theirs : $ours,
            RecordAttribute::CUSTOMER_IS_A_BUSINESS => $isASale ? $isToABusiness : true,
        ];

        foreach (array_filter($books, static fn (mixed $value): bool => $value !== null) as $field => $value) {
            $values[$field] = $value;
            $sources[$field] = ['table' => self::FROM_THE_BOOKS, 'id' => (int) $invoice->id, 'provenance' => 'observed'];
        }

        if ($classification['kind'] !== null) {
            $values[RecordAttribute::SUPPLY_KIND] = $classification['kind'];
            $sources[RecordAttribute::SUPPLY_KIND] = [
                'table' => 'supply_classifications',
                'id' => (int) $classification['id'],
                'provenance' => (string) $classification['provenance'],
            ];
        }

        return self::with(
            CrossBorderVocabulary::ABOUT_AN_INVOICE, (int) $invoice->id,
            CarbonImmutable::parse($invoice->invoice_date ?? $invoice->date),
            $home, $fact, $values, $sources,
        );
    }

    /** A class of supplies, or a transfer of data, which only a person describes. */
    public static function recorded(CrossBorderFact $fact, ?string $home, CarbonImmutable $on): self
    {
        return self::with(
            CrossBorderVocabulary::ABOUT_A_CROSSING, (int) $fact->id, $on, $home, $fact,
            array_fill_keys(CrossBorderFact::RECORDED, null), [],
        );
    }

    /**
     * What has to be recorded before the direction is known.
     *
     * @return list<string>
     */
    public function missing(): array
    {
        return CrossingDirection::missing($this->moves, $this->values);
    }

    /**
     * The rows this rests on, each once.
     *
     * @return list<array{table: string, id: int}>
     */
    public function restsOn(): array
    {
        $rows = [];

        foreach ($this->sources as $source) {
            $rows[$source['table'].':'.$source['id']] = ['table' => $source['table'], 'id' => $source['id']];
        }

        ksort($rows);

        return array_values($rows);
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, array{table: string, id: int, provenance: string}>  $sources
     */
    private static function with(string $about, int $id, CarbonImmutable $on, ?string $home, ?CrossBorderFact $fact, array $values, array $sources): self
    {
        foreach ($fact === null ? [] : CrossBorderFact::RECORDED as $field) {
            if ($fact->{$field} !== null) {
                $values[$field] = $fact->{$field};
                $sources[$field] = ['table' => 'cross_border_facts', 'id' => (int) $fact->id, 'provenance' => (string) $fact->provenance];
            }
        }

        $moves = $fact?->record_kind === CrossBorderVocabulary::DATA_TRANSFER
            ? CrossBorderVocabulary::DATA_TRANSFER
            : $values[RecordAttribute::SUPPLY_KIND];

        return new self(
            $about, $id, $on, $home, $moves, $values, $sources, $fact?->place_of_supply_country,
            CrossingDirection::of($moves, $values, $home),
        );
    }

    private static function country(mixed $code): ?string
    {
        return is_string($code) && preg_match('/^[A-Za-z]{2}$/', $code) === 1 ? strtoupper($code) : null;
    }
}
