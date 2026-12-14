<?php

declare(strict_types=1);

namespace App\Domain\Ai\Gateway;

/**
 * A deterministic stand-in for a speech model, for development, demos and the test suite.
 *
 * The same bargain as `MockChat`, and the same two halves of it.
 *
 * **It is labelled.** Every transcript it returns begins with a marker, in both languages,
 * saying no model was called. A screen cannot present one as a real transcript by forgetting
 * to check a flag, because the label is in the words.
 *
 * **It cannot be substituted silently.** It is reached only by routing to a provider whose
 * kind is `mock` — one somebody added, approved and enabled. There is no path from a failed
 * real transcription to this one.
 *
 * And it invents nothing. It does not listen to the recording — it cannot — so it returns a
 * fixed sentence that is obviously not what anybody said, rather than a plausible question
 * that would then be answered with real figures.
 */
final class MockTranscribe implements TranscribeClient
{
    public const LABEL_EN = '[Mock transcript — no model was called.]';

    public const LABEL_AR = '[نصّ تجريبي — لم يُستدعَ أي نموذج.]';

    public function __construct(private readonly ?string $text = null) {}

    public function transcribe(string $model, string $path, string $filename, ?string $language = null): Transcript
    {
        $label = $language === 'ar' ? self::LABEL_AR : self::LABEL_EN;

        return new Transcript(
            text: $this->text ?? $label.' '.($language === 'ar'
                ? 'لم يُنصَت إلى هذا التسجيل.'
                : 'This recording was not listened to.'),
            language: $language,
            // Not zero: nothing here measured a duration, and a zero would read as a
            // recording that lasted no time rather than as one nobody timed.
            seconds: null,
            cost: '0',
            model: $model,
        );
    }
}
