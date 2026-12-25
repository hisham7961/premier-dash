<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge\Sources;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Workspace\Memory\CorporateMemory;
use App\Domain\Legal\Workspace\Memory\MemoryStore;
use App\Domain\Strategy\Standing;
use App\Domain\Workforce\Knowledge\AtSource;
use App\Domain\Workforce\Knowledge\Known;
use App\Domain\Workforce\Knowledge\Source;
use App\Domain\Workforce\Knowledge\SourceAsk;
use App\Models\LegalEntity;

/** What was asked, written, decided and filed for a company, out of its one history. The newest of it is looked through. */
final readonly class HistoryOfTheCompany implements Source
{
    /** Not what somebody asked an assistant, nor a review of the figures: neither is the office's to remember. */
    private const WHAT = [MemoryStore::LETTER, MemoryStore::DECISION, MemoryStore::FILING, MemoryStore::PAPER];

    private const LATELY = 100;

    /** How far back a record that something rests on is looked for. */
    private const PAGES = 20;

    public function __construct(private CorporateMemory $memory) {}

    public function key(): string
    {
        return 'history';
    }

    public function find(SourceAsk $ask): array
    {
        $found = [];

        foreach ($ask->companies as $company) {
            foreach ($this->entries($company, $ask) as $one) {
                $title = $one['title'] ?? $one['what'];
                $met = $ask->meets($title['en'], $title['ar'], $one['what']['en'], $one['what']['ar']);

                if ($met > 0) {
                    $found[] = [$met, new Known('company', self::said($one, 'en'), ['kind' => $this->key(), 'id' => $company->id.':'.$one['key'], 'title' => $title['en']], Standing::VERIFIED_INTERNAL, $one['on'], self::costs($one, $ask),
                        key: 'history:'.$company->id.':'.$one['key'], about: $title['en'], aboutAr: $title['ar'], textAr: self::said($one, 'ar'), companyId: (int) $company->id, link: $one['href'])];
                }
            }
        }

        usort($found, static fn (array $a, array $b): int => [$b[0], $b[1]->asOf] <=> [$a[0], $a[1]->asOf]);

        return array_column(array_slice($found, 0, $ask->atMost), 1);
    }

    public function stands(SourceAsk $ask, array $ids): array
    {
        $stand = [];

        foreach ($ask->companies as $company) {
            $mine = array_filter($ids, static fn (string $id): bool => str_starts_with($id, $company->id.':'));

            for ($page = 1; $page <= self::PAGES && count(array_intersect($mine, array_keys($stand))) < count($mine); $page++) {
                $entries = $this->entries($company, $ask, $page);

                foreach (array_filter($entries, static fn (array $one): bool => in_array($company->id.':'.$one['key'], $mine, true)) as $one) {
                    $stand[$company->id.':'.$one['key']] = new AtSource(AtSource::markOf($one['title'], $one['state']), ($one['title'] ?? $one['what'])['en'], null, $one['on'], self::costs($one, $ask), $one['href']);
                }

                if ($entries === []) {
                    break;
                }
            }
        }

        return $stand;
    }

    /** @return list<array<string, mixed>> what this reader may see of it */
    private function entries(LegalEntity $company, SourceAsk $ask, int $page = 1): array
    {
        return CompanyAuthority::holdsForEntity($ask->acting->user, Permissions::LEGAL_VIEW, (int) $company->id)
            ? array_values(array_filter($this->memory->of($company, $ask->acting->user, self::WHAT, page: $page, perPage: self::LATELY)['entries'], static fn (array $one): bool => ! $one['withheld'] && ! $one['masked']))
            : [];
    }

    /**
     * The words of a letter, a paper or a decision may name people. A reader who may not know them has seen that
     * these do not; of a reader who may, it is not known, and whatever they make of it costs that permission too.
     *
     * @param  array<string, mixed>  $one
     * @return list<string>
     */
    private static function costs(array $one, SourceAsk $ask): array
    {
        return $one['kind'] !== MemoryStore::FILING && $ask->acting->user->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES)
            ? [Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES] : [Permissions::LEGAL_VIEW];
    }

    /** @param  array<string, mixed>  $one */
    private static function said(array $one, string $language): string
    {
        return implode(': ', array_filter([$one['what'][$language], $one['title'][$language] ?? null]));
    }
}
