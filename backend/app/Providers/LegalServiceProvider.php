<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Access\AdviserAccountWatch;
use App\Domain\Access\EntityClock;
use App\Domain\Ai\Attachments\LegalTextReader;
use App\Domain\Ai\Chat\ConsultationsInMemory;
use App\Domain\Ai\Executives\ExecutiveReview;
use App\Domain\Ai\Executives\ReviewsInMemory;
use App\Domain\Ai\Executives\TaxOnProfit;
use App\Domain\Ai\Research\ChangeExplainer;
use App\Domain\Ai\Research\ClauseWriter;
use App\Domain\Ai\Research\RuleDrafter;
use App\Domain\Ai\Research\SourceFinder;
use App\Domain\Ai\Tools\AdvisorPackOffer;
use App\Domain\Ai\Tools\TaxesOwed;
use App\Domain\Analytics\Support\ProvenanceLine;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Business\GlobalSearch;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Business\Profiles\BusinessActivity;
use App\Domain\Intelligence\CashFlow\CashRestsOn;
use App\Domain\Intelligence\CashFlow\LegalPaymentSource;
use App\Domain\Intelligence\CashFlow\TaxLiabilitySource;
use App\Domain\Legal\ActivityNames;
use App\Domain\Legal\Advisers\AdviceSubject;
use App\Domain\Legal\Advisers\EngagementDecision;
use App\Domain\Legal\Advisers\OpensReports;
use App\Domain\Legal\Advisers\SignOffDecision;
use App\Domain\Legal\Books\CompletenessDecision;
use App\Domain\Legal\Books\OwnBooksDecision;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Capabilities\RegisterSwitches;
use App\Domain\Legal\Capabilities\TellsWhatIsThere;
use App\Domain\Legal\Closing\ClosingApproval;
use App\Domain\Legal\Closing\ClosingDecision;
use App\Domain\Legal\Closing\ClosingReadiness;
use App\Domain\Legal\Closing\ClosingSnapshot;
use App\Domain\Legal\Closing\LedgerReview;
use App\Domain\Legal\DataRooms\RoomReleaseDecision;
use App\Domain\Legal\Derived\DealingsInTheBooks;
use App\Domain\Legal\Derived\TradeInTheBooks;
use App\Domain\Legal\Discovery\NobodyIsTold;
use App\Domain\Legal\Discovery\TellsOfTheLaw;
use App\Domain\Legal\Documents\Contracts\ContractDecision;
use App\Domain\Legal\Documents\Contracts\KeepsDraftPapers;
use App\Domain\Legal\Documents\Contracts\WordsAClause;
use App\Domain\Legal\Fetch\Search\FindsOfficialPages;
use App\Domain\Legal\Filings\AdoptionDecision;
use App\Domain\Legal\Filings\FilingApproval;
use App\Domain\Legal\Filings\FilingConnectors;
use App\Domain\Legal\Filings\FilingDecision;
use App\Domain\Legal\Filings\FilingFigures;
use App\Domain\Legal\Filings\NoTaxonomyValidator;
use App\Domain\Legal\Filings\PublishedLibrary;
use App\Domain\Legal\Filings\TaxonomyValidator;
use App\Domain\Legal\Guardrails\FindingReader;
use App\Domain\Legal\Guardrails\IntegrationSignal;
use App\Domain\Legal\Guardrails\ReadsFindings;
use App\Domain\Legal\Industries\UsualSubjects;
use App\Domain\Legal\JurisdictionRetention;
use App\Domain\Legal\Modules\Sanctions\SanctionsNews;
use App\Domain\Legal\Monitoring\ReadsSourceText;
use App\Domain\Legal\Monitoring\Watch\ExplainsChanges;
use App\Domain\Legal\Monitoring\Watch\ReadsTheBooks;
use App\Domain\Legal\Officer\ReviewsTogether;
use App\Domain\Legal\Outward\OutwardCarriers;
use App\Domain\Legal\Outward\OutwardDecision;
use App\Domain\Legal\Packs\Research\DraftsFromLaw;
use App\Domain\Legal\Products\ProductCaseNews;
use App\Domain\Legal\Products\ProductRequests;
use App\Domain\Legal\Products\ProductsInDemand;
use App\Domain\Legal\Products\ProductTrade;
use App\Domain\Legal\Profile\RegistrationChanges;
use App\Domain\Legal\Risk\RiskFineDecision;
use App\Domain\Legal\Tax\OutstandingTax;
use App\Domain\Legal\Tax\PostedTaxLines;
use App\Domain\Legal\Tax\ProfitTaxOfBooks;
use App\Domain\Legal\Tax\SalesTaxedAbroad;
use App\Domain\Legal\Tax\SupplierDocuments;
use App\Domain\Legal\Tax\TaxDecision;
use App\Domain\Legal\Tax\TaxLiabilityDecision;
use App\Domain\Legal\Tax\TradeLines;
use App\Domain\Legal\Tower\BooksMoved;
use App\Domain\Legal\Work\TaskSubjects;
use App\Domain\Legal\Work\WorkFailures;
use App\Domain\Legal\Workspace\Acts\ProposalDecision;
use App\Domain\Legal\Workspace\LegalSearch;
use App\Domain\Legal\Workspace\Memory\CorporateMemory;
use App\Domain\Legal\Workspace\Memory\DecisionsInMemory;
use App\Domain\Legal\Workspace\Memory\FilingsInMemory;
use App\Domain\Legal\Workspace\Memory\LettersInMemory;
use App\Domain\Legal\Workspace\Memory\PapersInMemory;
use App\Domain\Legal\Workspace\Search\AreasByName;
use App\Domain\Notifications\LegalNotices;
use App\Domain\Notifications\PartsAtRest;
use App\Domain\Quality\LegalReadiness;
use App\Domain\Quality\TaxAgreement;
use App\Domain\Reporting\Definition\LegalReports;
use App\Domain\Reporting\Definition\RuleReports;
use App\Domain\Reporting\MadeLater;
use App\Http\Support\AskableRecords;
use App\Jobs\Contracts\LegalWork;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\User;
use App\Providers\Legal\AdvisorPacks;
use App\Providers\Legal\BooksFilingFigures;
use App\Providers\Legal\BooksForMonitoring;
use App\Providers\Legal\BooksLedgerReview;
use App\Providers\Legal\BooksMovedSince;
use App\Providers\Legal\BooksOfDealings;
use App\Providers\Legal\BooksOfTrade;
use App\Providers\Legal\BooksSnapshot;
use App\Providers\Legal\CentreNotices;
use App\Providers\Legal\CentrePartsAtRest;
use App\Providers\Legal\CompanyTaxChanges;
use App\Providers\Legal\ComplianceReportFiles;
use App\Providers\Legal\ContractPapers;
use App\Providers\Legal\CustomersWhoHeldTaxBack;
use App\Providers\Legal\DemandOfProducts;
use App\Providers\Legal\DocumentsOfSuppliers;
use App\Providers\Legal\EvidencePackages;
use App\Providers\Legal\FindingsInSearch;
use App\Providers\Legal\LegalCostsInCash;
use App\Providers\Legal\LegalReportRows;
use App\Providers\Legal\LinesOfTrade;
use App\Providers\Legal\ProductCaseNotices;
use App\Providers\Legal\ProfitTaxStated;
use App\Providers\Legal\RuleReportRows;
use App\Providers\Legal\RuleWorkings;
use App\Providers\Legal\SanctionsNotices;
use App\Providers\Legal\SubjectsOfActivities;
use App\Providers\Legal\TaxBalances;
use App\Providers\Legal\TaxDueInCash;
use App\Providers\Legal\TaxesOwedOnRecord;
use App\Providers\Legal\TaxInThreePlaces;
use App\Providers\Legal\TaxLinesOfTheBooks;
use App\Providers\Legal\TradeInProducts;
use App\Providers\Legal\WhatCashRestsOn;
use App\Providers\Legal\WhatIsThere;
use App\Providers\Legal\WhatRecordsLack;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\ServiceProvider;

