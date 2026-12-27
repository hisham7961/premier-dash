<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Where the HTTP layer steps outside the company scope, and what it does instead.
 *
 * `app/Models/Concerns/CompanyScoped.php` says the scope is dropped by "the sync engine" and that
 * "the HTTP layer never does (enforced by an architecture test)". Both halves were untrue when
 * this file was written: six controllers drop it, and the architecture test did not exist. The
 * six were safe, but each for a reason that lived only in that method — nothing anywhere held the
 * set, so a seventh site could appear with no re-check and nothing would notice.
 *
 * A seventh then did appear, from this review: `TaxController::assignCategory()` had to stop
 * binding its `Tax` through the scope, because the scope is the current *selection* while the
 * screen that offers the control and the guard on the next line both read the *grant*. That made
 * writing this test the condition of making that change.
 *
 * ## Two kinds of opt-out, and they are held to different things
 *
 * **`rechecks`** — a record is reached by id outside the scope, and the method then asks
 * `isGranted()` about the company it belongs to. The grant check *is* the boundary here, so it
 * has to be in the same method, and this test asserts it is.
 *
 * **`narrowed`** — the query is already bounded by something other than the global scope: the
 * resolved company context, or a connection that an administrative route has already authorised.
 * There is no record to re-check. These carry their reason in the allowlist instead, because the
 * only thing a mechanical test can do for them is insist that the list is complete.
 *
 * Adding a site means adding a line here, with its kind and its reason, which is the point.
 */
final class HttpCompanyScopeTest extends TestCase
{
    /**
     * Every place under `app/Http` that drops the company scope.
     *
     * Keyed by `relative/path.php:method`. `kind` is `rechecks` or `narrowed`; `why` is read by
     * whoever adds the next one.
     *
     * @var array<string, array{kind: string, why: string}>
     */
    private const ALLOWED = [
        'Controllers/Api/V1/TaxController.php::assignCategory' => [
            'kind' => 'rechecks',
            'why' => 'A configuration control offered for every granted company. Binding through '
                .'the scope would resolve it through the current selection instead, so the '
                .'control 404s for every granted company but the selected one.',
        ],
        'Controllers/Api/V1/Admin/RevenueCategoryController.php::update' => [
            'kind' => 'rechecks',
            'why' => 'Same shape: an account is classified for a company the administrator holds, '
                .'not necessarily the one they are looking at.',
        ],
        'Controllers/Api/V1/Admin/ExpenseCategoryController.php::update' => [
            'kind' => 'rechecks',
            'why' => 'Same shape as the revenue categories.',
        ],
        'Controllers/Api/V1/Admin/AccountRoleController.php::update' => [
            'kind' => 'rechecks',
            'why' => 'Same shape again: one account, and `isGranted` on its company.',
        ],
        'Controllers/Api/V1/TaxController.php::settings' => [
            'kind' => 'narrowed',
            'why' => 'The loop runs over `grantedCompanies()` and filters each company\'s taxes '
                .'by that id explicitly, so the boundary is still the grant — applied by hand '
                .'rather than by the global scope, which would narrow it to the selection.',
        ],
        'Controllers/Api/V1/AnalyticsController.php::subscriptionSource' => [
            'kind' => 'narrowed',
            'why' => 'The query is bounded by `app(CompanyContext::class)->ids()` on the next '
                .'line, which is the resolved scope read explicitly rather than through the '
                .'global one. Nothing outside the caller\'s companies can come back.',
        ],
        'Controllers/Api/V1/Admin/OdooConnectionController.php::index' => [
            'kind' => 'narrowed',
            'why' => 'The Integration Center lists the companies of each connected Odoo account, '
                .'which is what the screen is for: a connection is an installation-wide object '
                .'and an administrator adding one needs to see what it brought in. Bounded by '
                .'`odoo_connection_id` and gated by the administrative permission on the route, '
                .'not by the company grant.',
        ],
        'Controllers/Api/V1/Workforce/Board/ActsOnOrders.php::found' => [
            'kind' => 'narrowed',
            'why' => 'The order is found inside the office of the address, which the door opened, and the task '
                .'is the one beside it. Whether its words may be read is asked of `WorkIsAbout` afterwards.',
        ],
        'Controllers/Api/V1/Workforce/Board/OfficeTasksController.php::rows' => [
            'kind' => 'narrowed',
            'why' => 'The orders of the office of the address, for tasks already read under the scope of this reader. '
                .'The task beside each is one of those again.',
        ],
        'Controllers/Api/V1/Workforce/Office/PictureController.php::houses' => [
            'kind' => 'narrowed',
            'why' => 'The company of an office this reader may enter, for the name of that office and for nothing else. '
                .'The offices are those `OfficeContext` found open to them; the companies in view narrow no list of offices.',
        ],
        'Controllers/Api/V1/Workforce/Talk/EmployeeTalkController.php::give' => [
            'kind' => 'narrowed',
            'why' => 'The piece of work this reader gave a moment ago in the office of the address, with the task beside it. '
                .'Whether its words may be read is asked of `WorkIsAbout` afterwards.',
        ],
        'Controllers/Api/V1/Workforce/Work/RunsController.php::order' => [
            'kind' => 'narrowed',
            'why' => 'The task beside an order of the office of the address, read for who has it. None of its words are told.',
        ],
        'Resources/Workforce/FigureAnswer.php::workOf' => [
            'kind' => 'narrowed',
            'why' => 'The task beside the order somebody in the picture is at, in the office of the address and already '
                .'open to this reader. It says who may call the work off, and none of its words are told.',
        ],
        'Support/WorkforceOrderView.php::decidedAt' => [
            'kind' => 'narrowed',
            'why' => 'The number of the approval an order of the office in scope waits for, bounded by that order. '
                .'Nothing of the approval is told, and its own page asks again who may open it.',
        ],
        'Controllers/Api/V1/Workforce/Ops/TowerController.php::work' => [
            'kind' => 'narrowed',
            'why' => 'The tasks beside the orders a number of the tower was counted from, all of the office in scope. '
                .'Those about a record kept from this reader are told without their words, as `WorkIsAbout` says.',
        ],
        'Resources/Workforce/OpsAnswer.php::anyTask' => [
            'kind' => 'narrowed',
            'why' => 'The task beside an order that came of a schedule or of something heard, all of the office in scope. '
                .'Its title is told only when it is about nothing kept from this reader, as `WorkIsAbout` says.',
        ],
        'Support/WorkforceOrderView.php::whole' => [
            'kind' => 'narrowed',
            'why' => 'The tasks beside orders of the office in scope, and of no other. Those about a record kept '
                .'from this reader are told without their words, as `WorkIsAbout` says.',
        ],
        'Controllers/Api/V1/ProductController.php::costsFor' => [
            'kind' => 'narrowed',
            'why' => 'Resolves each product\'s per-company cost. Bounded twice over: the company '
                .'read is `$this->companies->ids()`, the resolved scope read explicitly, and the '
                .'products are the ids the caller has already been served. It drops the scope '
                .'because a shared product carries a null company and the costs it is joining are '
                .'per-company rows, which the global scope would narrow to the selection rather '
                .'than the grant.',
        ],
    ];

