<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Models\LegalSourceVersion;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsAgreements;
use Tests\TestCase;

/**
 * A treaty is drafted, checked against its text and put in force, in that order and by an approval.
 */
final class TaxTreatyTest extends TestCase
{
    use HoldsAgreements;
    use RefreshDatabase;

    private const ROYALTY = ['payment_kind' => 'royalty', 'article' => 'Article 12', 'rate_percent' => '5'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->startWithTwoEntities();
    }

    #[Test]
    public function a_draft_treaty_version_cannot_be_activated(): void
    {
        $treaty = $this->treaty();
        $version = $this->versionDrafted($treaty, [self::ROYALTY]);
        $path = "treaties/{$treaty}/versions/{$version}";

        $this->ask($this->treatyClerk(), 'POST', "{$path}/activation-request")
            ->assertStatus(422)->assertJsonPath('problems', ['it_has_not_been_checked_against_the_text']);
        $this->ask($this->ruleApprover(), 'POST', "{$path}/activation", ['approval_id' => 1])
            ->assertStatus(422)->assertJsonPath('problems', ['it_has_not_been_checked_against_the_text']);

        // The database has no way to hold one either.
        $this->assertRefusedByTheDatabase(static fn () => DB::table('tax_treaty_versions')->where('id', $version)->update(['state' => 'active']));
        self::assertSame('draft', DB::table('tax_treaty_versions')->where('id', $version)->value('state'));
    }

    #[Test]
    public function nothing_leaves_draft_without_an_accepted_text_and_a_rate(): void
    {
        $treaty = $this->treaty();
        $uncited = $this->versionDrafted($treaty, [], more: ['legal_source_version_id' => null]);
        $unread = $this->acceptedSourceText();
        $unread->forceFill(['status' => LegalSourceVersion::PENDING_REVIEW])->save();
        $unaccepted = $this->versionDrafted($treaty, [self::ROYALTY], more: ['legal_source_version_id' => $unread->id]);

        $this->ask($this->treatyClerk(), 'POST', "treaties/{$treaty}/versions/{$uncited}/verification")
            ->assertStatus(422)->assertJsonPath('problems', ['it_cites_no_accepted_text', 'it_states_no_rate']);
        $this->ask($this->treatyClerk(), 'POST', "treaties/{$treaty}/versions/{$unaccepted}/verification")
            ->assertStatus(422)->assertJsonPath('problems', ['it_cites_no_accepted_text']);
    }

    /** What an approval is given on has to be what is then relied on. */
    #[Test]
    public function the_rates_are_settled_once_a_version_leaves_draft(): void
    {
        $treaty = $this->treaty();
        $version = $this->versionDrafted($treaty, [self::ROYALTY]);
        $path = "treaties/{$treaty}/versions/{$version}";
        $again = ['version_label' => 'again', 'effective_from' => '2020-01-01', 'legal_source_version_id' => $this->acceptedSourceText()->id, 'rates' => [[...self::ROYALTY, 'rate_percent' => '7.5']]];

        $this->ask($this->treatyClerk(), 'PUT', $path, $again)->assertOk()
            ->assertJsonPath('data.rates.0.rate_percent', '7.5000')->assertJsonCount(1, 'data.rates');
        $this->ask($this->treatyClerk(), 'POST', "{$path}/verification")->assertOk()->assertJsonPath('data.state', 'verified');

        $this->ask($this->treatyClerk(), 'PUT', $path, [...$again, 'rates' => []])->assertStatus(422)->assertJsonPath('problems', ['it_has_left_draft']);
        $this->assertRefusedByTheDatabase(static fn () => DB::table('tax_treaty_rates')->where('tax_treaty_version_id', $version)->update(['rate_percent' => '0']));
    }

