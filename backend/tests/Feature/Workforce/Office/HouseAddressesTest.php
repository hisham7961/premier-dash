<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Office;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Staff\DepartmentDesk;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment as D;
use App\Models\WorkforceEvent;
use App\Models\WorkforceLayout;
use App\Models\WorkforcePerson;
use App\Models\WorkforceRoomSet;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** The house over its addresses: what each reader finds, what whoever arranges may do, and what no other office learns. */
final class HouseAddressesTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    /** Arranges in ours. */
    private User $arranger;

    /** Arranges and appoints in ours and in the office of the stranger. */
    private User $both;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openTheOffices([P::WORKFORCE_STAFF]);
        $this->skillsAreThere();
        $this->testsSay(true);
        $this->arranger = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_DESIGN_OFFICE], [$this->books['ours']->id]);
        $this->both = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_DESIGN_OFFICE, P::WORKFORCE_APPOINT, P::WORKFORCE_STAFF], [$this->books['ours']->id, $this->books['theirs']->id]);
    }

    #[Test]
    public function whoever_enters_sees_the_house_and_who_sits_there_and_only_who_arranges_is_told_more(): void
    {
        $layla = $this->seated();
        $house = $this->asks($this->insider, 'GET', 'layout')->assertOk()->assertJsonPath('data.may.arrange', false)->assertJsonPath('data.told', [])->json('data');
        $this->assertSame(['d'.$layla->id, 'Layla', 'active', true], [$house['seats'][0]['key'], $house['seats'][0]['who']['name'], $house['seats'][0]['state'], $house['seats'][0]['look_chosen']]);
        $this->assertContains(explode(':', $house['seats'][0]['seat'])[0], array_column(array_merge(...array_column(array_merge(...array_column($house['layout']['floors'], 'rooms')), 'pieces')), 'id'));

        foreach (['choices', 'versions', 'draft', 'compare?from=1&to=2'] as $where) {
            $this->asks($this->insider, 'GET', 'layout/'.$where)->assertForbidden();
        }

        $choices = $this->asks($this->arranger, 'GET', 'layout/choices')->assertOk()->json('data');

        foreach (Arr::dot($choices) as $key => $word) {
            $this->assertStringNotContainsString('workforce_provision.', (string) $word, (string) $key);
        }

        $this->asks($this->arranger, 'GET', 'layout')->assertJsonPath('data.may.arrange', true)->assertJsonPath('data.draft', null);
    }

    #[Test]
    public function a_draft_is_written_whole_told_what_cannot_be_built_and_published_as_a_version(): void
    {
        $layla = $this->seated();
        $seat = $this->asks($this->arranger, 'GET', 'layout')->json('data.seats.0');
        $this->asks($this->arranger, 'GET', 'layout/draft')->assertNotFound();
        $draft = $this->asks($this->arranger, 'POST', 'layout/draft')->assertCreated()->assertJsonPath('data.lock_version', 1)->assertJsonPath('data.problems', [])->assertJsonPath('data.would.move', [])->json('data');
        $this->asks($this->arranger, 'POST', 'layout/draft')->assertOk()->assertJsonPath('data.lock_version', 1);

        // As it was read it is written, and nothing is by hand by that.
        $layout = $draft['layout'];
        $draft = $this->write($layout, 1)->assertOk()->assertJsonPath('data.lock_version', 2)->json('data');
        $this->assertEquals($layout, $draft['layout']);
        $this->assertStringNotContainsString('"hand"', (string) json_encode($draft['layout']));

        // A picture in the wall is told, by its piece, and cannot be published.
        [$f, $r] = $this->place($layout, $seat['room']);
        $room = $layout['floors'][$f]['rooms'][$r];
        $wrong = $layout;
        $wrong['floors'][$f]['rooms'][$r]['pieces'][] = ['id' => 'mine', 'kind' => 'plant_tall', 'x' => $room['x'], 'z' => $room['z'] + 2];
        $problem = $this->write($wrong, 2)->assertOk()->assertJsonPath('data.would', null)->json('data.problems.0');
        $this->assertSame('mine', $problem['id']);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $problem['text_ar']);
        $this->asks($this->arranger, 'POST', 'layout/draft/publish', ['lock_version' => 3])->assertUnprocessable()->assertJsonPath('problems', ['layout_cannot_be_built']);

        // A room of ours has another name and a lamp, and stays by hand from then on. Whoever saw an older state is told.
        $right = $layout;
        $right['floors'][$f]['rooms'][$r]['names'] = ['en' => 'The quiet one', 'ar' => 'الهادئة'];
        $right['floors'][$f]['rooms'][$r]['pieces'] = array_values(array_filter($room['pieces'], static fn (array $one): bool => ! in_array($one['kind'], ['picture', 'plant_tall'], true)));
        $this->write($right, 2)->assertConflict();
        $this->write($right, 3)->assertOk()->assertJsonPath('data.problems', []);
        $house = $this->asks($this->arranger, 'POST', 'layout/draft/publish', ['lock_version' => 4, 'note' => 'Invented'])->assertOk()->json('data');
        $made = $house['layout']['floors'][$f]['rooms'][$r];
        $this->assertSame(['The quiet one', 'الهادئة', true, true], [$made['label'], $made['label_ar'], $made['named'], $made['hand']]);
        $this->assertSame(['published', 'Invented', $this->arranger->id], [$house['version']['why'], $house['version']['note'], $house['version']['made_by']['id']]);
        $this->assertSame($seat['seat'], $house['seats'][0]['seat']);
        $this->assertSame(D::ACTIVE, $this->pastTheDoors(static fn () => $layla->refresh())->state);
        $this->asks($this->arranger, 'GET', 'layout/draft')->assertNotFound();
    }

    #[Test]
    public function what_is_not_known_is_refused_and_a_name_is_text_and_nothing_else(): void
    {
        $layout = $this->asks($this->arranger, 'POST', 'layout/draft')->json('data.layout');
        $wrong = [
            'word_not_known' => ['floors.0.rooms.0.script', '<b>'], 'kind_not_known' => ['floors.0.rooms.0.pieces.0.kind', 'throne'], 'measure_out_of_bounds' => ['floors.0.rooms.0.x', 4000],
            'floors_differ' => ['floors.1', ['id' => 'mine', 'rooms' => [], 'pieces' => [], 'width' => 12, 'depth' => 12, 'cut' => 0]], 'department_is_not_here' => ['floors.0.rooms.0.department', 987654],
            'name_cannot_be_read' => ['floors.0.rooms.0.names', ['en' => str_repeat('a', 81), 'ar' => '']], 'too_much_in_a_room' => ['floors.0.rooms.0.pieces', array_fill(0, 121, ['id' => 'a'])],
            'id_is_the_offices_own' => ['floors.0.rooms.0.id', 'r999'], 'id_cannot_be_read' => ['floors.0.rooms.0.pieces.0.id', '../x'], 'character_not_known' => ['character', ['stone' => 'gold']],
            'doors_not_known' => ['floors.0.rooms.0.doors', [['side' => 'up', 'at' => 1, 'width' => 1]]], 'walls_not_known' => ['floors.0.rooms.0.walls', ['n' => 'paper']], 'too_many_rooms' => ['floors.0.rooms', array_fill(0, 21, [])],
        ];

        foreach ($wrong as $problem => [$path, $value]) {
            $sent = $layout;
            data_set($sent, $path, $value);
            $this->assertContains($problem, $this->write($sent, 1)->assertUnprocessable()->json('problems'), $problem);
        }

        // Kept as it was typed, for the page to show as text.
        $sent = $layout;
        data_set($sent, 'floors.0.rooms.0.names', ['en' => '<img src=x>', 'ar' => '']);
        $this->write($sent, 1)->assertOk()->assertJsonPath('data.layout.floors.0.rooms.0.label', '<img src=x>')->assertJsonPath('data.layout.floors.0.rooms.0.label_ar', '<img src=x>');
        $this->asks($this->arranger, 'DELETE', 'layout/draft', ['lock_version' => 1])->assertConflict();
        $this->asks($this->arranger, 'DELETE', 'layout/draft', ['lock_version' => 2])->assertOk()->assertJsonPath('data.draft', null);
    }

    #[Test]
    public function nobody_overwrites_what_another_person_published_and_what_the_office_did_is_taken_along(): void
    {
        $this->seated();
        $this->asks($this->arranger, 'POST', 'layout/draft')->assertCreated();
        $second = $this->seated();
        $this->asks($this->both, 'PUT', 'layout/character', ['stone' => 'white', 'seen' => $this->number()])->assertOk()->assertJsonPath('data.layout.character.stone', 'white');

        $since = $this->asks($this->arranger, 'GET', 'layout/draft')->assertOk()->json('data.published_since');
        $this->assertSame($this->both->id, $since['made_by']['id']);
        $this->asks($this->arranger, 'POST', 'layout/draft/publish', ['lock_version' => 1])->assertConflict()->assertJsonPath('problems', ['another_was_published']);
        $house = $this->asks($this->arranger, 'POST', 'layout/draft/publish', ['lock_version' => 1, 'seen' => $since['number']])->assertOk()->json('data');
        $this->assertContains('d'.$second->id, array_column($house['seats'], 'key'), 'Whoever came in between has a desk in it.');
    }

    #[Test]
    public function an_earlier_version_is_compared_and_gone_back_to_as_a_new_one(): void
    {
        $this->seated();
        $first = $this->number();
        $this->asks($this->arranger, 'PUT', 'layout/character', ['wood' => 'oak', 'accent' => 'gold', 'seen' => $first])->assertUnprocessable()->assertJsonPath('problems', ['character_not_known']);
        $this->asks($this->arranger, 'PUT', 'layout/character', ['wood' => 'oak', 'seen' => $first])->assertOk();
        $this->asks($this->arranger, 'GET', "layout/compare?from={$first}&to=".($first + 1))->assertOk()->assertJsonPath('data.building', ['character'])->assertJsonPath('data.rooms', []);
        $one = $this->seated('law');

        $house = $this->asks($this->arranger, 'POST', "layout/versions/{$first}/restore", ['seen' => $this->number()])->assertOk()->json('data');
        $this->assertSame(['gone_back', $first], [$house['version']['why'], $house['version']['from']]);
        $this->assertArrayNotHasKey('wood', $house['layout']['character'] ?? []);
        $this->assertContains('d'.$one->id, array_column($house['seats'], 'key'));

        $versions = $this->asks($this->arranger, 'GET', 'layout/versions')->assertOk()->json('data');
        $this->assertSame([true, $house['version']['number']], [$versions[0]['holds'], $versions[0]['number']]);
        $this->assertNull($versions[array_key_last($versions)]['made_by']);
        $this->asks($this->arranger, 'GET', "layout/versions/{$first}")->assertOk()->assertJsonPath('data.version.number', $first);
        $this->asks($this->arranger, 'POST', 'layout/versions/'.$house['version']['number'].'/restore', ['seen' => $house['version']['number']])->assertUnprocessable()->assertJsonPath('problems', ['version_holds_already']);
        $this->asks($this->arranger, 'GET', 'layout/versions/999')->assertNotFound();
        $this->asks($this->arranger, 'GET', 'layout/versions/9999999999')->assertNotFound();
    }

    #[Test]
    public function a_desk_is_given_by_hand_two_are_exchanged_and_no_work_changes(): void
    {
        [$one, $two] = [$this->seated(), $this->seated()];
        $seats = array_column($this->asks($this->arranger, 'GET', 'layout')->json('data.seats'), null, 'key');
        [$a, $b] = [$seats['d'.$one->id]['seat'], $seats['d'.$two->id]['seat']];
        $this->asks($this->arranger, 'PUT', 'layout/seats', ['who' => 'd'.$one->id, 'seat' => $b])->assertUnprocessable()->assertJsonPath('problems', ['desk_is_taken']);
        $this->asks($this->arranger, 'PUT', 'layout/seats', ['who' => 'd'.$one->id, 'seat' => 'nowhere'])->assertUnprocessable()->assertJsonPath('problems', ['desk_is_not_there']);
        $this->asks($this->arranger, 'PUT', 'layout/seats', ['who' => 'd999999', 'seat' => $b])->assertUnprocessable();

        $stood = $this->pastTheDoors(static fn (): array => $one->refresh()->getAttributes());
        $after = array_column($this->asks($this->arranger, 'POST', 'layout/seats/exchange', ['who' => 'd'.$one->id, 'with' => 'd'.$two->id])->assertOk()->json('data.seats'), null, 'key');
        $this->assertSame([$b, $a, true], [$after['d'.$one->id]['seat'], $after['d'.$two->id]['seat'], $after['d'.$one->id]['by_hand']]);
        $this->assertSame($stood, $this->pastTheDoors(static fn (): array => $one->refresh()->getAttributes()));
        $this->assertSame(['exchanged'], $this->pastTheDoors(fn (): array => WorkforceEvent::query()->where('type', 'seat.changed')->where('actor_id', $this->arranger->id)->get()->pluck('facts.why')->unique()->values()->all()));

        $free = array_column($this->asks($this->arranger, 'PUT', 'layout/seats', ['who' => 'd'.$one->id, 'seat' => null])->assertOk()->json('data.seats'), null, 'key')['d'.$one->id];
        $this->assertSame([$b, false], [$free['seat'], $free['by_hand']]);
    }

    #[Test]
    public function a_room_is_kept_by_hand_and_given_back(): void
    {
        $one = $this->seated();
        $room = $this->asks($this->arranger, 'GET', 'layout')->json('data.seats.0.room');
        $mode = fn (array $with): TestResponse => $this->asks($this->arranger, 'PUT', 'layout/modes', $with + ['seen' => $this->number()]);
        $find = function (array $house) use ($room): array {
            [$f, $r] = $this->place($house['layout'], $room);

            return $house['layout']['floors'][$f]['rooms'][$r];
        };
        $before = $find($this->asks($this->arranger, 'GET', 'layout')->json('data'));

        $this->assertTrue($find($mode(['scope' => 'room', 'id' => $room, 'by_hand' => true])->assertOk()->json('data'))['hand']);
        $this->assertEquals($before, $find($mode(['scope' => 'room', 'id' => $room, 'by_hand' => false])->assertOk()->json('data')));
        $mode(['scope' => 'floor', 'id' => 'f1', 'by_hand' => true])->assertOk()->assertJsonPath('data.layout.floors.0.hand', true);
        $mode(['scope' => 'floor', 'id' => 'f1', 'by_hand' => false])->assertOk()->assertJsonMissingPath('data.layout.floors.0.hand');
        $mode(['scope' => 'office', 'by_hand' => true])->assertOk()->assertJsonPath('data.layout.hand', true)->assertJsonPath('data.version.why', 'kept_by_hand');
        $mode(['scope' => 'room', 'id' => 'none', 'by_hand' => true])->assertUnprocessable()->assertJsonPath('problems', ['room_is_not_there']);
        $mode(['scope' => 'room', 'by_hand' => true])->assertUnprocessable();
        $this->assertSame(['d'.$one->id], $this->asks($this->arranger, 'GET', 'layout')->json('data.seats.*.key'));
    }

    #[Test]
    public function an_office_given_back_lays_its_rooms_anew_and_everybody_has_a_desk_in_them(): void
    {
        $this->seated();
        $mode = fn (bool $byHand): TestResponse => $this->asks($this->arranger, 'PUT', 'layout/modes', ['scope' => 'office', 'by_hand' => $byHand, 'seen' => $this->number()])->assertOk();
        $mode(true);

        for ($n = 0; $n < 3; $n++) {
            $this->seated();
        }

        $added = $this->asks($this->arranger, 'GET', 'layout')->json('data');
        $this->assertSame(['desk_added', 'desk_added'], array_column($added['told'], 'what'));
        $this->assertCount(4, $this->desksOf($added));

        $back = $mode(false)->json('data');
        $this->assertCount(4, $desks = $this->desksOf($back));
        $this->assertSame([], array_values(array_filter($desks, static fn (string $desk): bool => str_contains($desk, '.n'))));
    }

    #[Test]
    public function what_is_given_back_in_a_draft_is_laid_there_at_once_and_a_room_of_ones_own_is_not_given_back(): void
    {
        $one = $this->seated();
        $layout = $this->asks($this->arranger, 'POST', 'layout/draft')->json('data.layout');
        [$f, $r] = $this->place($layout, $this->asks($this->arranger, 'GET', 'layout')->json('data.seats.0.room'));
        $usual = $layout['floors'][$f]['rooms'][$r]['pieces'];
        $at = array_find_key($usual, static fn (array $piece): bool => str_ends_with($piece['id'], '.d1'));
        $layout['floors'][$f]['rooms'][$r]['pieces'][$at]['id'] = 'mine';
        $layout = $this->write($layout, 1)->assertOk()->assertJsonPath("data.layout.floors.{$f}.rooms.{$r}.hand", true)->assertJsonPath('data.would.move.0.key', 'd'.$one->id)->json('data.layout');

        $layout['floors'][$f]['rooms'][$r]['hand'] = false;
        $draft = $this->write($layout, 2)->assertOk()->assertJsonPath('data.would.move', [])->assertJsonMissingPath("data.layout.floors.{$f}.rooms.{$r}.hand")->json('data');
        $this->assertEqualsCanonicalizing(array_column($usual, 'id'), array_column($draft['layout']['floors'][$f]['rooms'][$r]['pieces'], 'id'));

        $den = ['id' => 'den', 'kind' => 'open', 'x' => 0.2, 'z' => $draft['layout']['floors'][$f]['depth'] - 4.2, 'w' => 4, 'd' => 4, 'walls' => ['n' => 'open', 'e' => 'open'], 'pieces' => [['id' => 'den.t', 'kind' => 'desk', 'x' => 2.5, 'z' => 13.5]]];
        $with = $draft['layout'];
        $with['floors'][$f]['rooms'][] = $den;
        $with = $this->write($with, 3)->assertOk()->json('data.layout');
        $last = array_key_last($with['floors'][$f]['rooms']);
        $changed = array_replace_recursive($with, ['floors' => [$f => ['rooms' => [$last => ['hand' => false]]]]]);
        $this->write($changed, 4)->assertUnprocessable()->assertJsonPath('problems', ['is_a_room_of_ones_own']);
        $changed = array_replace_recursive($with, ['floors' => [$f => ['hand' => false]]]);
        $this->write($changed, 4)->assertUnprocessable()->assertJsonPath('problems', ['has_a_room_of_ones_own']);
    }

    #[Test]
    public function what_a_draft_took_out_can_be_put_back_and_ids_of_the_office_are_not_given_to_other_things(): void
    {
        $this->seated();
        $whole = $this->asks($this->arranger, 'POST', 'layout/draft')->json('data.layout');
        $at = array_find_key($whole['floors'][0]['rooms'], static fn (array $room): bool => ($room['slot'] ?? null) === 'right');
        $less = $whole;
        array_splice($less['floors'][0]['rooms'], $at, 1);
        $this->write($less, 1)->assertOk()->assertJsonPath('data.layout.floors.0.hand', true);
        $this->assertEquals($whole['floors'], $this->write($whole, 2)->assertOk()->json('data.layout.floors'));

        foreach (['r9.d1', 'f7.lift', 'r1.mine'] as $id) {
            $this->write(array_replace_recursive($whole, ['floors' => [['rooms' => [$at => ['pieces' => [['id' => $id]]]]]]]), 3)->assertUnprocessable()->assertJsonPath('problems', ['id_is_the_offices_own']);
        }
    }

    #[Test]
    public function the_office_opens_no_room_where_one_arranged_by_hand_stands(): void
    {
        $this->seated();
        $this->seated('law');
        $layout = $this->asks($this->arranger, 'POST', 'layout/draft')->json('data.layout');
        $width = $layout['floors'][0]['width'];
        $at = array_key_last(array_filter($layout['floors'][0]['rooms'], static fn (array $room): bool => ($room['slot'] ?? null) === 'back'));
        $id = $layout['floors'][0]['rooms'][$at]['id'];
        // Deeper than the back row, so that it stands where the wing on the right would be.
        $layout['floors'][0]['rooms'][$at] = ['x' => $width - 6.4, 'w' => 6.4, 'd' => 8, 'doors' => [['side' => 'w', 'at' => 5.6, 'width' => 1]], 'pieces' => [['id' => $id.'.d1', 'kind' => 'desk', 'x' => $width - 3.4, 'z' => 6]]] + $layout['floors'][0]['rooms'][$at];
        $this->write($layout, 1)->assertOk()->assertJsonPath('data.problems', []);
        $this->asks($this->arranger, 'POST', 'layout/draft/publish', ['lock_version' => 2])->assertOk();
        $this->asks($this->arranger, 'PUT', 'layout/modes', ['scope' => 'floor', 'id' => $layout['floors'][0]['id'], 'by_hand' => false, 'seen' => $this->number()])->assertOk();

        foreach (['strategy', 'marketing', 'commerce', 'operations'] as $key) {
            $department = $this->department($key);
            $this->assertContains((int) $department->id, Arr::flatten($this->asks($this->arranger, 'GET', 'layout')->json('data.layout.floors.*.rooms.*.department')));
        }

        $this->asks($this->arranger, 'PUT', 'layout/character', ['wood' => 'oak', 'seen' => $this->number()])->assertOk();
    }

    #[Test]
    public function who_would_move_is_told_as_it_then_happens(): void
    {
        $one = $this->seated();
        $others = [$this->seated(), $this->seated()];
        $this->asks($this->arranger, 'POST', 'layout/draft')->assertCreated();
        // Since the draft was begun, the lead has a room apart the draft knows nothing of.
        $finance = $this->department('finance');
        $this->assertSame([], $this->inOffice($this->oursOffice, $this->both, fn (): array => app(DepartmentDesk::class)->change($finance, ['lead_deployment_id' => $one->id], $this->both)));
        $sits = fn (): array => array_column($this->asks($this->arranger, 'GET', 'layout')->json('data.seats'), 'seat', 'key');
        $before = $sits();

        $told = $this->asks($this->arranger, 'GET', 'layout/draft')->json('data.would.move.*.key');
        $this->assertSame($before, $sits());
        $this->asks($this->arranger, 'POST', 'layout/draft/publish', ['lock_version' => 1])->assertOk();
        $this->assertSame(['d'.$one->id], $told);
        $this->assertSame($told, array_keys(array_diff_assoc($sits(), $before)));
        $this->assertCount(2, $others);
    }

    #[Test]
    public function a_draft_names_the_version_it_began_from_and_a_floor_keeps_the_name_it_was_given(): void
    {
        $this->seated();
        $first = 1;
        $this->seated('law');
        $this->assertGreaterThan($first, $this->number());
        $layout = $this->asks($this->arranger, 'POST', 'layout/draft', ['from' => $first])->assertCreated()->assertJsonPath('data.from', $first)->json('data.layout');
        $this->asks($this->arranger, 'POST', 'layout/draft', ['from' => $first])->assertOk();
        $this->asks($this->arranger, 'POST', 'layout/draft', ['from' => $this->number()])->assertUnprocessable()->assertJsonPath('problems', ['has_a_draft_already']);

        $layout['floors'][0]['names'] = ['en' => 'Garden floor', 'ar' => 'طابق الحديقة'];
        $this->write($layout, 1)->assertOk()->assertJsonPath('data.published_since', null);
        $this->asks($this->arranger, 'POST', 'layout/draft/publish', ['lock_version' => 2])->assertOk()->assertJsonPath('data.layout.floors.0.label', 'Garden floor');
        $this->seated();
        $this->asks($this->arranger, 'GET', 'layout')->assertJsonPath('data.layout.floors.0.label', 'Garden floor');
    }

    #[Test]
    public function a_name_and_a_character_that_are_taken_back_leave_the_draft_as_it_began(): void
    {
        $this->seated();
        $began = $this->asks($this->arranger, 'POST', 'layout/draft')->json('data.layout');
        $at = array_find_key($began['floors'][0]['rooms'], static fn (array $room): bool => isset($room['department']));
        $said = $began;
        $said['character'] = ['stone' => 'grey'];
        $said['floors'][0]['names'] = ['en' => 'Lobby', 'ar' => 'البهو'];
        $said['floors'][0]['rooms'][$at]['names'] = ['en' => 'Treasury', 'ar' => ''];

        $now = $this->write($said, 1)->assertOk()->json('data.layout');
        $this->assertSame([true, 'Lobby', 'البهو'], [$now['floors'][0]['named'], $now['floors'][0]['label'], $now['floors'][0]['label_ar']]);
        $this->assertSame([true, 'Treasury'], [$now['floors'][0]['rooms'][$at]['named'], $now['floors'][0]['rooms'][$at]['label']]);

        // A name that is there is told as such, so it can be sent again; one that is not is sent as none.
        $began['floors'][0]['names'] = $began['floors'][0]['rooms'][$at]['names'] = null;
        $back = $this->write(['character' => $began['character'] ?? []] + $began, 2)->assertOk()->json('data.layout');
        unset($began['floors'][0]['names'], $began['floors'][0]['rooms'][$at]['names']);
        $this->assertFalse($back['floors'][0]['named']);
        $this->assertEquals($began, $back);
    }

    #[Test]
    public function a_room_is_kept_and_copied_as_furniture_and_says_nothing_of_where_it_comes_from(): void
    {
        $layla = $this->seated();
        $room = $this->asks($this->arranger, 'GET', 'layout')->json('data.seats.0.room');
        $set = $this->asks($this->arranger, 'POST', 'room-sets', ['room' => $room, 'name' => 'Desks of Layla'])->assertCreated()->assertJsonPath('data.name_ar', 'Desks of Layla')->json('data');
        $this->assertGreaterThan(0, $set['desks']);
        $this->asks($this->arranger, 'PUT', 'room-sets/'.$set['id'], ['name' => 'Two desks', 'name_ar' => 'مكتبان'])->assertOk()->assertJsonPath('data.name', 'Two desks');
        $this->asks($this->arranger, 'PUT', 'room-sets/'.$set['id'], ['name' => "a\nb\u{202E}"])->assertUnprocessable();
        $this->asks($this->arranger, 'POST', 'room-sets', ['room' => 'none', 'name' => 'A'])->assertUnprocessable()->assertJsonPath('problems', ['room_is_not_there']);

        // Only into an office where one may arrange as well, and nothing says whether another is there.
        $to = ['office_id' => $this->theirsOffice->id, 'name' => 'Rows'];
        $this->asks($this->arranger, 'POST', "room-sets/{$set['id']}/copy", $to)->assertUnprocessable()->assertJsonPath('problems', ['office_is_not_there']);
        $this->asks($this->arranger, 'POST', "room-sets/{$set['id']}/copy", ['office_id' => 987654] + $to)->assertUnprocessable()->assertJsonPath('problems', ['office_is_not_there']);
        $copy = $this->asks($this->both, 'POST', "room-sets/{$set['id']}/copy", $to)->assertCreated()->json('data.id');
        $kept = $this->pastTheDoors(static fn () => WorkforceRoomSet::query()->findOrFail($copy));
        $this->assertSame([$this->theirsOffice->id, 'Rows'], [(int) $kept->office_id, $kept->name_en]);
        $words = (string) json_encode($kept->getAttributes());

        foreach (['Layla', 'Two desks', $room.'.', 'department', '"seat"', 'd'.$layla->id.'"'] as $trace) {
            $this->assertStringNotContainsString($trace, $words);
        }

        $this->asks($this->arranger, 'DELETE', 'room-sets/'.$set['id'])->assertOk()->assertJsonPath('data', []);
    }

    #[Test]
    public function nothing_of_the_house_of_another_office_is_found_from_here(): void
    {
        $theirs = $this->employ($this->theirsOffice);
        $person = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_DESIGN_OFFICE], [$this->books['theirs']->id]);
        $there = fn (string $how, string $where, array $with = []): TestResponse => $this->callAs($person, $how, "/api/v1/workforce/offices/{$this->theirsOffice->id}/{$where}", $with);
        $house = $there('GET', 'layout')->assertOk()->json('data');
        $there('PUT', 'layout/character', ['stone' => 'grey', 'seen' => $house['version']['number']])->assertOk();
        $there('POST', 'layout/draft')->assertCreated();
        $set = $there('POST', 'room-sets', ['room' => $house['seats'][0]['room'], 'name' => 'Theirs'])->assertCreated()->json('data.id');

        // By their number, from an office of one's own.
        $here = $this->number();
        $this->asks($this->arranger, 'GET', 'layout/versions/'.max($here + 1, $house['version']['number'] + 1))->assertNotFound();
        $this->asks($this->arranger, 'GET', 'layout/draft')->assertNotFound();
        $this->asks($this->arranger, 'PUT', 'room-sets/'.$set, ['name' => 'Ours'])->assertNotFound();
        $this->asks($this->arranger, 'DELETE', 'room-sets/'.$set)->assertNotFound();
        $this->asks($this->arranger, 'POST', "room-sets/{$set}/copy", ['office_id' => $this->oursOffice->id, 'name' => 'Ours'])->assertNotFound();
        $this->asks($this->arranger, 'GET', 'room-sets')->assertOk()->assertJsonPath('data', []);
        $this->asks($this->arranger, 'PUT', 'layout/seats', ['who' => 'd'.$theirs->id, 'seat' => null])->assertUnprocessable()->assertJsonPath('problems', ['has_no_desk_here']);
        $this->asks($this->arranger, 'PUT', "deployments/{$theirs->id}/look", ['lock_version' => 1, 'look' => ['cast' => 'w01', 'cloth' => 'navy', 'accent' => 'teal']])->assertNotFound();
        $this->asks($this->arranger, 'GET', "deployments/{$theirs->id}/moves?to=retired")->assertNotFound();

        // And at the door of theirs.
        foreach (['layout', 'layout/versions', 'layout/draft', 'room-sets'] as $where) {
            $this->callAs($this->arranger, 'GET', "/api/v1/workforce/offices/{$this->theirsOffice->id}/{$where}")->assertNotFound();
        }
    }

    #[Test]
    public function a_colleague_chooses_once_and_only_the_offices_they_belong_to_and_may_enter_follow(): void
    {
        $look = ['cast' => 'm03', 'cloth' => 'olive', 'accent' => 'sky'];
        $mine = fn (User $who, string $how = 'GET', array $with = []): TestResponse => $this->callAs($who, $how, '/api/v1/workforce/mine/look', $with);
        $mine($this->both)->assertOk()->assertJsonPath('data.offices', []);
        $mine($this->both, 'PUT', ['look' => $look])->assertUnprocessable()->assertJsonPath('problems', ['no_colleague_anywhere']);

        // In ours and in theirs; the other colleague of ours is somebody else. The third office is closed to them.
        [$ours, $theirs, $closed, $gone] = $this->pastTheDoors(fn (): array => array_map(
            fn (array $one): int => (int) WorkforcePerson::query()->forceCreate(['office_id' => $one[0]->id, 'user_id' => $one[1]->id, 'look' => [], 'title_en' => 'Invented', 'title_ar' => 'مخترع'])->id,
            [[$this->oursOffice, $this->both], [$this->theirsOffice, $this->both], [$this->twoBooksOffice, $this->both], [$this->oursOffice, $this->insider]],
        ));
        $told = $mine($this->both)->assertOk()->assertJsonPath('data.offices.0.chosen', false)->json('data.offices');
        $this->assertSame([[$this->oursOffice->id, $ours], [$this->theirsOffice->id, $theirs]], array_map(static fn (array $one): array => [$one['office']['id'], $one['person']], $told));

        $mine($this->both, 'PUT', ['look' => ['cast' => 'm99'] + $look])->assertUnprocessable()->assertJsonPath('problems', ['look_not_known']);
        $mine($this->both, 'PUT', ['look' => $look])->assertOk()->assertJsonPath('data.offices.1.chosen', true)->assertJsonPath('data.offices.1.look', $look);
        $kept = $this->pastTheDoors(static fn (): array => WorkforcePerson::query()->whereKey([$ours, $theirs, $closed, $gone])->orderBy('id')->get()->map(static fn (WorkforcePerson $one): array => $one->look)->all());
        $this->assertEquals([$look, $look, [], []], $kept);

        // Somebody whose last day is over is drawn there no more.
        $this->pastTheDoors(static fn () => WorkforcePerson::query()->whereKey($ours)->update(['until_on' => now()->subDays(3)->toDateString()]));
        $mine($this->both)->assertOk()->assertJsonCount(1, 'data.offices')->assertJsonPath('data.offices.0.office.id', $this->theirsOffice->id);
    }

    #[Test]
    public function an_employee_is_dressed_by_who_arranges_and_a_colleague_by_themselves(): void
    {
        $layla = $this->seated();
        $look = ['cast' => 'm03', 'cloth' => 'olive', 'accent' => 'sky'];
        $lock = $this->pastTheDoors(static fn () => $layla->refresh())->lock_version;
        $this->asks($this->insider, 'PUT', "deployments/{$layla->id}/look", ['lock_version' => $lock, 'look' => $look])->assertForbidden();
        $this->asks($this->arranger, 'PUT', "deployments/{$layla->id}/look", ['lock_version' => $lock, 'look' => ['cast' => 'm99'] + $look])->assertUnprocessable()->assertJsonPath('problems', ['look_not_known']);
        $this->asks($this->arranger, 'PUT', "deployments/{$layla->id}/look", ['lock_version' => $lock, 'look' => $look])->assertOk()->assertJsonPath('data.look', $look);

        $person = $this->asks($this->insider, 'POST', 'people', ['user_id' => $this->insider->id])->assertCreated()->json('data.id');
        $seat = fn (): array => array_find($this->asks($this->insider, 'GET', 'layout')->json('data.seats'), static fn (array $one): bool => $one['person'] === $person);
        $this->assertFalse($seat()['look_chosen']);
        $this->assertSame($seat()['look'], $seat()['look']);
        $this->asks($this->arranger, 'PUT', "people/{$person}/look", ['look' => $look])->assertUnprocessable()->assertJsonPath('problems', ['only_they_choose_their_look']);
        $this->asks($this->insider, 'PUT', "people/{$person}/look", ['look' => $look])->assertOk();
        $this->assertEquals([$look, true], [$seat()['look'], $seat()['look_chosen']]);
    }

    #[Test]
    public function what_a_move_would_do_is_told_with_desk_and_room_and_nothing_happens(): void
    {
        $layla = $this->seated();
        $data = $this->department('data');
        $before = $this->asks($this->both, 'GET', 'layout')->json('data');
        $told = $this->asks($this->both, 'GET', "deployments/{$layla->id}/moves?to=place&department_id={$data->id}")->assertOk()->assertJsonPath('data.problems', [])->json('data');
        $changes = array_column($told['changes'], null, 'what');
        $this->assertSame($data->id, $changes['department']['to']['id']);
        $this->assertSame([$data->name_en, $before['seats'][0]['seat']], [$changes['desk']['to']['label'], $changes['desk']['from']['seat']]);
        $this->assertSame([true, false, false], [$told['needs']['held'], $told['needs']['handover'], $told['needs']['reason']]);

        $this->order($this->oursOffice, $layla);
        $told = $this->asks($this->both, 'GET', "deployments/{$layla->id}/moves?to=retired")->assertOk()->json('data');
        $this->assertSame([1, true, true], [$told['open_orders'], $told['needs']['handover'], $told['needs']['reason']]);
        $this->asks($this->insider, 'GET', "deployments/{$layla->id}/moves?to=retired")->assertOk()->assertJsonPath('data.needs.held', false);
        $this->asks($this->both, 'GET', "deployments/{$layla->id}/moves?to=place")->assertUnprocessable();
        $this->assertEquals([$before['seats'], $before['version']], [($after = $this->asks($this->both, 'GET', 'layout')->json('data'))['seats'], $after['version']]);
    }

    #[Test]
    public function to_another_company_is_an_end_here_and_a_beginning_there_and_neither_tells_of_the_other(): void
    {
        $layla = $this->seated();
        $this->pastTheDoors(static fn () => $layla->employee()->firstOrFail()->update(['title_en' => 'Keeper of the invented matter', 'title_ar' => 'حافظة الأمر المخترع', 'about_en' => 'Knows the invented matter of ours', 'about_ar' => 'تعرف الأمر المخترع']));
        $with = ['lock_version' => $this->pastTheDoors(static fn () => $layla->refresh())->lock_version, 'office_id' => $this->theirsOffice->id, 'reason' => 'Invented'];
        $this->asks($this->insider, 'POST', "deployments/{$layla->id}/transfer", $with)->assertUnprocessable()->assertJsonPath('problems', ['office_is_not_there']);
        $this->asks($this->both, 'POST', "deployments/{$layla->id}/transfer", ['office_id' => $this->oursOffice->id] + $with)->assertUnprocessable()->assertJsonPath('problems', ['works_here_already']);
        $this->assertContains('state', $this->asks($this->both, 'GET', "deployments/{$layla->id}/moves?to=transfer&office_id={$this->theirsOffice->id}")->assertOk()->assertJsonPath('data.problems', [])->json('data.changes.*.what'));
        $this->assertSame(D::ACTIVE, $this->pastTheDoors(static fn () => $layla->refresh())->state);

        $began = $this->asks($this->both, 'POST', "deployments/{$layla->id}/transfer", $with)->assertCreated()->assertJsonPath('data.ended.state', 'retired')->assertJsonPath('data.began.state', 'draft')->json('data.began.deployment_id');
        $this->assertSame([], $this->asks($this->both, 'GET', 'layout')->json('data.seats'));

        $there = $this->pastTheDoors(static fn () => D::query()->with('employee')->findOrFail($began));
        $this->assertSame([$this->theirsOffice->id, 'Layla'], [(int) $there->office_id, $there->employee->name_en]);
        $this->assertNotSame((int) $layla->employee_id, (int) $there->employee_id);
        $this->assertEquals($layla->employee->look, $there->employee->look);
        $this->assertStringNotContainsStringIgnoringCase('invented matter', $there->employee->toJson());
        $this->assertStringNotContainsString('المخترع', $there->employee->toJson(JSON_UNESCAPED_UNICODE));

        foreach ([[$this->oursOffice, $this->theirsOffice, $began], [$this->theirsOffice, $this->oursOffice, $layla->id]] as [$office, $other, $number]) {
            $said = $this->pastTheDoors(static fn (): string => (string) WorkforceEvent::query()->where('office_id', $office->id)->get(['facts'])->toJson());
            $this->assertStringNotContainsString('transfer', $said);
            $this->assertStringNotContainsString('"office":'.$other->id, $said);
            $this->assertStringNotContainsString('"deployment":'.$number, $said);
        }
    }

    /**
     * The desks people sit at, each held to be in the house.
     *
     * @param  array<string, mixed>  $house
     * @return list<string>
     */
    private function desksOf(array $house): array
    {
        $there = Arr::flatten(data_get($house, 'layout.floors.*.rooms.*.pieces.*.id'));

        foreach ($house['seats'] as $seat) {
            $this->assertContains(explode(':', $seat['seat'])[0], $there);
        }

        return array_values(array_unique(array_column($house['seats'], 'seat')));
    }

    private function department(string $key): WorkforceDepartment
    {
        $this->inOffice($this->oursOffice, $this->both, fn (): array => app(DepartmentDesk::class)->open($this->oursOffice, [$key], $this->both));

        return $this->pastTheDoors(fn () => WorkforceDepartment::query()->where('office_id', $this->oursOffice->id)->where('key', $key)->sole());
    }

    /** Somebody at work in ours, with a desk. */
    private function seated(string $department = 'finance'): D
    {
        static $n = 0;
        $n++;
        $isFirst = $this->pastTheDoors(fn (): bool => D::query()->where('office_id', $this->oursOffice->id)->doesntExist());
        $one = $this->employ($this->oursOffice, as: $isFirst ? [] : ['name_en' => 'Invented '.$n, 'name_ar' => 'مخترع '.$n], state: D::APPROVED);
        $id = $this->department($department)->id;
        $this->pastTheDoors(fn () => $one->forceFill(['department_id' => $id, 'reviewer_user_id' => $this->owner->id])->save());
        $this->assertSame([], $this->inOffice($this->oursOffice, $this->both, fn (): array => app(StaffDesk::class)->move($one->refresh(), D::ACTIVE, $this->both)));

        return $one;
    }

    private function number(): int
    {
        return $this->pastTheDoors(fn (): int => (int) WorkforceLayout::query()->where('office_id', $this->oursOffice->id)->max('number'));
    }

    /**
     * @param  array<string, mixed>  $layout
     * @return array{0: int, 1: int}
     */
    private function place(array $layout, string $room): array
    {
        foreach ($layout['floors'] as $f => $floor) {
            foreach ($floor['rooms'] as $r => $one) {
                if ($one['id'] === $room) {
                    return [$f, $r];
                }
            }
        }

        $this->fail('There is no room '.$room);
    }

    /** @param  array<string, mixed>  $layout */
    private function write(array $layout, int $lock): TestResponse
    {
        return $this->asks($this->arranger, 'PUT', 'layout/draft', ['lock_version' => $lock, 'layout' => $layout]);
    }

    /** @param  array<string, mixed>  $with */
    private function asks(User $who, string $how, string $where, array $with = []): TestResponse
    {
        return $this->callAs($who, $how, "/api/v1/workforce/offices/{$this->oursOffice->id}/{$where}", $with);
    }
}
