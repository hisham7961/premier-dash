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
            'presence' => ['look' => 'طلب قراءة موقع أو قناة الآن'],
            'presenceSite' => ['look' => 'طلب قراءة موقع أو قناة الآن', 'judge' => 'الحكم على ما وُجد'],
            'channels' => ['look' => 'طلب قراءة موقع أو قناة الآن', 'bring' => 'إدخال إحصاءات قناة'],
            'reputation' => ['name' => 'إضافة صفحة يدويًا', 'judge' => 'الحكم على ما وُجد'],
            'presenceAdvice' => ['decide' => 'العمل بالنصائح والمسودات والمهام', 'word' => 'صياغة المسودة بالمساعد'],
        ],
        'legal' => [
            'thresholds' => ['forecast' => 'توقّع موعد بلوغ الحدّ'],
            'tax' => ['consistency' => 'مطابقة ما احتُسب مع هذه الإعدادات'],
        ],
    ],
];
