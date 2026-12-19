<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\CombinedScopeNotPermitted;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What a job that nobody told which company gets — V3 §7 and §8.
 *
 * `CompanyContext::resolve($user)` with no ids returns every company the reader may see. That
 * is the correct answer to the only question `CompanyContext` asks — which of these may they
 * see — and the wrong answer to "which is this job about", and the signature does not
 * distinguish them. `DeliverScheduledReports` gets it right by composing two calls; four
 * notification detectors call `resolve($user)` alone and therefore always run against a
 * combined scope, for readers who hold more than one company and cannot ask for a combined
 * figure on screen.
 *
 * `resolveDefaultFor()` is that composition under a name. These cases pin what it must answer,
 * so the detectors have something to be fixed *to* and so the next job written does not have
 * to rediscover the two-step.
 */
final class BackgroundScopeDefaultTest extends TestCase
{
    use RefreshDatabase;

    private int $first;

    private int $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $this->first = $first->id;
        $this->second = $second->id;
    }

    /** The defect in one assertion: the old call combines, the named one does not. */
    #[Test]
    public function a_reader_without_the_combined_permission_is_scoped_to_one_company(): void
    {
        $reader = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->first, $this->second]);

        self::assertSame(
            [$this->first, $this->second],
            app(CompanyContext::class)->resolve($reader)->ids(),
            'resolve() with no ids is the grant, which is what made the detectors combine',
        );

        self::assertSame(
            [$this->first],
            app(CompanyContext::class)->resolveDefaultFor($reader)->ids(),
            'and the background default is one company, as §7 says and as the screen answers',
        );
    }

    /** With the permission and a remembered combination, the combination is what they chose. */
    #[Test]
    public function a_remembered_combination_survives_for_a_reader_who_may_combine(): void
    {
        $reader = $this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::REPORTS_VIEW_COMBINED],
            [$this->first, $this->second],
        );

        app(ScopeSelection::class)->remember($reader, [$this->first, $this->second]);

        self::assertSame(
            [$this->first, $this->second],
            app(CompanyContext::class)->resolveDefaultFor($reader)->ids(),
        );
    }

    /**
     * And a remembered combination stored before the permission was taken away does not keep
     * working — `ScopeSelection` rechecks it, and this is the path that reads it.
     */
    #[Test]
    public function a_remembered_combination_stops_once_the_permission_is_revoked(): void
    {
        $reader = $this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::REPORTS_VIEW_COMBINED],
            [$this->first, $this->second],
        );

        app(ScopeSelection::class)->remember($reader, [$this->first, $this->second]);

        $narrowed = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->first, $this->second]);
        app(ScopeSelection::class)->remember($narrowed, [$this->first, $this->second]);

        self::assertSame([$this->first], app(CompanyContext::class)->resolveDefaultFor($narrowed)->ids());
        self::assertSame([$this->first, $this->second], app(CompanyContext::class)->resolveDefaultFor($reader)->ids());
    }

    /** A reader who last chose the second company gets the second company, not the first. */
    #[Test]
    public function the_remembered_single_company_is_the_one_the_reader_last_chose(): void
    {
        $reader = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->first, $this->second]);

        app(ScopeSelection::class)->remember($reader, [$this->second]);

        self::assertSame([$this->second], app(CompanyContext::class)->resolveDefaultFor($reader)->ids());
    }

    /** It never refuses: a job is not a place to raise a permission error nobody will see. */
    #[Test]
    public function it_narrows_rather_than_throwing(): void
    {
        $reader = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->first, $this->second]);

        app(ScopeSelection::class)->remember($reader, [$this->first, $this->second]);

        try {
            $ids = app(CompanyContext::class)->resolveDefaultFor($reader)->ids();
        } catch (CombinedScopeNotPermitted) {
            self::fail('a background default must narrow, not refuse');
        }

        self::assertCount(1, $ids);
    }

    #[Test]
    public function a_reader_with_no_companies_gets_none(): void
    {
        $reader = $this->userWith([Permissions::DASHBOARD_VIEW], []);

        self::assertSame([], app(CompanyContext::class)->resolveDefaultFor($reader)->ids());
        self::assertSame([], app(CompanyContext::class)->resolveDefaultFor(null)->ids());
    }
}
