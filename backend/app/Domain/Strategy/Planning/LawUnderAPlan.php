<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Strategy\Center\InsideOneCompany;
use App\Domain\Strategy\Ports\LegalReference;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyInitiative;
use App\Models\StrategyPlanVersion;

/**
 * The law in the places a plan is about. It is read in the compliance center each time and never kept here: a
 * version holds only a mark that says whether it is the same law it was written against.
 */
final readonly class LawUnderAPlan
{
    public function __construct(private ReadsTheLaw $law, private InsideOneCompany $inside) {}

    /** @return list<string> the countries a plan is about, by its frame and by its work */
    public static function places(StrategyPlanVersion $version): array
    {
        $places = [...($version->countries ?? []), ...$version->initiatives()->whateverItNeeds()->whereNotNull('country')->get()->map(static fn (StrategyInitiative $one): string => $one->country)->all()];
        sort($places);

        return array_values(array_unique($places));
    }

    /** @return array<string, LegalStanding> as whoever is asking may read it, by country */
    public function under(Knowledge $who, StrategyPlanVersion $version): array
    {
        $told = [];

        foreach (self::places($version) as $country) {
            $told[$country] = $this->law->standing($who->company, $country);
        }

        return $told;
    }

    /** @return array<string, string> a mark for each country, read as nobody so that it is the same whoever hands the plan in */
    public function marks(Knowledge $who, StrategyPlanVersion $version): array
    {
        return array_filter(array_map(self::mark(...), $this->asNobody($who, $version)));
    }

    /** @return array<string, LegalStanding> what stands in the way or not, whoever may read why */
    public function asNobody(Knowledge $who, StrategyPlanVersion $version): array
    {
        return $this->inside->run($who->company, fn (): array => $this->under($who, $version));
    }

    public static function mark(LegalStanding $law): ?string
    {
        return in_array($law->state, [LegalStanding::NOT_PERMITTED, LegalStanding::OFF], true) ? null
            : hash('sha256', json_encode([$law->state, $law->blockers, $law->conditions, array_map(static fn (LegalReference $one): array => [$one->type, $one->id, $one->version], $law->references)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }
}
