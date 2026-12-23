<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments;

use Illuminate\Validation\ValidationException;

/**
 * An upload that was not accepted, with a reason the reader can act on.
 *
 * Every refusal here says what to do instead, because "unsupported file type" is a dead end
 * and "macro-enabled workbooks are not accepted — save it as .xlsx" is not. Both languages,
 * because the owner reads Arabic by default.
 *
 * Thrown as a `ValidationException` so it reaches the client as a 422 with the message on the
 * field, like every other refused input, rather than as a bespoke error shape the two clients
 * would each have to learn.
 */
final class AttachmentRefused extends \RuntimeException
{
    public function __construct(
        public readonly string $reason,
        /** @var array{en: string, ar: string} */
        public readonly array $said,
    ) {
        parent::__construct($said['en']);
    }

    /** Turn this into the 422 the client sees, in the reader's own language. */
    public function asValidation(string $locale = 'en'): ValidationException
    {
        return ValidationException::withMessages([
            'file' => $this->said[$locale] ?? $this->said['en'],
        ]);
    }

    public static function tooMany(int $limit): self
    {
        return new self('too_many', [
            'en' => "This conversation already holds {$limit} files. Remove one before adding another.",
            'ar' => "تحتوي هذه المحادثة على {$limit} ملفات بالفعل. احذف واحداً قبل إضافة غيره.",
        ]);
    }

    public static function tooManyOnQuestion(int $limit): self
    {
        return new self('too_many_on_question', [
            'en' => "One question may carry at most {$limit} files.",
            'ar' => "يمكن أن يحمل السؤال الواحد {$limit} ملفات كحدّ أقصى.",
        ]);
    }

    public static function tooLarge(int $bytes, int $limit): self
    {
        $given = self::megabytes($bytes);
        $most = self::megabytes($limit);

        return new self('too_large', [
            'en' => "That file is {$given} MB. The limit is {$most} MB.",
            'ar' => "حجم الملف {$given} ميجابايت، والحدّ الأقصى {$most} ميجابايت.",
        ]);
    }

    public static function empty(): self
    {
        return new self('empty', [
            'en' => 'That file is empty.',
            'ar' => 'هذا الملف فارغ.',
        ]);
    }

    public static function upload(): self
    {
        return new self('upload_failed', [
            'en' => 'The file did not arrive completely. Try again.',
            'ar' => 'لم يصل الملف كاملاً. حاول مرّة أخرى.',
        ]);
    }

    public static function missing(): self
    {
        return new self('missing', [
            'en' => 'One of those files is not on this conversation.',
            'ar' => 'أحد تلك الملفات ليس ضمن هذه المحادثة.',
        ]);
    }

    public static function withheld(): self
    {
        return new self('withheld', [
            'en' => 'That file covers something you no longer have access to.',
            'ar' => 'ذلك الملف يخصّ ما لم يعد ضمن صلاحيتك.',
        ]);
    }

    /**
     * The reader may use the assistant but not attachments.
     *
     * Distinct from `withheld()`, which is about what a file was attached to. Saying "that file
     * covers something you no longer have access to" to someone who still has all of it and only
     * lacks the `ai.use_attachments` grant would be a false sentence, and the reader would go
     * looking for the wrong thing.
     */
    public static function notPermitted(): self
    {
        return new self('not_permitted', [
            'en' => 'Your account may use the assistant but not attach files to a question. Ask the owner for the AI attachments permission.',
            'ar' => 'يسمح حسابك باستخدام المساعد دون إرفاق ملفات بالسؤال. اطلب من المالك صلاحية مرفقات الذكاء الاصطناعي.',
        ]);
    }

    /** A scanner found something in it, so its bytes and anything read out of them stay shut. */
    public static function quarantined(): self
    {
        return new self('quarantined', [
            'en' => 'A malware scan found something in that file. It is being kept aside and cannot be opened or downloaded.',
            'ar' => 'عثر فحص البرمجيات الخبيثة على شيء في ذلك الملف، فعُزل ولا يمكن فتحه أو تنزيله.',
        ]);
    }

    /** A scanner is connected and has not looked at it yet, so it stays shut for everybody. */
    public static function awaitsItsScan(): self
    {
        return new self('scan_awaited', [
            'en' => 'This file is waiting for the malware scan and opens once the scanner has looked at it. It is asked about again every few minutes.',
            'ar' => 'هذا الملف بانتظار فحص البرمجيات الخبيثة، ويُفتح بعد أن ينظر فيه الفاحص. يُسأل عنه من جديد كل بضع دقائق.',
        ]);
    }