    /** Call sites of either escape hatch, as `relative/path.php::method`. */
    #[Test]
    public function every_place_the_http_layer_drops_the_company_scope_is_named_here(): void
    {
        $found = $this->optOutSites();

        $undeclared = array_values(array_diff(array_keys($found), array_keys(self::ALLOWED)));
        $stale = array_values(array_diff(array_keys(self::ALLOWED), array_keys($found)));

        $this->assertSame(
            [],
            $undeclared,
            "A controller drops the company scope and is not named in this test's allowlist.\n"
            ."Add it with its kind and the reason it is safe, or stop dropping the scope:\n"
            .implode("\n", $undeclared),
        );

        // Both directions. A stale entry is how an allowlist stops describing the tree and
        // starts excusing it.
        $this->assertSame(
            [],
            $stale,
            "This test's allowlist names a site that no longer drops the scope. Remove it:\n"
            .implode("\n", $stale),
        );
    }

    #[Test]
    public function a_site_that_reaches_a_record_by_id_re_checks_the_grant_in_the_same_method(): void
    {
        $found = $this->optOutSites();
        $missing = [];

        foreach (self::ALLOWED as $site => $entry) {
            $this->assertContains(
                $entry['kind'],
                ['rechecks', 'narrowed'],
                $site.' declares an unknown kind: '.$entry['kind'],
            );

            $this->assertNotSame('', trim($entry['why']), $site.' declares no reason');

            if ($entry['kind'] !== 'rechecks' || ! isset($found[$site])) {
                continue;
            }

            if (! str_contains($found[$site], 'isGranted(')
                && ! str_contains($found[$site], 'grantedCompanies(')) {
                $missing[] = $site;
            }
        }

        $this->assertSame(
            [],
            $missing,
            "A method reaches a record outside the company scope and never asks whether the\n"
            ."caller was granted its company. That check is the boundary once the scope is gone:\n"
            .implode("\n", $missing),
        );
    }

