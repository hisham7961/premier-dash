<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Discovery\TellsOfTheLaw;
use App\Domain\Strategy\Center\Changes;
use App\Domain\Strategy\Center\Turns;
use App\Domain\Strategy\Contracts\Change;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalSourceChange;
use Carbon\CarbonImmutable;

/**
 * Hands a change of the law to the center: a text that reads otherwise to each company it was found to concern, and
 * other rules in force to every company the center works for, since which of them has a plan or an idea in that
 * country is known to the center alone. With it go the countries it is about, and what rests on another one stays.
 */
final readonly class LawIsToldToTheCenter implements TellsOfTheLaw
{
    public function __construct(private Changes $changes, private LegalEntityContext $entities, private Turns $turns) {}

    public function reads(LegalSourceChange $change, array $companies): void
    {
        $place = $change->source?->jurisdiction;
        $about = $place === null ? [] : self::countries($place);

        foreach ($companies as $id) {
            $company = $this->entities->runOnly((int) $id, static fn (): ?LegalEntity => LegalEntity::query()->find($id));

            if ($company !== null) {
                $this->changes->tell($company, new Change(Change::LAW, CarbonImmutable::parse($change->detected_at), 'source_change', (int) $change->id, $about));
            }
        }
    }

    public function stands(Jurisdiction $place): void
    {
        $about = self::countries($place);

        // Rules of a place that is in no country anybody can name rest under nothing here.
        if ($about === []) {
            return;
        }

        foreach ($this->turns->companies() as $company) {
            $this->changes->tell($company, new Change(Change::LAW, CarbonImmutable::now(), 'jurisdictions', (int) $place->id, $about));
        }
    }

    /** @return list<string> the country it is in or, for a bloc, every country inside it */
    private static function countries(Jurisdiction $place): array
    {
        $above = array_find($place->lineage(), static fn (Jurisdiction $one): bool => $one->country_code !== null);
        $codes = $above === null ? Jurisdiction::query()->whereKey(Jurisdiction::idsWithin((int) $place->id))->whereNotNull('country_code')->distinct()->pluck('country_code')->all() : [$above->country_code];

        return array_values(array_map(static fn (string $code): string => Change::IN_COUNTRY.strtoupper($code), $codes));
    }
}
