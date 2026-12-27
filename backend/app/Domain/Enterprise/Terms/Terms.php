<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Written\Papers;
use App\Domain\Support\ReadOnce;
use App\Models\EnterpriseTerm;
use App\Models\LegalDocument;
use App\Models\Scopes\PrivilegeScope;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The verified terms of companies, as far as a reader may open the contracts they are from. Who may not open one is not told
 * of its terms, of a number that follows from them, or that there is one. The right is asked of the paper each time it is read.
 * A term is an amount read off a contract with its passage, so it costs what the archive asks for those as well.
 */
final class Terms
{
    /** What is loaded with a term wherever its words, its days or its partner are told. */
    public const array WITH = ['paper.attachment', 'supplier:id,legal_entity_id,kind,name,joined_into_id', 'connectSource:id,legal_entity_id,name,kind', 'legalEntity', 'credits'];

    /**
     * Those that speak for a day of these, also where they were replaced since: each has its own days.
     *
     * @param  list<int>  $companies
     * @param  ?User  $reader  null only for unattended work, which hands nothing over without asking whoever is told
     * @param  list<string>|null  $kinds
     * @return list<EnterpriseTerm>
     */
    public static function speaking(array $companies, ?User $reader, string $from, string $to, ?array $kinds = null): array
    {
        sort($companies);
        $all = ReadOnce::of('terms of '.implode(',', $companies), static fn (): array => $companies === [] ? [] : EnterpriseTerm::query()->withoutGlobalScopes()->speaks()->whereIn('legal_entity_id', $companies)->with(self::WITH)->orderBy('id')->get()->all());

        return array_values(array_filter($all, static function (EnterpriseTerm $one) use ($reader, $from, $to, $kinds): bool {
            $last = self::lastDay($one);

            return ($kinds === null || in_array($one->kind, $kinds, true)) && $one->holds_from->toDateString() <= $to && ($last === null || ($last >= $from && $last >= $one->holds_from->toDateString())) && ($reader === null || self::mayRead($one, $reader));
        }));
    }

    /** What is bought is told to whoever sees supply, the rest to whoever sees selling, and all of it to whoever keeps the terms. */
    public static function isShown(EnterpriseTerm $term, User $reader): bool
    {
        return ($reader->hasPermission(Permissions::ENTERPRISE_KEEP_TERMS) || $reader->hasPermission($term->isOfSupply() ? Permissions::ENTERPRISE_VIEW_SUPPLY : Permissions::ENTERPRISE_VIEW_COMMERCE)) && self::mayRead($term, $reader);
    }

    public static function mayRead(EnterpriseTerm $term, User $reader): bool
    {
        return ReadOnce::of("paper {$term->legal_document_id} read by {$reader->id}", static fn (): bool => self::opens($term->paper, $reader));
    }

    /** Whether they may read the words and the amounts of a contract. The file and all of its text cost more: `DocumentDisclosure::mayHandOn()`. */
    public static function opens(?LegalDocument $paper, User $reader): bool
    {
        return Papers::mayRead($paper, $reader) && CompanyAuthority::holdsForEntity($reader, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, (int) $paper->legal_entity_id);
    }

    /**
     * The last day it speaks for, or null where none is known. The day somebody said comes first, then the day the contract
     * runs out as the archive has it confirmed. Where a newer version of the contract is on file it ends before that one in
     * any case: what the newer one says was read from it or was not, and the older one says nothing of its days.
     */
    public static function lastDay(EnterpriseTerm $term): ?string
    {
        $paper = $term->paper;
        $own = $term->holds_to?->toDateString() ?? ($paper?->expiryIsAuthoritative() === true ? $paper->expires_on?->toDateString() : null);
        $newer = $paper?->superseded_by_id === null ? null : self::beganInItsPlace($paper);

        return match (true) {
            $newer === null => $own, $own === null => $newer, default => min($own, $newer)
        };
    }

    /** The day before a newer version of the contract, by the day it was made out or else the day it was put on file. */
    private static function beganInItsPlace(LegalDocument $paper): string
    {
        return ReadOnce::of("what replaced paper {$paper->id}", static function () use ($paper): string {
            $since = LegalDocument::query()->withoutGlobalScopes([PrivilegeScope::class])->withoutGlobalScopes()->whereKey($paper->superseded_by_id)->value('issued_on') ?? $paper->superseded_at ?? now();

            return $since->subDay()->toDateString();
        });
    }

    /** The supplier as it stands now, or the name where there is none. */
    public static function isWith(EnterpriseTerm $term): string
    {
        return Bought::supplierOf($term) ?? mb_strtolower((string) $term->partner);
    }

    /**
     * Another verified one that says the same thing of the same days: with both, one purchase would count twice.
     *
     * @param  string  $from  the first day of the one asked about
     */
    public static function inTheWayOf(EnterpriseTerm $term, string $from): ?EnterpriseTerm
    {
        $to = $term->holds_to?->toDateString();

        return EnterpriseTerm::query()->withoutGlobalScopes()->speaks()->where('legal_entity_id', $term->legal_entity_id)->where('kind', $term->kind)->whereKeyNot($term->id)
            ->when($term->replaces_id !== null, static fn (Builder $its): Builder => $its->whereKeyNot($term->replaces_id))
            ->where('connect_source_id', $term->connect_source_id)->where('service_key', $term->service_key)
            ->with(self::WITH)->orderBy('id')->get()
            ->first(static function (EnterpriseTerm $one) use ($term, $from, $to): bool {
                $last = self::lastDay($one);

                return self::isWith($one) === self::isWith($term) && ($to === null || $one->holds_from->toDateString() <= $to) && ($last === null || $last >= $from) && self::isAbout($one) === self::isAbout($term) && ($term->kind !== EnterpriseTerm::PRICE_LIST || self::haveAnArticleInCommon($one, $term));
            });
    }

    /** @return array<string, mixed> what tells two terms of one kind with one partner apart */
    private static function isAbout(EnterpriseTerm $term): array
    {
        $its = array_intersect_key($term->body, array_flip(['by', 'measure', 'for', 'per', 'countries', 'articles', 'not_articles']));

        return array_map(static function (mixed $one): mixed {
            is_array($one) && sort($one);

            return $one;
        }, $its);
    }

    private static function haveAnArticleInCommon(EnterpriseTerm $one, EnterpriseTerm $other): bool
    {
        return DB::table('enterprise_term_prices as a')->join('enterprise_term_prices as b', static fn (object $on): object => $on->on('b.legal_entity_id', '=', 'a.legal_entity_id')->whereRaw("(b.article_key = a.article_key and b.connect_source_id = a.connect_source_id or nullif(lower(b.sku), '') = lower(a.sku))"))
            ->where('a.legal_entity_id', $one->legal_entity_id)->where('a.enterprise_term_id', $one->id)->where('b.enterprise_term_id', $other->id)->exists();
    }
}
