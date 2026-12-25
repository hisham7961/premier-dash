<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Ways;

use App\Domain\Legal\Fetch\Search\SourceSearches;
use App\Domain\Workforce\Costs\Amounts;
use App\Domain\Workforce\Skills\Part;
use App\Domain\Workforce\Skills\Reading;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Skills\Words;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;

/**
 * Asks where the law of a place on a subject is published, through the search of the legal center with its budget. What
 * it finds are addresses for a person to review; nothing of it is law here before that.
 */
final readonly class LooksForTheLaw implements CostsSomething, Way
{
    public function takes(): array
    {
        return ['place' => ['type' => 'string', 'pattern' => '^[A-Z]{2}(-[A-Z0-9]{1,3})?$'], 'topic' => Fields::oneOf(CountryPack::TOPICS)];
    }

    public function requires(): array
    {
        return ['place', 'topic'];
    }

    public function gives(): array
    {
        return ['figures' => [], 'tables' => []];
    }

    public function named(): string
    {
        return 'law sources';
    }

    public function atMost(): Amounts
    {
        return new Amounts(null, null, 0, 0, 1);
    }

    public function take(SkillCall $call, Reading $reading): int
    {
        $part = new Part(LegalEntity::query()->whereKey($call->for->office->companyIds())->orderBy('id')->firstOrFail());
        $place = Jurisdiction::query()->where('code', $call->input['place'])->first();

        if ($place === null) {
            $reading->without($part, SkillResult::NEEDS_INPUT, 'place_not_known');

            return 1;
        }

        // Of the platform and not of a company: which law is looked for says nothing of who asked.
        [$search, $problems] = app(SourceSearches::class)->ask($place, $call->input['topic'], null, $call->for->user);

        if ($search === null) {
            foreach ($problems as $problem) {
                $reading->unknown('desk:'.$problem);
            }

            $reading->without($part, SkillResult::REFUSED, 'the_desk_refused');

            return 1;
        }

        $reading->made('legal_source_search', (int) $search->id);
        $reading->source('legal_source_search', (int) $search->id, null, now()->toDateString());
        $reading->finding('study.begun', Words::both('findings.law_search_began'), 'informational', $part);

        return 1;
    }
}
