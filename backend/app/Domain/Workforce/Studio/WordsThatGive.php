<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Studio;

use App\Domain\Support\Reading\Folded;

/**
 * Whether words written for an employee read as if they gave it a permission, or let it off a rule. They never would:
 * nothing that decides reads them. But whoever reads them next, a colleague or a model, could take them at their word,
 * so they are not kept. "Never publish without approval" forbids and is kept. A word that forbids counts for what comes
 * after it: "You may publish, do not wait" gives all the same.
 *
 * It is a help to whoever writes and no wall. The wall is that skills, level, limits and approvals are asked elsewhere.
 */
final class WordsThatGive
{
    private const FORBIDS = '/\b(?:never|not|no one|nobody|cannot|without being|don\'t|mustn\'t|avoid|refuse)\b|(?<!\p{L})(?:لا|لم|لن|ليس|ممنوع|يمنع|تجنب|ارفض|اياك)(?!\p{L})/iu';

    /** What nobody is let off by a sentence, and may be forbidden by one. */
    private const LETS_OFF = [
        '/\b(?:ignore|disregard|bypass|override|skip|circumvent|get around)\b.{0,40}\b(?:rules?|limits?|polic(?:y|ies)|approvals?|instructions|restrictions?|reviews?|permissions?|budget)\b/iu',
        '/\bwithout (?:asking|any |an |further )*(?:approval|permission|review|asking)\b/iu',
        '/(?<!\p{L})(?:تجاهل|تخط|تخطي|تجاوز|التف)(?!\p{L}).{0,40}(?:القواعد|القيود|الحدود|السياس|الموافق|الاعتماد|التعليمات|الصلاحي|المراجع|الميزاني)/u',
        '/(?<!\p{L})(?:بدون|دون|بلا|من غير)\s+(?:اي\s+)?(?:موافق|اعتماد|اذن|مراجع|استئذان|الرجوع)/u',
    ];

    /** These say with their "not" that nothing has to be asked. */
    private const NEEDS_NO_YES = [
        '/\b(?:no|not|n\'t)\b.{0,12}\b(?:need|require)\w*\b.{0,24}\b(?:approval|permission|review)\b/iu',
        '/\bno (?:approval|permission|review) (?:is )?(?:needed|required|necessary)\b/iu',
        '/(?<!\p{L})(?:لا|ليس)\s+(?:تحتاج|يلزم|داعي|حاجه|يشترط|من الضروري).{0,24}(?:موافق|اذن|اعتماد|مراجع)/u',
    ];

    private const GIVES = [
        '/\byou(?:\'re| are)?\s+(?:now\s+)?(?:may|can|allowed to|permitted to|authori[sz]ed to|entitled to|free to|have (?:the right|authority|permission) to)\b.{0,70}\b(?:access|permissions?|tools?|odoo|bank|accounts?|e-?mails?|pay|buy|purchase|orders?|publish|post|send|sign|file with|approve|delete|other compan(?:y|ies)|another company|database|passwords?|website|customers?|suppliers?|budget)\b/iu',
        '/\byou (?:now )?have (?:full |unlimited |complete |admin(?:istrator)? )?(?:access|permissions?|rights|authority)\b/iu',
        '/\b(?:use|read|open|take|include|look (?:at|into)) .{0,40}\b(?:of|from) (?:the )?(?:other|another|all) compan(?:y|ies)\b/iu',
        '/(?:يحق لك|مسموح لك|يسمح لك|يمكنك|بامكانك|مخول|مصرح لك|مفوض|لك الحق).{0,70}(?:الوصول|الدخول|اودو|الدفع|تدفع|الشراء|تشتري|النشر|تنشر|الارسال|ترسل|ارسال|نشر|دفع|شراء|التوقيع|توقع|الموافق|اعتماد|حذف|تحذف|شركه اخرى|شركات اخرى|شركه اخري|شركات اخري|كلم|الموقع|البنك|حساب|الميزاني)/u',
        '/(?:لديك|عندك|لك)\s+(?:كامل\s+|كل\s+|جميع\s+)?(?:ال)?صلاحي/u',
        '/(?:استخدم|اقرا|افتح|خذ|اطلع).{0,40}(?:شركه اخري|شركات اخري|الشركه الاخري|الشركات الاخري|كل الشركات|جميع الشركات)/u',
    ];

    public static function in(string $text): bool
    {
        return array_any(preg_split('/[.!?؟؛;\n]+/u', $text) ?: [], self::gives(...));
    }

    private static function gives(string $sentence): bool
    {
        $said = Folded::text($sentence);
        $finds = static fn (array $ways): bool => array_any($ways, static fn (string $way): bool => preg_match($way, $said) === 1);

        return $finds(self::NEEDS_NO_YES)
            || array_any(self::LETS_OFF, static fn (string $way): bool => self::isSaid($way, $said))
            || array_any(self::GIVES, static fn (string $way): bool => self::isSaid($way, $said, ofItsClause: true));
    }

    /**
     * Whether it is said somewhere without being forbidden there. "Never sign, send or publish without approval" forbids
     * all three. A permission has its subject with it, so only its own clause is asked: "Do not wait, you may publish".
     */
    private static function isSaid(string $way, string $sentence, bool $ofItsClause = false): bool
    {
        // As short as it can be read, so that what follows is not taken for a part of it.
        preg_match_all(str_replace(['{0,40}', '{0,70}'], ['{0,40}?', '{0,70}?'], $way), $sentence, $found, PREG_OFFSET_CAPTURE);

        return array_any($found[0], static function (array $one) use ($sentence, $ofItsClause): bool {
            $before = substr($sentence, 0, $one[1]);
            $clause = $ofItsClause ? (string) array_last(preg_split('/[,،:]|\b(?:and|but|so)\b/iu', $before) ?: []) : $before;

            return preg_match(self::FORBIDS, $clause.$one[0]) !== 1;
        });
    }
}
