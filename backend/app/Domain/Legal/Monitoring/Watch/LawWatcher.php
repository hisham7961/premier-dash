<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\Monitoring\UncomparedTexts;
use App\Domain\Legal\Obligations\EntityVerdict;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\LegalChangeImpact;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceChange;

/**
 * Whether the law this entity is under has moved since it was last looked at.
 *
 * Different things, kept apart: a rule somebody approved now governs, a text somebody has still to
 * read has changed, and a rule that governs rests on a text nobody compared with the original. The
 * last two move nothing by themselves.
 */
final class LawWatcher implements Watcher
{
    public const IN_FORCE = 'a_rule_came_into_force';

    public const TEXT_CHANGED = 'a_text_it_is_under_has_changed';

    public const UNCOMPARED = 'a_rule_rests_on_a_text_nobody_compared';

    public function __construct(private readonly RulesInForce $rules) {}

    public function subject(): string
    {
        return MonitoringSubjects::REGULATORY_CHANGES;
    }

    public function look(Look $at): Sightings
    {
        $changes = LegalChangeImpact::query()
            ->where('legal_entity_id', $at->entityId())
            ->whereIn('legal_source_change_id', LegalSourceChange::query()->where('state', LegalSourceChange::OPEN)->select('id'))
            ->orderBy('legal_source_change_id')
            ->pluck('legal_source_change_id')
            ->all();

        return (new Sightings)
            ->saw(new Sighting(
                self::IN_FORCE,
                Sighting::records('legal_rule_version', $this->newlyInForce($at)),
                link: '/legal/sources',
                lasts: false,
            ))
            ->saw(new Sighting(
                self::TEXT_CHANGED,
                Sighting::records('legal_source_change', $changes),
                link: count($changes) === 1 ? RecordPage::PAGES[LegalSourceChange::class].$changes[0] : '/legal/sources',
            ))
            ->saw(new Sighting(
                self::UNCOMPARED,
                Sighting::records('legal_rule_version', $this->onUncomparedTexts($at)),
                link: '/legal/sources',
            ));
    }

    /** @return list<int> the rules this entity may be under that decide on such a text today */
    private function onUncomparedTexts(Look $at): array
    {
        $places = EntityJurisdictions::idsOn($at->entity, $at->today);

        return array_values(UncomparedTexts::rules()
            ->whereHas('packVersion.pack', static fn ($pack) => $pack->whereIn('jurisdiction_id', $places))
            ->orderBy('id')
            ->get()
            ->filter(fn (LegalRuleVersion $version): bool => $this->mayConcern($at, $version))
            ->map(static fn (LegalRuleVersion $version): int => (int) $version->id)
            ->all());
    }

    /**
     * What governs today and did not when this was last looked at.
     *
     * The earlier answer is asked as it would have been given then, so that a rule approved this
     * morning with a first day in the past is seen as new, and one whose first day has come is too.
     *
     * @return list<int>
     */
    private function newlyInForce(Look $at): array
    {
        $before = $at->lastLookedAt?->toDateString() ?? $at->from;
        $new = [];

        foreach (EntityJurisdictions::idsOn($at->entity, $at->today) as $jurisdiction) {
            $then = array_map(
                static fn (array $row): int => (int) $row[1]->id,
                $this->rules->governingOn($jurisdiction, $before, RuleOutcome::KINDS, null, $at->lastLookedAt)['governing'],
            );

            foreach ($this->rules->governingOn($jurisdiction, $at->today, RuleOutcome::KINDS)['governing'] as [, $version]) {
                if (! in_array((int) $version->id, $then, true) && $this->mayConcern($at, $version)) {
                    $new[(int) $version->id] = (int) $version->id;
                }
            }
        }

        return array_values($new);
    }

    /** Left out only when its own condition says it is not about this entity. Unknown is kept. */
    private function mayConcern(Look $at, LegalRuleVersion $version): bool
    {
        return ! EntityVerdict::of($at->entity, $version, $at->today)->isNo();
    }
}
