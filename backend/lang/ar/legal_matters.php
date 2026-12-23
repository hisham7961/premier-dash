<?php

declare(strict_types=1);

/* ما يُقال عن المخاطر والقضايا: ما صُحِّح في كل منها، ومن كُلِّف بها. والإنجليزية في الملف المقابل. */
return [
    'given' => [
        'risk' => [
            'title' => 'أُسندت إليك مخاطرة',
            'body' => 'أسند إليك :who مخاطرة على :whose. افتحها لترى موضوعها.',
            'body_plain' => 'أُسندت إليك مخاطرة على :whose. افتحها لترى موضوعها.',
        ],
        'case' => [
            'title' => 'أُسندت إليك قضية',
            'body' => 'أسند إليك :who قضية تخص :whose. افتحها لترى موضوعها.',
            'body_plain' => 'أُسندت إليك قضية تخص :whose. افتحها لترى موضوعها.',
        ],
    ],

    'field' => [
        'severity' => 'الخطورة',
        'likelihood' => 'الاحتمال',
        'confidence' => 'الثقة في الوقائع',
        'statutory_deadline' => 'الموعد القانوني',
        'responsible_user_id' => 'المسؤول',
        'legal_obligation_id' => 'الالتزام الذي تتبعه',
        'required_closure_documents' => 'المستندات اللازمة لإغلاقها',
        'penalty' => 'الغرامة',
        'financial_impact' => 'تكلفة أخرى',
        'filed_on' => 'تاريخ التقديم',
        'hearing_on' => 'الجلسة',
        'action_deadline' => 'آخر يوم للرد',
        'jurisdiction_id' => 'المكان',
        'forum' => 'أين تُنظر',
        'authority_id' => 'الجهة',
        'forum_name' => 'اسم الجهة أو المحكمة',
        'posture' => 'موقفنا فيها',
        'counterparty' => 'الطرف الآخر',
        'reference' => 'الرقم المرجعي',
        'fine' => 'الغرامة',
        'decided_on' => 'تاريخ القرار',
        'due_on' => 'آخر يوم للسداد',
        'paid' => 'الدفعة',
        'paid_on' => 'تاريخ الدفعة',
        'rewritten' => 'أُعيدت كتابته',
    ],

    'affects' => [
        'penalty' => 'الغرامة',
        'financial_impact' => 'التكلفة الأخرى',
        'sales' => 'المبيعات',
        'purchases' => 'المشتريات',
        'tax_on_sales' => 'ضريبة المبيعات',
        'tax_on_purchases' => 'ضريبة المشتريات',
        'tax_on_profit' => 'ضريبة الأرباح',
        'tax_withheld' => 'الضريبة المستقطعة',
        'filed_return' => 'إقرار سبق تقديمه',
        'customer_balances' => 'المستحق على العملاء',
        'supplier_balances' => 'المستحق للموردين',
        'stock' => 'المخزون',
        'cash_and_bank' => 'النقد والبنوك',
        'wages' => 'الأجور',
        'fixed_assets' => 'الأصول الثابتة',
    ],

    'sentence' => [
        'title' => 'العنوان بالإنجليزية',
        'title_ar' => 'العنوان بالعربية',
        'description' => 'الوصف بالإنجليزية',
        'description_ar' => 'الوصف بالعربية',
        'remediation_plan' => 'ما ننوي فعله',
    ],

    'likelihood' => [
        'almost_certain' => 'شبه مؤكّد',
        'likely' => 'مرجّح',
        'possible' => 'ممكن',
        'unlikely' => 'مستبعد',
        'rare' => 'نادر',
    ],
    'evidence_kind' => [
        'document' => 'مستند',
        'transaction' => 'حركة',
        'filing_receipt' => 'إيصال تقديم',
        'correspondence' => 'مراسلة',
        'calculation' => 'احتساب',
        'external_reference' => 'مرجع خارجي',
    ],
    'posture' => [
        'brought_by_us' => 'أقمناها',
        'brought_against_us' => 'أُقيمت علينا',
    ],

    'penalty' => [
        'actual' => ':amount، مفروضة من جهة رسمية',
        'confirmed' => ':amount، وافقت عليها المنشأة',
        'expected' => ':amount، مُقدَّرة من قاعدة',
        'assumed' => ':amount، مفترضة',
    ],
    'between' => 'بين :low و:high',

    'fine_waits' => 'لم يتغيّر شيء بعد. يُحتسب المبلغ الأقل عندما يوافق عليه شخص ثانٍ.',
    'withheld' => 'لا يظهر لك',
    'out_of_reach' => 'ما لا يمكنك فتحه',
];
