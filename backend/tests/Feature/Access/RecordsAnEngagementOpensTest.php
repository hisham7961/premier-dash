<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Engagement;
use App\Domain\Access\EngagementInForce;
use App\Domain\Access\Permissions;
use App\Models\AdviserAssignment;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\KeepsLegalDocuments;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * Which single records an adviser is told that each of their engagements opens, so that a client draws a
 * link only to those. It is the answer the record itself gives, and it opens nothing.
 */
final class RecordsAnEngagementOpensTest extends TestCase
{
    use EngagesAnAdviser;
    use KeepsLegalDocuments;
    use RefreshDatabase;
    use SignsInAfresh;

    private const PARTS = ['areas' => ['obligations', 'documents']];

    private User $adviser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keepLegalDocuments();
        $this->adviser = $this->adviserFromOutside();
    }

    public function test_each_engagement_names_the_records_given_under_it_and_none_of_another(): void
    {
        [$first, $second, $notGiven] = [$this->dutyOf($this->cedar)->id, $this->dutyOf($this->cedar)->id, $this->dutyOf($this->cedar)->id];
        $elsewhere = $this->dutyOf($this->harbour)->id;
        $here = $this->engage($this->adviser, $this->cedar, self::PARTS);
        $there = $this->engage($this->adviser, $this->harbour, self::PARTS);
        foreach ([$second, $first] as $duty) {
            $this->assign($here, 'obligation', (int) $duty);
        }
        $this->assign($here, 'letter', 77);
        $this->assign($there, 'obligation', (int) $elsewhere);
        $this->assign($this->engage($this->adviserFromOutside(), $this->cedar, self::PARTS), 'obligation', (int) $notGiven);

        $opens = $this->opens();
        self::assertEquals(['letter' => [77], 'obligation' => [(int) $first, (int) $second]], $opens[$this->cedar->id]);
        self::assertSame(['obligation' => [(int) $elsewhere]], $opens[$this->harbour->id]);

        // What the list says is what the record answers.
        foreach ([[$first, 200], [$second, 200], [$notGiven, 404]] as [$duty, $status]) {
            $this->callAs($this->adviser, 'GET', '/api/v1/legal/obligations/'.$duty)->assertStatus($status);
        }
    }

    public function test_a_page_about_the_whole_entity_and_a_part_the_engagement_does_not_name_open_no_single_record(): void
    {
        $engagement = $this->engage($this->adviser, $this->cedar, self::PARTS);
        $this->assign($engagement, AdviserAssignment::REGISTER, 'compliance_standing');
        $this->dutyOf($this->cedar);
        $this->assign($engagement, 'case', 5);

        self::assertSame([], $this->opens()[$this->cedar->id]);
    }

    public function test_what_was_taken_back_ran_out_or_has_not_begun_is_not_named_and_neither_is_anything_under_an_engagement_that_ended(): void
    {
        $engagement = $this->engage($this->adviser, $this->cedar, self::PARTS);
        [$stays, $takenBack, $runsOut, $begins] = array_map(fn (): int => (int) $this->dutyOf($this->cedar)->id, range(1, 4));
        $this->assign($engagement, 'obligation', $stays);
        $given = $this->assign($engagement, 'obligation', $takenBack);
        $this->assign($engagement, 'obligation', $runsOut, ['expires_at' => now()->addHour()]);
        $this->assign($engagement, 'obligation', $begins, ['starts_at' => now()->addDay()]);
        self::assertSame(['obligation' => [$stays, $takenBack, $runsOut]], $this->opens()[$this->cedar->id]);

        $before = $this->markOf();
        $given->update(['revoked_at' => now()]);
        self::assertSame(['obligation' => [$stays, $runsOut]], $this->opens()[$this->cedar->id]);
        self::assertNotSame($before, $this->markOf());

        $this->travel(2)->hours();
        self::assertSame(['obligation' => [$stays]], $this->opens()[$this->cedar->id]);

        $engagement->update(['revoked_at' => now(), 'revoked_by' => $this->userWith([])->id, 'revoked_reason' => 'The year is closed']);
        self::assertSame([], $this->opens()[$this->cedar->id]);
    }

    public function test_a_paper_they_brought_in_is_theirs_where_it_is_about_until_that_engagement_ends(): void
    {
        $here = $this->engage($this->adviser, $this->cedar, self::PARTS);
        $there = $this->engage($this->adviser, $this->harbour, self::PARTS);
        $before = $this->markOf();
        $theirs = $this->paperOf($this->cedar, 'Their own paper', $here);
        $this->paperOf($this->cedar, 'A paper of another adviser', $this->engage($this->adviserFromOutside(), $this->cedar, self::PARTS));
        $this->paperOf($this->cedar, 'A paper of the house');

        // A client that is open hears that something more is theirs.
        self::assertNotSame($before, $this->markOf());
        self::assertEquals([$this->cedar->id => ['document' => [$theirs]], $this->harbour->id => []], $this->opens());
        $this->callAs($this->adviser, 'GET', $this->documentsUrl().'/'.$theirs)->assertOk();

        $here->update(['expires_at' => now()->subMinute()]);
        self::assertEquals([$this->harbour->id => [], $this->cedar->id => []], $this->opens());

        // Engaged again, they find what they brought in before.
        $this->engage($this->adviser, $this->cedar, self::PARTS + ['starts_at' => now()->subSeconds(30)]);
        self::assertSame(['document' => [$theirs]], $this->opens()[$this->cedar->id]);
        self::assertTrue($there->stands());
    }

    public function test_a_privileged_paper_is_named_only_where_the_engagement_opens_those(): void
    {
        $engagement = $this->engage($this->adviser, $this->cedar, self::PARTS);
        $paper = $this->paperOf($this->cedar, 'What the lawyer wrote');
        $this->assign($engagement, 'document', $paper);
        self::assertSame(['document' => [$paper]], $this->opens()[$this->cedar->id]);

        LegalDocument::query()->withoutGlobalScopes()->whereKey($paper)->update([
            'privileged_at' => now(), 'privileged_by' => $this->userWith([])->id, 'privilege_reason' => 'Advice of a lawyer',
        ]);
        self::assertSame([], $this->opens()[$this->cedar->id]);
        $this->callAs($this->adviser, 'GET', $this->documentsUrl().'/'.$paper)->assertNotFound();

        $engagement->update(['opens_privileged' => true]);
        self::assertContains(Permissions::LEGAL_VIEW_PRIVILEGED, Engagement::keysOf($engagement));
        self::assertSame(['document' => [$paper]], $this->opens()[$this->cedar->id]);
    }

    // ── Shorthand ─────────────────────────────────────────────────────────────────────

    private function paperOf(LegalEntity $entity, string $title, ?UserLegalEntityAccess $under = null): int
    {
        $paper = (int) $this->file($this->pdf([$title]), $title.'.pdf', ['title' => $title])['id'];
        LegalDocument::query()->withoutGlobalScopes()->whereKey($paper)->update(['legal_entity_id' => $entity->id, 'engagement_id' => $under?->id]);

        return $paper;
    }

    /** @return array<int, array<string, list<int>>> by the number of the entity */
    private function opens(): array
    {
        app(EngagementInForce::class)->release();

        return collect($this->callAs($this->adviser, 'GET', '/api/v1/auth/me')->assertOk()->json('user.engagements'))
            ->mapWithKeys(static fn (array $one): array => [$one['entity']['id'] => $one['open_records']])->all();
    }

    private function markOf(): string
    {
        return (string) $this->callAs($this->adviser, 'GET', '/api/v1/auth/me')->json('user.authority');
    }
}
