<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Attachments\Attachments;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentPrivilege;
use App\Domain\Legal\Documents\DocumentRegister;
use App\Domain\Notifications\NotificationTypes;
use App\Models\AuditLog;
use App\Models\LegalDocument;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\KeepsLegalDocuments;
use Tests\TestCase;

/**
 * A copy without a few words says all the rest, so it is privileged with the paper it was made from,
 * whichever of the two came first.
 */
final class RedactedCopyPrivilegeTest extends TestCase
{
    use EngagesAnAdviser;
    use KeepsLegalDocuments;
    use RefreshDatabase;

    private User $counsel;

    private LegalDocument $agreement;

    private LegalDocument $copy;

    protected function setUp(): void
    {
        parent::setUp();
        config(['premier.exports.chromium_binary' => '/nonexistent']);
        $this->keepLegalDocuments();
        $this->counsel = $this->person([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::LEGAL_VIEW_PRIVILEGED, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
        ]);
        $this->agreement = $this->filed('Agreement with Sample Distribution');
        $this->copy = $this->filed('Agreement, redacted copy', from: $this->agreement);
    }

    #[Test]
    public function marking_a_paper_closes_the_copies_made_from_it_to_everybody_it_closes_the_paper_to(): void
    {
        $later = $this->filed('Agreement, redacted copy, second version', supersedes: $this->copy);
        $shorter = $this->filed('Agreement, shorter copy', from: $this->copy);
        $other = $this->filed('The trade licence');
        $all = [$this->agreement, $this->copy, $later, $shorter, $other];
        $rooms = array_map(fn (LegalDocument $paper): array => $this->roomBehindALink($paper), $all);
        $adviser = $this->adviserFromOutside()->fresh();
        $engagement = $this->engage($adviser, $this->cedar);
        foreach ($all as $paper) {
            $this->assign($engagement, 'document', (int) $paper->id);
        }
        $colleague = $this->clerk();
        $told = $this->toldOfItsLastDay($colleague, $this->copy);

        $seenBy = function (User $reader) use ($all): array {
            $listed = $this->actingAs($reader)->getJson($this->documentsUrl())->assertOk()->json('data.*.id');

            foreach ($all as $paper) {
                $this->actingAs($reader)->getJson($this->documentsUrl().'/'.$paper->id)->assertStatus(in_array((int) $paper->id, $listed, true) ? 200 : 404);
            }

            return collect($listed)->sort()->values()->all();
        };
        $inTheirRooms = fn (): array => array_map(fn (array $room): array => (array) $this->guest($room[3])->assertOk()->json('data.documents.*.title'), $rooms);
        $everything = array_map(static fn (LegalDocument $paper): int => (int) $paper->id, $all);
        self::assertSame([$everything, $everything], [$seenBy($adviser), $seenBy($colleague)]);
        self::assertSame(array_map(static fn (LegalDocument $paper): array => [$paper->title], $all), $inTheirRooms());
        self::assertSame([$told], $this->noticesOf($colleague));

        $marked = $this->marks($this->agreement)->assertOk()->assertJsonPath('data.is_privileged', true)->assertJsonPath('data.redacted_copies_marked', 3);
        self::assertFalse($marked->json('data.is_redacted_copy'));

        self::assertSame([[(int) $other->id], [(int) $other->id]], [$seenBy($adviser), $seenBy($colleague)]);
        self::assertSame([[], [], [], [], ['The trade licence']], $inTheirRooms());
        self::assertSame([], $this->noticesOf($colleague));
        foreach (array_slice($rooms, 0, 4) as [, $kept, , $secret]) {
            $this->guest($secret, '/documents/'.$kept->id)->assertForbidden();
        }

        $copies = [(int) $this->copy->id, (int) $later->id, (int) $shorter->id];
        $written = AuditLog::query()->where('action', DocumentPrivilege::MARKED)->sole();
        self::assertSame([[(int) $this->agreement->id, ...$copies], $copies], [$written->context['versions'], $written->context['redacted_copies']]);
    }

    #[Test]
    public function each_copy_is_lifted_by_itself_and_one_marked_for_its_own_reason_keeps_it(): void
    {
        $another = $this->filed('Agreement, another copy', from: $this->agreement);
        $this->marks($another, 'It names a witness')->assertOk()->assertJsonPath('data.redacted_copies_marked', 0)->assertJsonPath('data.is_redacted_copy', true);
        self::assertNull($this->stands($this->agreement), 'marking a copy says nothing of the paper it was made from');

        $this->marks($this->agreement, 'Written by counsel')->assertOk()->assertJsonPath('data.redacted_copies_marked', 1);
        self::assertSame(['Written by counsel', 'Written by counsel', 'It names a witness'], [$this->stands($this->agreement), $this->stands($this->copy), $this->stands($another)]);

        $this->lifts($this->agreement)->assertOk()->assertJsonPath('data.is_privileged', false)->assertJsonMissingPath('data.redacted_copies_marked');
        self::assertSame([null, 'Written by counsel', 'It names a witness'], [$this->stands($this->agreement), $this->stands($this->copy), $this->stands($another)]);
        $this->actingAs($this->clerk())->getJson($this->documentsUrl().'/'.$this->copy->id)->assertNotFound();

        $this->lifts($this->copy)->assertOk();
        $this->actingAs($this->clerk())->getJson($this->documentsUrl().'/'.$this->copy->id)->assertOk();
        self::assertSame('It names a witness', $this->stands($another));
    }

