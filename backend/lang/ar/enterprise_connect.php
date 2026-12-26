<?php

declare(strict_types=1);

/** The accounts at providers and what is found in them. */
return [
    'account' => [
        'state' => [
            'draft' => 'لم يكتمل',
            'validated' => 'موصوف ولم يُمنح حق القراءة بعد',
            'authorised' => 'مُنح حق القراءة ولم يُجرَّب بعد',
            'tested' => 'قُرئ مرة ولم يُشغَّل',
            'active' => 'يُقرأ',
            'paused' => 'متوقف مؤقتاً',
            'needs_authority' => 'انتهى حق القراءة',
            'disconnected' => 'مفصول',
            'retired' => 'لم يعد مستخدماً',
        ],
        'origin' => [
            'shipped' => 'يأتي مع المنصة',
            'written' => 'كُتب هنا',
            'file' => 'ملفات تُدخَل يدوياً',
        ],
    ],
    'source' => [
        'state' => [
            'found' => 'عُثر عليه ولم يُسنَد إلى شركة',
            'given' => 'يُقرأ لشركته',
            'ended' => 'لم يعد يُقرأ',
        ],
        'kind' => [
            'store' => 'متجر',
            'marketplace' => 'سوق إلكتروني',
            'ad_account' => 'حساب إعلاني',
            'web_property' => 'قياس موقع إلكتروني',
            'payment_account' => 'حساب لدى بوابة دفع',
            'bank_account' => 'حساب بنكي أو محفظة',
            'carrier' => 'حساب لدى شركة توصيل',
            'warehouse' => 'مستودع',
            'project' => 'مشروع',
            'app' => 'تطبيق',
            'system' => 'نظام خاص بنا',
            'table' => 'جدول من ملفات',
        ],
    ],
];
