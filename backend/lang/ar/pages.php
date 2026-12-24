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
            'capitalOption' => ['write' => 'كتابته وطلبه'], 'capitalOptions' => ['write' => 'كتابة ما يُستخدم فيه رأس المال'], 'portfolio' => ['export' => 'إخراجه في ملف'], 'portfolioCapital' => ['write' => 'ذكر صلة الخيارات بعضها ببعض'], 'portfolioCompare' => ['reports' => 'التقارير المكتملة للمجموعة'], 'portfolioRecord' => ['write' => 'تغييره'], 'portfolioRecords' => ['write' => 'كتابة سجل جديد'],
            'guardian' => ['settings' => 'كيف يراقب الحارس'], 'incident' => ['acts' => 'ما يمكن فعله حيالها'], 'knowledge' => ['imports' => 'جداول الشركة وأوراقها'], 'sources' => ['sites' => 'المواقع التي قُرئت']],
        'legal' => [
            'thresholds' => ['forecast' => 'توقّع موعد بلوغ الحدّ'],
            'tax' => ['consistency' => 'مطابقة ما احتُسب مع هذه الإعدادات'],
        ],
    ],
];
