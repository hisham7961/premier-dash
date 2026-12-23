<?php

declare(strict_types=1);

/** A legal entity's history, as it is read: what each line is, and what may be said of one that is lost. */
return [
    'withheld' => 'هذا يخصّ شركة لم تعد ضمن صلاحيتك، فلا يمكن عرضه.',

    'consultations_are_yours' => 'الاستشارات المدرجة هنا هي استشاراتك أنت. وما سأله غيرك للمساعد يخصّه ولا يُعرض.',

    'kind' => [
        'consultation' => 'سؤال للمساعد',
        'letter' => 'رسالة',
        'decision' => 'قرار',
        'filing' => 'إقرار',
        'paper' => 'مستند',
        'review' => 'مراجعة من المديرين',
    ],

    'kinds' => [
        'consultation' => 'الاستشارات',
        'letter' => 'الرسائل',
        'decision' => 'القرارات',
        'filing' => 'الإقرارات',
        'paper' => 'المستندات',
        'review' => 'المراجعات',
    ],

    'event' => [
        'assistant_asked' => 'سُئل المساعد',
        'letter_received' => 'وردت رسالة',
        'letter_sent' => 'أُرسلت رسالة',
        'letter_drafted' => 'صيغت مسودة رسالة',
        'paper_filed' => 'حُفظ مستند',
        'filing_prepared' => 'أُعدّ إقرار',
        'filing_submitted' => 'قُدّم إقرار',
        'filing_answered' => 'ردّت الجهة على إقرار',
        'decision_asked' => 'طُلب قرار',
        'decision_made' => 'صدر قرار',
        'company_decided' => 'قرّرت الشركة',
        'executives_reviewed' => 'راجعه المديرون معاً',
    ],

    'paper' => [
        'superseded' => 'حلّت محله نسخة لاحقة',
        'draft' => 'مسودة غير موقّعة',
        'retired' => 'أُخرج من الاستعمال',
    ],

    'decision' => [
        'pending' => 'بانتظار القرار',
        'approved' => 'موافَق عليه',
        'rejected' => 'مرفوض',
        'withdrawn' => 'مسحوب',
        'superseded' => 'تجاوزه طلب لاحق',
    ],

    'answer' => [
        'grounded' => 'مستند إلى قواعد معتمدة',
        'uncertain' => 'غير مؤكد',
        'refused' => 'لم يُذكر لعدم وجود قاعدة معتمدة',
    ],
];
