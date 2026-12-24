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
            'capitalOption' => ['write' => 'كتابته وطلبه'],
            'capitalOptions' => ['write' => 'كتابة ما يُستخدم فيه رأس المال'],
            'portfolio' => ['export' => 'إخراجه في ملف'],
            'portfolioCapital' => ['write' => 'ذكر صلة الخيارات بعضها ببعض'],
            'portfolioCompare' => ['reports' => 'التقارير المكتملة للمجموعة'],
            'portfolioRecord' => ['write' => 'تغييره'],
            'portfolioRecords' => ['write' => 'كتابة سجل جديد'],
            'guardian' => ['settings' => 'كيف يراقب الحارس'],
            'incident' => ['acts' => 'ما يمكن فعله حيالها'],
            'knowledge' => ['imports' => 'جداول الشركة وأوراقها'],
            'sources' => ['sites' => 'المواقع التي قُرئت'],
            'rivals' => ['manage' => 'تسمية المنافسين واختيار ما يُقرأ', 'judge' => 'الحكم على ما وُجد والإضافة إليه'],
            'rivalsCompare' => ['judge' => 'الحكم على ما وُجد والإضافة إليه'],
            'rivalsChanges' => ['answer' => 'الردود ومن ينفّذها'],
            'rival' => ['manage' => 'تسمية المنافسين واختيار ما يُقرأ', 'judge' => 'الحكم على ما وُجد والإضافة إليه', 'answer' => 'الردود ومن ينفّذها'],
            'presence' => ['look' => 'طلب قراءة موقع أو قناة الآن'],
            'presenceSite' => ['look' => 'طلب قراءة موقع أو قناة الآن', 'judge' => 'الحكم على ما وُجد'],
            'channels' => ['look' => 'طلب قراءة موقع أو قناة الآن', 'bring' => 'إدخال إحصاءات قناة'],
            'reputation' => ['name' => 'إضافة صفحة يدويًا', 'judge' => 'الحكم على ما وُجد'],
            'presenceAdvice' => ['decide' => 'العمل بالنصائح والمسودات والمهام', 'word' => 'صياغة المسودة بالمساعد'],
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
