<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Capabilities\CapabilityDecisions;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Support\PeriodName;
use App\Models\LegalEntity;
use App\Models\LegalEntityRegistration;
use Illuminate\Support\Collection;

/**
 * That a tax register of an entity is turned off, since when, by whom and why, and what that ends.
 *
 * It ends nothing on record. What was filed, assessed, paid or charged stays as it is and is owed until
 * a recorded event says otherwise: a setting of this platform is no evidence about anybody's duties.
 *
 * One thing may stop, and only where whoever turned it off asked for it: the estimate for a period that
 * begins after that day, of a tax whose registration is itself on record as ended before the period.
 * Then the estimate is not made and the row stays, saying so.
 */
final readonly class TaxLedgerRest
{
    public function __construct(private CapabilityDecisions $decisions) {}

    /**
     * @param  string  $register  one of the parts of the centre that keep tax records
     * @return array{since: ?string, by: ?string, reason: ?string, decided_for: string, stops_estimates: bool}|null null where it is on
     */
    public function of(LegalEntity $entity, string $register = CapabilityRegister::TAX_LEDGER, ?string $asOf = null): ?array
    {
        $behind = $this->decisions->behindOff($register, (int) $entity->id, $asOf);

        if ($behind === null) {
            return null;
        }

        $decision = $behind['decision'];

        return [
            'since' => $decision === null ? null : BusinessTime::dayOf($decision->decided_at),
            'by' => $decision?->decider?->name,
            // Empty where it was turned off before a reason was asked for.
            'reason' => $decision?->reason,
            'decided_for' => $behind['level'],
            'stops_estimates' => $decision?->stops_estimates === true,
        ];
    }

    /**
     * Mark the taxes nobody estimates any more.
     *
     * @param  iterable<TaxOnRecord>  $rows
     */
    public function mark(LegalEntity $entity, iterable $rows, ?string $asOf = null): void
    {
        $rest = null;
        $registrations = null;

        foreach ($rows as $row) {
            if ($row->isRecorded()) {
                continue;
            }

            $rest ??= $this->of($entity, asOf: $asOf) ?? [];

            if (($rest['stops_estimates'] ?? false) === false || $row->from <= (string) $rest['since']) {
                continue;
            }

            $registrations ??= LegalEntityRegistration::query()->where('legal_entity_id', $entity->id)->whereNotNull('tax_domain')->get();
            $ended = self::endedBefore($registrations, $row);

            if ($ended !== null) {
                $off = static fn (string $locale): string => PeriodName::day((string) $rest['since'], $locale);
                $row->stopped = [
                    'The register was turned off on '.$off('en').' with no estimates asked for after it, and the registration for this tax is on record as ended on '.PeriodName::day($ended, 'en').'. No amount is estimated for this period, and whether anything is due for it is not decided here.',
                    'أُوقف السجل في '.$off('ar').' وطُلب ألا تُحسب تقديرات بعده، والتسجيل لهذه الضريبة مسجَّل أنه انتهى في '.PeriodName::day($ended, 'ar').'. لا يُقدَّر مبلغ عن هذه الفترة، ولا يُحسم هنا هل يستحق عنها شيء.',
                ];
            }
        }
    }

    /**
     * The day the last registration for a tax in its place ended, where it ended before the period began.
     *
     * @param  Collection<int, LegalEntityRegistration>  $registrations
     */
    public static function endedBefore(Collection $registrations, TaxOnRecord $row): ?string
    {
        $there = $registrations->filter(static fn (LegalEntityRegistration $one): bool => $one->tax_domain === $row->tax && (int) $one->jurisdiction_id === $row->place);
        $last = null;

        foreach ($there as $one) {
            // One with no end on record, or one that covers the period, leaves the estimate where it is.
            if ($one->effective_to === null || $one->effective_to->toDateString() >= $row->from) {
                return null;
            }

            $last = max((string) $last, $one->effective_to->toDateString());
        }

        return $last;
    }
}
