<?php

declare(strict_types=1);

namespace Tests\Feature\Approvals;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\ApprovalWords;
use App\Models\Approval;
use App\Models\ApprovalEvent;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/** An approval authorises an act only while whoever gave it could still give it. */
final class AYesCountsWhileItCouldBeGivenTest extends TestCase
{
    use RefreshDatabase;

    private const SUM = ['amount' => '1200.000', 'recipient' => 'authority'];

    private const GONE = 'approver_may_not_any_more';

    private Company $company;

    private User $asks;

    private User $approver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->asks = $this->userWith([Permissions::LEGAL_VIEW], [$this->company->id]);
        $this->approver = $this->userWith([Permissions::LEGAL_VIEW, (string) ApprovalOperation::permissionFor(ApprovalOperation::PAYMENT_AUTHORISE)], [$this->company->id]);
    }

    #[Test]
    public function it_authorises_the_act_while_its_approver_may_still_give_it(): void
    {
        $given = $this->given();

        self::assertSame([], $this->spend($given)[1]);
        self::assertNotNull($given->refresh()->consumed_at);
    }

    #[Test]
    public function it_ends_when_the_account_of_its_approver_is_closed(): void
    {
        $given = $this->given();
        $this->approver->forceFill(['is_active' => false])->save();

        $this->assertAuthorisesNothing($given);
    }

    #[Test]
    public function it_ends_when_its_approver_is_removed(): void
    {
        $given = $this->given();
        $this->approver->delete();

        $this->assertAuthorisesNothing($given);
    }

    #[Test]
    public function it_ends_when_the_permission_to_give_it_is_taken_away(): void
    {
        $given = $this->given();
        $this->approver->permissionOverrides()->detach();

        $this->assertAuthorisesNothing($given);
    }

    /** They still hold the permission, for other companies. */
    #[Test]
    public function it_ends_when_the_company_it_is_about_is_taken_from_its_approver(): void
    {
        $given = $this->given();
        $this->approver->companies()->detach($this->company->id);

        $this->assertAuthorisesNothing($given);
    }

    #[Test]
    public function one_that_was_used_already_stays_as_it_is_and_says_that_it_was_used(): void
    {
        $given = $this->given();
        $this->spend($given);
        $used = $given->refresh()->only(['status', 'decided_by', 'consumed_at']);
        $this->approver->forceFill(['is_active' => false])->save();

        self::assertContains('already_consumed', $this->spend($given)[1]);
        self::assertNotContains(self::GONE, $this->spend($given)[1]);
        self::assertEquals($used, $given->refresh()->only(['status', 'decided_by', 'consumed_at']));
    }

    #[Test]
    public function nobody_is_kept_from_asking_again_by_one_that_ended_this_way(): void
    {
        $first = $this->given();
        $this->approver->forceFill(['is_active' => false])->save();
        $this->fresh();
        self::assertFalse($this->gate()->isStillOpen($first));

        $this->approver = $this->userWith([(string) ApprovalOperation::permissionFor(ApprovalOperation::PAYMENT_AUTHORISE)], [$this->company->id]);
        $second = $this->given();
        $this->fresh();

        self::assertSame($second->id, $this->gate()->standingFor(ApprovalOperation::PAYMENT_AUTHORISE, 'payment', 7)?->id);
        self::assertSame([], $this->spend($second)[1]);
    }

    #[Test]
    public function the_reason_is_said_in_both_languages(): void
    {
        [$english, $arabic] = ApprovalWords::SENTENCES[self::GONE];

        self::assertStringContainsString('may not approve it any more', $english);
        self::assertStringContainsString('لم يعد مخوّلاً', $arabic);

        foreach (['en', 'ar'] as $language) {
            self::assertNotSame('officer.problems.approval_giver_may_not_any_more', __('officer.problems.approval_giver_may_not_any_more', locale: $language));
        }
    }

    /** Each part has its own words for a refusal, and both clients theirs. One without this would show a code. */
    #[Test]
    public function every_page_that_says_an_approval_was_used_can_say_that_its_approver_may_not_give_it_any_more(): void
    {
        $say = 0;

        foreach ((new Finder)->files()->in([app_path(), lang_path(), resource_path('js/i18n'), base_path('../mobile/lib/l10n')])->name(['*.php', '*.js', '*.dart']) as $file) {
            // Beside the one word stands its sentence, or on the line under it. What only passes the code on is not meant.
            $used = preg_match_all("/already_consumed' ?(?:=>|:)\\s+\\[?'[^']* /", $file->getContents());
            $gone = preg_match_all("/approver_may_not_any_more' ?(?:=>|:)\\s+\\[?'[^']* /", $file->getContents());
            self::assertSame($used, $gone, $file->getRelativePathname());
            $say += $used;
        }

        self::assertGreaterThan(15, $say);
    }

    private function given(): Approval
    {
        $this->fresh();
        [$asked] = $this->gate()->request(ApprovalOperation::PAYMENT_AUTHORISE, $this->asks, self::SUM, companyId: $this->company->id, subjectType: 'payment', subjectId: 7);
        self::assertNotNull($asked);
        $this->fresh($this->approver);
        [$given, $problems] = $this->gate()->approve((int) $asked->id, $this->approver, ApprovalDigest::of(self::SUM), null, 'Counsel');
        self::assertSame([], $problems);
        self::assertNotNull($given);

        return $given;
    }

    /** @return array{0: Approval|null, 1: list<string>} */
    private function spend(Approval $given): array
    {
        $this->fresh();

        return $this->gate()->consume(ApprovalOperation::PAYMENT_AUTHORISE, (int) $given->id, $this->asks, self::SUM);
    }

    private function assertAuthorisesNothing(Approval $given): void
    {
        self::assertSame([null, [self::GONE]], $this->spend($given));
        self::assertNull($given->refresh()->consumed_at);
        self::assertNull($this->gate()->standingFor(ApprovalOperation::PAYMENT_AUTHORISE, 'payment', 7));
        // That it was tried is on its history.
        self::assertSame(self::GONE, ApprovalEvent::query()->where('approval_id', $given->id)->where('action', ApprovalEvent::REFUSED)->sole()->note);
    }

    /** The next request, as somebody. What was answered in the one before is not remembered. */
    private function fresh(?User $as = null): void
    {
        $this->app->forgetScopedInstances();
        app(CompanyContext::class)->resolve(($as ?? $this->asks)->fresh(), [$this->company->id]);
        app(LegalEntityContext::class)->resolve(($as ?? $this->asks)->fresh());
    }

    private function gate(): ApprovalGate
    {
        return app(ApprovalGate::class);
    }
}
