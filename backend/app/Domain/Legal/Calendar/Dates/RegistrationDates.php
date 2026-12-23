<?php

declare(strict_types=1);

namespace App\Domain\Legal\Calendar\Dates;

use App\Domain\Legal\Calendar\CalendarEntry;
use App\Domain\Legal\Calendar\CalendarSpan;
use App\Domain\Legal\Calendar\DatedRecords;
use App\Domain\Legal\Calendar\DateStanding;
use App\Domain\Legal\LegalRegistrationKind;
use App\Domain\Legal\RecordPage;
use App\Models\LegalEntity;
use App\Models\LegalEntityRegistration;
use Illuminate\Database\Eloquent\Builder;

/**
 * The day a licence or a registration stops covering the entity.
 *
 * It is called by its kind and never by its number, which belongs on the entity's own file. Where the kind
 * is a tax it says so, because not everybody who reads a calendar may be told which.
 */
final class RegistrationDates implements DatedRecords
{
    public function kind(): string
    {
        return 'registration';
    }

    public function between(CalendarSpan $span): iterable
    {
        foreach ($span->on($this->held($span), 'effective_to')->orderBy('effective_to')->orderBy('id')->get() as $held) {
            yield $this->entry($held, $held->effective_to->toDateString(), DateStanding::RECORDED, 'typed_by_a_person');
        }
    }

    /** A licence is given for a time. One in force with no last day may run out without anybody hearing. */
    public function withoutADate(CalendarSpan $span): iterable
    {
        $held = $this->held($span)
            ->where('status', 'active')
            ->where('kind', 'commercial_licence')
            ->whereNull('effective_to')
            ->orderBy('id')->get();

        foreach ($held as $licence) {
            yield $this->entry($licence, null, DateStanding::NOT_WORKED_OUT, 'no_last_day_is_on_record');
        }
    }

    /** @return Builder<LegalEntityRegistration> */
    private function held(CalendarSpan $span): Builder
    {
        return $span->ofTheEntity(LegalEntityRegistration::query())
            ->whereNotIn('status', $span->withSettled ? [] : ['deregistered', 'expired']);
    }

    private function entry(LegalEntityRegistration $held, ?string $on, string $standing, string $because): CalendarEntry
    {
        return new CalendarEntry(
            kind: $this->kind(),
            id: (int) $held->id,
            moment: 'runs_out',
            on: $on,
            standing: $standing,
            because: $because,
            title: self::called((string) $held->kind),
            legalEntityId: (int) $held->legal_entity_id,
            jurisdictionId: $held->jurisdiction_id === null ? null : (int) $held->jurisdiction_id,
            link: RecordPage::PAGES[LegalEntity::class].$held->legal_entity_id.'/who',
            settled: in_array($held->status, ['deregistered', 'expired'], true),
            namesATax: LegalRegistrationKind::isTax((string) $held->kind),
        );
    }

    /** @return array{en: string, ar: string} */
    public static function called(string $kind): array
    {
        $key = 'monitoring.registration.'.$kind;
        $key = __($key, [], 'en') === $key ? 'monitoring.registration.other' : $key;

        return ['en' => (string) __($key, [], 'en'), 'ar' => (string) __($key, [], 'ar')];
    }
}
