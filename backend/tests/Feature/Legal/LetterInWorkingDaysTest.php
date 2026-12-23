<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Models\Jurisdiction;
use App\Models\LegalCorrespondence;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HandlesLetters;
use Tests\TestCase;

/**
 * A letter that gives working days ends on a day only where that place's days off are on record.
 *
 * The country, its Friday and Saturday off and its holidays are invented.
 */
final class LetterInWorkingDaysTest extends TestCase
{
    use HandlesLetters, RefreshDatabase;

    /** The fifteenth is a Friday, so the first day that counts is Sunday the seventeenth. */
    private const TEN_DAYS = 'Please reply within 10 working days of receipt of this letter.';

    private const FOUNDING_DAY = ['on' => '2027-01-24', 'name' => 'Founding day', 'name_ar' => 'يوم التأسيس'];

    private const HARVEST_DAY = ['on' => '2027-09-12', 'name' => 'Harvest day', 'name_ar' => 'يوم الحصاد'];

    private int $place;

    protected function setUp(): void
    {
        parent::setUp();
        $this->handleLetters();
        $this->place = $this->cedarFollowsALaw();
    }

    #[Test]
    public function a_period_in_working_days_passes_over_the_weekend_and_the_holidays_on_record(): void
    {
        $this->weekendIs([5, 6]);
        $this->holidaysOf([self::FOUNDING_DAY, self::HARVEST_DAY]);

        $letter = $this->fromThatPlace();

        self::assertSame('computed_from_receipt', $letter['response_due_state']);
        self::assertSame('2027-01-31', $letter['deadline']['on']);
        self::assertSame(5, $letter['deadline']['counted']['working']['weekend_days']);
        self::assertSame([self::FOUNDING_DAY], $letter['deadline']['counted']['working']['holidays']);
        self::assertNull($letter['deadline']['counted']['working']['missing']);
        // Counted by the platform, and still nobody's word.
        self::assertSame('unconfirmed', $letter['deadline']['position']);
    }

    /** @param  array{what: string, year: ?int}  $missing */
    #[Test]
    #[DataProvider('whatCanBeMissing')]
    public function without_the_days_off_there_is_no_day_and_what_is_missing_is_named(?array $weekend, ?bool $whole, string $received, array $missing): void
    {
        if ($weekend !== null) {
            $this->weekendIs($weekend);
        }

        if ($whole !== null) {
            $this->holidaysOf([self::FOUNDING_DAY], $whole);
        }

        $letter = $this->fromThatPlace(['received_on' => $received]);

        self::assertSame('period_not_counted', $letter['response_due_state']);
        self::assertNull($letter['deadline']['on']);
        self::assertSame('unavailable', $letter['deadline']['days_remaining']['state']);
        self::assertNull($letter['deadline']['counted']['working']['ends_on']);
        self::assertSame($missing, $letter['deadline']['counted']['working']['missing']);
    }

    /** @return array<string, array{?list<int>, ?bool, string, array{what: string, year: int}}> */
    public static function whatCanBeMissing(): array
    {
        return [
            'the weekend' => [null, true, '2027-01-15', ['what' => 'weekend', 'year' => 2027]],
            'the holidays of the year' => [[5, 6], null, '2027-01-15', ['what' => 'holidays', 'year' => 2027]],
            'some of the holidays of the year' => [[5, 6], false, '2027-01-15', ['what' => 'holidays', 'year' => 2027]],
            'the year before the one on record' => [[5, 6], true, '2026-12-22', ['what' => 'holidays', 'year' => 2026]],
        ];
    }

    #[Test]
    public function a_letter_that_names_no_country_is_counted_by_nobodys_days_off(): void
    {
        $this->weekendIs([5, 6]);
        $this->holidaysOf([self::HARVEST_DAY]);

        $letter = $this->letterArrives($this->noticePaper(self::TEN_DAYS), ['jurisdiction_id' => null, 'authority_id' => null]);

        self::assertNull($letter['jurisdiction_id']);
        self::assertSame('period_not_counted', $letter['response_due_state']);
        self::assertSame(['what' => 'place', 'year' => null], $letter['deadline']['counted']['working']['missing']);
    }

