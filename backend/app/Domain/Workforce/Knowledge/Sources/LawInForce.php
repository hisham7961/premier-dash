<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge\Sources;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Strategy\Standing;
use App\Domain\Workforce\Knowledge\AtSource;
use App\Domain\Workforce\Knowledge\Known;
use App\Domain\Workforce\Knowledge\Source;
use App\Domain\Workforce\Knowledge\SourceAsk;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;

/** The approved rules that govern a company today. What nobody can settle is not told as a rule. */
final readonly class LawInForce implements Source
{
    public function __construct(private RulesInForce $rules, private EntityJurisdictions $places, private EntityClock $clock) {}

    public function key(): string
    {
        return 'rule';
    }

    public function find(SourceAsk $ask): array
    {
        $found = [];

        foreach ($ask->companies as $company) {
            foreach ($this->governing($company, $ask) as [$rule, $version]) {
                $met = $ask->meets($rule->title, $rule->title_ar, str_replace('_', ' ', $rule->kind));

                if ($met > 0) {
                    $found[] = [$met, new Known('company', $rule->title, ['kind' => $this->key(), 'id' => $company->id.':'.$rule->key, 'title' => $rule->title], Standing::VERIFIED_INTERNAL, $version->effective_from?->toDateString(), [Permissions::LEGAL_VIEW],
                        key: 'rule:'.$company->id.':'.$rule->key, about: $rule->title, aboutAr: $rule->title_ar, textAr: $rule->title_ar, until: $version->effective_to?->toDateString(), companyId: (int) $company->id, link: RecordPage::about($version))];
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

            foreach ($mine === [] ? [] : $this->governing($company, $ask) as [$rule, $version]) {
                if (in_array($company->id.':'.$rule->key, $mine, true)) {
                    $stand[$company->id.':'.$rule->key] = new AtSource(AtSource::markOf((int) $version->id), $rule->title, $version->version_label, $version->effective_from?->toDateString(), [Permissions::LEGAL_VIEW], '/legal/rules/versions/'.$version->id);
                }
            }
        }

        return $stand;
    }

    /** @return list<array{0: LegalRule, 1: LegalRuleVersion}> */
    private function governing(LegalEntity $company, SourceAsk $ask): array
    {
        if (! CompanyAuthority::holdsForEntity($ask->acting->user, Permissions::LEGAL_VIEW, (int) $company->id)) {
            return [];
        }

        $today = $this->clock->today($company)->toDateString();
        $places = $this->places->idsOn($company, $today);

        return $places === [] ? [] : $this->rules->governingOn($places, $today, LegalRule::KINDS)['governing'];
    }
}
