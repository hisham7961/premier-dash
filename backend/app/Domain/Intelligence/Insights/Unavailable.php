<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights;

use App\Domain\Analytics\Support\Unavailable as Reason;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Support\PeriodName;
use JsonSerializable;

/**
 * Why a detector could not answer — which is a different thing from answering "nothing".
 *
 * The distinction the brief draws between *verified zero*, *missing information* and
 * *incomplete history* is the whole reason this class exists. "No anomalies" and "not enough
 * history to look for anomalies" look identical on a screen that only renders insights, and
 * only one of them is reassuring.
 */
final class Unavailable implements JsonSerializable
{
    /** There is history, but not enough of it for the method to mean anything. */
    public const TOO_LITTLE_HISTORY = 'too_little_history';

    /** The dataset this needs has never been synchronised. */
    public const NOT_SYNCHRONISED = 'not_synchronised';

    /** The reader may not see what it would have to read. */
    public const NOT_PERMITTED = 'not_permitted';

    /** The metric it needs is not available for the companies in scope. */
    public const METRIC_UNAVAILABLE = 'metric_unavailable';

    /**
     * There is history, and enough of it, but nothing in it to compare against.
     *
     * Distinct from too little history on purpose: a period in which most buckets record no
     * trade has plenty of measurements and no typical figure among them. Reported rather than
     * swallowed, because a screen that renders only findings reads an empty answer as "nothing
     * unusual happened" (FOR-01).
     */
    public const NO_BASELINE = 'no_baseline';

    /**
     * The period asked about begins before this platform started observing.
     *
     * Distinct from too little history, which says the record is short. This says the record does
     * not reach the period at all, and never will: subscription movement is measured from
     * observations this platform writes as they happen and nothing is backfilled
     * (`docs/v3/SUBSCRIPTION_SOURCE.md` §8), so a period before the first observation has no
     * measurement in it and cannot acquire one later.
     */
    public const NO_OBSERVED_HISTORY = 'no_observed_history';

    /**
     * @param  array{en: string, ar: string}  $said
     */
    public function __construct(
        public readonly string $reason,
        public readonly array $said,
        public readonly ?int $needs = null,
        public readonly ?int $has = null,
    ) {}

    /**
     * @param  string  $what  what is being counted, in English
     * @param  string|null  $whatAr  the same noun in Arabic. Without it the Arabic sentence
     *                               says "8 are needed" and leaves the reader to guess eight
     *                               of what, which the English sentence never does.
     */
    public static function tooLittleHistory(
        int $needs,
        int $has,
        string $what = 'periods',
        ?string $whatAr = null,
    ): self {
        return new self(self::TOO_LITTLE_HISTORY, [
            'en' => 'Not enough history: '.$needs.' '.$what.' are needed and '.$has.' are available.',
            'ar' => 'التاريخ غير كافٍ: المطلوب '.$needs.' والمتاح '.$has.' ('.($whatAr ?? 'فترة').').',
        ], $needs, $has);
    }

    public static function notSynchronised(string $dataset): self
    {
        return new self(self::NOT_SYNCHRONISED, [
            'en' => 'The '.$dataset.' data has not been synchronised, so this cannot be checked.',
            'ar' => 'لم تُزامَن بيانات '.$dataset.'، فلا يمكن فحص هذا.',
        ]);
    }

    /**
     * @param  string  $what  the bucket as a noun, in English — "day", "month"
     * @param  string  $whatAr  the same noun in Arabic
     */
    public static function noBaseline(string $what, string $whatAr): self
    {
        return new self(self::NO_BASELINE, [
            'en' => 'Most of this period recorded no trade, so there is no typical '.$what
                .' to measure an unusual one against.',
            'ar' => 'أغلب هذه المدة بلا تجارة، فلا '.$whatAr.' معتاد يُقاس عليه غير المعتاد.',
        ]);
    }

