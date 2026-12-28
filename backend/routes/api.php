<?php

declare(strict_types=1);

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Http\Controllers\Api\V1\AbcController;
use App\Http\Controllers\Api\V1\AccountKindController;
use App\Http\Controllers\Api\V1\Admin\AccountRecoveryController;
use App\Http\Controllers\Api\V1\Admin\AccountRoleController;
use App\Http\Controllers\Api\V1\Admin\AuditLogController;
use App\Http\Controllers\Api\V1\Admin\BrandController;
use App\Http\Controllers\Api\V1\Admin\CompanyAdminController;
use App\Http\Controllers\Api\V1\Admin\CompanyAuthorityController;
use App\Http\Controllers\Api\V1\Admin\DataQualityController;
use App\Http\Controllers\Api\V1\Admin\ExpenseCategoryController;
use App\Http\Controllers\Api\V1\Admin\FilesSetAsideController;
use App\Http\Controllers\Api\V1\Admin\OdooConnectionController;
use App\Http\Controllers\Api\V1\Admin\OdooPrivateDestinationController;
use App\Http\Controllers\Api\V1\Admin\ReconciliationController;
use App\Http\Controllers\Api\V1\Admin\RevenueCategoryController;
use App\Http\Controllers\Api\V1\Admin\RoleAdminController;
use App\Http\Controllers\Api\V1\Admin\SyncController;
use App\Http\Controllers\Api\V1\Admin\TargetController;
use App\Http\Controllers\Api\V1\Admin\ThresholdController;
use App\Http\Controllers\Api\V1\Admin\UserAdminController;
use App\Http\Controllers\Api\V1\AiAdminController;
use App\Http\Controllers\Api\V1\AiBenchmarkController;
use App\Http\Controllers\Api\V1\AiChatController;
use App\Http\Controllers\Api\V1\AiController;
use App\Http\Controllers\Api\V1\AnalyticsController;
use App\Http\Controllers\Api\V1\Auth\DeviceController;
use App\Http\Controllers\Api\V1\Auth\FederatedSignInController;
use App\Http\Controllers\Api\V1\Auth\InvitationController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\PasswordController;
use App\Http\Controllers\Api\V1\Auth\ReauthenticationController;
use App\Http\Controllers\Api\V1\Auth\RecoveryController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Api\V1\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Api\V1\Auth\TwoFactorSetupController;
use App\Http\Controllers\Api\V1\BudgetController;
use App\Http\Controllers\Api\V1\CashFlowController;
use App\Http\Controllers\Api\V1\CompanyController;
use App\Http\Controllers\Api\V1\CompanySelectionController;
use App\Http\Controllers\Api\V1\Consolidation\ChartController as ConsolidationChartController;
use App\Http\Controllers\Api\V1\Consolidation\ContactController as ConsolidationContactController;
use App\Http\Controllers\Api\V1\Consolidation\EntryController as ConsolidationEntryController;
use App\Http\Controllers\Api\V1\Consolidation\GroupController as ConsolidationGroupController;
use App\Http\Controllers\Api\V1\Consolidation\MatchController as ConsolidationMatchController;
use App\Http\Controllers\Api\V1\Consolidation\PaperController as ConsolidationPaperController;
use App\Http\Controllers\Api\V1\Consolidation\PolicyController as ConsolidationPolicyController;
use App\Http\Controllers\Api\V1\Consolidation\ReportController as ConsolidationReportController;
use App\Http\Controllers\Api\V1\Consolidation\StructureController as ConsolidationStructureController;
use App\Http\Controllers\Api\V1\ConversationsKeptController;
use App\Http\Controllers\Api\V1\CustomerController;
use App\Http\Controllers\Api\V1\DashboardBuilderController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DeliveryController;
use App\Http\Controllers\Api\V1\ExportController;
use App\Http\Controllers\Api\V1\Hooks\KnockController;
use App\Http\Controllers\Api\V1\InsightController;
use App\Http\Controllers\Api\V1\InventoryController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\KpiDefinitionController;
use App\Http\Controllers\Api\V1\LedgerController;
use App\Http\Controllers\Api\V1\Legal\AdviserAssignedController;
use App\Http\Controllers\Api\V1\Legal\AdviserAssignmentController;
use App\Http\Controllers\Api\V1\Legal\AdviserPortalController;
use App\Http\Controllers\Api\V1\Legal\AdvisorController;
use App\Http\Controllers\Api\V1\Legal\BookCompletenessController;
use App\Http\Controllers\Api\V1\Legal\BookRecordsController;
use App\Http\Controllers\Api\V1\Legal\BookRightsController;
use App\Http\Controllers\Api\V1\Legal\BooksAuditController;
use App\Http\Controllers\Api\V1\Legal\ClosingController;
use App\Http\Controllers\Api\V1\Legal\ClosingDecisionController;
use App\Http\Controllers\Api\V1\Legal\ClosingDocumentController;
use App\Http\Controllers\Api\V1\Legal\ClosingFiguresController;
use App\Http\Controllers\Api\V1\Legal\ClosingPackageController;
use App\Http\Controllers\Api\V1\Legal\ClosingRecordController;
use App\Http\Controllers\Api\V1\Legal\CompanyLawResearchController;
use App\Http\Controllers\Api\V1\Legal\CompanyMailboxController;
use App\Http\Controllers\Api\V1\Legal\ComplianceEntityController;
use App\Http\Controllers\Api\V1\Legal\ComplianceModuleController;
use App\Http\Controllers\Api\V1\Legal\ComplianceNoticeController;
use App\Http\Controllers\Api\V1\Legal\ComplianceRecordController;
use App\Http\Controllers\Api\V1\Legal\ComplianceRegisterController;
use App\Http\Controllers\Api\V1\Legal\ComplianceReportController;
use App\Http\Controllers\Api\V1\Legal\ComplianceRequirementController;
use App\Http\Controllers\Api\V1\Legal\ComplianceWorkflowController;
use App\Http\Controllers\Api\V1\Legal\CountryPackController;
use App\Http\Controllers\Api\V1\Legal\CustomReportController;
use App\Http\Controllers\Api\V1\Legal\DataRoomController;
use App\Http\Controllers\Api\V1\Legal\DividendPaymentController;
use App\Http\Controllers\Api\V1\Legal\EngagementController;
use App\Http\Controllers\Api\V1\Legal\EntityBooksController;
use App\Http\Controllers\Api\V1\Legal\EntityChangeController;
use App\Http\Controllers\Api\V1\Legal\EntityDutyController;
use App\Http\Controllers\Api\V1\Legal\EntityEntriesController;
use App\Http\Controllers\Api\V1\Legal\EntityFactController;
use App\Http\Controllers\Api\V1\Legal\EntityGovernanceController;
use App\Http\Controllers\Api\V1\Legal\EntityIntakeController;
use App\Http\Controllers\Api\V1\Legal\EntityLifecycleController;
use App\Http\Controllers\Api\V1\Legal\EntityOnboardingController;
use App\Http\Controllers\Api\V1\Legal\EntityPlaceController;
use App\Http\Controllers\Api\V1\Legal\EntityProfileController;
use App\Http\Controllers\Api\V1\Legal\EntityRegistrationController;
use App\Http\Controllers\Api\V1\Legal\EntityStatementsController;
use App\Http\Controllers\Api\V1\Legal\ExpansionResearchController;
use App\Http\Controllers\Api\V1\Legal\ExpansionStudyController;
use App\Http\Controllers\Api\V1\Legal\FilingConnectionController;
use App\Http\Controllers\Api\V1\Legal\FilingController;
use App\Http\Controllers\Api\V1\Legal\FilingDecisionController;
use App\Http\Controllers\Api\V1\Legal\FilingDocumentController;
use App\Http\Controllers\Api\V1\Legal\FilingFormController;
use App\Http\Controllers\Api\V1\Legal\FilingLayoutController;
use App\Http\Controllers\Api\V1\Legal\FilingSubmissionController;
use App\Http\Controllers\Api\V1\Legal\FilingTaxonomyController;
use App\Http\Controllers\Api\V1\Legal\FormsOfCompanyController;
use App\Http\Controllers\Api\V1\Legal\GovernanceActController;
use App\Http\Controllers\Api\V1\Legal\GuardrailController;
use App\Http\Controllers\Api\V1\Legal\GuardrailPolicyController;
use App\Http\Controllers\Api\V1\Legal\GuardrailReleaseController;
use App\Http\Controllers\Api\V1\Legal\InternalControlController;
use App\Http\Controllers\Api\V1\Legal\JurisdictionController;
use App\Http\Controllers\Api\V1\Legal\LawDiscoveryController;
use App\Http\Controllers\Api\V1\Legal\LawResearchController;
use App\Http\Controllers\Api\V1\Legal\LegalApprovalController;
use App\Http\Controllers\Api\V1\Legal\LegalArrangementController;
use App\Http\Controllers\Api\V1\Legal\LegalAuditController;
use App\Http\Controllers\Api\V1\Legal\LegalCalendarController;
use App\Http\Controllers\Api\V1\Legal\LegalCaseController;
use App\Http\Controllers\Api\V1\Legal\LegalChoiceController;
use App\Http\Controllers\Api\V1\Legal\LegalContractTextController;
use App\Http\Controllers\Api\V1\Legal\LegalControlTowerController;
use App\Http\Controllers\Api\V1\Legal\LegalCorrespondenceController;
use App\Http\Controllers\Api\V1\Legal\LegalCorrespondenceWorkController;
use App\Http\Controllers\Api\V1\Legal\LegalCostController;
use App\Http\Controllers\Api\V1\Legal\LegalCrossingController;
use App\Http\Controllers\Api\V1\Legal\LegalDealingController;
use App\Http\Controllers\Api\V1\Legal\LegalDocumentController;
use App\Http\Controllers\Api\V1\Legal\LegalDocumentLinkController;
use App\Http\Controllers\Api\V1\Legal\LegalDocumentPrivilegeController;
use App\Http\Controllers\Api\V1\Legal\LegalDocumentReadingController;
use App\Http\Controllers\Api\V1\Legal\LegalEntityAccessController;
use App\Http\Controllers\Api\V1\Legal\LegalEntityController;
use App\Http\Controllers\Api\V1\Legal\LegalExchangeRateController;
use App\Http\Controllers\Api\V1\Legal\LegalExecutiveReviewController;
use App\Http\Controllers\Api\V1\Legal\LegalGroupComparisonController;
use App\Http\Controllers\Api\V1\Legal\LegalHolidayController;
use App\Http\Controllers\Api\V1\Legal\LegalInboxController;
use App\Http\Controllers\Api\V1\Legal\LegalIndustryController;
use App\Http\Controllers\Api\V1\Legal\LegalIntercompanyController;
use App\Http\Controllers\Api\V1\Legal\LegalLossScheduleController;
use App\Http\Controllers\Api\V1\Legal\LegalModuleController;
use App\Http\Controllers\Api\V1\Legal\LegalObligationController;
use App\Http\Controllers\Api\V1\Legal\LegalOtherTaxesController;
use App\Http\Controllers\Api\V1\Legal\LegalPenaltyEstimateController;
use App\Http\Controllers\Api\V1\Legal\LegalPresenceController;
use App\Http\Controllers\Api\V1\Legal\LegalProductCaseLetterController;
use App\Http\Controllers\Api\V1\Legal\LegalProductController;
use App\Http\Controllers\Api\V1\Legal\LegalProductFileController;
use App\Http\Controllers\Api\V1\Legal\LegalProductPartyController;
use App\Http\Controllers\Api\V1\Legal\LegalProductPriorityController;
use App\Http\Controllers\Api\V1\Legal\LegalProductRecallController;
use App\Http\Controllers\Api\V1\Legal\LegalProductSafetyController;
use App\Http\Controllers\Api\V1\Legal\LegalRelatedPartyController;
use App\Http\Controllers\Api\V1\Legal\LegalReplyController;
use App\Http\Controllers\Api\V1\Legal\LegalRiskClosureController;
use App\Http\Controllers\Api\V1\Legal\LegalRiskController;
use App\Http\Controllers\Api\V1\Legal\LegalRiskFineController;
use App\Http\Controllers\Api\V1\Legal\LegalRiskRuleController;
use App\Http\Controllers\Api\V1\Legal\LegalRuleController;
use App\Http\Controllers\Api\V1\Legal\LegalSettingsController;
use App\Http\Controllers\Api\V1\Legal\LegalSimulationController;
use App\Http\Controllers\Api\V1\Legal\LegalSourceController;
use App\Http\Controllers\Api\V1\Legal\LegalTaskController;
use App\Http\Controllers\Api\V1\Legal\LegalTaxAdjustmentController;
use App\Http\Controllers\Api\V1\Legal\LegalTaxAlternativesController;
use App\Http\Controllers\Api\V1\Legal\LegalTaxBookEntryController;
use App\Http\Controllers\Api\V1\Legal\LegalTaxCreditController;
use App\Http\Controllers\Api\V1\Legal\LegalTaxesAbroadController;
use App\Http\Controllers\Api\V1\Legal\LegalTaxLatenessController;
use App\Http\Controllers\Api\V1\Legal\LegalTaxLiabilityController;
use App\Http\Controllers\Api\V1\Legal\LegalTaxPeriodResultController;
use App\Http\Controllers\Api\V1\Legal\LegalTaxPlaceFigureController;
use App\Http\Controllers\Api\V1\Legal\LegalTaxPositionController;
use App\Http\Controllers\Api\V1\Legal\LegalTaxProvisionController;
use App\Http\Controllers\Api\V1\Legal\LegalTaxReconciliationController;
use App\Http\Controllers\Api\V1\Legal\LegalTaxRegistrationController;
use App\Http\Controllers\Api\V1\Legal\LegalTaxSettlementController;
use App\Http\Controllers\Api\V1\Legal\LegalTaxWorkingController;
use App\Http\Controllers\Api\V1\Legal\LegalThresholdController;
use App\Http\Controllers\Api\V1\Legal\LegalTransferPricingController;
use App\Http\Controllers\Api\V1\Legal\LegalTreatyController;
use App\Http\Controllers\Api\V1\Legal\LegalWithholdingController;
use App\Http\Controllers\Api\V1\Legal\LegalWorkHealthController;
use App\Http\Controllers\Api\V1\Legal\LegalWorkspaceController;
use App\Http\Controllers\Api\V1\Legal\MonitoringRunController;
use App\Http\Controllers\Api\V1\Legal\ObligationEvidenceController;
use App\Http\Controllers\Api\V1\Legal\ObligationOverrideController;
use App\Http\Controllers\Api\V1\Legal\ObligationStatusController;
use App\Http\Controllers\Api\V1\Legal\ObligationWorkController;
use App\Http\Controllers\Api\V1\Legal\ObservedSourceController;
use App\Http\Controllers\Api\V1\Legal\OfficerController;
use App\Http\Controllers\Api\V1\Legal\OfficerSuggestionController;
use App\Http\Controllers\Api\V1\Legal\OutwardController;
use App\Http\Controllers\Api\V1\Legal\PackFileController;
use App\Http\Controllers\Api\V1\Legal\PackVersionController;
use App\Http\Controllers\Api\V1\Legal\PlaceCoverageController;
use App\Http\Controllers\Api\V1\Legal\RedactedCopyController;
use App\Http\Controllers\Api\V1\Legal\RuleMergeReviewController;
use App\Http\Controllers\Api\V1\Legal\RuleResearchController;
use App\Http\Controllers\Api\V1\Legal\RuleSheetController;
use App\Http\Controllers\Api\V1\Legal\RuleStandingController;
use App\Http\Controllers\Api\V1\Legal\SanctionsController;
use App\Http\Controllers\Api\V1\Legal\SourceChangeController;
use App\Http\Controllers\Api\V1\Legal\SourceReadingController;
use App\Http\Controllers\Api\V1\Legal\SourceSearchController;
use App\Http\Controllers\Api\V1\Legal\SourceTextController;
use App\Http\Controllers\Api\V1\Legal\StandingTaskController;
use App\Http\Controllers\Api\V1\Legal\TextComparisonController;
use App\Http\Controllers\Api\V1\Legal\WhatAppliesController;
use App\Http\Controllers\Api\V1\ModelAdviceController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\NotificationRuleController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\Outside\GuestRoomController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\Platform\ErrorExplorerController;
use App\Http\Controllers\Api\V1\Platform\IntegrationController;
use App\Http\Controllers\Api\V1\Platform\LocaleController;
use App\Http\Controllers\Api\V1\Platform\PlatformStateController;
use App\Http\Controllers\Api\V1\ProductController;
use App\Http\Controllers\Api\V1\PurchaseOrderController;
use App\Http\Controllers\Api\V1\ReorderController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Controllers\Api\V1\ReportScheduleController;
use App\Http\Controllers\Api\V1\SavedAnalysisController;
use App\Http\Controllers\Api\V1\SavedReportController;
use App\Http\Controllers\Api\V1\SearchController;
use App\Http\Controllers\Api\V1\StatisticsController;
use App\Http\Controllers\Api\V1\SubscriptionIntelligenceController;
use App\Http\Controllers\Api\V1\SupplierController;
use App\Http\Controllers\Api\V1\TaxChangeController;
use App\Http\Controllers\Api\V1\TaxController;
use App\Http\Controllers\Api\V1\WhatIfController;
use App\Http\Middleware\CapabilityIsOn;
use App\Http\Middleware\ProofIsOpenToWhoeverNamesIt;
use App\Http\Support\Consolidation\GroupAccess;
use App\Http\Support\Consolidation\RunFile;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1
|--------------------------------------------------------------------------
|
| Everything the web dashboard and the mobile app use. There is no public
| registration endpoint and there never will be: accounts are created by the
| owner. Every route below either signs someone in or requires a token.
|
*/

