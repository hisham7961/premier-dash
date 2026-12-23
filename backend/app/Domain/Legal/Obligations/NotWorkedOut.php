<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Legal\Rules\RuleWords;
use App\Models\CountryPack;
use App\Models\LegalRule;
use Illuminate\Contracts\Database\Eloquent\Builder;

/**
 * What a pass over one entity could not work out: which rule it stopped at, and why.
 *
 * Kept with the pass. One that put nine rules and could not put the tenth must not read like one that
 * put ten.
 */
final class NotWorkedOut
{
    /** A long list of broken rules is one thing to repair, and the first of them show it. */
    private const MOST = 100;

    /** What was filed stands as it was filed. That is a decision and not something missed. */
    private const NOT_A_GAP = 'already_filed';

    /** A rule asks about selling into a place, and the books do not show for certain whether the entity does. */
    public const WHERE_IT_SELLS = 'where_it_sells_is_not_fully_known';

    /** Somebody switched the place off, or one it lies in, so its rules are put to nobody. */
    public const SWITCHED_OFF = 'the_place_is_switched_off';

    /**
     * @param  array<string, mixed>  $summary  what {@see ObligationEngine::evaluateEntity()} answered
     * @return list<array{why: string, company_id: null, rule_id: int|null}>
     */
    public static function in(array $summary): array
    {
        $stopped = array_filter(
            [...$summary['declined'], ...$summary['incomplete']],
            static fn (array $one): bool => self::codeOf($one['reason']) !== self::NOT_A_GAP,
        );
        $rules = self::named($stopped);
        $gaps = [];

        foreach (array_slice($stopped, 0, self::MOST) as $one) {
            $gap = [
                'why' => self::codeOf($one['reason']),
                'company_id' => null,
                'rule_id' => $rules[$one['jurisdiction_id'].':'.$one['rule']] ?? null,
            ];

            if (! in_array($gap, $gaps, true)) {
                $gaps[] = $gap;
            }
        }

        return $gaps;
    }

    /** @return array{code: string, en: string, ar: string} */
    public static function say(string $why, ?LegalRule $rule): array
    {
        $key = 'not_worked_out.'.$why;

        // A reason that came with a later release than its words is still a gap, and says so.
        if (__('legal_rules.'.$key, locale: 'en') === 'legal_rules.'.$key) {
            $key = 'not_worked_out.other';
        }

        return ['code' => $why, ...RuleWords::saying($key, ['rule' => [
            'en' => $rule instanceof LegalRule ? (string) $rule->title : RuleWords::say('not_worked_out.a_rule')['en'],
            'ar' => $rule instanceof LegalRule ? (string) ($rule->title_ar ?? $rule->title) : RuleWords::say('not_worked_out.a_rule')['ar'],
        ]])];
    }

    /** Some reasons carry what they are about behind a colon. */
    private static function codeOf(string $reason): string
    {
        return explode(':', $reason, 2)[0];
    }

    /**
     * @param  array<int, array<string, mixed>>  $stopped
     * @return array<string, int> each rule by its place and its key
     */
    private static function named(array $stopped): array
    {
        if ($stopped === []) {
            return [];
        }

        return LegalRule::query()
            ->whereIn('key', array_unique(array_column($stopped, 'rule')))
            ->whereHas('pack', static fn (Builder $pack): Builder => $pack->where('test_only', false)->whereIn('jurisdiction_id', array_unique(array_column($stopped, 'jurisdiction_id'))))
            ->with('pack:id,jurisdiction_id')
            ->orderBy('id')
            ->get(['id', 'key', 'country_pack_id'])
            ->mapWithKeys(static fn (LegalRule $rule): array => [
                ($rule->pack instanceof CountryPack ? (int) $rule->pack->jurisdiction_id : 0).':'.$rule->key => (int) $rule->id,
            ])
            ->all();
    }
}
