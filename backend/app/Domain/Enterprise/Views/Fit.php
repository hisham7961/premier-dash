<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views;

use App\Domain\Business\Profiles\BusinessProfile;
use App\Domain\Legal\EntityBooks;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\LegalEntity;

/**
 * Whether a view makes sense for the kind of business these companies do.
 *
 * It decides what is offered first and never what may be seen: whoever asks for a view that does not fit is answered.
 * Of a company whose business nobody has told, everything fits, since nothing is known that would speak against it.
 */
final class Fit
{
    /** @var array<string, list<string>|null> */
    private array $known = [];

    public function __construct(private readonly CompanyKnowledge $knowledge) {}

    /** @param  non-empty-list<int>  $companies */
    public function fits(ViewDefinition $view, array $companies): bool
    {
        if ($view->fits === []) {
            return true;
        }

        $does = $this->activitiesOf($companies);

        return $does === null || array_intersect($view->fits, $does) !== [];
    }

    /**
     * What they do, by the keys of `ActivityRegistry`: as the profile of their books says, and as the company wrote it
     * down itself.
     *
     * @param  non-empty-list<int>  $companies
     * @return list<string>|null null as soon as one of them has told nothing
     */
    public function activitiesOf(array $companies): ?array
    {
        return $this->known[implode(',', $companies)] ??= (function () use ($companies): ?array {
            $all = [];

            foreach (LegalEntity::query()->whereKey($companies)->orderBy('id')->get() as $one) {
                $books = EntityBooks::verifiedCompanies($one);
                $does = [
                    ...($books === [] ? [] : BusinessProfile::forCompanies($books)->enabled()->map(static fn (object $activity): string => $activity->key)->values()->all()),
                    ...array_values(array_filter(array_map(static fn (object $said): mixed => is_array($said->value) ? $said->value['code'] ?? null : null, $this->knowledge->of($one)->activities()), is_string(...))),
                ];

                if ($does === []) {
                    return null;
                }

                $all = [...$all, ...$does];
            }

            return $all === [] ? null : array_values(array_unique($all));
        })();
    }
}
