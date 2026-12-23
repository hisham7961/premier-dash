<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation;

/**
 * Why one comparison reads the way it does, in both languages.
 *
 * The reconciler used to compose these as English sentences and store the prose. That was fine
 * for the CSV export and wrong everywhere else: the note is the part of a comparison that says
 * whether a difference is a fault or a property of the source, and on an Arabic screen it
 * arrived in English — the one paragraph on the row a reader actually needed.
 *
 * So the reasons are keys, stored as keys, and said in the reader's own language wherever they
 * are shown. The English prose is still written to `note`, because that column is what §31's
 * export carries and an export is read outside this application — but it is composed from the
 * same templates as the Arabic, so the two cannot drift apart.
 *
 * Some reasons carry a detail that only the run knows: which model is missing, what Odoo said
 * when it refused. The detail is stored beside its key and interpolated at `:detail`, so a
 * redacted exception message reaches the reader inside an Arabic sentence rather than instead
 * of one.
 */
final class ComparisonNote
{
    /** Odoo keeps no history of stock on hand, so both sides are read as they stand now. */
    public const NO_STOCK_HISTORY = 'no_stock_history';

    /** Odoo returned nothing for this company and currency; the mirror holds records. */
    public const SOURCE_SILENT = 'source_silent';

    /** The mirror holds nothing; Odoo returned a figure. */
    public const MIRROR_SILENT = 'mirror_silent';

    /** Odoo refused the integration user this aggregate. Carries the redacted message. */
    public const SOURCE_REFUSED = 'source_refused';

    /** The aggregate could not be read at all. Carries the redacted message. */
    public const SOURCE_UNREADABLE = 'source_unreadable';

    /** The model this measure reads is not installed on that database. Carries the model. */
    public const MODEL_ABSENT = 'model_absent';

    /** The run stopped before reaching this unit. Carries the reason it stopped. */
    public const NOT_ATTEMPTED = 'not_attempted';

    /** Why a whole comparison ended early. Kept by its key, and said where it is read. */
    public const SWITCHED_OFF = 'account_switched_off';

    public const KEPT_FAILING = 'kept_failing';

    /** @var array<string, array{en: string, ar: string}> */
    private const ENDED_EARLY = [
        self::SWITCHED_OFF => [
            'en' => 'The account was switched off before the comparison had ended.',
            'ar' => 'أُوقف الحساب قبل أن تنتهي المقارنة.',
        ],
        self::KEPT_FAILING => [
            'en' => 'The comparison could not go on: this platform failed at it three times. What had been '
                .'compared before stays as it is.',
            'ar' => 'لم تستطع المقارنة أن تكمل: أخفقت هذه المنصة فيها ثلاث مرات. وما قورن قبل ذلك يبقى كما هو.',
        ],
    ];

    /** @var array<string, array{en: string, ar: string}> */
    private const SAID = [
        self::NO_STOCK_HISTORY => [
            'en' => 'Stock on hand has no history in Odoo: both figures are as they stand now, '
                .'not as at the date shown.',
            'ar' => 'لا تاريخ للمخزون المتاح في أودو: فكلا الرقمين كما هما الآن، لا كما كانا في '
                .'التاريخ المعروض.',
        ],
        self::SOURCE_SILENT => [
            'en' => 'Odoo reported nothing for this company and currency; the mirror holds '
                .'records for it.',
            'ar' => 'لم يُبلّغ أودو بشيء لهذه الشركة وهذه العملة، بينما تحوي المرآة سجلات لها.',
        ],
        self::MIRROR_SILENT => [
            'en' => 'The mirror holds nothing for this company and currency; Odoo reported a '
                .'figure for it.',
            'ar' => 'لا تحوي المرآة شيئاً لهذه الشركة وهذه العملة، بينما أبلغ أودو برقم لها.',
        ],
        self::SOURCE_REFUSED => [
            'en' => 'Odoo refused the integration user this aggregate: :detail',
            'ar' => 'رفض أودو إعطاء مستخدم التكامل هذا المجموع: :detail',
        ],
        self::SOURCE_UNREADABLE => [
            'en' => 'The aggregate could not be read from Odoo: :detail',
            'ar' => 'تعذّرت قراءة المجموع من أودو: :detail',
        ],
        self::MODEL_ABSENT => [
            'en' => 'The model :detail is not installed on this database, so there is nothing to '
                .'compare the mirror against.',
            'ar' => 'النموذج :detail غير مثبّت على قاعدة البيانات هذه، فليس هناك ما تُقارَن به '
                .'المرآة.',
        ],
        self::NOT_ATTEMPTED => [
            'en' => 'This comparison was not attempted: :detail',
            'ar' => 'لم تُجرَ هذه المقارنة: :detail',
        ],
    ];

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::SAID);
    }

    /**
     * One reason, with the detail only the run knows.
     *
     * @return array{key: string, detail: string}
     */
    public static function with(string $key, string $detail): array
    {
        return ['key' => $key, 'detail' => $detail];
    }

    /**
     * Why a comparison ended before it was done, or null where it did not. What an older one wrote down as
     * a sentence is given as it stands.
     *
     * @return array{en: string, ar: string}|null
     */
    public static function endedBecause(?string $why): ?array
    {
        return $why === null || $why === '' ? null : self::ENDED_EARLY[$why] ?? ['en' => $why, 'ar' => $why];
    }

    /**
     * The sentences for a list of reasons, in both languages, joined as one note.
     *
     * More than one can be true at once — a stock comparison where Odoo answers nothing needs
     * both sentences — so they are collected rather than matched, and dropping either would
     * leave the reader with half the reason.
     *
     * A reason is either a bare key or a `{key, detail}` pair; anything else, and any key this
     * class does not know, is skipped rather than printed, because a stored key from an older
     * release must not become a stray fragment on the screen.
     *
     * @param  array<int, mixed>  $reasons
     * @return array{en: string, ar: string}|null
     */
    public static function said(array $reasons): ?array
    {
        $en = [];
        $ar = [];

        foreach ($reasons as $reason) {
            $key = is_array($reason) ? ($reason['key'] ?? null) : $reason;

            if (! is_string($key) || ! isset(self::SAID[$key])) {
                continue;
            }

            $detail = is_array($reason) ? ($reason['detail'] ?? '') : '';
            $detail = is_scalar($detail) ? (string) $detail : '';

            $en[] = str_replace(':detail', self::ENDED_EARLY[$detail]['en'] ?? $detail, self::SAID[$key]['en']);
            $ar[] = str_replace(':detail', self::ENDED_EARLY[$detail]['ar'] ?? $detail, self::SAID[$key]['ar']);
        }

        if ($en === []) {
            return null;
        }

        return ['en' => implode(' ', $en), 'ar' => implode(' ', $ar)];
    }
}
