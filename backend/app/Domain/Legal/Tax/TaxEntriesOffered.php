<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Money\Money;
use App\Models\AccountingEntryLine;
use App\Models\LegalTaxBookEntry;
use App\Models\Scopes\CompanyScope;
use Illuminate\Support\Collection;
use stdClass;

/**
 * The open entries of the books that may be a tax nobody has tied to one.
 *
 * Until somebody says that the two are one, both are counted as owed. An equal amount proves nothing and
 * neither does an account, so an entry is offered here and never tied by itself.
 */
final readonly class TaxEntriesOffered
{
    /** How many are named for one tax. */
    private const NAMED = 3;

    /** @param  list<stdClass>  $entries */
    private function __construct(private array $entries) {}

    public static function in(int $companyId): self
    {
        $tied = LegalTaxBookEntry::query()->withoutGlobalScopes()->standing()
            ->where('company_id', $companyId)
            ->get(['odoo_connection_id', 'move_odoo_id'])
            ->map(static fn (LegalTaxBookEntry $tie): string => $tie->odoo_connection_id.':'.$tie->move_odoo_id)->all();

        $open = AccountingEntryLine::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->where('company_id', $companyId)
            ->posted()->payable()->whereNotNull('company_currency_code')->whereNotNull('move_name')
            ->where('amount_residual', '<', 0)
            ->orderBy('date')->orderBy('move_odoo_id')
            ->toBase()
            ->selectRaw('odoo_connection_id as connection, move_odoo_id as entry, move_name as number, date as dated,
                company_currency_code as currency, -balance as whole, -amount_residual as open')
            ->get()
            ->reject(static fn (stdClass $line): bool => in_array($line->connection.':'.$line->entry, $tied, true))
            // An entry that is paid in instalments has a line for each.
            ->groupBy(static fn (stdClass $line): string => $line->connection.':'.$line->entry.':'.$line->currency)
            ->map(self::asOne(...))
            ->values()->all();

        $posted = $open === [] ? [] : TaxEntryTies::postedAsTax($companyId)
            ->whereIn('line.move_odoo_id', array_map(static fn (stdClass $entry): int => (int) $entry->entry, $open))
            ->distinct()->get(['line.odoo_connection_id as connection', 'line.move_odoo_id as entry'])
            ->map(static fn (stdClass $line): string => $line->connection.':'.$line->entry)->all();

        foreach ($open as $entry) {
            $entry->isTax = in_array($entry->connection.':'.$entry->entry, $posted, true);
        }

        return new self($open);
    }

    /**
     * Those that may be this tax: of its days or later, and either of the same amount or, where the tax is
     * on record, posted on an account the taxes of these books go to.
     *
     * @param  array<string, mixed>  $row  one of the balances
     * @return list<array{number: string, dated: string, amount: string, currency: string}>
     */
    public function for(array $row): array
    {
        $owed = $row['outstanding']->money();

        if ($this->entries === [] || $row['in_books'] !== null || $owed === null || ! $owed->isPositive()) {
            return [];
        }

        $isRecorded = $row['kind']['key'] === TaxRecordKind::RECORDED_LIABILITY;
        $found = [];

        foreach ($this->entries as $entry) {
            $isOfTheseDays = substr((string) $entry->dated, 0, 10) >= $row['period']['from'];
            $isAsMuch = $entry->currency === $owed->currency
                && ($entry->open->compareTo($owed) === 0 || $entry->whole->compareTo($owed) === 0);

            if ($isOfTheseDays && ($isAsMuch || ($isRecorded && $entry->isTax))) {
                $found[] = [
                    'number' => (string) $entry->number, 'dated' => substr((string) $entry->dated, 0, 10),
                    'amount' => $entry->open->toResponseString(), 'currency' => (string) $entry->currency,
                    'is_as_much' => $isAsMuch,
                ];
            }
        }

        // The ones of the same amount are the likelier answer.
        usort($found, static fn (array $one, array $other): int => [$other['is_as_much'], $one['dated']] <=> [$one['is_as_much'], $other['dated']]);

        return array_map(static fn (array $one): array => array_diff_key($one, ['is_as_much' => true]), array_slice($found, 0, self::NAMED));
    }

    /** @param  Collection<int, stdClass>  $lines  what one entry still owes, line by line, in one currency */
    private static function asOne(Collection $lines): stdClass
    {
        $entry = $lines[0];

        foreach (['whole', 'open'] as $what) {
            $entry->{$what} = $lines->reduce(
                static fn (Money $sum, stdClass $line): Money => $sum->plus(Money::of((string) $line->{$what}, (string) $line->currency)),
                Money::zero((string) $entry->currency),
            );
        }

        return $entry;
    }
}
