<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Crew;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Skills\SkillLibrary;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Jobs\CarryARun;
use App\Jobs\FollowAProject;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforcePlanStep;
use App\Models\WorkforceProject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\CrewWorld;
use Tests\Support\ProjectsInAnOffice;
use Tests\Support\SignsInAfresh;
use Tests\Support\TellsByFile;
use Tests\TestCase;

/** The plans over departments with the real skills: each part by its own employee over its own part of the center, checked by another, and answered by a person. */
final class TheWorkOfSeveralOverTheCenterTest extends TestCase
{
    use CrewWorld, ProjectsInAnOffice;
    use RefreshDatabase;
    use SignsInAfresh;
    use TellsByFile;

    /** What somebody writes, by the plan that comes of it. */
    private const array PLANS = [
        'campaign_in_question' => 'Does the campaign pay?', 'missing_payout' => 'A payout is missing', 'falling_margin' => 'The margin is falling',
        'source_ended' => 'A source stopped sending', 'late_consignment' => 'A consignment is late', 'dearer_cloud' => 'The cloud got dearer',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheCrew();
        $this->checksSay(true);
        $this->reviewsAreKept();
        Http::fake();
        Storage::fake('local');
        Queue::fake([CarryARun::class, FollowAProject::class]);
        $this->aMonthOfBooks();
        $this->tellByFile($this->ours, 'ad_account', 'campaigns', [['key' => 'c1', 'seen_at' => '2026-05-01T06:00:00Z', 'level' => 'campaign', 'name' => 'Spring', 'state' => 'on', 'currency' => 'KWD']]);
        $this->tellByFile($this->ours, 'ad_account', 'ad_days', array_map(static fn (int $day): array => ['key' => 'c1-'.$day, 'on_day' => sprintf('2026-05-%02d', $day), 'campaign_key' => 'c1', 'currency' => 'KWD', 'spend' => '10', 'shown' => 100, 'clicks' => 9, 'is_final' => true], range(1, 31)));
        $this->tellByFile($this->ours, 'store', 'orders', [[
            'key' => 'S-1', 'number' => 'S-1', 'placed_at' => '2026-05-10T09:00:00Z', 'state' => 'completed', 'payment_state' => 'paid', 'pay_way' => 'card', 'currency' => 'KWD', 'total' => '900.000', 'tax' => '0', 'is_tax_inside' => false,
            'children' => ['order_lines' => [['key' => 'l0', 'product_key' => 'p1', 'sku' => 'SKU-1', 'name' => 'Article 1', 'quantity' => 1, 'unit_price' => '900.000', 'total' => '900.000']]],
        ]]);
        $this->tellByFile($this->ours, 'payment_account', 'payouts', [['key' => 'P-1', 'state' => 'paid', 'reference' => 'PAYOUT-0001', 'currency' => 'KWD', 'amount' => '873.250', 'gross' => '900.000', 'fees' => '26.750', 'made_on' => '2026-05-10', 'expected_on' => '2026-05-12']]);
    }

    #[Test]
    public function each_plan_is_done_by_several_checked_by_another_and_waits_for_a_person(): void
    {
        foreach (self::PLANS as $plan => $request) {
            [$project, $parts] = $this->carried($plan, $request);
            $this->assertSame([$plan, 'to_decide', null], [$project->playbook_key, $project->state, $project->decided_by], (string) $project->why);
            // Where a contract speaks, whoever answers for law and tax decides.
            $this->assertSame(in_array($plan, ['missing_payout', 'falling_margin', 'late_consignment'], true) ? 'legal' : 'person', $project->decides, $plan);
            $this->assertNotNull($project->result_id, $plan);
            $by = [];

            foreach ($parts as $key => $part) {
                $this->assertSame('completed', $part->order?->stage->value, "{$plan}.{$key} {$part->left_out} {$part->order?->stage_reason}");
                $by[$key] = (int) $part->order->deployment_id;
            }

            // Whoever checks found none of it.
            $checker = (int) $this->team['chief_auditor']->id;
            $this->assertCount(1, array_keys($by, $checker, true), $plan);
            $this->assertGreaterThan(2, count(array_unique($by)), $plan);

            // Whoever finds and whoever checks say on which source and which version of a rule it rests, or that nothing is known.
            $made = $this->made($parts);

            foreach ([array_key_first($by), array_search($checker, $by, true)] as $key) {
                $this->assertMatchesRegularExpression('/"rests_on\\.|"nothing_there"|"nothing_found"|"unknown":\["/', $made[$key], "{$plan}.{$key}");
            }
        }

        Http::assertNothingSent();
    }

    /** What the specification asks of a campaign in question: found, weighed, evaluated, checked, and recommended to a person. Nothing outside is written. */
    #[Test]
    public function a_campaign_in_question_ends_in_a_recommendation_and_in_no_act(): void
    {
        [$project, $parts] = $this->carried('campaign_in_question', self::PLANS['campaign_in_question']);
        $made = $this->made($parts);
        $this->assertSame(['campaign', 'checked', 'left', 'other', 'stock'], array_keys($made));
        // The advertising cost 310.000 in May, by the days of the account.
        $this->assertStringContainsString('310.000', $made['campaign']);
        $this->assertStringContainsString('310.000', $made['checked']);
        // Alternatives are told as supposed, and that how sales follow the spend was never seen is said beside them.
        $this->assertStringContainsString('none of it happened', $made['other']);
        $this->assertStringContainsString('careful', $made['other']);

        // No employee answers it, and what a person answers changes the project and nothing else.
        $before = DB::table('connect_spendings')->count();
        $this->assertSame([], $this->does('decide', $project, yes: true, note: 'Less in July'));
        $this->assertSame((int) $this->insider->id, (int) $this->fresh($project)->decided_by);
        $this->assertSame($before, DB::table('connect_spendings')->count());
        Http::assertNothingSent();
    }

    /**
     * @param  array<string, WorkforcePlanStep>  $parts
     * @return array<string, string> what each part made, as it is kept
     */
    private function made(array $parts): array
    {
        $made = [];

        foreach ($parts as $key => $part) {
            $made[$key] = (string) json_encode($this->pastTheDoors(static fn () => WorkforceDeliverable::query()->whateverItNeeds()->where('order_id', $part->order_id)->latest('id')->firstOrFail()->content), JSON_UNESCAPED_UNICODE);
        }

        ksort($made);

        return $made;
    }

    /** @return array{0: WorkforceProject, 1: array<string, WorkforcePlanStep>} */
    private function carried(string $playbook, string $request): array
    {
        $library = app(SkillLibrary::class)->all();

        foreach (array_diff($this->rolesOf($playbook), array_keys($this->team)) as $role) {
            $terms = TemplateCatalogue::get($role)->terms();
            $terms['skills'] = array_map(static fn (array $one): array => ['key' => $one['key'], 'version' => $library[$one['key']]->definition()->version], $terms['skills']);
            $terms['permissions'] = [...$terms['permissions'], P::DASHBOARD_VIEW];
            $this->team[$role] = $this->employ($this->oursOffice, $terms, ['template_key' => $role, 'template_version' => 1, 'name_en' => $role], state: WorkforceDeployment::ACTIVE);
            // Whoever asks looks at nothing themselves.
            $this->pastTheDoors(fn () => $this->team[$role]->forceFill(['reviewer_user_id' => $this->owner->id])->save());
        }

        $project = $this->workersCome($this->begun($request));

        return [$project, $this->steps($project)];
    }
}
