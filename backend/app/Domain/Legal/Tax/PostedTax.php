<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use Illuminate\Support\Collection;

/**
 * The tax Odoo posted on a set of documents, read from the tax lines the mirror keeps.
 *
 * A removed line is one Odoo no longer has and a draft is somebody's unfinished work, so neither
 * counts. The sign is the document's, so a credit note takes away what it credited.
 *
 * Tax lines arrive in a step of their own, and that step can fail while the documents land. What
 * did arrive is then short, and where nothing arrived it adds up to nought: a business told it
 * collected no tax. So ask {@see self::whyIncomplete()} before adding {@see self::rows()} up.
 */
final class PostedTax
{
    /*
     * What the tax on a purchase is, in the owner's own words for the tax it was posted under. The
     * first four are lines of the return as the tax settings name them.
     */
    public const RECOVERABLE = 'recoverable';

    public const NOT_RECOVERABLE = 'non_recoverable';

    public const REVERSE_CHARGE = 'reverse_charge';

    public const WITHHELD = 'withholding';

    /** Under a tax whose owner has not said which of them it belongs on. */
    public const UNDECLARED = 'undeclared';

    /** The same, where it was taken off the supplier's document and not added to it. */
    public const UNDECLARED_TAKEN_OFF = 'undeclared_taken_off';

    /** The other half of a reverse charge: what the buyer owes on the purchase. */
    public const REVERSE_CHARGE_DUE = 'reverse_charge_due';

    /**
     * By currency, date and set of books, so that each amount can be converted at its own rate.
     *
     * @param  list<int>  $companies
     * @param  bool  $onSales  the tax on what was sold, or on what was bought
     * @param  bool  $naming  whether each names the tax lines it adds up
     * @param  list<int>|null  $documents  the documents whose tax is meant and no other, or null for all of them
     * @param  list<int>  $without  documents whose tax is left out
     * @return Collection<int, \stdClass> each with `code`, `date`, `company_id`, `tax` and the `base` it was
     *                                    charged on
     */
    public static function rows(array $companies, string $from, string $to, bool $onSales, bool $naming = false, ?array $documents = null, array $without = []): Collection
    {
        return self::lines()->charged($onSales, $companies, $from, $to, $naming, $documents, $without);
    }

    /**
     * The same for what suppliers' documents carry, apart by what the tax on each is.
     *
     * Under a reverse charge the supplier charges nothing and the buyer accounts for both sides, so what
     * may be recovered and what is owed are told apart: added together they would be nought.
     *
     * @param  list<int>  $companies
     * @param  list<int>|null  $documents
     * @return Collection<int, \stdClass> as {@see self::rows()}, each with its `part`
     */
    public static function onPurchases(array $companies, string $from, string $to, bool $naming = false, ?array $documents = null): Collection
    {
        return self::lines()->onPurchases($companies, $from, $to, $naming, $documents);
    }

    /**
     * What suppliers charged at none of the rates given: see {@see PostedTaxLines}.
     *
     * @param  list<int>  $companies
     * @param  list<string>  $rates
     * @return Collection<int, \stdClass>
     */
    public static function chargedAtNoneOf(array $companies, string $from, string $to, array $rates): Collection
    {
        return self::lines()->chargedAtNoneOf($companies, $from, $to, $rates);
    }

    /**
     * What was read, for a working: how many tax lines, and which where they were asked for.
     *
     * @param  Collection<int, \stdClass>  $rows
     * @return array{kind: string, count: int, ids?: list<int>}
     */
    public static function named(Collection $rows): array
    {
        $named = $rows->filter(static fn (\stdClass $row): bool => isset($row->ids));

        return [
            'kind' => 'posted_tax_lines',
            'count' => (int) $rows->sum('lines'),
            ...($named->isEmpty() ? [] : ['ids' => $named->flatMap(static fn (\stdClass $row): array => json_decode((string) $row->ids, true))->values()->all()]),
        ];
    }

    /**
     * The refusal, where a document says it charged tax and none of its tax lines is here.
     *
     * @param  list<int>  $companies
     * @param  list<int>|null  $documents
     */
    public static function whyIncomplete(array $companies, string $from, string $to, bool $onSales, ?array $documents = null, array $without = []): ?Metric
    {
        $missing = self::lines()->missing($onSales, $companies, $from, $to, $documents, $without);

        return $missing === 0 ? null : Metric::unavailable(
            Unavailable::TAX_LINES_NOT_MIRRORED,
            'Documents of this period that charged tax and whose tax lines are missing: '.$missing.'.',
            ['documents' => $missing],
            'مستندات هذه الفترة التي حُمِّلت ضريبة وسطورها الضريبية ناقصة: '.$missing.'.',
        );
    }

    private static function lines(): PostedTaxLines
    {
        return app(PostedTaxLines::class);
    }
}
