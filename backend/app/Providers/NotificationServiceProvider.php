<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\InventoryMetrics;
use App\Domain\Analytics\Kpi\SalesMetrics;
use App\Domain\Analytics\Kpi\TargetMetrics;
use App\Domain\Budgeting\BudgetProgress;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Intelligence\Insights\InsightEngine;
use App\Domain\Legal\Modules\Due\DueNotice;
use App\Domain\Legal\Modules\Due\DueNotices;
use App\Domain\Legal\RecordPage;
use App\Domain\Notifications\AnyOfTheCenters;
use App\Domain\Notifications\CentersThatAreOff;
use App\Domain\Notifications\Channels\ChannelRegistry;
use App\Domain\Notifications\Channels\EmailChannel;
use App\Domain\Notifications\Channels\InAppChannel;
use App\Domain\Notifications\Channels\PushChannel;
use App\Domain\Notifications\Channels\WhatsAppChannel;
use App\Domain\Notifications\Detectors\BooksAuditDetector;
use App\Domain\Notifications\Detectors\BudgetDetector;
use App\Domain\Notifications\Detectors\ComplianceDateDetector;
use App\Domain\Notifications\Detectors\DailySummaryDetector;
use App\Domain\Notifications\Detectors\ExecutiveBriefDetector;
use App\Domain\Notifications\Detectors\ExpiringStockDetector;
use App\Domain\Notifications\Detectors\LargeOrderDetector;
use App\Domain\Notifications\Detectors\LargePaymentDetector;
use App\Domain\Notifications\Detectors\LegalNoticeDetector;
use App\Domain\Notifications\Detectors\LegalWorkDetector;
use App\Domain\Notifications\Detectors\LowStockDetector;
use App\Domain\Notifications\Detectors\MalwareScanDetector;
use App\Domain\Notifications\Detectors\OverdueInvoiceDetector;
use App\Domain\Notifications\Detectors\ProductPaperExpiryDetector;
use App\Domain\Notifications\Detectors\SecurityEventDetector;
use App\Domain\Notifications\Detectors\StrategyNoticeDetector;
use App\Domain\Notifications\Detectors\SyncFailingDetector;
use App\Domain\Notifications\Detectors\TargetDetector;
use App\Domain\Notifications\LegalNotices;
use App\Domain\Notifications\NoLegalNotices;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationEngine;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Notifications\Push\FcmPushTransport;
use App\Domain\Notifications\Push\GoogleServiceAccount;
use App\Domain\Notifications\Push\LogPushTransport;
use App\Domain\Notifications\Push\NullPushTransport;
use App\Domain\Notifications\Push\PushTransport;
use App\Domain\Notifications\RuleResolver;
use App\Models\ProductComplianceProfile;
use App\Models\ProductSiteCertificate;
use App\Providers\Legal\ClosingDeadlineDetector;
use App\Providers\Legal\GuardrailDetector;
use App\Providers\Legal\WorkWatch;
use App\Providers\Strategy\WatchNotices;
use Illuminate\Support\ServiceProvider;

class NotificationServiceProvider extends ServiceProvider
{
    /** @var list<string> the alert types the compliance centre answers for */
    private const LEGAL_TYPES = [
        NotificationTypes::LEGAL_DEADLINE_APPROACHING,
        NotificationTypes::LEGAL_OBLIGATION_OVERDUE,
        NotificationTypes::LEGAL_RENEWAL_DUE,
        NotificationTypes::LEGAL_REGULATION_CHANGED,
        NotificationTypes::LEGAL_APPROVAL_PENDING,
        NotificationTypes::DECISION_WAITING,
        NotificationTypes::LEGAL_MONITORING,
        NotificationTypes::LEGAL_SOURCE_UNREACHABLE,
        NotificationTypes::LEGAL_OFFICER,
        NotificationTypes::LEGAL_ADVISER_REQUEST,
        NotificationTypes::LEGAL_WORK_GIVEN,
        NotificationTypes::LEGAL_PRODUCT_CASE,
        NotificationTypes::LEGAL_SANCTIONS_MATCH,
        NotificationTypes::LEGAL_FILING_ANSWERED,
    ];

