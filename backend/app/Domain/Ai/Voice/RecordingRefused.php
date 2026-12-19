<?php

declare(strict_types=1);

namespace App\Domain\Ai\Voice;

use Illuminate\Validation\ValidationException;

/**
 * A recording that was not accepted, with a reason the reader can act on.
 *
 * Same shape as `AttachmentRefused`, and for the same reason: a 422 with a sentence on the
 * field, in both languages, is something both clients already know how to show. "Unsupported
 * audio" is a dead end; "nothing was heard — check that the microphone was allowed" is not.
 */
final class RecordingRefused extends \RuntimeException
{
    public function __construct(
        public readonly string $reason,
        /** @var array{en: string, ar: string} */
        public readonly array $said,
    ) {
        parent::__construct($said['en']);
    }

    public function asValidation(string $locale = 'en'): ValidationException
    {
        return ValidationException::withMessages([
            'recording' => $this->said[$locale] ?? $this->said['en'],
        ]);
    }

    public static function upload(): self
    {
        return new self('upload_failed', [
            'en' => 'The recording did not arrive completely. Try again.',
            'ar' => 'لم يصل التسجيل كاملاً. حاول مرّة أخرى.',
        ]);
    }

    public static function tooLarge(): self
    {
        $most = (int) round(Recordings::maxBytes() / (1024 * 1024));

        return new self('too_large', [
            'en' => "That recording is larger than {$most} MB. Ask a shorter question.",
            'ar' => "حجم التسجيل يتجاوز {$most} ميجابايت. اطرح سؤالاً أقصر.",
        ]);
    }

    public static function tooLong(): self
    {
        $most = Recordings::maxSeconds();

        return new self('too_long', [
            'en' => "A spoken question may run up to {$most} seconds.",
            'ar' => "يمكن أن يستمرّ السؤال المنطوق حتى {$most} ثانية.",
        ]);
    }

    /** Nothing was in it, or nothing could be made out of it. */
    public static function silent(): self
    {
        return new self('silent', [
            'en' => 'No speech was heard in that recording. Check that the microphone was allowed, and speak after the indicator appears.',
            'ar' => 'لم يُسمع أي كلام في هذا التسجيل. تأكّد من السماح باستخدام الميكروفون، وتحدّث بعد ظهور مؤشّر التسجيل.',
        ]);
    }

    public static function format(): self
    {
        $accepted = implode(', ', array_map(
            static fn (string $e): string => '.'.$e,
            Recordings::ACCEPTED,
        ));

        return new self('format', [
            'en' => "That is not a recording Premier can read. Accepted: {$accepted}.",
            'ar' => "هذا ليس تسجيلاً يستطيع بريمير قراءته. الصيغ المقبولة: {$accepted}.",
        ]);
    }
}
