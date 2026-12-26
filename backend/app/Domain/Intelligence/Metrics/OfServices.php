<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Metrics;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Intelligence\ValueType;

/** What services cost, what was used of them and how long they answered while somebody watched. */
final class OfServices implements MetricsOfAnArea
{
    use Defines;

    private const PERMISSION = Permissions::ENTERPRISE_VIEW_TECHNOLOGY;

    private const GROUP = 'services';

    private const RECORDS = 'told_facts';

    public static function all(): array
    {
        $costs = ToldSources::COST_LINES;
        $checks = ToldSources::SERVICE_CHECKS;
        $worse = ['higherIsBetter' => false];

        return [
            self::read('service_cost', ['en' => 'Charged by services', 'ar' => 'ما تتقاضاه الخدمات'], [
                'en' => 'What clouds, models, tools and platforms charge, credits taken off and tax with it where they tell it. A line they call an estimate makes it one.',
                'ar' => 'ما تتقاضاه السحابات والنماذج والأدوات والمنصات، بعد خصم الأرصدة ومع الضريبة حيث تُذكر. والبند الذي تصفه بأنه تقديري يجعل الرقم تقديرياً.',
            ], $costs, ValueType::MONEY, 'sum(f.amount)', $worse + [
                'companions' => ['estimated' => 'count(*) filter (where f.is_estimate)', 'rows' => 'count(*)'],
                'stateResolver' => static fn (Metric $figure, array $beside): Metric => ($n = (int) ($beside['estimated'] ?? 0)) === 0 || ! $figure->isAvailable() ? $figure
                    : $figure->doubted((string) __('enterprise_metrics.untold.estimate', ['n' => $n, 'of' => (int) $beside['rows']], 'en'), (string) __('enterprise_metrics.untold.estimate', ['n' => $n, 'of' => (int) $beside['rows']], 'ar'), ['estimated_lines' => $n]),
            ]),
            self::read('service_use', ['en' => 'Used of a service', 'ar' => 'المستخدم من الخدمة'], [
                'en' => 'How much was used of one measure, in its own unit: calls, tokens, active people. Two measures are not added, so it is asked of one or divided by them.',
                'ar' => 'المستخدم من قياس واحد بوحدته: طلبات أو رموز أو مستخدمون نشطون. لا يُجمع قياسان، فيُسأل عن واحد أو يُقسم حسب القياس.',
            ], ToldSources::USAGE_DAYS, ValueType::DECIMAL, 'sum(f.value)', [
                'companions' => ['measures' => "count(distinct f.measure || ':' || coalesce(f.unit, ''))"],
                'stateResolver' => static fn (Metric $figure, array $beside): Metric => (int) ($beside['measures'] ?? 0) < 2 ? $figure : Metric::unavailable(Unavailable::UNITS_DO_NOT_CONVERT),
            ]),
            self::read('service_seconds_watched', ['en' => 'Seconds services were watched', 'ar' => 'ثواني مراقبة الخدمات'], [
                'en' => 'How long somebody looked. What was not watched is neither up nor down.', 'ar' => 'مدة المراقبة. وما لم يُراقَب لا يُعدّ عاملاً ولا متوقفاً.',
            ], $checks, ValueType::COUNT, 'coalesce(sum(f.watched_seconds), 0)'),
            self::read('service_seconds_up', ['en' => 'Seconds services answered', 'ar' => 'ثواني استجابة الخدمات'], [
                'en' => 'How long services answered while they were watched.', 'ar' => 'مدة استجابة الخدمات أثناء مراقبتها.',
            ], $checks, ValueType::COUNT, 'coalesce(sum(f.up_seconds), 0)'),
            self::ratio('service_uptime', ['en' => 'Up while watched', 'ar' => 'نسبة العمل أثناء المراقبة'], [
                'en' => 'Out of the time a service was watched, how much of it the service answered. Without watching there is no figure.', 'ar' => 'نسبة الوقت الذي استجابت فيه الخدمة من وقت مراقبتها. وبلا مراقبة لا رقم.',
            ], $checks, ValueType::PERCENT, ['service_seconds_up', 'service_seconds_watched']),
            self::read('service_calls', ['en' => 'Calls to services', 'ar' => 'طلبات الخدمات'], [
                'en' => 'Calls the watching counted.', 'ar' => 'الطلبات التي عدّتها المراقبة.',
            ], $checks, ValueType::COUNT, 'coalesce(sum(f.calls), 0)'),
            self::read('service_errors', ['en' => 'Calls that failed', 'ar' => 'طلبات فشلت'], [
                'en' => 'Calls that ended in an error.', 'ar' => 'الطلبات التي انتهت بخطأ.',
            ], $checks, ValueType::COUNT, 'coalesce(sum(f.errors), 0)', $worse),
            self::ratio('service_error_rate', ['en' => 'Share of calls that failed', 'ar' => 'نسبة الطلبات الفاشلة'], [
                'en' => 'Failed calls out of every hundred.', 'ar' => 'الطلبات الفاشلة من كل مئة.',
            ], $checks, ValueType::PERCENT, ['service_errors', 'service_calls'], $worse),
        ];
    }
}
