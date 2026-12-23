<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use App\Domain\Support\PeriodName;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * How far back the mirror actually reaches, against how far back it was asked to.
 *
 * Every sync step records the oldest date its backfill has reached and the date it is aiming for.
 * While those differ, the mirror holds a shorter history than the dashboard will happily draw a
 * trend across — and a trend that begins at the edge of an import looks exactly like a business
 * that began trading that month.
 *
 * This is the condition that most needs saying out loud rather than only being available: the
 * analytics coverage endpoint already publishes the same dates, but a reader has to go and look at
 * it, while a quality page is where somebody looks when a number seems wrong.
 *
 * **A backfill still running is a warning, not a discrepancy.** It is working as designed and the
 * gap closes on its own. What is a discrepancy is a backfill that stopped short of its target and is
 * no longer progressing, which shows as a complete flag the step does not have with an oldest date
 * that is not the target.
 *
 * **Subscription history is measured separately and reported here too**, because it is the one
 * dataset whose history this platform produces rather than imports: nothing before the first
 * observation exists anywhere, and no amount of re-importing will create it
 * (`docs/v3/SUBSCRIPTION_SOURCE.md` §8).
 */
final class MissingHistoricalPeriods extends MirrorCheck
{
    public function key(): string
    {
        return 'missing_historical_periods';
    }

    public function dataset(): string
    {
        return 'historical coverage';
    }

    public function affectedMetrics(): array
    {
        return ['revenue', 'invoiced_revenue', 'gross_profit', 'inventory_turnover'];
    }

    protected function label(): string
    {
        return 'Missing historical periods';
    }

