<?php

declare(strict_types=1);

namespace Tests\Feature\Legal\Modules;

use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalFactKey;
use App\Models\AuditLog;
use App\Models\LegalRisk;
use App\Models\User;
use App\Providers\Legal\SanctionsNotices;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorksWithComplianceModules;
use Tests\TestCase;

/** What follows once somebody has said that a name on file is the one a sanctions list names. */
final class ListedPartyTest extends TestCase
{
    use RefreshDatabase;
    use WorksWithComplianceModules;

    private const HOW = ['severity' => 'critical', 'likelihood' => 'likely'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 09:00:00');
        $this->fact(LegalFactKey::DIRECTOR, ['name' => 'Ada Example', 'role' => 'Chair']);
        $this->upload('first.list', 'L-1');
        $this->upload('second.list', 'M-1');
    }

    #[Test]
    public function a_confirmed_party_is_marked_where_its_name_stands_and_only_for_who_may_read_names(): void
    {
        [$first] = $this->compared();
        self::assertNull($this->directorAs($this->manager())['listed'], 'a likeness nobody decided marked a party');

        $this->decide($first, ['adjudication' => 'confirmed', 'reason' => 'The same passport number.', ...self::HOW], $this->owner())->assertOk();

        $mark = $this->directorAs($this->manager())['listed'];
        self::assertSame(['L-1', 'Ada Example', $this->owner()->name], [$mark['reference'], $mark['name_on_list'], $mark['confirmed_by']]);
        self::assertNull($this->directorAs($this->reader())['listed'], 'a reader without the names was told that one is on a list');

        $line = collect($this->page()->json('meta.decisions'))->firstWhere('id', $first);
        self::assertSame(['confirmed', $this->owner()->name, 'The same passport number.', true], [$line['adjudication'], $line['decided_by'], $line['reason'], $line['marked']]);
        self::assertNotNull($line['decided_at']);

        // A neighbour has somebody of the same name, and nobody has compared theirs.
        $other = $this->entityIn($this->country(), 'Second Fixture LLC');
        $this->fact(LegalFactKey::DIRECTOR, ['name' => 'Ada Example', 'role' => 'Chair'], entity: $other);
        $this->grant($this->manager(), $other);
        $theirs = collect($this->actingAs($this->manager())->getJson($this->url('facts', $other))->assertOk()->json('data'))->firstWhere('fact_key', LegalFactKey::DIRECTOR);
        self::assertNull($theirs['listed'], 'one company\'s decision marked the party of another');
    }

    #[Test]
    public function one_party_has_one_open_risk_whichever_lists_name_it_and_a_person_says_how_bad_it_is(): void
    {
        [$first, $second] = $this->compared();
        $confirmed = ['adjudication' => 'confirmed', 'reason' => 'The same passport number.'];

        $this->decide($first, $confirmed, $this->owner())->assertUnprocessable();
        self::assertSame(0, $this->risks()->count(), 'the platform said how bad it is');

        $risk = $this->decide($first, [...$confirmed, ...self::HOW], $this->owner())->assertOk()->json('data.risk_id');
        self::assertNotNull($risk);
        self::assertSame($risk, $this->decide($second, $confirmed, $this->owner())->assertOk()->json('data.risk_id'), 'a second list opened a second risk about one party');

        $kept = $this->risks()->sole();
        self::assertSame(['critical', 'likely'], [$kept->severity, $kept->likelihood]);
        self::assertStringNotContainsString('passport', AuditLog::query()->get()->toJson(), 'the log repeats what somebody wrote');
        self::assertStringNotContainsString('Ada', AuditLog::query()->where('action', 'legal.sanctions.decided')->get()->toJson());
    }

    #[Test]
    public function whoever_may_decide_and_not_record_risks_leaves_the_risk_to_those_who_may(): void
    {
        [$first] = $this->compared();
        $this->decide($first, ['adjudication' => 'confirmed', 'reason' => 'The same passport number.'], $this->signer())->assertOk()->assertJsonPath('data.risk_id', null);

        $this->actingAs($this->reader())->postJson($this->url("sanctions-matches/{$first}/risk"), self::HOW)->assertForbidden();
        $this->actingAs($this->manager())->postJson($this->url("sanctions-matches/{$first}/risk"), self::HOW)->assertCreated();
        $this->actingAs($this->manager())->postJson($this->url("sanctions-matches/{$first}/risk"), self::HOW)->assertUnprocessable();
        self::assertSame(1, $this->risks()->count());
    }

