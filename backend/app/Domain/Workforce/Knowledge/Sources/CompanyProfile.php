<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge\Sources;

use App\Domain\Access\Permissions;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge as Profile;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Workforce\Knowledge\AtSource;
use App\Domain\Workforce\Knowledge\Known;
use App\Domain\Workforce\Knowledge\Source;
use App\Domain\Workforce\Knowledge\SourceAsk;
use App\Models\LegalEntity;
use App\Models\User;

/** What the company says of itself: its profile in the version that was approved. */
final readonly class CompanyProfile implements Source
{
    private const LINK = '/strategy/knowledge';

    public function __construct(private CompanyKnowledge $knowledge) {}

    public function key(): string
    {
        return 'profile';
    }

    public function find(SourceAsk $ask): array
    {
        $found = [];

        foreach ($ask->companies as $company) {
            $profile = $this->readable($company, $ask->acting->user);

            foreach ($profile?->sections() ?? [] as $section => $statements) {
                $names = self::sectionNames($section);

                foreach ($statements as $one) {
                    $said = $one->saysSomething() ? self::words($section, $one) : null;
                    $met = $said === null ? 0 : $ask->meets($names['en'], $names['ar'], ...array_values($said));

                    if ($met > 0) {
                        $found[] = [$met, new Known('company', $said['en'], ['kind' => $this->key(), 'id' => $company->id.':'.$one->key, 'title' => $names['en']], $one->standing, $one->on,
                            array_values(array_unique([Permissions::STRATEGY_VIEW, ...$one->needs])), key: 'profile:'.$company->id.':'.$one->key, about: $names['en'], aboutAr: $names['ar'], textAr: $said['ar'],
                            companyId: (int) $company->id, link: self::LINK.'?entity='.$company->id)];
                    }
                }
            }
        }

        usort($found, static fn (array $a, array $b): int => $b[0] <=> $a[0]);

        return array_column(array_slice($found, 0, $ask->atMost), 1);
    }

    public function stands(SourceAsk $ask, array $ids): array
    {
        $stand = [];

        foreach ($ask->companies as $company) {
            $mine = array_filter($ids, static fn (string $id): bool => str_starts_with($id, $company->id.':'));
            $profile = $mine === [] ? null : $this->readable($company, $ask->acting->user);

            foreach ($profile?->sections() ?? [] as $section => $statements) {
                foreach ($statements as $one) {
                    if (in_array($company->id.':'.$one->key, $mine, true)) {
                        $stand[$company->id.':'.$one->key] = new AtSource(AtSource::markOf($one->value, $one->standing), self::sectionNames($section)['en'], (string) $profile->version, $one->on,
                            array_values(array_unique([Permissions::STRATEGY_VIEW, ...$one->needs])), self::LINK.'?entity='.$company->id);
                    }
                }
            }
        }

        return $stand;
    }

    private function readable(LegalEntity $company, User $reader): ?Profile
    {
        return CompaniesInReach::whyNot($reader, (int) $company->id) === null ? $this->knowledge->of($company)->without($reader) : null;
    }

    /** @return array{en: string, ar: string} */
    private static function sectionNames(string $section): array
    {
        return ['en' => (string) __('workforce_memory.sections.'.$section, locale: 'en'), 'ar' => (string) __('workforce_memory.sections.'.$section, locale: 'ar')];
    }

    /** @return array{en: string, ar: string}|null null for what has no words of its own, as a list of figures */
    private static function words(string $section, Statement $one): ?array
    {
        $value = $one->value;

        if (! is_array($value)) {
            return ['en' => (string) $value, 'ar' => (string) $value];
        }

        $text = $value['text'] ?? null;
        $amount = isset($value['amount']) ? trim($value['amount'].' '.($value['currency'] ?? '')) : null;
        $kind = $section === Section::MARKETS ? ($value['country'] ?? null) : null;
        $say = static fn (?string $name): string => trim(implode(' ', array_filter([$kind, $name, is_string($text) ? $text : null, $amount])));
        $said = ['en' => $say($one->name('en') ?? $one->name('ar')), 'ar' => $say($one->name('ar') ?? $one->name('en'))];

        return $said['en'] === '' ? null : $said;
    }
}
