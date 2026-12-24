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
            'plan' => ['prepare' => 'كتابة الخطط وتسجيل تقدمها', 'approve' => 'البت في الخطط', 'words' => 'صياغة الخطط بنموذج لغوي'],
            'plans' => ['prepare' => 'كتابة الخطط وتسجيل تقدمها'],
            'objectives' => ['prepare' => 'كتابة الخطط وتسجيل تقدمها'],
            'initiatives' => ['prepare' => 'كتابة الخطط وتسجيل تقدمها'],
            'analyses' => ['prepare' => 'كتابة الخطط وتسجيل تقدمها'],
            'analysis' => ['prepare' => 'كتابة الخطط وتسجيل تقدمها'],
        ],
        'legal' => [
            'thresholds' => ['forecast' => 'توقّع موعد بلوغ الحدّ'],
            'tax' => ['consistency' => 'مطابقة ما احتُسب مع هذه الإعدادات'],
        ],
    ],
];
