<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\LinkSecret;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\DataRooms\DataRooms;
use App\Domain\Legal\DataRooms\RoomGuests;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentPrivilege;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\LegalDataRoom;
use App\Models\LegalDataRoomDocument;
use App\Models\LegalDataRoomLink;
use App\Models\LegalDocument;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\KeepsLegalDocuments;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * A room of papers for somebody with no account: who makes one, what has to be agreed to before a
 * paper in it is seen, and what the link to it opens. What a copy carries is in {@see DataRoomCopiesTest}.
 *
 * This server has no printer here, so nothing that would be served is, and every refusal is one of
 * the room's own.
 */
final class DataRoomTest extends TestCase
{
    use EngagesAnAdviser;
    use KeepsLegalDocuments;
    use RefreshDatabase;
    use SignsInAfresh;

    private const RUNS_THE_ROOMS = [
        Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ADVISORS, Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
    ];

    private User $manager;

    private LegalDocument $licence;

    private LegalDocument $agreement;

    protected function setUp(): void
    {
        parent::setUp();
        config(['premier.exports.chromium_binary' => '/nonexistent']);
        $this->keepLegalDocuments();
        $this->manager = $this->person([...self::RUNS_THE_ROOMS, Permissions::LEGAL_APPROVE_ACTIONS]);
        $this->licence = $this->filed('The trade licence', DocumentCategory::COMMERCIAL_LICENCE);
        $this->agreement = $this->filed('Agreement with Sample Distribution', DocumentCategory::CONTRACT);
    }

    // ── Making one ────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_room_is_made_by_whoever_runs_the_advisers_with_the_password_asked_again(): void
    {
        $this->callAs($this->clerk(), 'POST', $this->rooms(), $this->terms())->assertForbidden();
        $this->callAs($this->manager, 'POST', $this->rooms(), $this->terms(), freshPassword: false)->assertForbidden()->assertJsonPath('error', 'reauth_required');
        self::assertDatabaseCount('legal_data_rooms', 0);

        $made = $this->callAs($this->manager, 'POST', $this->rooms(), $this->terms())->assertCreated()
            ->assertJsonPath('data.name', 'Papers for a loan')
            ->assertJsonPath('data.recipient', 'Cobble Bank')
            ->assertJsonPath('data.purpose', 'To consider a loan')
            ->assertJsonPath('data.from', $this->terms()['from'])
            ->assertJsonPath('data.until', $this->terms()['until'])
            ->assertJsonPath('data.made_by', $this->manager->name)
            ->assertJsonPath('data.state', LegalDataRoom::PREPARING);
        $room = '/'.$made->json('data.id');

        // The same is asked for everything that changes one.
        foreach ([
            ['PATCH', $room, ['name' => 'Other papers']],
            ['POST', $room.'/documents', ['document_id' => $this->licence->id, 'allows' => LegalDataRoomDocument::VIEW]],
            ['POST', $room.'/release', []],
            ['POST', $room.'/links', ['holder' => 'R. Cobble']],
            ['POST', $room.'/end', ['reason' => 'It is over.']],
        ] as [$method, $where, $body]) {
            $this->callAs($this->manager, $method, $this->rooms($where), $body, freshPassword: false)->assertForbidden()->assertJsonPath('error', 'reauth_required');
        }

        // The people of another business have a room of nothing by this number, under either address.
        $elsewhere = $this->person(self::RUNS_THE_ROOMS, $this->harbour, $this->harbourBooks);
        $this->callAs($elsewhere, 'GET', $this->rooms($room))->assertNotFound();
        $this->callAs($elsewhere, 'GET', '/api/v1/legal/entities/'.$this->harbour->id.'/data-rooms'.$room)->assertNotFound();
        self::assertSame([], $this->callAs($elsewhere, 'GET', '/api/v1/legal/entities/'.$this->harbour->id.'/data-rooms')->assertOk()->json('data'));
    }

