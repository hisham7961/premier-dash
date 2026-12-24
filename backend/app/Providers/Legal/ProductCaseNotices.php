<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\Monitoring\ReEvaluation;
use App\Domain\Legal\Products\ProductCaseNews;
use App\Domain\Legal\Products\ProductSafetyVocabulary;
use App\Domain\Legal\RecordPage;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\Detectors\BidiText;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Support\PeriodName;
use App\Models\LegalEntity;
use App\Models\ProductAdverseEvent;
use App\Models\ProductRecall;
use App\Models\Scopes\TaskScope;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Serious harm and every recall, told at once to the people who answer for the company's duties.
 *
 * It goes out the moment the record is written, at any hour, because a law can give hours. The hourly
 * look says it again to nobody and says it for the first time where the first attempt did not get
 * through. It says which case and how serious. The product, the country and the person are read on the
 * page, by whoever may read them.
 */
final class ProductCaseNotices implements ProductCaseNews
{
    use BidiText;

    public const REPORT = 'report';

    public const RECALL = 'recall';

    /** One that nobody was told of for longer is found on the list and is no longer news. */
    private const DAYS = 7;

    public function __construct(private readonly Container $container) {}

    public function ofAReport(ProductAdverseEvent $event, User $by): void
    {
        $this->workOutAgain((int) $event->legal_entity_id, self::REPORT.':'.$event->id, $by);

        if ($event->isSerious()) {
            $this->tellNow(self::REPORT, (int) $event->id);
        }
    }

    public function ofARecall(ProductRecall $recall, User $by): void
    {
        $this->workOutAgain((int) $recall->legal_entity_id, self::RECALL.':'.$recall->id, $by);

        if ($recall->settled_at === null) {
            $this->tellNow(self::RECALL, (int) $recall->id);
        }
    }

    /** @return list<Candidate> what one entity has recorded lately and nobody has begun with */
    public function of(LegalEntity $entity): array
    {
        $lately = CarbonImmutable::now()->subDays(self::DAYS);
        $found = [];

        foreach ([self::REPORT, self::RECALL] as $what) {
            foreach (self::waiting($what)->where('legal_entity_id', $entity->id)->where('created_at', '>=', $lately)->orderBy('id')->get() as $case) {
                $found[] = $this->notice($what, $case, $entity);
            }
        }

        return $found;
    }

    /**
     * Whether nobody has begun with it: the report was not looked into, the recall not moved, and
     * nobody was given anything to do about either.
     *
     * @param  array<string, mixed>  $data
     */
    public function stands(array $data): bool
    {
        $case = in_array($data['product_case'] ?? null, [self::REPORT, self::RECALL], true)
            ? self::waiting($data['product_case'])->whereKey((int) ($data['record_id'] ?? 0))->first()
            : null;

        return $case !== null && ! Task::query()->withoutGlobalScope(TaskScope::class)->forSubject($case)->exists();
    }

    /** @return Builder<ProductAdverseEvent>|Builder<ProductRecall> */
    private static function waiting(string $what): Builder
    {
        // Read with the entity it is about, and told only to whoever holds the company it belongs to.
        return $what === self::REPORT
            ? ProductAdverseEvent::query()->withoutCompanyScope()
                ->where('state', ProductSafetyVocabulary::EVENT_RECORDED)->whereIn('severity', ProductSafetyVocabulary::SERIOUS)
            : ProductRecall::query()->withoutCompanyScope()->where('state', ProductSafetyVocabulary::RECALL_OPEN);
    }

    private function workOutAgain(int $entityId, string $case, User $by): void
    {
        $entity = LegalEntity::query()->find($entityId);

        if ($entity instanceof LegalEntity) {
            $this->container->make(ReEvaluation::class)->afterProductCase($entity, $case, $by);
        }
    }

    private function tellNow(string $what, int $id): void
    {
        // Once it is written. A notice of something that was then taken back would be untrue, and one
        // that cannot be given takes nothing back.
        DB::afterCommit(fn () => rescue(function () use ($what, $id): void {
            $case = $what === self::REPORT ? ProductAdverseEvent::query()->find($id) : ProductRecall::query()->find($id);
            $entity = $case === null ? null : LegalEntity::query()->find($case->legal_entity_id);

            if ($case !== null && $entity instanceof LegalEntity) {
                $this->container->make(NotificationDispatcher::class)->dispatch(
                    $this->notice($what, $case, $entity),
                    new DetectionWindow(since: null, now: CarbonImmutable::now()),
                );
            }
        }));
    }

    private function notice(string $what, ProductAdverseEvent|ProductRecall $case, LegalEntity $entity): Candidate
    {
        $said = fn (string $part, string $language): string => (string) __("legal_products.notice.{$what}.{$part}", [
            'whose' => self::isolated($entity->displayName($language)),
            'reference' => self::isolated((string) $case->reference),
            'on' => PeriodName::day(($case instanceof ProductAdverseEvent
                ? $case->reported_on
                : $case->opened_at->setTimezone($this->container->make(EntityClock::class)->zoneOf($entity)['zone']))->toDateString(), $language),
            'how' => $case instanceof ProductAdverseEvent ? (string) __('legal_products.severity.'.$case->severity, [], $language) : '',
            'kind' => $case instanceof ProductRecall ? (string) __('legal_products.recall_kind.'.$case->kind, [], $language) : '',
        ], $language);

        return new Candidate(
            type: NotificationTypes::LEGAL_PRODUCT_CASE,
            companyId: (int) $case->company_id,
            // Worse than it was first said to be is news of its own.
            dedupeKey: "product_case:{$what}:{$case->id}".($case instanceof ProductAdverseEvent ? ':'.$case->severity : ''),
            severity: 'danger',
            title: $said('title', 'en'),
            titleAr: $said('title', 'ar'),
            body: $said('body', 'en'),
            bodyAr: $said('body', 'ar'),
            data: ['product_case' => $what, 'record_id' => (int) $case->id],
            deepLink: RecordPage::of(RecordPage::about($case), (int) $entity->id),
            ageExempt: true,
            announceOnFirstRun: true,
            legalEntityId: (int) $entity->id,
            companyDecides: true,
        );
    }
}
