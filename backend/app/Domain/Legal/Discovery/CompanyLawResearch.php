<?php

declare(strict_types=1);

namespace App\Domain\Legal\Discovery;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Models\LegalDiscovery;
use App\Models\LegalEntity;
use App\Models\LegalResearchErrand;
use App\Models\LegalResearchPreference;
use App\Models\LegalSourceSearch;
use App\Models\User;

/** What one company wants looked for in the law, and what was looked for on its account. */
final readonly class CompanyLawResearch
{
    public const CHANGED = 'legal.law_research.preferences_changed';

    public const SAID = ['is_on', 'may_pay', 'topics', 'languages', 'left_out_places'];

    public function __construct(private LegalEntityContext $entities, private AuditLogger $audit) {}

    /** The row of the company, or the usual where it said nothing. */
    public function of(LegalEntity $company): LegalResearchPreference
    {
        return $this->entities->runOnly((int) $company->id, static fn (): LegalResearchPreference => LegalResearchPreference::query()->with('changer')->where('legal_entity_id', $company->id)->first()
            ?? new LegalResearchPreference(['legal_entity_id' => $company->id]));
    }

    public function wants(LegalEntity $company, int $place, ?string $topic): bool
    {
        $said = $this->of($company);

        return $said->is_on && ! in_array($place, $said->left_out_places, true) && ($topic === null || $said->topics === null || in_array($topic, $said->topics, true));
    }

    /** Whether it also lets its budget pay for that. */
    public function paysFor(LegalEntity $company, int $place, string $topic): bool
    {
        return $this->wants($company, $place, $topic) && $this->of($company)->may_pay;
    }

    /** The one language it wants, or null where it named none or several and the pages are told apart as they are read. */
    public function languageOf(LegalEntity $company): ?string
    {
        $said = $this->of($company)->languages;

        return is_array($said) && count($said) === 1 ? (string) reset($said) : null;
    }

    /** @param  array<string, mixed>  $said */
    public function change(LegalEntity $company, array $said, User $by): LegalResearchPreference
    {
        $said = array_intersect_key($said, array_flip(self::SAID));

        return $this->entities->runOnly((int) $company->id, function () use ($company, $said, $by): LegalResearchPreference {
            $row = LegalResearchPreference::query()->firstOrNew(['legal_entity_id' => $company->id]);
            $before = array_intersect_key($row->toArray(), $said);
            $row->forceFill([...$said, 'updated_by' => $by->id])->save();
            $this->audit->log(self::CHANGED, $row, $before, $said, $by);

            return $row->load('changer');
        });
    }

    /** That a search is made for a company, beside the shared row that does not say it. */
    public function isFor(LegalEntity $company, LegalSourceSearch $search, ?User $by, bool $byOfficer): LegalResearchErrand
    {
        return $this->entities->runOnly((int) $company->id, static fn (): LegalResearchErrand => LegalResearchErrand::query()->create([
            'legal_entity_id' => $company->id, 'legal_source_search_id' => $search->id, 'asked_by' => $by?->id, 'by_officer' => $byOfficer, 'asked_at' => now(),
        ]));
    }

    /** What this company asked for with it, or null where it is not this company's. */
    public function errandOf(LegalDiscovery|LegalSourceSearch $work, ?int $company): ?LegalResearchErrand
    {
        return $company === null ? null : $this->entities->runOnly($company, static fn (): ?LegalResearchErrand => LegalResearchErrand::query()
            ->with(['legalEntity', 'asker'])->where(self::columnOf($work), $work->id)->first());
    }

    /** The errand it was made for, whichever company's. For what is written on the trail of that company alone. */
    public function errandBehind(LegalDiscovery|LegalSourceSearch $work): ?LegalResearchErrand
    {
        return LegalResearchErrand::query()->withoutLegalEntityScope()->with('asker')->where(self::columnOf($work), $work->id)->first();
    }

    /** @return list<int> the walks made for the company */
    public function walksOf(LegalEntity $company): array
    {
        return $this->entities->runOnly((int) $company->id, static fn (): array => LegalResearchErrand::query()->where('legal_entity_id', $company->id)
            ->whereNotNull('legal_discovery_id')->pluck('legal_discovery_id')->all());
    }

    /** Whether a company asked for it. Which one is not said. */
    public function isACompanys(LegalDiscovery|LegalSourceSearch $work): bool
    {
        return LegalResearchErrand::query()->withoutLegalEntityScope()->where(self::columnOf($work), $work->id)->exists();
    }

    private static function columnOf(LegalDiscovery|LegalSourceSearch $work): string
    {
        return $work instanceof LegalDiscovery ? 'legal_discovery_id' : 'legal_source_search_id';
    }
}
