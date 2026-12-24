<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\LinkSecret;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\AdviserAssignment;
use App\Models\AdvisorAccountEvent;
use App\Models\AdvisorStanding;
use App\Models\Jurisdiction;
use App\Models\LegalDataRoom;
use App\Models\LegalDataRoomDocument;
use App\Models\LegalDataRoomLink;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\Role;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Somebody from outside, engaged for one legal entity, and a room of papers behind a link.
 *
 * Written straight to the tables, so that a test can begin from an engagement or a link in whatever
 * state it is about. Every name here is invented.
 */
trait EngagesAnAdviser
{
    private function adviserFromOutside(string $role = 'external_accountant', string $name = 'Lantern Adviser'): User
    {
        /** @var User $adviser */
        $adviser = User::query()->create([
            'name' => $name,
            'email' => 'outside.'.Str::lower(Str::random(12)).'@example.test',
            'password' => Hash::make('password-not-used-outside'),
            'role_id' => Role::query()->where('key', $role)->sole()->id,
            'locale' => 'en',
            'timezone' => 'Asia/Kuwait',
            'is_owner' => false,
            'is_active' => true,
            'must_change_password' => false,
        ]);

        // As a session reads them: an account just made lacks the columns the database fills in itself.
        return $adviser->refresh();
    }

    /** @param  array<string, mixed>  $terms */
    private function engage(User $adviser, LegalEntity $entity, array $terms = []): UserLegalEntityAccess
    {
        return UserLegalEntityAccess::query()->create($terms + [
            'user_id' => $adviser->id,
            'legal_entity_id' => $entity->id,
            'kind' => UserLegalEntityAccess::ADVISOR,
            'purpose' => 'To review the filings of one year',
            'discipline' => 'accounting',
            'areas' => ['obligations', 'filings', 'documents'],
            'starts_at' => now()->subWeek(),
            'expires_at' => now()->addMonth(),
        ]);
    }

    /**
     * Give the adviser one record, or one page about the whole entity by its name.
     *
     * An engagement in a test opens nothing by itself, as one outside of it does not: a test says what its
     * adviser was given.
     *
     * @param  array<string, mixed>  $terms
     */
    private function assign(UserLegalEntityAccess $engagement, string $kind, int|string $subject, array $terms = []): AdviserAssignment
    {
        return AdviserAssignment::query()->withoutGlobalScopes()->create($terms + [
            'legal_entity_id' => $engagement->legal_entity_id,
            'engagement_id' => $engagement->id,
            'subject_kind' => $kind,
            'subject_id' => is_int($subject) ? $subject : null,
            'register_key' => is_int($subject) ? null : $subject,
            'origin' => AdviserAssignment::GIVEN,
            'purpose' => 'To review the filings of one year',
            'may_take_copy' => (bool) $engagement->may_take_copies,
            'starts_at' => now()->subDay(),
            'expires_at' => $engagement->expires_at ?? now()->addMonth(),
        ]);
    }

    /** @param  array<string, mixed>  $terms */
    private function licensed(User $adviser, string $discipline = 'accounting', array $terms = []): AdvisorStanding
    {
        return AdvisorStanding::query()->create($terms + [
            'user_id' => $adviser->id,
            'discipline' => $discipline,
            'body' => 'Synthetic Institute of Accountants',
            'body_ar' => 'المعهد التجريبي للمحاسبين',
            'number' => 'SYN-'.$adviser->id,
            'jurisdiction_id' => self::aPlaceThatIsNowhere()->id,
            'valid_from' => '2020-01-01',
            'attested_at' => now(),
            'attested_on' => 'The certificate itself, shown at a meeting',
        ]);
    }

    /** A colleague's word that the account is the adviser's own. Without it nothing is asked of them that is signed. */
    private function vouchedFor(User $adviser, ?User $by = null): AdvisorAccountEvent
    {
        return AdvisorAccountEvent::query()->create([
            'user_id' => $adviser->id, 'kind' => AdvisorAccountEvent::VOUCHED, 'done_by' => ($by ?? $this->userWith([]))->id,
            'done_at' => now(), 'said' => 'They were asked on the telephone',
        ]);
    }