/**
 * The Legal & Compliance Center's own bindings and model guards.
 *
 * The two `deleting` listeners are registered here rather than in the models' own `booted()` for the
 * reason `OdooServiceProvider` gives for the connection guard: a model may not import a domain layer
 * (ARCHITECTURE.md rule 1, enforced by `LayeringTest`), and a guard that has to count rows in eight
 * tables belongs to the domain.
 *
 * `LegalEntityContext` is still bound in `OdooServiceProvider`, where it was registered before this
 * provider existed. Moving it is a change to a binding that every legal query resolves, with no
 * behaviour to gain, so it stays where it works and is named here so nobody has to search for it.
 */
class LegalServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // An interface with one implementation, so that an outage of the registers can be rehearsed:
        // every guardrail says what it does then, and a test has to be able to make it happen.
        $this->app->bind(ReadsFindings::class, FindingReader::class);

        // What a file holds, and so whether an engagement opens it, is known where reports are read.
        $this->app->bind(OpensReports::class, AskableRecords::class);

        // The legal module may not know how accounts arrive, so it is handed the question already
        // joined to the answer the freshness line on every screen gives.
        $this->app->bind(IntegrationSignal::class, static fn ($app): IntegrationSignal => new IntegrationSignal(
            static fn (array $companyIds): ?string => $app->make(ProvenanceLine::class)->troubleWith($companyIds),
        ));

        // A rule compares the codes of the business profiles, whose names the legal module may not read.
        $this->app->bind(ActivityNames::class, static fn (): ActivityNames => new ActivityNames(array_map(
            static fn (BusinessActivity $one): array => ['en' => $one->label, 'ar' => $one->labelAr],
            ActivityRegistry::all(),
        )));

        // One search box. The legal records join it here, because neither module may name the other.
        $this->app->bind(GlobalSearch::class, static fn ($app): GlobalSearch => new GlobalSearch([
            'legal' => static fn (User $reader): array => [
                ...$app->make(LegalSearch::class)->definitions($reader),
                ...$app->make(FindingsInSearch::class)->definitions($reader),
            ],
        ], [
            'legal' => static fn (User $reader, string $words): array => $app->make(AreasByName::class)->called($reader, $words),
        ]));

        // The one set of file readers and the one screen for text that addresses an assistant, both of
        // which belong to the uploader's module. `Domain\Legal` names what it needs and not where it is.
        $this->app->bind(ReadsSourceText::class, LegalTextReader::class);

        /*
         * The closing workspace reads the books audit through an interface, because the module it
         * lives in may not import the one the audit lives in.
         *
         * `ClosingReadiness` is bound as well, and that line matters: a class with a default value
         * for a constructor argument gets the default unless something is bound, so a workspace
         * asking for a readiness would be handed one that has checked nothing.
         */
        $this->app->bind(LedgerReview::class, BooksLedgerReview::class);
        $this->app->bind(ClosingReadiness::class, static fn (Application $app): ClosingReadiness => new ClosingReadiness(
            $app->make(LedgerReview::class),
        ));
        $this->app->bind(ClosingSnapshot::class, BooksSnapshot::class);
        $this->app->tag([ComplianceReportFiles::class, EvidencePackages::class], MadeLater::class);
        $this->app->bind(BooksMoved::class, BooksMovedSince::class);

        $this->app->scoped(RuleReports::class, RuleReportRows::class);
        $this->app->scoped(LegalReports::class, LegalReportRows::class);

        // The cash statement reads no law, so which taxes fall due is told to it.
        $this->app->bind(TaxLiabilitySource::class, TaxDueInCash::class);
        $this->app->bind(LegalPaymentSource::class, LegalCostsInCash::class);
        $this->app->bind(CashRestsOn::class, WhatCashRestsOn::class);

        // What takes something off a tax liability may not take off more than is owed, and what is owed
        // is worked out where the returns, the payments and the books are read together.
        $this->app->bind(OutstandingTax::class, TaxBalances::class);
        // What a tax on profit comes to rests on the profit, which the finance module states.
        $this->app->bind(ProfitTaxOfBooks::class, RuleWorkings::class);

        // The data quality page asks what the legal records lack, and may not read them itself.
        $this->app->scoped(LegalReadiness::class, WhatRecordsLack::class);
        $this->app->scoped(TaxAgreement::class, TaxInThreePlaces::class);

        // What the assistant is told by things it may not reach for itself.
        $this->app->bind(TaxesOwed::class, TaxesOwedOnRecord::class);
        $this->app->bind(AdvisorPackOffer::class, AdvisorPacks::class);
        // The executives' review: what the law makes of a profit is told to it, and the officer's round
        // asks for one without knowing what is in it.
        $this->app->bind(TaxOnProfit::class, ProfitTaxStated::class);
        $this->app->bind(ReviewsTogether::class, ExecutiveReview::class);
        // An entity's history is read out of these and out of nothing else. A store added here is read
        // under the same question, and stops answering with everything else when somebody's access ends.
        $this->app->bind(CorporateMemory::class, static fn (Application $app): CorporateMemory => new CorporateMemory([
            $app->make(ConsultationsInMemory::class),
            $app->make(LettersInMemory::class),
            $app->make(DecisionsInMemory::class),
            $app->make(FilingsInMemory::class),
            $app->make(PapersInMemory::class),
            $app->make(ReviewsInMemory::class),
        ], $app->make(EntityClock::class)));

        $this->app->bind(FilingFigures::class, BooksFilingFigures::class);
        // Where a maintained validator is installed, it is named here.
        $this->app->bind(TaxonomyValidator::class, NoTaxonomyValidator::class);
        // Where a connection to an authority is built, it is registered on this. None is shipped.
        $this->app->singleton(FilingConnectors::class);
        // And one for anything else that would be done outside. None is shipped, so all of it is blocked.
        $this->app->singleton(OutwardCarriers::class);

        // What a decision on the shared approval gate means for the thing it was about. One list for
        // the whole request, because a gate holding an empty one would let every decision through
        // unchecked and leave nothing to show for it.
        // What work may be about besides the law. Each module adds its own as this is made.
        $this->app->singletonIf(TaskSubjects::class);
        $this->app->singleton(DecisionRules::class, static function (Application $app): DecisionRules {
            $rules = new DecisionRules($app);

            foreach (ClosingApproval::DECISIONS as $operation) {
                $rules->register($operation, ClosingDecision::class);
            }

            foreach (FilingApproval::STAGES as $stage) {
                $rules->register($stage, FilingDecision::class);
            }

            foreach (TaxDecision::OPERATIONS as $operation) {
                $rules->register($operation, TaxDecision::class);
            }

            foreach (PublishedLibrary::OPERATIONS as $operation) {
                $rules->register($operation, AdoptionDecision::class);
            }

            foreach (array_keys(ProductRequests::ABOUT) as $operation) {
                $rules->register($operation, ProductRequests::class);
            }

            foreach (OutwardDecision::OPERATIONS as $operation) {
                $rules->register($operation, OutwardDecision::class);
            }

            $rules->register(ApprovalOperation::ADVISER_ENGAGE, EngagementDecision::class);
            $rules->register(ApprovalOperation::AI_PROPOSAL_ACCEPT, ProposalDecision::class);
            $rules->register(ApprovalOperation::DOCUMENT_SHARE_EXTERNAL, RoomReleaseDecision::class);
            $rules->register(ApprovalOperation::CONTRACT_TEXT_APPROVE, ContractDecision::class);
            $rules->register(ApprovalOperation::TAX_LIABILITY_RESOLVE, TaxLiabilityDecision::class);
            $rules->register(ApprovalOperation::OWN_BOOKS_RECORD, OwnBooksDecision::class);
            $rules->register(ApprovalOperation::OWN_BOOKS_COMPLETE, CompletenessDecision::class);
            $rules->register(ApprovalOperation::RISK_FINE_LOWER, RiskFineDecision::class);
            $rules->register(ApprovalOperation::TAX_SETTINGS_CHANGE, CompanyTaxChanges::class);
            $rules->register(ApprovalOperation::TAX_REGISTRATION_CHANGE, RegistrationChanges::class);
            $rules->register(ApprovalOperation::TAX_REGISTER_SWITCH, RegisterSwitches::class);

            foreach (AdviceSubject::SIGNED as $operation) {
                $rules->register($operation, SignOffDecision::class);
            }

            return $rules;
        });

        // What a scheduled look reads of the books, and what may put a changed text into plain words.
        // Both live in modules `Domain\Legal` does not import.
        $this->app->bind(ReadsTheBooks::class, BooksForMonitoring::class);
        $this->app->bind(ExplainsChanges::class, ChangeExplainer::class);
        $this->app->bind(DraftsFromLaw::class, RuleDrafter::class);
        // A clause a model words, and the paper of a draft, which takes what prints a page.
        $this->app->bind(WordsAClause::class, ClauseWriter::class);
        $this->app->bind(KeepsDraftPapers::class, ContractPapers::class);
        $this->app->bind(FindsOfficialPages::class, SourceFinder::class);
        $this->app->bindIf(TellsOfTheLaw::class, NobodyIsTold::class);
        // Which subjects of law are worth looking up for a line of work: the profiles of the business say it.
        $this->app->bind(UsualSubjects::class, SubjectsOfActivities::class);
        // What the mirrored books come to. Every amount is the analytics engine's own figure of them.
        $this->app->bind(DealingsInTheBooks::class, BooksOfDealings::class);
        $this->app->bind(PostedTaxLines::class, TaxLinesOfTheBooks::class);
        $this->app->bind(TradeLines::class, LinesOfTrade::class);
        $this->app->bind(TradeInTheBooks::class, BooksOfTrade::class);
        $this->app->bind(SupplierDocuments::class, DocumentsOfSuppliers::class);
        $this->app->bind(SalesTaxedAbroad::class, CustomersWhoHeldTaxBack::class);
        $this->app->bind(ProductsInDemand::class, DemandOfProducts::class);
        $this->app->bind(ProductTrade::class, TradeInProducts::class);

        // Serious harm and a recall are told at once, and what follows from them is worked out again.
        $this->app->bind(ProductCaseNews::class, ProductCaseNotices::class);
        $this->app->bind(SanctionsNews::class, SanctionsNotices::class);

        // What the centre has to tell anybody, for the one place that tells people.
        $this->app->bind(LegalNotices::class, CentreNotices::class);

        // Which parts of the centre are on, read once for each request, and what they stand on.
        $this->app->scoped(CapabilityStates::class);
        $this->app->bind(PartsAtRest::class, CentrePartsAtRest::class);
        $this->app->scoped(TellsWhatIsThere::class, WhatIsThere::class);
    }

    public function boot(): void
    {
        // Legal work that gave up is counted, so that whoever keeps the platform running is told. What
        // became of the record it was working on is said on that record, by the job itself.
        Queue::failing(static function (JobFailed $event): void {
            $job = $event->job->resolveName();

            if (is_subclass_of($job, LegalWork::class)) {
                WorkFailures::count($job, $event->job->uuid(), $event->exception);
            }
        });

        /*
         * Deleting a jurisdiction or an authority is guarded, from here.
         *
         * Every key pointing at `jurisdictions` is ON DELETE SET NULL except `legal_authorities`,
         * which cascades. So an unguarded delete would orphan the child jurisdictions, delete the
         * authorities, detach every entity, establishment, registration and source in that
         * jurisdiction — and null `approvals.jurisdiction_id`, leaving a record of an authorisation
         * that can no longer say what it authorised. §4 requires that specificity and §30 forbids
         * rewriting the record; none of it would have raised an error.
         *
         * A model event, so the guard holds on every path: an endpoint, a console script, a queued
         * job, a tinker session. The controller answers 409 with the counts before reaching this, so
         * that the owner meets a sentence rather than a 500; this is the backstop for every caller
         * that is not that controller.
         */
        Jurisdiction::deleting(static function (Jurisdiction $jurisdiction): void {
            JurisdictionRetention::assertSafeToDelete($jurisdiction);
        });

        LegalAuthority::deleting(static function (LegalAuthority $authority): void {
            JurisdictionRetention::assertAuthoritySafeToDelete($authority);
        });

        // What an adviser signs rests on somebody's word that the account is theirs, and that ends when
        // anybody else does something to the account, on whichever path.
        AdviserAccountWatch::begin();
    }
}
