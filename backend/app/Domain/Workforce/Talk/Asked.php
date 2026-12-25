<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Support\Reading\Folded;

/**
 * What a question is after, where the records of an office answer it: read from its words in both languages. Whatever
 * is not plainly one of these is none of them, and nobody guesses.
 */
enum Asked: string
{
    case Doing = 'doing';
    case HeldUp = 'held_up';
    case Results = 'results';
    case Evidence = 'evidence';
    case Cost = 'cost';
    case WhoAreYou = 'who_are_you';
    case Waiting = 'waiting';
    case Meetings = 'meetings';
    case Messages = 'messages';

    /** The words as they stand after {@see Folded}. The first that fits is taken, so the narrower stand first. */
    private const WORDS = [
        'evidence' => '/\b(evidence|sources?|proof|based on|what .{0,20}rests? on)\b|(دليل|ادله|الدليل|مصدر|مصادر|المصادر|استندت|تستند|اعتمدت)/u',
        'cost' => '/\b(costs?|spent|spend|budget)\b|(تكلف|كلفه|كلفت|صرفت|انفقت|ميزانيتك)/u',
        'held_up' => '/\b(stuck|blocked|held up|obstacles?|holding you|waiting for|delay(s|ed)?|late)\b|(متوقف|عالق|عوائق|عقبات|يعطل|يمنعك|تنتظر|متاخر|تاخر)/u',
        'waiting' => '/\b(waits? for me|need(s|ed)? from me|my tasks?|my work|to ?do|remind(er|ers)?|due)\b|(ينتظرني|مهامي|المطلوب مني|مطلوب مني|ذكرني|تذكير|عملي)/u',
        'meetings' => '/\b(meetings?)\b|(اجتماع)/u',
        'messages' => '/\b(messages?|inbox|wrote to me)\b|(رسائل|رسايل|رساله|كتب لي)/u',
        'results' => '/\b(results?|outcomes?|finished|completed|did you (find|do)|deliver(ed|ables?)?)\b|(نتيج|نتايج|نتائج|انجزت|انتهيت|اكملت|توصلت)/u',
        'doing' => '/\b(doing|working on|progress|status|busy)\b|(ماذا تعمل|ماذا تفعل|تعمل عليه|تعمل علي|بماذا تعمل|ما عملك|حاله العمل|تقدم العمل|وين وصلت|اين وصلت)/u',
        'who_are_you' => '/\b(who are you|what can you do|your (role|job|duties)|help)\b|(من انت|ماذا تستطيع|دورك|مهمتك|واجباتك|وظيفتك|مساعده)/u',
    ];

    public static function in(string $question): ?self
    {
        $words = mb_strtolower(Folded::text($question));

        foreach (self::WORDS as $what => $pattern) {
            if (preg_match($pattern, $words) === 1) {
                return self::from($what);
            }
        }

        return null;
    }
}