    /** What was marked before a copy went with its paper, as the upgrade finds it. */
    #[Test]
    public function a_copy_made_before_its_paper_was_marked_is_marked_by_the_upgrade_unless_somebody_lifted_it(): void
    {
        $version = $this->filed('Agreement, redacted copy, second version', supersedes: $this->copy);
        $ofTheCopy = $this->filed('Agreement, shorter copy', from: $version);
        $lifted = $this->filed('Agreement, copy for the bank', from: $this->agreement);
        $madeFromTheLifted = $this->filed('Agreement, copy for the bank, shorter', from: $lifted);
        $licence = $this->filed('The trade licence');
        $ofTheLicence = $this->filed('The trade licence, redacted copy', from: $licence);
        $told = $this->toldOfItsLastDay($this->clerk(), $this->copy);

        // Once lifted before its paper was marked, which says nothing of what it is with the paper marked.
        $this->travel(-2)->days();
        $this->marks($this->copy)->assertOk();
        $this->lifts($this->copy)->assertOk();
        $this->travelBack();

        $this->marks($this->agreement, 'Written by counsel')->assertOk();
        $this->lifts($lifted)->assertOk();
        $this->lifts($madeFromTheLifted)->assertOk();
        $open = [$this->copy->id, $version->id, $ofTheCopy->id];
        DB::table('legal_documents')->whereIn('id', $open)
            ->update(['privileged_at' => null, 'privileged_by' => null, 'privilege_reason' => null, 'privileged_for_case_id' => null]);
        DB::table('notifications')->where('id', $told)->update(['also_requires' => '[]']);
        $before = DB::table('audit_logs')->count();

        (require database_path('migrations/2027_04_15_092000_a_redacted_copy_is_privileged_with_its_source.php'))->up();

        $source = DB::table('legal_documents')->find($this->agreement->id);
        foreach ($open as $paper) {
            $now = DB::table('legal_documents')->find($paper);
            self::assertSame(
                [$source->privileged_at, (int) $this->counsel->id, 'Written by counsel'],
                [$now->privileged_at, (int) $now->privileged_by, $now->privilege_reason],
                'as one made afterwards would have been',
            );
        }
        self::assertSame([null, null, null, null], array_map($this->stands(...), [$lifted, $madeFromTheLifted, $licence, $ofTheLicence]));
        self::assertSame([], $this->noticesOf($this->clerk()));
        self::assertSame($before, DB::table('audit_logs')->count());
    }

    /** Between reading what a paper is and keeping a copy of it, nobody marks the paper. */
    #[Test]
    public function a_copy_being_kept_holds_the_paper_as_it_was_read(): void
    {
        DB::enableQueryLog();
        $this->filed('Agreement, another copy', from: $this->agreement);
        $asked = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();

        self::assertNotSame([], preg_grep('/privileged_at.*"legal_documents".*for share$/s', $asked));
    }

    private function filed(string $title, ?LegalDocument $from = null, ?LegalDocument $supersedes = null): LegalDocument
    {
        $this->actingAs($this->counsel);
        $file = app(Attachments::class)->storeForLegalEntity(
            (int) $this->cedar->id, $this->counsel, [(int) $this->cedarBooks->id], $this->paper($this->pdf([$title]), 'paper.pdf'),
        );
        [$document, $problems] = app(DocumentRegister::class)->record([
            'legal_entity_id' => (int) $this->cedar->id, 'classification' => DocumentCategory::CONTRACT, 'title' => $title, 'title_ar' => 'مستند',
            ...($supersedes === null ? [] : ['supersedes_id' => (int) $supersedes->id]),
            ...($from === null ? [] : [
                'redacted_from_id' => (int) $from->id, 'redacted_from_sha256' => $from->attachment->sha256,
                'redaction' => ['passages' => 1, 'places' => 1, 'kinds' => ['name' => 1], 'reason' => 'For a bank'],
            ]),
        ], $this->counsel, $file);
        self::assertSame([], $problems);

        return $document->load('attachment');
    }

    private function toldOfItsLastDay(User $reader, LegalDocument $paper): int
    {
        return (int) Notification::query()->create([
            'user_id' => $reader->id, 'legal_entity_id' => $paper->legal_entity_id, 'type' => NotificationTypes::LEGAL_RENEWAL_DUE, 'severity' => 'warning',
            'title' => 'It ends soon', 'title_ar' => 'ينتهي قريباً', 'data' => ['kind' => 'document', 'record_id' => (string) $paper->id], 'dedupe_key' => 'fixture:'.$paper->id,
        ])->id;
    }

    /** @return list<int> */
    private function noticesOf(User $reader): array
    {
        return $this->actingAs($reader)->getJson('/api/v1/notifications')->assertOk()->json('data.*.id');
    }

    private function guest(string $secret, string $what = ''): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->flushHeaders()->withHeader('X-Room-Key', $secret)->getJson('/api/v1/outside/room'.$what);
    }

    private function marks(LegalDocument $paper, string $why = 'Written by counsel'): TestResponse
    {
        return $this->actingAs($this->counsel)->postJson($this->documentsUrl().'/'.$paper->id.'/privilege', ['reason' => $why]);
    }

    private function lifts(LegalDocument $paper): TestResponse
    {
        return $this->actingAs($this->counsel)->postJson($this->documentsUrl().'/'.$paper->id.'/privilege-lift', ['reason' => 'It was published']);
    }

    /** Why it is privileged as it stands, or null. */
    private function stands(LegalDocument $paper): ?string
    {
        return DB::table('legal_documents')->where('id', $paper->id)->value('privilege_reason');
    }
}
