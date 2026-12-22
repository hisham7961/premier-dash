<?php

declare(strict_types=1);

return [
    'not_saved' => 'لم يُحفظ شيء. بعض البيانات يحتاج إلى مراجعة.',
    'not_found' => 'لم يبدأ أحد إدخال هذه الشركة.',

    'ways' => [
        'in_odoo' => 'تعمل على أودو هنا',
        'without_odoo' => 'ليست على أودو',
        'planned' => 'لم تتأسس بعد',
        'brought_in' => 'جُلبت من أودو',
    ],

    'what' => [
        'in_odoo' => 'اختر الشركة في أودو. يُؤكَّد أنهما شركة واحدة في خطوة مستقلة، ويؤكدها شخص آخر إن وُجد. وقبل ذلك لا تُقرأ أرقامها هنا.',
        'without_odoo' => 'الشركة مسجَّلة ودفاترها محفوظة في مكان آخر. لا تُنشأ لها شركة في أودو.',
        'planned' => 'الشركة قيد التأسيس. لا يترتب عليها شيء هنا، وتصبح شركة مسجَّلة حين تُحفظ وثيقة السجل الرسمية.',
    ],

    'problems' => [
        // Entering a company saves it the way any later change to it does, and is refused in the same words.
        ...(require __DIR__.'/legal_entities.php')['problems'],
    ],
];
