<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Due;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Modules\ComplianceModule;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Records\RecordKindRegistry;
use App\Domain\Support\Figures;
use App\Domain\Support\PeriodName;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/**
 * Which of the dates in {@see DueItems} are worth an alert today.
 *
 * Not one a day. A licence ninety days from its end would otherwise be said ninety times, and a
 * reader learns to swipe the kind away. It is said as each step below is reached, then once a week
 * for a month after the day has passed. The due list goes on showing it for as long as it is open.
 */
final readonly class DueNotices
{
    /** Days before a date. The reader's own setting decides from which of them they hear. */
    public const STEPS = [90, 60, 30, 14, 7, 3, 1, 0];

    private const WEEKS_LATE = 4;

    public function __construct(
        private LegalEntityContext $context,
        private DueItems $items,
        private CapabilityStates $parts,
    ) {}

    /** @return list<DueNotice> */
    public function worthSaying(CarbonImmutable $now): array
    {
        // The schedule asks, and it is nobody: under the scope there would be no entity and no alert.
        return $this->context->runUnscoped(function () use ($now): array {
            $notices = [];

            foreach (LegalEntity::query()->registered()->live()->orderBy('id')->get() as $entity) {
                // A register is kept on one of two pages, and is silent while its page is off.
                $on = array_filter(ComplianceModule::WORKSPACES, fn (string $page): bool => $this->parts->isOn($page, (int) $entity->id));

                foreach ($on === [] ? [] : $this->items->of($entity, self::STEPS[0], $now)['items'] as $item) {
                    $step = array_intersect(ComplianceModuleRegistry::get($item->module)->workspaces, $on) === [] ? null : self::stepOf($item);

                    if ($step !== null) {
                        $notices[] = $this->noticeOf((int) $entity->id, $item, $step);
                    }
                }
            }

            return $notices;
        });
    }

    private static function stepOf(DueItem $item): ?string
    {
        if (str_ends_with($item->key, ':retain_until')) {
            // Data that is erased on its last day by itself is news on the list and not an alarm.
            return null;
        }

        if ($item->subject === DueItem::LEGAL_CASE) {
            // The calendar announces the dates of a case. It is on this list for whoever reads it.
            return null;
        }

        if ($item->daysLeft < 0) {
            $week = intdiv(-$item->daysLeft - 1, 7);

            return $week < self::WEEKS_LATE ? 'late'.$week : null;
        }

        return (string) min(array_filter(self::STEPS, static fn (int $step): bool => $step >= $item->daysLeft));
    }

    private function noticeOf(int $entityId, DueItem $item, string $step): DueNotice
    {
        [$what, $whatAr] = self::register($item);
        $module = ComplianceModuleRegistry::get($item->module);

        return new DueNotice(
            key: "compliance_due:{$item->key}:{$item->dueOn}:{$step}",
            legalEntityId: $entityId,
            item: $item,
            title: $what.': '.self::left($item->daysLeft),
            titleAr: $whatAr.': '.self::leftAr($item->daysLeft),
            body: $item->event.': '.PeriodName::day($item->dueOn, 'en').'.',
            bodyAr: $item->eventAr.': '.PeriodName::day($item->dueOn, 'ar').'.',
            link: DueItem::page($item->module, $item->subject, $item->subjectId)."?entity={$entityId}",
            requires: $module->permission === Permissions::LEGAL_VIEW ? null : $module->permission,
        );
    }

    /** @return array{0: string, 1: string} The register it is in, never the entry's own name. */
    private static function register(DueItem $item): array
    {
        $kind = $item->kind === null ? null : RecordKindRegistry::get($item->kind);

        return match (true) {
            $kind !== null => [$kind->label, $kind->labelAr],
            $item->subject === DueItem::REQUIREMENT => ['Compliance requirement', 'متطلب امتثال'],
            $item->subject === DueItem::CONTROL_TEST => ['Internal control', 'ضابط داخلي'],
            $item->subject === DueItem::CONTROL_EXCEPTION => ['Failed control test', 'إخفاق في اختبار ضابط'],
            default => ['Compliance workflow', 'مسار عمل للامتثال'],
        };
    }

    private static function left(int $days): string
    {
        return match (true) {
            $days < -1 => Figures::inline((string) -$days).' days late',
            $days === -1 => '1 day late',
            $days === 0 => 'today',
            $days === 1 => 'tomorrow',
            default => Figures::inline((string) $days).' days left',
        };
    }

    private static function leftAr(int $days): string
    {
        return match (true) {
            $days < 0 => 'متأخر '.self::daysAr(-$days),
            $days === 0 => 'اليوم',
            $days === 1 => 'غداً',
            default => 'متبقٍ '.self::daysAr($days),
        };
    }

    /** Arabic counts one, two, a few and many days in four different words. */
    private static function daysAr(int $days): string
    {
        $few = in_array($days % 100, range(3, 10), true);

        return match (true) {
            $days === 1 => 'يوماً واحداً',
            $days === 2 => 'يومين',
            $few => Figures::inline((string) $days).' أيام',
            default => Figures::inline((string) $days).' يوماً',
        };
    }
}
