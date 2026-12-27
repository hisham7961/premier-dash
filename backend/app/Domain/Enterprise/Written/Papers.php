<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Written;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\RecordPage;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Collection;

/** Papers of the archive that something rests on: named here by their number, kept and opened there, shown to whoever may see them there. */
final class Papers
{
    private const TO_CHOOSE = 200;

    /** @return list<array{id: int, title: ?string, link: string}> the newest that this reader may read */
    public static function toChoose(LegalEntity $company, User $reader): array
    {
        return self::told(LegalDocument::query()->where('legal_entity_id', $company->id)->current()->orderByDesc('id')->limit(self::TO_CHOOSE)->get(), $reader);
    }

    /**
     * @param  list<int>  $ids
     * @return list<array{id: int, title: ?string, link: ?string}> one that is not shown is there without its name
     */
    public static function named(int $company, array $ids, User $reader): array
    {
        $shown = $ids === [] ? [] : array_column(self::told(LegalDocument::query()->where('legal_entity_id', $company)->whereKey($ids)->get(), $reader), null, 'id');

        return array_map(static fn (int $id): array => $shown[$id] ?? ['id' => $id, 'title' => null, 'link' => null], array_map(intval(...), $ids));
    }

    /**
     * @param  list<int>  $ids
     *
     * @throws DecisionRefused where one is of another company, or not shown to who names it
     */
    public static function mustBeSeen(LegalEntity $company, array $ids, User $by): void
    {
        $there = $ids === [] ? collect() : LegalDocument::query()->where('legal_entity_id', $company->id)->whereKey($ids)->get();

        $there->count() === count(array_unique($ids)) && count(self::told($there, $by)) === $there->count() || throw new DecisionRefused('no_such_paper', 404);
    }

    /** Asked of this reader by name: who stands behind the request may be somebody else, or nobody. */
    public static function mayRead(?LegalDocument $paper, User $reader): bool
    {
        return $paper !== null && array_all(self::needs($paper), static fn (string $right): bool => CompanyAuthority::holdsForEntity($reader, $right, (int) $paper->legal_entity_id)) && DocumentDisclosure::visibleTo($reader)->showsWordsOf($paper);
    }

    /**
     * Whether they may open every one of these: whoever says yes to what rests on them has read them.
     *
     * @param  list<int>  $ids
     */
    public static function mayReadAll(int $company, array $ids, User $reader): bool
    {
        return array_all(self::named($company, $ids, $reader), static fn (array $one): bool => $one['link'] !== null);
    }

    /** @return list<string> what a reader of it has to hold, which goes along with whatever is told of it elsewhere */
    public static function needs(LegalDocument $paper): array
    {
        return [Permissions::LEGAL_VIEW, ...($paper->namesAParty() ? [Permissions::LEGAL_VIEW_SENSITIVE_PARTIES] : []), ...($paper->privileged_at === null ? [] : [Permissions::LEGAL_VIEW_PRIVILEGED])];
    }

    /**
     * @param  Collection<int, LegalDocument>  $papers
     * @return list<array{id: int, title: ?string, link: string}>
     */
    private static function told(Collection $papers, User $reader): array
    {
        return $papers->filter(static fn (LegalDocument $one): bool => self::mayRead($one, $reader))
            ->map(static fn (LegalDocument $one): array => ['id' => (int) $one->id, 'title' => (string) (app()->getLocale() === 'ar' ? $one->title_ar ?? $one->title : $one->title ?? $one->title_ar), 'link' => RecordPage::about($one)])->values()->all();
    }
}
