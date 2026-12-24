<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Due;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Calendar\LeadTime;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Modules\ComplianceModule;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Records\RecordKindRegistry;
use App\Domain\Support\Figures;
use App\Domain\Support\PeriodName;
use App\Models\ComplianceRecord;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/**
 * Which of the dates in {@see DueItems} are worth an alert today.
 *
 * Not one a day. A licence ninety days from its end would otherwise be said ninety times, and a
 * reader learns to swipe the kind away. It is said as each step below is reached, and asked about again
 * after its day at the pace {@see LeadTime} keeps for everything else, for as long as it is open.
 */
final readonly class DueNotices
{
    /** Days before a date. The reader's own setting decides from which of them they hear. */
    public const STEPS = LeadTime::STEPS;

    private const LATE = 'late';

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
                $on = $this->pagesOn($entity);

                foreach ($on === [] ? [] : $this->items->of($entity, self::STEPS[0], $now)['items'] as $item) {
                    $step = self::isKeptOn($item, $on) ? self::stepOf($item) : null;

                    if ($step !== null) {
                        $notices[] = $this->noticeOf((int) $entity->id, $item, $step);
                    }
                }
            }

            return $notices;
        });
    }

    /**
     * Whether a date somebody was told of is still open, still pressing, and the last that was said of it.
     *
     * The registers are asked and not the notice: a permit that was renewed since has no such date, and
     * nobody has to press a button to say so. The caller has established which entity it is held to.
     *
     * @param  array<string, mixed>  $data  what the notice carried
     */
    public function stands(LegalEntity $entity, array $data): bool
    {
        $on = $this->pagesOn($entity);

        if ($on === [] || ! in_array($data['subject'], DueItem::SUBJECTS, true)) {
            return false;
        }

        $open = $this->items->ofSeveral(
            [(int) $entity->id], LeadTime::PRESSING, subjects: [$data['subject']], zone: (new EntityClock)->zoneOf($entity)['zone'],
        )['items'];

        foreach ($open as $item) {
            $itIsThis = $item->subjectId === (int) $data['subject_id'] && $item->dueOn === $data['due_on']
                // One written before a notice said which of an entry's days it was about.
                && $item->key === ($data['date'] ?? $item->key);

            if ($itIsThis) {
                return self::isKeptOn($item, $on)
                    // Another step has been said since, and silence is asked about there.
                    && self::stepAt($item->daysLeft) === self::stepAt((int) ($data['days_remaining'] ?? $item->daysLeft));
            }
        }

        return false;
    }

    /**
     * The papers whose last day is told here, because an entry rests on the paper and ends with it.
     *
     * A contract and the document it is in end together, and nobody is to hear that twice. The entry says
     * more, so the paper is the silent one, though only where whoever may read the paper may read the entry.
     *
     * @return array<string, true> by the paper's number and the day: "17 2027-12-31"
     */
    public function papersSpokenFor(LegalEntity $entity): array
    {
        $on = $this->pagesOn($entity);
        $entries = $on === [] ? [] : ComplianceRecord::query()
            ->where('legal_entity_id', $entity->id)
            ->live()
            ->whereNotNull('legal_document_id')
            ->whereNotNull('ends_on')
            ->get();
        $papers = [];

        foreach ($entries as $entry) {
            $module = ComplianceModuleRegistry::get((string) $entry->module_key);

            if ($module?->permission === Permissions::LEGAL_VIEW && array_intersect($module->workspaces, $on) !== [] && ! $entry->awaitsConfirmation()) {
                $papers[$entry->legal_document_id.' '.$entry->ends_on->toDateString()] = true;
            }
        }

        return $papers;
    }

    /**
     * A register is kept on one of two pages, and is silent while its page is off.
     *
     * @return list<string>
     */
    private function pagesOn(LegalEntity $entity): array
    {
        return array_values(array_filter(ComplianceModule::WORKSPACES, fn (string $page): bool => $this->parts->isOn($page, (int) $entity->id)));
    }

    /** @param  list<string>  $pages */
    private static function isKeptOn(DueItem $item, array $pages): bool
    {
        return array_intersect(ComplianceModuleRegistry::get($item->module)->workspaces, $pages) !== [];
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

        return self::stepAt($item->daysLeft);
    }

    private static function stepAt(int $daysLeft): ?string
    {
        return $daysLeft < 0 ? self::LATE.LeadTime::timesAsked(-$daysLeft) : LeadTime::stepOf($daysLeft);
    }

    private function noticeOf(int $entityId, DueItem $item, string $step): DueNotice
    {
        [$what, $whatAr] = self::register($item);
        $module = ComplianceModuleRegistry::get($item->module);
        $matter = "compliance_due:{$item->key}:{$item->dueOn}";
        $afterwards = "{$matter}:".self::LATE;
        $again = $item->isOverdue() && LeadTime::timesAsked(-$item->daysLeft) > 0;

        return new DueNotice(
            key: "{$matter}:{$step}",
            // Whoever took it on ahead of the day answered the reminders, and not the day passing unmet.
            matter: $item->isOverdue() ? $afterwards : $matter,
            askedBefore: $again ? [$matter, $afterwards] : [],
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
