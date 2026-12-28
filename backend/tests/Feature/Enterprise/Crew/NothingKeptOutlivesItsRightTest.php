<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Crew;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Tools\Definitions\EnterpriseViewsTool;
use App\Domain\Ai\Tools\Enterprise\EnterpriseGround;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Enterprise\Views\Views;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\SkillDesk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Symfony\Component\Finder\Finder;
use Tests\Support\AsksForItsRights;
use Tests\Support\CrewWorld;
use Tests\TestCase;

/** A kept answer names every right that opened a part of it, and closes with the first of them that is taken away. */
final class NothingKeptOutlivesItsRightTest extends TestCase
{
    use CrewWorld;
    use RefreshDatabase;

    /** Named in the center and opening nothing of an answer: they let somebody act, choose several companies, or see what no tool tells. */
    private const array OPENS_NO_ANSWER = [
        P::ENTERPRISE_ADMINISTER, P::ENTERPRISE_CONNECT, P::ENTERPRISE_ASSIGN_SOURCES, P::ENTERPRISE_BUILD_CONNECTORS, P::ENTERPRISE_APPROVE_CONNECTORS, P::ENTERPRISE_REPROCESS, P::ENTERPRISE_MATCH, P::ENTERPRISE_RECONCILE,
        P::ENTERPRISE_SET_AUTHORITY, P::ENTERPRISE_KEEP_TERMS, P::ENTERPRISE_KEEP_PROCEDURES, P::ENTERPRISE_KEEP_CONTINUITY, P::ENTERPRISE_PLAN_BUDGETS, P::ENTERPRISE_VIEW_BANK_DETAILS, P::REPORTS_VIEW_COMBINED, P::ENTERPRISE_VERIFY_VALUE, P::STRATEGY_PREPARE, P::LEGAL_MANAGE_OBLIGATIONS,
    ];

    #[Test]
    public function what_was_made_of_a_rent_closes_with_the_right_to_see_expenses(): void
    {
        $this->openTheCrew();
        $books = $this->mirror('ours')->readEverything();
        $landlord = $books->partner('Invented Landlord');

        foreach (['2025-12', '2026-01', '2026-02', '2026-03', '2026-04', '2026-05'] as $month) {
            $books->bill('B/'.$month, $month.'-05', ['untaxed' => '613.000', 'partner' => $landlord]);
        }

        $days = ['from' => '2026-05-01', 'to' => '2026-05-31'];
        $made = $this->use($this->oursOffice, 'process_traced', $days);
        $this->assertStringContainsString('613', (string) json_encode($made));
        $this->assertContains(P::FINANCE_VIEW_EXPENSES, $made->restsOn);

        $why = fn (): ?string => app(SkillDesk::class)->whyNot(ActingFor::person($this->insider->fresh(), $this->oursOffice), 'process_traced', $days, $made->restsOn);
        $this->assertNull($why());
        $this->takeAway(P::FINANCE_VIEW_EXPENSES);
        $this->app->forgetScopedInstances();
        $this->assertSame('not_permitted', $why());
    }

    /** Asked with every right in hand, each page tells by asking which of them it looks at. */
    #[Test]
    public function every_right_a_page_looks_at_is_written_down_with_its_answer(): void
    {
        $this->openTheCrew();
        $reader = AsksForItsRights::findOrFail($this->insider->id);
        $tool = app(EnterpriseViewsTool::class);
        $missing = [];

        foreach (array_keys(app(Views::class)->all()) as $view) {
            $reader->asked = [];

            try {
                DB::transaction(fn () => $this->asks('enterprise_views', ['view' => $view], $reader));
            } catch (ToolRefused $refused) {
                $this->assertSame(ToolRefused::BAD_ARGUMENTS, $refused->reason, $view);
            }

            $this->assertNotSame([], $reader->asked, $view);

            foreach (array_diff(array_keys($reader->asked), $tool->opens(['view' => $view]), self::OPENS_NO_ANSWER) as $right) {
                $missing[$right][] = $view;
            }
        }

        $this->assertSame([], $missing);
    }

    /** What is asked for only where there is a certain record is found by its name in the code. */
    #[Test]
    public function every_right_named_in_the_center_is_written_down_or_opens_nothing_that_is_told(): void
    {
        $known = (new ReflectionClass(P::class))->getConstants();
        $named = [];

        foreach (Finder::create()->files()->name('*.php')->in([app_path('Domain/Enterprise'), app_path('Providers/Enterprise')]) as $file) {
            preg_match_all('/\b(?:P|Permissions)::([A-Z_]+)\b/', $file->getContents(), $found);

            foreach (array_unique($found[1]) as $one) {
                isset($known[$one]) && is_string($known[$one]) && $named[$known[$one]] = $file->getFilename();
            }
        }

        $this->assertGreaterThan(30, count($named));
        $this->assertSame([], array_diff_key($named, array_flip([...EnterpriseGround::mayRestOn(), ...self::OPENS_NO_ANSWER])));
    }

    /** An amount of tax takes two rights. Whoever holds one was shown none, and is not shut out of the rest. */
    #[Test]
    public function an_amount_of_tax_is_written_down_only_for_whoever_could_see_one(): void
    {
        $this->openTheCrew();
        $rests = fn (User $by): array => app(LegalEntityContext::class)->runOverThese($by, [(int) $this->ours->id], static fn (): array => app(ToolRegistry::class)->restedOn('enterprise_views', ['view' => 'treasury.ahead'], $by));
        $this->assertContains(P::FINANCE_VIEW_TAX, $rests($this->insider));
        $this->takeAway(P::TAX_VIEW_EXPOSURE);
        $this->app->forgetScopedInstances();
        $this->assertNotContains(P::FINANCE_VIEW_TAX, $rests($this->insider->fresh()));
    }
}
