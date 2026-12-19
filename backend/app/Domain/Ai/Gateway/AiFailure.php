<?php

declare(strict_types=1);

namespace App\Domain\Ai\Gateway;

/**
 * Why an AI request did not produce an answer — one closed vocabulary, in both languages.
 *
 * The brief draws a hard line here: a failure must say which failure it was. "Something went
 * wrong" sends the owner to retry a thing no retry fixes, and it sends the application to
 * retry it too. Two cases in LiteLLM's own contract make that worse than it sounds, and both
 * are the reason this list exists rather than a bare HTTP status:
 *
 * - **A context overflow comes back as HTTP 400**, the same status as a malformed request.
 *   Read by status alone, a question whose only fault was needing a wider window is reported
 *   as "invalid request".
 * - **HTTP 429 is not always rate limiting.** LiteLLM forces 429 when the router runs out of
 *   healthy deployments — a provider outage wearing the status code that means "slow down".
 *   Told to wait and retry, the owner waits for something that will not come back on its own.
 *
 * So the status is a hint and the body decides. `AiChat::classify()` does the reading.
 */
final class AiFailure
{
    /** No gateway address or key has been saved. Nothing to call. */
    public const NOT_CONFIGURED = 'not_configured';

    /** Configured, but the owner has not turned the AI on. */
    public const DISABLED = 'disabled';

    /** The destination is not the configured gateway. Refused before any connection. */
    public const DESTINATION_REFUSED = 'destination_refused';

    /** The gateway did not answer at all: not running, or not reachable. */
    public const UNREACHABLE = 'unreachable';

    /** The gateway rejected Premier's key. */
    public const UNAUTHORIZED = 'unauthorized';

    /** The key is valid but not allowed to use what was asked for. */
    public const FORBIDDEN = 'forbidden';

    /** No such model at this gateway. */
    public const MODEL_NOT_FOUND = 'model_not_found';

    /** The request was malformed. A defect here, not a condition to retry. */
    public const BAD_REQUEST = 'bad_request';

    /** The conversation is wider than the model's context window. */
    public const CONTEXT_WINDOW = 'context_window_exceeded';

    /** The provider's own safety filter refused the content. */
    public const CONTENT_FILTERED = 'content_filtered';

    /** The gateway or the provider took too long. */
    public const TIMEOUT = 'timeout';

    /** Genuinely rate limited: slowing down and retrying is the right answer. */
    public const RATE_LIMITED = 'rate_limited';

    /** A budget — the gateway's or a provider's — is spent. */
    public const BUDGET_EXCEEDED = 'budget_exceeded';

    /** The router has no healthy deployment left. An outage, whatever status it arrived as. */
    public const PROVIDER_FAILURE = 'provider_failure';

    /** The gateway itself failed. */
    public const GATEWAY_ERROR = 'gateway_error';

    /**
     * The gateway failed so many times in a row that calls to it are paused.
     *
     * Not a failure of this request: it was never sent. A dead gateway answers every caller
     * by not answering, and each one pays the whole read timeout to learn it. `Breaker` stops
     * asking for a cooldown, so the tenth reader is told in milliseconds what the first reader
     * waited a minute for.
     */
    public const CIRCUIT_OPEN = 'circuit_open';

    /** The gateway answered, but not with anything this contract can read. */
    public const MALFORMED_RESPONSE = 'malformed_response';

    /**
     * No model the owner has approved can handle this request under the privacy policy.
     *
     * A refusal, not a fallback. The brief is explicit that the alternative — quietly using a
     * provider that is not approved for the data, or dropping the sensitive part and answering
     * the rest — is worse than no answer.
     */
    public const NO_APPROVED_MODEL = 'no_approved_model';

    /** A model is configured but nothing has ever been generated through it. */
    public const NOT_VERIFIED = 'not_verified';

    /** The routing profile asked for does not exist, or is switched off. */
    public const NO_PROFILE = 'no_profile';

