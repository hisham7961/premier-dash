<?php

declare(strict_types=1);

/** أقسام الصفحات التي تطلب أكثر مما تطلبه الصفحة نفسها، بحسب معرّف الصفحة ومعرّف القسم. */
return [
    'parts' => [
        'sales' => ['analysis' => 'تحليل المبيعات'],
        'finance' => ['latePayers' => 'المتأخرون في السداد'],
        'reports' => ['schedules' => 'التقارير المجدولة'],
        'admin' => ['thresholds' => ['brands' => 'قائمة العلامات التجارية']],
        'consolidation' => [
            'group' => ['figures' => 'أرقام المجموعة'],
            'reports' => ['figures' => 'أرقام المجموعة'],
        ],
        'strategy' => [
            'guardian' => ['settings' => 'كيف يراقب الحارس'],
            'incident' => ['acts' => 'ما يمكن فعله حيالها'],
            'knowledge' => ['imports' => 'جداول الشركة وأوراقها'],
            'sources' => ['sites' => 'المواقع التي قُرئت'],
            'expansion' => ['manage' => 'اختيار الأسواق المتابَعة', 'prepare' => 'الخطط وما تحتاجه'],
            'entry' => ['prepare' => 'الخطط وما تحتاجه'],
            'markets' => ['manage' => 'اختيار الأسواق المتابَعة'],
            'market' => ['manage' => 'اختيار الأسواق المتابَعة', 'judge' => 'تسجيل ما رُصد والحكم عليه', 'prepare' => 'الخطط وما تحتاجه'],
            'gaps' => ['judge' => 'تسجيل ما رُصد والحكم عليه'],
            'partners' => ['judge' => 'تسجيل ما رُصد والحكم عليه'],
            'partner' => ['judge' => 'تسجيل ما رُصد والحكم عليه'],
        ],
        'legal' => [
            'thresholds' => ['forecast' => 'توقّع موعد بلوغ الحدّ'],
            'tax' => ['consistency' => 'مطابقة ما احتُسب مع هذه الإعدادات'],
        ],
    ],
];
