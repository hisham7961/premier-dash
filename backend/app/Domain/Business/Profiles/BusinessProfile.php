<?php

declare(strict_types=1);

namespace App\Domain\Business\Profiles;

use App\Domain\Intelligence\MetricRegistry;
use App\Models\Company;
use App\Models\CompanyBusinessActivity;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * What kind of business the companies in scope are, and what that makes relevant — V3 §15.
 *
 * Resolved for a set of companies rather than for one, because every figure in Premier is asked
 * of a scope: one company, several, or all of them. A scope spanning a pharmacy chain and a
 * consultancy is relevant to the union of both, which is the only answer that does not hide one
 * of them from its own owner.
 *
 * ## Narrowing, and only narrowing
 *
 * `metricIds()` and friends take what the caller already has — permitted metrics, available
 * dimensions — and return a subset. There is no path through this class that adds an id its
 * caller did not already hold. That is the whole of §15's "must not change accounting facts" and
 * §58's "never invent unsupported Odoo capabilities" as far as this layer is concerned: a profile
 * is a filter, and a filter cannot conjure.
 *
 * ## The empty profile
 *
 * A company with no activities enabled is **not** a company for which nothing is relevant. It is a
 * company nobody has classified, and the honest answer for it is everything — which is exactly
 * what every install showed before this existed. `isConfigured()` is how a caller tells the two
 * apart, and `filtersAnything()` says whether filtering would change what the caller already has.
 *
 * ## Relevance is not permission
 *
 * Nothing here is a security boundary. A reader who asks for a figure outside their company's
 * profile is answered, and told it was outside — because a saved report built in March must not
 * silently stop working in April because the owner reclassified the business, and because the
 * boundary is `Permissions` and `CompanyContext`, which this does not touch.
 */
final class BusinessProfile
{
    /**
     * @param  list<string>  $activities  Enabled activity keys, in registry order.
     * @param  list<int>  $companyIds  The companies this profile was resolved for.
     * @param  list<int>  $unconfirmedCompanyIds  Those whose profile no person has confirmed.
     */
    private function __construct(
        public readonly array $activities,
        public readonly array $companyIds,
        public readonly array $unconfirmedCompanyIds,
    ) {}

    /**
     * The profile of a set of companies: the union of what each of them does.
     *
     * @param  list<int>  $companyIds
     */
    public static function forCompanies(array $companyIds): self
    {
        $companyIds = array_values(array_unique(array_map('intval', $companyIds)));

        if ($companyIds === []) {
            return new self([], [], []);
        }

        $enabled = CompanyBusinessActivity::query()
            ->whereIn('company_id', $companyIds)
            ->pluck('activity')
            ->unique()
            ->all();

        // Registry order, not insertion order: the list is shown to people, and "retail,
        // trading" reads as though one came first for a reason.
        $activities = array_values(array_filter(
            ActivityRegistry::keys(),
            static fn (string $key): bool => in_array($key, $enabled, true),
        ));

        $unconfirmed = Company::query()
            ->withoutGlobalScopes()
            ->whereIn('id', $companyIds)
            ->whereNull('profile_confirmed_at')
            ->orderBy('id')
            ->pluck('id')
            ->map(intval(...))
            ->values()
            ->all();

        return new self($activities, $companyIds, $unconfirmed);
    }

    /** The profile of one company. */
    public static function for(Company $company): self
    {
        return self::forCompanies([$company->id]);
    }

    /** Whether anyone has said what kind of business these companies are. */
    public function isConfigured(): bool
    {
        return $this->activities !== [];
    }

    /** Whether a person has confirmed the profile of every company in scope — §15. */
    public function isConfirmed(): bool
    {
        return $this->companyIds !== [] && $this->unconfirmedCompanyIds === [];
    }

    /** More than one kind of business: §15's ninth profile, as a description rather than a module. */
    public function isMixed(): bool
    {
        return count($this->activities) > 1;
    }

    /** @return Collection<int, BusinessActivity> */
    public function enabled(): Collection
    {
        return collect($this->activities)
            ->map(static fn (string $key): ?BusinessActivity => ActivityRegistry::get($key))
            ->filter()
            ->values();
    }

    /**
     * The union of one declared list across every enabled activity.
     *
     * @return list<string>
     */
    private function union(string $field): array
    {
        $all = [];

        foreach ($this->enabled() as $activity) {
            foreach ($activity->{$field} as $value) {
                $all[$value] = true;
            }
        }

        return array_keys($all);
    }

    /** @return list<string> */
    public function metricGroups(): array
    {
        return $this->union('metricGroups');
    }

    /** @return list<string> */
    public function sections(): array
    {
        return $this->union('sections');
    }

    /** @return list<string> */
    public function dimensionIds(): array
    {
        return $this->union('dimensions');
    }

    /** @return list<string> */
    public function forecastMetricIds(): array
    {
        return $this->union('forecastMetrics');
    }

    /**
     * AI specialists, most relevant first.
     *
     * Ordered by how often the enabled activities ask for each, then by the order the registry
     * lists them, so a company that is both wholesale and services reaches for the specialists
     * both agree on before the ones only one of them wants.
     *
     * @return list<string>
     */
    public function agentPriority(): array
    {
        $score = [];
        $firstSeen = [];
        $seen = 0;

        foreach ($this->enabled() as $activity) {
            foreach ($activity->agents as $position => $agent) {
                // Earlier in an activity's own list counts for more than later in it.
                $score[$agent] = ($score[$agent] ?? 0) + max(1, 10 - $position);
                $firstSeen[$agent] ??= $seen++;
            }
        }

        uksort($score, static function (string $a, string $b) use ($score, $firstSeen): int {
            return [$score[$b], $firstSeen[$a]] <=> [$score[$a], $firstSeen[$b]];
        });

        return array_keys($score);
    }

