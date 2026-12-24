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
        'strategy' => ['accountability' => ['lessons' => 'اعتماد الدروس'], 'decision' => ['acts' => 'ما يمكن فعله بالقرار'], 'warRoom' => ['calls' => 'دعوة المجلس'], 'guardian' => ['settings' => 'كيف يراقب الحارس'], 'incident' => ['acts' => 'ما يمكن فعله حيالها'], 'knowledge' => ['imports' => 'جداول الشركة وأوراقها'], 'sources' => ['sites' => 'المواقع التي قُرئت'], 'rivals' => ['manage' => 'تسمية المنافسين واختيار ما يُقرأ', 'judge' => 'الحكم على ما وُجد والإضافة إليه'], 'rivalsCompare' => ['judge' => 'الحكم على ما وُجد والإضافة إليه'], 'rivalsChanges' => ['answer' => 'الردود ومن ينفّذها'], 'rival' => ['manage' => 'تسمية المنافسين واختيار ما يُقرأ', 'judge' => 'الحكم على ما وُجد والإضافة إليه', 'answer' => 'الردود ومن ينفّذها']],
        'legal' => [
            'thresholds' => ['forecast' => 'توقّع موعد بلوغ الحدّ'],
            'tax' => ['consistency' => 'مطابقة ما احتُسب مع هذه الإعدادات'],
        ],
    ],
];
