<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms;

use App\Domain\Enterprise\Supply\Stock;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** The suppliers only the books know. One that a source tells of as well is a thing of the company and is chosen as that. */
final class SuppliersInTheBooks
{
    private const string KEY = "'odoo:' || p.odoo_connection_id || ':' || p.odoo_id";

    /** @return list<array{value: string, title: string}> by a part of the name, `$like` as the database takes it */
    public static function named(int $company, string $like): array
    {
        return self::of($company)->where('p.name', 'ilike', $like)
            ->whereNotExists(static fn (Builder $any): Builder => $any->from('fabric_entity_links as l')->where('l.legal_entity_id', $company)->where('l.kind', 'supplier')->where('l.state', 'linked')->whereNull('l.valid_to')->whereRaw("l.origin || ':' || l.key = ".self::KEY))
            ->orderBy('p.name')->orderBy('p.id')->limit(20)->selectRaw(self::KEY.' as value, p.name as title')->get()->map(static fn (object $one): array => ['value' => $one->value, 'title' => $one->title])->all();
    }

    /** Null where the books of this company have no such supplier. */
    public static function nameOf(int $company, string $key): ?string
    {
        $name = self::of($company)->whereRaw(self::KEY.' = ?', [$key])->value('p.name');

        return $name === null ? null : mb_substr((string) $name, 0, 200);
    }

    /** Branches and contacts of a supplier are that supplier, as the mirror says itself. */
    private static function of(int $company): Builder
    {
        $books = Stock::booksOf($company);

        return DB::table('partners as p')->whereIn('p.odoo_connection_id', DB::table('companies')->whereIn('id', $books)->select('odoo_connection_id'))
            ->where(static fn (Builder $any): Builder => $any->whereNull('p.company_id')->orWhereIn('p.company_id', $books))->where('p.is_supplier', true)->whereNull('p.removed_at')
            ->where(static fn (Builder $any): Builder => $any->whereNull('p.commercial_partner_odoo_id')->orWhereColumn('p.commercial_partner_odoo_id', 'p.odoo_id'));
    }
}
