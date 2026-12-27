<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Domain\Fabric\Authority\Origins;
use App\Domain\Strategy\Said as Words;
use App\Models\Approval;

/** Whom a company is to believe for a fact and from which day on, or what is to be expected of a dataset. */
final class AboutWhoIsBelieved implements SaysWhatIsAsked
{
    public function say(Approval $request, array $asked, Said $said): void
    {
        if (($asked['about'] ?? null) === 'authority') {
            $said->from('about', 'enterprise_trust.facts', $asked['fact'] ?? null)
                ->words('believed', ($asked['is_usual'] ?? false) === true ? self::both('enterprise_trust.the_usual') : Origins::named((int) $request->legal_entity_id, (array) ($asked['origins'] ?? [])))
                ->days('period', $asked['from'] ?? null, $asked['to'] ?? null)->typed('month_looked_at', $asked['looked_at'] ?? null);
        } else {
            $minutes = $asked['fresh_minutes'] ?? null;
            $said->from('about', 'enterprise_facts.datasets', $asked['dataset'] ?? null)->day('whole_from', $asked['whole_from'] ?? null)->typed('whole_percent', $asked['whole_percent'] ?? null)
                ->words('fresh_within', $minutes === null ? null : ['en' => trans_choice('enterprise_trust.minutes', (int) $minutes, [], 'en'), 'ar' => trans_choice('enterprise_trust.minutes', (int) $minutes, [], 'ar')])->typed('tolerance', $asked['tolerance_percent'] ?? null);
        }

        $said->typed('why', $asked['because'] ?? null)->typed('version', $asked['version'] ?? null);
    }

    /**
     * @param  array<string, scalar>  $with
     * @return array{en: string, ar: string}
     */
    private static function both(string $key, array $with = []): array
    {
        $its = Words::of($key, $with);

        return ['en' => $its->in('en'), 'ar' => $its->in('ar')];
    }
}
