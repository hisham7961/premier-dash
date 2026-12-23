<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\CrossBorder\RelatedParties;
use App\Domain\Legal\EntityBooks;
use App\Models\Company;
use App\Models\IntercompanyArrangement;
use App\Models\LegalEntity;
use App\Models\RelatedParty;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Whom the register relates to the entity behind a set of books, named as far as its reader may be
 * told who they are.
 */
final readonly class DeclaredParties
{
    private const SAYS = 'legal_cross_border.dealings.';

    public function __construct(private CompanyContext $companies, private RelatedParties $register) {}

    /** @return array{en: string, ar: string} */
    public static function say(string $what, array $with = []): array
    {
        return [
            'en' => (string) __(self::SAYS.$what, $with, 'en'),
            'ar' => (string) __(self::SAYS.$what, $with, 'ar'),
        ];
    }

    /** @return array{en: string, ar: string} how many of something, in each language's own forms */
    public static function count(string $what, int $count): array
    {
        return [
            'en' => trans_choice(self::SAYS.$what, $count, ['count' => $count], 'en'),
            'ar' => trans_choice(self::SAYS.$what, $count, ['count' => $count], 'ar'),
        ];
    }

    /**
     * The entity a company's books belong to, or why there is nothing to say about its related parties.
     *
     * @param  bool  $inTheBooks  whether what is asked for is only in the books, and so not there until they are read
     * @return LegalEntity|array{en: string, ar: string}
     */
    public function whose(Company $company, string $from, string $to, bool $inTheBooks = false): LegalEntity|array
    {
        $entity = EntityBooks::entityOf($company);
        $unread = $inTheBooks ? EntityBooks::whyNotReadBackTo([(int) $company->id], $from) : null;

        return match (true) {
            $entity instanceof Metric => Unavailable::because($entity),
            $this->of($entity, $from, $to)->isEmpty() => self::say('nobody_declared'),
            $unread?->reason === Unavailable::NEVER_SYNCED => Unavailable::because($unread),
            default => $entity,
        };
    }

    /**
     * Everybody the register held as related on any of these days, by the id of their entry.
     *
     * @return Collection<int, RelatedParty>
     */
    public function of(LegalEntity $entity, string $from, string $to): Collection
    {
        return RelatedParty::query()
            ->where('legal_entity_id', $entity->id)
            ->authoritative()->whereNull('superseded_by_id')
            ->whereDate('effective_from', '<=', $to)
            ->where(static fn (Builder $q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $from))
            // The contact belongs to the entity's register, whichever of its companies is looked at.
            ->with(['partner' => static fn ($q) => $q->withoutCompanyScope()->withRemoved()->select(['id', 'odoo_connection_id'])])
            ->orderBy('name')->orderBy('id')->get()->keyBy('id');
    }

    public function mayName(RelatedParty $party): bool
    {
        $reader = $this->companies->user();

        return $reader !== null && $this->register->mayName($party, $reader);
    }

    /** Whether an agreement may be called by the name somebody gave it, which often names the other side. */
    public function mayTitle(IntercompanyArrangement $agreement): bool
    {
        $reader = $this->companies->user();

        return $reader !== null && $this->register->mayTitle($agreement, $reader);
    }

    /** @return array{en: string, ar: string} what stands in a column of names, where two that are withheld are still two */
    public function name(RelatedParty $party): array
    {
        return $this->mayName($party)
            ? ['en' => (string) $party->name, 'ar' => (string) $party->name]
            : self::say('withheld', ['entry' => (int) $party->id]);
    }

    /** @return array{en: string, ar: string} the same inside a sentence */
    public function mentioned(?RelatedParty $party): array
    {
        return $party !== null && $this->mayName($party) ? $this->name($party) : self::say('somebody');
    }

    /**
     * What a file about these entities is asked again when it is opened.
     *
     * @param  list<LegalEntity>  $entities
     * @param  list<string>  $needed  permissions some of its cells took besides those for names
     * @return array{entity: ?string, rules: null, legal_entity_ids: list<int>, relies_on: list<string>}
     */
    public function about(array $entities, bool $arabic, array $needed = []): array
    {
        $reader = $this->companies->user();

        return [
            'entity' => $entities === [] ? null : implode($arabic ? '، ' : ', ', array_map(
                static fn (LegalEntity $entity): string => (string) ($arabic ? ($entity->name_ar ?? $entity->name) : $entity->name), $entities,
            )),
            'rules' => null,
            'legal_entity_ids' => array_map(static fn (LegalEntity $entity): int => (int) $entity->id, $entities),
            // One the reader does not hold left its cells out, so the file does not rest on it.
            'relies_on' => array_values(array_filter(
                [Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, ...$needed],
                static fn (string $permission): bool => $reader?->hasPermission($permission) ?? false,
            )),
        ];
    }

    /**
     * The entities behind the companies in scope that can be answered for, each once.
     *
     * @return list<LegalEntity>
     */
    public function entities(string $from, string $to): array
    {
        $entities = [];

        foreach ($this->companies->companies() as $company) {
            $entity = $this->whose($company, $from, $to);

            if ($entity instanceof LegalEntity) {
                $entities[(int) $entity->id] = $entity;
            }
        }

        return array_values($entities);
    }

    /** @return array{available: false, missing: list<string>, reason: string, reason_ar: string}|null */
    public function unmet(string $from, string $to, bool $inTheBooks = false): ?array
    {
        $why = [];

        foreach ($this->companies->companies() as $company) {
            $because = $this->whose($company, $from, $to, $inTheBooks);

            if ($because instanceof LegalEntity) {
                return null;
            }

            $why[$because['en']][] = [$company->displayName(), $because];
        }

        return NoCompanyAnswers::because($why);
    }
}