    /**
     * One sentence per failure, in both languages.
     *
     * Each says what happened and, where there is one, what to do — including saying plainly
     * when waiting is not the answer.
     *
     * @return array{en: string, ar: string}
     */
    public static function describe(string $failure): array
    {
        return match ($failure) {
            self::NOT_CONFIGURED => [
                'en' => 'The AI gateway has not been configured.',
                'ar' => 'لم تُضبط بوابة الذكاء الاصطناعي.',
            ],
            self::DISABLED => [
                'en' => 'The AI integration is switched off.',
                'ar' => 'تكامل الذكاء الاصطناعي مُطفأ.',
            ],
            self::DESTINATION_REFUSED => [
                'en' => 'The request was addressed somewhere other than the configured gateway, and was refused.',
                'ar' => 'وُجّه الطلب إلى غير البوابة المضبوطة، فرُفض.',
            ],
            self::UNREACHABLE => [
                'en' => 'The AI gateway did not answer. It may not be running.',
                'ar' => 'لم تُجب بوابة الذكاء الاصطناعي. قد تكون متوقفة.',
            ],
            self::UNAUTHORIZED => [
                'en' => 'The AI gateway rejected the saved key.',
                'ar' => 'رفضت البوابة المفتاح المحفوظ.',
            ],
            self::FORBIDDEN => [
                'en' => 'The saved key is not allowed to use this model.',
                'ar' => 'المفتاح المحفوظ غير مخوَّل لاستعمال هذا النموذج.',
            ],
            self::MODEL_NOT_FOUND => [
                'en' => 'The gateway has no model by that name.',
                'ar' => 'لا نموذج بهذا الاسم في البوابة.',
            ],
            self::BAD_REQUEST => [
                'en' => 'The gateway rejected the request as malformed.',
                'ar' => 'رفضت البوابة الطلب لعيب في شكله.',
            ],
            self::CONTEXT_WINDOW => [
                'en' => 'The conversation is longer than this model can read at once. Shorten it, or use a model with a wider context window.',
                'ar' => 'المحادثة أطول مما يقرؤه هذا النموذج دفعة واحدة. اختصرها، أو استعمل نموذجاً بسياق أوسع.',
            ],
            self::CONTENT_FILTERED => [
                'en' => 'The provider’s safety filter refused this content.',
                'ar' => 'رفض مُرشِّح السلامة لدى المزوّد هذا المحتوى.',
            ],
            self::TIMEOUT => [
                'en' => 'The AI gateway took too long to answer.',
                'ar' => 'تأخرت البوابة في الإجابة أكثر من الحد.',
            ],
            self::RATE_LIMITED => [
                'en' => 'Too many requests for now. Waiting a moment and asking again should work.',
                'ar' => 'الطلبات أكثر من الحد الآن. الانتظار قليلاً ثم إعادة السؤال يُفلح غالباً.',
            ],
            self::BUDGET_EXCEEDED => [
                'en' => 'The AI budget is spent. Waiting will not help; the budget has to be raised or reset.',
                'ar' => 'نفدت ميزانية الذكاء الاصطناعي. الانتظار لا يُجدي؛ تُرفع الميزانية أو تُصفَّر.',
            ],
            self::PROVIDER_FAILURE => [
                'en' => 'No model is answering at the moment. This is an outage, not a limit — waiting and retrying will not fix it on its own.',
                'ar' => 'لا نموذج يُجيب الآن. هذا انقطاع خدمة لا حدُّ معدّل — ولا يُصلحه الانتظار وحده.',
            ],
            self::GATEWAY_ERROR => [
                'en' => 'The AI gateway failed while handling the request.',
                'ar' => 'أخفقت البوابة أثناء معالجة الطلب.',
            ],
            self::CIRCUIT_OPEN => [
                'en' => 'The AI gateway has failed repeatedly, so requests to it are paused for a short while. Nothing was sent.',
                'ar' => 'أخفقت البوابة مراراً، فأُوقفت الطلبات إليها مدةً قصيرة. ولم يُرسَل شيء.',
            ],
            self::MALFORMED_RESPONSE => [
                'en' => 'The gateway answered with something this application could not read.',
                'ar' => 'ردّت البوابة بما لا يستطيع التطبيق قراءته.',
            ],
            self::NO_APPROVED_MODEL => [
                'en' => 'No approved model may handle this request under the current privacy settings.',
                'ar' => 'لا نموذج مخوَّل يستطيع تولّي هذا الطلب بإعدادات الخصوصية الحالية.',
            ],
            self::NOT_VERIFIED => [
                'en' => 'This model has never produced an answer here, so it is not in use yet.',
                'ar' => 'لم يُنتج هذا النموذج جواباً هنا قط، فهو ليس قيد الاستعمال بعد.',
            ],
            self::NO_PROFILE => [
                'en' => 'That routing profile does not exist or is switched off.',
                'ar' => 'ملف التوجيه هذا غير موجود أو مُطفأ.',
            ],
            default => [
                'en' => 'The AI request did not complete.',
                'ar' => 'لم يكتمل طلب الذكاء الاصطناعي.',
            ],
        };
    }

    /**
     * Is retrying the same request worth anything?
     *
     * The distinction the two traps above exist to protect: a provider outage arrives with the
     * status code for "slow down", and a spent budget arrives with it too. Neither is fixed by
     * trying again, and a client that treats every 429 as a retry turns an outage into a
     * stampede.
     */
    public static function worthRetrying(string $failure): bool
    {
        return in_array($failure, [self::RATE_LIMITED, self::TIMEOUT, self::UNREACHABLE, self::GATEWAY_ERROR], true);
    }
}
