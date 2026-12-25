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
        $draft = $this->asks($this->arranger, 'POST', 'layout/draft')->assertCreated()->assertJsonPath('data.problems', [])->assertJsonPath('data.would.move', [])->json('data');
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
        $law = $this->department('law');
        $before = $this->asks($this->both, 'GET', 'layout')->json('data');
        $told = $this->asks($this->both, 'GET', "deployments/{$layla->id}/moves?to=place&department_id={$law->id}")->assertOk()->assertJsonPath('data.problems', [])->json('data');
        $changes = array_column($told['changes'], null, 'what');
        $this->assertSame($law->id, $changes['department']['to']['id']);
        $this->assertSame([$law->name_en, $before['seats'][0]['seat']], [$changes['desk']['to']['label'], $changes['desk']['from']['seat']]);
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

        foreach ([[$this->oursOffice, $this->theirsOffice, $began], [$this->theirsOffice, $this->oursOffice, $layla->id]] as [$office, $other, $number]) {
            $said = $this->pastTheDoors(static fn (): string => (string) WorkforceEvent::query()->where('office_id', $office->id)->get(['facts'])->toJson());
            $this->assertStringNotContainsString('transfer', $said);
            $this->assertStringNotContainsString('"office":'.$other->id, $said);
            $this->assertStringNotContainsString('"deployment":'.$number, $said);
        }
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