    protected function labelAr(): string
    {
        return 'فترات تاريخية ناقصة';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Let a running backfill finish; it closes the gap on its own. Where it has '
                .'stopped short, run a full import for the step. A range that begins before the '
                .'mirror reaches is answered with its coverage rather than with a trend, so no '
                .'figure is wrong meanwhile — it is only shorter than it looks.',
            'ar' => 'دع الاستيراد الراجع الجاري يكتمل؛ فهو يغلق الفجوة وحده. وحيث توقّف دون هدفه، '
                .'نفّذ استيراداً كاملاً للخطوة. والمدى الذي يبدأ قبل ما تبلغه المرآة يُجاب بتغطيته لا '
                .'باتجاه، فلا رقم خاطئ في الأثناء — وإنما هو أقصر مما يبدو.',
        ];
    }

    protected function retryAction(): ?string
    {
        return 'api.v1.admin.sync.run';
    }

    public function run(QualityScope $scope): array
    {
        $connections = $scope->connectionIds();

        if ($connections === []) {
            return [];
        }

        $findings = [];

        $rows = DB::table('sync_checkpoints')
            ->whereIn('odoo_connection_id', $connections)
            ->where(fn ($q) => $q->whereNull('company_id')->orWhereIn('company_id', $scope->companyIds))
            ->whereNotNull('backfill_target_date')
            ->get();

        $complete = 0;

        foreach ($rows as $row) {
            $oldest = $row->backfill_oldest_date === null ? null : (string) $row->backfill_oldest_date;
            $target = (string) $row->backfill_target_date;
            $done = (bool) $row->backfill_complete;

            if ($done) {
                $complete++;

                continue;
            }

            $connectionId = (int) $row->odoo_connection_id;
            $company = $row->company_id === null ? null : (int) $row->company_id;
            $shortBy = $oldest === null
                ? null
                : (int) CarbonImmutable::parse($target)->diffInDays(CarbonImmutable::parse($oldest));

            $name = self::called((string) $row->step_key);
            $evidence = [
                'step' => $row->step_key,
                'model' => $row->model,
                'reaches_back_to' => $oldest,
                'asked_to_reach' => $target,
                'short_by_days' => $shortBy,
                'last_success_at' => self::moment($row->last_success_at),
                'records_held' => (int) ($row->total_records ?? 0),
            ];

            // A backfill nobody has touched for a fortnight is not a backfill in progress.
            $stalled = $row->last_success_at !== null
                && CarbonImmutable::parse((string) $row->last_success_at)->lt(CarbonImmutable::now()->subDays(14));

            $findings[] = $stalled
                ? $this->confirmed(
                    Finding::MEDIUM,
                    [
                        'en' => $name['en'].': the history stops short of what was asked for',
                        'ar' => $name['ar'].': التاريخ المستورد أقصر من المطلوب',
                    ],
                    [
                        'en' => 'It reaches back to '.($oldest ?? 'no date at all').' against a '
                            .'target of '.$target.', and has not advanced in a fortnight. Anything '
                            .'measured before that date is measured over records the mirror does '
                            .'not hold.',
                        'ar' => 'تبلغ '.($oldest ?? 'لا تاريخ البتة').' مقابل هدف '.$target
                            .'، ولم تتقدّم منذ أسبوعين. وكل ما يُقاس قبل ذلك التاريخ مقيسٌ على '
                            .'سجلات لا تحويها المرآة.',
                    ],
                    $evidence, $connectionId, $scope->connectionName($connectionId), $company, $scope->companyName($company),
                    $row->last_success_at === null ? null : (string) $row->last_success_at,
                )
                : $this->warning(
                    Finding::LOW,
                    [
                        'en' => $name['en'].': the history is still arriving',
                        'ar' => $name['ar'].': ما زال التاريخ يُستورد',
                    ],
                    [
                        'en' => 'It reaches back to '.($oldest ?? 'no date yet').' and is aiming for '
                            .$target.'. The gap closes on its own, which is why this is a warning: a '
                            .'range starting before the mirror reaches is answered with its coverage '
                            .'rather than with a short trend.',
                        'ar' => 'تبلغ '.($oldest ?? 'لا تاريخ بعد').' وتستهدف '.$target
                            .'. والفجوة تنغلق وحدها، ولهذا هو تحذير: فالمدى الذي يبدأ قبل ما تبلغه '
                            .'المرآة يُجاب بتغطيته لا باتجاه قصير.',
                    ],
                    $evidence, $connectionId, $scope->connectionName($connectionId), $company, $scope->companyName($company),
                    $row->last_success_at === null ? null : (string) $row->last_success_at,
                );
        }

        foreach ($connections as $connectionId) {
            $history = DB::table('odoo_connections')->where('id', $connectionId)->first(['subscription_shape', 'subscription_history_from']);
            $subscriptions = DB::table('sales_orders')
                ->where('odoo_connection_id', $connectionId)
                ->whereIn('company_id', $scope->companyIds)
                ->where('is_subscription', true)
                ->count();

            if ($subscriptions === 0) {
                continue;
            }

            // The one dataset whose history is observed rather than imported, so its gap is
            // permanent and no retry closes it.
            $findings[] = $history?->subscription_history_from === null
                ? $this->warning(
                    Finding::MEDIUM,
                    [
                        'en' => 'No subscription history has been observed yet',
                        'ar' => 'لم يُلاحَظ تاريخ اشتراكات بعد',
                    ],
                    [
                        'en' => $subscriptions.' subscriptions are mirrored and Odoo keeps no record '
                            .'of what any of them was worth in the past, so churn, expansion, '
                            .'contraction and retention have nothing to measure over. Observation '
                            .'begins at the next synchronisation and is never filled in backwards.',
                        'ar' => $subscriptions.' اشتراكاً منسوخة ولا يحتفظ '
                            .'أودو بسجل لما كانت تساويه أيٌّ منها في الماضي، فليس لدى الانتهاء '
                            .'والتوسّع والانكماش والاحتفاظ ما تُقاس عليه. وتبدأ الملاحظة عند '
                            .'المزامنة التالية ولا تُملأ إلى الوراء أبداً.',
                    ],
                    ['subscriptions_mirrored' => $subscriptions, 'observed_from' => null],
                    $connectionId, $scope->connectionName($connectionId),
                )
                : $this->warning(
                    Finding::LOW,
                    [
                        'en' => 'Subscription history begins on '.PeriodName::day((string) $history->subscription_history_from, 'en'),
                        'ar' => 'يبدأ تاريخ الاشتراكات في '.PeriodName::day((string) $history->subscription_history_from, 'ar'),
                    ],
                    [
                        'en' => 'Nothing before that date exists anywhere: Odoo records what a '
                            .'subscription is worth now and not what it was worth, so this platform '
                            .'observes the change as it happens. Periods before it are refused '
                            .'rather than measured from a shorter history, and no re-import will '
                            .'create them.',
                        'ar' => 'لا شيء قبل ذلك التاريخ موجود في أي مكان: فأودو يسجّل ما يساويه '
                            .'الاشتراك الآن لا ما كان يساويه، ولذلك تلاحظ هذه المنصة التغيّر وقت '
                            .'وقوعه. والمدد السابقة له تُرفَض لا تُقاس على تاريخ أقصر، ولن ينشئها أي '
                            .'إعادة استيراد.',
                    ],
                    [
                        'subscriptions_mirrored' => $subscriptions,
                        'observed_from' => (string) $history->subscription_history_from,
                    ],
                    $connectionId, $scope->connectionName($connectionId),
                );
        }

        if ($complete > 0) {
            $findings[] = $this->clean(
                [
                    'en' => $complete.' '.($complete === 1 ? 'step has' : 'steps have').' imported the whole '
                        .'history asked for.',
                    'ar' => 'خطوات استوردت كامل التاريخ المطلوب منها، وعددها '.$complete.'.',
                ],
                ['steps_backfilled' => $complete],
                $this->mirrorWrittenAt($connections),
            );
        }

        return $findings;
    }
}