Route::prefix('v1')->name('api.v1.')->group(function (): void {

    /*
    | Unauthenticated: sign-in only.
    */
    Route::prefix('auth')->name('auth.')->group(function (): void {
        Route::post('login', LoginController::class)
            ->middleware('throttle:login')
            ->name('login');

        Route::post('login/two-factor', TwoFactorChallengeController::class)
            ->middleware('throttle:two-factor')
            ->name('login.two-factor');

        /*
         * V4-OPS. On the login throttle bucket, not a bucket of its own. The password path and
         * this one reach the same accounts, so a separate allowance would mean the lockout a
         * password attacker hits can be waited out by switching endpoints.
         */
        Route::post('login/federated', FederatedSignInController::class)
            ->middleware('throttle:login')
            ->name('login.federated');

        /*
        | An adviser from outside opening the account they were invited to. It makes no account:
        | whoever invited them made it, behind a permission and a password typed again. The link is
        | what is presented here, it works once, and every link that does not work gets one answer.
        */
        Route::middleware('throttle:outside')->group(function (): void {
            Route::post('invitation/look', [InvitationController::class, 'look'])->name('invitation.look');
            Route::post('invitation', [InvitationController::class, 'accept'])->name('invitation.accept');
        });

        /*
        | A colleague who lost their phone and their recovery codes, with the link an administrator gave
        | them. It sets up a new second factor and signs nobody in. The link and what follows from it are
        | read from the body, so that no address and no log holds either.
        */
        Route::middleware(['recovery.refusals', 'throttle:recovery-use'])->prefix('recovery')->name('recovery.')->group(function (): void {
            Route::post('look', [RecoveryController::class, 'look'])->name('look');
            Route::post('begin', [RecoveryController::class, 'begin'])->name('begin');
            Route::post('enrolment', [RecoveryController::class, 'enrolment'])->name('enrolment');
            Route::post('finish', [RecoveryController::class, 'finish'])->name('finish');
        });

        // "I did not ask for this." It takes what signing in takes, and has an allowance of its own, so
        // that nobody can spend it for them at the sign-in page.
        Route::post('recovery/contest', [RecoveryController::class, 'contest'])
            ->middleware(['recovery.refusals', 'throttle:recovery-stop'])
            ->name('recovery.contest');
    });

    /*
    | A room of papers, for whoever holds a link to it. No session, because its guest has no account.
    |
    | The link is presented in a header, and it alone says which room: no address here names one.
    | Whether it still opens anything, and whether a paper may still go out, is asked again on every
    | request, and what was opened or refused is on the room's log.
    */
    Route::middleware('throttle:outside')->prefix('outside/room')->name('outside.room.')->whereNumber('document')->group(function (): void {
        Route::get('/', [GuestRoomController::class, 'show'])->name('show');
        Route::get('documents/{document}', [GuestRoomController::class, 'read'])->name('read');
        Route::post('documents/{document}/copy', [GuestRoomController::class, 'take'])->name('take');
    });

    /*
    | What a provider sends by itself. The only address that takes something in from whoever is not signed in: the name in
    | it is long and random and says whose the message is, the signature over the raw bytes says that it is one. It has
    | neither a session nor a reader, so nothing of the group for readers stands before it.
    */
    Route::post('hooks/{door}', KnockController::class)
        ->where('door', '[A-Za-z0-9]{1,64}')
        ->withoutMiddleware('api')
        ->middleware('throttle:hooks')
        ->name('hooks.knock');

    /*
    | Authenticated.
    */
    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function (): void {

        Route::prefix('auth')->name('auth.')->group(function (): void {
            Route::get('me', [SessionController::class, 'me'])->name('me');
            // Why a page is not theirs, for somebody who followed an address to it.
            Route::get('pages/{page}', [SessionController::class, 'page'])->name('pages.show')->where('page', '[A-Za-z.\-]+');
            Route::post('logout', [SessionController::class, 'logout'])->name('logout');
            Route::post('logout-all', [SessionController::class, 'logoutAll'])->name('logout-all');

            Route::get('sessions', [SessionController::class, 'sessions'])->name('sessions');
            Route::delete('sessions/{token}', [SessionController::class, 'revokeSession'])
                ->whereNumber('token')
                ->name('sessions.revoke');

            // Every endpoint that takes `current_password` is a guessing surface against the
            // session's own account, so they share one bucket keyed on that account.
            Route::put('password', [PasswordController::class, 'update'])
                ->middleware('throttle:password-verify')
                ->name('password.update');

            // Proving, mid-session, that the token is still in its owner's hands. Throttled on
            // the login bucket: it takes a password, so it is a guessing surface.
            Route::post('reauthenticate', ReauthenticationController::class)
                ->middleware('throttle:login')
                ->name('reauthenticate');

            /*
             * V4-OPS. Listing and removing a link need only the session; CREATING one needs
             * `reauth`. Adding a new way to sign in to an account is the sensitive act — somebody
             * at an unlocked laptop could otherwise attach their own Google account and keep
             * access for ever, having changed no password and tripped no lockout. Removal is
             * deliberately easier than creation, because it can only narrow access.
             */
            Route::get('federated', [FederatedSignInController::class, 'index'])->name('federated.index');
            Route::post('federated', [FederatedSignInController::class, 'store'])
                ->middleware('reauth')
                ->name('federated.store');
            Route::delete('federated/{provider}', [FederatedSignInController::class, 'destroy'])
                ->name('federated.destroy');

            Route::prefix('two-factor')->name('two-factor.')->group(function (): void {
                Route::post('begin', [TwoFactorSetupController::class, 'begin'])
                    ->middleware('throttle:password-verify')
                    ->name('begin');
                Route::post('confirm', [TwoFactorSetupController::class, 'confirm'])->name('confirm');
                Route::post('recovery-codes', [TwoFactorSetupController::class, 'regenerateRecoveryCodes'])
                    ->middleware('throttle:password-verify')
                    ->name('recovery-codes');
                Route::delete('/', [TwoFactorSetupController::class, 'disable'])
                    ->middleware('throttle:password-verify')
                    ->name('disable');
            });

            Route::prefix('devices')->name('devices.')->group(function (): void {
                Route::get('/', [DeviceController::class, 'index'])->name('index');
                Route::post('/', [DeviceController::class, 'store'])->name('store');
                Route::delete('{device}', [DeviceController::class, 'destroy'])->whereNumber('device')->name('destroy');
            });
        });

        Route::get('companies', [CompanyController::class, 'index'])->name('companies.index');

        /*
        | Choosing a company, which is an act rather than a side effect of reading.
        |
        | The owner's decision of 2026-12-19: a company selection is stored only by a request
        | that means to store one. `ResolveCompanyContext` used to write the selection down
        | on any read that named `companies`, and both clients name it on every scoped read
        | once the reader has a selection — so a second tab or a background poll moved the
        | reader's other surfaces. This is the one writer now; nothing else touches
        | `scope.companies`.
        |
        | No permission middleware, deliberately, and the same reasoning as `companies.index`
        | above: this does not grant a scope, it records a preference inside one the reader
        | already holds. The middleware that runs ahead of it resolves the list through
        | `ScopeSelection` — which refuses a combination without `reports.view_combined` — and
        | intersects it with the grant, so a reader cannot store a company they may not see.
        */
        Route::put('companies/selection', CompanySelectionController::class)
            ->name('companies.selection.update');

        /*
        | One search box over every record the reader may open. No permission middleware: the
        | search itself decides, group by group, which of them the reader holds, and a group
        | they do not hold is not searched rather than searched and filtered. Rate limited
        | because an unindexed ILIKE over six tables is a cheap request to send and an
        | expensive one to answer.
        */
        Route::get('search', SearchController::class)
            ->middleware('throttle:search')
            ->name('search');

        /*
        | Analytics. Each endpoint gates on the broadest permission its payload needs; the
        | individual figures inside gate again where they are assembled, so a route added
        | without the right middleware still cannot leak a sensitive number.
        */
        Route::get('dashboard', [DashboardController::class, 'dashboard'])
            ->middleware('permission:dashboard.view')
            ->name('dashboard');

        Route::get('sales', [DashboardController::class, 'sales'])
            ->middleware('permission:sales.view')
            ->name('sales');

        Route::get('finance', [DashboardController::class, 'finance'])
            ->middleware('permission:finance.view')
            ->name('finance');

        Route::get('inventory', [DashboardController::class, 'inventory'])
            ->middleware('permission:inventory.view')
            ->name('inventory');

        /*
        | V3 §38's Dashboard Builder. A dashboard is a LAYOUT — widget kinds and registry
        | identifiers — and never an answer, so these routes store and return a question. The
        | one that produces figures is `render`, and it re-authorises every widget against the
        | reader who asked, which is why a shared dashboard can be shared at all.
        |
        | `dashboard.view` opens the module. There is no separate permission for arranging
        | tiles: every widget is gated by the figures it draws, so rearranging a screen cannot
        | reach a figure the reader was not already allowed. §27 lists "manage dashboards" among
        | its examples, and this is the reason it has no key — written down in
        | `docs/v3/PERMISSION_MATRIX.md` §3 as well, so it is not only a route comment.
        */
        Route::prefix('dashboards')->name('dashboards.')
            ->middleware('permission:dashboard.view')
            ->group(function (): void {
                Route::get('catalogue', [DashboardBuilderController::class, 'catalogue'])->name('catalogue');
                Route::get('/', [DashboardBuilderController::class, 'index'])->name('index');
                Route::post('/', [DashboardBuilderController::class, 'store'])->name('store');

                Route::get('{dashboard}', [DashboardBuilderController::class, 'show'])
                    ->whereNumber('dashboard')->name('show');
                Route::patch('{dashboard}', [DashboardBuilderController::class, 'update'])
                    ->whereNumber('dashboard')->name('update');
                Route::delete('{dashboard}', [DashboardBuilderController::class, 'destroy'])
                    ->whereNumber('dashboard')->name('destroy');

                Route::post('{dashboard}/duplicate', [DashboardBuilderController::class, 'duplicate'])
                    ->whereNumber('dashboard')->name('duplicate');
                Route::post('{dashboard}/reset', [DashboardBuilderController::class, 'reset'])
                    ->whereNumber('dashboard')->name('reset');
                Route::post('{dashboard}/default', [DashboardBuilderController::class, 'makeDefault'])
                    ->whereNumber('dashboard')->name('default');

                // GET and POST, like the rest of analytics: a company list long enough to
                // matter does not fit comfortably in a query string.
                Route::match(['get', 'post'], '{dashboard}/render', [DashboardBuilderController::class, 'render'])
                    ->whereNumber('dashboard')
                    ->middleware('throttle:analytics')
                    ->name('render');
            });

        /*
        | The Business Intelligence engine. `query` is the one door through which the Statistics
        | Centre, the Data Explorer, the Reports Centre and the AI tools all ask their questions, so
        | a figure cannot differ between them. Nothing executable crosses this boundary: the client
        | names metrics and dimensions, and the SQL is written from the registries alone.
        */
        Route::prefix('analytics')->name('analytics.')->middleware('permission:dashboard.view')->group(function (): void {
            Route::get('metrics', [AnalyticsController::class, 'metrics'])->name('metrics');
            Route::get('dimensions', [AnalyticsController::class, 'dimensions'])->name('dimensions');
            Route::get('coverage', [AnalyticsController::class, 'coverage'])->name('coverage');
            Route::match(['get', 'post'], 'query', [AnalyticsController::class, 'query'])
                ->middleware('throttle:analytics')
                ->name('query');
            // The view on the screen as a file. Behind reports.export as well as
            // dashboard.view: being allowed to look at a ranking and being allowed to carry
            // it out of the building are two permissions, and the export history, the
            // single-use token and the expiry are the same ones the declared reports use.
            Route::post('query/export', [AnalyticsController::class, 'export'])
                ->middleware(['permission:reports.export', 'throttle:exports', 'guardrail:export.produce,ad_hoc'])
                ->name('query.export');
            // Deterministic statistics over the same engine's answer: no second query, and
            // nothing a language model produced. Throttled with the rest, because a long
            // history and a backtest over four folds is real work.
            //
            // `dashboard.view_forecasts` on top of the group's `dashboard.view`, which is §27's
            // "view forecasts". A measured figure and a projected one are different statements
            // and an owner may want a reader to have the first without the second: a projection
            // repeated outside the building is read as a commitment. Which metric may be
            // forecast is still decided by that metric's own permission inside the engine, so
            // this grant reaches no figure the reader could not already read.
            Route::match(['get', 'post'], 'forecast', [AnalyticsController::class, 'forecast'])
                ->middleware(['permission:dashboard.view_forecasts', 'throttle:analytics'])
                ->name('forecast');

            /*
            | ABC analysis: the same engine's answer, ranked by cumulative contribution.
            |
            | A module of its own because the answer has a different shape — a class, a share and
            | a cumulative share per entity — but not a second definition of anything: the figure
            | a product is classified on is the figure the dashboard shows for it, and the total
            | the shares are shares of is the engine's own total rather than one this module
            | added up for itself. `options` is read from the aggregation classes, so a figure it
            | offers is a figure the ranking accepts.
            */
            Route::prefix('abc')->name('abc.')->group(function (): void {
                Route::get('options', [AbcController::class, 'options'])->name('options');
                Route::match(['get', 'post'], '/', [AbcController::class, 'index'])
                    ->middleware('throttle:analytics')
                    ->name('index');
            });

            /*
            | V3 §17's subscription change figures: the recurring-revenue bridge, cohorts and
            | observation coverage.
            |
            | Behind `sales.view`, because recurring revenue is revenue. Separate from the metric
            | catalogue because every figure here compares two measurements of one contract and the
            | five parts of the bridge must add to its two ends — an identity the flat registry
            | cannot state. The coverage route is deliberately not throttled with the analytics
            | group: it reads two small indexed tables and a client is expected to lead with it, so
            | that a screen can say "observation began on the 18th" before it draws anything.
            |
            | `sales.view_subscriptions` is declared on the prefix — before `group()`, which is the
            | only ordering that enforces anything — and is §27's "view subscriptions". Each route
            | keeps its own sales grant on top, so both gates open or the door stays shut. What the
            | book is worth, what renews and what churned is the figure an owner is least willing to
            | have carried to a competitor, and it is not derivable from the order history a
            | salesperson is entitled to.
            */
            Route::prefix('subscriptions')->name('subscriptions.')
                ->middleware('permission:sales.view_subscriptions')
                ->group(function (): void {
                    Route::get('coverage', [SubscriptionIntelligenceController::class, 'coverage'])
                        ->middleware('permission:sales.view')
                        ->name('coverage');

                    Route::get('renewals', [SubscriptionIntelligenceController::class, 'renewals'])
                        ->middleware('permission:sales.view')
                        ->name('renewals');

                    Route::get('movement', [SubscriptionIntelligenceController::class, 'movement'])
                        ->middleware(['permission:sales.view', 'throttle:analytics'])
                        ->name('movement');

                    // The same observations as a line rather than a bridge: what the book has been
                    // worth at every date this platform looked. Throttled with the rest of analytics
                    // because a point costs a snapshot query apiece.
                    Route::get('series', [SubscriptionIntelligenceController::class, 'series'])
                        ->middleware(['permission:sales.view', 'throttle:analytics'])
                        ->name('series');

                    Route::get('cohorts', [SubscriptionIntelligenceController::class, 'cohorts'])
                        ->middleware(['permission:sales.view_customers', 'throttle:analytics'])
                        ->name('cohorts');
                });

            /*
            | Smart Reorder: what to buy, how much, and why.
            |
            | Behind `inventory.view`, and throttled with the rest of analytics because an answer
            | runs a forecast per product. The demand behind a quantity needs `sales.view` too,
            | which is deliberately NOT on the route: a reader who may see the shelf but not what
            | sells gets the position and the supplier's wait, with the quantity refused by name.
            | A 403 on the whole route would hide figures that reader is entitled to, and a route
            | without the inventory permission would hand out stock levels.
            |
            | Nothing on this route writes anything, here or in Odoo.
            */
            Route::match(['get', 'post'], 'reorder', [ReorderController::class, 'index'])
                ->middleware(['permission:inventory.view', 'throttle:analytics'])
                ->name('reorder');

            /*
            | §34's local decisions: approve, reject, mark as ordered, or withdraw.
            |
            | The only routes in this module that write anything, and they write to this platform's
            | own append-only log — never to Odoo, which §34 and §58 both forbid, and never a
            | purchase order anywhere. Reading a decision rides on `inventory.view` with the rest of
            | the module; taking one needs `inventory.decide_reorder` as well, because looking at a
            | recommendation and committing somebody's money to it are different acts and an owner
            | may well want a buyer who can do the first and not the second. It is an approval like
            | every other, so it asks for the password again and meets the same policies.
            |
            | Registered before nothing and after `reorder`, which is an exact path: these cannot
            | shadow it and it cannot shadow these.
            */
            Route::get('reorder/decisions', [ReorderController::class, 'decisions'])
                ->middleware('permission:inventory.view')
                ->name('reorder.decisions');

            Route::get('reorder/decisions/history', [ReorderController::class, 'history'])
                ->middleware('permission:inventory.view')
                ->name('reorder.decisions.history');

            Route::post('reorder/decisions', [ReorderController::class, 'decide'])
                ->middleware(['permission:inventory.decide_reorder', 'throttle:analytics', 'reauth', 'guardrail:approval.grant,'.ApprovalOperation::REORDER_APPROVE])
                ->name('reorder.decisions.store');

            /*
            | §34's export. Two permissions, as with every other file this platform writes: being
            | allowed to look at a stock figure and being allowed to carry it out of the building
            | are separate grants, and the audit row, the single-use token and the expiry are the
            | same ones the declared reports use.
            */
            Route::post('reorder/export', [ReorderController::class, 'export'])
                ->middleware(['permission:inventory.view', 'permission:reports.export', 'throttle:exports', 'guardrail:export.produce,reorder'])
                ->name('reorder.export');

            /*
            | §35's cash flow statement: opening cash, what is due in, what is due out, what is
            | left, and the first day it goes below nothing.
            |
            | `finance.view` and nothing narrower. Four separate grants reach into one statement —
            | bank balances for the opening figure, receivables for the inflows, payables and
            | purchases for the two kinds of outflow — and §27 forbids reading one as implying
            | another. Requiring all four would hide the receivables half from a credit controller
            | entitled to it; requiring the widest would hand a bank balance to a reader holding
            | only `finance.view`. So the route opens and the engine withholds component by
            | component, naming the permission each missing part needed, and stops the balance
            | chain wherever something is withheld rather than treating it as nought.
            |
            | GET and POST, like the rest of analytics: a company list long enough to matter does
            | not fit in a query string.
            */
            Route::match(['get', 'post'], 'cash-flow', [CashFlowController::class, 'statement'])
                ->middleware(['permission:finance.view', 'throttle:analytics'])
                ->name('cash-flow');

            /*
            |------------------------------------------------------------------
            | V3 §35's local planning assumptions
            |------------------------------------------------------------------
            |
            | Reading the list needs the same grant the statement needs. Putting a figure into a
            | cash forecast is a different act from reading one, so entering, approving, rejecting
            | and withdrawing all need `finance.plan_cash` as well, which no system role but the
            | owner's carries. Deciding asks for the password again, as every approval does.
            |
            | Registered after `cash-flow`, which is an exact path, so neither can shadow the other.
            */
            Route::get('cash-flow/assumptions', [CashFlowController::class, 'plans'])
                ->middleware(['permission:finance.view', 'throttle:analytics'])
                ->name('cash-flow.assumptions');

            Route::post('cash-flow/assumptions', [CashFlowController::class, 'plan'])
                ->middleware(['permission:finance.plan_cash', 'throttle:analytics'])
                ->name('cash-flow.assumptions.store');

            Route::patch('cash-flow/assumptions/{assumption}', [CashFlowController::class, 'decide'])
                ->whereNumber('assumption')
                ->middleware(['permission:finance.plan_cash', 'throttle:analytics', 'reauth', 'guardrail:approval.grant,'.ApprovalOperation::PLANNED_CASH_APPROVE])
                ->name('cash-flow.assumptions.decide');

            /*
            |------------------------------------------------------------------
            | V3 §36: business simulation
            |------------------------------------------------------------------
            |
            | Behind `finance.view` and §27's "view simulations", `finance.view_simulations`.
            |
            | No narrower grant than `finance.view` is needed to keep a figure where it belongs —
            | the profit chain guards itself figure by figure, so a reader entitled to revenue and
            | not to profit gets a simulated revenue and a withheld profit. What the second grant
            | withholds is not a figure but the question: a lever is a statement of what the
            | business is considering, and an owner may want a reader to have the finance screen
            | and the cash flow statement without the simulator. Neither endpoint writes anything,
            | which is how §36's "do not modify historical data" is kept.
            |
            | The assumptions travel in a body, so the simulation accepts POST as well as GET:
            | a set of levers does not fit comfortably in a query string.
            */
            Route::get('what-if/levers', [WhatIfController::class, 'levers'])
                ->middleware(['permission:finance.view', 'permission:finance.view_simulations', 'throttle:analytics'])
                ->name('what-if.levers');

            Route::match(['get', 'post'], 'what-if', [WhatIfController::class, 'simulate'])
                ->middleware(['permission:finance.view', 'permission:finance.view_simulations', 'throttle:analytics'])
                ->name('what-if');

            /*
            |------------------------------------------------------------------
            | V3 §36's saved scenarios
            |------------------------------------------------------------------
            |
            | Saving, comparing, editing and exporting, all behind the same two grants a simulation
            | itself needs — `finance.view` and `finance.view_simulations` — because a saved
            | scenario holds a supposition and never an answer. Running one resolves every company
            | and every guard against whoever runs it, so a shared scenario shares the question and
            | not the money, and no grant narrower than those two is needed to keep a figure where
            | it belongs.
            |
            | The export needs `reports.export` on top, as every file this platform writes does.
            | Registered before the `{scenario}` routes so neither can shadow the other.
            */
            Route::get('what-if/scenarios', [WhatIfController::class, 'scenarios'])
                ->middleware(['permission:finance.view', 'permission:finance.view_simulations', 'throttle:analytics'])
                ->name('what-if.scenarios');

            Route::post('what-if/scenarios', [WhatIfController::class, 'store'])
                ->middleware(['permission:finance.view', 'permission:finance.view_simulations', 'throttle:analytics'])
                ->name('what-if.scenarios.store');

            Route::match(['get', 'post'], 'what-if/scenarios/compare', [WhatIfController::class, 'compare'])
                ->middleware(['permission:finance.view', 'permission:finance.view_simulations', 'throttle:analytics'])
                ->name('what-if.scenarios.compare');

            Route::post('what-if/scenarios/export', [WhatIfController::class, 'export'])
                ->middleware(['permission:finance.view', 'permission:finance.view_simulations', 'permission:reports.export', 'throttle:exports', 'guardrail:export.produce,what_if_scenarios'])
                ->name('what-if.scenarios.export');

            Route::match(['get', 'post'], 'what-if/scenarios/{scenario}/run', [WhatIfController::class, 'run'])
                ->whereNumber('scenario')
                ->middleware(['permission:finance.view', 'permission:finance.view_simulations', 'throttle:analytics'])
                ->name('what-if.scenarios.run');

            Route::patch('what-if/scenarios/{scenario}', [WhatIfController::class, 'update'])
                ->whereNumber('scenario')
                ->middleware(['permission:finance.view', 'permission:finance.view_simulations', 'throttle:analytics'])
                ->name('what-if.scenarios.update');

            Route::delete('what-if/scenarios/{scenario}', [WhatIfController::class, 'destroy'])
                ->whereNumber('scenario')
                ->middleware(['permission:finance.view', 'permission:finance.view_simulations', 'throttle:analytics'])
                ->name('what-if.scenarios.destroy');
        });

        /*
        | The AI Core. Read-only in this phase: what state it is in, and what it can look up.
        |
        | Both routes answer without touching the gateway, so they still answer when the gateway
        | is stopped — which is the moment somebody is most likely to be looking. Configuring the
        | gateway, approving a provider and setting a budget come next, behind `ai.manage`, and
        | stay web-only: a gateway key is an administrative secret, the one exception the brief
        | grants to full mobile parity.
        */
        Route::prefix('ai')->name('ai.')->group(function (): void {
            Route::get('status', [AiController::class, 'status'])
                ->middleware('permission:ai.use|ai.manage')
                ->name('status');
            Route::get('capabilities', [AiController::class, 'capabilities'])
                ->middleware('permission:ai.use')
                ->name('capabilities');

            // Asking, and the conversations the answers live in. Every one of these is scoped
            // to the signed-in reader by ownership, not by permission: `ai.use` says you may
            // ask, and `user_id` says whose conversation this is.
            Route::prefix('conversations')->name('conversations.')->middleware('permission:ai.use')->group(function (): void {
                Route::get('/', [AiChatController::class, 'index'])->name('index');
                Route::post('ask', [AiChatController::class, 'ask'])->middleware('throttle:ai')->name('ask');

                /*
                | Files the reader attaches to a question. Declared before `{conversation}` so
                | the literal segment is matched as itself rather than as a conversation id.
                |
                | Throttled on the way in: reading a file costs real work — inflating a
                | workbook, walking a PDF's content streams — and the ceiling is per minute
                | rather than per conversation, because the per-conversation limit is a
                | product rule and this is a machine one.
                |
                | `ai.use_attachments` on top of the group's `ai.use`, which is §27's "use AI
                | attachments". This is the route by which a document the platform never mirrored
                | from Odoo is read by a model, and §27 names uploaded attachments in its own
                | list of channels a figure must not escape through: an owner content for a
                | manager to ask about last month's sales is not thereby content for them to
                | upload a spreadsheet of salaries.
                |
                | The grant is on the prefix — before `group()`, the only ordering that enforces
                | anything — so it covers the download as well as the upload. §27 requires that a
                | permission revoked after a file was produced also closes later access to it,
                | and a file already attached is that case exactly.
                */
                Route::prefix('attachments')->name('attachments.')
                    ->middleware('permission:ai.use_attachments')
                    ->group(function (): void {
                        Route::post('/', [AiChatController::class, 'attach'])->middleware('throttle:ai')->name('store');
                        Route::get('{attachment}/download', [AiChatController::class, 'download'])->name('download');
                        Route::delete('{attachment}', [AiChatController::class, 'detach'])->name('destroy');
                    });

                /*
                | A spoken question, turned into words. Also declared before `{conversation}`,
                | and throttled, because a transcription is a paid call to a model.
                |
                | It returns a transcript and nothing else: the client puts it in the composer
                | and the reader presses Ask. A mis-heard question about money must not be
                | asked on the reader's behalf without their seeing it.
                |
                | `ai.use_voice` on top of the group's `ai.use`, which is §27's "use AI voice".
                | A typed question leaves the building as the words the reader chose; a recording
                | leaves as a recording, carrying whatever else was audible in the room. It is
                | also the one AI route that spends money without producing an answer, so an
                | owner metering the assistant has a second reason to grant the two separately.
                */
                Route::post('voice/transcribe', [AiChatController::class, 'transcribe'])
                    ->middleware(['permission:ai.use_voice', 'throttle:ai', 'scanned'])
                    ->name('voice.transcribe');

                Route::get('{conversation}', [AiChatController::class, 'show'])->name('show');
                Route::put('{conversation}', [AiChatController::class, 'update'])->name('update');
                Route::delete('{conversation}', [AiChatController::class, 'destroy'])->name('destroy');
            });

            /*
            | Configuring the AI. Behind `ai.manage`, which is a sensitive permission, and
            | web-only: a gateway key is an administrative secret, the single exception the
            | brief grants to otherwise complete mobile parity.
            |
            | Nothing here turns anything on by itself. A provider arrives approved for
            | nothing, a model arrives disabled and unverified, a profile arrives switched
            | off, and the one call that spends the owner's money at a provider asks for
            | that in writing.
            */
            Route::middleware('permission:ai.manage')->group(function (): void {
                Route::put('gateway', [AiAdminController::class, 'saveGateway'])->name('gateway.save');
                Route::post('gateway/probe', [AiAdminController::class, 'probeGateway'])->name('gateway.probe');
                Route::post('gateway/discover', [AiAdminController::class, 'discoverModels'])->name('gateway.discover');
                Route::put('privacy', [AiAdminController::class, 'savePrivacy'])->name('privacy.save');
                // How long conversations are kept. What a period would take is asked before it is set.
                Route::get('conversations-kept', [ConversationsKeptController::class, 'show'])->name('conversations_kept');
                Route::get('conversations-kept/outlook', [ConversationsKeptController::class, 'outlook'])->name('conversations_kept.outlook');
                Route::put('conversations-kept', [ConversationsKeptController::class, 'save'])->middleware('reauth')->name('conversations_kept.save');
                Route::post('providers', [AiAdminController::class, 'saveProvider'])->name('providers.store');
                Route::put('providers/{provider}', [AiAdminController::class, 'saveProvider'])->name('providers.update');
                Route::put('models/{model}', [AiAdminController::class, 'saveModel'])->name('models.update');
                Route::post('models/{model}/verify', [AiAdminController::class, 'verifyModel'])->name('models.verify');
                Route::post('profiles', [AiAdminController::class, 'saveProfile'])->name('profiles.store');
                Route::put('profiles/{profile}', [AiAdminController::class, 'saveProfile'])->name('profiles.update');
                Route::put('budgets', [AiAdminController::class, 'saveBudget'])->name('budgets.save');

                // What the benchmark would ask first, which stays a proposal until somebody accepts it.
                Route::get('profiles/advice', [ModelAdviceController::class, 'index'])->name('profiles.advice');
                Route::post('profiles/{profile}/advice', [ModelAdviceController::class, 'accept'])->whereNumber('profile')->name('profiles.advice.accept');

                /*
                | V3 §40's Model Benchmark Centre. Behind `ai.manage` with the rest of the
                | configuration, because what it exists to inform is a configuration decision:
                | which model the owner routes their questions through.
                |
                | `store` is the one call here that can spend money, and it refuses to unless
                | the request carries the owner's authorisation and a budget. `promote` is the
                | one call that changes production, and it refuses unless a finished run on the
                | corpus in use is named in the URL. Neither happens as a consequence of a
                | score: §40 forbids automatic promotion, and the shape of these routes is how
                | that is kept rather than remembered.
                */
                Route::prefix('benchmarks')->name('benchmarks.')->group(function (): void {
                    Route::get('/', [AiBenchmarkController::class, 'index'])->name('index');
                    Route::post('/', [AiBenchmarkController::class, 'store'])->name('store');
                    Route::get('history', [AiBenchmarkController::class, 'history'])->name('history');
                    // Declared before `{aiBenchmarkRun}` so the literal segment is matched as
                    // itself rather than as a run id.
                    Route::get('compare/{batch}', [AiBenchmarkController::class, 'compare'])->name('compare');
                    Route::get('{aiBenchmarkRun}', [AiBenchmarkController::class, 'show'])
                        ->whereNumber('aiBenchmarkRun')->name('show');
                    Route::post('{aiBenchmarkRun}/stop', [AiBenchmarkController::class, 'stop'])
                        ->whereNumber('aiBenchmarkRun')->name('stop');
                    Route::post('{aiBenchmarkRun}/promote', [AiBenchmarkController::class, 'promote'])
                        ->whereNumber('aiBenchmarkRun')->name('promote');
                });
            });
        });

        /*
        | The Statistics Centre and the Data Explorer. Both are the same engine: a panel is a
        | question declared in the registry, an exploration is one built in the browser, and
        | each is validated against the registries before any SQL exists.
        */
        // What the owner should know, computed by detectors rather than written by a model.
        Route::get('insights', [InsightController::class, 'index'])
            ->middleware(['permission:dashboard.view', 'throttle:analytics'])
            ->name('insights');

        /*
        | V3 §39's decision workspace: "Allow owners to dismiss, save, or mark insights for
        | follow-up."
        |
        | Behind `dashboard.view` and nothing narrower, because a decision is a reading rather
        | than a record: it stores the identity of a finding this reader was already shown, their
        | own note and their own date, and no figures at all. A reader who may see the findings
        | may decide about the findings.
        |
        | Not throttled with the analytics group. Marking a card runs no detector and touches one
        | row; sharing a limit with the engine would make a screen's worth of acknowledgements
        | compete with the figures behind them.
        */
        Route::prefix('insights')->name('insights.')->middleware('permission:dashboard.view')->group(function (): void {
            Route::get('decisions', [InsightController::class, 'decisions'])->name('decisions.index');
            Route::post('decisions', [InsightController::class, 'decide'])->name('decisions.store');
            Route::delete('decisions/{decision}', [InsightController::class, 'undo'])
                ->whereNumber('decision')->name('decisions.destroy');
        });

        Route::prefix('statistics')->name('statistics.')->middleware('permission:dashboard.view')->group(function (): void {
            Route::get('/', [StatisticsController::class, 'index'])->name('index');
            Route::match(['get', 'post'], 'explore', [StatisticsController::class, 'explore'])
                ->middleware('throttle:analytics')
                ->name('explore');
            Route::match(['get', 'post'], 'panels/{panel}', [StatisticsController::class, 'panel'])
                ->middleware('throttle:analytics')
                ->name('panel');
        });

        /*
        | Saved questions. The row holds a question, never an answer: running one revalidates
        | every metric, dimension and company against whoever is running it, which is why a
        | shared analysis can be shared safely.
        */
        Route::prefix('saved-analyses')->name('saved-analyses.')->middleware('permission:dashboard.view')->group(function (): void {
            Route::get('/', [SavedAnalysisController::class, 'index'])->name('index');
            Route::post('/', [SavedAnalysisController::class, 'store'])->name('store');
            Route::get('{savedAnalysis}', [SavedAnalysisController::class, 'show'])
                ->whereNumber('savedAnalysis')->name('show');
            Route::put('{savedAnalysis}', [SavedAnalysisController::class, 'update'])
                ->whereNumber('savedAnalysis')->name('update');
            Route::delete('{savedAnalysis}', [SavedAnalysisController::class, 'destroy'])
                ->whereNumber('savedAnalysis')->name('destroy');
            Route::match(['get', 'post'], '{savedAnalysis}/run', [SavedAnalysisController::class, 'run'])
                ->middleware('throttle:analytics')
                ->whereNumber('savedAnalysis')->name('run');
        });

        /*
        | Record lists. Each is company-scoped by the model's own global scope, sorted only by
        | fields the controller declares, and paginated with a unique tiebreaker.
        */
        Route::get('orders', [OrderController::class, 'index'])
            ->middleware('permission:sales.view')->name('orders.index');
        Route::get('orders/{order}', [OrderController::class, 'show'])
            ->middleware('permission:sales.view')->whereNumber('order')->name('orders.show');

        /*
        | The id here is a commercial identity, not a local key: a customer who trades with both
        | of the owner's companies has one id and one page, not one per company.
        |
        | It is not a bare Odoo id either, and the route parameter is therefore a STRING. Odoo
        | numbers every database's partners from 1, so two connected accounts collide on every
        | partner id; the identity is the pair, as the token `<connectionId>:<odooId>` that
        | `CounterpartyKey` parses. `whereNumber` here would have refused every real id.
        */
        Route::get('customers', [CustomerController::class, 'index'])
            ->middleware('permission:sales.view_customers')->name('customers.index');

        /*
        | Customer intelligence. Declared before the {customer} route so the words are not
        | read as ids; the numeric constraint below would reject them anyway, but ordering
        | says the intent.
        |
        | Segments carry their own rule table and thresholds. Payment behaviour is receivables
        | information and asks for the receivables permission, not the customer one: how
        | slowly someone pays is a finance fact about them.
        */
        Route::get('customers/segments', [CustomerController::class, 'segments'])
            ->middleware('permission:sales.view_customers')->name('customers.segments');
        Route::put('customers/segments/thresholds', [CustomerController::class, 'updateThresholds'])
            ->middleware('permission:admin.manage_settings')->name('customers.segments.thresholds');
        Route::get('customers/payment-behaviour', [CustomerController::class, 'paymentBehaviour'])
            ->middleware('permission:finance.view_receivables')->name('customers.payment_behaviour');
        Route::get('customers/{customer}', [CustomerController::class, 'show'])
            ->middleware('permission:sales.view_customers')
            ->where('customer', '[0-9]+:[0-9]+')
            ->name('customers.show');

        /*
        | What one customer buys, from their own invoice lines — note ٣'s "المنتجات" tab.
        |
        | `sales.view_customers`, the same gate as the profile and not a finance one. The
        | catalogue describes that permission as "Customer names, ranking and purchase history",
        | and a customer's products are their purchase history; the profile already serves the
        | same customer's invoiced value for the period on this permission, so asking for more
        | here would withhold the breakdown of a total the reader has already been given.
        |
        | The identity constraint is the profile's, for the reason the block above gives: the id
        | is the pair `<connectionId>:<odooId>` and `whereNumber` would refuse every real one.
        */
        Route::get('customers/{customer}/products', [CustomerController::class, 'products'])
            ->middleware('permission:sales.view_customers')
            ->where('customer', '[0-9]+:[0-9]+')
            ->name('customers.products');

        // Purchasing. `purchases.view` opens the orders; the unit prices inside one are
        // behind `purchases.view_supplier_pricing`, because what a company pays its suppliers
        // reveals the margin on every product it sells.
        Route::get('purchase-orders', [PurchaseOrderController::class, 'index'])
            ->middleware('permission:purchases.view')->name('purchase-orders.index');
        Route::get('purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])
            ->middleware('permission:purchases.view')->whereNumber('purchaseOrder')->name('purchase-orders.show');

        // As with customers, the id is the commercial identity as a `<connectionId>:<odooId>`
        // token: a distributor supplying both companies has one id and one page, not one per
        // company, and two Odoo accounts' partner 42 are two suppliers rather than one.
        Route::get('suppliers', [SupplierController::class, 'index'])
            ->middleware('permission:purchases.view')->name('suppliers.index');
        Route::get('suppliers/{supplier}', [SupplierController::class, 'show'])
            ->middleware('permission:purchases.view')
            ->where('supplier', '[0-9]+:[0-9]+')
            ->name('suppliers.show');

        Route::get('invoices', [InvoiceController::class, 'index'])
            ->middleware('permission:finance.view')->name('invoices.index');
        Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])
            ->middleware('permission:finance.view')->whereNumber('invoice')->name('invoices.show');

        /*
        | Payments. `finance.view` opens the endpoint; which payments it returns depends on
        | whether the caller may see receivables, payables or both, so an account with
        | neither gets a 403 rather than an empty list that reads like "there are none".
        */
        Route::get('payments', [PaymentController::class, 'index'])
            ->middleware('permission:finance.view')->name('payments.index');
        Route::get('payments/{payment}', [PaymentController::class, 'show'])
            ->middleware('permission:finance.view')->whereNumber('payment')->name('payments.show');

        /*
        | The journal lines behind a financial figure — V3 §26's drilldown into source
        | transactions. The permission for journal lines opens the endpoint, and `LedgerDisclosure`
        | then narrows the ROWS to the kinds of account that are open for the company of each line.
        | The narrowing is the security boundary, not this gate: a single gate on a list of every
        | journal line would hand a reader entitled to expenses the whole chart of accounts by
        | paging through it.
        */
        Route::get('ledger/entry-lines', [LedgerController::class, 'entryLines'])
            ->middleware('permission:'.Permissions::FINANCE_VIEW_JOURNAL_DETAILS)->name('ledger.entry-lines');

        /*
        | One report over companies of several Odoo accounts: the only place where their figures are
        | added together, because the owner asked for it, somebody was given the keys to it, and what it
        | rests on was approved by a second person. No other route reaches over two accounts.
        |
        | A report states whole balance sheets, so every route that shows an amount asks for every
        | permission a balance sheet asks for, beside its own. `reports.view_combined` opens none of it.
        */
        Route::prefix('finance/consolidation')->name('finance.consolidation.')
            ->middleware('permission:'.Permissions::FINANCE_VIEW_CONSOLIDATION)
            ->whereNumber(['group', 'company', 'structure', 'policy', 'chart', 'entry', 'match', 'run', 'line', 'part'])
            ->group(function (): void {
                $prepare = 'permission:'.Permissions::FINANCE_PREPARE_CONSOLIDATION;
                $approve = 'permission:'.Permissions::FINANCE_APPROVE_CONSOLIDATION;
                $figures = array_map(static fn (string $key): string => 'permission:'.$key, GroupAccess::figures());

                Route::get('options', [ConsolidationGroupController::class, 'options'])->name('options');
                Route::get('groups', [ConsolidationGroupController::class, 'index'])->name('groups.index');
                Route::post('groups', [ConsolidationGroupController::class, 'store'])->middleware($prepare)->name('groups.store');

                Route::prefix('groups/{group}')->name('groups.')->group(function () use ($prepare, $approve, $figures): void {
                    Route::get('/', [ConsolidationGroupController::class, 'show'])->name('show');
                    Route::middleware($prepare)->group(function (): void {
                        Route::put('/', [ConsolidationGroupController::class, 'update'])->name('update');
                        Route::post('archive', [ConsolidationGroupController::class, 'archive'])->name('archive');
                        Route::post('companies', [ConsolidationGroupController::class, 'addCompany'])->name('companies.store');
                        Route::delete('companies/{company}', [ConsolidationGroupController::class, 'removeCompany'])->name('companies.destroy');
                    });

                    // What a group rests on: who belongs, the policy, its accounts and its own entries. Each
                    // is written by one person and counts once another approved it.
                    foreach ([
                        'structures' => ['structure', ConsolidationStructureController::class, ApprovalOperation::CONSOLIDATION_STRUCTURE_APPROVE, []],
                        'policies' => ['policy', ConsolidationPolicyController::class, ApprovalOperation::CONSOLIDATION_POLICY_APPROVE, []],
                        'charts' => ['chart', ConsolidationChartController::class, ApprovalOperation::CONSOLIDATION_CHART_APPROVE, []],
                        'entries' => ['entry', ConsolidationEntryController::class, ApprovalOperation::CONSOLIDATION_ADJUSTMENT_APPROVE, $figures],
                    ] as $papers => [$kind, $controller, $operation, $costs]) {
                        Route::prefix($papers)->name($papers.'.')->middleware($costs)->group(function () use ($kind, $controller, $operation, $prepare, $approve): void {
                            Route::get('/', [$controller, 'index'])->name('index');
                            Route::post('/', [$controller, 'store'])->middleware($prepare)->name('store');
                            Route::get('{'.$kind.'}', [$controller, 'show'])->name('show');
                            Route::put('{'.$kind.'}', [$controller, 'update'])->middleware($prepare)->name('update');
                            Route::delete('{'.$kind.'}', [ConsolidationPaperController::class, 'drop'])->defaults('kind', $kind)->middleware($prepare)->name('drop');
                            Route::post('{'.$kind.'}/put-up', [ConsolidationPaperController::class, 'putUp'])->defaults('kind', $kind)->middleware($prepare)->name('put-up');
                            Route::post('{'.$kind.'}/take-back', [ConsolidationPaperController::class, 'takeBack'])->defaults('kind', $kind)->middleware($prepare)->name('take-back');
                            Route::post('{'.$kind.'}/refuse', [ConsolidationPaperController::class, 'refuse'])->defaults('kind', $kind)->middleware($approve)->name('refuse');
                            Route::post('{'.$kind.'}/approve', [ConsolidationPaperController::class, 'approve'])->defaults('kind', $kind)
                                ->middleware([$approve, 'reauth', 'guardrail:approval.grant,'.$operation])->name('approve');
                        });
                    }

                    Route::get('charts/{chart}/accounts', [ConsolidationChartController::class, 'accounts'])->name('charts.accounts');
                    Route::put('charts/{chart}/placings', [ConsolidationChartController::class, 'place'])->middleware($prepare)->name('charts.placings');
                    Route::post('entries/{entry}/reverse', [ConsolidationEntryController::class, 'reverse'])->middleware([...$figures, $prepare])->name('entries.reverse');

                    // Nobody says two documents are one dealing without seeing both, so deciding costs what seeing costs.
                    Route::prefix('matches')->name('matches.')->middleware($figures)->group(function () use ($prepare): void {
                        Route::get('/', [ConsolidationMatchController::class, 'index'])->name('index');
                        Route::get('alone', [ConsolidationMatchController::class, 'alone'])->middleware('throttle:analytics')->name('alone');
                        Route::get('contacts', [ConsolidationContactController::class, 'index'])->middleware('throttle:analytics')->name('contacts.index');
                        Route::get('{match}', [ConsolidationMatchController::class, 'show'])->name('show');
                        Route::middleware($prepare)->group(function (): void {
                            Route::post('contacts', [ConsolidationContactController::class, 'settle'])->middleware('throttle:analytics')->name('contacts.settle');
                            Route::post('/', [ConsolidationMatchController::class, 'store'])->name('store');
                            Route::post('find', [ConsolidationMatchController::class, 'find'])->middleware('throttle:analytics')->name('find');
                            Route::post('decisions', [ConsolidationMatchController::class, 'decideMany'])->name('decide-many');
                            Route::post('{match}/decision', [ConsolidationMatchController::class, 'decide'])->name('decide');
                        });
                    });

                    Route::get('reports', [ConsolidationReportController::class, 'index'])->name('reports.index');
                    Route::prefix('reports')->name('reports.')->middleware($figures)->group(function (): void {
                        Route::post('/', [ConsolidationReportController::class, 'store'])->middleware('throttle:analytics')->name('store');
                        Route::get('{run}', [ConsolidationReportController::class, 'show'])->name('show');
                        Route::get('{run}/lines/{line}/parts', [ConsolidationReportController::class, 'parts'])->name('parts');
                        Route::get('{run}/parts/{part}/entries', [ConsolidationReportController::class, 'entries'])
                            ->middleware(array_map(static fn (string $key): string => 'permission:'.$key, GroupAccess::entries()))->name('entries');
                        Route::post('{run}/export', [ConsolidationReportController::class, 'export'])
                            ->middleware([...array_map(static fn (string $key): string => 'permission:'.$key, GroupAccess::files()), 'throttle:exports', 'guardrail:export.produce,'.RunFile::VIEW])->name('export');
                    });
                });
            });

        /*
        | The expense accounts Odoo gives no kind for. Whoever may see expenses sees them, one person
        | proposes a kind and another approves it. The company is in the address, because both are
        | given company by company.
        */
        Route::prefix('finance/account-kinds')->name('finance.account-kinds.')->group(function (): void {
            Route::get('/', [AccountKindController::class, 'index'])
                ->middleware(['permission:finance.view_expenses', 'throttle:analytics'])->name('index');
            Route::prefix('{company}')->whereNumber('company')->group(function (): void {
                Route::post('/', [AccountKindController::class, 'store'])->middleware('permission:finance.classify_accounts')->name('store');
                Route::prefix('{classification}')->whereNumber('classification')->group(function (): void {
                    Route::post('approval', [AccountKindController::class, 'approve'])
                        ->middleware(['permission:finance.view_expenses', 'permission:finance.approve_classification', 'reauth', 'guardrail:approval.grant,'.ApprovalOperation::EXPENSE_KIND_APPROVE])->name('approve');
                    Route::post('refusal', [AccountKindController::class, 'refuse'])->middleware('permission:finance.view_expenses')->name('refuse');
                    Route::post('withdrawal', [AccountKindController::class, 'withdraw'])->middleware('permission:finance.view_expenses')->name('withdraw');
                });
            });
        });

        /*
        | Deliveries, receipts and internal transfers. No single permission covers all three:
        | the controller narrows to the kinds the caller holds sales, purchases or inventory
        | permission for. `inventory.view` is the loosest of the three and opens the door.
        */
        Route::get('deliveries', [DeliveryController::class, 'index'])
            ->middleware('permission:inventory.view')->name('deliveries.index');
        Route::get('deliveries/{shipment}', [DeliveryController::class, 'show'])
            ->middleware('permission:inventory.view')->whereNumber('shipment')->name('deliveries.show');

        Route::get('products', [ProductController::class, 'index'])
            ->middleware('permission:products.view')->name('products.index');
        Route::get('products/{product}', [ProductController::class, 'show'])
            ->middleware('permission:products.view')->whereNumber('product')->name('products.show');

        Route::get('inventory/balances', [InventoryController::class, 'index'])
            ->middleware('permission:inventory.view')->name('inventory.balances');
        Route::get('inventory/warehouses', [InventoryController::class, 'warehouses'])
            ->middleware('permission:inventory.view')->name('inventory.warehouses');
        Route::get('inventory/lots', [InventoryController::class, 'lots'])
            ->middleware('permission:inventory.view')->name('inventory.lots');
        /*
        | The same stock asked the other way round: one row per item, with the warehouses and
        | locations its stock is actually held in beneath it, and the item's total across them.
        |
        | `inventory/balances` is a list of quants and answers "what is on this shelf". This
        | answers "I have this item — where is it, and how much is left in each place", which a
        | quant list can only answer by being scrolled and added up by eye. Same permission,
        | same company scope, same `physical()` definition of stock, so the two cannot disagree
        | about a total; the grain is all that differs.
        */
        Route::get('inventory/by-item', [InventoryController::class, 'byItem'])
            ->middleware('permission:inventory.view')->name('inventory.by-item');

        /*
        | Tax: what the owner has said about it, and where that disagrees with Odoo.
        |
        | Reading is a finance matter; changing a setting is an administrative one. Neither
        | writes to Odoo, and neither changes a recorded amount — a company marked as not
        | registered still reports the tax Odoo posted for it, with the disagreement named.
        |
        | Reading needs `finance.view_tax` as well as `finance.view`, which is §27's "view tax
        | reports". A tax position is prepared for a filing and often handled by somebody
        | engaged for that alone, and the screen discloses what the rest of finance does not:
        | which jurisdictions the business is registered in, which fiscal positions it applies,
        | and where the owner's own record and Odoo's posting disagree.
        |
        | The settings are behind `tax.view_registrations` besides, and where they disagree with the
        | books behind `tax.view_exposure` too, because that names amounts. Asking for another one takes
        | `tax.manage_settings`, or `tax.manage_registrations` for the registration in it, which the
        | controller asks field by field. All of them can be held for one company and not for another.
        |
        | A change waits until somebody else who holds `tax.approve_settings` agrees. They do so here,
        | because the approvals page is part of the compliance centre and not everybody who works with
        | tax has that. Saying no and taking it back cost no more than the gate itself asks.
        */
        Route::prefix('tax')->name('tax.')->group(function (): void {
            Route::get('settings', [TaxController::class, 'settings'])
                ->middleware(['permission:finance.view', 'permission:finance.view_tax', 'permission:tax.view_registrations'])->name('settings');
            Route::get('consistency', [TaxController::class, 'consistency'])
                ->middleware(['permission:finance.view', 'permission:finance.view_tax', 'permission:tax.view_registrations', 'permission:tax.view_exposure'])->name('consistency');
            Route::put('settings/{company}', [TaxController::class, 'updateSettings'])
                ->whereNumber('company')
                ->middleware('permission:tax.manage_settings|tax.manage_registrations')->name('settings.update');
            Route::put('taxes/{tax}/category', [TaxController::class, 'assignCategory'])
                ->whereNumber('tax')
                ->middleware('permission:tax.manage_settings')->name('category.assign');

            Route::prefix('changes/{approval}')->whereNumber('approval')->name('changes.')->middleware('permission:tax.view_registrations')->group(function (): void {
                Route::get('/', [TaxChangeController::class, 'show'])->name('show');
                Route::post('approval', [TaxChangeController::class, 'approve'])
                    ->middleware(['permission:tax.approve_settings', 'reauth', 'guardrail:approval.grant,legal.tax_settings.change'])->name('approve');
                Route::post('refusal', [TaxChangeController::class, 'reject'])->name('reject');
                Route::post('withdrawal', [TaxChangeController::class, 'withdraw'])->name('withdraw');
            });
        });

        /*
        | How each figure is produced. Filtered to what the caller may see, so the help text
        | never describes a number their role hides.
        */
        Route::get('kpis/definitions', KpiDefinitionController::class)->name('kpis.definitions');

        /*
        | The Reports Centre: what can be produced, and one report's answer. Every report is
        | a declared question, so the page redraws itself for a different report from the
        | catalogue it already holds, and a figure here is the engine's figure.
        |
        | A report the reader may not run is absent from the catalogue and answers 404, not
        | 403: which reports exist is itself information.
        */
        Route::prefix('reports')->name('reports.')->middleware('permission:reports.view')->group(function (): void {
            Route::get('/', [ReportController::class, 'index'])->name('index');

            /*
            | Saved setups, declared before `{report}` because that placeholder would
            | otherwise swallow the word "saved" and answer "no such report".
            |
            | A saved report stores a question, never an answer and never a grant: the
            | report's permission and the reader's companies are resolved again on every
            | execution, which is what makes sharing one safe.
            */
            Route::prefix('saved')->name('saved.')->group(function (): void {
                Route::get('/', [SavedReportController::class, 'index'])->name('index');
                Route::post('/', [SavedReportController::class, 'store'])->name('store');
                Route::get('{savedReport}', [SavedReportController::class, 'show'])
                    ->whereNumber('savedReport')->name('show');
                Route::put('{savedReport}', [SavedReportController::class, 'update'])
                    ->whereNumber('savedReport')->name('update');
                Route::delete('{savedReport}', [SavedReportController::class, 'destroy'])
                    ->whereNumber('savedReport')->name('destroy');
                Route::match(['get', 'post'], '{savedReport}/run', [SavedReportController::class, 'run'])
                    ->middleware('throttle:analytics')
                    ->whereNumber('savedReport')->name('run');
            });

            /*
            | Standing instructions to produce a report. A schedule writes a file as its
            | owner, so it is theirs alone and is never shared; every delivery revalidates
            | their account, permissions and companies before anything is written.
            */
            Route::prefix('schedules')->name('schedules.')->middleware('permission:reports.export')->group(function (): void {
                Route::get('/', [ReportScheduleController::class, 'index'])->name('index');
                Route::post('/', [ReportScheduleController::class, 'store'])->name('store');
                Route::put('{reportSchedule}', [ReportScheduleController::class, 'update'])
                    ->whereNumber('reportSchedule')->name('update');
                Route::delete('{reportSchedule}', [ReportScheduleController::class, 'destroy'])
                    ->whereNumber('reportSchedule')->name('destroy');
            });

            // What a report's XML or JSON file looks like, for a program that has to read one.
            Route::get('{report}/schema/{format}', [ReportController::class, 'shape'])
                ->where(['report' => '[a-z_]+', 'format' => 'xml|json'])
                ->name('shape');

            Route::match(['get', 'post'], '{report}', [ReportController::class, 'run'])
                ->middleware('throttle:analytics')
                ->where('report', '[a-z_]+')
                ->name('run');
        });

        /*
        | Exports. Two gates: reports.export to produce a file at all, then the permission for
        | the figures the chosen report contains. Sensitive columns are dropped from the header
        | as well as the data, so the file does not disclose that they exist.
        */
        Route::prefix('exports')->name('exports.')->group(function (): void {
            Route::get('/', [ExportController::class, 'index'])
                ->middleware('permission:reports.export')->name('index');
            Route::post('/', [ExportController::class, 'store'])
                ->middleware(['permission:reports.export', 'throttle:exports', 'guardrail:export.produce,report'])->name('store');
            Route::get('download/{token}', [ExportController::class, 'download'])
                ->middleware('permission:reports.export')->name('download');
            // Watching and stopping a queued report. Both are a reader's own business, so
            // neither needs a permission beyond the one that produced the file.
            Route::get('{export}', [ExportController::class, 'show'])
                ->whereNumber('export')
                ->middleware('permission:reports.export')->name('show');
            Route::post('{export}/cancel', [ExportController::class, 'cancel'])
                ->whereNumber('export')
                ->middleware('permission:reports.export')->name('cancel');
        });

        /*
        | Notifications: a person's own, and the rules that govern them.
        */
        Route::prefix('notifications')->name('notifications.')->group(function (): void {
            Route::get('/', [NotificationController::class, 'index'])->name('index');
            Route::post('read', [NotificationController::class, 'markRead'])->name('read');
            // Resolved by the controller and not by the route, because a notice this reader may no
            // longer read has to be absent here exactly as it is absent from the list.
            Route::post('{notification}/acknowledge', [NotificationController::class, 'acknowledge'])
                ->whereNumber('notification')->name('acknowledge');
            Route::delete('{notification}', [NotificationController::class, 'destroy'])
                ->whereNumber('notification')->name('destroy');

            Route::get('rules', [NotificationRuleController::class, 'index'])->name('rules.index');
            Route::put('rules', [NotificationRuleController::class, 'upsert'])->name('rules.upsert');
            Route::delete('rules/{rule}', [NotificationRuleController::class, 'destroy'])
                ->whereNumber('rule')->name('rules.destroy');
        });

        /*
        | Targets. Viewing and setting are separate permissions: a manager may watch progress
        | without being able to move the goalposts.
        */
        Route::prefix('targets')->name('targets.')->group(function (): void {
            Route::get('/', [TargetController::class, 'index'])
                ->middleware('permission:targets.view')->name('index');

            Route::middleware('permission:targets.manage')->group(function (): void {
                Route::post('/', [TargetController::class, 'store'])->name('store');
                Route::patch('{target}', [TargetController::class, 'update'])->whereNumber('target')->name('update');
                Route::delete('{target}', [TargetController::class, 'destroy'])->whereNumber('target')->name('destroy');
            });
        });

        /*
        | Budgets — V3 §37, the extension of target management rather than a replacement for it.
        | The same two permissions govern them, because a budget and a target are the same kind of
        | local promise about the same business: `targets.view` to watch, `targets.manage` to set.
        |
        | A second gate sits inside every one of these: the measure's own metric permission. A
        | budget on operating expenses needs `finance.view_expenses`, one on gross profit needs
        | `finance.view_profit`, and a payroll-category budget needs `finance.view_payroll_expenses`
        | besides. That is enforced by removing rows from the query rather than by hiding a column,
        | so a reader without the grant does not learn the budget exists. It cannot be a route
        | middleware, because which permission applies depends on which figure the budget is about.
        |
        | Company isolation is structural: `Budget` and `BudgetPlan` are `CompanyScoped`, so the
        | id routes below cannot reach a company outside the caller's scope at all.
        */
        Route::prefix('budgets')->name('budgets.')->group(function (): void {
            Route::middleware('permission:targets.view')->group(function (): void {
                Route::get('/', [BudgetController::class, 'index'])->name('index');
                Route::get('measures', [BudgetController::class, 'catalogue'])->name('measures');
                Route::get('plans', [BudgetController::class, 'plans'])->name('plans.index');

                // Two gates, as every export has: the figures' own permission to read them, and
                // `reports.export` to take them out of the building.
                Route::post('export', [BudgetController::class, 'export'])
                    ->middleware(['permission:reports.export', 'throttle:exports', 'guardrail:export.produce,budget_variance'])->name('export');
            });

            Route::middleware('permission:targets.manage')->group(function (): void {
                Route::post('/', [BudgetController::class, 'store'])->name('store');
                Route::post('plans', [BudgetController::class, 'storePlan'])->name('plans.store');
                Route::patch('plans/{plan}', [BudgetController::class, 'updatePlan'])
                    ->whereNumber('plan')->name('plans.update');
                Route::delete('plans/{plan}', [BudgetController::class, 'destroyPlan'])
                    ->whereNumber('plan')->name('plans.destroy');
                Route::patch('{budget}', [BudgetController::class, 'update'])
                    ->whereNumber('budget')->name('update');
                Route::delete('{budget}', [BudgetController::class, 'destroy'])
                    ->whereNumber('budget')->name('destroy');
            });
        });

        /*
        |----------------------------------------------------------------------
        | Legal & Compliance Center — V4 §3
        |----------------------------------------------------------------------
        |
        | ONE prefix, because §35 is binding on this point: "Single legal main-menu entry; one
        | unified legal workspace; multiple internal domain modules." Everything V4 adds hangs
        | below `legal/`, and nothing legal is reachable anywhere else. A route added outside this
        | group is the beginning of the scattered sidebar §3 forbids, and `LegalBoundaryTest` fails
        | when one appears. `RouteGroupPermissionTest` knocks on every door in it.
        |
        | Gated twice, the way `admin` is: `legal.view` to reach the centre at all, then the
        | specific authority for the thing being changed. Reads cost `legal.view`; writes cost a
        | manage key; putting a rule in force and letting something leave each cost an approval key.
        |
        | `reauth` sits on the acts that change who reaches what, not on the lists — SEC-03's rule,
        | applied to the same question one level up. Verifying a link makes another company's
        | mirrored financial evidence into this entity's legal evidence and widens every derived
        | grant that follows from it, so it costs a password typed again. Editing an entity's
        | formation date does not.
        |
        | The existing tax routes are untouched and keep `finance.view_tax`. §3 makes this centre
        | the canonical destination for tax-compliance workflows, and migrating the navigation is
        | M3's work with compatibility redirects; re-gating a screen a reader already holds would be
        | a silent revocation dressed up as a reorganisation.
        |
        | Which part of the centre each address belongs to is in `CapabilityRegister`, and a part that is
        | turned off answers here, before anything below is asked. A paper or a letter named in a form is
        | looked at next: one its sender could not open is read as one that is not there.
        */
        Route::prefix('legal')->name('legal.')
            ->middleware(['permission:legal.view', CapabilityIsOn::class, ProofIsOpenToWhoeverNamesIt::class])
            ->group(function (): void {

                // The vocabulary a client needs before it can offer a form: which fact keys exist,
                // what shape each value takes, and which of them are masked. A read of the
                // catalogue, not of anybody's data, so it costs nothing beyond `legal.view`.
                Route::get('fact-keys', [LegalEntityController::class, 'factKeys'])->name('fact-keys');

                // The parts of the centre and what each needs from outside before what it says can be
                // relied on. Every page draws its own line of this, so it costs what the centre costs.
                Route::get('modules', [LegalModuleController::class, 'index'])->name('modules.index');

                // The centre's own search box: the kinds of legal record the one search reads, and no others.
                Route::get('search', [SearchController::class, 'legal'])->middleware('throttle:search')->name('search');

                // The same precedent for §18's twenty-five kinds: what each one requires, which of
                // them are masked, and the five vocabularies a form needs. A client cannot render
                // the form without it, and a screen needs it to name a masked act by its kind.
                Route::get('governance-act-kinds', [GovernanceActController::class, 'kinds'])
                    ->name('governance-act-kinds');

                // And the same for §21's register: the severities, likelihoods, determinations,
                // penalty bases and remediation moves. A client that hard-codes these is a client
                // that disagrees with the database the first time one of them changes.
                /*
                | §22's and §23's catalogues. A client cannot draw a category filter, a severity
                | chip or a greyed-out transition without them, and neither returns anybody's data,
                | so both cost `legal.view` and nothing more.
                |
                | The correspondence catalogue also publishes `transmission: blocked`. R23.17 is
                | explicit that an unavailable transmission step must read as unavailable rather
                | than as a button that silently does nothing, and the honest statement belongs in
                | the first payload a client fetches, not only on the screen.
                */
                Route::get('document-vocabulary', [LegalDocumentController::class, 'vocabulary'])
                    ->name('document-vocabulary');
                Route::get('correspondence-vocabulary', [LegalCorrespondenceController::class, 'vocabulary'])
                    ->name('correspondence-vocabulary');
                // Kinds of contract, the headings one usually has and the places that fill themselves.
                Route::get('contract-words', [LegalContractTextController::class, 'vocabulary'])->name('contract-words');

                // Every document the reader reaches, across entities. The register of one entity is
                // under that entity, and this is where somebody looks who does not know which.
                Route::get('documents', [LegalDocumentController::class, 'search'])->name('documents.search');

                // The same for letters: the inbox across every entity the reader reaches.
                Route::get('correspondence', [LegalCorrespondenceController::class, 'search'])->name('correspondence.search');

                /*
                | One list over several companies: the ones named in `entities`, or `all` the reader may
                | open. More than one costs `reports.view_combined`. Each company is answered by the code
                | of its own address below and under the same permission, every line names its company, and
                | what is counted is counted company by company. Whoever comes from outside the business
                | reads one company at a time, so none of these is open to them.
                */
                Route::name('across.')->group(function (): void {
                    Route::get('risks', [LegalRiskController::class, 'across'])->name('risks');
                    Route::get('cases', [LegalCaseController::class, 'across'])->name('cases');
                    Route::get('arrangements', [LegalArrangementController::class, 'across'])->name('arrangements');
                    Route::get('compliance-records', [ComplianceRegisterController::class, 'across'])->name('compliance-records');
                    Route::get('compliance-requirements', [ComplianceRequirementController::class, 'across'])->name('compliance-requirements');
                    Route::get('tax-registrations', [LegalTaxRegistrationController::class, 'across'])
                        ->middleware('permission:tax.view_registrations')->name('tax-registrations');
                    Route::get('tax-settlements', [LegalTaxSettlementController::class, 'across'])
                        ->middleware(['permission:legal.view_financial_exposure', 'permission:tax.view_exposure'])->name('tax-settlements');

                    Route::middleware('permission:legal.manage_advisors')->group(function (): void {
                        Route::get('engagements', [EngagementController::class, 'across'])->name('engagements');
                        Route::get('data-rooms', [DataRoomController::class, 'across'])->name('data-rooms');
                    });
                });

                /*
                | The people from outside the business. Inviting one makes an account that opens
                | nothing: what they reach is an engagement, given for one entity under it.
                */
                Route::middleware('permission:legal.manage_advisors')->whereNumber(['advisor', 'credential'])
                    ->prefix('advisors')->name('advisors.')->group(function (): void {
                        Route::get('/', [AdvisorController::class, 'index'])->name('index');
                        Route::get('{advisor}', [AdvisorController::class, 'show'])->name('show');

                        Route::middleware('reauth')->group(function (): void {
                            Route::post('/', [AdvisorController::class, 'store'])->name('store');
                            Route::post('{advisor}/invitation', [AdvisorController::class, 'renew'])->name('invitation.renew');
                            Route::post('{advisor}/invitation/withdrawal', [AdvisorController::class, 'withdraw'])->name('invitation.withdraw');
                            // A second colleague's word that the account is the adviser's own, which a signature rests on.
                            Route::post('{advisor}/vouching', [AdvisorController::class, 'vouch'])->name('vouching.store');
                            Route::post('{advisor}/vouching/withdrawal', [AdvisorController::class, 'takeVouchingBack'])->name('vouching.withdraw');
                            Route::post('{advisor}/credentials', [AdvisorController::class, 'recordStanding'])->name('credentials.store');
                            Route::post('{advisor}/credentials/{credential}/withdrawal', [AdvisorController::class, 'withdrawStanding'])->name('credentials.withdraw');
                        });
                    });

                /*
                | An adviser's own pages, one entity at a time.
                |
                | No permission beside the group's: the door in front of every request has held it to
                | one engagement already, and the action answers nobody who holds none. A name under
                | a rule's text or under a report is an approval, so each has an address that says
                | which, and costs the password again.
                */
                Route::whereNumber(['entity', 'review', 'note', 'adviceRequest', 'document', 'report', 'room', 'paper'])
                    ->prefix('portal/entities/{entity}')->name('portal.')->group(function (): void {
                        Route::get('/', [AdviserPortalController::class, 'show'])->name('show');
                        Route::get('activity', [AdviserPortalController::class, 'activity'])->name('activity');

                        Route::get('reviews', [AdviserPortalController::class, 'reviews'])->name('reviews.index');
                        Route::get('reviews/{review}', [AdviserPortalController::class, 'review'])->name('reviews.show');
                        Route::get('reviews/{review}/file', [AdviserPortalController::class, 'reviewFile'])->name('reviews.file');
                        Route::post('reviews/{review}/verdict', [AdviserPortalController::class, 'verdict'])->name('reviews.verdict');
                        Route::post('reviews/{review}/rule-signature', [AdviserPortalController::class, 'signRule'])
                            ->middleware(['reauth', 'guardrail:approval.grant,'.ApprovalOperation::ADVISER_RULE_SIGN_OFF])->name('reviews.sign-rule');
                        Route::post('reviews/{review}/report-approval', [AdviserPortalController::class, 'approveReport'])
                            ->middleware(['reauth', 'guardrail:approval.grant,'.ApprovalOperation::ADVISER_REPORT_APPROVAL])->name('reviews.approve-report');

                        // A report and a room that were assigned to them. The papers of a room are read by the room's own rules.
                        Route::get('reports/{report}/file', [AdviserAssignedController::class, 'report'])->name('reports.file');
                        Route::get('rooms/{room}', [AdviserAssignedController::class, 'room'])->name('rooms.show');
                        Route::get('rooms/{room}/documents/{paper}', [AdviserAssignedController::class, 'read'])->name('rooms.documents.read');
                        Route::get('rooms/{room}/documents/{paper}/copy', [AdviserAssignedController::class, 'take'])->name('rooms.documents.copy');

                        Route::get('notes', [AdviserPortalController::class, 'notes'])->name('notes.index');
                        Route::post('notes', [AdviserPortalController::class, 'writeNote'])->name('notes.store');
                        Route::post('notes/{note}/mark', [AdviserPortalController::class, 'markNote'])->name('notes.mark');

                        Route::get('requests', [AdviserPortalController::class, 'requests'])->name('requests.index');
                        Route::post('requests', [AdviserPortalController::class, 'raise'])->name('requests.store');
                        Route::post('requests/{adviceRequest}/closure', [AdviserPortalController::class, 'close'])->name('requests.close');

                        Route::get('documents', [AdviserPortalController::class, 'documents'])->name('documents.index');
                        Route::post('documents', [AdviserPortalController::class, 'upload'])->name('documents.store');
                        Route::get('documents/{document}/download', [AdviserPortalController::class, 'download'])->name('documents.download');
                    });

                /*
                | Which company's mailbox may be read for official letters. No mail service is
                | connected, so the authorisation is a record and asking for messages is refused:
                | an empty list would read as a mailbox with nothing in it.
                */
                Route::prefix('mailboxes')->name('mailboxes.')->group(function (): void {
                    Route::get('/', [CompanyMailboxController::class, 'index'])->name('index');
                    Route::get('{mailbox}/messages', [CompanyMailboxController::class, 'messages'])
                        ->whereNumber('mailbox')->middleware('permission:legal.manage_documents')->name('messages');

                    // Letting letters be read out of a mailbox asks for the password again. Taking the
                    // permission back does not: it only narrows what may be read.
                    Route::middleware('permission:legal.manage_settings')->group(function (): void {
                        Route::post('/', [CompanyMailboxController::class, 'store'])->middleware('reauth')->name('store');
                        Route::post('{mailbox}/withdrawal', [CompanyMailboxController::class, 'withdraw'])
                            ->whereNumber('mailbox')->name('withdraw');
                    });
                });

                Route::get('risk-vocabulary', [LegalRiskController::class, 'vocabulary'])
                    ->name('risk-vocabulary');

                // And §21's case file: the six types, the forums, the postures and — the part a
                // client cannot guess — the stages each type may move through, which differ,
                // because an objection has no pleadings and a dispute has no hearing.
                Route::get('case-vocabulary', [LegalCaseController::class, 'vocabulary'])
                    ->name('case-vocabulary');

                // And §19's sixteen comparison dimensions with the shape each one's answer takes,
                // which is what lets a client draw a money cell, a permission and a requirement
                // differently without knowing which dimension it is looking at.
                Route::get('expansion-dimensions', [ExpansionStudyController::class, 'dimensions'])
                    ->name('expansion-dimensions');

                Route::get('expansion-choices', [ExpansionStudyController::class, 'choices'])
                    ->name('expansion-choices');

                /*
                | §19's expansion advisor. A study holds the question and no figures: the comparison
                | is recomputed from the recorded sources every time it is opened, because a stored
                | answer would go on saying what was true the day it was computed under a heading
                | that says what the law requires.
                |
                | A study the reader may not open answers 404 rather than 403: a 403 would confirm
                | that somebody in this business is thinking about where to put a company next.
                |
                | The comparison is its own route because computing it reads every pack, every rule
                | version in force and every source behind them for two or more jurisdictions, and a
                | list that computed each row's would do that for studies nobody opened.
                */
                Route::prefix('expansion-studies')->name('expansion-studies.')->group(function (): void {
                    Route::get('/', [ExpansionStudyController::class, 'index'])->name('index');
                    Route::get('{study}', [ExpansionStudyController::class, 'show'])
                        ->whereNumber('study')->name('show');
                    Route::get('{study}/comparison', [ExpansionStudyController::class, 'comparison'])
                        ->whereNumber('study')->name('comparison');

                    // What follows from the study: for the places it compares, and for what the
                    // company's own file leaves open. Each remark names what it rests on. It reads
                    // the comparison and more, so a client that wants only the comparison asks for
                    // that alone.
                    Route::get('{study}/recommendations', [ExpansionStudyController::class, 'recommendations'])
                        ->whereNumber('study')->name('recommendations');

                    // Writing a study costs `legal.manage_entities`: it is a question about which
                    // legal person to create next, which is the authority that key names.
                    Route::post('/', [ExpansionStudyController::class, 'store'])
                        ->middleware('permission:legal.manage_entities')->name('store');
                });

                // The scenario types and what each asks for, and the codes the approved rules of a
                // place use. Nobody's data, so `legal.view` alone.
                Route::get('simulation-types', [LegalSimulationController::class, 'types'])
                    ->name('simulation-types');
                Route::get('simulation-vocabulary', [LegalSimulationController::class, 'vocabulary'])
                    ->name('simulation-vocabulary');

                /*
                | The tax and compliance simulator: a page of this centre, not a second workspace. A
                | legal scenario is a row of the finance simulator's own table, reached here where its
                | legal half can be read. One the reader may not open answers 404 rather than 403: a
                | 403 would confirm that somebody here is thinking about moving revenue.
                |
                | An answer is its own route because working it out reads every rule in force for each
                | place named. Reads cost `legal.view`. A figure from the books also needs
                | `finance.view`, and a modelled tax, cost or penalty needs
                | `legal.view_financial_exposure`: without them that figure is withheld by name and
                | the rest still answers.
                */
                Route::prefix('simulations')->name('simulations.')->group(function (): void {
                    Route::get('/', [LegalSimulationController::class, 'index'])->name('index');
                    Route::get('comparison', [LegalSimulationController::class, 'compare'])->name('comparison');
                    Route::get('{scenario}', [LegalSimulationController::class, 'show'])
                        ->whereNumber('scenario')->name('show');
                    Route::get('{scenario}/outcome', [LegalSimulationController::class, 'outcome'])
                        ->whereNumber('scenario')->name('outcome');
                    Route::get('{scenario}/runs', [LegalSimulationController::class, 'runs'])
                        ->whereNumber('scenario')->name('runs');
                    Route::get('{scenario}/runs/{run}', [LegalSimulationController::class, 'reproduce'])
                        ->whereNumber('scenario')->whereNumber('run')->name('runs.show');

                    // Writing one costs the key a study's write costs, and for the same reason: both
                    // are questions about which legal person to create or change next. The decision
                    // on a plan is made on the shared approval surface; `adoption` only spends it.
                    Route::middleware('permission:legal.manage_entities')->group(function (): void {
                        Route::post('/', [LegalSimulationController::class, 'store'])->name('store');
                        Route::delete('{scenario}', [LegalSimulationController::class, 'destroy'])
                            ->whereNumber('scenario')->name('destroy');
                        Route::post('{scenario}/approval', [LegalSimulationController::class, 'requestApproval'])
                            ->whereNumber('scenario')->name('approval');
                        Route::post('{scenario}/adoption', [LegalSimulationController::class, 'adopt'])
                            ->whereNumber('scenario')->name('adoption');
                    });
                });

                // Entering a company: where to begin and what was begun. Each part is then saved by
                // the route any later change to it goes through.
                Route::get('onboarding', [EntityOnboardingController::class, 'index'])->name('onboarding.index');
                Route::post('onboarding', [EntityOnboardingController::class, 'store'])
                    ->middleware('permission:legal.manage_entities')->name('onboarding.store');

                Route::prefix('entities')->name('entities.')->group(function (): void {
                    Route::get('/', [LegalEntityController::class, 'index'])->name('index');
                    // Before anybody saves a company, whether it is here already.
                    Route::get('duplicates', [LegalEntityController::class, 'duplicates'])->name('duplicates');
                    Route::get('{entity}', [LegalEntityController::class, 'show'])
                        ->whereNumber('entity')->name('show');

                    /*
                    | Who reaches these records, and giving or ending it by hand.
                    |
                    | Reading the list costs what changing it costs: it names colleagues, and which
                    | of them somebody from outside is. The desk asks which of the two permissions a
                    | grant needs, because that depends on whom it lets in.
                    */
                    Route::middleware('permission:legal.manage_entities|legal.manage_advisors')->group(function (): void {
                        Route::get('{entity}/access', [LegalEntityAccessController::class, 'index'])
                            ->whereNumber('entity')->name('access.index');

                        Route::middleware('reauth')->group(function (): void {
                            Route::post('{entity}/access', [LegalEntityAccessController::class, 'store'])
                                ->whereNumber('entity')->name('access.store');
                            Route::post('{entity}/access/{grant}/revocation', [LegalEntityAccessController::class, 'revoke'])
                                ->whereNumber('entity')->whereNumber('grant')->name('access.revoke');
                        });
                    });

                    /*
                    | Advisers from outside, engaged for this entity: the terms, what was asked of
                    | them, what they said and what they did.
                    |
                    | Engaging one lets somebody outside the business into its records, so it is an
                    | approval on exact terms and costs the password again, and so does ending it.
                    */
                    Route::middleware('permission:legal.manage_advisors')->whereNumber(['entity', 'engagement', 'review', 'adviceRequest', 'assignment'])
                        ->prefix('{entity}/engagements')->name('engagements.')->group(function (): void {
                            Route::get('/', [EngagementController::class, 'index'])->name('index');
                            Route::post('/', [EngagementController::class, 'store'])
                                ->middleware(['reauth', 'guardrail:approval.grant,'.ApprovalOperation::ADVISER_ENGAGE])->name('store');
                            Route::get('{engagement}', [EngagementController::class, 'show'])->name('show');
                            Route::get('{engagement}/activity', [EngagementController::class, 'activity'])->name('activity');
                            Route::get('{engagement}/askable', [EngagementController::class, 'askable'])->name('askable');
                            // What they see of it, one record or one whole page at a time.
                            Route::get('{engagement}/assignments', [AdviserAssignmentController::class, 'index'])->name('assignments.index');
                            Route::get('{engagement}/assignable', [AdviserAssignmentController::class, 'assignable'])->name('assignable');

                            Route::middleware('reauth')->group(function (): void {
                                Route::post('{engagement}/end', [EngagementController::class, 'end'])->name('end');
                                Route::post('{engagement}/assignments', [AdviserAssignmentController::class, 'store'])->name('assignments.store');
                                Route::post('{engagement}/assignments/{assignment}/end', [AdviserAssignmentController::class, 'end'])->name('assignments.end');
                                Route::post('{engagement}/reviews', [EngagementController::class, 'ask'])->name('reviews.ask');
                                Route::post('{engagement}/reviews/{review}/withdrawal', [EngagementController::class, 'withdrawReview'])->name('reviews.withdraw');
                                Route::post('{engagement}/notes', [EngagementController::class, 'writeNote'])->name('notes.store');
                                Route::post('{engagement}/requests/{adviceRequest}/answer', [EngagementController::class, 'answer'])->name('requests.answer');
                            });
                        });

                    /*
                    | Rooms of this entity's papers for somebody outside with no account.
                    |
                    | Putting a paper in lets nobody see it. Letting the room out is an approval on the
                    | exact list, and it is the only address here that grants one.
                    */
                    Route::middleware('permission:legal.manage_advisors')->whereNumber(['entity', 'dataRoom', 'roomDocument', 'roomLink'])
                        ->prefix('{entity}/data-rooms')->name('data-rooms.')->group(function (): void {
                            Route::get('/', [DataRoomController::class, 'index'])->name('index');
                            Route::get('{dataRoom}', [DataRoomController::class, 'show'])->name('show');
                            Route::get('{dataRoom}/activity', [DataRoomController::class, 'activity'])->name('activity');
                            Route::get('{dataRoom}/proof', [DataRoomController::class, 'proof'])->name('proof');

                            Route::middleware('reauth')->group(function (): void {
                                Route::post('/', [DataRoomController::class, 'store'])->name('store');
                                Route::patch('{dataRoom}', [DataRoomController::class, 'update'])->name('update');
                                Route::post('{dataRoom}/documents', [DataRoomController::class, 'addDocument'])->name('documents.store');
                                Route::post('{dataRoom}/documents/{roomDocument}/removal', [DataRoomController::class, 'removeDocument'])->name('documents.remove');
                                Route::post('{dataRoom}/release', [DataRoomController::class, 'release'])
                                    ->middleware('guardrail:approval.grant,'.ApprovalOperation::DOCUMENT_SHARE_EXTERNAL)->name('release');
                                Route::post('{dataRoom}/links', [DataRoomController::class, 'issueLink'])->name('links.store');
                                Route::post('{dataRoom}/links/{roomLink}/revocation', [DataRoomController::class, 'revokeLink'])->name('links.revoke');
                                Route::post('{dataRoom}/end', [DataRoomController::class, 'end'])->name('end');
                            });
                        });

                    // The entity's own records, each as of a day. Protected values are masked in the
                    // presenter rather than refused here: a reader without the names still has a
                    // register to read, and is told what is being kept from them.
                    Route::whereNumber(['entity', 'registration'])->group(function (): void {
                        Route::get('{entity}/facts', [EntityFactController::class, 'index'])->name('facts.index');
                        Route::get('{entity}/ownership', [EntityFactController::class, 'ownership'])->name('ownership');
                        Route::get('{entity}/establishments', [EntityPlaceController::class, 'index'])->name('establishments.index');
                        Route::get('{entity}/registrations', [EntityRegistrationController::class, 'index'])->name('registrations.index');
                        Route::get('{entity}/registrations/{registration}', [EntityRegistrationController::class, 'show'])->name('registrations.show');
                        Route::get('{entity}/changes', [EntityChangeController::class, 'index'])->name('changes.index');
                        // The entity as a whole on a day, and what its record lacks. Composed from
                        // the registers above; nothing is kept twice.
                        Route::get('{entity}/twin', [EntityProfileController::class, 'twin'])->name('twin');
                        Route::get('{entity}/completeness', [EntityProfileController::class, 'completeness'])->name('completeness');
                        Route::get('{entity}/calendar', [EntityProfileController::class, 'calendar'])->name('calendar');
                        Route::get('{entity}/footprint', [EntityProfileController::class, 'footprint'])->name('footprint');
                        // Its form of company beside what the approved rules of its place ask of one.
                        Route::get('{entity}/form-of-company', [EntityProfileController::class, 'formOfCompany'])->name('form-of-company');
                    });

                    // A duty somebody adds beside the ones the rules find, and what there is to choose from.
                    Route::middleware('permission:legal.manage_obligations')->whereNumber('entity')->name('obligations.')->group(function (): void {
                        Route::get('{entity}/obligations/choices', [EntityDutyController::class, 'choices'])->name('choices');
                        Route::post('{entity}/obligations', [EntityDutyController::class, 'store'])->name('store');
                    });

                    // The register, and the one read that turns a database refusal into a sentence
                    // before a PATCH meets it. `legal.view`, like every other read here.
                    Route::get('{entity}/governance-acts', [GovernanceActController::class, 'index'])
                        ->whereNumber('entity')->name('governance-acts.index');
                    Route::get('{entity}/governance-acts/{act}', [GovernanceActController::class, 'show'])
                        ->whereNumber('entity')->whereNumber('act')->name('governance-acts.show');
                    Route::get('{entity}/governance-standing', [GovernanceActController::class, 'standing'])
                        ->whereNumber('entity')->name('governance-standing');
                    Route::get('{entity}/authorities', [EntityGovernanceController::class, 'authorities'])
                        ->whereNumber('entity')->name('authorities');
                    Route::get('{entity}/capital', [EntityGovernanceController::class, 'capital'])
                        ->whereNumber('entity')->name('capital');
                    Route::get('{entity}/lifecycle', [EntityLifecycleController::class, 'index'])
                        ->whereNumber('entity')->name('lifecycle.index');
                    Route::get('{entity}/onboarding', [EntityOnboardingController::class, 'show'])
                        ->whereNumber('entity')->name('onboarding.show');
                    // The books a company keeps here. Who may write in them and who may read what they come to are
                    // rights of their own, asked at this one company: the controllers ask, after it was found.
                    Route::whereNumber(['entity', 'import', 'grant'])->name('books.')->group(function (): void {
                        Route::get('{entity}/books', [EntityBooksController::class, 'index'])->name('index');
                        // Entries typed by hand, beside those that came in files.
                        Route::get('{entity}/books/months', [EntityEntriesController::class, 'months'])->name('months');
                        Route::get('{entity}/books/entries', [EntityEntriesController::class, 'index'])->name('entries.index');
                        // What they come to, and what the checks of them find.
                        Route::get('{entity}/books/statements/{statement}', [EntityStatementsController::class, 'show'])
                            ->where('statement', '[a-z_]+')->name('statements.show');
                        Route::post('{entity}/books/statements/{statement}/export', [EntityStatementsController::class, 'export'])
                            ->where('statement', '[a-z_]+')->middleware(['permission:reports.export', 'throttle:exports', 'guardrail:export.produce,own_books'])->name('statements.export');
                        Route::get('{entity}/books/checks', [EntityStatementsController::class, 'checks'])->name('checks');
                        // What is on its way to being counted, for whoever has it in hand or answers for it.
                        Route::get('{entity}/books/records', [BookRecordsController::class, 'index'])->name('records.index');
                        Route::get('{entity}/books/rights', [BookRightsController::class, 'show'])->name('rights.show');
                        // How far they are known to be complete, month by month, and what that rests on.
                        Route::where(['month' => '[0-9]{4}-(0[1-9]|1[0-2])', 'expectation' => '[0-9]+', 'balance' => '[0-9]+', 'gap' => '[0-9]+'])->name('completeness.')->group(function (): void {
                            Route::get('{entity}/books/completeness', [BookCompletenessController::class, 'index'])->name('index');
                            Route::get('{entity}/books/completeness/{month}', [BookCompletenessController::class, 'show'])->name('show');
                            Route::post('{entity}/books/completeness/{month}/put-forward', [BookCompletenessController::class, 'put'])->name('put-forward');
                            Route::post('{entity}/books/completeness/{month}/approve', [BookCompletenessController::class, 'approve'])
                                ->middleware(['reauth', 'guardrail:approval.grant,'.ApprovalOperation::OWN_BOOKS_COMPLETE])->name('approve');
                            Route::post('{entity}/books/completeness/{month}/withdraw', [BookCompletenessController::class, 'takeBackTheWord'])->middleware('reauth')->name('withdraw');
                            Route::post('{entity}/books/expectations', [BookCompletenessController::class, 'expect'])->name('expectations.store');
                            Route::post('{entity}/books/expectations/{expectation}/end', [BookCompletenessController::class, 'expectNoLonger'])->name('expectations.end');
                            Route::post('{entity}/books/balances', [BookCompletenessController::class, 'showBalance'])->name('balances.store');
                            Route::post('{entity}/books/balances/{balance}/withdraw', [BookCompletenessController::class, 'takeBackBalance'])->name('balances.withdraw');
                            Route::post('{entity}/books/gaps', [BookCompletenessController::class, 'openGap'])->name('gaps.store');
                            Route::post('{entity}/books/gaps/{gap}/settle', [BookCompletenessController::class, 'settleGap'])->name('gaps.settle');
                            Route::post('{entity}/books/gaps/{gap}/accept', [BookCompletenessController::class, 'acceptGap'])->middleware('reauth')->name('gaps.accept');
                        });
                        Route::get('{entity}/books/{import}', [EntityBooksController::class, 'show'])->name('show');
                        // Read once and not kept, so it is looked at for malware on the way in. Every other file is
                        // held where it is kept until it was.
                        Route::post('{entity}/books', [EntityBooksController::class, 'store'])->middleware('scanned')->name('store');
                        Route::post('{entity}/books/{import}/close', [EntityBooksController::class, 'close'])->name('close');
                        Route::post('{entity}/books/{import}/withdraw', [EntityBooksController::class, 'withdraw'])->middleware('reauth')->name('withdraw');
                        Route::post('{entity}/books/entries', [EntityEntriesController::class, 'store'])->name('entries.store');
                        Route::put('{entity}/books/entries/{import}', [EntityEntriesController::class, 'update'])->name('entries.update');
                        Route::delete('{entity}/books/entries/{import}', [BookRecordsController::class, 'discard'])->name('entries.destroy');
                        Route::post('{entity}/books/entries/{import}/reverse', [EntityEntriesController::class, 'reverse'])->name('entries.reverse');
                        Route::post('{entity}/books/quiet-months', [EntityEntriesController::class, 'quiet'])->name('quiet-months.store');
                        Route::post('{entity}/books/{import}/hand-in', [BookRecordsController::class, 'handIn'])->name('hand-in');
                        Route::post('{entity}/books/{import}/review', [BookRecordsController::class, 'review'])->name('review');
                        Route::post('{entity}/books/{import}/return', [BookRecordsController::class, 'giveBack'])->name('return');
                        Route::post('{entity}/books/{import}/approve', [BookRecordsController::class, 'approve'])
                            ->middleware(['reauth', 'guardrail:approval.grant,'.ApprovalOperation::OWN_BOOKS_RECORD])->name('approve');
                        // Who may do what in them, and which accounts are closed to whom.
                        Route::middleware('reauth')->group(function (): void {
                            Route::post('{entity}/books/rights', [BookRightsController::class, 'give'])->name('rights.store');
                            Route::post('{entity}/books/rights/{grant}/revocation', [BookRightsController::class, 'takeBack'])->name('rights.revoke');
                            Route::post('{entity}/books/rule', [BookRightsController::class, 'rule'])->name('rule.store');
                            Route::post('{entity}/books/closed-accounts', [BookRightsController::class, 'mark'])->name('closed-accounts.store');
                        });
                    });
                    Route::get('{entity}/timeline', [EntityGovernanceController::class, 'timeline'])
                        ->whereNumber('entity')->name('timeline');
                    Route::get('{entity}/successions', [EntityGovernanceController::class, 'successions'])
                        ->whereNumber('entity')->name('successions.index');

                    /*
                    | §21's risk register. `legal.view` opens the register; the money inside it
                    | needs `legal.view_financial_exposure` and the words need
                    | `legal.view_sensitive_parties`, both applied in the presenter rather than at
                    | the route — because a reader without either still has a register to read, and
                    | a 403 here would tell them nothing they can act on.
                    |
                    | The exposure is its own route, not a block on the index: it answers a
                    | different question ("how much might this cost") under a different gate, and
                    | folding it into the list would make every list read compute every total.
                    */
                    Route::get('{entity}/risks', [LegalRiskController::class, 'index'])
                        ->whereNumber('entity')->name('risks.index');
                    Route::get('{entity}/risks/{risk}', [LegalRiskController::class, 'show'])
                        ->whereNumber('entity')->whereNumber('risk')->name('risks.show');
                    Route::get('{entity}/penalty-exposure', [LegalRiskController::class, 'exposure'])
                        ->whereNumber('entity')->name('penalty-exposure');
                    Route::get('{entity}/risk-heatmap', [LegalRiskController::class, 'heatmap'])
                        ->whereNumber('entity')->name('risk-heatmap');

                    /*
                    | R21.21's explainable projection. The one route in this module that composes
                    | two domains — the series comes from the register and the projecting from the
                    | forecast engine, and §2 lets neither module import the other — so the
                    | composition is the controller's, which is where it is allowed to be.
                    */
                    Route::get('{entity}/penalty-forecast', [LegalRiskController::class, 'forecast'])
                        ->whereNumber('entity')->name('penalty-forecast');

                    /*
                    | §21's case file. The same two gates as the register, applied in the
                    | presenter: the counterparty and the words need
                    | `legal.view_sensitive_parties`, and the penalty on every risk in the chain
                    | needs `legal.view_financial_exposure`. What is never gated is that a matter
                    | exists and must be answered by a date, which is what a compliance centre is
                    | for.
                    */
                    Route::get('{entity}/cases', [LegalCaseController::class, 'index'])
                        ->whereNumber('entity')->name('cases.index');
                    Route::get('{entity}/cases/{case}', [LegalCaseController::class, 'show'])
                        ->whereNumber('entity')->whereNumber('case')->name('cases.show');
                    Route::get('{entity}/cases/{case}/history', [LegalCaseController::class, 'history'])
                        ->whereNumber('entity')->whereNumber('case')->name('cases.history');

                    /*
                    | One risk's trail. Not behind `admin.view_audit_log`: that key opens every
                    | subject in the platform, and a compliance officer reading one risk's history
                    | should not need it. What makes this safe to serve on `legal.view` is that the
                    | acts writing the trail record the shape of each change and never its words,
                    | so there is nothing in it that either narrower grant gates.
                    */
                    Route::get('{entity}/risks/{risk}/history', [LegalRiskController::class, 'history'])
                        ->whereNumber('entity')->whereNumber('risk')->name('risks.history');

                    /*
                    | What approved penalty rules say a breach could cost. The rules are public law
                    | and open with the register; the figures are withheld in the presenter.
                    */
                    Route::get('{entity}/risks/{risk}/penalty-rules', [LegalPenaltyEstimateController::class, 'rules'])
                        ->whereNumber('entity')->whereNumber('risk')->name('risks.penalty-rules');
                    Route::get('{entity}/risks/{risk}/penalty-estimates', [LegalPenaltyEstimateController::class, 'index'])
                        ->whereNumber('entity')->whereNumber('risk')->name('risks.penalty-estimates');

                    // Every approved rule of the place: what a risk may name as the one it breaks.
                    Route::get('{entity}/risks/{risk}/rules', [LegalRiskRuleController::class, 'index'])
                        ->whereNumber('entity')->whereNumber('risk')->name('risks.rules');

                    /*
                    | §22's documents and §23's correspondence, read side.
                    |
                    | `legal.view` reaches the row; the words inside need
                    | `legal.view_sensitive_parties`, applied in the presenter rather than at the
                    | route, because a reader without it still has a filing cabinet to read and a
                    | 403 here would tell them nothing they can act on.
                    |
                    | The download is NOT a read of a field — it is the bytes — and it sits under
                    | `legal.manage_documents` with the writes below. R22.19 asks for retrieval to
                    | be an authenticated, permission-gated route, and the grant that opens the
                    | cabinet is not the grant that takes paper out of it.
                    */
                    Route::get('{entity}/documents', [LegalDocumentController::class, 'index'])
                        ->whereNumber('entity')->name('documents.index');
                    Route::get('{entity}/documents/{document}', [LegalDocumentController::class, 'show'])
                        ->whereNumber('entity')->whereNumber('document')->name('documents.show');

                    Route::get('{entity}/correspondence', [LegalCorrespondenceController::class, 'index'])
                        ->whereNumber('entity')->name('correspondence.index');
                    Route::get('{entity}/correspondence/{correspondence}', [LegalCorrespondenceController::class, 'show'])
                        ->whereNumber('entity')->whereNumber('correspondence')->name('correspondence.show');
                    Route::get('{entity}/correspondence/{correspondence}/drafts/{version}', [LegalReplyController::class, 'version'])
                        ->whereNumber('entity')->whereNumber('correspondence')->whereNumber('version')
                        ->name('correspondence.drafts.show');

                    // Templates of contracts and the drafts made from them. What a draft says costs
                    // `legal.view_sensitive_parties` besides, because it names the other side.
                    Route::prefix('{entity}/contract-texts')->name('contract-texts.')->whereNumber(['entity', 'text', 'version'])->group(function (): void {
                        Route::get('/', [LegalContractTextController::class, 'index'])->name('index');
                        Route::get('{text}', [LegalContractTextController::class, 'show'])->name('show');
                        Route::get('{text}/versions/{version}', [LegalContractTextController::class, 'version'])->name('versions.show');
                    });

                    /*
                    | §21's writes, and NOT inside the `legal.manage_entities` group below.
                    |
                    | Recording a risk costs `legal.manage_obligations`, the same key the
                    | obligations themselves cost: a risk is what an obligation's breach looks
                    | like, and splitting the two would mean a reader who may record a missed
                    | filing may not record the penalty it attracts. `legal.manage_entities` is a
                    | different authority — who the company IS — and a register of findings has no
                    | business behind it.
                    |
                    | A promotion sits on the same key rather than a higher one, deliberately. The
                    | registry refuses it without linked evidence and a named reviewer, and refuses
                    | it outright for a risk a model proposed — §33's line, which no permission
                    | overrides. What gates a promotion is the evidence, not the grant.
                    */
                    /*
                    | §21's case writes. `legal.manage_obligations`, like the risk register: a case
                    | is what a risk becomes when somebody else gets involved, and splitting the
                    | two would mean a reader who may record a violation may not record the
                    | objection to its penalty.
                    |
                    | Nothing here files anything with anybody. R21.19 keeps every act with an
                    | effect outside the platform behind `legal.approve_actions`, and no route on
                    | this controller has one: opening a case is this platform writing down that a
                    | matter exists, and lodging it with an authority happens outside.
                    */
                    Route::middleware('permission:legal.manage_obligations')
                        ->prefix('{entity}/cases')->name('cases.')
                        ->whereNumber('entity')
                        ->group(function (): void {
                            Route::post('/', [LegalCaseController::class, 'store'])->name('store');
                            Route::patch('{case}', [LegalCaseController::class, 'update'])
                                ->whereNumber('case')->name('update');
                            Route::post('{case}/corrections', [LegalCaseController::class, 'correct'])
                                ->whereNumber('case')->name('corrections');
                            Route::post('{case}/stage', [LegalCaseController::class, 'moveStage'])
                                ->whereNumber('case')->name('stage');
                            Route::post('{case}/risks', [LegalCaseController::class, 'linkRisk'])
                                ->whereNumber('case')->name('risks.store');
                            Route::post('{case}/contest', [LegalCaseController::class, 'contest'])
                                ->whereNumber('case')->name('contest');
                        });

                    Route::middleware('permission:legal.manage_obligations')
                        ->prefix('{entity}/risks')->name('risks.')
                        ->whereNumber('entity')
                        ->group(function (): void {
                            Route::post('/', [LegalRiskController::class, 'store'])->name('store');
                            Route::post('{risk}/corrections', [LegalRiskController::class, 'correct'])
                                ->whereNumber('risk')->name('corrections');
                            Route::post('{risk}/evidence', [LegalRiskController::class, 'attachEvidence'])
                                ->whereNumber('risk')->name('evidence.store');
                            Route::put('{risk}/rule', [LegalRiskRuleController::class, 'update'])
                                ->whereNumber('risk')->name('rule');
                            Route::post('{risk}/promotion', [LegalRiskController::class, 'promote'])
                                ->whereNumber('risk')->name('promotion');
                            Route::post('{risk}/remediation', [LegalRiskController::class, 'moveRemediation'])
                                ->whereNumber('risk')->name('remediation');

                            // Closing is asked for here and agreed to by somebody else, on the
                            // approvals routes. Neither of these two decides anything.
                            Route::post('{risk}/closure-approval', [LegalRiskClosureController::class, 'ask'])
                                ->whereNumber('risk')->name('closure-approval');
                            Route::post('{risk}/closure', [LegalRiskClosureController::class, 'close'])
                                ->whereNumber('risk')->name('closure');

                            // What an authority decided about its fine, what was paid of it and which
                            // tax it is on. All of it is amounts. What touches the register of a tax
                            // takes `tax.prepare_calculations` as well, which the controller asks.
                            Route::middleware('permission:legal.view_financial_exposure')->whereNumber('risk')->group(function (): void {
                                Route::get('{risk}/fine', [LegalRiskFineController::class, 'show'])->name('fine.show');
                                Route::post('{risk}/fine', [LegalRiskFineController::class, 'store'])->name('fine.store');
                                Route::post('{risk}/fine/payments', [LegalRiskFineController::class, 'pay'])->name('fine.payments.store');
                                Route::delete('{risk}/fine/payments/{cost}', [LegalRiskFineController::class, 'loosen'])->whereNumber('cost')->name('fine.payments.destroy');
                                Route::post('{risk}/fine/tax-register', [LegalRiskFineController::class, 'putOnItsTax'])->name('fine.tax-register');
                            });

                            // It answers with an amount, so it takes the grant for amounts as well.
                            Route::post('{risk}/penalty-estimates', [LegalPenaltyEstimateController::class, 'store'])
                                ->middleware('permission:legal.view_financial_exposure')
                                ->whereNumber('risk')->name('penalty-estimates.store');

                            /*
                            | R21.11's corrective actions, which are tasks on the shared board
                            | rather than a second work table. Opening one names who is doing it —
                            | the database refuses an unnamed one — and several may be live at
                            | once, which is the one kind of task for which that is true.
                            */
                            Route::post('{risk}/actions', [LegalRiskController::class, 'openAction'])
                                ->whereNumber('risk')->name('actions.store');
                            Route::post('{risk}/actions/{task}', [LegalRiskController::class, 'moveAction'])
                                ->whereNumber('risk')->whereNumber('task')->name('actions.move');
                        });

                    /*
                    | §22's writes and the download, on `legal.manage_documents` — the key whose
                    | catalogue entry names this work in as many words: "Upload, classify, version
                    | and retire legal documents, contracts, licences and obligation evidence."
                    |
                    | The grant is on the prefix, before `group()` — the only ordering that
                    | enforces anything — so it covers the download as well as the upload, which is
                    | what R22.19 and R23.20 both ask for. The existing attachment prefix records
                    | the same reasoning at routes/api.php's `attachments` group.
                    |
                    | There is no DELETE. A document is superseded or retired, never removed: the
                    | bytes go only through retention, which refuses while a hold is set, and a
                    | route that deleted one would be a route around the hold.
                    */
                    Route::middleware('permission:legal.manage_documents')
                        ->prefix('{entity}/documents')->name('documents.')
                        ->whereNumber('entity')
                        ->group(function (): void {
                            Route::post('/', [LegalDocumentController::class, 'store'])->name('store');
                            Route::patch('{document}', [LegalDocumentController::class, 'update'])
                                ->whereNumber('document')->name('update');
                            Route::get('{document}/download', [LegalDocumentController::class, 'download'])
                                ->whereNumber('document')->name('download');
                            Route::post('{document}/expiry-verification', [LegalDocumentController::class, 'verifyExpiry'])
                                ->whereNumber('document')->name('expiry-verification');
                            Route::post('{document}/retirement', [LegalDocumentController::class, 'retire'])
                                ->whereNumber('document')->name('retirement');

                            // A copy with passages taken out, as a paper of its own. Its words are the file.
                            Route::get('{document}/words', [RedactedCopyController::class, 'words'])
                                ->whereNumber('document')->name('words');
                            Route::post('{document}/redacted-copies', [RedactedCopyController::class, 'store'])
                                ->whereNumber('document')->name('redacted-copies.store');

                            // What was read out of it, and what a person says about that.
                            Route::post('{document}/readings', [LegalDocumentReadingController::class, 'again'])
                                ->whereNumber('document')->name('readings.store');
                            Route::post('{document}/values/{fact}/confirmation', [LegalDocumentReadingController::class, 'confirmValue'])
                                ->whereNumber('document')->whereNumber('fact')->name('values.confirm');
                            Route::post('{document}/values/{fact}/rejection', [LegalDocumentReadingController::class, 'rejectValue'])
                                ->whereNumber('document')->whereNumber('fact')->name('values.reject');
                            Route::post('{document}/clauses/{finding}/review', [LegalDocumentReadingController::class, 'reviewClause'])
                                ->whereNumber('document')->whereNumber('finding')->name('clauses.review');

                            Route::get('link-targets', [LegalDocumentLinkController::class, 'targets'])->name('link-targets');
                            Route::post('{document}/links', [LegalDocumentLinkController::class, 'store'])
                                ->whereNumber('document')->name('links.store');
                            Route::delete('{document}/links/{link}', [LegalDocumentLinkController::class, 'destroy'])
                                ->whereNumber('document')->whereNumber('link')->name('links.destroy');
                        });

                    // The grants screen files "retention and legal holds" under settings, so that is
                    // what they cost. Whoever may upload a contract is not, by that, the person who
                    // decides when the file may be destroyed, and that person types the password again.
                    Route::middleware(['permission:legal.manage_settings', 'reauth'])
                        ->prefix('{entity}/documents')->name('documents.')
                        ->whereNumber('entity')
                        ->group(function (): void {
                            Route::post('{document}/hold', [LegalDocumentController::class, 'hold'])
                                ->whereNumber('document')->name('hold');
                            Route::post('{document}/retention', [LegalDocumentController::class, 'retention'])
                                ->whereNumber('document')->name('retention');
                        });

                    // Turning a clause or an end date into a duty writes to the register of what the
                    // entity owes, and costs what every other write to it costs.
                    Route::middleware('permission:legal.manage_obligations')
                        ->prefix('{entity}/documents')->name('documents.')
                        ->whereNumber('entity')
                        ->group(function (): void {
                            Route::post('{document}/clauses/{finding}/obligation', [LegalDocumentReadingController::class, 'clauseObligation'])
                                ->whereNumber('document')->whereNumber('finding')->name('clauses.obligation');
                            Route::post('{document}/renewal-obligation', [LegalDocumentReadingController::class, 'renewalObligation'])
                                ->whereNumber('document')->name('renewal-obligation');
                            // What an entry of the register of contracts would begin with. Nothing is written.
                            Route::get('{document}/contract-entry', [ComplianceRegisterController::class, 'beginFromPaper'])
                                ->whereNumber('document')->name('contract-entry');
                        });

                    /*
                    | §23's writes, on the same key: a government letter is a legal document that
                    | happens to have arrived, and a reader who may file the licence may file the
                    | notice about it.
                    |
                    | What is NOT on this key is the approval. `requestApproval` raises a request
                    | and authorises nothing; deciding it costs `legal.approve_actions` and happens
                    | through the approvals surface, which is the separation §4 asks for — the
                    | person who prepares a reply is not, by holding this key, the person who lets
                    | it go out.
                    |
                    | There is no `send`. See the controller: nothing in this application transmits.
                    */
                    // Privileged papers, on the key that lets a person see one at all.
                    Route::middleware('permission:legal.view_privileged')->whereNumber('entity')->group(function (): void {
                        Route::get('{entity}/cases/{case}/privileged-documents', [LegalDocumentPrivilegeController::class, 'ofCase'])
                            ->whereNumber('case')->name('cases.privileged-documents');

                        Route::middleware('permission:legal.manage_documents')->group(function (): void {
                            Route::post('{entity}/documents/{document}/privilege', [LegalDocumentPrivilegeController::class, 'mark'])
                                ->whereNumber('document')->name('documents.privilege');
                            Route::post('{entity}/documents/{document}/privilege-lift', [LegalDocumentPrivilegeController::class, 'lift'])
                                ->whereNumber('document')->name('documents.privilege-lift');
                        });
                    });

                    Route::middleware('permission:legal.manage_documents')
                        ->prefix('{entity}/correspondence')->name('correspondence.')
                        ->whereNumber('entity')
                        ->group(function (): void {
                            Route::post('/', [LegalCorrespondenceController::class, 'store'])->name('store');
                            Route::patch('{correspondence}', [LegalCorrespondenceController::class, 'update'])
                                ->whereNumber('correspondence')->name('update');

                            // The answer: opened, written version by version, and started again as a
                            // new one once it has been approved.
                            Route::post('{correspondence}/reply', [LegalReplyController::class, 'store'])
                                ->whereNumber('correspondence')->name('reply');
                            Route::post('{correspondence}/drafts', [LegalReplyController::class, 'save'])
                                ->whereNumber('correspondence')->name('drafts.store');
                            Route::get('{correspondence}/sources', [LegalReplyController::class, 'sources'])
                                ->whereNumber('correspondence')->name('sources');
                            Route::post('{correspondence}/revision', [LegalReplyController::class, 'revise'])
                                ->whereNumber('correspondence')->name('revision');

                            // What the authority asked to be sent with it.
                            Route::post('{correspondence}/requirements', [LegalCorrespondenceWorkController::class, 'addItem'])
                                ->whereNumber('correspondence')->name('requirements.store');
                            Route::patch('{correspondence}/requirements/{requirement}', [LegalCorrespondenceWorkController::class, 'decideItem'])
                                ->whereNumber('correspondence')->whereNumber('requirement')->name('requirements.update');
                            Route::delete('{correspondence}/requirements/{requirement}', [LegalCorrespondenceWorkController::class, 'removeItem'])
                                ->whereNumber('correspondence')->whereNumber('requirement')->name('requirements.destroy');

                            // One paper of this letter's file. The same grant as the register's own
                            // download, and the same checks when it is served.
                            Route::get('{correspondence}/evidence/{document}/download', [LegalCorrespondenceController::class, 'evidence'])
                                ->whereNumber('correspondence')->whereNumber('document')->name('evidence.download');

                            Route::post('{correspondence}/approval-request', [LegalCorrespondenceController::class, 'requestApproval'])
                                ->whereNumber('correspondence')->name('approval-request');
                            Route::post('{correspondence}/state', [LegalCorrespondenceController::class, 'transition'])
                                ->whereNumber('correspondence')->middleware('guardrail:draft.finalise,correspondence')->name('state');
                            Route::post('{correspondence}/extraction-review', [LegalCorrespondenceController::class, 'review'])
                                ->whereNumber('correspondence')->name('extraction-review');
                        });

                    // Writing a contract. There is no `send` and no `sign`: approved words are taken outside
                    // by a person, and the contract that comes back signed is a paper of its own.
                    Route::middleware('permission:legal.manage_documents')
                        ->prefix('{entity}/contract-texts')->name('contract-texts.')->whereNumber(['entity', 'text'])
                        ->group(function (): void {
                            Route::post('/', [LegalContractTextController::class, 'store'])->middleware('offer.once')->name('store');
                            Route::post('{text}/versions', [LegalContractTextController::class, 'save'])->name('versions.store');
                            Route::post('{text}/places', [LegalContractTextController::class, 'fill'])->name('places');
                            // A model is asked, so it is a use of the assistant as well, and is paid for by whoever asks.
                            Route::post('{text}/wording', [LegalContractTextController::class, 'word'])
                                ->middleware('permission:ai.use')->name('wording');
                            Route::post('{text}/wording-accepted', [LegalContractTextController::class, 'takeOver'])->name('wording-accepted');
                            Route::post('{text}/paper', [LegalContractTextController::class, 'paper'])->name('paper');
                            Route::post('{text}/approval-request', [LegalContractTextController::class, 'requestApproval'])->name('approval-request');
                            Route::post('{text}/ending', [LegalContractTextController::class, 'end'])->name('ending');
                        });

                    // Work given out about a letter goes on the shared board, so it costs what every
                    // task on that board costs.
                    Route::middleware('permission:legal.manage_obligations')
                        ->prefix('{entity}/correspondence/{correspondence}')->name('correspondence.')
                        ->whereNumber('entity')->whereNumber('correspondence')
                        ->group(function (): void {
                            Route::post('tasks', [LegalCorrespondenceWorkController::class, 'openTask'])->name('tasks.store');
                        });

                    // Facts, duties and evidence from a file somebody saved. The file joins the company's papers,
                    // so bringing one in costs what filing a paper costs besides what its rows cost.
                    Route::whereNumber('entity')->middleware('permission:legal.manage_documents')->group(function (): void {
                        Route::middleware(['permission:legal.manage_entities', 'scanned'])->prefix('{entity}/facts/from-file')->name('facts.from-file.')->group(function (): void {
                            Route::get('/', [EntityIntakeController::class, 'facts'])->name('show');
                            Route::post('look', [EntityIntakeController::class, 'lookAtFacts'])->name('look');
                            Route::post('/', [EntityIntakeController::class, 'takeFacts'])->name('store');
                        });
                        Route::middleware(['permission:legal.manage_obligations', 'scanned'])->prefix('{entity}/evidence/from-file')->name('evidence.from-file.')->group(function (): void {
                            Route::get('/', [EntityIntakeController::class, 'evidence'])->name('show');
                            Route::post('look', [EntityIntakeController::class, 'lookAtEvidence'])->name('look');
                            Route::post('/', [EntityIntakeController::class, 'takeEvidence'])->name('store');
                        });
                        Route::middleware(['permission:legal.manage_obligations', 'scanned'])->prefix('{entity}/obligations/from-file')->name('obligations.from-file.')->group(function (): void {
                            Route::get('/', [EntityIntakeController::class, 'duties'])->name('show');
                            Route::post('look', [EntityIntakeController::class, 'lookAtDuties'])->name('look');
                            Route::post('/', [EntityIntakeController::class, 'takeDuties'])->name('store');
                        });
                    });

                    // A registration with a tax authority is kept by whoever manages those, and a licence by
                    // whoever keeps the company's file. Which of the two one is, only the controller knows.
                    Route::middleware('permission:legal.manage_entities|tax.manage_registrations')->whereNumber(['entity', 'registration'])->group(function (): void {
                        Route::post('{entity}/registrations', [EntityRegistrationController::class, 'store'])->name('registrations.store');
                        Route::patch('{entity}/registrations/{registration}', [EntityRegistrationController::class, 'update'])->name('registrations.update');
                        Route::post('{entity}/registrations/{registration}/verify', [EntityRegistrationController::class, 'verify'])->name('registrations.verify');
                    });

                    Route::middleware('permission:legal.manage_entities')->group(function (): void {
                        Route::post('/', [LegalEntityController::class, 'store'])->name('store');
                        Route::patch('{entity}', [LegalEntityController::class, 'update'])
                            ->whereNumber('entity')->name('update');

                        // Nothing under these is edited or deleted. A fact is followed, corrected,
                        // ended or taken back; a place closes.
                        Route::whereNumber(['entity', 'fact', 'place'])->group(function (): void {
                            Route::post('{entity}/facts', [EntityFactController::class, 'store'])->name('facts.store');
                            Route::post('{entity}/facts/{fact}/end', [EntityFactController::class, 'end'])->name('facts.end');
                            Route::post('{entity}/facts/{fact}/withdraw', [EntityFactController::class, 'withdraw'])->name('facts.withdraw');
                            Route::post('{entity}/facts/{fact}/verify', [EntityFactController::class, 'verify'])->name('facts.verify');

                            Route::post('{entity}/establishments', [EntityPlaceController::class, 'store'])->name('establishments.store');
                            Route::patch('{entity}/establishments/{place}', [EntityPlaceController::class, 'update'])->name('establishments.update');
                            Route::post('{entity}/establishments/{place}/close', [EntityPlaceController::class, 'close'])->name('establishments.close');
                            Route::post('{entity}/establishments/{place}/verify', [EntityPlaceController::class, 'verify'])->name('establishments.verify');

                            // Whoever moves somebody's shares has to be able to see whose they are.
                            // Without it, a refusal for asking too much would be a way to find out
                            // how much somebody holds.
                            Route::post('{entity}/ownership/transfers', [EntityGovernanceController::class, 'transfer'])
                                ->middleware('permission:legal.view_sensitive_parties')->name('ownership.transfer');
                        });

                        // Links between a decision and what came of it, and between one company and
                        // the one that followed it. No row at either end changes.
                        Route::whereNumber(['entity', 'act', 'succession'])->group(function (): void {
                            Route::post('{entity}/governance-acts/{act}/outcome', [EntityGovernanceController::class, 'outcome'])->name('governance-acts.outcome');
                            Route::post('{entity}/successions', [EntityGovernanceController::class, 'succeed'])->name('successions.store');
                            Route::post('{entity}/successions/{succession}/withdraw', [EntityGovernanceController::class, 'withdrawSuccession'])->name('successions.withdraw');
                        });

                        // What an owner was paid of a dividend, written down once it was paid. Neither of
                        // these pays anybody. Whoever writes it down has to be able to see whose it is.
                        Route::whereNumber(['entity', 'act', 'payment'])->middleware('permission:legal.view_sensitive_parties')->group(function (): void {
                            Route::post('{entity}/governance-acts/{act}/dividend-payments', [DividendPaymentController::class, 'store'])->name('dividend-payments.store');
                            Route::post('{entity}/governance-acts/{act}/dividend-payments/{payment}/withdraw', [DividendPaymentController::class, 'withdraw'])->name('dividend-payments.withdraw');
                        });

                        Route::patch('{entity}/onboarding', [EntityOnboardingController::class, 'say'])
                            ->whereNumber('entity')->name('onboarding.say');
                        Route::post('{entity}/onboarding/finish', [EntityOnboardingController::class, 'finish'])
                            ->whereNumber('entity')->name('onboarding.finish');

                        // Forming a company and closing one. The steps are work and prove nothing by
                        // themselves; `promotion` is refused until the registrar's paper is on file.
                        Route::whereNumber(['entity', 'case', 'stage', 'opening'])->name('lifecycle.')->group(function (): void {
                            Route::post('{entity}/lifecycle/cases', [EntityLifecycleController::class, 'store'])->name('store');
                            Route::post('{entity}/lifecycle/cases/{case}/give-up', [EntityLifecycleController::class, 'giveUp'])->name('give-up');
                            Route::patch('{entity}/lifecycle/stages/{stage}', [EntityLifecycleController::class, 'assign'])->name('assign');
                            Route::post('{entity}/lifecycle/stages/{stage}/outcome', [EntityLifecycleController::class, 'settle'])->name('settle');
                            Route::post('{entity}/promotion', [EntityLifecycleController::class, 'promote'])->name('promote');

                            // Which bank it is and what it said are hidden from whoever may not see
                            // parties. Nobody answers or changes a request they cannot read.
                            Route::middleware('permission:legal.view_sensitive_parties')->group(function (): void {
                                Route::post('{entity}/bank-openings', [EntityLifecycleController::class, 'askBank'])->name('bank-openings.store');
                                Route::patch('{entity}/bank-openings/{opening}', [EntityLifecycleController::class, 'changeRequest'])->name('bank-openings.update');
                                Route::post('{entity}/bank-openings/{opening}/answer', [EntityLifecycleController::class, 'answer'])->name('bank-openings.answer');
                            });
                        });

                        /*
                        | §18's register, as M5e builds it. Every write goes through
                        | `GovernanceRegistry`, which is the only writer of the two tables.
                        |
                        | The nouns ask and the verbs act — `recording` raises the approval and
                        | `record` spends it, the `activation`/`activate` pattern M5c settled on.
                        | Asking costs `legal.manage_entities`, because asking is cheap and the
                        | answer is somebody else's; the operations' own permissions are what
                        | deciding costs.
                        |
                        | `reauth` sits on exactly two of them, and the line is where §18 draws it:
                        | writing or retracting the PROOF an authority acted. That is the single row
                        | that lets this platform's record say a company legally exists or has been
                        | dissolved. A recorded act does not, by §18's own sentence, so recording one
                        | does not take a password — and an approval plus a second person is in any
                        | case stronger than a password typed again.
                        */
                        Route::prefix('{entity}/governance-acts')->name('governance-acts.')
                            ->whereNumber('entity')
                            ->group(function (): void {
                                Route::post('/', [GovernanceActController::class, 'store'])->name('store');
                                Route::patch('{act}', [GovernanceActController::class, 'update'])
                                    ->whereNumber('act')->name('update');
                                Route::delete('{act}', [GovernanceActController::class, 'destroy'])
                                    ->whereNumber('act')->name('destroy');

                                Route::post('{act}/recording', [GovernanceActController::class, 'requestRecording'])
                                    ->whereNumber('act')->name('recording');
                                // Writes who owns, directs and signs for the legal person. The
                                // approval it uses was given with a password, and so is this.
                                Route::post('{act}/record', [GovernanceActController::class, 'record'])
                                    ->whereNumber('act')->middleware('reauth')->name('record');

                                Route::post('{act}/withdrawal', [GovernanceActController::class, 'requestWithdrawal'])
                                    ->whereNumber('act')->name('withdrawal');
                                Route::post('{act}/withdraw', [GovernanceActController::class, 'withdraw'])
                                    ->whereNumber('act')->middleware('reauth')->name('withdraw');

                                Route::post('{act}/supersession', [GovernanceActController::class, 'supersede'])
                                    ->whereNumber('act')->name('supersede');

                                Route::post('{act}/registrations/attestation', [GovernanceActController::class, 'requestAttestation'])
                                    ->whereNumber('act')->name('registrations.attestation');

                                // The two that need `legal.approve_actions` and a password: this is
                                // the claim that an authority acted.
                                Route::middleware(['permission:legal.approve_actions', 'reauth'])->group(function (): void {
                                    Route::post('{act}/registrations/attest', [GovernanceActController::class, 'attest'])
                                        ->whereNumber('act')->name('registrations.attest');
                                    Route::post('{act}/registrations/{registration}/withdraw', [GovernanceActController::class, 'withdrawProof'])
                                        ->whereNumber('act')->whereNumber('registration')
                                        ->name('registrations.withdraw');
                                });

                                Route::post('{act}/registrations/{registration}/withdrawal', [GovernanceActController::class, 'requestProofWithdrawal'])
                                    ->whereNumber('act')->whereNumber('registration')
                                    ->middleware('permission:legal.approve_actions')
                                    ->name('registrations.withdrawal');
                            });

                        // Linking changes what evidence this entity may draw on, and through the
                        // derived grant it changes who reaches the entity. Both sides of a link are
                        // re-checked in the directory; `reauth` is the other half of SEC-03.
                        Route::middleware('reauth')->group(function (): void {
                            Route::post('{entity}/companies', [LegalEntityController::class, 'proposeLink'])
                                ->whereNumber('entity')->name('companies.propose');
                            Route::post('{entity}/companies/{link}/verify', [LegalEntityController::class, 'verifyLink'])
                                ->whereNumber('entity')->whereNumber('link')->name('companies.verify');
                            Route::delete('{entity}/companies/{link}', [LegalEntityController::class, 'unlink'])
                                ->whereNumber('entity')->whereNumber('link')->name('companies.unlink');
                        });
                    });
                });

                /*
                | §8's source registry. Public legal knowledge, so there is no company scope here
                | and every reader with `legal.view` sees every source — which is correct for a
                | published law and is the reason nothing private may enter these two tables.
                |
                | Three different authorities, because three different things are being decided:
                |
                |   `legal.manage_jurisdictions`  describe where a law is published, and record the
                |                                words. Nothing is in force.
                |   `legal.approve_rules`        put a version in force, or refuse it, or withdraw
                |                                one. Everything statutory downstream is computed
                |                                from what this decides, which is why §8 asks for an
                |                                approval and not a permission alone.
                |   `legal.manage_settings`      let this platform read the source over the network.
                |                                §8: "a separately authorized, allowlisted read-only
                |                                fetch mechanism". Describing where a law lives is
                |                                not a decision to go there.
                */
                /*
                 * §6's Country Builder, as far as M1 takes it.
                 *
                 * Reading is public legal knowledge, so `legal.view` is enough. Changing a
                 * jurisdiction or an authority costs `legal.manage_jurisdictions` — that permission's
                 * own description is "the Country Builder: jurisdictions, authorities, entity forms,
                 * tax types and draft rule packs. Public legal knowledge, no company facts."
                 *
                 * No `reauth` on any of them, deliberately. Re-authentication in this codebase guards
                 * two things: an access change, and an act whose consequence leaves the building. A
                 * jurisdiction is neither — it names a place, grants nobody anything, and §29 says in
                 * as many words that a "jurisdiction filter is not an authorization grant". The acts
                 * that *are* guarded are the ones that put a text or a rule in force, and they live
                 * under `sources` and, from M2, under the packs.
                 */
                // Every authority with the place it belongs to: what a form that files a letter or a
                // document chooses from.
                Route::get('authorities', [JurisdictionController::class, 'authorities'])->name('authorities.index');

                Route::prefix('jurisdictions')->name('jurisdictions.')->group(function (): void {
                    Route::get('/', [JurisdictionController::class, 'index'])->name('index');
                    // Every place at once with what is held of its law, for the tree.
                    Route::get('coverage', [PlaceCoverageController::class, 'index'])->name('coverage.index');
                    Route::get('{jurisdiction}', [JurisdictionController::class, 'show'])
                        ->whereNumber('jurisdiction')->name('show');
                    Route::get('{jurisdiction}/forms-of-company', FormsOfCompanyController::class)
                        ->whereNumber('jurisdiction')->name('forms-of-company');
                    Route::get('{jurisdiction}/rule-research', [RuleResearchController::class, 'index'])
                        ->whereNumber('jurisdiction')->name('rule-research.index');
                    Route::get('{jurisdiction}/rule-research/{run}', [RuleResearchController::class, 'show'])
                        ->whereNumber('jurisdiction')->whereNumber('run')->name('rule-research.show');
                    // The drafts of one reading beside the rules that are approved today.
                    Route::get('{jurisdiction}/rule-research/{run}/comparison', [RuleResearchController::class, 'compare'])
                        ->whereNumber('jurisdiction')->whereNumber('run')->name('rule-research.compare');
                    // The sites of its public bodies, walked for texts nobody entered.
                    Route::get('{jurisdiction}/discoveries', [LawDiscoveryController::class, 'index'])
                        ->whereNumber('jurisdiction')->name('discoveries.index');
                    Route::get('{jurisdiction}/discoveries/{discovery}', [LawDiscoveryController::class, 'show'])
                        ->whereNumber('jurisdiction')->whereNumber('discovery')->name('discoveries.show');
                    // Where its law is published: what the web was searched for, and what turned up.
                    Route::get('{jurisdiction}/source-searches', [SourceSearchController::class, 'index'])
                        ->whereNumber('jurisdiction')->name('source-searches.index');
                    Route::get('{jurisdiction}/source-searches/{search}', [SourceSearchController::class, 'show'])
                        ->whereNumber('jurisdiction')->whereNumber('search')->name('source-searches.show');

                    Route::middleware('permission:legal.manage_jurisdictions')->group(function (): void {
                        Route::post('/', [JurisdictionController::class, 'store'])->name('store');
                        // The places the owner named to begin with, with empty packs.
                        Route::post('first-places', [PlaceCoverageController::class, 'addFirst'])->name('first-places');
                        Route::patch('{jurisdiction}', [JurisdictionController::class, 'update'])
                            ->whereNumber('jurisdiction')->name('update');
                        Route::delete('{jurisdiction}', [JurisdictionController::class, 'destroy'])
                            ->whereNumber('jurisdiction')->name('destroy');

                        // A model drafts the rules of one subject from the official texts held for the place.
                        // It is a use of the assistant as well, and is paid for by whoever asks.
                        Route::post('{jurisdiction}/rule-research', [RuleResearchController::class, 'store'])
                            ->whereNumber('jurisdiction')->middleware('permission:ai.use')->name('rule-research.store');

                        // A walk costs nothing and leaves only what somebody has to take up.
                        Route::post('{jurisdiction}/discoveries', [LawDiscoveryController::class, 'store'])
                            ->whereNumber('jurisdiction')->name('discoveries.store');

                        // The same for looking on the web for where the law of the place is published. What turns
                        // up is proposed, and is put aside here or entered as a source or an authority below.
                        Route::post('{jurisdiction}/source-searches', [SourceSearchController::class, 'store'])
                            ->whereNumber('jurisdiction')->middleware('permission:ai.use')->name('source-searches.store');
                        Route::put('{jurisdiction}/source-searches/{search}/finds/{find}', [SourceSearchController::class, 'decide'])
                            ->whereNumber('jurisdiction')->whereNumber('search')->whereNumber('find')->name('source-searches.finds.decide');

                        // What somebody found out about a place on one of the advisor's subjects.
                        Route::put('{jurisdiction}/research/{subject}', [ExpansionResearchController::class, 'record'])
                            ->whereNumber('jurisdiction')->name('research.record');

                        Route::post('{jurisdiction}/authorities', [JurisdictionController::class, 'storeAuthority'])
                            ->whereNumber('jurisdiction')->name('authorities.store');
                        Route::patch('{jurisdiction}/authorities/{authority}', [JurisdictionController::class, 'updateAuthority'])
                            ->whereNumber('jurisdiction')->whereNumber('authority')->name('authorities.update');
                        Route::delete('{jurisdiction}/authorities/{authority}', [JurisdictionController::class, 'destroyAuthority'])
                            ->whereNumber('jurisdiction')->whereNumber('authority')->name('authorities.destroy');
                    });
                });

                Route::prefix('sources')->name('sources.')->group(function (): void {
                    Route::get('/', [LegalSourceController::class, 'index'])->name('index');
                    Route::get('{source}', [LegalSourceController::class, 'show'])
                        ->whereNumber('source')->name('show');

                    // Shows what the change detector compares, so a reviewer told "this is an
                    // amendment" can see why. Reads nothing and writes nothing.
                    Route::post('normalise', [LegalSourceController::class, 'normalise'])->name('normalise');

                    /*
                     * §8's monitoring, read-side. The five columns on a source say how it is now;
                     * these say what happened — every look taken, what came back, and whether the
                     * text differed from the version in force.
                     *
                     * `pending-changes` is the review queue: differences nobody has read yet, across
                     * every source. It sits before `{source}` and cannot be shadowed by it, because
                     * `{source}` is `whereNumber`.
                     *
                     * `legal.view`, like the rest of the registry: what a public gazette served, and
                     * when, is public knowledge about a country.
                     */
                    Route::get('pending-changes', [LegalSourceController::class, 'pendingChanges'])
                        ->name('pending-changes');
                    Route::get('{source}/checks', [LegalSourceController::class, 'checks'])
                        ->whereNumber('source')->name('checks');

                    // The copies held, how each one came, and the words of one of them.
                    Route::get('{source}/texts', [SourceTextController::class, 'index'])
                        ->whereNumber('source')->name('texts.index');
                    Route::get('{source}/texts/{text}', [SourceTextController::class, 'show'])
                        ->whereNumber('source')->whereNumber('text')->name('texts.show');

                    // Texts a person has to bring, and what is on record country by country.
                    Route::get('requests', [SourceTextController::class, 'requests'])->name('requests');
                    Route::get('coverage', [SourceTextController::class, 'coverage'])->name('coverage');
                    // Rules in force whose text nobody has compared with the original, text by text.
                    Route::get('uncompared', [TextComparisonController::class, 'index'])->name('uncompared');

                    Route::middleware('permission:legal.manage_jurisdictions')->group(function (): void {
                        Route::post('/', [LegalSourceController::class, 'store'])->name('store');
                        Route::patch('{source}', [LegalSourceController::class, 'update'])
                            ->whereNumber('source')->name('update');
                        Route::post('{source}/versions', [LegalSourceController::class, 'storeVersion'])
                            ->whereNumber('source')->name('versions.store');
                        // Read it now and not at its hour. The leave to read it is given further down, and
                        // this asks for nothing that leave does not cover.
                        Route::post('{source}/readings', [SourceReadingController::class, 'store'])
                            ->whereNumber('source')->name('readings.store');
                        // A text held beside the original, and how it came out. It decides nothing: a rule
                        // may enter into force on the text afterwards, with its own approval.
                        Route::post('{source}/versions/{version}/comparisons', [TextComparisonController::class, 'store'])
                            ->whereNumber('source')->whereNumber('version')->name('versions.comparisons.store');
                        Route::post('{source}/texts', [SourceTextController::class, 'store'])
                            ->whereNumber('source')->name('texts.store');
                        Route::put('{source}/reader', [LegalSourceController::class, 'nameReader'])
                            ->whereNumber('source')->name('reader');

                        // Acknowledging a detected difference. The curator's permission and not
                        // `legal.approve_rules`, because it puts no text in force: it records that
                        // somebody read the alert, so the queue above empties. Deciding the
                        // difference IS an amendment goes through `versions.accept`, which costs the
                        // approval and the password again.
                        Route::post('{source}/checks/{check}/reviewed', [LegalSourceController::class, 'markChangeReviewed'])
                            ->whereNumber('source')->whereNumber('check')->name('checks.reviewed');
                    });

                    Route::middleware('permission:legal.approve_rules')->group(function (): void {
                        // Signing for everything on record for one country. Asked for by anybody who
                        // may approve; given only by somebody who states what qualifies them.
                        Route::post('coverage/{jurisdiction}/certification', [SourceTextController::class, 'requestCertification'])
                            ->whereNumber('jurisdiction')->name('coverage.certification');
                        Route::middleware('reauth')->post('coverage/{jurisdiction}/certify', [SourceTextController::class, 'certify'])
                            ->whereNumber('jurisdiction')->name('coverage.certify');

                        Route::post('{source}/review', [LegalSourceController::class, 'review'])
                            ->whereNumber('source')->name('review');
                        Route::post('{source}/versions/{version}/acceptance', [LegalSourceController::class, 'requestAcceptance'])
                            ->whereNumber('source')->whereNumber('version')->name('versions.acceptance');
                        Route::post('{source}/versions/{version}/reject', [LegalSourceController::class, 'rejectVersion'])
                            ->whereNumber('source')->whereNumber('version')->name('versions.reject');

                        // Putting words in force, and taking them out of force, are the two acts a
                        // stolen token must not be enough for: every statutory figure downstream is
                        // computed from them.
                        Route::middleware('reauth')->group(function (): void {
                            Route::post('{source}/versions/{version}/accept', [LegalSourceController::class, 'accept'])
                                ->whereNumber('source')->whereNumber('version')->name('versions.accept');
                            Route::post('{source}/versions/{version}/withdraw', [LegalSourceController::class, 'withdrawVersion'])
                                ->whereNumber('source')->whereNumber('version')->name('versions.withdraw');
                        });
                    });

                    // Its own permission and its own re-authentication: this is the moment the
                    // platform is allowed onto somebody else's network.
                    Route::middleware(['permission:legal.manage_settings', 'reauth'])->group(function (): void {
                        Route::put('{source}/fetch-permission', [LegalSourceController::class, 'fetchPermission'])
                            ->whereNumber('source')->name('fetch-permission');
                    });
                });

                /*
                 * Differences found in official texts, and what a person decided about each.
                 *
                 *   `legal.view`                   read them, with the comparison and whom they concern.
                 *   `legal.manage_jurisdictions`   say what kind of change it is, record the new text,
                 *                                  propose what to do about it.
                 *   `legal.approve_rules`          decide. A recent sign-in too, because the decision
                 *                                  is what a later rule is defended with.
                 *
                 * Nothing here changes a rule: that is done on the rule, with its own approval.
                 */
                Route::prefix('changes')->name('changes.')->group(function (): void {
                    Route::get('/', [SourceChangeController::class, 'index'])->name('index');
                    Route::get('forthcoming', [SourceChangeController::class, 'forthcoming'])->name('forthcoming');
                    Route::get('{change}', [SourceChangeController::class, 'show'])
                        ->whereNumber('change')->name('show');
                    Route::get('{change}/impact', [SourceChangeController::class, 'impact'])
                        ->whereNumber('change')->name('impact');

                    Route::middleware('permission:legal.manage_jurisdictions')->group(function (): void {
                        Route::patch('{change}', [SourceChangeController::class, 'update'])
                            ->whereNumber('change')->name('update');
                        Route::post('{change}/version', [SourceChangeController::class, 'recordVersion'])
                            ->whereNumber('change')->name('version');
                        Route::post('{change}/recommendations', [SourceChangeController::class, 'recommend'])
                            ->whereNumber('change')->name('recommendations.store');
                        Route::post('{change}/decision', [SourceChangeController::class, 'requestDecision'])
                            ->whereNumber('change')->name('decision');
                    });

                    Route::middleware('permission:legal.approve_rules')->group(function (): void {
                        Route::post('{change}/recommendations/{recommendation}/accept', [SourceChangeController::class, 'acceptRecommendation'])
                            ->whereNumber('change')->whereNumber('recommendation')->name('recommendations.accept');
                        Route::post('{change}/recommendations/{recommendation}/reject', [SourceChangeController::class, 'rejectRecommendation'])
                            ->whereNumber('change')->whereNumber('recommendation')->name('recommendations.reject');

                        Route::middleware('reauth')->group(function (): void {
                            Route::post('{change}/accept', [SourceChangeController::class, 'accept'])
                                ->whereNumber('change')->name('accept');
                            Route::post('{change}/refuse', [SourceChangeController::class, 'refuse'])
                                ->whereNumber('change')->name('refuse');
                        });
                    });
                });

                // Which rule spoke on a day, as this platform knew it then, and where two disagree.
                Route::get('rules/in-force', [RuleStandingController::class, 'inForce'])->name('rules.in-force');
                Route::get('rules/conflicts', [RuleStandingController::class, 'conflicts'])->name('rules.conflicts');

                /*
                 * The passes over each entity, and what was settled under a rule that has moved since.
                 * Both are read through the entity, so another entity's are not there.
                 */
                Route::get('monitoring/runs', [MonitoringRunController::class, 'index'])->name('monitoring.runs');
                Route::get('monitoring/subjects', [MonitoringRunController::class, 'subjects'])->name('monitoring.subjects');
                Route::get('restatements', [MonitoringRunController::class, 'restatements'])->name('restatements.index');
                Route::middleware('permission:legal.approve_actions')
                    ->post('restatements/{restatement}/answer', [MonitoringRunController::class, 'answer'])
                    ->whereNumber('restatement')->name('restatements.answer');

                /*
                 * How this business runs the centre: which decisions take two people, how often each
                 * subject is looked at, and whether a look may spend money. A recent sign-in to change
                 * any of it, because each one loosens or tightens something somebody else relies on.
                 */
                Route::middleware('permission:legal.manage_settings')->group(function (): void {
                    Route::get('settings', [LegalSettingsController::class, 'show'])->name('settings.show');
                    Route::middleware('reauth')->patch('settings', [LegalSettingsController::class, 'update'])->name('settings.update');

                    // Turning a part of the centre off or on, for everybody, a place or one company.
                    Route::middleware('reauth')->put('modules/{module}', [LegalModuleController::class, 'update'])->name('modules.update');
                    // What stays owed where a tax register is turned off, read before that is decided.
                    Route::middleware(['permission:legal.view_financial_exposure', 'permission:tax.view_exposure'])
                        ->get('modules/{module}/stays', [LegalModuleController::class, 'stays'])->name('modules.stays');
                });

                /*
                 * §6's compliance packs and §7's rules — what this platform actually holds about a
                 * country's law, and the statements a statutory figure is computed from.
                 *
                 * The same three authorities as the sources, for the same reason:
                 *
                 *   `legal.view`                   read the packs, the rules and the grammar. Public
                 *                                  legal knowledge; nothing here is a company fact.
                 *   `legal.manage_jurisdictions`   write a draft: create a pack, record a version,
                 *                                  write a rule, cite a text, move it through review.
                 *                                  Nothing is in force, and nothing is shown to a
                 *                                  reader as law.
                 *   `legal.approve_rules`          publish a pack or put a rule in force, and take
                 *                                  either back out. Every statutory figure downstream
                 *                                  is computed from what this decides.
                 *
                 * `reauth` sits on exactly four routes, and the test of which is not how destructive
                 * they are but whether their consequence leaves the building. Publishing a pack and
                 * activating a rule are the moments a figure starts being shown to somebody as the
                 * law; withdrawing either is the moment it stops. A stolen token must not be enough
                 * for any of the four. Recording a draft is not one of them: a draft is a note.
                 */
                Route::prefix('packs')->name('packs.')->group(function (): void {
                    Route::get('/', [CountryPackController::class, 'index'])->name('index');
                    // What is being prepared and what each of it waits for.
                    Route::get('in-hand', [PackVersionController::class, 'waiting'])->name('in-hand');
                    Route::get('{pack}', [CountryPackController::class, 'show'])
                        ->whereNumber('pack')->name('show');
                    Route::get('{pack}/versions/{version}', [PackVersionController::class, 'show'])
                        ->whereNumber('pack')->whereNumber('version')->name('versions.show');
                    // What publishing it would change for companies the reader names. Kept nowhere.
                    Route::get('{pack}/versions/{version}/impact', [PackVersionController::class, 'impact'])
                        ->whereNumber('pack')->whereNumber('version')->name('versions.impact');
                    // The pack as a file. The law of a place is about no company, which is as far as a
                    // policy reaches, so there is nothing here for a guardrail to hold.
                    Route::get('{pack}/versions/{version}/file', [PackVersionController::class, 'file'])
                        ->middleware(['permission:reports.export', 'throttle:exports'])
                        ->whereNumber('pack')->whereNumber('version')->name('versions.file');

                    Route::middleware('permission:legal.manage_jurisdictions')->group(function (): void {
                        Route::post('/', [CountryPackController::class, 'store'])->name('store');
                        Route::patch('{pack}', [CountryPackController::class, 'update'])
                            ->whereNumber('pack')->name('update');
                        Route::post('{pack}/versions', [CountryPackController::class, 'storeVersion'])
                            ->whereNumber('pack')->name('versions.store');
                        Route::patch('{pack}/versions/{version}', [PackVersionController::class, 'update'])
                            ->whereNumber('pack')->whereNumber('version')->name('versions.update');
                        Route::post('{pack}/versions/{version}/status', [CountryPackController::class, 'markVersion'])
                            ->whereNumber('pack')->whereNumber('version')->name('versions.status');
                        // Trying a version out, which publishing it asks for, and starting the next one
                        // from it.
                        Route::post('{pack}/versions/{version}/dry-run', [PackVersionController::class, 'dryRun'])
                            ->whereNumber('pack')->whereNumber('version')->name('versions.dry-run');
                        Route::post('{pack}/versions/{version}/next', [PackVersionController::class, 'next'])
                            ->whereNumber('pack')->whereNumber('version')->name('versions.next');
                        // A file from another installation: looked at first, and only ever a draft.
                        Route::post('import/preview', [PackFileController::class, 'preview'])->name('import.preview');
                        Route::post('import', [PackFileController::class, 'store'])->name('import');
                    });

                    Route::middleware('permission:legal.approve_rules')->group(function (): void {
                        Route::post('{pack}/versions/{version}/publication', [CountryPackController::class, 'requestPublication'])
                            ->whereNumber('pack')->whereNumber('version')->name('versions.publication');

                        Route::middleware('reauth')->group(function (): void {
                            Route::post('{pack}/versions/{version}/publish', [CountryPackController::class, 'publish'])
                                ->whereNumber('pack')->whereNumber('version')->name('versions.publish');
                            Route::post('{pack}/versions/{version}/withdraw', [CountryPackController::class, 'withdrawVersion'])
                                ->whereNumber('pack')->whereNumber('version')->name('versions.withdraw');
                        });
                    });

                    /*
                     * §15's R15.12: proposals that two of a pack's rules ask for the same filing.
                     *
                     * Raising one is curation and sits with the rest of it. Deciding one is an
                     * approval, because approving removes a filing from every entity in the
                     * jurisdiction at once — so it carries `legal.approve_rules` and a password
                     * reconfirmation. Rejecting carries neither: a reviewer declining to merge is
                     * leaving the law as they found it, and making that expensive would push people
                     * towards the decision that has consequences.
                     */
                    Route::prefix('{pack}/merge-reviews')->name('merge-reviews.')->whereNumber('pack')->group(function (): void {
                        Route::get('/', [RuleMergeReviewController::class, 'index'])->name('index');

                        Route::middleware('permission:legal.manage_jurisdictions')->group(function (): void {
                            Route::post('/', [RuleMergeReviewController::class, 'store'])->name('store');
                            Route::post('{review}/withdraw', [RuleMergeReviewController::class, 'withdraw'])
                                ->whereNumber('review')->name('withdraw');
                        });

                        Route::middleware('permission:legal.approve_rules')->group(function (): void {
                            Route::post('{review}/decision', [RuleMergeReviewController::class, 'requestDecision'])
                                ->whereNumber('review')->name('decision');
                            Route::post('{review}/reject', [RuleMergeReviewController::class, 'reject'])
                                ->whereNumber('review')->name('reject');

                            Route::middleware('reauth')->group(function (): void {
                                Route::post('{review}/approve', [RuleMergeReviewController::class, 'approve'])
                                    ->whereNumber('review')->name('approve');
                            });
                        });
                    });

                    /*
                     * The rules of a pack. Nested, because a rule key is unique within its pack and
                     * means nothing outside it: `vat.registration.mandatory_threshold` is a different
                     * statement in the UAE and in Saudi Arabia, and a flat `/rules/{id}` would invite
                     * a client to cite one without the other.
                     */
                    Route::prefix('{pack}/rules')->name('rules.')->whereNumber('pack')->group(function (): void {
                        Route::get('/', [LegalRuleController::class, 'index'])->name('index');
                        Route::get('{rule}', [LegalRuleController::class, 'show'])
                            ->whereNumber('rule')->name('show');

                        // Reads nothing and writes nothing: it runs a version against evidence the
                        // caller supplies and says what it would answer. Available for a draft on
                        // purpose, and never presented as a determination.
                        Route::post('{rule}/versions/{version}/simulate', [LegalRuleController::class, 'simulate'])
                            ->whereNumber('rule')->whereNumber('version')->name('versions.simulate');

                        Route::middleware('permission:legal.manage_jurisdictions')->group(function (): void {
                            Route::post('/', [LegalRuleController::class, 'store'])->name('store');
                            Route::patch('{rule}', [LegalRuleController::class, 'update'])
                                ->whereNumber('rule')->name('update');
                            Route::post('{rule}/versions', [LegalRuleController::class, 'storeVersion'])
                                ->whereNumber('rule')->name('versions.store');
                            Route::put('{rule}/versions/{version}', [LegalRuleController::class, 'reviseVersion'])
                                ->whereNumber('rule')->whereNumber('version')->name('versions.revise');
                            Route::put('{rule}/versions/{version}/cases', [LegalRuleController::class, 'setCases'])
                                ->whereNumber('rule')->whereNumber('version')->name('versions.cases');
                            Route::post('{rule}/versions/{version}/status', [LegalRuleController::class, 'markVersion'])
                                ->whereNumber('rule')->whereNumber('version')->name('versions.status');
                            Route::post('{rule}/versions/{version}/citations', [LegalRuleController::class, 'cite'])
                                ->whereNumber('rule')->whereNumber('version')->name('versions.cite');
                            Route::delete('{rule}/versions/{version}/citations/{sourceVersion}', [LegalRuleController::class, 'uncite'])
                                ->whereNumber('rule')->whereNumber('version')->whereNumber('sourceVersion')
                                ->name('versions.uncite');

                            // A model writing down its reading of the law. It lands as a proposal and
                            // cannot be activated from here or anywhere else: §7 lets a model propose,
                            // §29 requires a person to enact, and the database refuses the rest.
                            Route::post('{rule}/versions/propose', [LegalRuleController::class, 'propose'])
                                ->whereNumber('rule')->name('versions.propose');
                        });

                        Route::middleware('permission:legal.approve_rules')->group(function (): void {
                            // Signing for a model's proposal. Its own route because it is its own act:
                            // after this the rule reads as a person's, and the confidence score goes.
                            Route::post('{rule}/versions/{version}/responsibility', [LegalRuleController::class, 'takeResponsibility'])
                                ->whereNumber('rule')->whereNumber('version')->name('versions.responsibility');
                            Route::post('{rule}/versions/{version}/activation', [LegalRuleController::class, 'requestActivation'])
                                ->whereNumber('rule')->whereNumber('version')->name('versions.activation');

                            Route::middleware('reauth')->group(function (): void {
                                Route::post('{rule}/versions/{version}/activate', [LegalRuleController::class, 'activate'])
                                    ->whereNumber('rule')->whereNumber('version')->name('versions.activate');
                            });
                        });
                    });
                });

                /*
                 * Whether each duty is met, on what evidence, since when, and what nobody knows.
                 *
                 * Read only, and derived on every read. Bound through the model's own scope, so an
                 * entity out of this reader's reach answers 404. The two registers have addresses of
                 * their own because each is a list of work and is read without the rest.
                 */
                Route::prefix('status')->name('status.')->group(function (): void {
                    Route::get('/', [ObligationStatusController::class, 'index'])->name('index');
                    // The duties themselves, of the companies named in `entities`.
                    Route::get('duties', [ObligationStatusController::class, 'across'])->name('duties');
                    Route::get('{legalEntity}', [ObligationStatusController::class, 'show'])
                        ->whereNumber('legalEntity')->name('show');
                    Route::get('{legalEntity}/missing', [ObligationStatusController::class, 'missing'])
                        ->whereNumber('legalEntity')->name('missing');
                    Route::get('{legalEntity}/uncovered', [ObligationStatusController::class, 'uncovered'])
                        ->whereNumber('legalEntity')->name('uncovered');
                });

                // Which duties the rules put on whom, and why. Whether each is met is told above.
                Route::prefix('discovery')->name('discovery.')->group(function (): void {
                    Route::get('/', [WhatAppliesController::class, 'index'])->name('index');
                    Route::get('{legalEntity}', [WhatAppliesController::class, 'show'])
                        ->whereNumber('legalEntity')->name('show');
                });

                /*
                 * §9's obligations: what each entity owes, why, and what has been done about it.
                 *
                 * Scoped by `LegalEntityScope` on the model rather than by a clause here, so an
                 * obligation belonging to an entity this reader does not reach was never in the
                 * query — `show` answers 404 for one outside the scope, like the directory does.
                 *
                 *   `legal.view`                 read the list and one obligation with its evidence
                 *                                and the trace behind its applicability.
                 *   `legal.manage_obligations`   record evidence, mark one compliant on the strength
                 *                                of it, and close one with its reason.
                 *
                 * There is deliberately no route that sets a status on its own. §9's "compliant
                 * requires evidence" holds only if the two move together, and a status endpoint
                 * beside an evidence endpoint is two writes that can disagree.
                 */
                Route::prefix('obligations')->name('obligations.')->group(function (): void {
                    Route::get('/', [LegalObligationController::class, 'index'])->name('index');

                    /*
                     * §15's R15.13: what applies per jurisdiction and per activity. Before
                     * `{obligation}`, so the literal segment is not read as an id.
                     */
                    Route::get('matrix', [LegalObligationController::class, 'matrix'])->name('matrix');
                    Route::get('{obligation}', [LegalObligationController::class, 'show'])
                        ->whereNumber('obligation')->name('show');

                    // Every answer it was ever given, and any one of them worked out again.
                    Route::get('{obligation}/evaluations', [ObligationStatusController::class, 'history'])
                        ->whereNumber('obligation')->name('evaluations.index');
                    Route::get('{obligation}/evaluations/{evaluation}/replay', [ObligationStatusController::class, 'replay'])
                        ->whereNumber('obligation')->whereNumber('evaluation')->name('evaluations.replay');

                    // Open to a reader, because the person asked to step in need not be somebody who
                    // manages obligations. The desk refuses anybody but them.
                    Route::post('{obligation}/escalations/{escalation}/answer', [ObligationWorkController::class, 'answer'])
                        ->whereNumber('obligation')->whereNumber('escalation')->name('escalations.answer');

                    // Deciding on a judgement that replaces the worked-out status is an approval, and
                    // costs what every approval of an action costs.
                    Route::middleware('permission:legal.approve_actions')->group(function (): void {
                        Route::post('{obligation}/overrides/{override}/approve', [ObligationOverrideController::class, 'approve'])
                            ->middleware(['reauth', 'guardrail:approval.grant,'.ApprovalOperation::STATUS_OVERRIDE])
                            ->whereNumber('obligation')->whereNumber('override')->name('overrides.approve');
                        Route::post('{obligation}/overrides/{override}/reject', [ObligationOverrideController::class, 'reject'])
                            ->whereNumber('obligation')->whereNumber('override')->name('overrides.reject');
                    });

                    Route::middleware('permission:legal.manage_obligations')->group(function (): void {
                        Route::post('{obligation}/evidence', [LegalObligationController::class, 'recordEvidence'])
                            ->whereNumber('obligation')->name('evidence.store');
                        // What was paid and billed in the books of the duty's own companies, to name one as evidence.
                        Route::get('{obligation}/transactions', [LegalObligationController::class, 'transactions'])
                            ->whereNumber('obligation')->name('transactions');
                        Route::post('{obligation}/close', [LegalObligationController::class, 'close'])
                            ->whereNumber('obligation')->name('close');

                        Route::post('{obligation}/evidence/{evidence}/accept', [ObligationEvidenceController::class, 'accept'])
                            ->whereNumber('obligation')->whereNumber('evidence')
                            ->middleware('guardrail:approval.grant,'.ApprovalOperation::EVIDENCE_ACCEPT)->name('evidence.accept');

                        foreach (['reject', 'withdraw', 'hold', 'release'] as $decision) {
                            Route::post('{obligation}/evidence/{evidence}/'.$decision, [ObligationEvidenceController::class, $decision])
                                ->whereNumber('obligation')->whereNumber('evidence')->name('evidence.'.$decision);
                        }

                        Route::post('{obligation}/overrides', [ObligationOverrideController::class, 'store'])
                            ->whereNumber('obligation')->name('overrides.store');
                        Route::post('{obligation}/overrides/{override}/end', [ObligationOverrideController::class, 'end'])
                            ->whereNumber('obligation')->whereNumber('override')->name('overrides.end');

                        Route::post('{obligation}/assign', [ObligationWorkController::class, 'assign'])
                            ->whereNumber('obligation')->name('assign');
                        Route::post('{obligation}/progress', [ObligationWorkController::class, 'progress'])
                            ->whereNumber('obligation')->name('progress');
                        Route::post('{obligation}/escalate', [ObligationWorkController::class, 'escalate'])
                            ->whereNumber('obligation')->name('escalate');

                        // Opening work is done from the obligation it is about, never from a generic
                        // route taking a subject type and id: `TaskBoard::scopeOf()` derives a task's
                        // scope from its subject, so the subject has to be a row this reader already
                        // reached through `LegalEntityScope`.
                        Route::post('{obligation}/tasks', [LegalTaskController::class, 'store'])
                            ->whereNumber('obligation')->name('tasks.store');
                    });
                });

                /*
                 * §4's "an authorized human approval", and the half of §29's approval primitive
                 * that was never reachable.
                 *
                 * `ApprovalGate` has been able to approve, reject and withdraw since M1 and
                 * **nothing called any of them**. Three routes already spend an approval —
                 * `sources.versions.accept`, `packs.versions.publish`, `rules.versions.activate` —
                 * and `consume()` refuses unless the row is approved, so on a real installation a
                 * curator could raise a request, watch it sit pending for ever, and never put a
                 * rule in force. These four routes are the missing half.
                 *
                 *   `legal.view`   read the queue and one request with its payload. Reading what
                 *                  is waiting is not deciding it, and a reader who may open the
                 *                  centre may see that something needs a decision.
                 *
                 * Deciding costs **no route permission at all**, deliberately: the authority an
                 * approval needs is the one its *operation* names, which `ApprovalGate::mayDecide`
                 * reads from `ApprovalOperation::permissionFor()`. A middleware here would be a
                 * second, coarser gate that could only ever disagree with it — and would have to
                 * be widened to the union of eleven permissions to let anyone through, which is
                 * the opposite of what it looks like.
                 */
                Route::prefix('approvals')->name('approvals.')->group(function (): void {
                    Route::get('/', [LegalApprovalController::class, 'index'])->name('index');
                    Route::get('{approval}', [LegalApprovalController::class, 'show'])
                        ->whereNumber('approval')->name('show');

                    // Agreeing is what lets something happen, so it asks for the password again. Saying
                    // no and taking a request back let nothing through and never do.
                    Route::post('{approval}/approval', [LegalApprovalController::class, 'approve'])
                        ->whereNumber('approval')->middleware(['reauth', 'guardrail:approval.grant'])->name('approve');
                    Route::post('{approval}/refusal', [LegalApprovalController::class, 'reject'])
                        ->whereNumber('approval')->name('reject');
                    Route::post('{approval}/withdrawal', [LegalApprovalController::class, 'withdraw'])
                        ->whereNumber('approval')->name('withdraw');
                    // A yes that was given, taken back with effect at once. It undoes what somebody signed,
                    // so it asks for the password as the signature did.
                    Route::post('{approval}/taking-back', [LegalApprovalController::class, 'takeBack'])
                        ->whereNumber('approval')->middleware('reauth')->name('take-back');
                });

                // Research into the law: its limits, the sites of public bodies, and the texts found by themselves,
                // which are only observed until somebody takes them up.
                Route::prefix('law-research')->name('law-research.')->group(function (): void {
                    Route::get('/', [LawResearchController::class, 'show'])->name('show');

                    Route::middleware('permission:legal.manage_settings')->group(function (): void {
                        Route::put('/', [LawResearchController::class, 'update'])->middleware('reauth')->name('update');
                        Route::post('sites', [LawResearchController::class, 'listSite'])->middleware('reauth')->name('sites.store');
                        Route::delete('sites/{site}', [LawResearchController::class, 'removeSite'])->whereNumber('site')->middleware('reauth')->name('sites.destroy');
                    });
                });
                Route::prefix('observed-sources')->name('observed-sources.')->group(function (): void {
                    Route::get('/', [ObservedSourceController::class, 'index'])->name('index');
                    Route::get('{source}', [ObservedSourceController::class, 'show'])->whereNumber('source')->name('show');

                    Route::middleware('permission:legal.manage_jurisdictions')->whereNumber('source')->group(function (): void {
                        Route::post('{source}/take-up', [ObservedSourceController::class, 'takeUp'])->name('take-up');
                        Route::post('{source}/set-aside', [ObservedSourceController::class, 'setAside'])->name('set-aside');
                        Route::post('{source}/put-back', [ObservedSourceController::class, 'putBack'])->name('put-back');
                    });
                });
                Route::prefix('entities/{entity}/law-research')->name('entities.law-research.')->whereNumber('entity')->group(function (): void {
                    Route::get('/', [CompanyLawResearchController::class, 'show'])->name('show');
                    Route::put('/', [CompanyLawResearchController::class, 'update'])->middleware(['permission:legal.manage_settings', 'reauth'])->name('update');
                    Route::post('walks', [CompanyLawResearchController::class, 'look'])->middleware('permission:legal.manage_jurisdictions')->name('walks.store');
                });

                // The legal officer: what it may do by itself, on whose authority and when, what each
                // turn of it did, and what it suggests. Giving it leave asks for the password; taking the
                // leave back lets nothing through and never does.
                Route::prefix('officer')->name('officer.')->group(function (): void {
                    Route::get('autonomy', [OfficerController::class, 'autonomy'])->name('autonomy');
                    Route::get('runs/{run}', [OfficerController::class, 'run'])->whereNumber('run')->name('runs.show');

                    Route::middleware('permission:legal.manage_obligations')->group(function (): void {
                        Route::post('suggestions/{suggestion}/accept', [OfficerSuggestionController::class, 'accept'])
                            ->whereNumber('suggestion')->name('suggestions.accept');
                        Route::post('suggestions/{suggestion}/decline', [OfficerSuggestionController::class, 'decline'])
                            ->whereNumber('suggestion')->name('suggestions.decline');
                    });
                });
                Route::prefix('entities/{entity}/officer')->name('entities.officer.')->whereNumber('entity')->group(function (): void {
                    Route::get('/', [OfficerController::class, 'show'])->name('show');
                    Route::get('runs', [OfficerController::class, 'runs'])->name('runs.index');
                    Route::get('suggestions', [OfficerSuggestionController::class, 'index'])->name('suggestions.index');

                    Route::middleware('permission:legal.manage_settings')->group(function (): void {
                        Route::put('leave', [OfficerController::class, 'giveLeave'])->middleware('reauth')->name('leave.give');
                        Route::delete('leave', [OfficerController::class, 'takeLeaveBack'])->name('leave.end');
                        Route::post('runs', [OfficerController::class, 'runNow'])->middleware('reauth')->name('runs.start');
                    });
                });

                // What reaches outside, for one entity: asked for, allowed, tried and stopped, and written
                // down once a person has done it. Trying asks for the password itself, and only when
                // nothing else is missing.
                Route::prefix('entities/{entity}/outward')->name('entities.outward.')->whereNumber('entity')->group(function (): void {
                    Route::get('/', [OutwardController::class, 'index'])->name('index');
                    Route::middleware('permission:legal.manage_obligations')->group(function (): void {
                        Route::get('records', [OutwardController::class, 'records'])->name('records');
                        Route::post('approvals', [OutwardController::class, 'requestApproval'])->name('approvals.request');
                        Route::post('outcomes', [OutwardController::class, 'recordOutcome'])->name('outcomes.record');
                    });
                    Route::post('attempts', [OutwardController::class, 'attempt'])
                        ->middleware('permission:legal.approve_actions')->name('attempts.try');
                });

                // §4's Control Tower. One route for the group view and the company view both: the
                // company selector decides which, exactly as it does for every other read.
                Route::get('control-tower', [LegalControlTowerController::class, 'show'])
                    ->name('control-tower.show');
                Route::get('control-tower/brief', [LegalControlTowerController::class, 'brief'])
                    ->name('control-tower.brief');
                // What one of its amounts is made of, asked for when somebody opens it.
                Route::get('entities/{entity}/amounts/{amount}', [LegalControlTowerController::class, 'behind'])
                    ->whereNumber('entity')->name('entities.amounts.show');

                /*
                | §24's additional compliance modules.
                |
                | The directory first, because a client cannot draw the section without it: which of
                | the nineteen modules exist, which have a record store behind them, which wait on a
                | register or a list nobody has connected, and — where the request names an entity —
                | whether each one applies to it at all. §24 forbids a navigation entry that opens
                | onto nothing, and this is how a screen keeps that promise instead of hard-coding
                | nineteen tiles that all look finished.
                */
                Route::get('compliance-modules', [ComplianceModuleController::class, 'index'])
                    ->name('compliance-modules.index');

                // The countries and regions a register accepts, by name in both languages.
                Route::get('compliance-places', [ComplianceModuleController::class, 'places'])
                    ->name('compliance-places.index');

                Route::get('entities/{entity}/compliance-modules/{module}', [ComplianceModuleController::class, 'show'])
                    ->whereNumber('entity')->name('entities.compliance-modules.show');

                Route::get('entities/{entity}/compliance-due-items', [ComplianceModuleController::class, 'due'])
                    ->whereNumber('entity')->name('entities.compliance-due-items.index');

                // What a module's page shows beside its registers: invoices short of a detail, and the
                // law and this entity's documents searched apart.
                Route::prefix('entities/{entity}')->whereNumber('entity')->name('entities.')->group(function (): void {
                    Route::get('invoice-readiness', [ComplianceEntityController::class, 'invoices'])->name('invoice-readiness.show');
                    Route::get('legal-knowledge', [ComplianceEntityController::class, 'knowledge'])
                        ->middleware('throttle:search')->name('legal-knowledge.search');
                });

                /*
                | The workspace: what an answer offered, asked for by the reader. An assistant can
                | offer a file and never makes one, so the permission, the limit and the line in the
                | trail are those of the person who presses the button.
                */
                Route::post('entities/{entity}/advisor-packs', [LegalWorkspaceController::class, 'advisorPack'])
                    ->whereNumber('entity')
                    ->middleware(['permission:reports.export', 'throttle:exports', 'guardrail:export.produce,advisor_pack'])
                    ->name('entities.advisor-packs.store');

                /*
                | One entity's history in the order it happened, out of the stores that hold it. There is
                | no table behind it, and each line is authorised again for whoever is asking.
                */
                Route::get('entities/{entity}/memory', [LegalWorkspaceController::class, 'memory'])
                    ->whereNumber('entity')->name('entities.memory');

                /*
                | One question the executives go through together: the records first, then duties, tax,
                | cash, profit and risk, each from its own engine. Asking starts work that reads and
                | proposes. Every step is authorised again for whoever opens it.
                */
                Route::get('entities/{entity}/executive-reviews', [LegalExecutiveReviewController::class, 'index'])
                    ->whereNumber('entity')->name('entities.executive-reviews.index');
                Route::post('entities/{entity}/executive-reviews', [LegalExecutiveReviewController::class, 'store'])
                    ->whereNumber('entity')->name('entities.executive-reviews.store');
                Route::get('entities/{entity}/executive-reviews/{review}', [LegalExecutiveReviewController::class, 'show'])
                    ->whereNumber(['entity', 'review'])->name('entities.executive-reviews.show');

                /*
                | Compliance reports: the question, a name to ask it again under, and the file. The
                | file goes through the one export path, with its row, its token and its audit entry.
                | Several entities are asked about here, by name in `entities`; one at its own address.
                */
                Route::get('compliance-reports/{dataset}', [ComplianceReportController::class, 'across'])
                    ->whereAlpha('dataset')->name('compliance-reports.show');
                Route::post('compliance-reports/exports', [ComplianceReportController::class, 'exportAcross'])
                    ->middleware(['permission:reports.export', 'throttle:exports', 'guardrail:export.produce,compliance_report'])->name('compliance-reports.export');

                Route::prefix('entities/{entity}/compliance-reports')->whereNumber('entity')
                    ->name('entities.compliance-reports.')->group(function (): void {
                        Route::get('/', [ComplianceReportController::class, 'index'])->name('index');
                        Route::get('{dataset}', [ComplianceReportController::class, 'show'])
                            ->whereAlpha('dataset')->name('show');
                        Route::post('exports', [ComplianceReportController::class, 'export'])
                            ->middleware(['permission:reports.export', 'throttle:exports', 'guardrail:export.produce,compliance_report'])->name('export');
                        Route::post('evidence-package', [ComplianceReportController::class, 'package'])
                            ->middleware(['permission:reports.export', 'throttle:exports', 'guardrail:export.produce,evidence_package'])->name('package');

                        Route::middleware('permission:legal.manage_obligations')->group(function (): void {
                            Route::post('saved', [ComplianceReportController::class, 'store'])->name('saved.store');
                            Route::delete('saved/{report}', [ComplianceReportController::class, 'destroy'])
                                ->whereNumber('report')->name('saved.destroy');
                        });
                    });

                /*
                | The registers and requirements of every compliance module, one set of routes for
                | all of them. What a register holds is declared on the server, so another register
                | adds no route.
                |
                | Reading is `legal.view`, and the module's own permission where it asks for more.
                | Names of people cost `legal.view_sensitive_parties` and recorded money
                | `finance.view`: without them the value is answered as withheld.
                */
                Route::prefix('entities/{entity}/compliance-requirements')->whereNumber('entity')
                    ->name('entities.compliance-requirements.')->group(function (): void {
                        Route::get('/', [ComplianceRequirementController::class, 'index'])->name('index');
                        Route::get('{requirement}', [ComplianceRequirementController::class, 'show'])
                            ->whereNumber('requirement')->name('show');

                        Route::middleware('permission:legal.manage_obligations')->group(function (): void {
                            Route::post('/', [ComplianceRequirementController::class, 'store'])->name('store');
                            Route::post('derivation', [ComplianceRequirementController::class, 'derive'])->name('derive');

                            Route::prefix('{requirement}')->whereNumber('requirement')->group(function (): void {
                                Route::patch('/', [ComplianceRequirementController::class, 'update'])->name('update');
                                Route::post('assessments', [ComplianceRequirementController::class, 'assess'])->name('assess');
                                Route::post('evidence', [ComplianceRequirementController::class, 'attach'])->name('evidence.attach');
                                Route::delete('evidence/{evidence}', [ComplianceRequirementController::class, 'detach'])
                                    ->whereNumber('evidence')->name('evidence.detach');
                                Route::post('controls', [ComplianceRequirementController::class, 'linkControl'])->name('controls.link');
                                Route::delete('controls/{control}', [ComplianceRequirementController::class, 'unlinkControl'])
                                    ->whereNumber('control')->name('controls.unlink');
                                Route::post('review-task', [ComplianceRequirementController::class, 'reviewTask'])->name('review-task');
                            });
                        });
                    });

                Route::prefix('entities/{entity}/compliance-records')->whereNumber('entity')
                    ->name('entities.compliance-records.')->group(function (): void {
                        Route::get('/', [ComplianceRegisterController::class, 'index'])->name('index');
                        Route::get('{record}', [ComplianceRegisterController::class, 'show'])
                            ->whereNumber('record')->name('show');

                        Route::middleware('permission:legal.manage_obligations')->group(function (): void {
                            Route::post('/', [ComplianceRegisterController::class, 'store'])->name('store');

                            Route::prefix('{record}')->whereNumber('record')->group(function (): void {
                                Route::patch('/', [ComplianceRegisterController::class, 'update'])->name('update');
                                Route::post('versions', [ComplianceRegisterController::class, 'supersede'])->name('supersede');
                                Route::patch('status', [ComplianceRegisterController::class, 'move'])->name('move');
                                Route::post('confirmation', [ComplianceRegisterController::class, 'confirm'])->name('confirm');
                                // One thing read in its paper, taken over or left as it is.
                                Route::post('readings', [ComplianceRegisterController::class, 'compare'])->name('readings.compare');
                                Route::post('decision-request', [ComplianceRegisterController::class, 'askForDecision'])->name('decision-request');
                                Route::post('evidence', [ComplianceRegisterController::class, 'attach'])->name('evidence.attach');
                                Route::delete('evidence/{evidence}', [ComplianceRegisterController::class, 'detach'])
                                    ->whereNumber('evidence')->name('evidence.detach');
                                Route::post('review-task', [ComplianceRegisterController::class, 'reviewTask'])->name('review-task');

                                // Drafts only. The text names a person or is written to one, so it
                                // costs the same permission as any other name.
                                Route::post('notices', [ComplianceNoticeController::class, 'store'])
                                    ->middleware('permission:legal.view_sensitive_parties')->name('notices.store');
                            });
                        });
                    });

                /*
                | A breach notice or an answer to a person, from draft to "somebody handed it over".
                | No route delivers one. `handover` records what a person did by their own means, and
                | needs the approval of that exact text.
                */
                Route::prefix('entities/{entity}/compliance-notices/{notice}')->whereNumber(['entity', 'notice'])
                    ->name('entities.compliance-notices.')->group(function (): void {
                        Route::get('/', [ComplianceNoticeController::class, 'show'])->name('show');

                        Route::middleware(['permission:legal.manage_obligations', 'permission:legal.view_sensitive_parties'])->group(function (): void {
                            Route::patch('/', [ComplianceNoticeController::class, 'update'])->name('update');
                            Route::post('approval-request', [ComplianceNoticeController::class, 'askForApproval'])->name('approval-request');
                            Route::post('handover', [ComplianceNoticeController::class, 'recordHandover'])->name('handover');
                            Route::post('withdrawal', [ComplianceNoticeController::class, 'withdraw'])->name('withdraw');
                        });
                    });

                /*
                | Steps defined once and followed every time. A step that wants proof does not move
                | without a document, and one that wants a second person waits on the approvals list.
                */
                Route::prefix('entities/{entity}/compliance-workflows')->whereNumber('entity')
                    ->name('entities.compliance-workflows.')->group(function (): void {
                        Route::get('/', [ComplianceWorkflowController::class, 'index'])->name('index');
                        Route::get('runs/{run}', [ComplianceWorkflowController::class, 'run'])
                            ->whereNumber('run')->name('runs.show');

                        Route::middleware('permission:legal.manage_obligations')->group(function (): void {
                            Route::post('/', [ComplianceWorkflowController::class, 'store'])->name('store');
                            Route::patch('{workflow}', [ComplianceWorkflowController::class, 'update'])
                                ->whereNumber('workflow')->name('update');
                            Route::post('{workflow}/runs', [ComplianceWorkflowController::class, 'start'])
                                ->whereNumber('workflow')->name('runs.start');
                            Route::post('runs/{run}/stop', [ComplianceWorkflowController::class, 'stop'])
                                ->whereNumber('run')->name('runs.stop');
                            Route::post('run-steps/{step}/completion', [ComplianceWorkflowController::class, 'complete'])
                                ->whereNumber('step')->name('run-steps.complete');
                            Route::post('run-steps/{step}/evidence', [ComplianceWorkflowController::class, 'attach'])
                                ->whereNumber('step')->name('run-steps.evidence');
                        });
                    });

                /*
                | Sanctions lists somebody uploads, and names compared with them. The lists are
                | public documents; whom an entity compared is not. A likeness is decided by a named
                | person who may sign off a legal action, with a fresh password.
                */
                Route::get('sanctions-lists', [SanctionsController::class, 'lists'])->name('sanctions-lists.index');
                Route::post('sanctions-lists', [SanctionsController::class, 'upload'])
                    ->middleware(['permission:legal.manage_settings', 'reauth', 'scanned'])->name('sanctions-lists.store');

                Route::prefix('entities/{entity}')->whereNumber('entity')->name('entities.')
                    ->middleware('permission:legal.view_sensitive_parties')->group(function (): void {
                        Route::get('sanctions-runs', [SanctionsController::class, 'runs'])->name('sanctions-runs.index');
                        Route::post('sanctions-runs', [SanctionsController::class, 'screen'])
                            ->middleware('permission:legal.manage_obligations')->name('sanctions-runs.store');
                        Route::patch('sanctions-matches/{match}', [SanctionsController::class, 'adjudicate'])
                            ->whereNumber('match')
                            ->middleware(['permission:legal.approve_actions', 'reauth'])->name('sanctions-matches.decide');
                        Route::post('sanctions-matches/{match}/risk', [SanctionsController::class, 'openRisk'])
                            ->whereNumber('match')
                            ->middleware('permission:legal.manage_obligations')->name('sanctions-matches.risk');
                        Route::post('sanctions-matches/{match}/lifting', [SanctionsController::class, 'lift'])
                            ->whereNumber('match')
                            ->middleware(['permission:legal.approve_actions', 'reauth'])->name('sanctions-matches.lift');
                    });

                /*
                | One entity's internal controls: the definition, each test, and each failure until a
                | document proves it was put right and somebody other than the tester closes it.
                */
                Route::prefix('entities/{entity}/internal-controls')->whereNumber('entity')
                    ->name('entities.internal-controls.')->group(function (): void {
                        Route::get('/', [InternalControlController::class, 'index'])->name('index');

                        Route::middleware('permission:legal.manage_obligations')->group(function (): void {
                            Route::post('/', [InternalControlController::class, 'store'])->name('store');
                            Route::patch('{control}', [InternalControlController::class, 'update'])
                                ->whereNumber('control')->name('update');
                            Route::post('{control}/tests', [InternalControlController::class, 'recordTest'])
                                ->whereNumber('control')->name('tests.store');
                            Route::patch('exceptions/{exception}', [InternalControlController::class, 'planRemediation'])
                                ->whereNumber('exception')->name('exceptions.plan');
                            Route::post('exceptions/{exception}/closure', [InternalControlController::class, 'closeException'])
                                ->whereNumber('exception')->name('exceptions.close');
                        });
                    });

                /*
                | Sanctions screening (R24.10, R24.11). Under the entity, because a screening is a
                | statement about one legal person's directors, shareholders and counterparties.
                |
                | `legal.view_sensitive_parties` on top of `legal.view`: the position carries no
                | name, but a count of screened subjects is a count of this owner's people, and the
                | route that answered it to a plain `legal.view` reader would be the cheaper way in.
                | The figure is `unavailable` unless a run actually searched a dated list — never
                | "clear", which this platform has no word for.
                */
                Route::get('entities/{legalEntity}/sanctions-screening', [ComplianceRecordController::class, 'screening'])
                    ->whereNumber('legalEntity')
                    ->middleware('permission:legal.view_sensitive_parties')
                    ->name('sanctions-screening.show');

                /*
                | §24's internal-control framework (R24.26, R24.27). Over the scope rather than one
                | entity: a control is a process somebody runs, and the same review often covers
                | every entity a reader can see.
                |
                | `legal.view` alone. A control framework is about process, not parties, and the
                | response carries no amounts — the exceptions it counts are failures of a review,
                | not money.
                */
                Route::get('internal-controls', [ComplianceRecordController::class, 'controls'])
                    ->name('internal-controls.index');

                /*
                | §4's legal cost outlook (R4.18) and §24's cost module (R24.25).
                |
                | Three keys and no total: money spent, money owed, and a projection with its own
                | state, basis and horizon. The projection is computed by the shared forecast engine
                | in the Intelligence module — Legal may not import it — and this route is the only
                | place the three figures meet.
                |
                | `legal.view_financial_exposure`, the same key that gates every other money figure
                | in this centre.
                */
                Route::get('entities/{legalEntity}/legal-costs', [LegalCostController::class, 'show'])
                    ->whereNumber('legalEntity')
                    ->middleware('permission:legal.view_financial_exposure')
                    ->name('legal-costs.show');

                // Set, changed and removed where every budget is. What was spent of it is an expense of the books.
                Route::get('entities/{entity}/cost-budget', [LegalCostController::class, 'budget'])
                    ->whereNumber('entity')
                    ->middleware(['permission:targets.view', 'permission:finance.view_expenses'])
                    ->name('entities.cost-budget.show');

                Route::prefix('entities/{entity}/legal-cost-entries')->whereNumber('entity')
                    ->middleware('permission:legal.view_financial_exposure')
                    ->name('entities.legal-cost-entries.')->group(function (): void {
                        Route::get('/', [LegalCostController::class, 'entries'])->name('index');

                        Route::middleware('permission:legal.manage_obligations')->group(function (): void {
                            Route::post('/', [LegalCostController::class, 'store'])->name('store');
                            Route::patch('{cost}', [LegalCostController::class, 'update'])->whereNumber('cost')->name('update');
                            Route::delete('{cost}', [LegalCostController::class, 'destroy'])->whereNumber('cost')->name('destroy');
                        });
                    });

                /*
                 * §§10 and 12's tax position: what one entity's books recorded as tax over a
                 * period, against what an approved rule says it should have been.
                 *
                 * Under the entity and not under a company selection, because a tax position is a
                 * filing position and the entity is what files. `LegalEntityScope` on the model
                 * decides whether this reader reaches it, so one outside the scope answers 404 —
                 * the same shape the directory and the obligations use.
                 *
                 *   `legal.view`                      reach it at all.
                 *   `finance.view_tax`                the recorded figures and the sales behind
                 *                                     them. The same grant that already gates
                 *                                     these amounts in the report catalogue: a
                 *                                     legal surface must not be a second, cheaper
                 *                                     address for them.
                 *   `legal.view_financial_exposure`   the modelled liability and the gap to the
                 *                                     record, which is what that grant names.
                 *   `tax.view_exposure`               either of them: both are amounts of tax.
                 *
                 * No figure permission is middleware, because a reader holding one half gets it and
                 * the other named: a figure that vanishes reads as nought.
                 */
                Route::get('entities/{entity}/tax-position', [LegalTaxPositionController::class, 'show'])
                    ->whereNumber('entity')->name('entities.tax-position');

                // The other places where it is registered for a tax, each by its own rules and in its
                // currency. Both halves of it take this one, and each is judged by its own besides.
                Route::get('entities/{entity}/taxes-abroad', LegalTaxesAbroadController::class)
                    ->whereNumber('entity')->middleware('permission:tax.view_exposure')->name('entities.taxes-abroad');

                // The same two halves for each set of books: every recorded measure beside what is worked out.
                Route::get('entities/{entity}/tax-reconciliation', LegalTaxReconciliationController::class)
                    ->whereNumber('entity')->name('entities.tax-reconciliation');

                // What is held back from suppliers, one line for each document, for one set of books.
                Route::get('entities/{entity}/tax-withholding', LegalWithholdingController::class)
                    ->whereNumber('entity')->name('entities.tax-withholding');

                /*
                 * §10's other tax types: withholding, payroll, customs and corporate income. A
                 * separate route from the sales tax because it answers a different kind of
                 * question — the sales tax has a recorded figure to compare its estimate against,
                 * and none of these has one. Most of what this route returns is an honest
                 * unavailable with the reason named, which is the requirement rather than a
                 * shortfall: the mirror holds no employees, no customs values and no taxable
                 * profit, and a tax omitted from a payload reads as a tax with nothing owed.
                 */
                Route::get('entities/{entity}/other-taxes', [LegalOtherTaxesController::class, 'show'])
                    ->whereNumber('entity')->name('entities.other-taxes');

                /*
                 * §10's registration thresholds: where this entity's books stand against each
                 * approved limit in force, as at today.
                 *
                 * No period is taken. Each rule states its own window and the only question a
                 * caller could ask is *as at when*, which is now — §4's Control Tower is the
                 * precedent, and a route that accepted a period would imply one these figures do
                 * not have.
                 *
                 *   `legal.view`     the limits themselves, which are public legal knowledge and
                 *                    already readable through the rule registry.
                 *   `finance.view`   the figure beside each, which is this business's turnover.
                 *                    `crossed` goes with it: one bit saying a business is over a
                 *                    limit is the same disclosure in one character.
                 *
                 * Not middleware, because the limits are worth a screen on their own.
                 */
                Route::get('entities/{entity}/thresholds', [LegalThresholdController::class, 'show'])
                    ->whereNumber('entity')->name('entities.thresholds');

                /*
                 * R10.13: when each monitored threshold is projected to be crossed.
                 *
                 * A separate route from the position, and that separation is the point. The
                 * position is a measurement — what the books say today — and this is an
                 * extrapolation. Serving them from one payload would let a screen render a
                 * measured figure and a projected date in the same row, in the same weight, and
                 * the reader would have no way to tell which is which.
                 *
                 * `finance.view` and nothing less, for the whole payload rather than per field. A
                 * limit without its figure is still worth reading on the position screen — it
                 * says what the law requires. A crossing DATE without the figure behind it is
                 * this business's own turnover expressed as a date.
                 */
                Route::get('entities/{entity}/thresholds/forecast', [LegalThresholdController::class, 'forecast'])
                    ->whereNumber('entity')
                    ->middleware('permission:finance.view')
                    ->name('entities.thresholds.forecast');

                /*
                 * §10's three tax registers: what this entity expects to owe for a period nobody
                 * has settled (R10.18), what it claims against a tax (R10.16), and what its taxable
                 * result came to (R10.17).
                 *
                 * One set of routes for the three, written once. They are one lifecycle, and what a
                 * step costs must not depend on which register somebody is standing in.
                 *
                 *   `legal.view_financial_exposure`  read a register, with `tax.view_exposure`. The
                 *                                    same two `TaxPosition` charges for
                 *                                    `tax_estimated`, for the same disclosure.
                 *   `tax.prepare_calculations`       propose, ask for the approval, withdraw, and
                 *                                    propose a revision. None of them changes what
                 *                                    is carried, and none of them answers with a
                 *                                    figure.
                 *   `tax.review_calculations`        approve and reject. The permission the three
                 *                                    operations' own catalogue entries name.
                 *
                 * Two people, whatever either of them holds: whoever proposed a figure does not
                 * approve it, and `ApprovalOperation` says why.
                 *
                 * Approving is deliberately two calls. `ApprovalGate` is the only writer of
                 * `approvals` and the only thing that leaves the audit row; an endpoint that
                 * requested and consumed in one breath would be an approval nobody could refuse.
                 */
                foreach ([
                    ['tax-provisions', 'provision', LegalTaxProvisionController::class],
                    ['tax-credits', 'credit', LegalTaxCreditController::class],
                    ['tax-period-results', 'result', LegalTaxPeriodResultController::class],
                ] as [$register, $entry, $controller]) {
                    Route::get('entities/{entity}/'.$register, [$controller, 'index'])
                        ->whereNumber('entity')
                        ->middleware(['permission:legal.view_financial_exposure', 'permission:tax.view_exposure'])
                        ->name('entities.'.$register.'.index');

                    Route::post('entities/{entity}/'.$register, [$controller, 'store'])
                        ->whereNumber('entity')
                        ->middleware('permission:tax.prepare_calculations')
                        ->name('entities.'.$register.'.store');

                    foreach ([
                        ['approval', 'requestApproval', 'tax.prepare_calculations'],
                        ['withdraw', 'withdraw', 'tax.prepare_calculations'],
                        ['supersede', 'supersede', 'tax.prepare_calculations'],
                        ['release-approval', 'requestRelease', 'tax.prepare_calculations'],
                        ['approve', 'approve', 'tax.review_calculations'],
                        ['reject', 'reject', 'tax.review_calculations'],
                        ['release', 'release', 'tax.review_calculations'],
                    ] as [$step, $action, $permission]) {
                        Route::post($register.'/{'.$entry.'}/'.$step, [$controller, $action])
                            ->whereNumber($entry)
                            // Approving signs a figure into the books this centre keeps, and releasing
                            // takes a signed one out of them, so both ask for the password again, as every
                            // act that puts something in force does.
                            ->middleware(['permission:'.$permission, ...(in_array($step, ['approve', 'release'], true) ? ['reauth'] : [])])
                            ->name($register.'.'.$step);
                    }
                }

                /*
                 * Tax that customers in another country held back, as the books show it, waiting to be put on
                 * the register of credits. Reading it takes the grants for recorded tax; putting a country's
                 * documents on the register takes the one for preparing besides, and the paper that proves them.
                 */
                Route::get('entities/{entity}/tax-withheld-abroad', [LegalTaxCreditController::class, 'withheldAbroad'])
                    ->whereNumber('entity')->middleware('permission:tax.view_exposure')->name('entities.tax-withheld-abroad.index');
                Route::post('entities/{entity}/tax-withheld-abroad', [LegalTaxCreditController::class, 'storeWithheldAbroad'])
                    ->whereNumber('entity')->middleware('permission:tax.prepare_calculations')->name('entities.tax-withheld-abroad.store');

                /*
                 * R10.17's loss schedule: what the recorded results add up to under the approved
                 * relief that governed each period.
                 *
                 * Read only, and there is nothing to write. The balances are worked out on each
                 * read and kept nowhere, so correcting one means correcting the result it came
                 * from, on the register above. The same grant as that register, because the
                 * schedule is those figures added up.
                 */
                Route::get('entities/{entity}/tax-loss-schedule', [LegalLossScheduleController::class, 'show'])
                    ->whereNumber('entity')
                    ->middleware(['permission:legal.view_financial_exposure', 'permission:tax.view_exposure'])
                    ->name('entities.tax-loss-schedule');

                /*
                 * Where an entity is registered for which tax, how far each matter of the tax centre
                 * is covered by an approved rule, and where it stands in each country's tax law.
                 *
                 *   `tax.view_registrations`    read. What Odoo posted beside a registration costs
                 *                               `finance.view_tax` with `tax.view_exposure`, and a
                 *                               supplier's name `legal.view_sensitive_parties`; each
                 *                               is said to be withheld from a reader without it.
                 *   `tax.prepare_calculations`  put residence, nexus or a treaty claim to the rules.
                 *   `tax.review_calculations`   record what a qualified person concluded, through the
                 *                               same two steps as an establishment abroad.
                 */
                Route::prefix('entities/{entity}')->whereNumber(['entity', 'determination'])->group(function (): void {
                    Route::get('tax-registrations', [LegalTaxRegistrationController::class, 'show'])
                        ->middleware('permission:tax.view_registrations')->name('entities.tax-registrations');
                    Route::post('tax-standing', [LegalTaxRegistrationController::class, 'ask'])
                        ->middleware('permission:tax.prepare_calculations')->name('entities.tax-standing.ask');

                    Route::middleware(['permission:tax.review_calculations', 'reauth'])->group(function (): void {
                        Route::post('tax-standing/{determination}/conclusion-request', [LegalPresenceController::class, 'requestConclusion'])
                            ->name('entities.tax-standing.conclusion.request');
                        Route::post('tax-standing/{determination}/conclusion', [LegalPresenceController::class, 'conclude'])
                            ->name('entities.tax-standing.conclusion.store');
                    });
                });

                /*
                 * How a tax was worked out, line by line, and the workings somebody kept.
                 *
                 * What each costs is what the report of the same name costs, which the controller
                 * asks the report itself. Keeping one takes `tax.prepare_calculations` as well: a
                 * kept working is what a return is later checked against. A file of one takes
                 * `tax.export`.
                 */
                Route::get('entities/{entity}/tax-working', [LegalTaxWorkingController::class, 'show'])
                    ->whereNumber('entity')->name('entities.tax-working');
                Route::get('entities/{entity}/tax-workings', [LegalTaxWorkingController::class, 'index'])
                    ->whereNumber('entity')->name('entities.tax-workings.index');
                Route::post('entities/{entity}/tax-workings', [LegalTaxWorkingController::class, 'store'])
                    ->whereNumber('entity')
                    ->middleware('permission:tax.prepare_calculations')
                    ->name('entities.tax-workings.store');
                Route::get('tax-workings/{working}', [LegalTaxWorkingController::class, 'opened'])
                    ->whereNumber('working')->name('tax-workings.show');
                Route::post('tax-workings/{working}/workpaper', [LegalTaxWorkingController::class, 'workpaper'])
                    ->whereNumber('working')
                    ->middleware(['permission:reports.export', 'permission:tax.export', 'throttle:exports', 'guardrail:export.produce,tax_workpaper'])
                    ->name('tax-workings.workpaper');

                /*
                 * What is owed on each tax for each period, what was paid to an authority and what was
                 * asked back. A person records all of it after the event: no route here pays, files or
                 * asks for anything.
                 *
                 *   `legal.view_financial_exposure`  the balances and the register behind them, with
                 *                                    `tax.view_exposure`. What is due is also withheld
                 *                                    from a reader who may not open the return it is on.
                 *   `tax.prepare_calculations`       record a payment, take one off, and carry a claim
                 *                                    from one step to the next
                 */
                Route::get('entities/{entity}/tax-settlements', [LegalTaxSettlementController::class, 'index'])
                    ->whereNumber('entity')
                    ->middleware(['permission:legal.view_financial_exposure', 'permission:tax.view_exposure'])
                    ->name('entities.tax-settlements.index');
                // What approved reliefs and treaties offer in place of the ordinary tax, for review.
                Route::get('entities/{entity}/tax-alternatives', [LegalTaxAlternativesController::class, 'index'])
                    ->whereNumber('entity')
                    ->middleware(['permission:legal.view_financial_exposure', 'permission:tax.view_exposure'])
                    ->name('entities.tax-alternatives');
                // What a late return or a late payment could cost, from approved penalty rules.
                Route::get('entities/{entity}/tax-lateness', [LegalTaxLatenessController::class, 'show'])
                    ->whereNumber('entity')
                    ->middleware(['permission:legal.view_financial_exposure', 'permission:tax.view_exposure'])
                    ->name('entities.tax-lateness');
                Route::middleware('permission:tax.prepare_calculations')->group(function (): void {
                    Route::post('entities/{entity}/tax-payments', [LegalTaxSettlementController::class, 'storePayment'])
                        ->whereNumber('entity')->name('entities.tax-payments.store');
                    Route::delete('tax-payments/{payment}', [LegalTaxSettlementController::class, 'withdrawPayment'])
                        ->whereNumber('payment')->name('tax-payments.destroy');
                    Route::post('tax-payments/{payment}/document', [LegalTaxSettlementController::class, 'addPaper'])
                        ->whereNumber('payment')->name('tax-payments.document');
                    // Which entry of the books a tax already is, so that what is owed is counted once.
                    Route::post('entities/{entity}/tax-book-entries', [LegalTaxBookEntryController::class, 'store'])
                        ->whereNumber('entity')->name('entities.tax-book-entries.store');
                    Route::delete('tax-book-entries/{entry}', [LegalTaxBookEntryController::class, 'destroy'])
                        ->whereNumber('entry')->name('tax-book-entries.destroy');
                    Route::post('tax-book-entries/{entry}/document', [LegalTaxBookEntryController::class, 'addPaper'])
                        ->whereNumber('entry')->name('tax-book-entries.document');
                    Route::post('entities/{entity}/tax-refund-claims', [LegalTaxSettlementController::class, 'storeClaim'])
                        ->whereNumber('entity')->name('entities.tax-refund-claims.store');
                    Route::post('tax-refund-claims/{claim}/steps', [LegalTaxSettlementController::class, 'storeStep'])
                        ->whereNumber('claim')->name('tax-refund-claims.steps.store');
                });

                /*
                 * What changed a liability without being a payment: assessed, a penalty, reversed,
                 * cancelled or settled another way. No other address takes one off. And whether the
                 * registers it is on are turned on, since when and why.
                 *
                 *   `legal.view`                the state of the registers
                 *   `tax.prepare_calculations`  record one or take it back. All but a penalty waits
                 *                               for `tax.review_calculations` from somebody else.
                 */
                Route::get('entities/{entity}/tax-registers', [LegalTaxLiabilityController::class, 'registers'])
                    ->whereNumber('entity')->name('entities.tax-registers');
                Route::middleware('permission:tax.prepare_calculations')->group(function (): void {
                    Route::post('entities/{entity}/tax-liability-events', [LegalTaxLiabilityController::class, 'store'])
                        ->whereNumber('entity')->name('entities.tax-liability-events.store');
                    Route::delete('tax-liability-events/{event}', [LegalTaxLiabilityController::class, 'withdraw'])
                        ->whereNumber('event')->name('tax-liability-events.destroy');
                });

                /*
                 * What stands between the profit in the books and the taxable one. A modelled figure
                 * to read, and part of a calculation to record, as on the registers above.
                 */
                Route::get('entities/{entity}/tax-adjustments', [LegalTaxAdjustmentController::class, 'index'])
                    ->whereNumber('entity')
                    ->middleware(['permission:legal.view_financial_exposure', 'permission:tax.view_exposure'])
                    ->name('entities.tax-adjustments.index');
                Route::post('entities/{entity}/tax-adjustments', [LegalTaxAdjustmentController::class, 'store'])
                    ->whereNumber('entity')
                    ->middleware('permission:tax.prepare_calculations')
                    ->name('entities.tax-adjustments.store');
                Route::delete('tax-adjustments/{adjustment}', [LegalTaxAdjustmentController::class, 'destroy'])
                    ->whereNumber('adjustment')
                    ->middleware('permission:tax.prepare_calculations')
                    ->name('tax-adjustments.destroy');
                // What was earned, sold, paid or owned in one of the places that tax the same profit.
                Route::post('entities/{entity}/tax-place-figures', [LegalTaxPlaceFigureController::class, 'store'])
                    ->whereNumber('entity')
                    ->middleware('permission:tax.prepare_calculations')
                    ->name('entities.tax-place-figures.store');
                Route::delete('tax-place-figures/{figure}', [LegalTaxPlaceFigureController::class, 'destroy'])
                    ->whereNumber('figure')
                    ->middleware('permission:tax.prepare_calculations')
                    ->name('tax-place-figures.destroy');

                /*
                 * §11's continuous financial audit, walked through history.
                 *
                 * Under the entity, like the tax position and for the same reason: a historical
                 * compliance finding is a statement about what one legal person owed under one
                 * jurisdiction's law, and `LegalEntityScope` on the models decides whether this
                 * reader reaches it — an entity outside the scope answers 404.
                 *
                 *   `legal.view`                      read the sweeps, their coverage and their
                 *                                     findings. The periods, the reasons a period
                 *                                     could not be checked, the methodology and the
                 *                                     rule versions are all readable here: which
                 *                                     approved version governed a date is public
                 *                                     legal knowledge already served by the rule
                 *                                     registry.
                 *   `finance.view_tax`                the recorded tax inside a finding, applied in
                 *                                     the presenter.
                 *   `legal.view_financial_exposure`   the modelled figure beside it, same place.
                 *   `tax.view_exposure`               either of the two.
                 *   `tax.prepare_calculations`        open a sweep and advance one: the tax of each
                 *                                     period is worked out again.
                 *   `legal.manage_obligations`        record a remediation request against a finding.
                 *
                 * No figure grant is middleware, because a reader holding one half is owed the
                 * finding with its figures NAMED as withheld: a figure that vanishes from a payload
                 * reads as a figure that is nought, which is §4's mistake about coverage and no
                 * better about tax.
                 *
                 * What it takes to open a sweep IS middleware, because that is a write and there is
                 * nothing partial to serve a reader who may not make one.
                 *
                 * Advancing is a POST, not a GET, because it settles periods and advances a stored
                 * cursor. A GET that did that would be advanced by a browser's prefetch.
                 */
                Route::prefix('entities/{entity}/audit-runs')->whereNumber('entity')
                    ->name('entities.audit-runs.')->group(function (): void {
                        Route::get('/', [LegalAuditController::class, 'index'])->name('index');
                        Route::get('{run}', [LegalAuditController::class, 'show'])
                            ->whereNumber('run')->name('show');

                        Route::middleware('permission:tax.prepare_calculations')->group(function (): void {
                            Route::post('/', [LegalAuditController::class, 'store'])->name('store');
                            Route::post('{run}/passes', [LegalAuditController::class, 'advance'])
                                ->whereNumber('run')->name('advance');
                        });
                    });

                // The remediation request §11 allows in place of the correction it forbids: one row
                // in Premier's own table, and nothing reaches the accounting source.
                Route::post('entities/{entity}/audit-findings/{finding}/remediation-requests',
                    [LegalAuditController::class, 'requestRemediation'])
                    ->whereNumber('entity')->whereNumber('finding')
                    ->middleware('permission:legal.manage_obligations')
                    ->name('entities.audit-findings.remediation-requests.store');

                /*
                 * The checks on the books of the companies an entity answers for: what each day's run
                 * found, one finding and what is done about it, and how far back anybody has looked.
                 *
                 *   `legal.view`                  read them. What each check costs by itself is asked
                 *                                 in the controller, check by check, and the ones a
                 *                                 reader may not open are named.
                 *   `legal.manage_obligations`    look again now, stop a run, ask for something to be
                 *                                 put right, or say why it is as it should be.
                 *   `reports.export`              take the findings away as a file.
                 */
                Route::prefix('entities/{entity}/books-audit')->whereNumber('entity')
                    ->name('entities.books-audit.')->group(function (): void {
                        Route::get('/', [BooksAuditController::class, 'show'])->name('show');
                        Route::get('checks/{check}', [BooksAuditController::class, 'check'])
                            ->where('check', '[a-z_]+')->name('checks.show');
                        Route::get('findings', [BooksAuditController::class, 'findings'])->name('findings.index');
                        Route::get('findings/{finding}', [BooksAuditController::class, 'finding'])
                            ->whereNumber('finding')->name('findings.show');
                        Route::get('sweeps', [BooksAuditController::class, 'sweeps'])->name('sweeps.index');
                        Route::get('sweeps/{sweep}', [BooksAuditController::class, 'sweep'])
                            ->whereNumber('sweep')->name('sweeps.show');

                        Route::middleware('permission:legal.manage_obligations')->group(function (): void {
                            Route::post('findings/{finding}/remediation-requests', [BooksAuditController::class, 'requestRemediation'])
                                ->whereNumber('finding')->name('findings.remediation-requests.store');
                            Route::put('findings/{finding}/explanation', [BooksAuditController::class, 'explain'])
                                ->whereNumber('finding')->name('findings.explanation.update');
                            Route::delete('findings/{finding}/explanation', [BooksAuditController::class, 'withdrawExplanation'])
                                ->whereNumber('finding')->name('findings.explanation.destroy');
                            Route::post('sweeps', [BooksAuditController::class, 'openSweep'])->name('sweeps.store');
                            Route::post('sweeps/{sweep}/stop', [BooksAuditController::class, 'stopSweep'])
                                ->whereNumber('sweep')->name('sweeps.stop');
                        });

                        Route::post('export', [BooksAuditController::class, 'export'])
                            ->middleware(['permission:reports.export', 'throttle:exports', 'guardrail:export.produce,audit_findings'])->name('export');
                    });

                Route::prefix('tasks')->name('tasks.')->group(function (): void {
                    Route::get('/', [LegalTaskController::class, 'index'])->name('index');

                    // Who a piece of work could be given to, for every form that names somebody. Each
                    // kind of work is given out by one of these three, and the kind says by which.
                    Route::get('people', [LegalTaskController::class, 'people'])
                        ->middleware('permission:legal.manage_obligations|legal.manage_entities|legal.manage_jurisdictions')->name('people');

                    Route::middleware('permission:legal.manage_obligations')->group(function (): void {
                        Route::patch('{task}', [LegalTaskController::class, 'update'])
                            ->whereNumber('task')->name('update');
                        Route::post('{task}/assignment', [LegalTaskController::class, 'assign'])
                            ->whereNumber('task')->name('assign');
                    });
                });

                /*
                 * Guardrails: what this platform does about its own operations while something is
                 * on record against a company.
                 *
                 *   `legal.view`             what each operation would meet and why, what is held,
                 *                            what was decided, and what a saved policy would do.
                 *   `legal.manage_settings`  write a policy, try one, put an agreed one in force.
                 *                            None of these lets a single operation through.
                 *   `legal.approve_actions`  let a stopped operation through. It changes no policy.
                 *
                 * The two are apart so that nobody who can loosen a control can also use the gap.
                 * Both ask for the password again. Agreeing to a change, and releasing one held
                 * operation once, are ordinary approvals and are given on `approvals` above.
                 */
                Route::get('guardrail-vocabulary', [GuardrailController::class, 'vocabulary'])->name('guardrail-vocabulary');
                Route::get('entities/{entity}/guardrails', [GuardrailController::class, 'standing'])
                    ->whereNumber('entity')->name('entities.guardrails');

                Route::prefix('guardrails')->name('guardrails.')->group(function (): void {
                    Route::get('holds', [GuardrailController::class, 'holds'])->name('holds.index');
                    Route::get('decisions', [GuardrailController::class, 'decisions'])->name('decisions.index');
                    Route::get('decisions/{decision}', [GuardrailController::class, 'decision'])
                        ->whereNumber('decision')->name('decisions.show');

                    Route::get('policies', [GuardrailPolicyController::class, 'index'])->name('policies.index');
                    Route::get('policies/{policy}', [GuardrailPolicyController::class, 'show'])
                        ->whereNumber('policy')->name('policies.show');
                    Route::get('versions/{version}/dry-run', [GuardrailPolicyController::class, 'replay'])
                        ->whereNumber('version')->name('versions.dry-run');

                    // Asking for more people to look is anybody's who works on these records.
                    Route::post('decisions/{decision}/escalation', [GuardrailReleaseController::class, 'escalate'])
                        ->middleware('permission:legal.manage_obligations|legal.approve_actions')
                        ->whereNumber('decision')->name('decisions.escalate');

                    Route::middleware('permission:legal.manage_settings')->group(function (): void {
                        Route::get('policy-form', [GuardrailPolicyController::class, 'form'])->name('policies.form');
                        Route::post('dry-run', [GuardrailPolicyController::class, 'dryRun'])->name('dry-run');

                        Route::middleware('reauth')->group(function (): void {
                            Route::post('policies', [GuardrailPolicyController::class, 'store'])->name('policies.store');
                            Route::post('policies/{policy}/versions', [GuardrailPolicyController::class, 'revise'])
                                ->whereNumber('policy')->name('policies.revise');
                            Route::post('policies/{policy}/rollback', [GuardrailPolicyController::class, 'rollBack'])
                                ->whereNumber('policy')->name('policies.rollback');
                            Route::post('policies/{policy}/ending', [GuardrailPolicyController::class, 'end'])
                                ->whereNumber('policy')->name('policies.end');
                            Route::post('versions/{version}/activation', [GuardrailPolicyController::class, 'activate'])
                                ->whereNumber('version')->name('versions.activate');
                        });
                    });

                    Route::middleware(['permission:legal.approve_actions', 'reauth'])->group(function (): void {
                        Route::post('decisions/{decision}/override', [GuardrailReleaseController::class, 'override'])
                            ->whereNumber('decision')->name('decisions.override');
                        Route::post('decisions/{decision}/correction', [GuardrailReleaseController::class, 'correct'])
                            ->whereNumber('decision')->name('decisions.correct');
                        Route::post('decisions/{decision}/emergency-release', [GuardrailReleaseController::class, 'releaseInAnEmergency'])
                            ->whereNumber('decision')->name('decisions.emergency');
                        Route::post('releases/{release}/revocation', [GuardrailReleaseController::class, 'revoke'])
                            ->whereNumber('release')->name('releases.revoke');
                    });
                });

                /*
                 * Reports somebody puts together for an authority that has no form of its own here.
                 * One is a stored question; every figure in it is asked for again on behalf of
                 * whoever opens it, so these cost no more than the reports themselves do.
                 */
                Route::prefix('custom-reports')->name('custom-reports.')
                    ->middleware('permission:reports.view')
                    ->group(function (): void {
                        Route::get('/', [CustomReportController::class, 'index'])->name('index');
                        Route::post('/', [CustomReportController::class, 'store'])->name('store');
                        Route::put('{report}', [CustomReportController::class, 'update'])
                            ->whereNumber('report')->name('update');
                        Route::delete('{report}', [CustomReportController::class, 'destroy'])
                            ->whereNumber('report')->name('destroy');
                        Route::get('{report}/run', [CustomReportController::class, 'run'])
                            ->middleware('throttle:analytics')->whereNumber('report')->name('run');
                        // What its XML or JSON file looks like, for a program that has to read one.
                        Route::get('{report}/schema/{format}', [CustomReportController::class, 'shape'])
                            ->whereNumber('report')->whereIn('format', ['xml', 'json'])->name('shape');
                        Route::post('{report}/export', [CustomReportController::class, 'export'])
                            ->middleware(['permission:reports.export', 'throttle:exports', 'guardrail:export.produce,custom_report'])
                            ->whereNumber('report')->name('export');
                    });

                /*
                 * §12's closing workspace and §13's filing draft.
                 *
                 * Company-scoped, unlike the tax position next door: a close is of a set of books
                 * and a book belongs to an Odoo company, while a filing names the legal entity. A
                 * period outside this reader's company scope was never in the query, so `show`
                 * answers 404 — the shape the directory and the obligations already use.
                 *
                 *   `legal.view`                  read the catalogue, the periods, one workspace,
                 *                                 its history and its versions, and who may take
                 *                                 which part. What a close asks for is a declared
                 *                                 list, not anybody's data.
                 *   the item's own permission     record a checklist item complete. Checked in
                 *                                 `ClosingWorkspace` against the registry, not as
                 *                                 middleware: the bank item costs what a bank
                 *                                 balance costs on every other screen and the tax
                 *                                 item what tax costs, so a close cannot be a
                 *                                 cheaper address for either.
                 *   `legal.prepare_closing`       open a period, ask for missing data and settle
                 *                                 it, tie an adviser's question to the close that
                 *                                 waits for it, answer for a finding, attach a document,
                 *                                 name the reviewer, move the lifecycle, ask for a
                 *                                 review and for the approval. Opening one names
                 *                                 its company in the body, so there it is checked
                 *                                 in `ClosingWorkspace`.
                 *   being asked for something     answer that one question. Checked there too.
                 *   `legal.review_closing`, or    record the review. Checked by the approval gate,
                 *   the reviewer named            so there is no middleware here.
                 *   `legal.approve_closing`       give or refuse the final approval, with the
                 *                                 password typed again. No role ships with it: it
                 *                                 is the owner's, and theirs to give for a company.
                 *   either of the first and last  ask that a period be opened again, or that
                 *                                 something be accepted as missing. Two approvers
                 *                                 answer, on the approvals routes.
                 *
                 * The three are held for one company at a time where they were given so, and one
                 * person never takes two of them on the same period, the owner included: that is
                 * asked of the person and the period (`ClosingDuties`) and not of the permission.
                 *
                 * Nothing here submits anything. The stages are decided on the shared approval gate
                 * whichever address is used: these, or the approvals page.
                 */
                Route::prefix('closing')->name('closing.')->group(function (): void {
                    // Before `{period}`, so the literal segment is not read as an id.
                    Route::get('catalogue', [ClosingController::class, 'catalogue'])->name('catalogue');
                    Route::get('periods', [ClosingController::class, 'index'])->name('periods.index');
                    Route::get('periods/{period}', [ClosingController::class, 'show'])
                        ->whereNumber('period')->name('periods.show');
                    Route::get('periods/{period}/history', [ClosingRecordController::class, 'history'])
                        ->whereNumber('period')->name('periods.history');
                    Route::get('periods/{period}/versions/{number}', [ClosingRecordController::class, 'version'])
                        ->whereNumber('period')->whereNumber('number')->name('periods.version');
                    Route::get('authority', [ClosingRecordController::class, 'authority'])->name('authority');

                    // The company is in the body, so the permission is asked for it and not here.
                    Route::post('periods', [ClosingController::class, 'store'])->name('periods.store');

                    Route::put('periods/{period}/checklist/{item}', [ClosingController::class, 'completeItem'])
                        ->whereNumber('period')->name('checklist.complete');
                    Route::delete('periods/{period}/checklist/{item}', [ClosingController::class, 'withdrawItem'])
                        ->whereNumber('period')->name('checklist.withdraw');

                    // Whoever was asked answers, and need not prepare closings. The workspace asks.
                    Route::post('missing-data/{blocker}', [ClosingController::class, 'settleMissingData'])
                        ->whereNumber('blocker')->name('missing-data.settle');

                    Route::middleware('permission:legal.prepare_closing')->group(function (): void {
                        Route::patch('periods/{period}', [ClosingController::class, 'moveState'])
                            ->whereNumber('period')->middleware('guardrail:closing.advance')->name('periods.state');
                        Route::get('periods/{period}/missing-data/people', [ClosingController::class, 'peopleToAsk'])
                            ->whereNumber('period')->name('missing-data.people');
                        Route::post('periods/{period}/missing-data', [ClosingController::class, 'raiseMissingData'])
                            ->whereNumber('period')->name('missing-data.store');
                        // What an adviser from outside asked for, and whether this close waits for it. The
                        // answer is given under their engagement.
                        Route::put('periods/{period}/adviser-requests/{adviceRequest}', [ClosingController::class, 'awaitRequest'])
                            ->whereNumber(['period', 'adviceRequest'])->name('adviser-requests.tie');
                        Route::delete('periods/{period}/adviser-requests/{adviceRequest}', [ClosingController::class, 'awaitNoLonger'])
                            ->whereNumber(['period', 'adviceRequest'])->name('adviser-requests.untie');
                        Route::post('periods/{period}/review', [ClosingController::class, 'requestReview'])
                            ->whereNumber('period')->name('review.request');
                    });

                    Route::get('periods/{period}/packages', [ClosingPackageController::class, 'index'])
                        ->whereNumber('period')->name('packages.index');
                    Route::post('periods/{period}/packages', [ClosingPackageController::class, 'store'])
                        ->middleware(['throttle:exports', 'guardrail:export.produce,closing_package'])
                        ->whereNumber('period')->name('packages.store');
                    Route::get('packages/{package}/download', [ClosingPackageController::class, 'download'])
                        ->whereNumber('package')->name('packages.download');
                    Route::get('periods/{period}/tax-working-paper', [ClosingFiguresController::class, 'taxWorkingPaper'])
                        ->whereNumber('period')->name('tax-working-paper');
                    Route::get('periods/{period}/bank-and-cash', [ClosingFiguresController::class, 'bankAndCash'])
                        ->whereNumber('period')->name('bank-and-cash');
                    Route::get('periods/{period}/tax', [ClosingFiguresController::class, 'tax'])
                        ->whereNumber('period')->name('tax');

                    Route::get('periods/{period}/documents', [ClosingDocumentController::class, 'index'])
                        ->whereNumber('period')->name('documents.index');
                    // By id alone, so somebody who attached a file and has since lost the company is
                    // told it is withheld instead of being told it never existed.
                    Route::get('documents/{document}', [ClosingDocumentController::class, 'show'])
                        ->whereNumber('document')->name('documents.show');
                    Route::get('documents/{document}/download', [ClosingDocumentController::class, 'download'])
                        ->whereNumber('document')->name('documents.download');

                    Route::middleware('permission:legal.prepare_closing')->group(function (): void {
                        Route::get('periods/{period}/reviewers', [ClosingDecisionController::class, 'reviewers'])
                            ->whereNumber('period')->name('reviewers');
                        Route::put('periods/{period}/reviewer', [ClosingDecisionController::class, 'assignReviewer'])
                            ->whereNumber('period')->name('reviewer.assign');
                        Route::put('periods/{period}/findings/{check}/explanation', [ClosingDecisionController::class, 'explain'])
                            ->whereNumber('period')->name('findings.explain');
                        Route::delete('periods/{period}/findings/{check}/explanation', [ClosingDecisionController::class, 'withdrawExplanation'])
                            ->whereNumber('period')->name('findings.withdraw');
                        Route::post('periods/{period}/documents', [ClosingDocumentController::class, 'store'])
                            ->whereNumber('period')->name('documents.store');
                        Route::delete('documents/{document}', [ClosingDocumentController::class, 'destroy'])
                            ->whereNumber('document')->name('documents.destroy');
                        // Asking for the approval grants nothing. Giving it does.
                        Route::post('periods/{period}/approval', [ClosingController::class, 'requestApproval'])
                            ->whereNumber('period')->name('approval.request');
                    });

                    Route::post('periods/{period}/review/decision', [ClosingDecisionController::class, 'decideReview'])
                        ->whereNumber('period')->middleware(['reauth', 'guardrail:approval.grant,'.ApprovalOperation::CLOSING_REVIEW])->name('review.decide');

                    // The grant no shipped role carries, and the password typed again.
                    Route::post('periods/{period}/approval/decision', [ClosingDecisionController::class, 'decideApproval'])
                        ->whereNumber('period')->middleware(['permission:legal.approve_closing', 'reauth', 'guardrail:approval.grant,'.ApprovalOperation::CLOSING_APPROVE])
                        ->name('approval.decide');

                    // Asked for by whoever finds the mistake, and answered by two approvers.
                    Route::middleware('permission:legal.prepare_closing|legal.approve_closing')->group(function (): void {
                        Route::post('periods/{period}/reopening', [ClosingController::class, 'reopen'])
                            ->whereNumber('period')->middleware(['reauth', 'guardrail:closing.reopen'])->name('reopen');
                        Route::post('periods/{period}/exceptions', [ClosingDecisionController::class, 'askException'])
                            ->whereNumber('period')->name('exceptions.ask');
                    });
                });

                /*
                 * The filing register, from opening a filing to recording what the authority said.
                 *
                 *   `legal.view`                   read the register and one filing. What it says is
                 *                                  withheld from whoever may not read the reports
                 *                                  its figures come from.
                 *   `tax.prepare_returns`          open one, fill it in, make its document, ask for
                 *                                  its two signatures, record that it was handed in
                 *                                  and what was heard back, and amend it. The review
                 *                                  too, by somebody else who can prepare one.
                 *   `tax.approve_returns`          give or refuse the final approval, ask for an act
                 *                                  of sending, and send.
                 *   `legal.approve_actions`        send, besides. Nothing leaves this centre without
                 *                                  it, whatever else it is about.
                 *   `tax.export`                   take its document away, where tax is in it.
                 *   `legal.manage_jurisdictions`   describe a form or a taxonomy, and record and
                 *                                  confirm an authority's address.
                 *   `legal.approve_rules`          withdraw a form or a taxonomy. Approving one is
                 *                                  done with every other approval.
                 *   `legal.manage_settings`        let this platform talk to an address.
                 *
                 * `submit` is the only route in this centre that could make something leave, and as
                 * shipped it always refuses: see `SubmissionGate`.
                 */
                Route::get('entities/{entity}/filing-options', [FilingController::class, 'options'])
                    ->whereNumber('entity')->name('entities.filing-options');

                Route::prefix('filings')->name('filings.')->group(function (): void {
                    Route::get('/', [FilingController::class, 'index'])->name('index');
                    Route::get('{filing}', [FilingController::class, 'show'])->whereNumber('filing')->name('show');
                    Route::get('documents/{document}/download', [FilingDocumentController::class, 'download'])
                        ->whereNumber('document')->name('documents.download');
                    Route::get('{filing}/submission', [FilingSubmissionController::class, 'gate'])
                        ->whereNumber('filing')->name('submission.gate');

                    Route::middleware('permission:tax.prepare_returns')->group(function (): void {
                        Route::post('/', [FilingController::class, 'store'])->name('store');
                        Route::patch('{filing}', [FilingController::class, 'update'])->whereNumber('filing')->name('update');
                        Route::put('{filing}/answers', [FilingController::class, 'answers'])->whereNumber('filing')->name('answers');
                        Route::post('{filing}/documents', [FilingDocumentController::class, 'store'])
                            ->middleware(['throttle:exports', 'guardrail:export.produce,filing_document'])
                            ->whereNumber('filing')->name('documents.store');
                        Route::post('{filing}/review', [FilingDecisionController::class, 'requestReview'])
                            ->whereNumber('filing')->name('review.request');
                        Route::post('{filing}/approval', [FilingDecisionController::class, 'requestApproval'])
                            ->whereNumber('filing')->name('approval.request');
                        Route::post('{filing}/submissions', [FilingSubmissionController::class, 'store'])
                            ->whereNumber('filing')->name('submissions.store');
                        Route::put('submissions/{submission}/receipt', [FilingSubmissionController::class, 'receipt'])
                            ->whereNumber('submission')->name('submissions.receipt');
                        Route::put('submissions/{submission}/outcome', [FilingSubmissionController::class, 'outcome'])
                            ->whereNumber('submission')->name('submissions.outcome');
                        Route::post('{filing}/amendments', [FilingController::class, 'amend'])
                            ->whereNumber('filing')->name('amendments.store');

                        Route::post('{filing}/review/decision', [FilingDecisionController::class, 'decideReview'])
                            ->whereNumber('filing')->middleware(['reauth', 'guardrail:approval.grant,'.ApprovalOperation::FILING_REVIEW])->name('review.decide');
                    });

                    Route::middleware('permission:tax.approve_returns')->group(function (): void {
                        Route::post('{filing}/approval/decision', [FilingDecisionController::class, 'decideApproval'])
                            ->whereNumber('filing')->middleware(['reauth', 'guardrail:approval.grant,'.ApprovalOperation::FILING_APPROVE])->name('approval.decide');
                        Route::post('{filing}/external-approval', [FilingSubmissionController::class, 'requestSending'])
                            ->whereNumber('filing')->name('external-approval.request');
                        // The password is asked for in the action, once nothing else is missing.
                        Route::post('{filing}/submit', [FilingSubmissionController::class, 'submit'])
                            ->whereNumber('filing')->middleware('permission:legal.approve_actions')->name('submit');
                        Route::post('submissions/{submission}/check', [FilingSubmissionController::class, 'check'])
                            ->whereNumber('submission')->name('submissions.check');
                    });
                });

                Route::prefix('filing-forms')->name('filing-forms.')->group(function (): void {
                    Route::get('/', [FilingFormController::class, 'index'])->name('index');
                    Route::get('vocabulary', [FilingFormController::class, 'vocabulary'])->name('vocabulary');
                    Route::get('{form}', [FilingFormController::class, 'show'])->whereNumber('form')->name('show');

                    Route::middleware('permission:legal.manage_jurisdictions')->group(function (): void {
                        Route::post('/', [FilingFormController::class, 'store'])->name('store');
                        Route::patch('{form}', [FilingFormController::class, 'update'])->whereNumber('form')->name('update');
                        Route::delete('{form}', [FilingFormController::class, 'destroy'])->whereNumber('form')->name('destroy');
                        Route::post('{form}/approval', [FilingFormController::class, 'requestApproval'])
                            ->whereNumber('form')->name('approval.request');
                    });

                    Route::post('{form}/retirement', [FilingFormController::class, 'retire'])
                        ->middleware(['permission:legal.approve_rules', 'reauth'])
                        ->whereNumber('form')->name('retire');
                });

                Route::prefix('filing-layouts')->name('filing-layouts.')->group(function (): void {
                    Route::get('/', [FilingLayoutController::class, 'index'])->name('index');
                    Route::get('{layout}', [FilingLayoutController::class, 'show'])->whereNumber('layout')->name('show');
                    Route::get('{layout}/preview', [FilingLayoutController::class, 'preview'])->whereNumber('layout')->name('preview');

                    Route::middleware('permission:legal.manage_jurisdictions')->group(function (): void {
                        Route::post('/', [FilingLayoutController::class, 'store'])->name('store');
                        Route::patch('{layout}', [FilingLayoutController::class, 'update'])->whereNumber('layout')->name('update');
                        Route::delete('{layout}', [FilingLayoutController::class, 'destroy'])->whereNumber('layout')->name('destroy');
                        Route::post('{layout}/approval', [FilingLayoutController::class, 'requestApproval'])
                            ->whereNumber('layout')->name('approval.request');
                        Route::post('{layout}/files', [FilingLayoutController::class, 'upload'])
                            ->middleware('scanned')->whereNumber('layout')->name('files.store');
                        Route::delete('{layout}/files/{schema}', [FilingLayoutController::class, 'removeUpload'])
                            ->whereNumber('layout')->whereNumber('schema')->name('files.destroy');
                    });

                    Route::post('{layout}/retirement', [FilingLayoutController::class, 'retire'])
                        ->middleware(['permission:legal.approve_rules', 'reauth'])
                        ->whereNumber('layout')->name('retire');
                });

                Route::prefix('taxonomies')->name('taxonomies.')->group(function (): void {
                    Route::get('/', [FilingTaxonomyController::class, 'index'])->name('index');
                    Route::get('{taxonomy}', [FilingTaxonomyController::class, 'show'])->whereNumber('taxonomy')->name('show');
                    Route::get('{taxonomy}/concepts', [FilingTaxonomyController::class, 'concepts'])
                        ->whereNumber('taxonomy')->name('concepts');
                    Route::get('{taxonomy}/breakdown', [FilingTaxonomyController::class, 'breakdown'])
                        ->whereNumber('taxonomy')->name('breakdown');

                    Route::middleware('permission:legal.manage_jurisdictions')->group(function (): void {
                        Route::post('/', [FilingTaxonomyController::class, 'store'])->name('store');
                        Route::patch('{taxonomy}', [FilingTaxonomyController::class, 'update'])->whereNumber('taxonomy')->name('update');
                        Route::delete('{taxonomy}', [FilingTaxonomyController::class, 'destroy'])->whereNumber('taxonomy')->name('destroy');
                        Route::post('{taxonomy}/approval', [FilingTaxonomyController::class, 'requestApproval'])
                            ->whereNumber('taxonomy')->name('approval.request');
                        Route::post('{taxonomy}/parts', [FilingTaxonomyController::class, 'upload'])
                            ->middleware('scanned')->whereNumber('taxonomy')->name('parts.store');
                        Route::delete('{taxonomy}/parts/{part}', [FilingTaxonomyController::class, 'removeUpload'])
                            ->whereNumber('taxonomy')->whereNumber('part')->name('parts.destroy');
                        Route::put('{taxonomy}/mappings', [FilingTaxonomyController::class, 'map'])
                            ->whereNumber('taxonomy')->name('mappings.set');
                        Route::delete('{taxonomy}/mappings/{mapping}', [FilingTaxonomyController::class, 'unmap'])
                            ->whereNumber('taxonomy')->whereNumber('mapping')->name('mappings.destroy');
                    });

                    Route::post('{taxonomy}/retirement', [FilingTaxonomyController::class, 'retire'])
                        ->middleware(['permission:legal.approve_rules', 'reauth'])
                        ->whereNumber('taxonomy')->name('retire');
                });

                Route::prefix('filing-connections')->name('filing-connections.')->group(function (): void {
                    Route::get('/', [FilingConnectionController::class, 'index'])->name('index');

                    Route::middleware('permission:legal.manage_jurisdictions')->group(function (): void {
                        Route::post('/', [FilingConnectionController::class, 'store'])->name('store');
                        Route::post('{endpoint}/verification', [FilingConnectionController::class, 'verify'])
                            ->whereNumber('endpoint')->name('verify');
                        Route::delete('{endpoint}', [FilingConnectionController::class, 'destroy'])
                            ->whereNumber('endpoint')->name('destroy');
                    });

                    Route::post('{endpoint}/permission', [FilingConnectionController::class, 'allow'])
                        ->middleware(['permission:legal.manage_settings', 'reauth'])
                        ->whereNumber('endpoint')->name('allow');
                });

                /*
                 * §13's filing draft: the tax position shaped like a submission to an authority.
                 *
                 * A read, and deliberately a read: nothing is produced, stored or sent. Where a
                 * figure the statement needs is unavailable the draft is refused with every missing
                 * figure named — a government statement must never carry a nought that stands in for
                 * an unknown. External submission is disabled and the payload says so.
                 *
                 * Under the entity, like the tax position it is built from, because the entity is
                 * what files. The two figure permissions are resolved by `TaxDisclosure` rather than
                 * applied as middleware, so a reader holding one half gets that half and the other
                 * named: a figure that vanishes reads as nought.
                 */
                Route::get('entities/{entity}/filing-draft', [ClosingController::class, 'filingDraft'])
                    ->whereNumber('entity')->name('entities.filing-draft');

                // The closed grammar itself: operators, input types, outcome fields per kind. A
                // catalogue of what a rule may say, not of anybody's data, so it costs nothing beyond
                // `legal.view`. Flat rather than nested under a pack, because it is the same grammar
                // for every country and a client needs it before it has chosen one.
                Route::get('rule-grammar', [LegalRuleController::class, 'grammar'])->name('rule-grammar');

                // One version of a rule whole, by the number a trace, a duty or an approval carries.
                Route::get('rule-versions/{version}', [RuleSheetController::class, 'show'])
                    ->whereNumber('version')->name('rule-versions.show');

                // What is held for one jurisdiction, topic by topic, including the topics nobody has
                // researched. §4: no coverage means unknown, not compliance — so an unresearched topic
                // appears in the list saying so, rather than being absent from a list a reader could
                // mistake for complete.
                Route::get('jurisdictions/{jurisdiction}/coverage', [CountryPackController::class, 'coverage'])
                    ->whereNumber('jurisdiction')->name('jurisdictions.coverage');

                /*
                 * Products in their markets.
                 *
                 *   `legal.view`                  the matrix, one product, one file, the batches. A
                 *                                 party's name is masked in the answer unless the
                 *                                 reader holds `legal.view_sensitive_parties`.
                 *   `legal.manage_documents`      keep the file: papers, parties, sites, labels,
                 *                                 compositions, claims, safety documents.
                 *   `legal.manage_obligations`    record a report of harm, run a recall.
                 *   `legal.view_adverse_events`   read who was harmed and assess the report.
                 *   `legal.approve_actions`       decide a verdict on a claim, and let a person use
                 *                                 a text drafted about a recall.
                 */
                Route::get('choices/view', [LegalChoiceController::class, 'view'])->name('choices.view');
                Route::get('choices/accepted-texts', [LegalChoiceController::class, 'acceptedTexts'])->name('choices.accepted-texts');

                Route::get('product-vocabulary', [LegalProductController::class, 'vocabulary'])->name('product-vocabulary');
                Route::get('product-summary', [LegalProductController::class, 'summary'])->name('products.summary');
                Route::get('product-priorities', [LegalProductPriorityController::class, 'index'])->name('products.priorities');
                Route::get('products', [LegalProductController::class, 'index'])->name('products.index');
                Route::get('products/{product}', [LegalProductController::class, 'show'])->whereNumber('product')->name('products.show');
                Route::get('products/{product}/batches', [LegalProductController::class, 'batches'])->whereNumber('product')->name('products.batches');
                Route::get('product-files/{profile}', [LegalProductFileController::class, 'show'])->whereNumber('profile')->name('product-files.show');
                Route::get('product-parties', [LegalProductPartyController::class, 'index'])->name('product-parties.index');
                Route::get('product-adverse-events', [LegalProductSafetyController::class, 'index'])->name('product-adverse-events.index');
                Route::get('product-adverse-events/{event}', [LegalProductSafetyController::class, 'show'])->whereNumber('event')->name('product-adverse-events.show');
                Route::get('product-recalls', [LegalProductRecallController::class, 'index'])->name('product-recalls.index');
                Route::get('product-recalls/{recall}', [LegalProductRecallController::class, 'show'])->whereNumber('recall')->name('product-recalls.show');

                Route::middleware('permission:legal.manage_documents')
                    ->whereNumber(['product', 'entity', 'party', 'site', 'certificate', 'claim', 'profile', 'record', 'held', 'class'])
                    ->group(function (): void {
                        Route::post('products/{product}/files', [LegalProductFileController::class, 'store'])->name('products.files.store');
                        Route::post('products/{product}/formulations', [LegalProductController::class, 'storeFormulation'])->name('products.formulations.store');
                        Route::post('products/{product}/claims', [LegalProductController::class, 'storeClaim'])->name('products.claims.store');
                        Route::post('product-claims/{claim}/retire', [LegalProductController::class, 'retireClaim'])->name('product-claims.retire');

                        Route::post('entities/{entity}/product-parties', [LegalProductPartyController::class, 'store'])->name('entities.product-parties.store');
                        Route::post('product-parties/{party}/sites', [LegalProductPartyController::class, 'storeSite'])->name('product-parties.sites.store');
                        Route::post('product-sites/{site}/certificates', [LegalProductPartyController::class, 'storeCertificate'])->name('product-sites.certificates.store');
                        Route::patch('product-site-certificates/{certificate}', [LegalProductPartyController::class, 'withdrawCertificate'])->name('product-site-certificates.withdraw');

                        Route::prefix('product-files/{profile}')->name('product-files.')->group(function (): void {
                            Route::patch('/', [LegalProductFileController::class, 'update'])->name('update');
                            Route::post('classifications', [LegalProductFileController::class, 'storeClass'])->name('classifications.store');
                            Route::patch('classifications/{class}', [LegalProductFileController::class, 'endClass'])->name('classifications.end');
                            Route::post('documents', [LegalProductFileController::class, 'storeDocument'])->name('documents.store');
                            Route::patch('documents/{record}', [LegalProductFileController::class, 'updateDocument'])->name('documents.update');
                            Route::post('parties', [LegalProductFileController::class, 'storeParty'])->name('parties.store');
                            Route::patch('parties/{held}', [LegalProductFileController::class, 'endParty'])->name('parties.end');
                            Route::post('site-certificates', [LegalProductFileController::class, 'coverWithCertificate'])->name('site-certificates.store');
                            Route::post('labels', [LegalProductFileController::class, 'storeLabel'])->name('labels.store');
                            Route::post('safety-documents', [LegalProductFileController::class, 'storeSafetyDocument'])->name('safety-documents.store');
                            Route::post('import-restrictions', [LegalProductFileController::class, 'storeRestriction'])->name('import-restrictions.store');
                            Route::post('claims/{claim}/verdicts', [LegalProductFileController::class, 'storeVerdict'])->name('verdicts.store');
                        });
                    });

                // A letter to the authority about either, which costs what every letter costs.
                Route::middleware('permission:legal.manage_documents')->whereNumber(['event', 'recall'])->group(function (): void {
                    Route::post('product-adverse-events/{event}/letters', [LegalProductCaseLetterController::class, 'aboutAReport'])
                        ->middleware('permission:legal.view_adverse_events')->name('product-adverse-events.letters.store');
                    Route::post('product-recalls/{recall}/letters', [LegalProductCaseLetterController::class, 'aboutARecall'])
                        ->name('product-recalls.letters.store');
                });

                Route::middleware('permission:legal.manage_obligations')
                    ->whereNumber(['event', 'recall', 'text', 'profile'])
                    ->group(function (): void {
                        Route::post('product-adverse-events', [LegalProductSafetyController::class, 'store'])->name('product-adverse-events.store');
                        Route::prefix('product-adverse-events/{event}')->name('product-adverse-events.')
                            ->middleware('permission:legal.view_adverse_events')->group(function (): void {
                                Route::patch('/', [LegalProductSafetyController::class, 'update'])->name('update');
                                Route::post('corrections', [LegalProductSafetyController::class, 'correct'])->name('corrections.store');
                                Route::post('tasks', [LegalProductSafetyController::class, 'storeTask'])->name('tasks.store');
                            });

                        Route::post('product-files/{profile}/tasks', [LegalProductFileController::class, 'storeTask'])->name('product-files.tasks.store');

                        Route::post('product-recalls', [LegalProductRecallController::class, 'store'])->name('product-recalls.store');
                        Route::prefix('product-recalls/{recall}')->name('product-recalls.')->group(function (): void {
                            Route::patch('/', [LegalProductRecallController::class, 'update'])->name('update');
                            Route::post('tasks', [LegalProductRecallController::class, 'storeTask'])->name('tasks.store');
                            Route::post('texts', [LegalProductRecallController::class, 'storeText'])->name('texts.store');
                            Route::post('texts/{text}/withdraw', [LegalProductRecallController::class, 'withdrawText'])->name('texts.withdraw');
                        });
                    });

                Route::middleware(['permission:legal.approve_actions', 'reauth'])
                    ->whereNumber(['profile', 'verdict', 'recall', 'text'])
                    ->group(function (): void {
                        Route::prefix('product-files/{profile}/verdicts/{verdict}')->name('product-files.verdicts.')->group(function (): void {
                            Route::post('decision-request', [LegalProductFileController::class, 'requestVerdictDecision'])->name('decision-request');
                            Route::post('approve', [LegalProductFileController::class, 'approveVerdict'])->name('approve');
                            Route::post('reject', [LegalProductFileController::class, 'rejectVerdict'])->name('reject');
                        });
                        Route::prefix('product-recalls/{recall}/texts/{text}')->name('product-recalls.texts.')->group(function (): void {
                            Route::post('approval-request', [LegalProductRecallController::class, 'requestTextApproval'])->name('approval-request');
                            Route::post('approve', [LegalProductRecallController::class, 'approveText'])->name('approve');
                        });
                    });

                /*
                 * What a business does, where it deals, and what that brings with it.
                 *
                 *   `legal.view`              one entity's activities, markets and requirements, and
                 *                             what is held about each activity in each country.
                 *   `legal.manage_entities`   record an activity or a market, confirm it against a
                 *                             document, and say when it stopped.
                 */
                Route::get('activity-coverage', [LegalIndustryController::class, 'coverage'])->name('activity-coverage');
                Route::prefix('entities/{entity}/activities')->name('entities.activities.')
                    ->whereNumber(['entity', 'fact'])
                    ->group(function (): void {
                        Route::get('/', [LegalIndustryController::class, 'index'])->name('index');

                        Route::middleware('permission:legal.manage_entities')->group(function (): void {
                            Route::post('/', [LegalIndustryController::class, 'store'])->name('store');
                            Route::post('{fact}/confirmation', [LegalIndustryController::class, 'confirm'])->name('confirm');
                            Route::post('{fact}/end', [LegalIndustryController::class, 'end'])->name('end');
                        });
                    });

                /*
                 * Business across a border: each supply, what is recorded about it and what the
                 * approved rules make of it; and what the entity has on the ground abroad.
                 *
                 *   `legal.view`                read. The customer's name and the amount cost
                 *                               `legal.view_sensitive_parties` and `finance.view`.
                 *   `legal.manage_obligations`  record, confirm and end what is known, and put the
                 *                               questions to the rules.
                 *   `legal.approve_actions`     record a conclusion on an establishment abroad.
                 */
                Route::prefix('entities/{entity}/crossings')->name('entities.crossings.')
                    ->whereNumber(['entity', 'invoice', 'class', 'record', 'classification'])
                    ->group(function (): void {
                        Route::get('/', [LegalCrossingController::class, 'index'])->name('index');
                        Route::get('documents/{invoice}', [LegalCrossingController::class, 'showDocument'])->name('documents.show');
                        Route::get('classes/{class}', [LegalCrossingController::class, 'showClass'])->name('classes.show');
                        Route::get('classifications', [LegalCrossingController::class, 'classifications'])->name('classifications.index');

                        Route::middleware('permission:legal.manage_obligations')->group(function (): void {
                            Route::post('documents/{invoice}/description', [LegalCrossingController::class, 'describeDocument'])->name('documents.describe');
                            Route::post('documents/{invoice}/determination', [LegalCrossingController::class, 'determineDocument'])->name('documents.determine');
                            Route::post('classes', [LegalCrossingController::class, 'describeClass'])->name('classes.describe');
                            Route::post('classes/{class}/determination', [LegalCrossingController::class, 'determineClass'])->name('classes.determine');
                            Route::post('records/{record}/confirmation', [LegalCrossingController::class, 'confirm'])->name('records.confirm');
                            Route::post('records/{record}/end', [LegalCrossingController::class, 'end'])->name('records.end');
                            Route::post('classifications', [LegalCrossingController::class, 'classify'])->name('classifications.store');
                            Route::post('classifications/{classification}/confirmation', [LegalCrossingController::class, 'confirmClassification'])->name('classifications.confirm');
                        });
                    });

                // Sales and payments by country, and dealings with the owner's other entities. Each part
                // costs its own `finance` permission, which the answer says part by part.
                Route::get('entities/{entity}/dealings', [LegalDealingController::class, 'index'])->whereNumber('entity')->name('entities.dealings.index');
                Route::get('entities/{entity}/dealings/records', [LegalDealingController::class, 'records'])->whereNumber('entity')->name('entities.dealings.records');
                Route::get('entities/{entity}/dealings/traded', [LegalDealingController::class, 'traded'])->whereNumber('entity')->name('entities.dealings.traded');

                Route::prefix('entities/{entity}/related-parties')->name('entities.related-parties.')
                    ->whereNumber(['entity', 'party', 'fact', 'link'])
                    ->group(function (): void {
                        Route::get('/', [LegalRelatedPartyController::class, 'index'])->name('index');
                        Route::get('transactions', [LegalRelatedPartyController::class, 'transactions'])->name('transactions');
                        Route::get('{party}/ledgers', [LegalRelatedPartyController::class, 'ledgers'])->name('ledgers');

                        Route::middleware('permission:legal.manage_entities')->group(function (): void {
                            Route::get('counterparties', [LegalRelatedPartyController::class, 'counterparties'])
                                ->middleware('permission:legal.view_sensitive_parties')->name('counterparties');
                            Route::post('/', [LegalRelatedPartyController::class, 'store'])->name('store');
                            Route::post('{party}/confirmation', [LegalRelatedPartyController::class, 'confirm'])->name('confirm');
                            Route::post('{party}/end', [LegalRelatedPartyController::class, 'end'])->name('end');
                            Route::post('{party}/facts', [LegalRelatedPartyController::class, 'learn'])->name('facts.store');
                            Route::post('{party}/facts/{fact}/confirmation', [LegalRelatedPartyController::class, 'confirmFact'])->name('facts.confirm');
                            Route::post('{party}/facts/{fact}/end', [LegalRelatedPartyController::class, 'endFact'])->name('facts.end');
                        });

                        Route::middleware('permission:legal.manage_obligations')->group(function (): void {
                            Route::post('{party}/pairs', [LegalRelatedPartyController::class, 'pair'])->name('pairs.store');
                            Route::delete('{party}/pairs/{link}', [LegalRelatedPartyController::class, 'unpair'])->name('pairs.destroy');
                        });
                    });

                Route::prefix('entities/{entity}/arrangements')->name('entities.arrangements.')
                    ->whereNumber(['entity', 'arrangement', 'entry', 'paper'])
                    ->group(function (): void {
                        Route::get('/', [LegalArrangementController::class, 'index'])->name('index');
                        Route::get('{arrangement}', [LegalArrangementController::class, 'show'])->name('show');

                        Route::middleware('permission:legal.manage_obligations')->group(function (): void {
                            Route::post('/', [LegalArrangementController::class, 'store'])->name('store');
                            Route::patch('{arrangement}', [LegalArrangementController::class, 'update'])->name('update');
                            Route::post('{arrangement}/entries', [LegalArrangementController::class, 'enter'])->name('entries.store');
                            Route::delete('{arrangement}/entries/{entry}', [LegalArrangementController::class, 'strike'])->name('entries.destroy');
                            Route::post('{arrangement}/evidence', [LegalArrangementController::class, 'attach'])->name('evidence.store');
                            Route::delete('{arrangement}/evidence/{paper}', [LegalArrangementController::class, 'detach'])->name('evidence.destroy');
                        });

                        // What is to be held back from one payment under it: a tax worked out, not a paper filed.
                        Route::post('{arrangement}/withholding', [LegalArrangementController::class, 'withholding'])
                            ->middleware('permission:tax.prepare_calculations')->name('withholding');
                    });

                Route::prefix('entities/{entity}/transfer-pricing')->name('entities.transfer-pricing.')
                    ->whereNumber(['entity', 'workpaper'])
                    ->group(function (): void {
                        Route::get('/', [LegalTransferPricingController::class, 'index'])->name('index');
                        Route::get('{workpaper}', [LegalTransferPricingController::class, 'show'])->name('show');
                        Route::post('{workpaper}/export', [LegalTransferPricingController::class, 'export'])
                            ->middleware(['permission:reports.export', 'permission:finance.view', 'throttle:exports', 'guardrail:export.produce,transfer_pricing_workpaper'])->name('export');

                        Route::middleware('permission:tax.prepare_calculations')->group(function (): void {
                            Route::post('/', [LegalTransferPricingController::class, 'store'])->name('store');
                            Route::patch('{workpaper}', [LegalTransferPricingController::class, 'update'])->name('update');
                            Route::post('{workpaper}/approval-request', [LegalTransferPricingController::class, 'requestApproval'])->name('approval.request');
                        });

                        Route::post('{workpaper}/approval', [LegalTransferPricingController::class, 'approve'])
                            ->middleware(['permission:tax.review_calculations', 'reauth'])->name('approve');
                    });

                Route::prefix('treaties')->name('treaties.')->whereNumber(['treaty', 'version'])->group(function (): void {
                    Route::get('/', [LegalTreatyController::class, 'index'])->name('index');
                    Route::get('coverage', [LegalTreatyController::class, 'coverage'])->name('coverage');

                    Route::middleware('permission:legal.manage_jurisdictions')->group(function (): void {
                        Route::post('/', [LegalTreatyController::class, 'store'])->name('store');
                        Route::post('{treaty}/versions', [LegalTreatyController::class, 'draft'])->name('versions.store');
                        Route::put('{treaty}/versions/{version}', [LegalTreatyController::class, 'redraft'])->name('versions.update');
                        Route::post('{treaty}/versions/{version}/verification', [LegalTreatyController::class, 'verify'])->name('versions.verify');
                        Route::post('{treaty}/versions/{version}/activation-request', [LegalTreatyController::class, 'requestActivation'])->name('versions.activation.request');
                    });

                    Route::middleware(['permission:legal.approve_rules', 'reauth'])->group(function (): void {
                        Route::post('{treaty}/versions/{version}/activation', [LegalTreatyController::class, 'activate'])->name('versions.activate');
                        Route::post('{treaty}/versions/{version}/withdrawal', [LegalTreatyController::class, 'withdraw'])->name('versions.withdraw');
                    });
                });

                // What each entity owes, one beside another. There is no figure for all of them.
                Route::get('group-comparison', LegalGroupComparisonController::class)->name('group-comparison');

                Route::prefix('intercompany-links')->name('intercompany-links.')->whereNumber('relationship')->group(function (): void {
                    Route::get('/', [LegalIntercompanyController::class, 'index'])->name('index');
                    Route::post('/', [LegalIntercompanyController::class, 'store'])->middleware('permission:legal.manage_entities')->name('store');

                    Route::middleware('permission:legal.approve_actions')->group(function (): void {
                        Route::post('{relationship}/approval', [LegalIntercompanyController::class, 'approve'])->middleware('reauth')->name('approve');
                        Route::post('{relationship}/revocation', [LegalIntercompanyController::class, 'revoke'])->name('revoke');
                    });
                });

                Route::prefix('entities/{entity}/presences')->name('entities.presences.')
                    ->whereNumber(['entity', 'presence', 'determination'])
                    ->group(function (): void {
                        Route::get('/', [LegalPresenceController::class, 'index'])->name('index');

                        Route::middleware('permission:legal.manage_obligations')->group(function (): void {
                            Route::post('/', [LegalPresenceController::class, 'store'])->name('store');
                            Route::post('determination', [LegalPresenceController::class, 'determine'])->name('determine');
                            Route::post('{presence}/confirmation', [LegalPresenceController::class, 'confirm'])->name('confirm');
                            Route::post('{presence}/end', [LegalPresenceController::class, 'end'])->name('end');
                        });

                        Route::middleware(['permission:legal.approve_actions', 'reauth'])->group(function (): void {
                            Route::post('answers/{determination}/conclusion-request', [LegalPresenceController::class, 'requestConclusion'])->name('conclusion.request');
                            Route::post('answers/{determination}/conclusion', [LegalPresenceController::class, 'conclude'])->name('conclusion.store');
                        });
                    });

                // Every date that already stands on a record, read where it is kept.
                Route::get('calendar', [LegalCalendarController::class, 'index'])->name('calendar');

                // What waits for the person asking. Whoever holds a task says how far along it is, on
                // `legal.view` alone, because work can be given to somebody who may only read.
                Route::get('inbox', [LegalInboxController::class, 'index'])->name('inbox');
                Route::get('inbox/everybody', [LegalInboxController::class, 'everybodys'])->name('inbox.everybody');
                Route::post('inbox/tasks/{task}/progress', [LegalInboxController::class, 'progress'])
                    ->whereNumber('task')->name('inbox.tasks.progress');

                // Work that comes round again. Each turn opens one task and asks again who may.
                Route::prefix('standing-tasks')->name('standing-tasks.')->group(function (): void {
                    Route::get('/', [StandingTaskController::class, 'index'])->name('index');

                    Route::middleware('permission:legal.manage_obligations')->group(function (): void {
                        Route::post('/', [StandingTaskController::class, 'store'])->name('store');
                        Route::put('{standing}', [StandingTaskController::class, 'update'])
                            ->whereNumber('standing')->name('update');
                        Route::delete('{standing}', [StandingTaskController::class, 'destroy'])
                            ->whereNumber('standing')->name('destroy');
                    });
                });

                // The days nobody works somewhere, with where each was read. A date is never moved by
                // them: what happens to a deadline on a holiday is for the rule that set it.
                Route::get('jurisdictions/{jurisdiction}/holidays', [LegalHolidayController::class, 'index'])
                    ->whereNumber('jurisdiction')->name('jurisdictions.holidays.index');
                Route::middleware('permission:legal.manage_jurisdictions')->group(function (): void {
                    Route::put('jurisdictions/{jurisdiction}/holidays/{year}', [LegalHolidayController::class, 'record'])
                        ->whereNumber('jurisdiction')->where('year', '(19|20|21)[0-9]{2}')->name('jurisdictions.holidays.record');
                    Route::put('jurisdictions/{jurisdiction}/weekend', [LegalHolidayController::class, 'weekend'])
                        ->whereNumber('jurisdiction')->name('jurisdictions.weekend');
                });

                // The exchange rates the authority of a place publishes, copied from its paper and apart
                // from those of the books. A rule that asks for them is worked out with nothing else.
                Route::prefix('jurisdictions/{jurisdiction}/exchange-rates')->name('jurisdictions.exchange-rates.')
                    ->whereNumber(['jurisdiction', 'list'])
                    ->group(function (): void {
                        Route::get('/', [LegalExchangeRateController::class, 'index'])->name('index');

                        Route::middleware('permission:legal.manage_jurisdictions')->group(function (): void {
                            Route::post('/', [LegalExchangeRateController::class, 'store'])->name('store');
                            Route::put('{list}', [LegalExchangeRateController::class, 'update'])->name('update');
                        });

                        Route::middleware('permission:legal.approve_rules')->group(function (): void {
                            Route::post('{list}/approve', [LegalExchangeRateController::class, 'approve'])->middleware('reauth')->name('approve');
                            Route::post('{list}/refuse', [LegalExchangeRateController::class, 'refuse'])->name('refuse');
                            Route::post('{list}/withdraw', [LegalExchangeRateController::class, 'withdraw'])->middleware('reauth')->name('withdraw');
                        });
                    });
            });

        /*
        |----------------------------------------------------------------------
        | Admin
        |----------------------------------------------------------------------
        |
        | Everything here is gated twice: `admin.view` to reach the section at all, then the
        | specific permission for the thing being changed. Anything that touches credentials or
        | another person's access also costs `reauth` — the password, typed again, inside a
        | short window — because a stolen token on its own must not be enough to hand out
        | access.
        |
        | The `two_factor` middleware is still declared on the same groups, but since note ٤ it
        | enforces a requirement only where this installation has asked for one; it ships off.
        | See `App\Domain\Access\TwoFactorPolicy` for why, and for how to put it back without
        | touching this file.
        */
        Route::prefix('admin')->name('admin.')
            ->middleware('permission:admin.view')
            ->group(function (): void {

                // `reauth` sits on the acts, not the lists. Reading who has access every
                // morning should not cost a password; granting it should (SEC-03).
                Route::middleware(['permission:admin.manage_users', 'two_factor'])
                    ->prefix('users')->name('users.')->group(function (): void {
                        Route::get('/', [UserAdminController::class, 'index'])->name('index');

                        // Who may say yes to what waits for a second person, for whoever hands that out.
                        Route::get('who-decides', [UserAdminController::class, 'whoDecides'])->name('who-decides');

                        // §28's effective-permission preview. A read, so no `reauth`: an
                        // administrator checking what somebody can see should not pay a password
                        // for the answer, and the acts that change it already do.
                        Route::get('{user}/permissions', [UserAdminController::class, 'permissions'])
                            ->whereNumber('user')->name('permissions');

                        // What one person may do for named companies only, beside their role.
                        Route::get('{user}/company-permissions', [CompanyAuthorityController::class, 'index'])
                            ->whereNumber('user')->name('company-permissions.index');

                        Route::middleware('reauth')->group(function (): void {
                            Route::post('/', [UserAdminController::class, 'store'])->name('store');
                            Route::patch('{user}', [UserAdminController::class, 'update'])->whereNumber('user')->name('update');
                            Route::delete('{user}', [UserAdminController::class, 'destroy'])->whereNumber('user')->name('destroy');
                            Route::post('{id}/restore', [UserAdminController::class, 'restore'])->whereNumber('id')->name('restore');

                            // Setting somebody's password for them. An account need not have an
                            // e-mail address since the owner started creating them by hand, so
                            // there is no reset link and no mailbox to send one to: this is the
                            // only answer to "they forgot it". Inside `reauth` with the rest,
                            // because it hands over an account.
                            Route::put('{user}/password', [UserAdminController::class, 'setPassword'])
                                ->whereNumber('user')->name('password.set');

                            Route::post('{user}/company-permissions', [CompanyAuthorityController::class, 'store'])
                                ->whereNumber('user')->name('company-permissions.store');
                            Route::post('{user}/company-permissions/{grant}/revocation', [CompanyAuthorityController::class, 'revoke'])
                                ->whereNumber('user')->whereNumber('grant')->name('company-permissions.revoke');
                        });
                    });

                /*
                | Letting a colleague back in who lost their phone and their recovery codes.
                |
                | A permission of its own, which no role holds as shipped, and every refusal is kept on
                | the audit trail. `reauth.strong` is on the acts that open the way further: it takes
                | the password and a code from the authenticator, for each of them, and no setting turns
                | it off. What can be done with a link is under `auth/recovery`, without a session.
                */
                Route::middleware(['recovery.refusals', 'permission:admin.recover_accounts', 'two_factor'])
                    ->prefix('recoveries')->name('recoveries.')->whereNumber('recovery')->group(function (): void {
                        Route::get('/', [AccountRecoveryController::class, 'index'])->name('index');
                        Route::get('people', [AccountRecoveryController::class, 'people'])->name('people');
                        Route::get('{recovery}', [AccountRecoveryController::class, 'show'])->name('show');

                        Route::post('/', [AccountRecoveryController::class, 'store'])
                            ->middleware(['throttle:recovery-open', 'reauth.strong'])->name('store');
                        Route::post('{recovery}/link', [AccountRecoveryController::class, 'link'])
                            ->middleware('reauth.strong')->name('link');
                        Route::post('{recovery}/approval', [AccountRecoveryController::class, 'approve'])
                            ->middleware(['reauth.strong', 'reauth'])->name('approve');

                        // These only ever close the way, so they ask for no more than any other act here.
                        Route::post('{recovery}/refusal', [AccountRecoveryController::class, 'refuse'])->middleware('reauth')->name('refuse');
                        Route::post('{recovery}/withdrawal', [AccountRecoveryController::class, 'withdraw'])->middleware('reauth')->name('withdraw');
                        Route::put('terms', [AccountRecoveryController::class, 'terms'])->middleware('reauth')->name('terms');
                    });

                // The files a malware scan found something in. A permission of its own, which no role holds as
                // shipped, and nothing here opens one: it is kept shut or destroyed.
                Route::middleware(['permission:admin.decide_files', 'two_factor'])
                    ->prefix('files')->name('files.')->whereNumber('attachment')->group(function (): void {
                        Route::get('/', [FilesSetAsideController::class, 'index'])->name('index');
                        Route::post('{attachment}/decision', [FilesSetAsideController::class, 'decide'])->middleware('reauth')->name('decide');
                    });

                Route::middleware(['permission:admin.manage_roles', 'two_factor'])
                    ->prefix('roles')->name('roles.')->group(function (): void {
                        Route::get('/', [RoleAdminController::class, 'index'])->name('index');

                        Route::middleware('reauth')->group(function (): void {
                            Route::post('/', [RoleAdminController::class, 'store'])->name('store');
                            Route::patch('{role}', [RoleAdminController::class, 'update'])->whereNumber('role')->name('update');
                            Route::delete('{role}', [RoleAdminController::class, 'destroy'])->whereNumber('role')->name('destroy');
                        });
                    });

                Route::middleware('permission:admin.manage_companies')
                    ->prefix('companies')->name('companies.')->group(function (): void {
                        Route::get('/', [CompanyAdminController::class, 'index'])->name('index');
                        Route::patch('{company}', [CompanyAdminController::class, 'update'])->whereNumber('company')->name('update');

                        // What kind of business each company is — V3 §15. The suggestion is read
                        // only; saying so is a separate, deliberate act, because §15 asks for the
                        // owner to confirm a detected type rather than to have it applied.
                        Route::get('{company}/profile/suggestion', [CompanyAdminController::class, 'suggestedProfile'])
                            ->whereNumber('company')->name('profile.suggestion');
                        Route::put('{company}/profile', [CompanyAdminController::class, 'setProfile'])
                            ->whereNumber('company')->name('profile.set');
                    });

                Route::middleware(['permission:admin.manage_odoo', 'two_factor'])
                    ->prefix('odoo')->name('odoo.')
                    ->group(function (): void {
                        // The Integration Center: the accounts, and adding one.
                        Route::get('/', [OdooConnectionController::class, 'index'])->name('index');

                        /*
                         * Which hosts this installation may reach at all — the question that had
                         * no interface, and the one the owner hit when adding their second Odoo
                         * account. Reading the list needs only what the section needs; changing
                         * it is behind re-authentication with every other verb that decides a
                         * destination.
                         */
                        Route::get('hosts', [OdooConnectionController::class, 'authorizedHosts'])->name('hosts');

                        Route::middleware('reauth')->group(function (): void {
                            Route::post('/', [OdooConnectionController::class, 'store'])->name('store');
                            Route::post('hosts', [OdooConnectionController::class, 'authorizeHost'])->name('hosts.authorize');
                            Route::delete('hosts', [OdooConnectionController::class, 'revokeAuthorizedHost'])->name('hosts.revoke');
                        });
                    });

                Route::middleware(['permission:admin.manage_odoo', 'two_factor'])
                    ->prefix('odoo/{connection}')->name('odoo.')->whereNumber('connection')
                    ->group(function (): void {
                        Route::get('/', [OdooConnectionController::class, 'show'])->name('show');
                        Route::get('capabilities', [OdooConnectionController::class, 'capabilities'])->name('capabilities');

                        /*
                         * §13's P2: where this account is in its setup, and what is next.
                         *
                         * Every step it reports was already reachable and every one of them was a
                         * separate endpoint, so an owner who had done six had no way to learn which
                         * seventh to do — and an account that was connected, keyed and reading
                         * nothing looked broken rather than unfinished. This is a **read**: no
                         * wizard table, no `setup_step` column, nothing that could claim a step was
                         * done after somebody revoked the host it rested on.
                         */
                        Route::get('setup', [OdooConnectionController::class, 'setup'])->name('setup');

                        /*
                         * §13's P2's second report: why this account is not synchronising, in one
                         * call.
                         *
                         * The owner added a second account, watched thirty datasets fail and had
                         * nothing to read but counts. Everything needed to answer that already
                         * existed and was spread across four screens — the setup guide, the sync
                         * health, the error list and the connection itself — so the owner's
                         * question, *what is wrong with this account*, had no endpoint.
                         *
                         * A **read**, and a read of the record only: it contacts no Odoo host,
                         * because the one thing an account in this state cannot do is answer. The
                         * live call is `test`, next door, and an owner who needs one is told so by
                         * the step this names.
                         */
                        Route::get('diagnostics', [OdooConnectionController::class, 'diagnostics'])->name('diagnostics');

                        // Whether this database records subscriptions at all, and the probe that
                        // asks it. Read and probe are separate verbs because the probe reaches
                        // the Odoo host and the report does not.
                        Route::get('subscriptions', [OdooConnectionController::class, 'subscriptions'])->name('subscriptions');
                        Route::post('subscriptions/probe', [OdooConnectionController::class, 'probeSubscriptions'])->name('subscriptions.probe');

                        // Testing the connection reads; pointing it somewhere else, installing a
                        // key or clearing one decides what this server can reach at all.
                        Route::post('test', [OdooConnectionController::class, 'test'])->name('test');

                        Route::middleware('reauth')->group(function (): void {
                            Route::patch('/', [OdooConnectionController::class, 'update'])->name('update');
                            Route::put('key', [OdooConnectionController::class, 'installKey'])->name('key.install');
                            Route::delete('key', [OdooConnectionController::class, 'clearKey'])->name('key.clear');
                            Route::post('provider', [OdooConnectionController::class, 'switchProvider'])->name('provider');

                            /*
                             * P2: which protocol and which Odoo version this account speaks.
                             *
                             * Behind re-authentication with the rest, and for the same reason: it
                             * decides how this server talks to somebody else's accounting system,
                             * and switching protocol clears what was verified over the old one.
                             */
                            Route::post('protocol', [OdooConnectionController::class, 'protocol'])->name('protocol');

                            // Which host this account may reach. Behind re-authentication with
                            // the rest of them, because it decides a destination, and revoking
                            // takes effect on the next request rather than the next save.
                            Route::post('host-approval', [OdooConnectionController::class, 'approveHost'])->name('host.approve');
                            Route::delete('host-approval', [OdooConnectionController::class, 'revokeHost'])->name('host.revoke');

                            // Removing an account, in the only order that is safe: see what
                            // it holds, delete that explicitly, then delete the connection.
                            // Every foreign key to odoo_connections cascades, so the model
                            // refuses to be deleted while anything is still keyed to it.
                            Route::delete('data', [OdooConnectionController::class, 'purgeData'])->name('data.purge');
                            Route::delete('/', [OdooConnectionController::class, 'destroy'])->name('destroy');
                        });

                        Route::get('data', [OdooConnectionController::class, 'dataInventory'])->name('data');

                        /*
                        | An Odoo inside the company's own network, for this account alone. The server's own
                        | file has to allow it first. The acts that open the way further take a password and a
                        | code of a moment ago; closing it takes neither, so that nothing delays it.
                        */
                        Route::prefix('private-destination')->name('private.')->group(function (): void {
                            Route::get('/', [OdooPrivateDestinationController::class, 'show'])->name('show');
                            Route::delete('/', [OdooPrivateDestinationController::class, 'destroy'])->name('close');
                            Route::post('/', [OdooPrivateDestinationController::class, 'store'])->middleware('reauth.strong')->name('ask');

                            Route::middleware(['permission:admin.approve_private_odoo', 'reauth.strong'])->group(function (): void {
                                Route::post('approval', [OdooPrivateDestinationController::class, 'approve'])->name('approve');
                                Route::post('activation', [OdooPrivateDestinationController::class, 'activate'])->name('open');
                            });
                            Route::post('test', [OdooPrivateDestinationController::class, 'test'])
                                ->middleware(['permission:admin.approve_private_odoo', 'throttle:sync'])->name('test');
                        });
                    });

                Route::prefix('sync')->name('sync.')->group(function (): void {
                    Route::get('status', [SyncController::class, 'status'])
                        ->middleware('permission:admin.view_sync_health')->name('status');
                    Route::get('errors', [SyncController::class, 'errors'])
                        ->middleware('permission:admin.view_sync_health')->name('errors');
                    Route::post('errors/resolve', [SyncController::class, 'resolveErrors'])
                        ->middleware('permission:admin.view_sync_health')->name('errors.resolve');
                    Route::post('run', [SyncController::class, 'run'])
                        ->middleware(['permission:admin.run_sync', 'throttle:sync'])->name('run');
                    Route::post('discover', [SyncController::class, 'discover'])
                        ->middleware(['permission:admin.run_sync', 'throttle:sync'])->name('discover');
                    Route::post('verify', [SyncController::class, 'verify'])
                        ->middleware(['permission:admin.run_sync', 'throttle:sync'])->name('verify');
                    Route::get('completeness', [SyncController::class, 'completeness'])
                        ->middleware('permission:admin.view_sync_health')->name('completeness');
                    Route::get('invoice-lines', [SyncController::class, 'invoiceLines'])
                        ->middleware('permission:admin.view_sync_health')->name('invoice-lines');
                    // Changing how often a step runs changes how hard this platform leans on
                    // the owner's Odoo server, so it sits behind the same permission as
                    // running a sync, not behind the one for reading the health page.
                    Route::put('cadence', [SyncController::class, 'cadence'])
                        ->middleware('permission:admin.run_sync')->name('cadence');
                });

                /*
                 * V3 §30 and §31, next to the sync health they read from.
                 *
                 * The Data Quality Center contacts nothing: it reads the mirror and what the
                 * synchronisation and the reconciliation already wrote down, so refreshing it
                 * costs the owner's Odoo server nothing. The reconciliation itself spends that
                 * server's capacity, so starting one sits behind the permission for running a
                 * sync while reading the result sits behind the one for the health page.
                 */
                Route::get('data-quality', [DataQualityController::class, 'index'])
                    ->middleware('permission:admin.view_sync_health')->name('data-quality');
                Route::post('data-quality/again', [DataQualityController::class, 'again'])
                    ->middleware('permission:admin.view_sync_health')->name('data-quality.again');

                Route::prefix('reconciliation')->name('reconciliation.')->group(function (): void {
                    Route::post('run', [ReconciliationController::class, 'run'])
                        ->middleware(['permission:admin.run_sync', 'throttle:sync'])->name('run');
                    Route::get('/', [ReconciliationController::class, 'show'])
                        ->middleware('permission:admin.view_sync_health')->name('show');
                    Route::get('export', [ReconciliationController::class, 'export'])
                        ->middleware(['permission:admin.view_sync_health', 'throttle:exports', 'guardrail:export.produce,reconciliation'])->name('export');
                });

                Route::middleware('permission:products.manage_brands')
                    ->prefix('brands')->name('brands.')->group(function (): void {
                        Route::get('/', [BrandController::class, 'index'])->name('index');
                        Route::post('/', [BrandController::class, 'store'])->name('store');
                        Route::patch('{brand}', [BrandController::class, 'update'])->whereNumber('brand')->name('update');
                        Route::delete('{brand}', [BrandController::class, 'destroy'])->whereNumber('brand')->name('destroy');
                        Route::post('{brand}/mappings', [BrandController::class, 'storeMapping'])->whereNumber('brand')->name('mappings.store');
                        Route::delete('{brand}/mappings/{mapping}', [BrandController::class, 'destroyMapping'])
                            ->whereNumber(['brand', 'mapping'])->name('mappings.destroy');
                        Route::post('{brand}/products', [BrandController::class, 'assignProducts'])->whereNumber('brand')->name('products.assign');
                    });

                /*
                | V3 §26: "Allow customizable mappings based on actual chart of accounts ... Do
                | not hardcode account numbers across companies." Odoo gives an account type of
                | its own to cost of revenue and to depreciation, and calls everything else in
                | the expense group `expense`. Payroll, rent, marketing and the rest are
                | therefore not in the mirror to be read; each company says which of ITS accounts
                | mean what, and that is what these three endpoints write.
                |
                | Two things make this more than a convenience table, and both argue for keeping
                | it beside the other settings rather than inside the finance screens. A
                | classification moves every expense figure, so each write bumps the KPI cache
                | version. And one category — payroll — is a disclosure boundary: it decides
                | which journal lines a reader without `finance.view_payroll_expenses` is shown
                | at all, in the ledger list and in a grouped report alike. Changing the mapping
                | moves that boundary, so every write is audited with whether it did.
                */
                Route::middleware('permission:admin.manage_settings')
                    ->prefix('expense-categories')->name('expense-categories.')->group(function (): void {
                        Route::get('/', [ExpenseCategoryController::class, 'index'])->name('index');
                        Route::post('discover', [ExpenseCategoryController::class, 'discover'])->name('discover');
                        Route::patch('{account}', [ExpenseCategoryController::class, 'update'])
                            ->whereNumber('account')->name('update');
                    });

                // The accounts no type of Odoo's describes: owners, lenders, later income, stock.
                Route::middleware('permission:admin.manage_settings')
                    ->prefix('account-roles')->name('account-roles.')->group(function (): void {
                        Route::get('/', [AccountRoleController::class, 'index'])->name('index');
                        Route::patch('{account}', [AccountRoleController::class, 'update'])
                            ->whereNumber('account')->name('update');
                    });

                /*
                | The income half of the same mapping, added for V3 §37.
                |
                | §37 asks for budgets by revenue category, and a budget needs a measured actual.
                | Odoo types other income `income_other` and files every kind of trading revenue
                | under one `income` group, so where the revenue came from is not in the mirror to
                | be read either: each company says which of ITS income accounts mean what, and
                | that is what these three endpoints write.
                |
                | Same permission, same place, one difference. No revenue category is a disclosure
                | boundary — §27 names payroll and nothing on the income side — so a write here
                | moves figures and groupings but not who may read them. It bumps the KPI cache
                | version for the first reason and is audited without a disclosure flag for the
                | second.
                */
                Route::middleware('permission:admin.manage_settings')
                    ->prefix('revenue-categories')->name('revenue-categories.')->group(function (): void {
                        Route::get('/', [RevenueCategoryController::class, 'index'])->name('index');
                        Route::post('discover', [RevenueCategoryController::class, 'discover'])->name('discover');
                        Route::patch('{account}', [RevenueCategoryController::class, 'update'])
                            ->whereNumber('account')->name('update');
                    });

                Route::middleware('permission:inventory.manage_thresholds')
                    ->prefix('thresholds')->name('thresholds.')->group(function (): void {
                        Route::get('/', [ThresholdController::class, 'index'])->name('index');
                        Route::post('/', [ThresholdController::class, 'store'])->name('store');
                        Route::patch('{threshold}', [ThresholdController::class, 'update'])->whereNumber('threshold')->name('update');
                        Route::delete('{threshold}', [ThresholdController::class, 'destroy'])->whereNumber('threshold')->name('destroy');
                    });

                Route::get('audit-log', [AuditLogController::class, 'index'])
                    ->middleware('permission:admin.view_audit_log')->name('audit-log');

                /*
                |------------------------------------------------------------------------------
                | Outside services, and this platform's own faults — V4-OPS
                |------------------------------------------------------------------------------
                |
                | The owner asked to connect monitoring from the dashboard rather than from a
                | server file, which is also their own standing rule: ordinary users are not sent
                | to edit environment variables when a secure administrative workflow exists.
                |
                | `admin.manage_integrations` rather than `admin.manage_settings`, deliberately.
                | Whoever holds it can turn on an outbound flow of this platform's error reports
                | and widen what those reports may carry — a person who may set a default currency
                | is not thereby a person who may decide that data leaves the building.
                |
                | Reading faults and triaging them are two keys, because moving a fault to
                | `ignored` is how a live problem stops appearing on the screen meant to show live
                | problems.
                */
                Route::prefix('integrations')->name('integrations.')
                    ->middleware('permission:admin.manage_integrations')
                    ->group(function (): void {
                        Route::get('/', [IntegrationController::class, 'index'])->name('index');
                        Route::put('{provider}', [IntegrationController::class, 'update'])->name('update');
                        Route::put('{provider}/enabled', [IntegrationController::class, 'setEnabled'])->name('enabled');
                        Route::put('{provider}/privacy', [IntegrationController::class, 'setPrivacy'])->name('privacy');

                        // Proves the connection by using it, and says so: a test event reaches the
                        // owner's monitoring project, carrying no business data at all.
                        Route::post('{provider}/verify', [IntegrationController::class, 'verify'])->name('verify');
                    });

                /*
                | Languages the owner adds themselves. `admin.manage_settings`, because it changes
                | what every reader on the platform sees — but not `admin.manage_integrations`,
                | which is about data leaving the building and is a different kind of consequence.
                */
                Route::prefix('locales')->name('locales.')
                    ->middleware('permission:admin.manage_settings')
                    ->group(function (): void {
                        Route::get('/', [LocaleController::class, 'index'])->name('index');
                        Route::post('/', [LocaleController::class, 'store'])->name('store');
                        Route::put('{locale}/messages', [LocaleController::class, 'write'])
                            ->whereNumber('locale')->name('messages');
                        Route::put('{locale}/offered', [LocaleController::class, 'setOffered'])
                            ->whereNumber('locale')->name('offered');
                    });

                // How the legal work is running: what is watched, from how many somebody is told, and what gave up.
                Route::get('legal-work', LegalWorkHealthController::class)
                    ->middleware('permission:admin.view_errors')->name('legal-work');

                Route::prefix('errors')->name('errors.')->group(function (): void {
                    Route::get('/', [ErrorExplorerController::class, 'index'])
                        ->middleware('permission:admin.view_errors')->name('index');
                    Route::get('{group}', [ErrorExplorerController::class, 'show'])
                        ->middleware('permission:admin.view_errors')->whereNumber('group')->name('show');
                    Route::put('{group}/state', [ErrorExplorerController::class, 'triage'])
                        ->middleware('permission:admin.triage_errors')->whereNumber('group')->name('triage');
                });
            });

        /*
        |----------------------------------------------------------------------------------------
        | What every client needs to configure itself — V4-OPS
        |----------------------------------------------------------------------------------------
        |
        | No permission beyond being signed in. A reader cannot be asked for a grant to learn what
        | language the interface is in, and a client cannot draw its sign-in buttons without knowing
        | which providers are live — a button for a provider that is off is a dead end on the one
        | screen a reader cannot get past.
        |
        | `state` is for a client that has been asleep. While a client is being used it hears about
        | changes for free: every API response carries the version in a header, so there is nothing
        | to poll.
        */
        Route::get('platform/state', [PlatformStateController::class, 'show'])->name('platform.state');

        Route::prefix('platform/locales')->name('platform.locales.')->group(function (): void {
            Route::get('/', [LocaleController::class, 'offered'])->name('offered');

            // Served with an ETag: a dictionary is the largest thing either client fetches, and a
            // correction to one key would otherwise cost every handset the whole file.
            Route::get('{code}', [LocaleController::class, 'bundle'])->name('bundle');
        });

        // The strategic center, one file of addresses for each of its parts.
        require __DIR__.'/strategy.php';

        // The workforce center, in the same manner.
        require __DIR__.'/workforce.php';

        // And the connectivity and operational intelligence center.
        require __DIR__.'/enterprise.php';

        /*
         * A client reporting its own crash.
         *
         * Outside the administrative group on purpose: a browser or a handset telling us its screen
         * broke needs no permission, and requiring one would mean the faults that go unreported are
         * exactly the ones hitting people with the least access. Rate limited instead, because an
         * endpoint that writes a row per call is one a loop can fill a table with — and the payload
         * is scrubbed server-side whatever the client did.
         */
        Route::post('client-errors', [ErrorExplorerController::class, 'report'])
            ->middleware('throttle:30,1')
            ->name('client-errors.report');
    });
});