    /**
     * A duty of this entity, written down by hand in a country that exists nowhere.
     *
     * @param  array<string, mixed>  $given
     */
    private function dutyOf(LegalEntity $entity, array $given = []): LegalObligation
    {
        return LegalObligation::query()->withoutGlobalScopes()->create($given + [
            'legal_entity_id' => $entity->id, 'jurisdiction_id' => self::aPlaceThatIsNowhere()->id,
            'obligation_key' => 'fixture.return.'.Str::lower(Str::random(10)), 'topic' => 'value_added_tax',
            'recurrence' => 'periodic', 'period_key' => '2026-11', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
            'origin' => LegalObligation::MANUAL, 'manual_provenance' => 'Written for this test.',
            'applicability' => 'yes', 'compliance_status' => LegalObligation::UNKNOWN,
            'lifecycle_state' => LegalObligation::DRAFT, 'determined_at' => now(),
        ]);
    }

    private static function aPlaceThatIsNowhere(): Jurisdiction
    {
        return Jurisdiction::query()->firstOrCreate(['code' => 'ZZ'], [
            'level' => 'country', 'country_code' => 'ZZ', 'name' => 'Synthetic Country', 'name_ar' => 'دولة تجريبية',
            'timezone' => 'Asia/Kuwait', 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    /**
     * A room of one paper, agreed to by somebody, and one link that opens it.
     *
     * @param  array<string, mixed>  $room
     * @param  array<string, mixed>  $paper
     * @param  array<string, mixed>  $link
     * @return array{0: LegalDataRoom, 1: LegalDataRoomDocument, 2: LegalDataRoomLink, 3: string} the last is the word in the link
     */
    private function roomBehindALink(LegalDocument $document, array $room = [], array $paper = [], array $link = [], ?User $by = null): array
    {
        $by ??= $this->userWith([]);
        $entity = (int) $document->legal_entity_id;
        $agreed = (int) DB::table('approvals')->insertGetId([
            'legal_entity_id' => $entity, 'operation' => ApprovalOperation::DOCUMENT_SHARE_EXTERNAL, 'scope_kind' => 'legal_entity',
            'payload' => '{}', 'payload_digest' => str_repeat('b', 64), 'status' => 'approved',
            'requested_by' => $by->id, 'decided_by' => $by->id, 'consumed_by' => $by->id, 'decided_at' => now(), 'consumed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $made = LegalDataRoom::query()->withoutLegalEntityScope()->create($room + [
            'legal_entity_id' => $entity, 'name' => 'Papers for a loan', 'recipient' => 'Cobble Bank', 'purpose' => 'To consider a loan',
            'opens_at' => now()->subDay(), 'closes_at' => now()->addWeek(), 'released_at' => now()->subDay(), 'made_by' => $by->id,
        ]);
        $kept = LegalDataRoomDocument::query()->withoutLegalEntityScope()->create($paper + [
            'legal_entity_id' => $entity, 'legal_data_room_id' => $made->id, 'legal_document_id' => $document->id, 'version' => (int) $document->version,
            'sha256' => $document->attachment?->sha256 ?? str_repeat('c', 64), 'allows' => LegalDataRoomDocument::DOWNLOAD, 'download_limit' => 2, 'approval_id' => $agreed,
        ]);
        $secret = LinkSecret::make();
        $opened = LegalDataRoomLink::query()->withoutLegalEntityScope()->create($link + [
            'legal_entity_id' => $entity, 'legal_data_room_id' => $made->id, 'holder' => 'R. Cobble', 'token_hash' => LinkSecret::digest($secret),
            'expires_at' => now()->addDays(3), 'issued_by' => $by->id,
        ]);

        return [$made, $kept, $opened, $secret];
    }
}
