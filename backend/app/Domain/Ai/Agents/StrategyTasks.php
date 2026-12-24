<?php

declare(strict_types=1);

namespace App\Domain\Ai\Agents;

/** The kinds of question the adviser on strategy answers, and the words that name each. */
final class StrategyTasks
{
    public const OVERVIEW = 'strategy_overview';

    public const ALL = [
        self::OVERVIEW, 'strategy_competitors', 'strategy_markets', 'strategy_opportunities', 'strategy_incidents',
        'strategy_plans', 'strategy_decisions', 'strategy_briefs', 'strategy_portfolio', 'strategy_costs', 'strategy_adviser',
    ];

    /** Each word names the strategic center and nothing the other specialists answer about. */
    public const WORDS = [
        'strategy_portfolio' => [
            'compare our companies strateg', 'strategic portfolio', 'المحفظة الاستراتيجية', 'مقارنة شركاتنا استراتيج',
        ],
        'strategy_costs' => ['research budget', 'research cost', 'cost of the research', 'ميزانية البحث', 'تكلفة البحث', 'تكاليف البحث'],
        'strategy_adviser' => ['strategy adviser', 'strategy advisor', 'strategic adviser', 'strategic advisor', 'مستشار الاستراتيجية', 'المستشار الاستراتيجي'],
        'strategy_decisions' => ['decision board', 'strategic decision', 'war room', 'لوحة القرارات', 'القرارات الاستراتيجية', 'قرار استراتيجي', 'غرفة القرار'],
        'strategy_briefs' => ['last brief', 'daily brief', 'weekly brief', 'monthly brief', 'quarterly brief', 'executive brief', 'latest brief', 'الموجز', 'موجز اليوم'],
        'strategy_competitors' => ['competitor', 'our competition', 'our rivals', 'المنافسين', 'المنافسون', 'منافسينا', 'منافسونا', 'منافسين لنا', 'منافس جديد'],
        'strategy_opportunities' => ['strategic opportunit', 'business opportunit', 'growth opportunit', 'new opportunit', 'our opportunit', 'فرص النمو', 'فرصة نمو', 'فرص جديدة', 'فرصة جديدة', 'الفرص الاستراتيجية', 'فرص الأعمال'],
        'strategy_incidents' => ['guardian', 'open incident', 'business incident', 'incidents are open', 'الحوادث المفتوحة', 'حوادث الأعمال', 'الحارس', 'الحراس'],
        'strategy_markets' => ['market gap', 'which markets should', 'markets we follow', 'market entry', 'فجوات السوق', 'فجوة في السوق', 'دخول السوق', 'دخول سوق', 'الأسواق التي نتابع'],
        'strategy_plans' => ['strategic plan', 'strategic goal', 'strategic objective', 'our objectives', 'key result', 'الخطة الاستراتيجية', 'خطتنا الاستراتيجية', 'الهدف الاستراتيجي', 'الأهداف الاستراتيجية', 'أهدافنا الاستراتيجية', 'النتائج الرئيسية'],
        self::OVERVIEW => ['strategic', 'our strategy', 'strategy center', 'strategy centre', 'الاستراتيج', 'استراتيجيتنا'],
    ];
}