    /**
     * `CompanyContext::runOver()` answers for named companies on nobody's behalf.
     *
     * That is right for the state a closing approval is bound to, which has to be the same for every
     * reader, and it is a way past the grant for anything else. A request never needs it: whoever
     * calls it has to decide what the reader may be shown, and that decision belongs in the domain.
     *
     * `LegalEntityContext::runOnly()` does the same for one legal entity. `LegalMonitoringBoundaryTest`
     * says which files may call it.
     */
    #[Test]
    public function the_http_layer_never_answers_on_nobodys_behalf(): void
    {
        $callers = [];

        /** @var iterable<\SplFileInfo> $files */
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path()));

        foreach ($files as $file) {
            if ($file->isFile() && $file->getExtension() === 'php'
                && preg_match('/->runOver\s*\(/', (string) file_get_contents($file->getPathname())) === 1) {
                $callers[] = str_replace(app_path().'/', '', $file->getPathname());
            }
        }

        // Named one by one. Whatever joins this list holds figures nobody's permission was checked
        // for, and has to say who decides what a reader is shown.
        $allowed = [
            // Whether words that are to leave name a customer or supplier in any book of the one company. A yes stops
            // the question, and the refusal says neither which name it was nor in which book it stands.
            'Domain/Strategy/Discovery/QuerySanitiser.php',
            // What a product is called, its numbers and its unit, for the numbers a question was answered with
            // and in the books it was asked of. No figure is in it.
            'Domain/Business/ProductCards.php',
            // Hands back findings; `ClosingReadiness::readFor()` withholds them.
            'Domain/Intelligence/Audit/BooksAudit.php',
            // Stores what a close was signed on. A package is written only for a reader who may
            // see every section in it.
            'Providers/Legal/BooksSnapshot.php',
            // Answers nobody: it compares a signed close with its figures and moves it to review.
            'Jobs/RecheckApprovedClose.php',
            // Puts an operation nobody answered in front of more people, in the one company it was
            // held in. It reads the decision and no figure.
            'Jobs/EscalateGuardrailHold.php',
            // Audits the one company its run is about, and keeps what each check read. A finding is
            // shown only to whoever holds every permission that check costs.
            'Jobs/RunBooksAudit.php',
            // Looks on a schedule. What it finds is kept as a kind and a count, names the permission
            // it costs, and is told and shown only to whoever holds that.
            'Jobs/WatchLegalEntity.php',
            'Providers/Legal/BooksForMonitoring.php',
            // Asks the analytics engine for the legal centre, over the companies an entity's own reader
            // has settled on. What somebody may see of a figure is asked where it is shown to them.
            'Providers/Legal/RecordSets.php',
            // The same for one filing, over the one company and the one entity it is of.
            'Jobs/RecheckFiling.php',
            // Asks an authority about one filing, in the one company and the one entity it is of, and writes
            // down what it hears. It reads no figure and answers nobody.
            'Jobs/AskAboutFiling.php',
            // Writes notices. Each names what it costs to be told, which the dispatcher asks of every
            // recipient and the notification centre asks again of whoever opens it.
            'Providers/Legal/CentreNotices.php',
            // Counts what a close still has open, for an alert. It names nothing that is missing, and
            // it is told to whoever holds the alert's permission and may open that company.
            'Providers/Legal/ClosingDeadlineDetector.php',
            // Works out one report of a group over the companies that report is of. It is kept, and shown
            // only to whoever holds every one of them and every permission its figures cost.
            'Jobs/RunConsolidation.php',
            // Asks whether a return for an earlier period was filed, over the companies of the one entity
            // it looks back at. It answers yes or no and hands back no figure.
            'Domain/Legal/Obligations/EarlierPeriods.php',
            // Counts for the log what waits, one entity after another, and adds the counts. No line of it
            // says whose anything is.
            'Console/Commands/WatchLegalWork.php',
            // Writes down the duties of earlier periods for the one entity it was given. A duty holds no
            // figure, and is read through the scope of its entity like every other.
            'Domain/Legal/Obligations/EarlierPeriods.php',
            // Carries an audit of the past over the companies it was asked about by somebody who held them
            // all. `LegalAuditController` withholds its figures from whoever may not see them.
            'Jobs/CarryLegalAudit.php',
            // Works out what the checks of the mirror find in one set of companies of one account. It is
            // given only to whoever holds exactly that set, and `QualityCenter` asks the permission of each
            // check of whoever reads.
            'Jobs/WorkOutQualityFindings.php',
            // Work of the strategic center for one company, with nobody at the screen. Every figure names the
            // permissions it costs, and whatever is kept of it is shown only to whoever holds them all. Where
            // somebody is there, the same figure is asked for as them.
            'Domain/Strategy/Figures/CompanyFigures.php',
            // Gives that work, and whoever is told of a change, the companies of the one legal entity it is about, and hands back no figure.
            'Domain/Strategy/Center/InsideOneCompany.php',
            // Asks the detectors for that work, over the companies of the one legal entity its turn is for. Each
            // finding is kept with every permission its figures cost, and is read only by whoever holds them all.
            'Domain/Strategy/Guard/LookEngine.php',
            // The same detectors, asked for what a company could do next. An opportunity is kept with every
            // permission its figures cost as well.
            'Domain/Strategy/Chances/Finders/InOurFigures.php',
            // The same for stores: over the one company whose opportunities are looked for.
            'Domain/Enterprise/Commerce/Elsewhere.php',
        ];

        $this->assertNotSame([], $callers, 'nothing calls it — this guard is vacuous');
        $this->assertSame([], array_values(array_diff($callers, $allowed)));
    }

    /**
     * The declaration in `CompanyScoped` must not contradict what this test finds.
     *
     * The docblock said the HTTP layer never drops the scope. It does, in six places, and saying
     * otherwise is the kind of claim a reader acts on — it is the sentence that would stop someone
     * looking for the grant check when they read one of those six methods.
     */
    #[Test]
    public function the_traits_docblock_does_not_claim_the_http_layer_never_opts_out(): void
    {
        $docblock = (string) file_get_contents(app_path('Models/Concerns/CompanyScoped.php'));

        $this->assertStringNotContainsString(
            'the HTTP layer never does',
            $docblock,
            'app/Models/Concerns/CompanyScoped.php claims the HTTP layer never drops the company '
            .'scope. It drops it in '.count(self::ALLOWED).' places, each listed in this test. '
            .'Say that instead, and point at this test for the set.',
        );
    }

    /**
     * Every opt-out site under `app/Http`, as `relative/path::method` => the method's source.
     *
     * @return array<string, string>
     */
    private function optOutSites(): array
    {
        $sites = [];

        /** @var iterable<\SplFileInfo> $files */
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Http')));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());

            if (! str_contains($source, 'withoutCompanyScope') && ! str_contains($source, 'withoutGlobalScopes')) {
                continue;
            }

            $relative = str_replace(app_path('Http').'/', '', $file->getPathname());

            foreach ($this->methods($source) as $method => $body) {
                if (str_contains($body, 'withoutCompanyScope') || str_contains($body, 'withoutGlobalScopes')) {
                    $sites[$relative.'::'.$method] = $body;
                }
            }
        }

        $this->assertNotEmpty($sites, 'no opt-out site was found at all — this guard is vacuous');

        return $sites;
    }

    /**
     * Each method of a class, by brace balance.
     *
     * Crude on purpose and good enough for the question: the alternative is a PHP parser as a
     * dependency, and the only thing needed here is "which lines belong to which method".
     *
     * @return array<string, string>
     */
    private function methods(string $source): array
    {
        $lines = explode("\n", $source);
        $methods = [];
        $current = null;
        $depth = 0;
        $body = '';

        foreach ($lines as $line) {
            if ($current === null) {
                if (preg_match('/function\s+(\w+)\s*\(/', $line, $match) === 1) {
                    $current = $match[1];
                    $body = $line."\n";
                    $depth = substr_count($line, '{') - substr_count($line, '}');

                    // A one-line method, or a signature whose brace is on the next line.
                    if ($depth <= 0 && str_contains($line, '{')) {
                        $methods[$current] = $body;
                        $current = null;
                    }
                }

                continue;
            }

            $body .= $line."\n";
            $depth += substr_count($line, '{') - substr_count($line, '}');

            if ($depth <= 0 && str_contains($body, '{')) {
                $methods[$current] = $body;
                $current = null;
                $body = '';
            }
        }

        return $methods;
    }
}
