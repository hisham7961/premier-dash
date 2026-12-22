<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Domain\Access\Permissions;
use App\Models\AppSetting;
use App\Models\LegalChangeImpact;
use App\Models\LegalMonitoringRun;
use App\Models\LegalSourceChange;
use App\Models\User;

/**
 * Work a look may pay for, which is none until somebody says so.
 *
 * Off is the shipped answer. Whoever switches it on is the person the money is held against, so a
 * charge made at night has a name beside it.
 */
final class PaidResearch
{
    private const SETTING = 'legal.monitoring.paid_research';

    /** How many texts one look may pay to have explained. */
    private const AT_MOST = 5;

    public function __construct(private readonly ExplainsChanges $explains) {}

    public static function isOn(): bool
    {
        return self::switchedOnBy() !== null;
    }

    /** Whoever answers for the spending, or null while it is off. */
    public static function switchedOnBy(): ?int
    {
        $setting = AppSetting::get(self::SETTING);

        return is_array($setting) && ($setting['on'] ?? false) === true && is_int($setting['by'] ?? null)
            ? $setting['by']
            : null;
    }

    /** Whether this person may still answer for it: a permission taken away stops the spending too. */
    public static function mayAnswerFor(User $person): bool
    {
        return $person->is_active && $person->hasPermission(Permissions::LEGAL_MANAGE_SETTINGS);
    }

    public static function turn(bool $on, int $by): void
    {
        AppSetting::set(self::SETTING, ['on' => $on, 'by' => $by], 'legal', false, $by);
    }

    /** What was spent on during this look, or why nothing was. */
    public function during(Look $at): string
    {
        if (! self::isOn()) {
            return LegalMonitoringRun::RESEARCH_OFF;
        }

        $waiting = LegalSourceChange::query()
            ->whereIn('id', LegalChangeImpact::query()->where('legal_entity_id', $at->entityId())->select('legal_source_change_id'))
            ->where('state', LegalSourceChange::OPEN)
            ->whereNull('read_at')
            ->whereDoesntHave('suggestion')
            ->orderBy('id')
            ->limit(self::AT_MOST)
            ->get();

        $went = LegalMonitoringRun::RESEARCH_NOT_NEEDED;

        foreach ($waiting as $change) {
            $one = $this->explains->suggest($change);

            // The ceiling and an unreachable model are both true of the next one as well.
            if (in_array($one, [LegalMonitoringRun::RESEARCH_AT_THE_CEILING, LegalMonitoringRun::RESEARCH_UNAVAILABLE], true)) {
                return $one;
            }

            $went = $one === LegalMonitoringRun::RESEARCH_DONE ? $one : $went;
        }

        return $went;
    }
}
