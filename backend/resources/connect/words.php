<?php

declare(strict_types=1);

/*
 * How the tables of others say in what state something is: our word => theirs, in small letters. A word that is not here
 * is asked for, never guessed.
 */
return [
    'movements' => ['state' => [
        'booked' => ['booked', 'posted', 'completed', 'complete', 'cleared', 'settled', 'processed', 'executed', 'successful', 'success', 'مقيد', 'مقيدة', 'مكتمل', 'مكتملة', 'منفذ', 'منفذة', 'مرحل', 'مرحلة', 'ناجحة', 'تم التنفيذ'],
        'pending' => ['pending', 'on hold', 'hold', 'held', 'authorised', 'authorized', 'processing', 'in progress', 'in process', 'uncleared', 'not cleared', 'awaiting', 'scheduled', 'معلق', 'معلقة', 'محجوز', 'محجوزة', 'قيد التنفيذ', 'قيد المعالجة', 'قيد الانتظار', 'تحت التحصيل', 'مجدولة'],
        'reversed' => ['reversed', 'معكوس', 'معكوسة', 'تم العكس'],
    ]],
    'payouts' => ['state' => [
        'paid' => ['paid', 'paid out', 'transferred', 'settled', 'deposited', 'remitted', 'مدفوع', 'مدفوعة', 'محول', 'محولة', 'تم الدفع', 'تم التحويل'],
        'planned' => ['planned', 'pending', 'scheduled', 'unpaid', 'not paid', 'upcoming', 'due', 'awaiting payment', 'معلق', 'معلقة', 'غير مدفوع', 'غير مدفوعة', 'مستحق', 'مستحقة', 'قيد الانتظار'],
        'on_the_way' => ['in transit', 'on the way', 'processing', 'in progress', 'initiated', 'قيد التحويل', 'قيد المعالجة', 'قيد التنفيذ'],
        'held' => ['held', 'on hold', 'hold', 'reserved', 'محجوز', 'محجوزة', 'موقوف', 'موقوفة'],
        'failed' => ['failed', 'returned', 'rejected', 'فشل', 'فشلت', 'مرفوض', 'مرفوضة'],
        'cancelled' => ['cancelled', 'canceled', 'ملغي', 'ملغاة', 'ملغى'],
    ]],
    'ledger_entries' => ['state' => [
        'posted' => ['posted', 'approved', 'final', 'مرحل', 'مرحلة', 'معتمد', 'معتمدة'],
        'draft' => ['draft', 'unposted', 'not posted', 'pending', 'parked', 'مسودة', 'غير مرحل', 'غير مرحلة', 'معلق', 'معلقة'],
        'void' => ['void', 'voided', 'cancelled', 'canceled', 'reversed', 'ملغي', 'ملغاة', 'ملغى', 'لاغي'],
    ]],
];