    /**
     * What this business calls things, in one language.
     *
     * Later activities do not overwrite earlier ones: a company that is both retail and services
     * keeps "Sale" rather than flipping to "Engagement" because of registry order. Where two
     * enabled activities disagree about a word, the first in registry order keeps it, and
     * `disputedTerms()` says which words those were so an interface can simply not rename them.
     *
     * @return array<string, string>
     */
    public function terminology(string $locale = 'en'): array
    {
        $field = $locale === 'ar' ? 'terminologyAr' : 'terminology';
        $terms = [];

        foreach ($this->enabled() as $activity) {
            foreach ($activity->{$field} as $key => $word) {
                $terms[$key] ??= $word;
            }
        }

        return $terms;
    }

    /**
     * Words the enabled activities do not agree on.
     *
     * @return list<string>
     */
    public function disputedTerms(): array
    {
        $byKey = [];

        foreach ($this->enabled() as $activity) {
            foreach ($activity->terminology as $key => $word) {
                $byKey[$key][$word] = true;
            }
        }

        return array_keys(array_filter($byKey, static fn (array $words): bool => count($words) > 1));
    }

    /**
     * Narrow a list of metric ids to the ones this profile finds relevant.
     *
     * Takes ids the caller already holds and returns a subset, in the caller's own order. An
     * unconfigured profile returns them untouched: nobody has said what this business is, so
     * nothing has been said about what is irrelevant to it.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    public function metricIds(array $ids): array
    {
        if (! $this->isConfigured()) {
            return $ids;
        }

        $groups = $this->metricGroups();

        return array_values(array_filter($ids, static function (string $id) use ($groups): bool {
            $metric = MetricRegistry::all()[$id] ?? null;

            return $metric !== null && in_array($metric->group, $groups, true);
        }));
    }

    /**
     * Whether narrowing would actually remove anything from this list.
     *
     * @param  list<string>  $ids
     */
    public function filtersAnything(array $ids): bool
    {
        return count($this->metricIds($ids)) < count($ids);
    }

    /**
     * What to tell a reader about the profile behind what they are looking at.
     *
     * @return array<string, mixed>
     */
    public function describe(): array
    {
        $kind = match (true) {
            ! $this->isConfigured() => 'unclassified',
            $this->isMixed() => ActivityRegistry::MIXED_PRESET,
            default => $this->activities[0],
        };

        return [
            'activities' => $this->activities,
            'kind' => $kind,
            'configured' => $this->isConfigured(),
            'confirmed' => $this->isConfirmed(),
            'unconfirmed_company_ids' => $this->unconfirmedCompanyIds,
            'mixed' => $this->isMixed(),
            'metric_groups' => $this->metricGroups(),
            'sections' => $this->sections(),
            'dimensions' => $this->dimensionIds(),
            'forecast_metrics' => $this->forecastMetricIds(),
            'agent_priority' => $this->agentPriority(),
            'terminology' => $this->terminology(),
            'terminology_ar' => $this->terminology('ar'),
            'disputed_terms' => $this->disputedTerms(),
            'message' => match ($kind) {
                'unclassified' => 'No one has said what kind of business this is, so everything is shown.',
                ActivityRegistry::MIXED_PRESET => 'Several kinds of business, so everything relevant to any of them is shown.',
                default => ActivityRegistry::get($kind)?->label ?? $kind,
            },
            'message_ar' => match ($kind) {
                'unclassified' => 'لم يحدد أحد نوع هذا النشاط، لذا يُعرض كل شيء.',
                ActivityRegistry::MIXED_PRESET => 'عدة أنواع من النشاط، لذا يُعرض كل ما يخص أيًّا منها.',
                default => ActivityRegistry::get($kind)?->labelAr ?? $kind,
            },
        ];
    }

    /**
     * Set a company's activities. The owner's answer, and a confirmation of it — §15.
     *
     * @param  list<string>  $activities
     * @return list<string> what is enabled afterwards, in registry order
     */
    public static function set(Company $company, array $activities, ?User $by): array
    {
        $wanted = array_values(array_filter(
            ActivityRegistry::keys(),
            static fn (string $key): bool => in_array($key, $activities, true),
        ));

        CompanyBusinessActivity::query()
            ->where('company_id', $company->id)
            ->whereNotIn('activity', $wanted === [] ? ['__none__'] : $wanted)
            ->delete();

        foreach ($wanted as $activity) {
            CompanyBusinessActivity::query()->firstOrCreate(
                ['company_id' => $company->id, 'activity' => $activity],
                ['enabled_by' => $by?->id],
            );
        }

        // Saying "this is a trading company" IS the confirmation §15 asks for. Clearing the
        // activities clears it too: a company with nothing enabled has not been classified, and
        // recording that as confirmed would stop the wizard ever asking again.
        $company->forceFill([
            'profile_confirmed_at' => $wanted === [] ? null : now(),
            'profile_confirmed_by' => $wanted === [] ? null : $by?->id,
        ])->save();

        return $wanted;
    }
}
