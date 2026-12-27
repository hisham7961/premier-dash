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
    'orders' => [
        'state' => [
            'placed' => ['placed', 'new', 'pending', 'created', 'open', 'on hold', 'جديد', 'قيد الانتظار', 'تم الإنشاء'], 'confirmed' => ['confirmed', 'approved', 'مؤكد', 'تم التأكيد'],
            'processing' => ['processing', 'preparing', 'packed', 'in progress', 'قيد التجهيز', 'قيد التنفيذ', 'قيد المعالجة'], 'shipped' => ['shipped', 'out for delivery', 'on the way', 'تم الشحن', 'قيد التوصيل', 'خرج للتسليم'],
            'delivered' => ['delivered', 'تم التسليم', 'تم التوصيل'], 'completed' => ['completed', 'complete', 'closed', 'مكتمل', 'مكتملة'], 'cancelled' => ['cancelled', 'canceled', 'ملغي', 'ملغاة', 'ملغى'],
            'returned' => ['returned', 'refunded', 'مرتجع', 'تم الإرجاع'], 'failed' => ['failed', 'فشل', 'فاشل'],
        ],
        'payment_state' => [
            'unpaid' => ['unpaid', 'pending', 'not paid', 'غير مدفوع'], 'authorised' => ['authorised', 'authorized', 'محجوز'], 'paid' => ['paid', 'مدفوع', 'تم الدفع'], 'partly_paid' => ['partially paid', 'partly paid', 'مدفوع جزئيًا', 'مدفوع جزئيا'],
            'refunded' => ['refunded', 'مسترد', 'تم الاسترداد'], 'partly_refunded' => ['partially refunded', 'partly refunded', 'مسترد جزئيًا', 'مسترد جزئيا'], 'failed' => ['failed', 'فشل'],
        ],
        'pay_way' => [
            'card' => ['card', 'credit card', 'debit card', 'visa', 'mastercard', 'بطاقة', 'بطاقة ائتمان'], 'cod' => ['cod', 'cash on delivery', 'cash', 'الدفع عند الاستلام', 'نقدًا', 'نقدا', 'كاش'], 'bank' => ['bank transfer', 'bank', 'تحويل بنكي', 'حوالة'],
            'wallet' => ['wallet', 'apple pay', 'محفظة'], 'later' => ['pay later', 'instalments', 'installments', 'تقسيط', 'الدفع لاحقًا'],
        ],
    ],
    'parcels' => ['state' => [
        'made' => ['created', 'new', 'pending', 'pending pickup', 'awaiting pickup', 'label created', 'جديد', 'تم الإنشاء', 'بانتظار الاستلام'],
        'picked_up' => ['picked up', 'collected', 'received from shipper', 'تم الاستلام من المرسل', 'تم الالتقاط'],
        'in_transit' => ['in transit', 'on the way', 'shipped', 'at hub', 'in warehouse', 'في الطريق', 'قيد الشحن', 'تم الشحن'],
        'out_for_delivery' => ['out for delivery', 'with courier', 'with driver', 'خرج للتسليم', 'خرجت للتسليم', 'مع المندوب', 'قيد التوصيل'],
        'delivered' => ['delivered', 'delivered to customer', 'تم التسليم', 'تم التوصيل', 'مسلمة'],
        'failed' => ['failed', 'not delivered', 'undelivered', 'delivery failed', 'failed attempt', 'لم يتم التسليم', 'فشل التسليم'],
        'returning' => ['returning', 'return in progress', 'returning to sender', 'قيد الإرجاع'],
        'returned' => ['returned', 'returned to sender', 'returned to shipper', 'rto', 'rto delivered', 'مرتجع', 'تم الإرجاع', 'أعيدت إلى المرسل'],
        'lost' => ['lost', 'مفقودة', 'مفقود'],
        'cancelled' => ['cancelled', 'canceled', 'ملغي', 'ملغاة', 'ملغية'],
    ]],
    'supplies' => ['state' => [
        'asked' => ['draft', 'requested', 'quotation', 'مسودة', 'مطلوب'],
        'ordered' => ['ordered', 'open', 'sent', 'confirmed', 'approved', 'مؤكد', 'معتمد', 'مفتوح'],
        'partly_received' => ['partially received', 'partly received', 'partial', 'مستلم جزئيًا', 'مستلم جزئيا'],
        'received' => ['received', 'completed', 'closed', 'done', 'مستلم', 'مكتمل'],
        'cancelled' => ['cancelled', 'canceled', 'ملغي'],
    ]],
    'freights' => ['state' => [
        'planned' => ['booked', 'planned', 'محجوزة', 'مخططة'],
        'on_the_way' => ['on the way', 'in transit', 'sailing', 'departed', 'في الطريق', 'غادرت'],
        'arrived' => ['arrived', 'at port', 'وصلت'],
        'cleared' => ['cleared', 'customs cleared', 'تم التخليص'],
        'received' => ['received', 'delivered', 'in store', 'استلمت', 'تم الاستلام'],
        'cancelled' => ['cancelled', 'canceled', 'ملغاة'],
    ]],
];
