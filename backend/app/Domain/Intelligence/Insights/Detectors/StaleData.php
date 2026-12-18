<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Detectors;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Models\Company;
use App\Models\SyncCheckpoint;
use App\Models\User;
use DateTimeInterface;

/**
 * The insight that has to come first, because it decides what the others are worth.
 *
 * Every figure on every screen is as old as the last successful read from Odoo. An insight
 * list computed on a three-day-old mirror and presented without that fact is the most
 * expensive kind of wrong: confident, specific, and about last week.
 *
 * So this runs for every reader, needs no permission beyond being signed in, and when it fires
 * it is urgent. It reports the **oldest** dataset in scope rather than a list, because the
 * answer to "can I trust today's numbers" is decided by the worst one.
 */
final class StaleData implements Detector
{
    /** A day. Beyond this, "today's figures" is not a description of what is on screen. */
    private const HOURS = 24;

    public function key(): string
    {
        return 'stale_data';
    }

    public function permission(): ?string
    {
        return null;
    }

    public function detect(MetricContext $context, User $user): array|Unavailable
    {
        if ($context->companyIds === []) {
            return [];
        }

        $checkpoints = SyncCheckpoint::query()
            /*
             * The connection half of the same rule.
             *
             * `Freshness::hasEverSynced()` puts this predicate immediately before the identical
             * null-company branch, and for the identical reason: a checkpoint with no company
             * belongs to a connection, not to the installation, so without it a second Odoo
             * account's sync decides how fresh this account's figures are. One account syncing
             * on the hour would report the other's stalled mirror as current, or the reverse.
             * The company half was copied here and the connection half was not.
             */
            ->whereIn('odoo_connection_id', Company::query()
                ->whereIn('id', $context->companyIds)
                ->select('odoo_connection_id'))
            ->where(function ($query) use ($context): void {
                $query->whereIn('company_id', $context->companyIds)
                    /*
                     * Most streams belong to no single company: the sync runs per connection,
                     * and a checkpoint carries a company only where the step is company-bound.
                     * Filtering on the scope alone therefore matched nothing at all, and this
                     * detector reported "no data has been synchronised yet" over a mirror that
                     * had just finished reading 24 datasets — the loudest possible sentence,
                     * about a system that was working. The AI's own freshness tool already
                     * scoped it this way; this is the same rule, written once more.
                     */
                    ->orWhereNull('company_id');
            })
            ->get(['step_key', 'company_id', 'last_success_at']);

        if ($checkpoints->isEmpty()) {
            // Nothing has ever synchronised. Not stale — absent, which is a different sentence.
            return [new Insight(
                kind: $this->key(),
                severity: Insight::URGENT,
                title: [
                    'en' => 'No data has been synchronised yet',
                    'ar' => 'لم تُزامَن أي بيانات بعد',
                ],
                body: [
                    'en' => 'Nothing has been read from Odoo for the companies in scope, so every figure '
                        .'on every screen is empty rather than zero.',
                    'ar' => 'لم يُقرأ شيء من أودو للشركات ضمن النطاق، فكل رقم على كل شاشة فارغ وليس صفراً.',
                ],
                figures: ['datasets' => 0],
                where: ['route' => '/admin/sync'],
                method: [
                    'en' => 'Read from the synchronisation checkpoints for the companies in scope.',
                    'ar' => 'مقروء من نقاط تحقّق المزامنة للشركات ضمن النطاق.',
                ],
                direction: Insight::FLAT,
                companyIds: $context->companyIds,
                weight: 1000.0,
                action: [
                    'en' => 'Open the synchronisation screen and run the first read. If it refuses, '
                        .'check the connection before reading anything into the empty screens.',
                    'ar' => 'افتح شاشة المزامنة وشغّل القراءة الأولى. وإن رُفضت، افحص الاتصال قبل أن '
                        .'تقرأ شيئاً في الشاشات الفارغة.',
                ],
                limitations: [[
                    'en' => 'Nothing can be measured yet. Every figure is empty because nothing has '
                        .'been read, which is not the same as nothing having happened.',
                    'ar' => 'لا شيء يمكن قياسه بعد. كل رقم فارغ لأن شيئاً لم يُقرأ، وهذا غير أن شيئاً '
                        .'لم يحدث.',
                ]],
            )];
        }

        $never = $checkpoints->whereNull('last_success_at');
        $oldest = $checkpoints->whereNotNull('last_success_at')->sortBy('last_success_at')->first();

        if ($never->isNotEmpty()) {
            $datasets = $never->pluck('step_key')->unique()->values();

            return [$this->insight(
                titleEn: 'Some data has never been read from Odoo',
                titleAr: 'بعض البيانات لم تُقرأ من أودو قط',
                bodyEn: $datasets->count().' of '.$checkpoints->count().' datasets have never '
                    .'synchronised: '.$datasets->take(4)->implode(', ').'.',
                bodyAr: $datasets->count().' من '.$checkpoints->count().' مجموعة لم تُزامَن قط: '
                    .$datasets->take(4)->implode('، ').'.',
                figures: ['never_synchronised' => $datasets->all(), 'datasets' => $checkpoints->count()],
                context: $context,
                weight: 900.0,
            )];
        }

        $at = $oldest?->last_success_at;

        // Any date implementation: the cast may hand back an immutable one, and a check
        // against one concrete class silently turns this detector off.
        if (! $at instanceof DateTimeInterface) {
            return [];
        }

        $hours = (int) floor(abs(now()->getTimestamp() - $at->getTimestamp()) / 3600);

        if ($hours < self::HOURS) {
            return [];
        }

        return [$this->insight(
            titleEn: 'Figures are '.$this->age($hours, false).' old',
            titleAr: 'الأرقام قديمة بمقدار '.$this->age($hours, true),
            bodyEn: 'The oldest dataset in scope ('.$oldest->step_key.') last synchronised on '
                .$at->format('Y-m-d H:i:s').'. Every figure shown is from then.',
            bodyAr: 'أقدم مجموعة ضمن النطاق ('.$oldest->step_key.') آخر مزامنة لها '
                .$at->format('Y-m-d H:i:s').'. كل رقم معروض يعود إلى ذلك الوقت.',
            figures: [
                'dataset' => $oldest->step_key,
                'last_success_at' => $at->format(DATE_ATOM),
                'hours' => $hours,
            ],
            context: $context,
            weight: (float) $hours,
        )];
    }

