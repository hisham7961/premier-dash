<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\AdviserAssignments;
use App\Domain\Access\AuthorityMark;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Navigation\Page;
use App\Domain\Navigation\PageRegistry;
use App\Domain\Workforce\Offices\OfficeDesk;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Http\Support\NoticeRows;
use App\Models\AdviserAssignment;
use App\Models\AppSetting;
use App\Models\LegalEntity;
use App\Models\Notification;
use App\Models\Permission;
use App\Models\StrategyCompany;
use App\Models\User;
use App\Models\UserCompanyPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * Who is told of which page, and how a client hears that it changed.
 */
final class PageAccessTest extends TestCase
{
    use EngagesAnAdviser;
    use RecordsALegalEntity;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
    }

    /** Every list a page opens with that stands at an address of its own, asked for by somebody with each page's permissions and no others. */
    public function test_whoever_is_offered_a_page_is_answered_by_the_address_it_opens_with_and_nobody_else_is(): void
    {
        [, $company] = $this->seedCompanies();
        $sets = [];

        foreach (PageRegistry::all() as $page) {
            foreach ($page->any === [] ? [[]] : array_map(static fn (string $one): array => [$one], $page->any) as $one) {
                $sets[implode(' ', [...$page->all, ...$one])] = [...$page->all, ...$one];
            }
        }

        $walked = 0;

        foreach ($sets as $keys) {
            $reader = $this->userWith($keys, [$company->id]);
            $pages = $this->pagesOf($reader);
            $answered = [];

            foreach (PageRegistry::all() as $id => $page) {
                $first = $page->reads[0] ?? null;
                $route = $first === null ? null : app('router')->getRoutes()->getByName('api.v1.'.$first);

                // A page about one record is opened with that record, which its own tests make.
                if ($route === null || $page->forAdvisers || str_contains($route->uri(), '{')) {
                    continue;
                }

                $status = $answered[$route->uri()] ??= $this->getJson('/'.$route->uri())->status();
                $walked++;

                if (isset($pages[$id])) {
                    self::assertNotSame(403, $status, "{$id} is offered to somebody with ".implode(', ', $keys).' and refuses them');
                } elseif (count($page->reads) === 1 && $status !== 403) {
                    // What it opens with may be read by more people than may use the page.
                    self::assertContains($id, self::OPENS_WITH_WHAT_OTHERS_READ, "{$id} is hidden from somebody with ".implode(', ', $keys).' and answers them');
                }
            }
        }

        self::assertGreaterThan(1000, $walked);
    }

    /** Pages for writing something, or that stand in a section, whose first question others may ask as well. */
    private const OPENS_WITH_WHAT_OTHERS_READ = [
        'payments', 'admin.ai', 'admin.benchmarks', 'legal.onboarding', 'legal.entity-file', 'legal.rule.write',
        'legal.guardrail-policy-write', 'legal.redacted-copy',
    ];

    public function test_a_closed_page_is_absent_and_one_with_a_closed_section_names_it_and_what_it_needs(): void
    {
        [, $company] = $this->seedCompanies();
        $pages = $this->pagesOf($this->userWith([Permissions::SALES_VIEW], [$company->id]));

        self::assertArrayNotHasKey('finance', $pages);
        self::assertArrayNotHasKey('payments', $pages);
        self::assertSame(['state' => 'open'], $pages['orders']);
        self::assertSame('partial', $pages['sales']['state']);
        self::assertSame('analysis', $pages['sales']['parts'][0]['part']);
        self::assertSame(Permissions::DASHBOARD_VIEW, $pages['sales']['parts'][0]['needs'][0]['permission']);
        self::assertSame(Permissions::catalogue()[Permissions::DASHBOARD_VIEW][2], $pages['sales']['parts'][0]['needs'][0]['name']['ar']);
        self::assertSame('تحليل المبيعات', $pages['sales']['parts'][0]['name']['ar']);
    }

    public function test_one_of_two_permissions_opens_the_page_that_shows_either(): void
    {
        [, $company] = $this->seedCompanies();

        self::assertArrayNotHasKey('payments', $this->pagesOf($this->userWith([Permissions::FINANCE_VIEW], [$company->id])));
        self::assertArrayHasKey('payments', $this->pagesOf($this->userWith([Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PAYABLES], [$company->id])));
    }

    public function test_the_owner_has_every_page_whole_but_those_of_an_adviser(): void
    {
        $owner = $this->userWith([], [], isOwner: true);
        $own = array_filter(PageRegistry::all(), static fn ($page): bool => ! $page->forAdvisers);
        // The strategic center, that of the workforce and that of connectivity are off until the owner turns them on. What is off is said and not left out.
        $off = array_filter($this->pagesOf($owner), static fn (array $page): bool => $page['state'] === 'off');
        self::assertSame(array_keys(array_filter($own, static fn ($page): bool => in_array($page->capability(), [Page::STRATEGY, Page::WORKFORCE, Page::ENTERPRISE], true))), array_keys($off));

        AppSetting::set('strategy.center', ['on' => true, 'since' => now()->toIso8601String(), 'by' => $owner->id, 'reason' => null], 'strategy');
        StrategyCompany::query()->create(['legal_entity_id' => $this->entityOf(null)->id, 'is_on' => true, 'turned_at' => now(), 'turned_by' => $owner->id]);
        app(WorkforceSwitch::class)->turn(true, $owner);
        $desk = app(OfficeDesk::class);
        $desk->turn($desk->forCompany(LegalEntity::query()->withoutGlobalScopes()->firstOrFail(), $owner), true, $owner);
        app(EnterpriseSwitch::class)->turn(null, true, $owner, null);
        app(EnterpriseSwitch::class)->turn(LegalEntity::query()->withoutGlobalScopes()->firstOrFail(), true, $owner, null);
        $pages = $this->pagesOf($owner);

        self::assertSame(array_keys($own), array_keys($pages));
        self::assertSame(['open'], array_values(array_unique(array_column($pages, 'state'))));
    }

    public function test_a_page_held_for_one_company_says_for_which(): void
    {
        [, $first, $second] = $this->seedCompanies();
        $reader = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX], [$first->id, $second->id]);
        self::assertArrayNotHasKey('legal.taxPosition', $this->pagesOf($reader));

        $this->giveFor($reader, Permissions::TAX_VIEW_EXPOSURE, $second->id);
        $pages = $this->pagesOf($reader);

        self::assertSame(['state' => 'open', 'companies' => [$second->id]], $pages['legal.taxPosition']);
        // It asks for a second permission, which they hold for neither company.
        self::assertArrayNotHasKey('legal.taxRegistrations', $pages);
    }

    public function test_an_adviser_has_their_own_pages_and_those_they_were_given_under_what_they_are_engaged_for(): void
    {
        [$one, $other] = [$this->entityOf(null), $this->entityOf(null)];
        $adviser = $this->adviserFromOutside();
        $this->engage($adviser, $one, ['areas' => ['obligations']]);
        $this->assign($this->engage($adviser, $other, ['areas' => ['obligations', 'tax']]), AdviserAssignment::REGISTER, 'tax_position');
        $this->engage($adviser, $this->entityOf(null), ['areas' => ['cases'], 'expires_at' => now()->subDay()]);

        $user = $this->me($adviser)->assertOk()->json('user');

        self::assertSame(['state' => 'open'], $user['pages']['legal.portal']);
        // A list of records comes with its area; a page about the whole entity with its name.
        self::assertEqualsCanonicalizing([$one->id, $other->id], $user['pages']['legal.calendar']['entities']);
        self::assertSame([$other->id], $user['pages']['legal.taxPosition']['entities']);

        foreach (['legal.status', 'legal.thresholds', 'legal.risks', 'legal.overview', 'dashboard', 'sales', 'definitions'] as $closed) {
            self::assertArrayNotHasKey($closed, $user['pages']);
        }

        $of = collect($user['engagements'])->keyBy('entity.id');
        self::assertContains('legal.taxPosition', $of[$other->id]['open_pages']['tax']);
        self::assertSame(['obligations'], array_keys($of[$one->id]['open_pages']));
        self::assertSame(['legal.status'], $of[$one->id]['closed_pages']);
    }

    public function test_a_page_about_a_whole_entity_is_given_under_a_name_that_exists_in_its_area(): void
    {
        $named = array_filter(PageRegistry::all(), static fn (Page $page): bool => $page->givenAs !== null);

        foreach ($named as $id => $page) {
            self::assertSame($page->engagedFor, AdviserAssignments::areaOfRegister((string) $page->givenAs), $id);
        }

        // The picture of all risks is a figure on the list of them, and no page of its own.
        self::assertEqualsCanonicalizing(array_values(array_diff(array_keys(AdviserAssignments::REGISTERS), ['risk_picture'])), array_values(array_unique(array_column(PageRegistry::written(), 'given_as'))));
    }

    public function test_somebody_who_follows_an_address_to_a_closed_page_is_told_what_it_needs_and_whom_to_ask(): void
    {
        [, $company] = $this->seedCompanies();
        $owner = $this->userWith([], [], isOwner: true);
        $reader = $this->userWith([Permissions::DASHBOARD_VIEW], [$company->id]);
        Sanctum::actingAs($reader);

        $why = $this->getJson('/api/v1/auth/pages/what-if')->assertOk()->json('data');
        self::assertSame('closed', $why['state']);
        self::assertSame([Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_SIMULATIONS], array_column($why['needs'], 'permission'));
        self::assertSame([$owner->name], $why['ask']);
        self::assertFalse($why['one_is_enough']);

        $this->getJson('/api/v1/auth/pages/dashboard')->assertOk()->assertJsonPath('data.state', 'open')->assertJsonPath('data.needs', [])->assertJsonPath('data.ask', []);
        $this->getJson('/api/v1/auth/pages/no-such-page')->assertNotFound();
    }

    public function test_a_notice_keeps_its_words_and_loses_the_way_to_a_page_that_is_closed(): void
    {
        [, $company] = $this->seedCompanies();
        $reader = $this->userWith([Permissions::SALES_VIEW], [$company->id]);
        $rows = NoticeRows::of(collect(['/orders/7', '/invoices/7', '/sales?from=2026-01-01', null])->map(static fn (?string $address, int $at): Notification => (new Notification)->forceFill([
            'id' => $at + 1, 'type' => 'anything', 'title' => 'What happened', 'deep_link' => $address,
        ])), [$company->id], $reader);

        self::assertSame(['/orders/7', null, '/sales?from=2026-01-01', null], array_column($rows, 'deep_link'));
        self::assertSame('What happened', $rows[1]['title']);
    }

    public function test_the_page_is_offered_and_the_lock_is_asked_all_the_same(): void
    {
        [, $company] = $this->seedCompanies();
        $reader = $this->userWith([Permissions::SALES_VIEW], [$company->id]);
        self::assertArrayHasKey('orders', $this->pagesOf($reader));
        $this->getJson('/api/v1/orders')->assertOk();

        $this->takeFromRole($reader, Permissions::SALES_VIEW);
        Sanctum::actingAs($reader->fresh());
        $this->getJson('/api/v1/orders')->assertForbidden();
    }

    public function test_every_signed_in_answer_carries_the_mark_of_what_its_reader_may_see_and_a_refusal_does_as_well(): void
    {
        [, $first, $second] = $this->seedCompanies();
        $reader = $this->userWith([Permissions::SALES_VIEW], [$first->id, $second->id]);
        $mark = $this->me($reader)->json('user.authority');

        self::assertMatchesRegularExpression('/^[0-9a-f]{20}$/', $mark);
        $this->getJson('/api/v1/orders')->assertOk()->assertHeader(AuthorityMark::HEADER, $mark);
        $this->getJson('/api/v1/orders?companies='.$second->id)->assertOk()->assertHeader(AuthorityMark::HEADER, $mark);
        $this->getJson('/api/v1/invoices')->assertForbidden()->assertHeader(AuthorityMark::HEADER, $mark);
        $this->getJson('/api/v1/orders/999999')->assertNotFound()->assertHeader(AuthorityMark::HEADER, $mark);
    }

    public function test_the_mark_changes_with_a_role_a_company_and_a_grant_and_with_nothing_else(): void
    {
        [, $first, $second] = $this->seedCompanies();
        $reader = $this->userWith([Permissions::SALES_VIEW, Permissions::LEGAL_VIEW], [$first->id, $second->id]);
        $somebody = $this->userWith([], [$first->id, $second->id]);
        $seen = [$this->markOf($reader)];

        $reader->forceFill(['locale' => 'ar', 'name' => 'Another name'])->save();
        self::assertSame($seen[0], $this->markOf($reader), 'a language is not a right');
        self::assertNotSame($seen[0], $this->markOf($somebody), 'two people never share one');

        $this->takeFromRole($reader, Permissions::SALES_VIEW);
        $seen[] = $this->markOf($reader);

        $reader->companies()->detach($second->id);
        $seen[] = $this->markOf($reader);

        $this->giveFor($reader, Permissions::TAX_VIEW_REGISTRATIONS, $first->id);
        $seen[] = $this->markOf($reader);

        DB::table('user_company_permissions')->where('user_id', $reader->id)->update(['expires_at' => now()->subMinute()]);
        self::assertSame($seen[2], $this->markOf($reader), 'a grant that ran out is as if it had not been given');

        $first->forceFill(['is_selected' => false])->save();
        $seen[] = $this->markOf($reader);

        self::assertCount(5, array_unique($seen));
    }

    public function test_the_mark_of_an_adviser_changes_when_an_engagement_runs_out(): void
    {
        $adviser = $this->adviserFromOutside();
        $engagement = $this->engage($adviser, $this->entityOf(null), ['expires_at' => now()->addHour()]);
        $before = $this->markOf($adviser);
        self::assertSame($before, $this->markOf($adviser));

        $this->travelTo($engagement->expires_at->addMinute());
        self::assertNotSame($before, $this->markOf($adviser));
    }

    public function test_the_mark_of_an_adviser_changes_with_what_is_given_and_taken_back(): void
    {
        $entity = $this->entityOf(null);
        $engagement = $this->engage($adviser = $this->adviserFromOutside(), $entity, ['areas' => ['obligations', 'tax'], 'may_take_copies' => true]);
        $seen = [$this->markOf($adviser)];
        $page = $this->assign($engagement, AdviserAssignment::REGISTER, 'tax_position', ['may_take_copy' => false]);
        $seen[] = $this->markOf($adviser);
        $page->update(['may_take_copy' => true]);
        $seen[] = $this->markOf($adviser);
        $this->assign($engagement, 'obligation', (int) $this->dutyOf($entity)->id, ['expires_at' => now()->addHour()]);
        $seen[] = $this->markOf($adviser);

        self::assertCount(4, array_unique($seen));

        // The duty runs out by itself, and what is left is what was given before it.
        $this->travel(2)->hours();
        self::assertSame($seen[2], $this->markOf($adviser));
        $page->update(['revoked_at' => now()]);
        self::assertSame($seen[0], $this->markOf($adviser));
    }

    public function test_the_mark_costs_one_question_beside_the_permissions_that_were_read_anyway(): void
    {
        [, $company] = $this->seedCompanies();
        $reader = $this->userWith([Permissions::SALES_VIEW], [$company->id])->fresh();
        $reader->permissionKeys();

        DB::enableQueryLog();
        app(AuthorityMark::class)->of($reader);
        self::assertCount(1, DB::getQueryLog());
    }

    /** @return array<string, array<string, mixed>> */
    private function pagesOf(User $reader): array
    {
        return $this->me($reader)->assertOk()->json('user.pages');
    }

    private function me(User $reader): TestResponse
    {
        Sanctum::actingAs($reader->fresh());

        return $this->getJson('/api/v1/auth/me');
    }

    private function markOf(User $reader): string
    {
        return $this->me($reader)->assertOk()->json('user.authority');
    }

    private function giveFor(User $reader, string $permission, int $companyId): void
    {
        UserCompanyPermission::query()->create([
            'user_id' => $reader->id,
            'permission_id' => Permission::query()->where('key', $permission)->sole()->id,
            'company_id' => $companyId,
            'purpose' => 'To keep the books of one company',
            'starts_at' => now()->subDay(),
        ]);
    }

    private function takeFromRole(User $reader, string $permission): void
    {
        $reader->permissionOverrides()->detach(Permission::query()->where('key', $permission)->sole()->id);
    }
}