    #[Test]
    public function the_notice_names_nobody_and_stands_until_somebody_answers_for_the_risk(): void
    {
        [$first] = $this->compared();
        $notices = app(SanctionsNotices::class);
        $this->runAs($this->manager());
        self::assertSame([], $notices->of($this->entity()));

        $this->decide($first, ['adjudication' => 'confirmed', 'reason' => 'The same passport number.', ...self::HOW], $this->owner())->assertOk();
        $this->runAs($this->manager());

        $said = $notices->of($this->entity());
        self::assertCount(1, $said);
        self::assertStringNotContainsString('Ada', $said[0]->title.$said[0]->titleAr.$said[0]->body.$said[0]->bodyAr);
        self::assertTrue($notices->stands($this->entity(), $said[0]->data));

        $this->risks()->sole()->forceFill(['responsible_user_id' => $this->manager()->id])->save();
        self::assertFalse($notices->stands($this->entity(), $said[0]->data));
    }

    #[Test]
    public function the_mark_is_taken_off_by_a_person_with_a_reason_and_never_by_another_answer(): void
    {
        [$first] = $this->compared();
        $this->decide($first, ['adjudication' => 'confirmed', 'reason' => 'The same passport number.', ...self::HOW], $this->owner())->assertOk();

        // Compared again and answered otherwise: the mark stands until it is taken off by name.
        [$again] = $this->compared();
        self::assertNotSame($first, $again);
        $this->decide($again, ['adjudication' => 'dismissed', 'reason' => 'Another year of birth.'], $this->owner())->assertOk();
        self::assertNotNull($this->directorAs($this->manager())['listed']);

        $address = $this->url("sanctions-matches/{$first}/lifting");
        $why = ['reason' => 'The list withdrew the entry.'];
        $this->actingAs($this->manager())->postJson($address, $why)->assertForbidden();
        $this->signedInAs($this->owner(), 'POST', $address, $why, false)->assertForbidden()->assertJsonPath('error', 'reauth_required');
        $this->signedInAs($this->owner(), 'POST', $address, [])->assertUnprocessable();
        $this->signedInAs($this->owner(), 'POST', $address, $why)->assertOk()->assertJsonPath('data.lifted.reason', $why['reason']);

        self::assertNull($this->directorAs($this->manager())['listed']);
        self::assertSame('open', $this->risks()->sole()->remediation_state, 'taking the mark off closed a risk nobody looked at');
        $this->signedInAs($this->owner(), 'POST', $address, $why)->assertUnprocessable()->assertJsonPath('problems.0', 'mark_already_lifted');
    }

    #[Test]
    public function another_company_decides_nothing_about_a_party_of_this_one(): void
    {
        [$first] = $this->compared();
        $this->decide($first, ['adjudication' => 'confirmed', 'reason' => 'The same passport number.', ...self::HOW], $this->owner())->assertOk();
        $other = $this->entityIn($this->country(), 'Second Fixture LLC');
        $this->grant($this->owner(), $other);
        $this->grant($this->manager(), $other);

        $this->actingAs($this->manager())->postJson($this->url("sanctions-matches/{$first}/risk", $other), self::HOW)->assertNotFound();
        $this->signedInAs($this->owner(), 'POST', $this->url("sanctions-matches/{$first}/lifting", $other), ['reason' => 'x'])->assertNotFound();
    }

    // ── Helpers ─────────────────────────────────────────────────────────────────────────────

    /** Decides and keeps the risks as well. */
    private function owner(): User
    {
        return $this->person('owner', [
            Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_OBLIGATIONS,
        ]);
    }

    /** @return list<int> the likeness to the entry of each list, in the order the lists were uploaded */
    private function compared(): array
    {
        $made = $this->actingAs($this->manager())->postJson($this->url('sanctions-runs'), ['everybody_on_file' => true])->assertCreated();
        $matches = collect($made->json('data'))->flatMap(static fn (array $run): array => $run['matches'])->sortBy('reference');
        self::assertSame(['L-1', 'M-1'], $matches->pluck('reference')->all());

        return $matches->pluck('id')->values()->all();
    }

    /** @param  array<string, mixed>  $decision */
    private function decide(int $match, array $decision, User $by): TestResponse
    {
        return $this->signedInAs($by, 'PATCH', $this->url('sanctions-matches/'.$match), $decision);
    }

    private function page(): TestResponse
    {
        return $this->actingAs($this->manager())->getJson($this->url('sanctions-runs'))->assertOk();
    }

    /** @return array<string, mixed> */
    private function directorAs(User $user): array
    {
        return collect($this->actingAs($user)->getJson($this->url('facts'))->assertOk()->json('data'))->firstWhere('fact_key', LegalFactKey::DIRECTOR);
    }

    /** @return Builder<LegalRisk> */
    private function risks(): Builder
    {
        return LegalRisk::query()->withoutLegalEntityScope();
    }

    private function upload(string $list, string $reference): void
    {
        $this->actingAs($this->manager())->post('/api/v1/legal/sanctions-lists', [
            'file' => UploadedFile::fake()->createWithContent('list.csv', "reference,name,aliases,type\n{$reference},Ada Example,,person\n"),
            'list_key' => $list, 'publisher' => 'Fixture Council', 'publisher_ar' => 'مجلس تجريبي', 'published_on' => '2026-06-10',
        ], ['Accept' => 'application/json'])->assertCreated();
    }
}