    /**
     * The reader holds the detector's own permission and not what the check would have to read.
     *
     * Distinct from the engine's `withheld` list, which names a check that was never run at all.
     * This is a check that ran as far as finding out that there was nothing in it this reader may
     * see - a budget on a figure their role does not open, for instance - and said so rather than
     * returning an empty list that reads as "nothing is wrong".
     *
     * @param  string  $what  what could not be read, as a noun phrase in English
     * @param  string|null  $whatAr  the same phrase in Arabic
     */
    public static function notPermitted(string $what, ?string $whatAr = null): self
    {
        return new self(self::NOT_PERMITTED, [
            'en' => 'This check needs '.$what.', which your permissions do not open.',
            'ar' => 'يحتاج هذا الفحص إلى '.($whatAr ?? $what).'، وصلاحياتك لا تتيحه.',
        ]);
    }

    /**
     * @param  string  $what  what is observed, as a noun phrase in English
     * @param  string  $whatAr  the same phrase in Arabic
     * @param  string|null  $from  the first day observed, or null where nothing has been
     */
    public static function noObservedHistory(string $what, string $whatAr, ?string $from): self
    {
        return new self(self::NO_OBSERVED_HISTORY, [
            'en' => $from === null
                ? 'No '.$what.' has been recorded yet. It is observed from each synchronisation '
                    .'onwards and never reconstructed from the past, so this becomes answerable '
                    .'once there is a record to measure over.'
                : 'This period begins before '.PeriodName::day($from, 'en').', the first day '.$what.' was observed. The '
                    .'record is never filled in backwards, so earlier periods stay unanswerable '
                    .'rather than being measured from a shorter history.',
            'ar' => $from === null
                ? 'لم يُسجَّل '.$whatAr.' بعد. فهو يُلاحَظ من كل مزامنة فصاعداً ولا يُعاد بناؤه من '
                    .'الماضي، فيصير هذا قابلاً للإجابة متى وُجد سجلّ يُقاس عليه.'
                : 'تبدأ هذه المدة قبل '.PeriodName::day($from, 'ar').'، وهو أول يوم لوحظ فيه '.$whatAr.'. والسجلّ لا '
                    .'يُملأ إلى الوراء أبداً، فتبقى المدد الأسبق بلا جواب بدل قياسها على تاريخ أقصر.',
        ]);
    }

    /**
     * @param  string  $metric  the identifier of a figure of the registry, or a figure named in English
     * @param  string|null  $metricAr  the same name in Arabic, for one the registry does not hold
     */
    public static function metricUnavailable(string $metric, ?string $metricAr = null): self
    {
        $known = MetricRegistry::has($metric) ? MetricRegistry::get($metric) : null;

        return new self(self::METRIC_UNAVAILABLE, [
            'en' => 'A figure this needs is not available for the companies in scope: '.($known->label ?? $metric).'.',
            'ar' => 'رقم يلزم لهذا غير متاح للشركات ضمن النطاق: '.($known->labelAr ?? $metricAr ?? $metric).'.',
        ]);
    }

    /**
     * The value of subscriptions kept in several Odoo accounts, in the words the figure itself is refused in.
     *
     * @param  array<string, mixed>  $answer  what `SubscriptionMovement` said
     */
    public static function keptApart(array $answer): ?self
    {
        return ($answer['reason'] ?? null) !== Reason::BOOKS_IN_SEVERAL_ACCOUNTS
            ? null
            : new self(self::METRIC_UNAVAILABLE, ['en' => (string) $answer['basis'], 'ar' => (string) $answer['basis_ar']]);
    }

    /** @return array<string, mixed> */
    /**
     * Plain data for the cache — see `Insight::toCacheArray()` for why findings travel as data.
     *
     * Here the API's shape and the cache's shape coincide, because all four fields go out to a
     * client as they are. `jsonSerialize()` is reused rather than copied so they cannot drift,
     * and the round-trip test holds every constructor argument.
     *
     * @return array<string, mixed>
     */
    public function toCacheArray(): array
    {
        return $this->jsonSerialize();
    }

    /** @param array<string, mixed> $row */
    public static function fromCacheArray(array $row): self
    {
        return new self(
            reason: (string) $row['reason'],
            said: (array) $row['said'],
            needs: isset($row['needs']) ? (int) $row['needs'] : null,
            has: isset($row['has']) ? (int) $row['has'] : null,
        );
    }

    public function jsonSerialize(): array
    {
        return [
            'reason' => $this->reason,
            'said' => $this->said,
            'needs' => $this->needs,
            'has' => $this->has,
        ];
    }
}
