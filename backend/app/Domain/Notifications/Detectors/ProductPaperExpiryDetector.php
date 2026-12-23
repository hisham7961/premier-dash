<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Support\PeriodName;
use App\Models\ProductComplianceRecord;
use App\Models\ProductMarketParty;
use App\Models\ProductSafetyDocument;
use App\Models\ProductSiteCertificate;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A registration, a certificate or an appointment that keeps a product on sale is about to run out.
 *
 * It says that a paper runs out and when. Which product, which market and whose name is on it stay
 * on the screen the link opens: a push is read on a lock screen, where none of this platform's
 * permissions reach.
 *
 * ## Once for each step, not once a day
 *
 * A registration that expires in ninety days is ninety alerts if it is announced daily, and a
 * reader who has learned to swipe those away swipes away the last one. So a paper is announced as
 * it crosses each of {@see self::STEPS}, once more on the day it lapses, and then left to the
 * screen. The date is part of the key, so a paper that was given a later day counts down again. One
 * that another took over from says nothing more, and that one counts down by itself.
 */
final class ProductPaperExpiryDetector implements Detector
{
    use BidiText;
    use ReadsVerifiedLinks;

    /** Days left at which a paper is announced, widest first. A recipient's own rule narrows these. */
    private const STEPS = [90, 60, 30, 14, 7, 1, 0];

    /** How long after it lapsed the last alert may still be raised, for a platform that was down that day. */
    private const LAPSED_DAYS = 14;

    /** @param  Closure(?int): string  $page  where a paper is read: by the number of its file, or with the makers where a certificate of their site is of no one file */
    public function __construct(private readonly Closure $page) {}

    public function type(): string
    {
        return NotificationTypes::PRODUCT_PAPER_EXPIRING;
    }

    public function detect(DetectionWindow $window): iterable
    {
        $today = $window->businessToday();
        $verified = $this->verifiedPairs();

        foreach ($this->papers($today) as $paper) {
            if (! isset($verified[$paper['entity'].':'.$paper['company']])) {
                // The link this file was opened under has ended, so nobody holding the company can
                // be told about the entity without widening who hears it.
                continue;
            }

            $on = CarbonImmutable::parse($paper['on'], $today->getTimezone())->startOfDay();
            $days = (int) $today->diffInDays($on, absolute: false);
            $step = $this->stepOf($days);

            yield new Candidate(
                type: $this->type(),
                companyId: $paper['company'],
                dedupeKey: "product_paper:{$paper['what']}:{$paper['id']}:{$paper['on']}:{$step}",
                severity: $days <= 14 ? 'danger' : 'warning',
                title: $days < 0
                    ? 'A product document has run out'
                    : ($days === 0 ? 'A product document runs out today' : "A product document runs out in {$days} days"),
                titleAr: $days < 0
                    ? 'انتهت صلاحية وثيقة تخص منتجاً'
                    : ($days === 0 ? 'تنتهي اليوم صلاحية وثيقة تخص منتجاً' : "تنتهي صلاحية وثيقة تخص منتجاً خلال {$days} يوماً"),
                body: $days < 0
                    ? 'A document kept for a product ran out on '.PeriodName::day($paper['on'], 'en').', and nothing on record has taken its place.'
                    : 'A document kept for a product runs out on '.PeriodName::day($paper['on'], 'en').'.',
                bodyAr: $days < 0
                    ? 'انتهت صلاحية وثيقة محفوظة لمنتج في '.PeriodName::day($paper['on'], 'ar').'، ولا يوجد في السجل ما حلّ محلها.'
                    : 'تنتهي صلاحية وثيقة محفوظة لمنتج في '.PeriodName::day($paper['on'], 'ar').'.',
                data: [
                    'paper' => $paper['what'],
                    'paper_id' => $paper['id'],
                    'legal_entity_id' => $paper['entity'],
                    'expires_on' => $paper['on'],
                    'days_remaining' => $days,
                ],
                deepLink: ($this->page)($paper['file']),
                days: $days,
                daysComparison: 'at_most',
                ageExempt: true,
                announceOnFirstRun: true,
                legalEntityId: $paper['entity'],
                // Another company of the same entity cannot open the paper, so nobody there is told of it.
                companyDecides: true,
            );
        }
    }

    /** The step a number of days left has reached: the smallest one it is still within. */
    private function stepOf(int $days): string
    {
        if ($days < 0) {
            return 'lapsed';
        }

        $within = array_filter(self::STEPS, static fn (int $step): bool => $days <= $step);

        return (string) ($within === [] ? self::STEPS[0] : min($within));
    }

    /**
     * Every dated paper inside the widest window.
     *
     * Read without the reader's scopes because a job has no reader. Each row carries the entity and
     * the company it belongs to, and those decide who hears it.
     *
     * @return iterable<array{what: string, id: int, on: string, entity: int, company: int, file: int|null}>
     */
    private function papers(CarbonImmutable $today): iterable
    {
        $from = $today->subDays(self::LAPSED_DAYS)->toDateString();
        $to = $today->addDays(self::STEPS[0])->toDateString();

        $ofAFile = static fn (Builder $query, string $table, string $date): Builder => $query
            ->withoutGlobalScopes()
            ->join('product_compliance_profiles as files', 'files.id', '=', $table.'.product_compliance_profile_id')
            ->whereBetween($table.'.'.$date, [$from, $to])
            ->orderBy($table.'.'.$date)
            ->select([$table.'.id', $table.'.legal_entity_id', 'files.company_id', 'files.id as file_id', $table.'.'.$date.' as runs_out_on']);

        $sources = [
            'document' => $ofAFile(ProductComplianceRecord::query()->decidedInFavour()->notRenewed($today), 'product_compliance_records', 'expires_on'),
            'safety_document' => $ofAFile(ProductSafetyDocument::query()->whereNull('product_safety_documents.superseded_by_id'), 'product_safety_documents', 'review_due_on'),
            'party' => $ofAFile(ProductMarketParty::query()->notRenewed($today), 'product_market_parties', 'effective_to'),
            'site_certificate' => ProductSiteCertificate::query()
                ->withoutGlobalScopes()
                ->whereNull('withdrawn_on')
                ->notRenewed($today)
                ->whereBetween('expires_on', [$from, $to])
                ->orderBy('expires_on')
                // One certificate covers many products, so it belongs to none of their files.
                ->select(['id', 'legal_entity_id', 'company_id', DB::raw('null as file_id'), 'expires_on as runs_out_on']),
        ];

        foreach ($sources as $what => $query) {
            foreach ($query->toBase()->cursor() as $row) {
                yield [
                    'what' => $what,
                    'id' => (int) $row->id,
                    'on' => CarbonImmutable::parse((string) $row->runs_out_on)->toDateString(),
                    'entity' => (int) $row->legal_entity_id,
                    'company' => (int) $row->company_id,
                    'file' => $row->file_id === null ? null : (int) $row->file_id,
                ];
            }
        }
    }
}