    #[Test]
    public function an_approval_puts_one_version_in_force_and_no_other(): void
    {
        $treaty = $this->treaty();
        $asked = [];

        foreach (['2020-01-01', '2021-01-01'] as $from) {
            $version = $this->versionDrafted($treaty, [self::ROYALTY], $from);
            $this->ask($this->treatyClerk(), 'POST', "treaties/{$treaty}/versions/{$version}/verification")->assertOk();
            $asked[$version] = $this->ask($this->treatyClerk(), 'POST', "treaties/{$treaty}/versions/{$version}/activation-request")->assertStatus(202)->json('data.approval_id');
        }

        [$first, $second] = array_keys($asked);
        $this->decided($asked[$first], $this->ruleApprover());

        $this->ask($this->ruleApprover(), 'POST', "treaties/{$treaty}/versions/{$second}/activation", ['approval_id' => $asked[$first]])->assertStatus(422);
        self::assertSame(0, DB::table('tax_treaty_versions')->where('state', 'active')->count());
        $this->ask($this->ruleApprover(), 'POST', "treaties/{$treaty}/versions/{$first}/activation", ['approval_id' => $asked[$first]])->assertOk();
    }

    #[Test]
    public function a_later_version_takes_over_on_its_day_and_the_earlier_one_still_answers_for_its_own(): void
    {
        $treaty = $this->treaty();
        $old = $this->versionInForce($treaty, [self::ROYALTY], '2020-01-01');
        $new = $this->versionInForce($treaty, [[...self::ROYALTY, 'rate_percent' => '3']], '2026-07-01');

        $rows = DB::table('tax_treaty_versions')->orderBy('id')->get(['id', 'state', 'effective_from', 'effective_to'])->map(static fn (object $row): array => array_values((array) $row))->all();
        self::assertSame([[$old, 'superseded', '2020-01-01', '2026-06-30'], [$new, 'active', '2026-07-01', null]], $rows);

        $on = fn (string $day): array => $this->ask($this->reader, 'GET', "treaties/coverage?jurisdiction_id={$this->here->id}&as_of={$day}")->assertOk()->json('data.0.treaties');
        self::assertSame([$old], array_column($on('2026-06-30'), 'id'));
        self::assertSame([$new], array_column($on('2026-07-01'), 'id'));

        // One that would start before the version in force has to wait until that one is withdrawn.
        $between = $this->versionDrafted($treaty, [self::ROYALTY], '2026-07-01');
        $this->ask($this->treatyClerk(), 'POST', "treaties/{$treaty}/versions/{$between}/verification")->assertOk();
        $this->ask($this->treatyClerk(), 'POST', "treaties/{$treaty}/versions/{$between}/activation-request")
            ->assertStatus(422)->assertJsonPath('problems', ['one_in_force_starts_on_or_after_it']);

        $this->ask($this->ruleApprover(), 'POST', "treaties/{$treaty}/versions/{$new}/withdrawal", ['because' => 'The rate was misread.'])
            ->assertOk()->assertJsonPath('data.state', 'withdrawn');
        $this->ask($this->treatyClerk(), 'POST', "treaties/{$treaty}/versions/{$between}/activation-request")->assertStatus(202);
    }