    /**
     * @param  array<string, mixed>  $terms
     * @param  list<string>  $problems
     */
    #[Test]
    #[DataProvider('termsNoRoomIsMadeOn')]
    public function a_room_says_what_it_is_for_and_when_it_closes(array $terms, array $problems): void
    {
        $day = static fn (int $from): string => now('Asia/Kuwait')->addDays($from)->toDateString();
        $terms = array_map(static fn (mixed $said): mixed => is_int($said) ? $day($said) : $said, $terms);

        $this->callAs($this->manager, 'POST', $this->rooms(), [...$this->terms(), ...$terms])->assertUnprocessable()->assertJsonPath('problems', $problems);
        self::assertDatabaseCount('legal_data_rooms', 0);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: list<string>}> a number is a day, counted from today */
    public static function termsNoRoomIsMadeOn(): array
    {
        return [
            'a purpose that says nothing' => [['purpose' => 'A loan'], ['purpose_too_short']],
            'the last day before the first' => [['from' => 5, 'until' => 4], ['ends_before_it_begins']],
            'a last day that has passed' => [['from' => -5, 'until' => -1], ['end_has_passed']],
            'open for longer than anything needs' => [['until' => 181], ['end_too_far_away']],
        ];
    }

    // ── Agreeing to what goes out ─────────────────────────────────────────────────────

    #[Test]
    public function nothing_in_a_room_is_seen_before_somebody_agreed_to_that_very_paper(): void
    {
        $asks = $this->person(self::RUNS_THE_ROOMS);
        $room = '/'.$this->callAs($asks, 'POST', $this->rooms(), $this->terms([$this->may($this->licence, LegalDataRoomDocument::VIEW)]))->assertCreated()->json('data.id');
        $this->callAs($asks, 'POST', $this->rooms($room.'/links'), ['holder' => 'R. Cobble'])->assertUnprocessable()->assertJsonPath('problems', ['not_released_yet']);

        // Whoever may not agree to it asks for it, and it goes on waiting.
        $waiting = $this->callAs($asks, 'POST', $this->rooms($room.'/release'))->assertOk()->assertJsonPath('meta.waits_for_approval', true)->assertJsonPath('data.state', LegalDataRoom::PREPARING);
        $asked = Approval::query()->findOrFail($waiting->json('meta.approval_id'));
        self::assertSame(ApprovalOperation::DOCUMENT_SHARE_EXTERNAL, $asked->operation);
        self::assertSame(
            [[(int) $this->licence->id, $this->licence->attachment->sha256, LegalDataRoomDocument::VIEW]],
            array_map(static fn (array $one): array => [$one['document_id'], $one['sha256'], $one['allows']], $asked->payload['documents']),
        );
        $this->callAs($this->manager, 'POST', '/api/v1/legal/approvals/'.$asked->id.'/approval', ['seen_digest' => $asked->payload_digest])->assertOk();

        $secret = $this->linkTo($room);
        self::assertSame(['The trade licence'], $this->guest($secret)->assertOk()->assertJsonPath('data.holder', 'R. Cobble')->json('data.documents.*.title'));

        // Put in afterwards, a paper is written down and goes to nobody.
        $added = (int) collect($this->callAs($asks, 'POST', $this->rooms($room.'/documents'), $this->may($this->agreement, LegalDataRoomDocument::DOWNLOAD, 3))
            ->assertCreated()->json('data.documents'))->firstWhere('document_id', $this->agreement->id)['id'];
        $written = AuditLog::query()->where('action', DataRooms::DOCUMENT_ADDED)->latest('id')->firstOrFail();
        self::assertSame((int) $asks->id, (int) $written->user_id);
        self::assertEquals(
            ['document_id' => (int) $this->agreement->id, 'version' => 1, 'sha256' => $this->agreement->attachment->sha256, 'allows' => LegalDataRoomDocument::DOWNLOAD, 'download_limit' => 3],
            array_diff_key($written->context, ['legal_entity_id' => true]),
        );
        self::assertSame(['The trade licence'], $this->guest($secret)->assertOk()->json('data.documents.*.title'));
        $this->guest($secret, 'GET', '/documents/'.$added)->assertForbidden()->assertJsonPath('error', 'not_in_this_room');

        $this->callAs($this->manager, 'POST', $this->rooms($room.'/release'))->assertOk()->assertJsonPath('meta.waits_for_approval', false);
        self::assertSame(['The trade licence', 'Agreement with Sample Distribution'], $this->guest($secret)->assertOk()->json('data.documents.*.title'));

        // Taken out, it is gone from every link at once.
        $this->callAs($asks, 'POST', $this->rooms($room.'/documents/'.$added.'/removal'))->assertOk();
        $this->guest($secret, 'GET', '/documents/'.$added)->assertForbidden()->assertJsonPath('error', 'not_in_this_room');
        self::assertSame(['The trade licence'], $this->guest($secret)->assertOk()->json('data.documents.*.title'));
    }

