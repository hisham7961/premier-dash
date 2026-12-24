<?php

declare(strict_types=1);

namespace App\Domain\Legal\Books;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Models\LegalAccountingEntry;
use App\Models\LegalBookSensitiveAccount;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The accounts of books kept here that somebody marked as sensitive: which they are, and which lines are
 * booked to them.
 *
 * An entry has two sides of one amount. One of its lines closed and the other open tells the amount and
 * most of the rest, so an entry with one line on such an account is closed as a whole.
 */
final class AccountsClosed
{
    /** @return list<string> as the books tell accounts apart: `code|4000`, or `name|salaries` where there is no code */
    public static function of(int $entityId): array
    {
        return LegalBookSensitiveAccount::query()->where('legal_entity_id', $entityId)->whereNull('unmarked_at')
            ->orderBy('account')->get(['account', 'by_code'])
            ->map(static fn (LegalBookSensitiveAccount $one): string => ($one->by_code ? 'code|' : 'name|').$one->account)->all();
    }

    public static function nameOf(?string $code, ?string $name): string
    {
        return $code !== null && $code !== '' ? 'code|'.$code : 'name|'.mb_strtolower((string) $name);
    }

    /**
     * Only the lines on such an account.
     *
     * @param  Builder<LegalAccountingEntry>  $lines
     * @param  list<string>  $closed
     * @return Builder<LegalAccountingEntry>
     */
    public static function only(Builder $lines, array $closed): Builder
    {
        [$codes, $names] = [[], []];

        foreach ($closed as $one) {
            str_starts_with($one, 'code|') ? $codes[] = substr($one, 5) : $names[] = substr($one, 5);
        }

        return $lines->where(static fn (Builder $one): Builder => $one
            ->whereIn('account_code', $codes)
            ->orWhere(static fn (Builder $named): Builder => $named->whereNull('account_code')->whereIn(DB::raw('lower(account_name)'), $names)));
    }

    /**
     * Whether anything booked in some days is on such an account.
     *
     * @param  list<string>|null  $types  only accounts of these kinds
     */
    public static function areUsed(LegalEntity $entity, ?string $from, ?string $to, ?array $types = null): bool
    {
        $closed = self::of((int) $entity->id);

        return $closed !== [] && self::only(LegalAccountingEntry::query()->accepted()->where('legal_entity_id', $entity->id), $closed)
            ->when($from !== null, static fn (Builder $some): Builder => $some->where('entry_date', '>=', $from))
            ->when($to !== null, static fn (Builder $some): Builder => $some->where('entry_date', '<=', $to))
            ->when($types !== null, static fn (Builder $some): Builder => $some->whereIn('account_type', $types ?? []))
            ->exists();
    }

    /**
     * What stands in place of a figure that is partly made of accounts closed to this reader, or null where
     * they may have it. The figure less everything they may see would be what they may not.
     *
     * @param  list<string>|null  $types  only accounts of these kinds
     */
    public static function whyNotTo(User $reader, LegalEntity $entity, ?string $from, ?string $to, ?array $types = null): ?Metric
    {
        return CompanyAuthority::holdsForEntity($reader, Permissions::BOOKS_VIEW_SENSITIVE, (int) $entity->id) || ! self::areUsed($entity, $from, $to, $types)
            ? null
            : TaxDisclosure::withheld(Permissions::BOOKS_VIEW_SENSITIVE, $reader);
    }

    /** The same of what the company turned over, which is read from these books where it has none on Odoo. */
    public static function whyNotTheTurnoverTo(User $reader, LegalEntity $entity, ?string $from, ?string $to): ?Metric
    {
        return EntityBooks::verifiedCompanies($entity) === [] ? self::whyNotTo($reader, $entity, $from, $to, ['income']) : null;
    }

    public static function areIn(int $entityId, int $importId): bool
    {
        $closed = self::of($entityId);

        return $closed !== [] && self::only(LegalAccountingEntry::query()->where('legal_entity_id', $entityId)->where('legal_accounting_import_id', $importId), $closed)->exists();
    }

    /**
     * Mark an account, or take the mark off. The mark and its end stay on record.
     *
     * @return list<string> what is wrong with it
     */
    public static function mark(LegalEntity $entity, ?string $code, ?string $name, bool $closed, User $by): array
    {
        $code = $code === null || trim($code) === '' ? null : trim($code);
        $name = $name === null || trim($name) === '' ? null : trim($name);

        if ($code === null && $name === null) {
            return ['missing:name'];
        }

        $about = ['legal_entity_id' => $entity->id, 'by_code' => $code !== null, 'account' => $code ?? mb_strtolower((string) $name)];
        $standing = LegalBookSensitiveAccount::query()->where($about)->whereNull('unmarked_at')->first();

        if (($standing !== null) === $closed) {
            return [$closed ? 'marked_already:name' : 'not_marked:name'];
        }

        $closed
            ? LegalBookSensitiveAccount::query()->create([...$about, 'name' => $name ?? $code, 'marked_by' => $by->id, 'marked_at' => now()])
            : $standing?->forceFill(['unmarked_by' => $by->id, 'unmarked_at' => now()])->save();

        return [];
    }
}
