<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Metrics;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Aggregation;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Intelligence\ValueType;

/** What services cost, what was used of them and how long they answered while somebody watched. */
final class OfServices implements MetricsOfAnArea
{
    use Defines;

    private const PERMISSION = Permissions::ENTERPRISE_VIEW_TECHNOLOGY;

    private const GROUP = 'services';

    private const RECORDS = 'told_facts';

    /** What is counted each day anew, and so adds up over the days. The words are those of `usage_days` in `docs/v7/data/DATASETS.md`. */
    public const COUNTED_ANEW = [
        'calls', 'failed_calls', 'tokens_in', 'tokens_out', 'prompt_tokens', 'embedded_tokens', 'cache_read_tokens', 'cache_write_tokens', 'images', 'spoken_characters', 'heard_seconds', 'web_searches',
        'installs', 'removals', 'updates', 'downloads', 'redownloads', 'restored', 'in_app_purchases', 'other_units', 'refunds', 'bundle_credits', 'proceeds', 'crashes', 'not_answering',
        'accepted', 'filtered', 'rate_limited', 'invalid', 'abuse', 'client_discard', 'cardinality_limited',
        'documents',
    ];

    /** How something stands on a day: the last that was told holds. */
    public const STANDS = ['active_people', 'rating', 'ratings', 'crash_free', 'cpu', 'memory', 'disk'];

    public static function all(): array
    {
        $costs = ToldSources::COST_LINES;
        $checks = ToldSources::SERVICE_CHECKS;
        $worse = ['higherIsBetter' => false];
        // What is counted each day anew is added up. How something stands is as it was told last, and only of one thing at a time.
        $adds = "bool_and(f.measure in ('".implode("','", self::COUNTED_ANEW)."'))";
        $stands = "(count(*) = 1 or (bool_and(f.measure in ('".implode("','", self::STANDS)."'))
            and count(distinct (f.connect_source_id, f.project_key, f.resource_key, f.plan_key, f.model, f.platform, f.country)) = 1))";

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
                'en' => 'How much was used of one measure, in its own unit: calls, tokens, active people. Two measures are not added, so it is asked of one or divided by them. Calls, tokens, installs and removals are added up over the days; active people, a rating or a load is as it was told last, for one project and platform at a time.',
                'ar' => 'المستخدم من قياس واحد بوحدته: طلبات أو رموز أو مستخدمون نشطون. لا يُجمع قياسان، فيُسأل عن واحد أو يُقسم حسب القياس.',
            ], ToldSources::USAGE_DAYS, ValueType::DECIMAL, "case when {$adds} then sum(f.value) when {$stands} then (array_agg(f.value order by f.on_day desc, f.id desc))[1] end", [
                'aggregation' => Aggregation::NON_ADDITIVE,
                'companions' => ['measures' => "count(distinct f.measure || ':' || coalesce(f.unit, ''))", 'apart' => "case when {$adds} or {$stands} then 0 else count(*) end"],
                'stateResolver' => static fn (Metric $figure, array $beside): Metric => match (true) {
                    (int) ($beside['measures'] ?? 0) > 1 => Metric::unavailable(Unavailable::UNITS_DO_NOT_CONVERT),
                    (int) ($beside['apart'] ?? 0) > 0 => Metric::missing(Unavailable::DATA_NOT_AVAILABLE, (string) __('enterprise_metrics.untold.apart', [], 'en'), (string) __('enterprise_metrics.untold.apart', [], 'ar')),
                    default => $figure,
                },
            ]),
            self::read('service_seconds_watched', ['en' => 'Seconds services were watched', 'ar' => 'ثواني مراقبة الخدمات'], [
                'en' => 'How long somebody looked. What was not watched is neither up nor down.', 'ar' => 'مدة المراقبة. وما لم يُراقَب لا يُعدّ عاملاً ولا متوقفاً.',
            ], $checks, ValueType::COUNT, 'coalesce(sum(f.watched_seconds), 0)', self::unlessUntold('watched', 'count(*) filter (where f.watched_seconds is null)', 'count(*)')),
            self::read('service_seconds_up', ['en' => 'Seconds services answered', 'ar' => 'ثواني استجابة الخدمات'], [
                'en' => 'How long services answered while they were watched.', 'ar' => 'مدة استجابة الخدمات أثناء مراقبتها.',
            ], $checks, ValueType::COUNT, 'coalesce(sum(f.up_seconds), 0)', self::unlessUntold('up', 'count(*) filter (where f.up_seconds is null)', 'count(*)')),
            self::ratio('service_uptime', ['en' => 'Up while watched', 'ar' => 'نسبة العمل أثناء المراقبة'], [
                'en' => 'Out of the time a service was watched, how much of it the service answered. Without watching there is no figure.', 'ar' => 'نسبة الوقت الذي استجابت فيه الخدمة من وقت مراقبتها. وبلا مراقبة لا رقم.',
            ], $checks, ValueType::PERCENT, ['service_seconds_up', 'service_seconds_watched']),
            self::read('service_calls', ['en' => 'Calls to services', 'ar' => 'طلبات الخدمات'], [
                'en' => 'Calls the watching counted.', 'ar' => 'الطلبات التي عدّتها المراقبة.',
            ], $checks, ValueType::COUNT, 'coalesce(sum(f.calls), 0)', self::unlessUntold('calls', 'count(*) filter (where f.calls is null)', 'count(*)')),
            self::read('service_errors', ['en' => 'Calls that failed', 'ar' => 'طلبات فشلت'], [
                'en' => 'Calls that ended in an error.', 'ar' => 'الطلبات التي انتهت بخطأ.',
            ], $checks, ValueType::COUNT, 'coalesce(sum(f.errors), 0)', self::unlessUntold('errors', 'count(*) filter (where f.errors is null)', 'count(*)') + $worse),
            self::ratio('service_error_rate', ['en' => 'Share of calls that failed', 'ar' => 'نسبة الطلبات الفاشلة'], [
                'en' => 'Failed calls out of every hundred.', 'ar' => 'الطلبات الفاشلة من كل مئة.',
            ], $checks, ValueType::PERCENT, ['service_errors', 'service_calls'], $worse),
        ];
    }
}