    /** What the platform knows about a pair of countries is about the platform and not about the law. */
    #[Test]
    public function a_pair_nobody_looked_at_is_not_a_pair_without_a_treaty(): void
    {
        $this->market('SA', 'Saudi Arabia', 'السعودية');
        $this->market('BH', 'Bahrain', 'البحرين');
        $read = fn (): array => $this->ask($this->reader, 'GET', "treaties/coverage?jurisdiction_id={$this->here->id}&as_of=2026-12-22")->assertOk()->json();

        $before = $read();
        self::assertSame(['none_on_record', 'none_on_record', 'none_on_record'], array_column($before['data'], 'coverage'));
        self::assertStringContainsString('does not mean that there is no treaty', $before['meta']['note']);

        $treaty = $this->treaty();
        $version = $this->versionDrafted($treaty, [self::ROYALTY]);
        self::assertSame(['BH' => 'none_on_record', 'SA' => 'none_on_record', 'AE' => 'recorded_and_not_in_force'], $this->coverageOf($read()));

        $this->ask($this->treatyClerk(), 'POST', "treaties/{$treaty}/versions/{$version}/verification")->assertOk();
        $asked = $this->ask($this->treatyClerk(), 'POST', "treaties/{$treaty}/versions/{$version}/activation-request")->json('data');
        self::assertSame($asked['approval_id'], $this->ask($this->treatyClerk(), 'GET', 'treaties')->json('data.0.versions.0.approval_id'), 'who is to decide it can be found');
        $this->decided($asked['approval_id'], $this->ruleApprover());
        self::assertSame(
            ['id' => $asked['approval_id'], 'status' => 'approved'],
            $this->ask($this->treatyClerk(), 'GET', 'treaties')->json('data.0.versions.0.approval'),
            'decided, and still to be used',
        );
        $this->ask($this->ruleApprover(), 'POST', "treaties/{$treaty}/versions/{$version}/activation", ['approval_id' => $asked['approval_id']])->assertOk();

        $after = $read();
        self::assertSame(['BH' => 'none_on_record', 'SA' => 'none_on_record', 'AE' => 'in_force'], $this->coverageOf($after));
        self::assertSame(['in_force' => 1, 'recorded_and_not_in_force' => 0, 'none_on_record' => 2], $after['meta']['counts']);
    }

    #[Test]
    public function drafting_and_approving_are_two_permissions(): void
    {
        $treaty = $this->treaty();
        $version = $this->versionDrafted($treaty, [self::ROYALTY]);

        $this->ask($this->reader, 'GET', 'treaties')->assertOk()->assertJsonPath('data.0.id', $treaty);
        $this->ask($this->reader, 'POST', "treaties/{$treaty}/versions/{$version}/verification")->assertForbidden();
        $this->ask($this->treatyClerk(), 'POST', "treaties/{$treaty}/versions/{$version}/withdrawal", ['because' => 'No.'])->assertForbidden();
        $this->ask($this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES]), 'POST', "treaties/{$treaty}/versions", [])->assertForbidden();

        $other = $this->ask($this->treatyClerk(), 'POST', 'treaties', [
            'code' => 'FIX-OTHER', 'title' => 'Another', 'title_ar' => 'أخرى', 'jurisdiction_ids' => [$this->here->id, $this->there->id],
        ])->json('data.id');
        $this->ask($this->treatyClerk(), 'POST', "treaties/{$other}/versions/{$version}/verification")->assertNotFound();
        $this->ask($this->treatyClerk(), 'POST', 'treaties', [
            'code' => 'FIX-OTHER', 'title' => 'Again', 'title_ar' => 'مرة أخرى', 'jurisdiction_ids' => [$this->here->id, $this->here->id],
        ])->assertStatus(422)->assertJsonPath('problems', ['a_treaty_binds_at_least_two_countries', 'that_treaty_is_already_on_record']);
    }

    private function treaty(): int
    {
        return (int) $this->ask($this->treatyClerk(), 'POST', 'treaties', [
            'code' => 'FIX-ONE', 'title' => 'A synthetic treaty', 'title_ar' => 'معاهدة اختبارية', 'jurisdiction_ids' => [$this->here->id, $this->there->id],
        ])->assertCreated()->json('data.id');
    }

    /** @return array<string, string> */
    private function coverageOf(array $answer): array
    {
        return array_column(array_map(static fn (array $row): array => ['code' => $row['country']['code'], 'is' => $row['coverage']], $answer['data']), 'is', 'code');
    }

    private function assertRefusedByTheDatabase(callable $write): void
    {
        DB::statement('SAVEPOINT before_the_write');

        try {
            $write();
        } catch (QueryException) {
            DB::statement('ROLLBACK TO SAVEPOINT before_the_write');

            return;
        }

        self::fail('the database accepted it');
    }
}
