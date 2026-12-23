<?php

declare(strict_types=1);

/*
 * ما تنص عليه القاعدة المعتمدة بكلمات مأخوذة من حقولها. لا قانون في هذا الملف: كل رقم وكل نص يأتي من
 * النسخة التي اعتمدها شخص.
 */
return [
    'kind' => [
        'applicability' => 'شروط الانطباق',
        'registration_threshold' => 'حد التسجيل',
        'rate' => 'النسبة',
        'exemption' => 'الإعفاء',
        'deductible_cost' => 'تكلفة قابلة للخصم',
        'due_date' => 'موعد الاستحقاق',
        'penalty' => 'الغرامة',
        'filing_requirement' => 'الإقرار المطلوب',
        'record_keeping' => 'حفظ السجلات',
        'product_requirement' => 'متطلب المنتج',
        'cross_border_treatment' => 'المعاملة عبر الحدود',
        'loss_relief' => 'ترحيل الخسائر',
        'meeting_quorum' => 'نصاب الاجتماع',
        'entity_form' => 'شكل قانوني للشركة',
        'event_duty' => 'التزام ينشأ عن حدث',
        'renewal_cycle' => 'تجديد',
        'profit_division' => 'تقسيم الربح',
        'double_tax_relief' => 'رفع الازدواج الضريبي',
    ],

    'over' => [
        'day' => 'يوم',
        'month' => 'شهر',
        'quarter' => 'ربع سنة',
        'half_year' => 'نصف سنة',
        'year' => 'سنة',
        'rolling_12_months' => 'أي اثني عشر شهراً متتالية',
        'calendar_year' => 'سنة ميلادية',
        'fiscal_year' => 'سنة مالية',
        'fiscal_half_year' => 'نصف السنة المالية',
        'fiscal_quarter' => 'ربع السنة المالية',
        'since_inception' => 'كامل المدة منذ البداية',
        'per_transaction' => 'معاملة واحدة',
    ],

    'says' => [
        'applicability' => 'تنطبق حيث تتحقق شروطها',
        'threshold' => ':figure خلال :period',
        'threshold_ends_below' => ':figure خلال :period؛ والنزول عنه ينهي الالتزام',
        'rate' => ':figure',
        'rate_per' => ':figure عن :period',
        'exempt_full' => ':scope، بالكامل',
        'exempt_rate' => ':scope، بنسبة :figure',
        'exempt' => ':scope',
        'cost' => 'المطلوب إثباته: :evidence',
        'cost_limited' => 'المطلوب إثباته: :evidence الحد: :restriction',
        'day_of_month' => 'اليوم :n من الشهر',
        'last_day_of_month' => 'آخر يوم من ذلك الشهر',
        'last_day_of_a_month' => 'آخر يوم من الشهر :month',
        'day_and_month' => 'اليوم :day من الشهر :month',
        'months' => '{1} شهر واحد|{2} شهران|[3,10] :count أشهر|[11,*] :count شهراً',
        'days' => '{1} يوم واحد|{2} يومان|[3,10] :count أيام|[11,*] :count يوماً',
        'years' => '{1} سنة واحدة|{2} سنتان|[3,10] :count سنوات|[11,*] :count سنة',
        'due' => ':offset، ابتداءً من: :anchor',
        'due_same' => ':anchor',
        'penalty_up_to' => ':figure، بحد أقصى :cap',
        'filing' => ':form، مرة كل :period',
        'keep' => 'تُحفظ مدة :length',
        'keep_from' => 'تُحفظ مدة :length، ابتداءً من: :anchor',
        'limit' => ':names، بحد أقصى :figure',
        'cross' => ':answer',
        'cross_names' => ':answer (:names)',
        'loss_none' => 'لا تُرحَّل الخسارة',
        'loss_years' => 'تُرحَّل مدة :length، وتُخصم مما لا يزيد على :cap من الربح',
        'loss_indefinite' => 'تُرحَّل بلا حد زمني، وتُخصم مما لا يزيد على :cap من الربح',
        'quorum' => ':figure من الشركة',
        'quorum_notice' => ':figure من الشركة، بإشعار مدته :length',
    ],
];
