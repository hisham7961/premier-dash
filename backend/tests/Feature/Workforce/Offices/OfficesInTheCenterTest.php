<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Offices;

use App\Domain\Access\Permissions as P;
use App\Domain\Navigation\PageRegistry;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficeDesk;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\WorkforceOffice;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AtTheSameMoment;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** The list of offices, opening one, and turning them on, off, to a pause and to a stop. */
final class OfficesInTheCenterTest extends TestCase
{
    use AtTheSameMoment;
    use RefreshDatabase;
    use WorkforceWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheOffices([P::WORKFORCE_ADMINISTER]);
    }

    #[Test]
    public function it_is_off_until_somebody_turns_it_on_for_the_installation_and_then_for_each_office(): void
    {
        DB::table('app_settings')->where('key', 'workforce.center')->delete();
        Cache::flush();
        $fresh = $this->pastTheDoors(fn (): WorkforceOffice => app(OfficeDesk::class)->forCompany($this->legalEntity(null, ['name' => 'A New One', 'name_ar' => 'شركة جديدة'])));

        $this->assertFalse(app(WorkforceSwitch::class)->isOn());
        $this->assertSame(WorkforceOffice::OFF, $fresh->state);
        $this->assertSame(['center_is_off'], app(OfficeDesk::class)->put($fresh, WorkforceOffice::ON, $this->owner));
    }

    #[Test]
    public function the_list_names_the_offices_in_reach_and_the_companies_that_have_none_yet_and_nothing_of_a_stranger(): void
    {
        $new = $this->legalEntity(null, ['name' => 'Fourth House', 'name_ar' => 'الدار الرابعة']);
        $this->letInto($this->insider, $new);
        $answer = $this->offices($this->insider)->assertOk()->assertJsonPath('data.on', true);
        $rows = collect($answer->json('data.offices'));

        $this->assertSame(
            [$this->oursOffice->id, $this->twoBooksOffice->id, $this->ownBooksOffice->id, $this->plannedOffice->id, $this->groupOffice->id, null],
            $rows->pluck('id')->all(),
        );
        $none = $rows->last();
        $this->assertSame(['none', null, ['open'], [$new->id]], [$none['state'], $none['why'], $none['may'], array_column($none['companies'], 'id')]);

        $group = $rows->firstWhere('kind', 'group');
        $this->assertSame(['Harbour Group', 'مجموعة الميناء', 'on', null, ['enter', 'turn', 'stop']], [$group['name'], $group['name_ar'], $group['state'], $group['why'], $group['may']]);
        $this->assertSame([$this->ours->id, $this->twoBooks->id], array_column($group['companies'], 'id'));

        // The stranger has a company of the same name, and nothing of ours is told to them.
        $this->assertSame([[$this->theirsOffice->id, [$this->theirs->id]]], collect($this->offices($this->stranger)->json('data.offices'))->map(static fn (array $one): array => [$one['id'], array_column($one['companies'], 'id')])->all());
    }

    #[Test]
    public function whoever_holds_part_of_a_company_is_told_why_and_may_do_nothing_to_it(): void
    {
        $rows = collect($this->offices($this->half)->json('data.offices'))->keyBy('id');

        foreach ([$this->twoBooksOffice, $this->groupOffice] as $closed) {
            $this->assertSame(['part_of_the_books', []], [$rows[$closed->id]['why'], $rows[$closed->id]['may']]);
        }

        // Without the permission to view a group, that there is one is not told here.
        $plain = $this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id, $this->books['gulf']->id, $this->books['riyadh']->id]);
        $this->assertSame([$this->oursOffice->id, $this->twoBooksOffice->id], collect($this->offices($plain)->json('data.offices'))->pluck('id')->all());
        $this->assertStringNotContainsString('Harbour Group', (string) $this->offices($plain)->getContent());
    }

    #[Test]
    public function an_office_is_opened_by_whoever_administers_it_for_every_company_of_it(): void
    {
        $new = $this->legalEntity(null, ['name' => 'Fourth House', 'name_ar' => 'الدار الرابعة']);
        $this->open($this->insider, ['legal_entities' => [$new->id]])->assertNotFound();
        $this->letInto($this->insider, $new);

        $answer = $this->open($this->insider, ['legal_entities' => [$new->id]])->assertCreated();
        $row = collect($answer->json('data.offices'))->first(static fn (array $one): bool => $one['companies'][0]['id'] === $new->id);
        $this->assertSame(['off', 'off', ['turn']], [$row['state'], $row['why'], $row['may']]);

        // Asked again it is the same one.
        $this->open($this->insider, ['legal_entities' => [$new->id]])->assertCreated();
        $this->assertSame(1, $this->pastTheDoors(static fn (): int => WorkforceOffice::query()->where('legal_entity_id', $new->id)->count()));

        $this->open($this->insider, ['legal_entities' => [$new->id, $this->theirs->id], 'name_en' => 'Mine', 'name_ar' => 'لي'])->assertNotFound();
        $this->open($this->half, ['legal_entities' => [$this->twoBooks->id]])->assertForbidden();
        $this->open($this->insider, ['legal_entities' => [$new->id, $this->ours->id]])->assertUnprocessable();
        $this->open($this->insider, ['legal_entities' => [$new->id, $this->ours->id], 'name_en' => 'Two Houses', 'name_ar' => 'الداران'])->assertCreated();
        $this->open($this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id]), ['legal_entities' => [$this->ours->id]])->assertForbidden();
    }

    #[Test]
    public function two_who_open_the_office_of_one_company_at_once_have_the_same_one(): void
    {
        $new = $this->legalEntity(null, ['name' => 'Fourth House', 'name_ar' => 'الدار الرابعة']);
        $other = null;
        $this->meanwhile(function () use ($new, &$other): void {
            $other = app(OfficeDesk::class)->forCompany($new, $this->owner);
        });

        $this->assertTrue(app(OfficeDesk::class)->forCompany($new, $this->owner)->is($other));
        $this->assertSame([(int) $new->id], $other->companyIds());
    }

    #[Test]
    public function the_companies_of_an_office_do_not_change(): void
    {
        foreach ([
            fn () => DB::table('workforce_office_members')->insert(['office_id' => $this->groupOffice->id, 'legal_entity_id' => $this->theirs->id]),
            fn () => DB::table('workforce_office_members')->where('office_id', $this->groupOffice->id)->update(['legal_entity_id' => $this->theirs->id]),
            fn () => DB::table('workforce_office_members')->where('office_id', $this->groupOffice->id)->delete(),
            fn () => DB::table('workforce_offices')->where('id', $this->oursOffice->id)->update(['legal_entity_id' => $this->planned->id]),
            fn () => DB::table('workforce_offices')->where('id', $this->groupOffice->id)->update(['companies_count' => 3]),
        ] as $change) {
            try {
                DB::transaction($change);
                $this->fail('It was changed.');
            } catch (QueryException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function turning_on_and_off_is_for_who_administers_and_a_stop_for_who_may_stop_and_each_says_why(): void
    {
        $books = [$this->books['ours']->id];
        $guard = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_STOP], $books);

        $this->state($this->userWith([P::WORKFORCE_VIEW], $books), $this->oursOffice, ['state' => 'stopped', 'reason' => 'Invented'])->assertForbidden();
        $this->state($guard, $this->oursOffice, ['state' => 'off'])->assertUnprocessable();
        $this->state($guard, $this->oursOffice, ['state' => 'stopped'])->assertUnprocessable()->assertJsonPath('problems', ['say_why']);
        $this->state($guard, $this->oursOffice, ['state' => 'stopped', 'reason' => 'Something looks wrong'])->assertOk();
        $this->assertFalse(app(WorkforceSwitch::class)->worksFor($this->seen($this->oursOffice)));
        $this->assertTrue(app(WorkforceSwitch::class)->isOnFor($this->seen($this->oursOffice)));
        // Whoever stopped it may not lift the stop, neither at once nor by way of a pause. Whoever governs may, and says why.
        $this->state($guard, $this->oursOffice, ['state' => 'on', 'reason' => 'It was nothing'])->assertUnprocessable()->assertJsonPath('problems', ['not_permitted']);
        $this->state($guard, $this->oursOffice, ['state' => 'paused', 'reason' => 'It was nothing'])->assertUnprocessable()->assertJsonPath('problems', ['not_permitted']);
        $governor = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_GOVERN], $books);
        $this->state($governor, $this->oursOffice, ['state' => 'on'])->assertUnprocessable()->assertJsonPath('problems', ['say_why_it_goes_on']);
        $this->state($governor, $this->oursOffice, ['state' => 'on', 'reason' => 'Looked into'])->assertOk();
        // To govern is not to stop, and a pause is lifted by whoever may set it.
        $this->state($governor, $this->oursOffice, ['state' => 'paused', 'reason' => 'Invented'])->assertUnprocessable()->assertJsonPath('problems', ['not_permitted']);
        $this->state($guard, $this->oursOffice, ['state' => 'paused', 'reason' => 'A holiday'])->assertOk();
        $this->state($guard, $this->oursOffice, ['state' => 'on'])->assertOk();

        $this->state($this->insider, $this->oursOffice, ['state' => 'off'])->assertOk();
        // Off, it is turned on again behind the same door, and there is nothing to pause.
        $this->state($this->insider, $this->oursOffice, ['state' => 'paused', 'reason' => 'Invented'])->assertUnprocessable();
        $this->state($guard, $this->oursOffice, ['state' => 'on'])->assertUnprocessable();
        $this->state($this->insider, $this->oursOffice, ['state' => 'on'])->assertOk();

        $this->state($this->insider, $this->theirsOffice, ['state' => 'nonsense'])->assertNotFound();
        $this->state($this->half, $this->twoBooksOffice, ['state' => 'off'])->assertForbidden();
        $this->assertSame('on', $this->seen($this->twoBooksOffice)->state);
    }

    #[Test]
    public function every_turn_is_on_the_trail_of_the_companies_it_is_about(): void
    {
        $this->state($this->insider, $this->groupOffice, ['state' => 'paused', 'reason' => 'A holiday'])->assertOk();
        $entry = AuditLog::query()->withoutGlobalScopes()->where('action', 'workforce.office.state_changed')->latest('id')->firstOrFail();

        $this->assertEqualsCanonicalizing([$this->ours->id, $this->twoBooks->id], $entry->context['legal_entity_ids']);
        $this->assertStringNotContainsString('A holiday', (string) json_encode($entry->getAttributes()));
        // Its own office and that of the group.
        $this->assertSame(2, AuditLog::query()->withoutGlobalScopes()->where('action', 'workforce.office.opened')->whereRaw("context->>'legal_entity_id' = ?", [(string) $this->ours->id])->count());
    }

    #[Test]
    public function off_the_center_has_no_page_but_its_settings_and_every_other_page_stays(): void
    {
        $pages = fn (User $reader): array => array_keys(array_filter((array) $this->callAs($reader, 'GET', '/api/v1/auth/me')->assertOk()->json('user.pages'), static fn (array $page): bool => $page['state'] !== 'off'));
        // The owner, because each page of the center asks for a right of its own.
        $on = $pages($this->owner);
        $ofTheCenter = array_values(array_filter(array_keys(PageRegistry::all()), static fn (string $id): bool => str_starts_with($id, 'workforce')));
        $this->assertSame([], array_diff($ofTheCenter, $on));

        $this->callAs($this->insider, 'PUT', '/api/v1/workforce/center/switch', ['on' => false])->assertOk()->assertJsonPath('data.on', false);

        $this->assertEqualsCanonicalizing(array_diff($ofTheCenter, ['workforce.settings']), array_values(array_diff($on, $pages($this->owner))));
        $this->callAs($this->half, 'PUT', '/api/v1/workforce/center/switch', ['on' => true])->assertOk();
        $this->callAs($this->userWith([P::WORKFORCE_VIEW], [$this->books['ours']->id]), 'PUT', '/api/v1/workforce/center/switch', ['on' => false])->assertForbidden();
    }

    #[Test]
    public function an_office_says_by_which_clock_it_lives_and_one_that_is_closed_to_the_reader_does_not(): void
    {
        $now = CarbonImmutable::parse('2027-07-01 06:00:00', 'UTC');
        $this->travelTo($now);
        $clocks = collect($this->offices($this->owner)->assertOk()->json('data.offices'))->whereNotNull('id')->pluck('clock', 'id');
        self::assertCount(6, $clocks);

        foreach ($clocks as $id => $clock) {
            $office = WorkforceOffice::query()->withoutGlobalScopes()->findOrFail($id);
            self::assertSame(app(OfficeClock::class)->zone($office), $clock['zone']);
            // What a phone reckons from it is what the clock on the wall says.
            $ahead = collect($clock['ahead'])->last(static fn (array $one): bool => $now->gte($one['from']))['minutes'];
            self::assertSame($now->setTimezone($clock['zone'])->format('H:i'), $now->addMinutes($ahead)->format('H:i'));
        }
        self::assertNull(collect($this->offices($this->half)->json('data.offices'))->firstWhere('id', $this->twoBooksOffice->id)['clock'] ?? null);
        self::assertNotNull(collect($this->offices($this->half)->json('data.offices'))->firstWhere('id', $this->oursOffice->id)['clock']);
    }

    private function offices(User $reader): TestResponse
    {
        return $this->callAs($reader, 'GET', '/api/v1/workforce/center/offices');
    }

    /** @param  array<string, mixed>  $body */
    private function open(User $by, array $body): TestResponse
    {
        return $this->callAs($by, 'POST', '/api/v1/workforce/center/offices', $body);
    }

    /** @param  array<string, mixed>  $body */
    private function state(User $by, WorkforceOffice $office, array $body): TestResponse
    {
        return $this->callAs($by, 'PUT', "/api/v1/workforce/offices/{$office->id}/state", $body);
    }

    private function seen(WorkforceOffice $office): WorkforceOffice
    {
        return $this->pastTheDoors(static fn (): WorkforceOffice => WorkforceOffice::query()->findOrFail($office->id));
    }
}