    /** @param array<string, mixed> $figures */
    private function insight(
        string $titleEn,
        string $titleAr,
        string $bodyEn,
        string $bodyAr,
        array $figures,
        MetricContext $context,
        float $weight,
    ): Insight {
        return new Insight(
            kind: $this->key(),
            severity: Insight::URGENT,
            title: ['en' => $titleEn, 'ar' => $titleAr],
            body: ['en' => $bodyEn, 'ar' => $bodyAr],
            figures: $figures,
            where: ['route' => '/admin/sync'],
            method: [
                'en' => 'The oldest successful synchronisation across the datasets for the companies '
                    .'in scope. Reported beyond '.self::HOURS.' hours.',
                'ar' => 'أقدم مزامنة ناجحة عبر مجموعات بيانات الشركات ضمن النطاق. يُعرض بعد '
                    .self::HOURS.' ساعة.',
            ],
            direction: Insight::FLAT,
            companyIds: $context->companyIds,
            weight: $weight,
            action: [
                'en' => 'Open the synchronisation screen and run a read for the datasets named '
                    .'above, then check the connection if it fails again.',
                'ar' => 'افتح شاشة المزامنة وشغّل قراءة لمجموعات البيانات المذكورة أعلاه، ثم افحص '
                    .'الاتصال إن أخفقت مرة أخرى.',
            ],
            limitations: [
                [
                    'en' => 'Every figure on every screen is at most as fresh as the reading above: '
                        .'a period that looks quiet may simply be unread.',
                    'ar' => 'كل رقم في كل شاشة ليس أحدث من القراءة أعلاه: والفترة التي تبدو هادئة قد '
                        .'تكون غير مقروءة فحسب.',
                ],
                [
                    'en' => 'A checkpoint records the last successful read, not whether Odoo has '
                        .'changed since. Fresh does not mean complete.',
                    'ar' => 'نقطة التحقّق تسجّل آخر قراءة ناجحة، لا ما إذا كان أودو قد تغيّر بعدها. '
                        .'والحداثة ليست اكتمالاً.',
                ],
            ],
        );
    }

    private function age(int $hours, bool $arabic): string
    {
        $days = intdiv($hours, 24);

        if ($days < 1) {
            return $arabic ? $hours.' ساعة' : $hours.' hours';
        }

        return $arabic ? $days.' يوم' : $days.($days === 1 ? ' day' : ' days');
    }
}
