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
        // compatibility redirects rather than removing existing tax functionality." All four keep
        // `finance.view_tax`, and §3's migration — a route inside the centre plus a compatibility
        // redirect from here — is M3's work. Re-gating them behind `legal.view` now would be a
        // silent revocation for every reader who already holds the tax screen, which is the one
        // thing §3 says not to do while consolidating.
        //
        // This list is the M3 work order. When it is empty, §3's tax migration is done.
        'api.v1.tax.consistency',
        'api.v1.tax.settings',
        'api.v1.tax.settings.update',
        'api.v1.tax.category.assign',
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
            'country_packs',
            'country_pack_versions',
            'legal_rules',
            'legal_rule_versions',
            'legal_rule_version_sources',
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