    #[Test]
    public function recording_the_days_off_counts_every_open_letter_from_there_and_no_confirmed_one(): void
    {
        $this->weekendIs([5, 6]);
        $this->holidaysOf([self::HARVEST_DAY]);

        $open = $this->fromThatPlace();
        $confirmed = $this->fromThatPlace();
        $elsewhere = $this->fromThatPlace(['jurisdiction_id' => $this->anotherCountry()]);
        $ofHarbour = $this->ofHarbour();
        self::assertSame('2027-01-28', $open['deadline']['on']);
        $this->onLetter($confirmed['id'], 'extraction-review', ['field' => 'response_due_at', 'saw_value' => $confirmed['response_due_at']])->assertOk();

        $this->holidaysOf([self::FOUNDING_DAY, self::HARVEST_DAY]);

        self::assertSame('2027-01-31', $this->letter($open['id'])['deadline']['on']);

        // The day somebody confirmed is theirs, and the letter says what counting it today would give.
        $kept = $this->letter($confirmed['id'])['deadline'];
        self::assertSame(['due', '2027-01-28', '2027-01-31'], [$kept['position'], $kept['on'], $kept['counted']['working']['ends_on']]);

        self::assertSame('period_not_counted', $this->letter($elsewhere['id'])['response_due_state']);

        // Written to a company the one who recorded them cannot open, and counted all the same.
        $theirs = app(LegalEntityContext::class)->runOnly((int) $this->harbour->id, static fn (): ?LegalCorrespondence => LegalCorrespondence::query()->find($ofHarbour));
        self::assertSame('2027-01-31', $theirs?->responseDueOn());
        self::assertSame(
            [(int) $this->cedar->id, (int) $this->harbour->id],
            DB::table('audit_logs')->where('action', 'legal.correspondence.counted_again')->orderBy('id')->pluck('context')
                ->map(static fn (string $context): int => (int) json_decode($context, true)['legal_entity_id'])->all(),
        );
    }

    /** @param  array<string, mixed>  $fields */
    private function fromThatPlace(array $fields = []): array
    {
        return $this->letterArrives($this->noticePaper(self::TEN_DAYS), $fields + ['jurisdiction_id' => $this->place]);
    }

    /** A letter of the other company with the same ten days, as its own page would hold it. */
    private function ofHarbour(): int
    {
        return app(LegalEntityContext::class)->runOnly((int) $this->harbour->id, fn (): int => (int) LegalCorrespondence::query()->create([
            'legal_entity_id' => $this->harbour->id,
            'jurisdiction_id' => $this->place,
            'direction' => 'incoming',
            'classification' => 'information_request',
            'subject' => 'Audited statements for 2026',
            'subject_ar' => 'القوائم المالية المدققة لعام 2026',
            'received_on' => '2027-01-15',
            'state' => 'received',
            'response_period_days' => 10,
            'response_period_day_type' => 'working',
            'response_period_runs_from' => 'receipt',
            'response_due_state' => 'period_not_counted',
        ])->id);
    }

    private function anotherCountry(): int
    {
        return (int) Jurisdiction::query()->create([
            'code' => 'YY', 'level' => 'country', 'country_code' => 'YY', 'name' => 'Second Synthetic Country', 'name_ar' => 'دولة تجريبية ثانية',
            'timezone' => 'Asia/Kuwait', 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ])->id;
    }

    /** @param  list<int>  $days */
    private function weekendIs(array $days): void
    {
        $this->actingAs($this->keeperOfTheCalendar())
            ->putJson('/api/v1/legal/jurisdictions/'.$this->place.'/weekend', ['days' => $days, 'source_reference' => 'Invented gazette'])
            ->assertOk();
    }

    /** @param  list<array<string, string>>  $days */
    private function holidaysOf(array $days, bool $whole = true): void
    {
        $this->actingAs($this->keeperOfTheCalendar())
            ->putJson('/api/v1/legal/jurisdictions/'.$this->place.'/holidays/2027', [
                'is_complete' => $whole, 'source_reference' => 'Invented gazette', 'days' => $days,
            ])
            ->assertOk();
    }

    /** Somebody who keeps the calendar and reaches one of the two companies. */
    private function keeperOfTheCalendar(): User
    {
        return $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS], $this->cedar instanceof LegalEntity ? $this->cedar : null);
    }
}
