<?php

declare(strict_types=1);

/*
 * The work of the office of the company that trades: given by people, by an employee and by a plan, done by the real
 * runner over the invented books, looked at, sent back, waited for and finished. What stands on each stage today is
 * told in the last part. Projects have a section of their own.
 *
 * A run takes some seconds, because each figure is worked out twice, by whoever makes the result and by whoever
 * checks it. So a piece of work that runs has to show something no other does.
 */

require_once __DIR__.'/../WorkforceCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = WorkforceCenter::in($world);
    $here = 'trading';
    // The month before the office was opened, which every question about the books is about.
    $month = ['from' => $center->day(54), 'to' => $center->day(25)];
    $how = static fn (string $method, array $more = []): array => array_replace_recursive(['input' => ['method' => $method, 'period' => $month]], $more);
    $looks = static fn (string $who): array => ['reviewer' => 'u'.$center->people[$who]->id];

    // The first week: ordinary work, one piece with words of a model, and one that leaves something unknown.
    $center->on(21, static function () use ($center, $here, $how, $looks): void {
        $center->give($here, 'manager', 'month', 'financial_analyst', 'نتائج الشهر الماضي وما أثّر فيها', 'لمعرفة ما الذي حرّك الربح قبل اجتماع الإدارة', 'تقرير من صفحتين بالأرقام ومصادرها', $how('finance_picture', ['expects' => ['words' => true, 'language' => 'ar']]));
        $center->give($here, 'chief', 'sales', 'sales_analyst', 'Sales of the last month by product', 'To see which products carried the month', 'A short report with the largest movements', $how('sales_review', $looks('manager')));
        $center->give($here, 'chief', 'calls', 'u:colleague', 'الاتصال بثلاث صيدليات توقفت عن الشراء', 'لنعرف سبب توقفها قبل نهاية الأسبوع', 'سبب التوقف لكل صيدلية');
        $center->onOrder($here, 'colleague', 'calls', 'accept');
        $center->onOrder($here, 'colleague', 'calls', 'ask-back', ['question' => 'هل يشمل ذلك الصيدليات خارج الكويت؟']);
        $center->onOrder($here, 'chief', 'calls', 'answer', ['answer' => 'لا، داخل الكويت فقط.']);
        $center->onOrder($here, 'colleague', 'calls', 'start');
    });

    // What a reviewer sends back comes again corrected, and what the law asks is looked at by whoever knows it.
    $center->on(17, static function () use ($center, $here, $how, $looks): void {
        $center->look($here, 'sales', 'accepted', ['note' => 'The figures agree with the order list.']);
        $center->onOrder($here, 'colleague', 'calls', 'finish', ['done' => 'اثنتان غيّرتا المورد بسبب مدة التوصيل، والثالثة أُغلقت.']);
        $center->look($here, 'month', 'accepted', ['note' => 'تمت المراجعة مع المحاسب.']);
        $center->onOrder($here, 'manager', 'month', 'close');
        $center->give($here, 'owner', 'licence', 'u:manager', 'تجديد عقد إيجار المكتب', 'ينتهي العقد آخر الشهر', 'العقد الموقّع', ['due_on' => $center->day(9)]);
        $center->onOrder($here, 'manager', 'licence', 'accept');
        $center->give($here, 'manager', 'owed', 'receivables_analyst', 'من عليه مبالغ ومنذ متى', 'لترتيب اتصالات التحصيل هذا الأسبوع', 'قائمة بالأعلى خطراً مع مدة التأخر', $how('receivables_check', $looks('chief') + ['priority' => 'high', 'due_on' => $center->day(12)]));
        $center->give($here, 'counsel', 'rules', 'legal_analyst', 'Which rules on value added tax hold in Kuwait today', 'To answer a customer who asks for a tax invoice', 'The rules on record with their day, and what is not known', ['input' => ['method' => 'legal_question', 'skill' => ['place' => 'KW', 'as_of' => $center->day(17)]]] + $looks('owner'));
        $center->look($here, 'owed', 'returned', ['findings' => [['issue' => 'missed_point', 'severity' => 'material', 'said' => 'لا يظهر ما استحق قبل بداية الشهر. أضفه ثم أعد القائمة.']]]);
    });

    $center->on(14, static function () use ($center, $here, $how, $looks): void {
        $center->look($here, 'owed', 'accepted', ['note' => 'صارت القائمة كاملة.']);
        $center->look($here, 'rules', 'accepted', ['qualification' => 'Read on the rules on record alone, without the office of a lawyer']);
        $center->give($here, 'manager', 'levers', 'cfo', 'ماذا لو ارتفعت أسعار البيع؟', 'لنعرف أثر الزيادة على الهامش قبل عرضها', 'أثر الزيادة على الهامش', $how('what_would_happen', $looks('chief')));
        $center->give($here, 'chief', 'shelf', 'product_analyst', 'Products that lie too long', 'To free room before the new shipment', 'Which products, how much and since when', $how('product_review', $looks('manager')));
    });

    $center->on(14, static fn () => $center->give($here, 'chief', 'rivals', 'competitor_analyst', 'أسعار أربعة منافسين في الكويت', 'لنعرف أين نحن أغلى من السوق', 'جدول بالأسعار ومصدر كل سعر', ['begins' => false, 'due_on' => $center->day(4)]));

    $center->on(10, static function () use ($center, $here, $how, $looks): void {
        $center->say('manager', 'POST', $here, "orders/{$center->kept['order.levers']}/details", ['seen' => $center->say('manager', 'GET', $here, 'orders/'.$center->kept['order.levers'])['seen'], 'answers' => ['assumptions__lever' => 'selling_price', 'assumptions__change_percent' => '3']]);
        // This one is refused for good: it answers another question than the one that was asked.
        $center->look($here, 'shelf', 'refused', ['findings' => [['issue' => 'not_what_was_asked', 'severity' => 'critical', 'said' => 'It lists what sells. The question was what does not.']]]);
        $center->give($here, 'chief', 'reorder', 'inventory_monitor', 'ما الذي سينفد خلال شهر', 'لتجهيز طلب الشراء القادم', 'جدول بالمنتجات والكميات وتاريخ النفاد', $how('stock_plan', $looks('manager') + ['due_on' => $center->day(7)]));
    });

    $center->on(7, static function () use ($center, $here, $how, $looks): void {
        $center->look($here, 'levers', 'accepted', ['note' => 'مفيد، والافتراض مذكور بوضوح.']);
        $center->look($here, 'reorder', 'accepted', ['note' => 'أضفت منتجين يدوياً إلى الطلب.']);
        // The Chief of Staff finds something by itself and puts it before a person, who has it done.
        $center->byItself($here, 'chief_of_staff', 'chief', 'open_task', ['title' => 'Two suppliers have the same bank account', 'what' => 'Look whether the two suppliers are one, before the next payment run.', 'due_on' => $center->day(2)]);
        $center->give($here, 'manager', 'again', 'cfo', 'مراجعة النتائج قبل عرضها على الإدارة', 'لنتأكد أن الأرقام لم تتغير منذ أول الشهر', 'الأرقام نفسها مع ما تغيّر منها', $how('figures_examined', $looks('chief')));
    });

    $center->on(3, static function () use ($center, $here, $how, $looks): void {
        $center->look($here, 'again', 'accepted', ['note' => 'تطابقت الأرقام.']);
        $center->give($here, 'chief', 'buyers', 'customer_analyst', 'العملاء الذين قلّ شراؤهم', 'لنبدأ بهم في زيارات الأسبوع القادم', 'قائمة بالعملاء وحجم الانخفاض', $how('customer_review', $looks('manager')));
        $center->give($here, 'manager', 'cash', 'cash_flow_analyst', 'السيولة في الأسابيع الأربعة القادمة', 'لتحديد موعد دفعة المورد الكبير', 'السيولة المتوقعة يوماً بيوم', $how('cash_outlook', $looks('chief')));
    });

    /*
     * Today. For every reason to wait there is a piece of work: `cash` and `buyers` wait for a look. What waits for a
     * yes, for money and under a hold is with the rules and the budgets.
     */
    $center->on(0, static function () use ($center, $here, $how, $looks): void {
        // It waits for an answer about what it cannot guess.
        $center->give($here, 'chief', 'question', 'cco', 'أثر خصم على الأدوات المنزلية', 'لنقرر قبل موسم التخفيضات', 'الأثر على الهامش والمبيعات', $how('what_would_happen', ['to' => 'd'.$center->kept['trading.cfo']]));
        // For other work, for a day to begin, for somebody who was not chosen yet.
        $center->give($here, 'manager', 'letters', 'receivables_analyst', 'مسودة رسائل للعملاء المتأخرين', 'بعد أن تُعرف السيولة ومن عليه مبالغ', 'رسالة لكل عميل', ['after' => [$center->kept['order.cash']], 'due_on' => $center->day(-4)]);
        $center->give($here, 'chief', 'nobody', null, 'Count the spare parts in the second store', 'The count of the year is due', 'A list with quantities', ['department' => $center->department($here, 'operations'), 'priority' => 'low']);
        $center->give($here, 'chief', 'visit', 'u:colleague', 'زيارة العميل الأكبر في حولي', 'لنتفق على مواعيد التسليم الجديدة', 'ما اتُّفق عليه ومن يتابعه', ['due_on' => $center->day(1), 'priority' => 'urgent']);
        // Paused and called off by a person.
        $center->give($here, 'chief', 'paused', 'product_analyst', 'Which products to show at the fair', 'The fair is in two months', 'Ten products with the reason for each', ['begins' => false]);
        $center->onOrder($here, 'chief', 'paused', 'pause', ['why' => 'The place at the fair is not sure yet.']);
        $center->give($here, 'chief', 'off', 'sales_analyst', 'Sales of the old website', 'To close it', 'What was sold there', ['begins' => false]);
        $center->onOrder($here, 'chief', 'off', 'cancel', ['why' => 'The old website was closed last year.']);
        // Nobody here can do what this one asks, so it stands still until a person looks.
        $center->give($here, 'chief', 'stuck', 'data_quality_monitor', 'Translate the catalogue into Turkish', 'A buyer in Izmir asked for it', 'The catalogue in Turkish', ['expects' => ['form' => 'draft']]);
    });
};
