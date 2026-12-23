<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Legal\LegalFactKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V4 §3's binding navigation rule and §29's two scope exemptions, held as tests.
 *
 * §35 is unambiguous: "Single legal main-menu entry; one unified legal workspace; multiple internal
 * domain modules." A rule like that decays unless something fails when it is broken — the sidebar
 * fills up one reasonable-looking route at a time, and nobody notices until there are five legal
 * entries and two tax screens.
 */
final class LegalBoundaryTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Every legal route lives under `legal/` and nothing legal lives anywhere else.
     *
     * The second half is the one that needs a list. These names are the pre-V4 tax, compliance and
     * document surfaces that legitimately sit outside the centre, each with its reason; a new route
     * matching the legal vocabulary and appearing outside `legal/` without being added here is what
     * this fails on.
     *
     * @var list<string>
     */
    private const OUTSIDE_THE_CENTRE = [
        // §3: "Reuse existing tax routes and services. Make the center the canonical destination
        // for tax-compliance workflows and reports; migrate navigation/deep links with
        // compatibility redirects rather than removing existing tax functionality."
        //
        // An earlier version of this comment called the four names below an M3 work order, to be
        // emptied by giving each a twin inside `api/v1/legal/`. That misread §3, and M3b step 5
        // corrected it. §3 says *reuse* these routes, and in the same paragraph forbids
        // "duplicated tax/compliance modules elsewhere" — two paths to one controller method is
        // exactly such a duplicate, and it would need either a second gate on the same data or a
        // widened one. What §3 asks to migrate is the "navigation/deep links": the main menu has
        // one legal entry, the tax screen is reached as a module inside the centre, and the old
        // client path redirects there. That migration happens in the Vue and Flutter routers,
        // where deep links actually live, so the tests that hold it are in the web suite —
        // `resources/js/lib/layout.test.mjs` ("the tax settings screen is reachable") and
        // `resources/js/router.test.mjs` — not here.
        //
        // So these four stay here permanently, and `the_migrated_tax_routes_keep_their_own_gate`
        // below pins what matters about them: they keep the permissions they had before V4.
        // Re-gating them behind `legal.view` would silently revoke the tax screen from every
        // reader who holds it today, which is the one thing §3 says not to do while consolidating.
        'api.v1.tax.consistency',
        'api.v1.tax.settings',
        'api.v1.tax.settings.update',
        'api.v1.tax.category.assign',
        // What was asked for on that screen is agreed to where it is read, by people who reach it from
        // finance and may never have been given the centre. The request, the decision and the trail are
        // those of the one approval gate; only the address is here.
        'api.v1.tax.changes.show',
        'api.v1.tax.changes.approve',
        'api.v1.tax.changes.reject',
        'api.v1.tax.changes.withdraw',
        // How the watching itself runs, beside the queues and the faults on the health page of whoever
        // looks after the installation. They may hold no permission of the centre, and are then told
        // how many and never of whom.
        'api.v1.admin.legal-work',
        // The public privacy page. Legal in the English sense and nothing to do with §3's centre.
        'legal.privacy',
    ];

    #[Test]
    public function every_legal_route_is_inside_the_one_centre(): void
    {
        $stray = [];

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();
            $uri = $route->uri();

            if ($name === '' || in_array($name, self::OUTSIDE_THE_CENTRE, true)) {
                continue;
            }

            if (str_starts_with($uri, 'api/v1/legal/')) {
                continue;
            }

            // The vocabulary of the centre. A route naming one of these outside `legal/` is either
            // a pre-V4 surface that belongs on the list above with its reason, or the beginning of
            // the scattered sidebar §3 forbids.
            foreach (['legal', 'compliance', 'obligation', 'jurisdiction', 'filing', 'tax'] as $word) {
                if (str_contains($uri, $word) || str_contains($name, '.'.$word)) {
                    $stray[] = $name.' ('.$uri.')';
                    break;
                }
            }
        }

        sort($stray);

        $this->assertSame(
            [],
            array_values(array_unique($stray)),
            "A legal route sits outside api/v1/legal/. §35 is binding on this: one main entry, one\n"
            ."unified workspace, internal modules. Move it inside the centre, or — if it is a pre-V4\n"
            .'surface being migrated — add it to OUTSIDE_THE_CENTRE with the reason.',
        );
    }

    /**
     * Every name on the exemption list is a route that exists.
     *
     * The lesson `ModuleBoundaryTest` records about `ARCHITECTURE.md` §2's table: "a map that names
     * a module which is not there is a map nobody has read recently". The first version of this
     * file listed six tax routes by names it had invented — `api.v1.tax.summary` and friends — and
     * the test above passed anyway, because `tax` was not yet in the vocabulary it searches, so the
     * four real tax routes were never flagged and the six fictional ones excused nothing. An
     * exemption list that can hold a name for a route that does not exist is a list that will.
     */
    #[Test]
    public function every_exemption_names_a_route_that_exists(): void
    {
        $names = [];

        foreach (Route::getRoutes() as $route) {
            if ($route->getName() !== null) {
                $names[] = $route->getName();
            }
        }

        $ghosts = array_values(array_diff(self::OUTSIDE_THE_CENTRE, $names));

        $this->assertSame(
            [],
            $ghosts,
            'OUTSIDE_THE_CENTRE excuses a route that does not exist: '.implode(', ', $ghosts).'
'
            .'Either the route was renamed, or the exemption was written for one that was never '
            .'there.
Remove it: an exemption nobody can reach excuses nothing and hides the ones '
            .'that matter.',
        );
    }

    /**
     * The four tax routes §3 migrates keep the gate they had before V4.
     *
     * §3 consolidates where a reader *goes*, not what a reader *may see*. The migration is a
     * navigation change, and a navigation change that quietly alters authorization is a
     * permission change wearing a menu's clothes. Pinned as exact middleware rather than as
     * "contains `finance.view_tax`", because the failure that matters runs in both directions: a
     * gate removed widens the audience for a screen that discloses which jurisdictions the
     * business is registered in, and a gate added takes the tax screen away from a reader who
     * holds it today — which §3 names as the one thing not to do while consolidating.
     *
     * What it asks for did change since, and by the only hand that may: the owner decided on
     * separate permissions for tax. The migration gave them to everybody who held what these
     * addresses asked for before, so nobody lost the screen, and `TaxPermissionMappingTest`
     * holds that. The lists below are the ones of that decision.
     */
    #[Test]
    public function the_migrated_tax_routes_keep_their_own_gate(): void
    {
        $expected = [
            'api.v1.tax.settings' => ['permission:finance.view', 'permission:finance.view_tax', 'permission:tax.view_registrations'],
            'api.v1.tax.consistency' => [
                'permission:finance.view', 'permission:finance.view_tax', 'permission:tax.view_registrations', 'permission:tax.view_exposure',
            ],
            'api.v1.tax.settings.update' => ['permission:tax.manage_settings|tax.manage_registrations'],
            'api.v1.tax.category.assign' => ['permission:tax.manage_settings'],
        ];

        $actual = [];

        foreach (Route::getRoutes() as $route) {
            $name = (string) $route->getName();

            if (! array_key_exists($name, $expected)) {
                continue;
            }

            $actual[$name] = array_values(array_filter(
                $route->gatherMiddleware(),
                static fn ($m): bool => is_string($m) && str_starts_with($m, 'permission:'),
            ));
        }

        ksort($actual);
        $want = $expected;
        ksort($want);

        self::assertSame(
            $want,
            $actual,
            "A tax route §3 migrates has changed its permissions.\n"
            ."§3 moves where the tax screen is *reached from*; it does not change who may read it.\n"
            .'If a gate genuinely needs to change, that is a permission decision for the owner, not '
            .'a side effect of consolidating a menu.',
        );
    }

    #[Test]
    public function every_route_in_the_centre_is_gated_by_legal_view(): void
    {
        $ungated = [];
        $found = 0;

        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/legal/')) {
                continue;
            }

            $found++;

            if (! in_array('permission:legal.view', $route->gatherMiddleware(), true)) {
                $ungated[] = $route->getName().' ('.$route->uri().')';
            }
        }

        $this->assertGreaterThan(0, $found, 'no legal routes were found — this guard is vacuous');

        $this->assertSame(
            [],
            $ungated,
            'A route inside the Legal Center does not require `legal.view`: '.implode(', ', $ungated),
        );
    }

    /**
     * The tables §29 exempts from scoping, and the exemption held to its stated bound.
     *
     * §29: "Public legal knowledge may be shared without company facts." A jurisdiction row says
     * that Wyoming exists; it never says who is registered there. The moment a column named a
     * company, a connection or a legal entity, the exemption would be a hole, and it would be a
     * hole added by a migration rather than by a change to any scope.
     *
     * The list grows with the knowledge graph: the source registry (M1b) and the country packs and
     * rules (M2) are unscoped for the same reason and under the same bound. A new unscoped legal
     * table that is not named here is covered by nothing.
     */
    #[Test]
    public function the_public_knowledge_tables_hold_nothing_private(): void
    {
        foreach ([
            'jurisdictions',
            'legal_authorities',
            'legal_sources',
            'legal_source_versions',
            'legal_source_checks',
            // What a source said, what differs, and what somebody proposes to do about it. Which of
            // this owner's entities a change concerns is `legal_change_impacts`, which is scoped.
            'legal_source_texts',
            'legal_text_comparisons',
            'legal_source_changes',
            'legal_change_recommendations',
            'legal_evidence_requests',
            // Which days nobody works somewhere, and where that was read.
            'legal_holiday_years',
            'legal_holidays',
            // What an authority says one currency is worth in another, and on which paper.
            'legal_exchange_rate_lists',
            'legal_exchange_rates',
            'country_packs',
            'country_pack_versions',
            'legal_rules',
            'legal_rule_versions',
            'legal_rule_version_sources',
            // What a model was asked about the law of a place, and the words its drafts stand on.
            'legal_rule_research_runs',
            'legal_rule_research_texts',
            'legal_rule_research_proposals',
            // Where the law of a place was looked for, and the public pages that turned up.
            'legal_source_searches',
            'legal_source_finds',
            // §24's sanctions lists (M6, R24.10). A list version says that a publisher issued a
            // list on a date and how many entries it held — public knowledge of exactly the kind
            // this exemption is for. Which of this owner's parties was screened against it lives
            // in `sanctions_screening_runs`, which is scoped.
            'sanctions_list_versions',
            'sanctions_list_entries',
        ] as $table) {
            $columns = DB::table('information_schema.columns')
                ->where('table_schema', 'public')
                ->where('table_name', $table)
                ->pluck('column_name')
                ->all();

            $this->assertNotEmpty($columns, $table.' does not exist');

            $private = array_values(array_filter($columns, static fn (string $c): bool => in_array($c, [
                'company_id', 'odoo_connection_id', 'legal_entity_id', 'user_id',
            ], true)));

            $this->assertSame(
                [],
                $private,
                $table." is exempt from scoping because it holds public legal knowledge. It now has\n"
                .'a column naming a private subject ('.implode(', ', $private).'), which makes the '
                ."exemption a hole.\nEither scope the table, or move that column to a scoped one.",
            );
        }
    }

    /**
     * Every fact key written anywhere in the codebase is declared in the catalogue.
     *
     * The masking rule in §5 is derived from the key, and {@see LegalFactKey::isSensitive()} treats
     * an unknown key as sensitive — so a typo fails safe rather than leaking. It still fails: the
     * fact cannot be read back under the name it was written with, and nobody finds out until an
     * obligation that depended on it is quietly absent. This catches the typo instead.
     */
    #[Test]
    public function every_fact_key_in_the_codebase_is_declared(): void
    {
        $declared = LegalFactKey::all();
        $undeclared = [];

        foreach ($this->sourceFiles() as $path) {
            $source = (string) file_get_contents($path);

            // `fact_key' => 'something'` and `'fact_key' => "something"`, in PHP and in tests.
            if (preg_match_all("/'fact_key'\s*=>\s*'([a-z_]+)'/", $source, $matches) === false) {
                continue;
            }

            foreach ($matches[1] as $key) {
                if (! in_array($key, $declared, true)) {
                    $undeclared[] = $key.' in '.str_replace(base_path().'/', '', $path);
                }
            }
        }

        sort($undeclared);

        $this->assertSame(
            [],
            array_values(array_unique($undeclared)),
            'A fact key is written as a string literal and is not in LegalFactKey::catalogue(): '
            .implode('; ', $undeclared),
        );
    }

    /** @return list<string> */
    private function sourceFiles(): array
    {
        $paths = [];

        foreach ([app_path(), base_path('tests'), base_path('database')] as $root) {
            /** @var iterable<\SplFileInfo> $files */
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));

            foreach ($files as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $paths[] = $file->getPathname();
                }
            }
        }

        return $paths;
    }
}
