<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Access\PasswordPolicy;
use App\Domain\Ai\Answer\Answerer;
use App\Domain\Ai\Answer\Answers;
use App\Domain\Ai\Attachments\Attachments;
use App\Domain\Ai\Attachments\Readers\DelimitedReader;
use App\Domain\Ai\Attachments\Readers\DocumentReader;
use App\Domain\Ai\Attachments\Readers\ImageReader;
use App\Domain\Ai\Attachments\Readers\PdfReader;
use App\Domain\Ai\Attachments\Readers\TextReader;
use App\Domain\Ai\Attachments\Readers\WorkbookReader;
use App\Domain\Ai\Attachments\Recognition\NoTextRecognition;
use App\Domain\Ai\Attachments\Recognition\TesseractRecognition;
use App\Domain\Ai\Attachments\Recognition\TextRecognition;
use App\Domain\Ai\Attachments\Scanning\ClamAvScanner;
use App\Domain\Ai\Attachments\Scanning\FileScanner;
use App\Domain\Ai\Attachments\Scanning\NoFileScanner;
use App\Domain\Ai\Chat\Colleagues;
use App\Domain\Ai\Chat\NoColleagues;
use App\Domain\Ai\Tools\Definitions\AbcTool;
use App\Domain\Ai\Tools\Definitions\AnalyticsQueryTool;
use App\Domain\Ai\Tools\Definitions\AuditTool;
use App\Domain\Ai\Tools\Definitions\CashFlowTool;
use App\Domain\Ai\Tools\Definitions\DataQualityTool;
use App\Domain\Ai\Tools\Definitions\ForecastTool;
use App\Domain\Ai\Tools\Definitions\InsightTool;
use App\Domain\Ai\Tools\Definitions\LegalContractDraftTool;
use App\Domain\Ai\Tools\Definitions\LegalContractReviewTool;
use App\Domain\Ai\Tools\Definitions\LegalDocumentsTool;
use App\Domain\Ai\Tools\Definitions\LegalExpansionTool;
use App\Domain\Ai\Tools\Definitions\LegalLawTool;
use App\Domain\Ai\Tools\Definitions\LegalMissingDocumentsTool;
use App\Domain\Ai\Tools\Definitions\LegalObligationsTool;
use App\Domain\Ai\Tools\Definitions\LegalRemediationTool;
use App\Domain\Ai\Tools\Definitions\LegalRisksTool;
use App\Domain\Ai\Tools\Definitions\LegalStandingTool;
use App\Domain\Ai\Tools\Definitions\LegalTaxDueTool;
use App\Domain\Ai\Tools\Definitions\LegalWorkpaperPackTool;
use App\Domain\Ai\Tools\Definitions\MetricCatalogueTool;
use App\Domain\Ai\Tools\Definitions\ReorderTool;
use App\Domain\Ai\Tools\Definitions\ReportCatalogueTool;
use App\Domain\Ai\Tools\Definitions\ReportTool;
use App\Domain\Ai\Tools\Definitions\ScenarioTool;
use App\Domain\Ai\Tools\Definitions\SubscriptionTool;
use App\Domain\Ai\Tools\Definitions\SyncStatusTool;
use App\Domain\Ai\Tools\Enterprise\EnterpriseTools;
use App\Domain\Ai\Tools\GuardrailToolGuard;
use App\Domain\Ai\Tools\Strategy\StrategyTools;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Analytics\Kpi\MoneyAggregator;
use App\Domain\Analytics\Support\UnitKinds;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Approvals\DifferingDigests;
use App\Domain\Intelligence\Insights\Detectors\AnomalousPeriod;
use App\Domain\Intelligence\Insights\Detectors\BudgetVariance;
use App\Domain\Intelligence\Insights\Detectors\CashShortage;
use App\Domain\Intelligence\Insights\Detectors\ChurnRising;
use App\Domain\Intelligence\Insights\Detectors\Concentration;
use App\Domain\Intelligence\Insights\Detectors\CustomerInactivity;
use App\Domain\Intelligence\Insights\Detectors\DataQualityIssues;
use App\Domain\Intelligence\Insights\Detectors\ExcessInventory;
use App\Domain\Intelligence\Insights\Detectors\InventoryShortage;
use App\Domain\Intelligence\Insights\Detectors\MarginCompression;
use App\Domain\Intelligence\Insights\Detectors\Receivables;
use App\Domain\Intelligence\Insights\Detectors\RecurringRevenueShift;
use App\Domain\Intelligence\Insights\Detectors\RevenueShift;
use App\Domain\Intelligence\Insights\Detectors\StaleData;
use App\Domain\Intelligence\Insights\Detectors\SupplierPriceIncrease;
use App\Domain\Intelligence\Insights\Detectors\UnusualExpense;
use App\Domain\Intelligence\Insights\Detectors\UpcomingRenewals;
use App\Domain\Intelligence\Insights\InsightCache;
use App\Domain\Intelligence\Insights\InsightEngine;
use App\Domain\Intelligence\Insights\Reading;
use App\Domain\Legal\Documents\Correspondence\Mailbox\MailboxConnector;
use App\Domain\Legal\Documents\Correspondence\Mailbox\NoMailboxConnector;
use App\Domain\Legal\Documents\Correspondence\SendDecision;
use App\Domain\Legal\Documents\DocumentPrivilege;
use App\Domain\Support\DataVersion;
use App\Http\Support\RecoveryView;
use App\Http\Support\SpokenValidator;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One tool registry, built in one place, so the list a screen promises and the list a
        // model is given cannot drift apart. It is not a singleton: the call allowance is
        // per-answer, and a shared instance would carry one answer's spent allowance into the
        // next.
        // One reading per request, shared by every detector, because `Reading` remembers the
        // questions it has already answered and the detectors ask overlapping ones. `scoped`
        // rather than `singleton`: the memo holds figures computed for one reader's companies
        // and period, and it is emptied between requests and between queued jobs.
        $this->app->scoped(Reading::class);

        // Same reason, one layer down: `MoneyAggregator` remembers each sum it has worked out,
        // and the nine KPI classes that fold money through it ask overlapping questions of the
        // same ledger within one screen. Scoped so a figure cannot outlive its request.
        $this->app->scoped(MoneyAggregator::class);
        $this->app->scoped(UnitKinds::class);

        // One for the request, because it remembers which privileged papers this request has
        // already been recorded as opening.
        $this->app->scoped(DocumentPrivilege::class);

        // One for the request, because the gate says no deep inside an act and the answer is written by
        // whichever address asked for it.
        $this->app->scoped(DifferingDigests::class);

        // One counter for the whole process, because a write anywhere invalidates a figure
        // remembered anywhere. `boot` hangs the listener that moves it off this instance.
        $this->app->singleton(DataVersion::class);

        // Every detector, in the order they are registered; the engine sorts by severity and
        // size afterwards, so this list is a registry and not a ranking.
        $this->app->bind(InsightEngine::class, static fn ($app): InsightEngine => new InsightEngine([
            $app->make(StaleData::class),
            $app->make(RevenueShift::class),
            $app->make(MarginCompression::class),
            $app->make(Receivables::class),
            $app->make(Concentration::class),
            $app->make(AnomalousPeriod::class),
            $app->make(BudgetVariance::class),
            $app->make(CashShortage::class),
            $app->make(UnusualExpense::class),
            $app->make(SupplierPriceIncrease::class),
            $app->make(CustomerInactivity::class),
            $app->make(InventoryShortage::class),
            $app->make(ExcessInventory::class),
            $app->make(UpcomingRenewals::class),
            $app->make(RecurringRevenueShift::class),
            $app->make(ChurnRising::class),
            // §30's own requirement that the AI consume data quality warnings, met where §39 asks
            // for them: in the Insights Center, beside the figures they spoil.
            $app->make(DataQualityIssues::class),
        ], $app->make(InsightCache::class)));

        // One implementation, named by its interface so the conversation store can be exercised
        // without a gateway behind it.
        $this->app->bind(Answers::class, Answerer::class);
        $this->app->bindIf(Colleagues::class, NoColleagues::class);

        // The readers that know how to get text out of a file, and nothing that knows how to
        // run what it read. A format with no reader here is refused at the type gate rather
        // than passed to a generic one.
        $this->app->bind(Attachments::class, static fn ($app): Attachments => new Attachments([
            new TextReader,
            new DelimitedReader,
            new WorkbookReader,
            new DocumentReader,
            new PdfReader,
            new ImageReader,
        ], $app->make(FileScanner::class), $app->make(TextRecognition::class)));

        // Three services that arrive through an interface. What stands in where one is not connected
        // says "nobody looked", "nothing was read" and "no mailbox is connected", which is what every
        // screen then shows. As shipped nothing scans a file.
        $this->app->bind(FileScanner::class, static fn (): FileScanner => filled($address = config('premier.ai.attachments.clamav.address'))
            ? new ClamAvScanner((string) $address, (int) config('premier.ai.attachments.clamav.seconds', 30))
            : new NoFileScanner);
        // One for the whole process, because it asks the programs once what they can read.
        $this->app->singleton(TextRecognition::class, static fn (): TextRecognition => config('premier.ai.attachments.recognition.enabled')
            ? new TesseractRecognition(
                (int) config('premier.ai.attachments.recognition.max_pages', 50),
                (int) config('premier.ai.attachments.recognition.page_seconds', 60),
                // Below the time the jobs that read a file are given, with room to record what was read.
                min(840, (int) config('premier.ai.attachments.recognition.seconds', 600)),
            )
            : new NoTextRecognition);
        $this->app->bind(MailboxConnector::class, NoMailboxConnector::class);

        // What deciding on a letter to an authority means for the letter, on the one list the shared
        // approval gate asks. Added to that list as it is made, wherever it is made.
        $this->app->singletonIf(DecisionRules::class);
        $this->app->afterResolving(DecisionRules::class, static function (DecisionRules $rules): void {
            $rules->register(ApprovalOperation::CORRESPONDENCE_SEND, SendDecision::class);
        });

        $this->app->bind(ToolRegistry::class, static fn (): ToolRegistry => new ToolRegistry([
            new MetricCatalogueTool,
            app(AnalyticsQueryTool::class),
            new SyncStatusTool,
            app(InsightTool::class),
            new ReportCatalogueTool,
            new ReportTool,
            app(AuditTool::class),
            app(ForecastTool::class),
            // V3 §41's specialists read the V3 engines through these, never through arithmetic of
            // their own: recurring revenue, concentration, reorder sizing, the forward cash
            // statement, the simulator and the data quality conditions.
            new SubscriptionTool,
            new DataQualityTool,
            app(AbcTool::class),
            app(ReorderTool::class),
            new CashFlowTool,
            app(ScenarioTool::class),
            // V4 §27's legal officer reads the legal module's own engines through these and
            // writes nothing: `AiTool` has one execution method and it returns a `ToolResult`, so
            // the owner's autonomy level 3 — the officer proposes, a person decides — is enforced
            // by the interface rather than by each tool's good behaviour.
            app(LegalStandingTool::class),
            app(LegalObligationsTool::class),
            app(LegalDocumentsTool::class),
            app(LegalRemediationTool::class),
            app(LegalExpansionTool::class),
            app(LegalTaxDueTool::class),
            app(LegalMissingDocumentsTool::class),
            app(LegalLawTool::class),
            app(LegalContractReviewTool::class),
            app(LegalContractDraftTool::class),
            app(LegalRisksTool::class),
            app(LegalWorkpaperPackTool::class),
            // What the adviser on strategy reads of the center of one company. It writes nothing either.
            ...array_map(app(...), StrategyTools::ALL),
            // What the connectivity center tells an employee. Reading is all of it.
            ...array_map(app(...), EnterpriseTools::ALL),
        ], app(GuardrailToolGuard::class)));
    }

    public function boot(): void
    {
        // An address this platform writes, in a file or in a message, is followed later and from
        // somewhere else. In production it is never one that travels in the clear.
        if ($this->app->isProduction()) {
            URL::forceScheme('https');
        }

        // Immutable dates everywhere: a ->startOfMonth() that quietly mutates the variable
        // it was called on is a reporting bug waiting to happen.
        Date::use(CarbonImmutable::class);

        // Fail loudly in development on a lazy-loaded relation or a missing attribute,
        // rather than shipping an N+1 query or a silently null figure.
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventAccessingMissingAttributes(! $this->app->isProduction());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        Model::unguard(false);

        // Anything that remembers a figure it has already worked out keys that memory on the
        // data version, and the data version moves here, on the statement that changed a row.
        // One listener for the whole application, registered before any request has run.
        $version = $this->app->make(DataVersion::class);

        DB::listen(static function (QueryExecuted $query) use ($version): void {
            if (DataVersion::changesRows($query->sql)) {
                $version->advance();
            }
        });

        // A financial query that takes seconds is a problem to see, not to tolerate.
        if (! $this->app->isProduction()) {
            DB::whenQueryingForLongerThan(3000, function (): void {
                logger()->channel('single')->warning('Slow query batch exceeded 3s.');
            });
        }

        // The owner's stored policy, not a copy of it. This used to be a hand-written fifth
        // copy of rules that `PasswordPolicy` had already replaced, so `Password::default()`
        // would have quietly enforced the fourteen-character rule the owner removed. The
        // closure is lazy on purpose: it reads a stored setting, and boot runs long before
        // there is a settings table to read during a fresh migration.
        Password::defaults(fn () => PasswordPolicy::current()->rule());

        // Every form and list of the platform names a field as its reader does.
        Validator::resolver(static fn (Translator $words, array $data, array $rules, array $messages, array $names): SpokenValidator => new SpokenValidator($words, $data, $rules, $messages, $names));

        $this->configureRateLimiting();
    }

    /**
     * Rate limits.
     *
     * Sign-in is limited per email AND per IP: per-email alone lets one host work through a
     * list of addresses, per-IP alone lets a botnet work through one address.
     */
    private function configureRateLimiting(): void
    {
        /*
         * The per-account bucket is the caller's own account where there is one. `POST
         * /auth/reauthenticate` carries this limiter and sends no email, so every authenticated
         * caller shared one bucket keyed on the empty string: one of them exhausted it for all
         * of them, and a caller could also pick which bucket to spend by choosing what to send.
         */
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by($request->user()
                ? 'user:'.$request->user()->getAuthIdentifier()
                : 'email:'.mb_strtolower(self::spoken($request, 'email'))),
            Limit::perMinute(20)->by('ip:'.$request->ip()),
        ]);

        /*
         * Verifying the password again inside a session: changing it, re-authenticating, and
         * turning two-factor off. Keyed on the authenticated user, because the account being
         * guessed at is the session's own and the caller cannot choose it. `CredentialCheck`'s
         * lockout is what actually stops a determined attempt; this is the second belt.
         */
        RateLimiter::for('password-verify', fn (Request $request) => [
            Limit::perMinute(5)->by('user:'.($request->user()?->getAuthIdentifier() ?? $request->ip())),
            Limit::perMinute(20)->by('ip:'.$request->ip()),
        ]);

        RateLimiter::for('two-factor', fn (Request $request) => [
            Limit::perMinute(10)->by('challenge:'.substr(self::spoken($request, 'challenge_token'), 0, 16)),
            Limit::perMinute(30)->by('ip:'.$request->ip()),
        ]);

        // What providers send. One door at a time first, so that a flood at one leaves the others open. Both are the same
        // whether the door is there or not.
        RateLimiter::for('hooks', static fn (Request $request): array => [
            Limit::perMinute((int) config('premier.hub.of_a_door'))->by('door:'.hash('sha256', (string) $request->route('door'))),
            Limit::perMinute((int) config('premier.hub.of_an_address'))->by('knocks:'.$request->ip()),
        ]);

        // Somebody with a link and no account: an invitation, or a room of documents. The link is
        // too long to guess, and this keeps a program from trying. By address and by nothing the
        // caller sends, because what they send is what is being guessed.
        RateLimiter::for('outside', fn (Request $request) => Limit::perMinute(30)->by('ip:'.$request->ip()));

        // The pages those links open. Counted apart from the above, so that opening one takes nothing
        // from what it may then ask for.
        RateLimiter::for('outside-page', fn (Request $request) => Limit::perMinute(60)->by('ip:'.$request->ip()));

        // Opening the way back into somebody's account. What may be opened in a day is counted where it
        // is opened; this is about attempts, the refused ones among them.
        RateLimiter::for('recovery-open', fn (Request $request) => Limit::perHour(20)
            ->by('user:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // The other side of it, with a link and no session. By address as above, and by the link as
        // well, so that one link is not worked at from many places. Its digest and not the link itself,
        // because what a limit is counted by is written down.
        RateLimiter::for('recovery-use', fn (Request $request) => [
            Limit::perMinute(30)->by('ip:'.$request->ip()),
            Limit::perMinute(10)->by('link:'.hash('sha256', self::spoken($request, 'token').'|'.self::spoken($request, 'session'))),
        ]);

        // The person who did not ask for it. By their name from this address and by the address, and not
        // by the name alone: whoever knows it could keep them out by typing it, here or at the sign-in.
        RateLimiter::for('recovery-stop', fn (Request $request) => array_map(
            static fn (Limit $limit): Limit => $limit->response(static fn (Request $request, array $headers) => RecoveryView::stopTriedTooOften($headers)),
            [
                Limit::perMinute(5)->by('stop:'.hash('sha256', mb_strtolower(trim(self::spoken($request, 'email'))).'|'.$request->ip())),
                Limit::perMinute(20)->by('ip:'.$request->ip()),
            ],
        ));

        RateLimiter::for('api', fn (Request $request) => $request->user()
            ? Limit::perMinute(300)->by('user:'.$request->user()->getAuthIdentifier())
            : Limit::perMinute(30)->by('ip:'.$request->ip()));

        // Exports launch a browser or build a workbook; they are deliberately scarce.
        RateLimiter::for('exports', fn (Request $request) => Limit::perMinute(6)
            ->by('user:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Six ILIKE scans per request. Generous enough to type ahead in a search box — a
        // character every second for a minute — and not generous enough to walk the mirror.
        // An analytical query can touch a lot of rows. The ceiling is generous enough that a person
        // exploring the data never meets it, and low enough that a loop cannot turn the Statistics
        // Centre into a way of exhausting the database the rest of the product depends on.
        RateLimiter::for('analytics', static fn (Request $request): Limit => Limit::perMinute(90)
            ->by('user:'.($request->user()?->id ?? $request->ip())));

        RateLimiter::for('search', fn (Request $request) => Limit::perMinute(60)
            ->by('user:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Every question costs money and holds a database connection while the gateway thinks.
        // Twelve a minute is faster than anybody reads an answer, and slow enough that a stuck
        // client retrying in a loop spends a few cents rather than the month's budget. The
        // budget keeper is the real limit; this is the one that applies before any money moves.
        RateLimiter::for('ai', static fn (Request $request): Limit => Limit::perMinute(12)
            ->by('user:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // A manual sync hits the owner's Odoo instance, which has its own rate budget.
        RateLimiter::for('sync', fn (Request $request) => Limit::perMinute(4)
            ->by('user:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }

    /** What was sent under a name, where it is a word. A list or nothing at all is no word. */
    private static function spoken(Request $request, string $name): string
    {
        $sent = $request->input($name);

        return is_string($sent) ? $sent : '';
    }
}
