<?php

declare(strict_types=1);

/* What an AI employee reads of the connectivity center, in the words its results are told by. */
return [
    'titles' => [
        'views' => 'صفحات مركز الربط المؤسسي', 'trace' => 'مصدر الرقم', 'cases' => 'ما لا يتطابق', 'things' => 'ما وُجد بهذا الاسم', 'events' => 'ما حدث',
        'terms' => 'ما تعد به العقود', 'procedures' => 'الإجراءات السارية', 'sources' => 'الأنظمة المرتبطة', 'scenario' => 'ماذا لو', 'records' => 'أول السجلات التي يقوم عليها',
        'promised' => 'ما وُعد به', 'worked_out' => 'المحتسب والمقيَّد', 'rests_on' => 'ما تستند إليه النتيجة', 'levers' => 'الافتراضات',
    ],
    'columns' => [
        'view' => 'المفتاح', 'name' => 'الاسم', 'about' => 'الموضوع', 'value' => 'القيمة', 'beside' => 'إلى جانبه', 'share' => 'الحصة', 'of_before' => 'من الخطوة السابقة', 'day' => 'اليوم', 'began' => 'البداية', 'number' => 'العدد',
        'question' => 'وجه المقارنة', 'from' => 'من', 'to' => 'إلى', 'waits' => 'الانتظار بينهما', 'what' => 'البيان', 'says' => 'التفاصيل', 'source' => 'المصدر', 'kind' => 'النوع', 'expected' => 'المتوقع', 'observed' => 'المرصود',
        'difference' => 'الفرق', 'state' => 'الحالة', 'reason' => 'المعروف عنه', 'days' => 'أيام بقائه مفتوحًا', 'cases' => 'حالات لم تُسوَّ', 'its_number' => 'الرقم', 'undecided' => 'أزواج لم يُبتّ فيها بعد',
        'severity' => 'الأهمية', 'facts' => 'الوقائع', 'events' => 'أحداث هذه الأيام', 'version' => 'الإصدار', 'since' => 'منذ', 'until' => 'حتى', 'passage' => 'النص', 'provider' => 'النظام', 'why' => 'السبب', 'missing' => 'الناقص',
        'partner' => 'الطرف الآخر', 'worked_out' => 'المحتسب', 'credited' => 'المقيَّد', 'open' => 'لم يُقيَّد بعد', 'terms' => 'الشروط السارية', 'dataset' => 'ما يخبر به', 'seen_at' => 'آخر رصد', 'revision' => 'المراجعة',
        'lever' => 'البند', 'assumed' => 'المفترض', 'today' => 'اليوم', 'unit' => 'الوحدة',
    ],
    'as_it_stands' => 'هذه هي القيم التي يبدأ بها الجواب. ولم يُحسب شيء بعد.',
    'supposed' => 'هذه نتيجة افتراضات، ولم يحدث شيء منها. ولم يُحفظ شيء ولم يتغيّر شيء.',
    'known' => ['read' => 'مقروء', 'estimated' => 'مقدّر', 'not_known' => 'غير معروف', 'withheld' => 'محجوب', 'usual' => 'المعتاد'],
    'units' => ['money' => 'مبلغ', 'percent' => 'بالمئة', 'change' => 'تغيّر بالمئة', 'times' => 'ضِعف', 'number' => 'عدد', 'days' => 'أيام'],
    'after' => 'بعد :n',
    'books' => 'الدفاتر في أودو',
    'yes' => 'نعم',
    'no' => 'لا',
    'countries' => ':names',
    'from_step' => 'ابتداءً من :n',
    'below_level' => 'دون :n%',
    'left_out' => 'كُتبت هذه الكلمات لتوجيه أمر إلى مساعد آلي، فلم تُنقل هنا. يمكن قراءتها في الصفحة نفسها.',
    'notes' => ['held_an_order' => 'حاول بعض ما قُرئ توجيه أمر إلى مساعد آلي. لم يُنقل ولم يُنفَّذ منه شيء.'],
    'case' => ':kind، :name: لا يتطابق منذ :days يومًا.',
    'source_stands' => ':name: :state.',
    'kept_aside' => 'أرسل :name عدد :n من السجلات التي تعذّرت قراءتها، وهي ليست ضمن أي رقم.',
    'holes' => ':name: تنقص أيام في :n من المواضع.',
    'of_a_contract' => 'شرط من عقد',
    'of_a_question' => 'سؤال من صفحة ماذا لو',
    'worked_out_now' => 'حُسب الآن مما قُرئ وما افتُرض',
    'of_a_procedure' => 'إجراء معتمد',
    'holds_today' => 'سارٍ اليوم',
    'in_a_paper' => 'الجواب في الوثيقة المعتمدة. افتح الإجراء لقراءته.',
    'ask_until' => ':said ويمكن طلب ذلك حتى :until.',
    'read_from' => 'قُرئ من الصفحة وفق قاعدتها :version.',
];
