<?php

declare(strict_types=1);

namespace App\Domain\Ai\Chat;

/**
 * The questions a module offers, written on the server.
 *
 * §33 names three of these — "Analyze this product", "Explain this sales decline", "Analyze
 * this customer" — and they are here rather than in each client's own translation file for two
 * reasons.
 *
 * The first is parity. §41 asks for the same behaviour on web and on both handsets. If each
 * client holds its own wording, the two drift the first time somebody edits one catalogue, and
 * the owner gets a different answer on their phone than on their desk for a question they
 * believe is the same question.
 *
 * The second is that a question text sent by a client is, from the server's point of view,
 * untrusted prose that will be handed to a model. Composing it here means the model receives
 * the product's own words. It changes nothing about safety — the registry re-authorises every
 * tool call whatever the prompt says — but it removes a channel nobody needs.
 *
 * A reader can still type whatever they like. These are the buttons, not the ceiling.
 */
final class Intents
{
    public const ANALYSE = 'analyse';

    public const EXPLAIN_CHANGE = 'explain_change';

    public const RISKS = 'risks';

    public const COMPARE_YEAR = 'compare_year';

    /**
     * Which questions each subject offers, in the order they should be shown.
     *
     * A single order or invoice has no trend to explain, so it is not offered one: an action
     * that returns "there is nothing to compare" every time teaches the reader to ignore the
     * row of actions.
     *
     * @return array<string, list<string>>
     */
    public static function byKind(): array
    {
        return [
            AskedAbout::PRODUCT => [self::ANALYSE, self::EXPLAIN_CHANGE, self::COMPARE_YEAR, self::RISKS],
            AskedAbout::CUSTOMER => [self::ANALYSE, self::EXPLAIN_CHANGE, self::COMPARE_YEAR, self::RISKS],
            AskedAbout::SUPPLIER => [self::ANALYSE, self::COMPARE_YEAR, self::RISKS],
            AskedAbout::ORDER => [self::ANALYSE, self::RISKS],
            AskedAbout::INVOICE => [self::ANALYSE, self::RISKS],
            AskedAbout::DASHBOARD => [self::ANALYSE, self::EXPLAIN_CHANGE, self::COMPARE_YEAR, self::RISKS],
            AskedAbout::METRIC => [self::EXPLAIN_CHANGE, self::COMPARE_YEAR, self::ANALYSE],
            AskedAbout::REPORT => [self::ANALYSE, self::EXPLAIN_CHANGE],
        ];
    }

    public static function offeredFor(string $kind, string $intent): bool
    {
        return in_array($intent, self::byKind()[$kind] ?? [], true);
    }

    /**
     * The label on the button.
     *
     * @return array<string, array{en: string, ar: string}>
     */
    public static function labels(): array
    {
        return [
            self::ANALYSE => ['en' => 'Analyse this', 'ar' => 'حلّل هذا'],
            self::EXPLAIN_CHANGE => ['en' => 'Explain the change', 'ar' => 'فسّر التغيّر'],
            self::RISKS => ['en' => 'What should worry me?', 'ar' => 'ما الذي يستدعي الانتباه؟'],
            self::COMPARE_YEAR => ['en' => 'Against last year', 'ar' => 'مقارنة بالعام الماضي'],
        ];
    }

    /**
     * The question itself.
     *
     * Written to be answerable: each one asks for figures the tools can actually fetch over
     * the period the screen is showing, and each one says what to do when they are missing.
     * A question that invites a narrative without numbers gets a narrative without numbers.
     */
    public static function question(string $intent, AskedAbout $about, bool $arabic = false): string
    {
        $noun = AskedAbout::nouns()[$about->kind][$arabic ? 'ar' : 'en'];

        if ($arabic) {
            return match ($intent) {
                self::ANALYSE => 'حلّل '.$noun.' المعروض أمامي خلال الفترة نفسها: ما أبرز ما تقوله الأرقام، '
                    .'وما الذي يستحق قراري؟ اعتمد على الأرقام المقاسة ولا تقدّر ما لا تستطيع قياسه.',
                self::EXPLAIN_CHANGE => 'هل تحرّك '.$noun.' خلال هذه الفترة مقارنة بالفترة السابقة لها، '
                    .'وبكم؟ ثم بيّن ما الذي يفسّر التحرّك من واقع الأرقام. إن لم تكفِ البيانات لتفسيره فقل ذلك صراحة.',
                self::RISKS => 'ما الذي يستدعي انتباهي في '.$noun.' خلال هذه الفترة؟ '
                    .'اذكر ما تسنده الأرقام فقط، ورتّبه بحسب أهميته، ولا تستنتج ما لا تثبته البيانات.',
                self::COMPARE_YEAR => 'قارن '.$noun.' في هذه الفترة بالفترة نفسها من العام الماضي: '
                    .'الفرق بالقيمة وبالنسبة. إن كانت الفترة ناقصة أو التاريخ غير مكتمل فقل ذلك بدل تقديم مقارنة مضلّلة.',
                default => 'حلّل '.$noun.' المعروض أمامي.',
            };
        }

        return match ($intent) {
            self::ANALYSE => 'Analyse the '.$noun.' on my screen over the same period: what do the figures '
                .'actually say, and what is worth a decision? Use measured figures and do not estimate '
                .'anything you cannot measure.',
            self::EXPLAIN_CHANGE => 'Has the '.$noun.' moved this period against the period before it, and by '
                .'how much? Then say what the figures show behind the move. If the data does not explain it, '
                .'say so rather than offering a reason.',
            self::RISKS => 'What about this '.$noun.' should concern me over this period? Only what the figures '
                .'support, ordered by what matters most, and nothing inferred beyond them.',
            self::COMPARE_YEAR => 'Compare this '.$noun.' with the same period last year: the difference in value '
                .'and in percent. If the period is partial or the history is incomplete, say so rather than '
                .'presenting a misleading comparison.',
            default => 'Analyse the '.$noun.' on my screen.',
        };
    }
}
