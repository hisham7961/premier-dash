<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile;

use App\Models\LegalEntity;
use App\Models\StrategyProfileVersion;

/** Who we are: the one place the rest of the center asks. */
final readonly class CompanyKnowledge
{
    /** The newest approved version, or version 0 with its gaps where nobody has approved one. */
    public function of(LegalEntity $company): Knowledge
    {
        $newest = StrategyProfileVersion::query()->where('legal_entity_id', $company->id)->orderByDesc('version')->first();

        return $newest === null ? Knowledge::none($company) : $this->read($newest, $company);
    }

    /** The version something was worked out from, as it was. */
    public function at(StrategyProfileVersion $version): Knowledge
    {
        return $this->read($version, $version->legalEntity()->firstOrFail());
    }

    private function read(StrategyProfileVersion $version, LegalEntity $company): Knowledge
    {
        $sections = array_map(
            static fn (array $statements): array => array_map(Statement::fromKept(...), $statements),
            $version->content,
        );

        return new Knowledge($company, (int) $version->id, $version->version, $version->digest, $sections);
    }
}
