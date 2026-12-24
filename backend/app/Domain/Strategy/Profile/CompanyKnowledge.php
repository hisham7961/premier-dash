<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile;

use App\Domain\Access\EntityClock;
use App\Models\LegalEntity;
use App\Models\StrategyProfileVersion;

/** Who we are: the one place the rest of the center asks. */
final readonly class CompanyKnowledge
{
    public function __construct(private PublicNow $public, private EntityClock $clock, private OffersInTheBooks $books) {}

    /**
     * The newest approved version, or version 0 with its gaps where nobody has approved one. What has ended
     * since by its own day is not told as today's.
     */
    public function of(LegalEntity $company): Knowledge
    {
        $newest = $this->asWritten($company);

        return $newest->isWritten()
            ? new Knowledge($company, $newest->versionId, $newest->version, $newest->digest, $this->books->named($company, AsOfToday::of($newest->sections(), $this->clock->today($company)->toDateString())), public: $this->public)
            : $newest;
    }

    /** The same word for word, for whoever says how the next one differs. */
    public function asWritten(LegalEntity $company): Knowledge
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

        return new Knowledge($company, (int) $version->id, $version->version, $version->digest, $sections, public: $this->public);
    }
}
