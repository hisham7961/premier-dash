<?php

declare(strict_types=1);

/*
 * What the office remembers, of every kind and in each layer: held, proposed, contradicted, ending, over, replaced
 * and forgotten; what everybody may know; and what somebody wishes for themselves.
 */

require_once __DIR__.'/../WorkforceCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = WorkforceCenter::in($world);
    $here = 'trading';
    $keep = static fn (string $who, string $kind, string $about, string $text, array $more = []): int => (int) $center->say($who, 'POST', $here, 'knowledge', ['kind' => $kind, 'about' => $about, 'text' => $text] + $more)['id'];

    $center->on(21, static function () use ($center, $here, $keep): void {
        $center->kept['fact.friday'] = $keep('chief', 'fact', 'مواعيد التوصيل', 'لا نوصل يوم الجمعة، ويُسلَّم ما طُلب مساء الخميس صباح السبت.', ['language' => 'ar', 'known_as' => ['delivery days', 'أيام التوصيل']]);
        $keep('chief', 'instruction', 'How figures are written for the board', 'Round to whole dinars and say the day of the figure beside it.', ['language' => 'en', 'known_as' => ['rounding']]);
        $keep('chief', 'fact', 'Terms of payment of large customers', 'Hospitals pay within sixty days, everybody else within thirty.', ['language' => 'en', 'known_as' => ['مدة السداد'], 'valid_until' => $center->day(-20)]);
        $keep('chief', 'observation', 'ازدحام المستودع', 'يمتلئ المستودع الثاني في الأسبوع الأخير من كل شهر.', ['language' => 'ar', 'layer' => 'work', 'department_id' => $center->department($here, 'operations'), 'visibility' => 'department', 'observed_on' => $center->day(23)]);
        $keep('chief', 'fact', 'Offer of the autumn', 'Two for one on dressings until the offer ends.', ['language' => 'en', 'valid_until' => $center->day(9)]);
        $center->kept['fact.phone'] = $keep('chief', 'observation', 'Who answers at the clinic', 'The nurse on the morning shift decides what is ordered.', ['language' => 'en']);
    });

    $center->on(14, static function () use ($center, $here, $keep): void {
        $keep('chief', 'lesson', 'ما تعلمناه من جرد العام الماضي', 'ابدأ بالأصناف سريعة الانتهاء، فقد أخذت ضعف الوقت المتوقع.', ['language' => 'ar', 'layer' => 'employee', 'deployment_id' => $center->kept['trading.inventory_monitor'], 'visibility' => 'close']);
        $center->say('chief', 'POST', $here, 'knowledge/'.$center->kept['fact.friday'].'/corrections', ['kind' => 'fact', 'about' => 'مواعيد التوصيل', 'text' => 'نوصل يوم الجمعة إلى المستشفيات وحدها، وبقية العملاء من صباح السبت.', 'language' => 'ar']);
        $center->say('chief', 'POST', $here, 'knowledge/'.$center->kept['fact.phone'].'/forget', ['why' => 'private']);
        $center->say('owner', 'POST', '', '/workforce/center/public-knowledge', [
            'kind' => 'concept', 'title_en' => 'Days of cover', 'title_ar' => 'أيام التغطية', 'text_en' => 'How long the stock lasts at the pace of the last weeks: what is there, divided by what goes out in a day.',
            'text_ar' => 'المدة التي يكفيها المخزون بوتيرة الأسابيع الأخيرة: الموجود مقسوماً على ما يخرج في اليوم.', 'source_name' => 'Example handbook of stores', 'source_url' => 'https://handbook.example/days-of-cover', 'as_of' => $center->day(40),
        ]);
    });

    // Somebody says otherwise than the office does, and what a member proposes waits for a yes.
    $center->on(3, static function () use ($center, $keep): void {
        $keep('chief', 'fact', 'Terms of payment of large customers', 'Hospitals pay within ninety days since the last tender.', ['language' => 'en', 'known_as' => ['مدة السداد'], 'source' => ['kind' => 'person', 'id' => (string) $center->people['chief']->id, 'title' => 'Told at the meeting with the hospital']]);
        $keep('colleague', 'lesson', 'الاتصال بالصيدليات', 'أفضل وقت للاتصال بالصيدليات بين العاشرة والثانية عشرة.', ['language' => 'ar']);
        $keep('manager', 'inference', 'سبب ارتفاع مصاريف الشحن', 'يبدو أن الارتفاع سببه الشحنات الصغيرة المتكررة.', ['language' => 'ar', 'confidence' => 'low']);
        $center->say('chief', 'POST', '', '/workforce/mine/preferences', ['kind' => 'language', 'text' => 'ar', 'office_id' => null]);
        $center->say('chief', 'POST', '', '/workforce/mine/preferences', ['kind' => 'format', 'text' => 'الأرقام أولاً ثم السبب، في صفحة واحدة.', 'office_id' => null]);
        $center->say('owner', 'POST', '', '/workforce/mine/preferences', ['kind' => 'briefing', 'text' => 'كل صباح قبل التاسعة، وما يحتاج قراري أولاً.', 'office_id' => $center->offices['trading']]);
        $center->say('chief', 'POST', '', '/workforce/center/public-knowledge', [
            'kind' => 'observation', 'title_en' => 'When containers are late', 'title_ar' => 'متى تتأخر الحاويات', 'text_en' => 'In the weeks before a long holiday a container takes a third longer.', 'text_ar' => 'تستغرق الحاوية ثلث المدة زيادة في الأسابيع التي تسبق عطلة طويلة.',
            'source_name' => 'Example review of ports', 'source_url' => 'https://ports.example/review', 'as_of' => $center->day(12),
        ]);
    });
};
