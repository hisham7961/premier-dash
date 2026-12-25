<?php

declare(strict_types=1);

/*
 * What the colleagues of the company that trades write to each other and to its employees, and where they sit
 * together: a meeting that was held and confirmed, one that was called off, one for tomorrow, one an employee
 * asked for, and one that is under way.
 */

use Illuminate\Support\Facades\DB;

require_once __DIR__.'/../WorkforceCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = WorkforceCenter::in($world);
    $here = 'trading';
    $write = static fn (string $who, string $kind, array $about, string $words, array $more = []): int => (int) $center->say($who, 'POST', $here, 'messages', ['kind' => $kind, 'about' => $about, 'words' => $words, ...$more])['id'];
    $to = static fn (string $employee): string => 'd'.$center->kept['trading.'.$employee];
    $person = static fn (string $who): string => 'u'.$center->people[$who]->id;
    $call = static fn (string $who, string $subject, string $aim, array $more): int => (int) $center->say($who, 'POST', $here, 'meetings', ['subject' => $subject, 'aim' => $aim, ...$more])['id'];
    $seen = static fn (int $meeting): array => $center->say('chief', 'GET', $here, "meetings/{$meeting}");
    $act = static fn (string $who, int $meeting, string $what, array $body = []): array => $center->say($who, 'POST', $here, "meetings/{$meeting}/{$what}", $body);
    $puts = static function (string $who, int $meeting, string $kind, string $words, array $more = []) use ($center, $here): int {
        $center->say($who, 'POST', $here, "meetings/{$meeting}/items", ['kind' => $kind, 'words' => $words, ...$more]);

        return (int) DB::table('workforce_meeting_items')->where('meeting_id', $meeting)->max('id');
    };

    $center->on(14, static function () use ($center, $here, $write, $person): void {
        $calls = ['kind' => 'order', 'id' => $center->kept['order.calls']];
        $first = $write('chief', 'clarification', $calls, 'تكفينا الصيدليات داخل الكويت هذه المرة.', ['to' => $person('colleague')]);
        $write('colleague', 'answer', $calls, 'واضح، سأبدأ بها صباح الغد.', ['to' => $person('chief'), 'answers' => $first]);
        $write('manager', 'note', ['kind' => 'department', 'id' => $center->department($here, 'finance')], 'يُقفل الشهر يوم الخميس. من لديه قيد متأخر فليرسله قبل ظهر الأربعاء.', ['mentions' => [$center->people['chief']->id]]);
    });

    // Called without an hour it begins at once. One that was held, with what the employees brought to it, and whose minutes stand.
    $center->on(3, static function () use ($center, $here, $write, $person, $call, $seen, $act, $puts): void {
        $held = $call('manager', 'قبل إقفال السنة', 'نتفق على ما يُنجز قبل نهاية السنة ومن يتولاه', [
            'kind' => 'review', 'agenda' => ['المتأخر من التحصيل', 'المصاريف التي ارتفعت', 'ما ينقص المدقق'], 'about' => ['kind' => 'department', 'id' => $center->department($here, 'finance')], 'keeps_words' => true,
            'people' => [$center->people['chief']->id, $center->people['colleague']->id],
            'employees' => [['id' => $center->kept['trading.cfo'], 'asked_for' => 'ملخص مالي للشهر الماضي'], ['id' => $center->kept['trading.receivables_analyst'], 'asked_for' => 'من عليه مبالغ متأخرة، ومنذ متى']],
        ]);
        $act('manager', $held, 'join', ['agrees_to_keep' => true]);
        $act('chief', $held, 'join', ['agrees_to_keep' => true]);
        $center->workNobodyAsksFor();
        $puts('manager', $held, 'said', 'أكبر ثلاثة عملاء وعدوا بالسداد قبل العشرين من الشهر.');
        $question = $puts('chief', $held, 'question', 'هل نؤجل شراء الرفوف إلى يناير؟', ['to' => $person('manager')]);
        $puts('manager', $held, 'said', 'نعم، لا أثر لذلك على التوصيل.', ['answers' => $question]);
        $puts('chief', $held, 'option', 'تقسيط ما على المستشفيين على دفعتين.');
        $puts('manager', $held, 'disagreement', 'دفعة واحدة قبل نهاية السنة أفضل للمدقق.');
        $yes = $puts('manager', $held, 'decision', 'نؤجل شراء الرفوف إلى يناير.');
        $act('chief', $held, "items/{$yes}/decide", ['yes' => true, 'note' => 'على أن نراجعه في الأسبوع الأول.', 'seen' => (int) DB::table('workforce_meeting_items')->where('id', $yes)->value('lock_version')]);
        $puts('chief', $held, 'decision', 'Whether a branch in the Emirates is founded next year', ['belongs_to' => 'strategy']);
        $given = $puts('manager', $held, 'action', 'إرسال كشف الحساب إلى المستشفيين', ['to' => $person('colleague'), 'due_on' => $center->day(-4)]);
        $act('manager', $held, "items/{$given}/give");
        $act('manager', $held, 'end');
        $act('manager', $held, 'confirm', ['digest' => $seen($held)['minutes']['digest']]);
        $write('chief', 'evidence', ['kind' => 'meeting', 'id' => $held], 'رسالة المستشفى الأول وصلت، والموعد فيها كما قيل في الاجتماع.', ['to' => $person('manager')]);
    });

    $center->on(1, static function () use ($center, $here, $write, $to, $person, $call, $seen, $act): void {
        $off = $call('chief', 'Prices of the winter offers', 'Agree on five products for the offer page', ['kind' => 'planning', 'starts_at' => now()->addDays(2)->setTime(8, 0)->toIso8601String(), 'people' => [$center->people['colleague']->id]]);
        $act('chief', $off, 'call-off', ['why' => 'The list of products is being cleaned up first.', 'seen' => $seen($off)['seen']]);

        $write('chief', 'request', ['kind' => 'department', 'id' => $center->department($here, 'operations')], 'أحتاج قائمة بما سينفد من المخزون قبل نهاية الشهر.', ['to' => $to('inventory_monitor'), 'expects' => 'قائمة بالمنتجات والأيام الباقية', 'due_on' => $center->day(-2)]);
        $dear = ['kind' => 'project', 'id' => $center->kept['project.cash']];
        $write('manager', 'escalation', $dear, 'قرار الدفعات يحتاج موافقتك قبل نهاية الأسبوع.', ['to' => $person('chief')]);
        $write('manager', 'handover', ['kind' => 'order', 'id' => $center->kept['order.visit'] ?? $center->kept['order.calls']], 'بدأتُ به ولم أنتهِ: بقي الاتصال الأخير.', ['to' => $person('colleague')]);
        // The one who leads the projects would rather talk than write, and asks for it during one of them.
        $center->kept['order.lead'] = (int) DB::table('workforce_orders')->where(['deployment_id' => $center->kept['trading.chief_of_staff'], 'on_behalf_of' => $center->people['chief']->id])->max('id');
        $center->byItself($here, 'chief_of_staff', 'chief', 'ask_for_a_meeting', ['about' => 'السيولة في الأسابيع القادمة', 'why' => 'الدفعات الكبيرة تتركز في أسبوع واحد.'], 'lead');
    });

    $center->on(0, static function () use ($center, $write, $person, $call, $act, $puts): void {
        $call('chief', 'بداية السنة الجديدة', 'نرتب أولويات يناير', [
            'kind' => 'planning', 'agenda' => ['المشتريات', 'المواعيد القانونية'], 'starts_at' => now()->addDay()->setTime(7, 0)->toIso8601String(),
            'people' => [$center->people['manager']->id, $center->people['counsel']->id, $center->people['colleague']->id],
        ]);
        $now = $call('chief', 'Deliveries of this week', 'Which deliveries are late, and who calls the customer', ['people' => [$center->people['colleague']->id, $center->people['manager']->id]]);
        $act('chief', $now, 'join');
        $act('colleague', $now, 'join');
        $puts('colleague', $now, 'said', 'Two of them wait for the customs, and one for the driver.');
        $puts('chief', $now, 'question', 'Does the hospital know?', ['to' => $person('colleague')]);
        $write('colleague', 'review', ['kind' => 'order', 'id' => $center->kept['order.calls']], 'Looked at once more: the third pharmacy did close.', ['to' => $person('chief')]);
    });
};