    /** Found at the door, in a file that would have been read once and not kept. */
    public static function infected(): self
    {
        return new self('malware_found', [
            'en' => 'A malware scan found something in that file. It was not read and nothing of it was kept.',
            'ar' => 'عثر فحص البرمجيات الخبيثة على شيء في ذلك الملف. لم يُقرأ ولم يُحفظ منه شيء.',
        ]);
    }

    /** The scanner gave no answer on a file that would have been read once and not kept. */
    public static function scannerSilent(): self
    {
        return new self('scanner_silent', [
            'en' => 'The malware scanner is not answering, so that file was not read and nothing of it was kept. Try again in a few minutes.',
            'ar' => 'لا يستجيب فاحص البرمجيات الخبيثة، فلم يُقرأ ذلك الملف ولم يُحفظ منه شيء. حاول مرّة أخرى بعد بضع دقائق.',
        ]);
    }

    /** The bytes are not what the extension promised. */
    public static function mismatch(string $extension, string $mime): self
    {
        return new self('type_mismatch', [
            'en' => "That file is named .{$extension} but its contents are {$mime}. Upload the real file.",
            'ar' => "اسم الملف ينتهي بـ .{$extension} لكن محتواه {$mime}. ارفع الملف الأصلي.",
        ]);
    }

    /**
     * A type refused by name, with the sentence that says what to do about it.
     *
     * @param  list<string>  $accepted  the extensions taken in its place
     */
    public static function type(string $extension, string $reason, array $accepted): self
    {
        $accepted = implode(', ', array_map(static fn (string $e): string => '.'.$e, $accepted));

        $said = match ($reason) {
            'macro_enabled' => [
                'en' => 'Macro-enabled files are not accepted, because Premier never runs the code inside one. Save it as .xlsx or .docx and upload that.',
                'ar' => 'الملفات التي تحتوي على ماكرو غير مقبولة، لأن بريمير لا يشغّل الشيفرة الموجودة داخلها. احفظ الملف بصيغة ‎.xlsx أو ‎.docx وارفعه.',
            ],
            'legacy_binary' => [
                'en' => "There is no safe reader for .{$extension} here. Save it as .xlsx, .docx or .pdf and upload that.",
                'ar' => "لا يوجد قارئ آمن لصيغة ‎.{$extension} هنا. احفظ الملف بصيغة ‎.xlsx أو ‎.docx أو ‎.pdf وارفعه.",
            ],
            'no_text_recognition' => [
                'en' => 'The words in a picture cannot be read: there is no text recognition here for this type of file. Upload a PDF whose text can be selected, a spreadsheet, or a CSV.',
                'ar' => 'لا يمكن قراءة كلمات من صورة، إذ لا توجد هنا خدمة للتعرّف على النصوص في هذا النوع من الملفات. ارفع ملف PDF يمكن تحديد نصّه، أو جدول بيانات، أو ملف CSV.',
            ],
            'law_in_a_picture' => [
                'en' => 'No law is read from a picture, because one digit read wrong would change what it says. Upload a file with text in it, such as a PDF whose text can be selected.',
                'ar' => 'لا يُقرأ نص قانون من صورة، فخطأ في رقم واحد يغيّر ما يقوله. ارفع ملفاً فيه نص، مثل ملف PDF يمكن تحديد نصّه.',
            ],
            'picture_kind_not_read' => [
                'en' => "The words on a .{$extension} photograph cannot be read here. Save it as a JPEG, a PNG or a PDF and upload that.",
                'ar' => "لا يمكن هنا قراءة الكلمات في صورة بصيغة ‎.{$extension}. احفظها بصيغة JPEG أو PNG أو PDF وارفعها.",
            ],
            'archive' => [
                'en' => 'Archives are not accepted. Upload the file itself rather than a folder of files.',
                'ar' => 'الملفات المضغوطة غير مقبولة. ارفع الملف نفسه بدلاً من مجلد يحتوي على ملفات.',
            ],
            default => [
                'en' => "Files of type .{$extension} are not accepted. Accepted: {$accepted}.",
                'ar' => "صيغة ‎.{$extension} غير مقبولة. الصيغ المقبولة: {$accepted}.",
            ],
        };

        return new self($reason, $said);
    }

    private static function megabytes(int $bytes): string
    {
        return rtrim(rtrim(number_format($bytes / (1024 * 1024), 1, '.', ''), '0'), '.');
    }
}
