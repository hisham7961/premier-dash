<?php

declare(strict_types=1);

/*
 * الكلمات التي يُكتب بها الجواب عن المركز القانوني حين يُبنى هنا لا في صفحة: الجداول التي يعرضها
 * المساعد، وخطوات الوصول إلى النتيجة.
 */
return [
    'severity' => [
        'critical' => 'حرجة',
        'high' => 'مرتفعة',
        'medium' => 'متوسطة',
        'low' => 'منخفضة',
        'none' => 'لا شيء',
    ],

    'determination' => [
        'possible' => 'محتملة',
        'established' => 'ثابتة',
        'determined' => 'صدر فيها قرار',
    ],

    'duty' => [
        'overdue' => 'متأخر',
        'upcoming' => 'قادم',
        'undecided' => 'تعذّر تقييمه',
    ],

    'gap' => [
        'registration_lapsed' => 'تسجيل منقضٍ',
        'duty_applies_with_no_registration_on_record' => 'التزام ينطبق ولا تسجيل مدوَّناً له',
        'obligation_overdue' => 'التزام متأخر',
        'obligation_undecided' => 'التزام تعذّر تقييمه',
        'no_legal_coverage' => 'لا قواعد معتمدة للمكان',
        'no_jurisdiction_on_record' => 'لم يُسجَّل مكان الكيان',
    ],

    'review_state' => [
        'proposed' => 'قرأته المنصة ولم يؤكده أحد',
        'confirmed' => 'أكده شخص',
    ],

    'risk_numbered' => 'المخاطرة رقم :id',
    'words_withheld' => 'لم تُعطَ كلمات هذا المستند للسبب المذكور.',
    'none_recorded' => 'لم تُسجَّل',
    'found' => 'موجود',
    'not_found' => 'جرى البحث عنه ولم يوجد',
    'page' => 'الصفحة :page',
    'line' => 'السطر :line',
];
