<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Domain\Legal\Documents\Reading\Folded;
use App\Domain\Legal\Obligations\ObligationRegistry;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Rules\RuleWords;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalMonitoringRun;
use App\Models\LegalObligation;
use App\Models\ProductAdverseEvent;
use App\Models\ProductRecall;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * The duties a report of harm or a recall began, read back from the register for the page of the case.
 *
 * Only an approved rule begins one. Where there is none, the page says which of three things that
 * means: nothing has been worked out since the case last changed, the rules that speak of such a case
 * do not reach this one, or no approved rule speaks of it at all. None of them says that nothing has
 * to be done.
 */
final readonly class ProductCaseDuties
{
    private const TABLES = [
        ProductAdverseEvent::class => 'product_adverse_events',
        ProductRecall::class => 'product_recalls',
    ];

    /** @return array{duties: list<array<string, mixed>>, duties_note: array{code: string, en: string, ar: string}|null} */
    public function of(ProductAdverseEvent|ProductRecall $case): array
    {
        $begun = $this->begunBy($case);
        $asked = $begun->where('applicability', '!=', 'no');

        $note = match (true) {
            ! $this->isWorkedOut($case) => 'it_is_still_being_worked_out',
            $asked->isNotEmpty() => null,
            $case->state === ProductSafetyVocabulary::RECALL_NOT_NEEDED => 'a_case_found_not_needed_begins_nothing',
            $begun->isNotEmpty() => 'the_rules_that_speak_of_it_do_not_reach_it',
            default => 'no_approved_rule_names_an_authority_or_a_day',
        };

        return [
            'duties' => $asked->map(self::row(...))->values()->all(),
            'duties_note' => $note === null ? null : ['code' => $note] + self::words('follows.'.$note),
        ];
    }

    /**
     * The authority the rule behind a duty names, where it is on record for that place. Nobody is
     * guessed at.
     */
    public static function authorityOf(LegalObligation $duty): ?LegalAuthority
    {
        $plain = static fn (mixed $name): string => mb_strtolower(trim(Folded::text((string) $name)));
        $outcome = (array) $duty->determinedByVersion?->outcome;
        $names = array_filter([$plain($outcome['authority'] ?? ''), $plain($outcome['authority_ar'] ?? '')]);
        $places = array_map(static fn (Jurisdiction $place): int => (int) $place->id, $duty->jurisdiction?->lineage() ?? []);

        return $names === [] ? null : LegalAuthority::query()->whereIn('jurisdiction_id', $places)->orderBy('id')->get()
            ->first(static fn (LegalAuthority $one): bool => array_intersect($names, array_filter([$plain($one->name), $plain($one->name_ar)])) !== []);
    }

    /**
     * The duties that stand on this case. One that was taken back, because the report was put right or
     * the recall was not needed after all, stays in the list of duties with why, and is not asked for here.
     *
     * @return Collection<int, LegalObligation>
     */
    public function begunBy(ProductAdverseEvent|ProductRecall $case): Collection
    {
        return LegalObligation::query()
            ->where('legal_entity_id', $case->legal_entity_id)
            ->where('recurrence', 'event_driven')
            ->where('applicability_reason->event->record->table', self::TABLES[$case::class])
            ->where('applicability_reason->event->record->id', (string) $case->getKey())
            ->whereNot(static fn ($duty) => $duty->where('lifecycle_state', LegalObligation::CLOSED)->where('closure_reason', ObligationRegistry::ITS_RECORD_WAS_TAKEN_BACK))
            ->with(['rule:id,key,title,title_ar', 'determinedByVersion', 'jurisdiction'])
            ->orderByRaw('due_on is null, due_on')
            ->orderBy('id')
            ->get();
    }

    /** Whether the entity was gone through since what a duty is worked out from last changed. */
    private function isWorkedOut(ProductAdverseEvent|ProductRecall $case): bool
    {
        return LegalMonitoringRun::query()
            ->where('legal_entity_id', $case->legal_entity_id)
            ->where('subject', LegalMonitoringRun::RE_EVALUATION)
            ->where('state', LegalMonitoringRun::FINISHED)
            ->where('started_at', '>=', $this->lastChanged($case))
            ->exists();
    }

    private function lastChanged(ProductAdverseEvent|ProductRecall $case): CarbonInterface
    {
        $moments = $case instanceof ProductAdverseEvent
            ? $case->corrections->filter(static fn ($change): bool => array_intersect_key($change->changes, array_flip(ProductSafety::COUNTED_FROM)) !== [])->pluck('recorded_at')
            : $case->markets->pluck('created_at')->push($case->state === ProductSafetyVocabulary::RECALL_NOT_NEEDED ? $case->settled_at : null);

        return $moments->push($case->created_at)->filter()->max();
    }

    /** @return array<string, mixed> */
    private static function row(LegalObligation $duty): array
    {
        $outcome = (array) $duty->determinedByVersion?->outcome;
        $called = $duty->called();
        $doubt = $duty->applicability_reason['event']['doubt'] ?? null;
        $doubt = is_string($doubt) ? RuleWords::say('doubt.'.$doubt) : null;

        return [
            'id' => (int) $duty->id,
            'title' => $called['en'],
            'title_ar' => $called['ar'],
            'place' => $duty->jurisdiction?->name,
            'place_ar' => $duty->jurisdiction?->name_ar ?? $duty->jurisdiction?->name,
            'applicability' => (string) $duty->applicability,
            'doubt' => $doubt['en'] ?? null,
            'doubt_ar' => $doubt['ar'] ?? null,
            // As the approved text names them. Null where it names nobody, which is said and not filled in.
            'authority' => $outcome['authority'] ?? null,
            'authority_ar' => $outcome['authority_ar'] ?? null,
            'form' => $outcome['form'] ?? null,
            'channel' => $outcome['channel'] ?? null,
            'due_on' => $duty->due_on?->toDateString(),
            'compliance_status' => (string) $duty->compliance_status,
            'lifecycle_state' => (string) $duty->lifecycle_state,
            'link' => RecordPage::of(RecordPage::about($duty), (int) $duty->legal_entity_id),
        ];
    }

    /** @return array{en: string, ar: string} */
    private static function words(string $key): array
    {
        return [
            'en' => (string) __('legal_products.'.$key, [], 'en'),
            'ar' => (string) __('legal_products.'.$key, [], 'ar'),
        ];
    }
}