    public function register(): void
    {
        $this->app->scoped(RuleResolver::class, fn () => new RuleResolver);

        // One implementation per word in the vocabulary. The registry refuses to be built with a
        // word missing, so a channel cannot be offered before something stands behind it.
        $this->app->bind(ChannelRegistry::class, fn ($app) => new ChannelRegistry(
            new InAppChannel,
            new PushChannel($app->make(PushTransport::class)),
            new EmailChannel,
            new WhatsAppChannel,
        ));

        $this->app->bindIf(LegalNotices::class, NoLegalNotices::class);
        $this->app->bind(CentersThatAreOff::class, AnyOfTheCenters::class);
        $this->app->when(AnyOfTheCenters::class)->needs('$centers')->giveTagged(AnyOfTheCenters::TAG);

        // The order is the order the owner reads them in when several fire at once:
        // the platform's own health first, then money, then stock, then the digest.
        $this->app->bind(NotificationEngine::class, fn ($app) => new NotificationEngine(
            $app->make(NotificationDispatcher::class),
            $app->make(RuleResolver::class),
            ...[
                new SyncFailingDetector,
                new SecurityEventDetector,
                new MalwareScanDetector,
                new LegalWorkDetector(static fn ($now): array => $app->make(WorkWatch::class)->inTrouble($now)),
                new LargeOrderDetector,
                new LargePaymentDetector,
                new OverdueInvoiceDetector,
                new LowStockDetector($app->make(InventoryMetrics::class)),
                new ExpiringStockDetector($app->make(InventoryMetrics::class)),
                ...array_map(
                    static fn (string $type): LegalNoticeDetector => new LegalNoticeDetector(
                        $type,
                        $app->make(LegalNotices::class),
                    ),
                    self::LEGAL_TYPES,
                ),
                new ProductPaperExpiryDetector(static fn (?int $file): string => $file === null
                    ? RecordPage::LISTED_ON[ProductSiteCertificate::class]
                    : RecordPage::PAGES[ProductComplianceProfile::class].$file),
                new BooksAuditDetector($app->make(BooksAudit::class)),
                new ComplianceDateDetector(static fn ($now): array => array_map(
                    static fn (DueNotice $notice): array => [
                        'key' => $notice->key, 'matter' => $notice->matter,
                        'asked_before' => $notice->askedBefore, 'holder' => $notice->item->ownerId,
                        'entity' => $notice->legalEntityId, 'days' => $notice->item->daysLeft,
                        'title' => $notice->title, 'title_ar' => $notice->titleAr,
                        'body' => $notice->body, 'body_ar' => $notice->bodyAr,
                        'link' => $notice->link, 'data' => $notice->data(), 'requires' => $notice->requires,
                    ],
                    $app->make(DueNotices::class)->worthSaying($now),
                )),
                new StrategyNoticeDetector(NotificationTypes::STRATEGY_WATCH_CHANGE, static fn ($window): iterable => $app->make(WatchNotices::class)->candidates($window)),
                $app->make(ClosingDeadlineDetector::class),
                $app->make(GuardrailDetector::class),
                new TargetDetector($app->make(TargetMetrics::class)),
                new BudgetDetector($app->make(BudgetProgress::class)),
                new DailySummaryDetector(
                    $app->make(SalesMetrics::class),
                    $app->make(FinanceMetrics::class),
                ),
                new ExecutiveBriefDetector($app->make(InsightEngine::class)),
            ],
        ));

        // Null by default. A push transport is only as safe as the credential behind it, so
        // nothing is sent anywhere until the owner has installed one deliberately.
        $this->app->singleton(PushTransport::class, function ($app): PushTransport {
            $driver = (string) config('premier.notifications.push_driver', 'null');

            return match ($driver) {
                'fcm' => new FcmPushTransport(
                    new GoogleServiceAccount(
                        (string) config('premier.notifications.fcm_service_account_path', '')
                    ),
                ),
                'log' => new LogPushTransport,
                default => new NullPushTransport,
            };
        });
    }
}