    #[Test]
    public function what_may_not_go_out_is_not_put_in_and_stops_going_out_once_it_may_not(): void
    {
        [$room, $kept, , $secret] = $this->roomBehindALink($this->licence);
        $where = '/'.$room->id;
        $there = $this->filed('Licence of the harbour', DocumentCategory::COMMERCIAL_LICENCE, elsewhere: true);
        $counsel = $this->person([...self::RUNS_THE_ROOMS, Permissions::LEGAL_VIEW_PRIVILEGED]);
        app(DocumentPrivilege::class)->mark(LegalDocument::query()->findOrFail($this->agreement->id), 'Written by counsel', null, $counsel);

        foreach ([[$this->manager, $there, 'paper_unknown'], [$this->manager, $this->agreement, 'paper_unknown'], [$counsel, $this->agreement, 'paper_privileged']] as [$by, $paper, $why]) {
            $this->callAs($by, 'POST', $this->rooms($where.'/documents'), $this->may($paper, LegalDataRoomDocument::VIEW))->assertUnprocessable()->assertJsonPath('problems', [$why]);
        }

        // Whoever may not take the file themselves does not send it to somebody else.
        $this->callAs($this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ADVISORS]), 'POST', $this->rooms($where.'/documents'), $this->may($this->licence, LegalDataRoomDocument::VIEW))
            ->assertUnprocessable()->assertJsonPath('problems', ['paper_unknown']);

        self::assertSame(['The trade licence'], $this->guest($secret)->assertOk()->json('data.documents.*.title'));
        $this->licence->update(['state' => LegalDocument::RETIRED]);
        $this->guest($secret)->assertOk()->assertJsonPath('data.documents.0.opens', false);
        // What is the matter with it is for whoever shared it.
        $this->guest($secret, 'GET', '/documents/'.$kept->id)->assertForbidden()->assertJsonPath('error', 'not_available');
        self::assertSame('paper_retired', $this->turnedAway()->context['why']);
        self::assertSame(['paper_retired'], $this->callAs($this->manager, 'GET', $this->rooms($where))->assertOk()->json('data.documents.0.in_the_way.*.key'));
    }

    // ── The link ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_link_is_a_word_nobody_guesses_shown_once_and_kept_nowhere(): void
    {
        [$room, , $link] = $this->roomBehindALink($this->licence);
        $issued = $this->callAs($this->manager, 'POST', $this->rooms('/'.$room->id.'/links'), ['holder' => 'R. Cobble'])->assertCreated();
        self::assertStringContainsString('no-store', (string) $issued->headers->get('Cache-Control'));

        // After the sign a browser keeps to itself, so that no address and no log holds it.
        [$page, $secret] = explode('#', (string) $issued->json('data.link'));
        self::assertSame(url('/room'), $page);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{64,}$/', $secret);
        self::assertCount(500, array_unique(array_map(static fn (): string => LinkSecret::make(), range(1, 500))));

        $kept = LegalDataRoomLink::query()->withoutLegalEntityScope()->findOrFail($issued->json('data.id'));
        self::assertSame(LinkSecret::digest($secret), $kept->token_hash);
        self::assertStringNotContainsString($secret, json_encode([$kept->getAttributes(), AuditLog::query()->get()->toArray()], JSON_THROW_ON_ERROR));
        $this->callAs($this->manager, 'GET', $this->rooms('/'.$room->id))->assertOk()->assertDontSee($secret)->assertDontSee($kept->token_hash);

        $this->expectException(UniqueConstraintViolationException::class);
        LegalDataRoomLink::query()->withoutLegalEntityScope()->whereKey($link->id)->update(['token_hash' => $kept->token_hash]);
    }

    #[Test]
    public function a_link_opens_the_papers_of_its_own_room_and_no_other_whatever_is_asked(): void
    {
        [, $own, , $secret] = $this->roomBehindALink($this->licence, paper: ['allows' => LegalDataRoomDocument::VIEW, 'download_limit' => null]);
        [$next, $beside] = $this->roomBehindALink($this->agreement, ['name' => 'Papers for the auditor']);
        [$there, $theirs, , $their] = $this->roomBehindALink($this->filed('Licence of the harbour', DocumentCategory::COMMERCIAL_LICENCE, elsewhere: true), ['name' => 'Papers of the harbour']);

        // A paper of the next room, one of another business, and one that is nobody's.
        foreach ([$beside->id, $theirs->id, 999_999] as $number) {
            $this->guest($secret, 'GET', '/documents/'.$number)->assertForbidden()->assertJsonPath('error', 'not_in_this_room');
            $this->guest($secret, 'POST', '/documents/'.$number.'/copy')->assertForbidden()->assertJsonPath('error', 'not_in_this_room');
        }

        // Nothing sent along with the link says which room it is.
        foreach ([$next, $there] as $another) {
            $sent = '?'.http_build_query(['legal_entity_id' => $another->legal_entity_id, 'entity' => $another->legal_entity_id, 'data_room_id' => $another->id, 'room' => $another->id]);
            $this->guest($secret, 'GET', $sent)->assertOk()->assertJsonPath('data.name', 'Papers for a loan')->assertJsonPath('data.shared_by.name', 'Cedarline Trading');
            $this->guest($secret, 'GET', '/documents/'.$theirs->id.$sent)->assertForbidden()->assertJsonPath('error', 'not_in_this_room');
        }

        self::assertSame(['Licence of the harbour'], $this->guest($their)->assertOk()->assertJsonPath('data.shared_by.name', 'Harbour Supplies')->json('data.documents.*.title'));
        $this->guest($their, 'GET', '/documents/'.$own->id)->assertForbidden()->assertJsonPath('error', 'not_in_this_room');
    }

    /**
     * @param  array<string, mixed>  $room
     * @param  array<string, mixed>  $link
     */
    #[Test]
    #[DataProvider('whatOpensNothing')]
    public function a_link_that_opens_nothing_says_so_and_no_more_and_the_log_says_why(array $room, array $link, string $why): void
    {
        $times = static fn (array $said): array => array_map(static fn (mixed $one): mixed => is_int($one) ? now()->addDays($one) : $one, $said);
        [$made, $kept, , $secret] = $this->roomBehindALink($this->licence, $times($room), link: $times($link));

        if ($why === 'turned_off') {
            $this->callAs($this->clerk(), 'PUT', '/api/v1/legal/modules/'.CapabilityRegister::DATA_ROOM, ['on' => false, 'legal_entity_id' => $this->cedar->id])->assertOk();
        }

        // The answer is the one a word gets that never was a link.
        $nobodys = $this->guest(LinkSecret::make())->assertNotFound()->getContent();
        self::assertNull($this->turnedAway()->subject_id);

        foreach ([['GET', ''], ['GET', '/documents/'.$kept->id], ['POST', '/documents/'.$kept->id.'/copy']] as [$method, $what]) {
            self::assertSame($nobodys, $this->guest($secret, $method, $what)->assertNotFound()->getContent());
            $noted = $this->turnedAway();
            self::assertSame([LegalDataRoom::class, (string) $made->id, $why], [$noted->subject_type, (string) $noted->subject_id, $noted->context['why']]);
        }

        // What was shared, with whom and until when is read long after it stopped being open.
        self::assertDatabaseHas('legal_data_rooms', ['id' => $made->id, 'recipient' => 'Cobble Bank']);
        self::assertDatabaseHas('legal_data_room_documents', ['id' => $kept->id, 'removed_at' => null, 'downloads' => 0]);
        self::assertDatabaseHas('legal_data_room_links', ['legal_data_room_id' => $made->id, 'first_opened_at' => null]);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: string}> a number is a day, counted from today */
    public static function whatOpensNothing(): array
    {
        return [
            'the link has ended' => [[], ['expires_at' => -1], 'link_expired'],
            'the link was taken back' => [[], ['revoked_at' => 0], 'link_revoked'],
            'the room is over' => [['opens_at' => -9, 'closes_at' => -1], [], 'room_over'],
            'the room was ended' => [['ended_at' => 0, 'ended_reason' => 'The loan was given.'], [], 'room_ended'],
            'nobody has agreed to the room' => [['released_at' => null], [], 'room_preparing'],
            'the room has not begun' => [['opens_at' => 1], [], 'room_not_begun'],
            'rooms are turned off for the business' => [[], [], 'turned_off'],
        ];
    }

    #[Test]
    public function ending_a_room_or_taking_a_link_back_holds_from_the_next_request(): void
    {
        [$room, , $link, $secret] = $this->roomBehindALink($this->licence);
        $where = '/'.$room->id;
        $second = $this->linkTo($where);
        $this->guest($secret)->assertOk();
        $this->guest($second)->assertOk();

        $this->callAs($this->manager, 'POST', $this->rooms($where.'/links/'.$link->id.'/revocation'))->assertOk();
        $this->guest($secret)->assertNotFound();
        $this->guest($second)->assertOk();

        $this->callAs($this->manager, 'POST', $this->rooms($where.'/end'), ['reason' => 'The loan was given.'])->assertOk()
            ->assertJsonPath('data.state', LegalDataRoom::ENDED)->assertJsonPath('data.ended_reason', 'The loan was given.')->assertJsonPath('data.ended_by', $this->manager->name);
        $this->guest($second)->assertNotFound();

        // It is over, and it is on record.
        $this->callAs($this->manager, 'POST', $this->rooms($where.'/links'), ['holder' => 'R. Cobble'])->assertUnprocessable()->assertJsonPath('problems', ['room_is_over']);
        self::assertSame(['The trade licence'], $this->callAs($this->manager, 'GET', $this->rooms($where))->assertOk()->json('data.documents.*.title'));
    }

    // ── What may be done with a paper ─────────────────────────────────────────────────

    #[Test]
    public function a_paper_shared_to_be_read_is_not_handed_over_by_its_address(): void
    {
        foreach ([LegalDataRoomDocument::VIEW, LegalDataRoomDocument::PRINT] as $allows) {
            [$room, $kept, , $secret] = $this->roomBehindALink($this->licence, paper: ['allows' => $allows, 'download_limit' => null]);

            $this->guest($secret, 'POST', '/documents/'.$kept->id.'/copy')->assertForbidden()->assertJsonPath('error', 'not_to_be_taken_away');
            self::assertSame([(string) $room->id, 'not_to_be_taken_away', (int) $this->licence->id], [(string) $this->turnedAway()->subject_id, $this->turnedAway()->context['why'], $this->turnedAway()->context['document_id']]);
            // The page itself asks this server for the paper, and it is stamped or not given at all.
            $this->guest($secret, 'GET', '/documents/'.$kept->id)->assertStatus(503)->assertJsonPath('error', 'not_available');
            self::assertSame('no_printer', $this->turnedAway()->context['why']);
        }
    }

    #[Test]
    public function one_copy_more_than_was_agreed_is_refused_and_two_at_once_are_one(): void
    {
        [, $kept, , $secret] = $this->roomBehindALink($this->licence, paper: ['download_limit' => 3, 'downloads' => 2]);
        $this->guest($secret)->assertOk()->assertJsonPath('data.documents.0.downloads_left', 1);

        // Two requests that both found one copy left.
        app(LegalEntityContext::class)->runOnly((int) $this->cedar->id, function () use ($kept): void {
            [$one, $other] = [LegalDataRoomDocument::query()->findOrFail($kept->id), LegalDataRoomDocument::query()->findOrFail($kept->id)];
            self::assertSame([1, 1], [$one->downloadsLeft(), $other->downloadsLeft()]);
            self::assertSame([true, false], [app(RoomGuests::class)->count($one), app(RoomGuests::class)->count($other)]);
        });
        self::assertDatabaseHas('legal_data_room_documents', ['id' => $kept->id, 'downloads' => 3]);

        $refused = $this->guest($secret, 'POST', '/documents/'.$kept->id.'/copy')->assertForbidden()->assertJsonPath('error', 'allowance_used');
        self::assertStringContainsString('3', $refused->json('message'));
        self::assertStringContainsString('3', $refused->json('message_ar'));
        self::assertSame('allowance_used', $this->turnedAway()->context['why']);
        $this->guest($secret)->assertOk()->assertJsonPath('data.documents.0.downloads_left', 0);
    }

    // ── What is said, and what is written down ────────────────────────────────────────

    #[Test]
    public function every_answer_about_a_room_says_what_sharing_cannot_prevent(): void
    {
        $limits = ['text' => __('legal_data_rooms.limits', locale: 'en'), 'text_ar' => __('legal_data_rooms.limits', locale: 'ar')];
        $by = fn (string $method, string $where = '', array $body = []): TestResponse => $this->callAs($this->manager, $method, $this->rooms($where), $body)->assertSuccessful()->assertJsonPath('meta.limits', $limits);

        $by('GET');
        $made = $by('POST', '', $this->terms([$this->may($this->licence, LegalDataRoomDocument::VIEW)]));
        $room = '/'.$made->json('data.id');
        $by('PATCH', $room, ['name' => 'Papers for the loan']);
        $by('GET', $room);
        $added = $by('POST', $room.'/documents', $this->may($this->agreement, LegalDataRoomDocument::VIEW));
        $by('POST', $room.'/documents/'.$added->json('data.documents.1.id').'/removal');
        $by('POST', $room.'/release');
        // Said once more beside the link, before anybody passes it on.
        $issued = $by('POST', $room.'/links', ['holder' => 'R. Cobble']);
        $by('GET', $room.'/activity');
        $by('GET', $room.'/proof');

        $told = $this->guest(explode('#', (string) $issued->json('data.link'))[1])->assertOk();
        self::assertSame(['text' => __('legal_data_rooms.limits_for_guest', locale: 'en'), 'text_ar' => __('legal_data_rooms.limits_for_guest', locale: 'ar')], $told->json('meta.limits'));
        self::assertStringContainsString('no-store', (string) $told->headers->get('Cache-Control'));
        self::assertSame('no-referrer', $told->headers->get('Referrer-Policy'));

        $by('POST', $room.'/links/'.$issued->json('data.id').'/revocation');
        $by('POST', $room.'/end', ['reason' => 'The loan was given.']);
    }

    #[Test]
    public function whoever_was_let_in_or_turned_away_is_on_the_log_of_the_room(): void
    {
        [$room, $kept, , $secret] = $this->roomBehindALink($this->agreement, paper: ['allows' => LegalDataRoomDocument::VIEW, 'download_limit' => null], link: ['expires_at' => now()->addHour()]);
        $where = '/'.$room->id;
        $this->guest($secret)->assertOk();
        $this->guest($secret, 'POST', '/documents/'.$kept->id.'/copy')->assertForbidden();
        $this->travel(2)->hours();
        $this->guest($secret)->assertNotFound();

        $log = $this->callAs($this->manager, 'GET', $this->rooms($where.'/activity'))->assertOk();
        self::assertSame([RoomGuests::REFUSED, RoomGuests::REFUSED, RoomGuests::ENTERED], $log->json('data.*.action'));
        self::assertSame(['link_expired', 'not_to_be_taken_away', null], $log->json('data.*.why.key'));
        self::assertSame(['The link had ended', 'It may be read here and not saved', null], $log->json('data.*.why.name'));
        // A guest has no account here: what they are called is what their link says.
        self::assertSame(['R. Cobble', 'R. Cobble', 'R. Cobble'], $log->json('data.*.through'));
        self::assertSame([null, null, null], $log->json('data.*.by'));
        self::assertSame('Agreement with Sample Distribution', $log->json('data.1.document.title'));

        // It is read by whoever runs the rooms of this business, and what they may not be told is not in it either.
        $this->callAs($this->clerk(), 'GET', $this->rooms($where.'/activity'))->assertForbidden();
        $this->callAs($this->person(self::RUNS_THE_ROOMS, $this->harbour, $this->harbourBooks), 'GET', $this->rooms($where.'/activity'))->assertNotFound();
        $adviser = $this->adviserFromOutside();
        $this->engage($adviser, $this->cedar);
        $this->callAs($adviser, 'GET', $this->rooms($where.'/activity'))->assertForbidden();

        $runs = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ADVISORS]);
        $masked = $this->callAs($runs, 'GET', $this->rooms($where.'/activity'))->assertOk()->assertDontSee('Sample Distribution');
        self::assertTrue($masked->json('data.1.document.masked'));

        foreach (['', '/proof', '/proof?sha256='.$kept->sha256] as $page) {
            $this->callAs($runs, 'GET', $this->rooms($where.$page))->assertOk()->assertDontSee('Sample Distribution')->assertJsonPath('data.documents.0.masked', true);
        }
    }

    /** A program that tries words by the thousand writes one line an hour, and not one for each. */
    #[Test]
    public function a_word_that_is_nobodys_link_is_noted_once_an_hour(): void
    {
        $noted = static fn (): int => AuditLog::query()->where('action', RoomGuests::REFUSED)->whereNull('subject_id')->count();
        $this->guest(LinkSecret::make())->assertNotFound();
        $this->guest('')->assertNotFound();
        self::assertSame(1, $noted());
        self::assertSame('link_unknown', $this->turnedAway()->context['why']);

        $this->travel(61)->minutes();
        $this->guest(LinkSecret::make())->assertNotFound();
        self::assertSame(2, $noted());
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    private function rooms(string $rest = ''): string
    {
        return '/api/v1/legal/entities/'.$this->cedar->id.'/data-rooms'.$rest;
    }

    /**
     * @param  list<array<string, mixed>>  $documents
     * @return array<string, mixed>
     */
    private function terms(array $documents = []): array
    {
        return [
            'name' => 'Papers for a loan', 'recipient' => 'Cobble Bank', 'purpose' => 'To consider a loan',
            'from' => now('Asia/Kuwait')->toDateString(), 'until' => now('Asia/Kuwait')->addDays(20)->toDateString(),
            'documents' => $documents,
        ];
    }

    /** @return array<string, mixed> */
    private function may(LegalDocument $paper, string $allows, ?int $copies = null): array
    {
        return ['document_id' => (int) $paper->id, 'allows' => $allows, 'download_limit' => $copies];
    }

    /** The word of a new link to a room somebody agreed to. */
    private function linkTo(string $room): string
    {
        return explode('#', (string) $this->callAs($this->manager, 'POST', $this->rooms($room.'/links'), ['holder' => 'R. Cobble'])->assertCreated()->json('data.link'))[1];
    }

    /** Somebody with a link and no account. */
    private function guest(string $secret, string $method = 'GET', string $what = ''): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->withHeader('X-Room-Key', $secret)->json($method, '/api/v1/outside/room'.$what);
    }

    private function turnedAway(): AuditLog
    {
        return AuditLog::query()->where('action', RoomGuests::REFUSED)->latest('id')->firstOrFail();
    }

    private function filed(string $title, string $kind, bool $elsewhere = false): LegalDocument
    {
        $entity = $elsewhere ? $this->harbour : $this->cedar;
        $by = $this->person([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES], $entity, $elsewhere ? $this->harbourBooks : $this->cedarBooks);
        $id = $this->callAs($by, 'POST', $this->documentsUrl($entity), ['file' => $this->paper($this->pdf([$title]), 'paper.pdf'), 'title' => $title, 'classification' => $kind])->assertCreated()->json('data.id');

        return LegalDocument::query()->withoutLegalEntityScope()->findOrFail($id);
    }
}
