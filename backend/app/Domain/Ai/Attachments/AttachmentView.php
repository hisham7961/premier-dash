<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments;

use App\Domain\Ai\Attachments\Recognition\OnRecord;
use App\Domain\Ai\Attachments\Recognition\PagesInWords;
use App\Domain\Ai\Attachments\Recognition\RecognisedPage;
use App\Domain\Ai\Attachments\Recognition\RecognitionFailed;
use App\Models\AiAttachment;

/**
 * One attachment as the two clients show it.
 *
 * Localised here rather than in the clients, for the same reason the answer's blocks are: the
 * sentence that says *why* a file could not be read is a statement about what this application
 * did, and the clients would each have to carry a copy of every state and its explanation.
 * The web dashboard and the phone show the same words because they are the same words.
 *
 * The `detail` line is the honest one. A reader who attaches a scanned invoice and sees only
 * "attached" will assume the assistant read it. What they see instead is that the file is a
 * scan, and that nothing in it was read, or that its words were recognised from a picture and
 * may be wrong.
 */
final class AttachmentView
{
    /**
     * @return array<string, mixed>
     */
    public static function present(AiAttachment $attachment, bool $arabic): array
    {
        return [
            'id' => $attachment->id,
            // Null, with the flag beside it, when the reader may no longer see this file. A
            // file's name is written by whoever uploaded it and routinely carries a customer's:
            // "Al-Noor Medical Group statement.pdf" names the customer as surely as its
            // contents would, and returning it in the one response that exists to say the
            // reader may not see the file announced exactly what was being withheld. The flag
            // mirrors the `title` / `title_withheld` pair a withheld conversation carries, so a
            // client can say the name is withheld rather than render a blank.
            'name' => $attachment->original_name,
            'name_withheld' => (bool) ($attachment->name_withheld ?? false),
            'extension' => $attachment->extension,
            'kind' => $attachment->kind,
            'bytes' => (int) $attachment->bytes,
            'state' => $attachment->standing(),
            'failure' => $attachment->whyUnread(),
            'readable' => $attachment->hasText(),
            'pages' => $attachment->pages,
            'rows' => $attachment->rows,
            'columns' => $attachment->columns,
            'sheets' => $attachment->sheets,
            'truncated' => (bool) $attachment->truncated,
            // What the application found, not the file's contents: sheet names, column
            // headers, how many cells held formulas, which active keys a PDF carries.
            'summary' => $attachment->summary,
            'detail' => self::detail($attachment, $arabic),
            'recognition' => $attachment->hasText() ? self::recognition($attachment) : null,
            'warnings' => self::warnings($attachment, $arabic),
            'created_at' => $attachment->created_at?->toIso8601String(),
        ];
    }

    /** What happened to this file, in one sentence. */
    public static function detail(AiAttachment $attachment, bool $arabic): string
    {
        $seen = OnRecord::of($attachment);

        return match ($attachment->standing()) {
            AiAttachment::WAITING => self::waiting($attachment, $arabic),
            AiAttachment::EXTRACTED => match (true) {
                $seen->gaveWords() && $seen->whole => $arabic
                    ? 'قُرئت كلمات هذا الملف من صورة بالتعرّف على النصوص، فقد يكون فيها خطأ أو نقص. يمكن سؤال المساعد عنه.'
                    : 'The words in this file were recognised from a picture, so some may be wrong or missing. The assistant can '
                        .'be asked about it.',
                $seen->gaveWords() => $arabic
                    ? 'قُرئ محتوى هذا الملف ويمكن سؤال المساعد عنه. أما الكلمات في '.PagesInWords::ar($seen->withWords())
                        .' فقُرئت من صورة، فقد يكون فيها خطأ أو نقص.'
                    : 'This file was read and the assistant can be asked about it. The words on '.PagesInWords::en($seen->withWords())
                        .' were recognised from a picture, so some may be wrong or missing.',
                $arabic => 'قُرئ محتوى هذا الملف ويمكن سؤال المساعد عنه.',
                default => 'This file was read and the assistant can be asked about it.',
            },
            AiAttachment::NO_TEXT_LAYER => match (true) {
                self::couldNotBeOpened($attachment) => self::whyNotOpened($attachment, $arabic),
                $seen->wasLookedAt() => $arabic
                    ? 'صفحات هذا الملف صور، ولم يجد التعرّف على النصوص فيها كلمات. ارفع نسخة أوضح، أو نسخة يمكن تحديد نصّها.'
                    : 'The pages of this file are pictures, and text recognition found no words in them. Upload a clearer copy, '
                        .'or one whose text can be selected.',
                $arabic => 'هذا الملف مسح ضوئي لا يحتوي على نصّ قابل للقراءة آلياً، ولا توجد هنا خدمة للتعرّف على النصوص، '
                    .'فلم يُقرأ منه شيء. ارفع نسخة يمكن تحديد نصّها.',
                default => 'This is a scan with no machine-readable text. There is no text recognition here, so nothing in '
                    .'it was read. Upload a copy whose text can be selected.',
            },
            AiAttachment::UNREADABLE_TEXT => $arabic
                ? 'خرجت حروف من هذا الملف لكنها ليست كلمات — خطوطه لا تحمل جدول ترميز. لم يُقرأ محتواه.'
                : 'Characters came out of this file but they were not words — its fonts carry no character map. '
                    .'Its contents were not read.',
            AiAttachment::EMPTY => $arabic
                ? 'قُرئ هذا الملف ولم يحتوِ على شيء.'
                : 'This file was read and contained nothing.',
            AiAttachment::UNSUPPORTED => $arabic
                ? self::unsupportedAr($attachment)
                : self::unsupportedEn($attachment),
            AiAttachment::TOO_LARGE => $arabic
                ? 'هذا الملف أكبر من الحدّ المسموح به ولم يُقرأ.'
                : 'This file is past the size limit and was not read.',
            AiAttachment::WITHHELD => $arabic
                ? 'هذا الملف يخصّ ما لم يعد ضمن صلاحيتك، فلا يمكن عرض محتواه.'
                : 'This file covers something you no longer have access to, so its contents cannot be shown.',
            AiAttachment::QUARANTINED => match (true) {
                $attachment->path === null => $arabic
                    ? 'عثر فحص البرمجيات الخبيثة على شيء في هذا الملف، فأُتلف. لم يبقَ منه إلا هذا السجل.'
                    : 'A malware scan found something in this file and it was destroyed. This record is all that is left of it.',
                $arabic => 'عثر فحص البرمجيات الخبيثة على شيء في هذا الملف. لم يُقرأ، ولا يمكن فتحه أو تنزيله.',
                default => 'A malware scan found something in this file. It was not read and it cannot be opened or downloaded.',
            },
            default => match (true) {
                $attachment->failure === RecognitionFailed::NOT_THROUGH => $arabic
                    ? 'تعذّر على التعرّف على النصوص إتمام قراءة هذا الملف، فلم يُقرأ منه شيء. جرّب نسخة أوضح أو أقصر.'
                    : 'Text recognition did not get through this file, so nothing in it was read. Try a clearer or a shorter copy.',
                $arabic => 'تعذّرت قراءة هذا الملف.',
                default => 'This file could not be read.',
            },
        };
    }

    /** Nothing has read it yet, and why. */
    private static function waiting(AiAttachment $attachment, bool $arabic): string
    {
        return match (true) {
            $attachment->whyUnread() !== AiAttachment::READING_QUEUED => $arabic
                ? 'هذا الملف بانتظار فحص البرمجيات الخبيثة. لم يُقرأ بعد ولا يمكن لأحد فتحه، ويُسأل الفاحص عنه من جديد كل بضع دقائق.'
                : 'This file is waiting for the malware scan. It has not been read and nobody can open it yet. The scanner is '
                    .'asked about it again every few minutes.',
            $arabic => 'هذا الملف قيد القراءة، ويظهر ما فيه هنا عند انتهائها.',
            default => 'This file is being read. What is in it appears here once that is done.',
        };
    }

    /** Text recognition is here and could not open this picture. */
    private static function couldNotBeOpened(AiAttachment $attachment): bool
    {
        return in_array($attachment->failure, [RecognitionFailed::KIND_NOT_READ, RecognitionFailed::TOO_LARGE], true);
    }

    private static function whyNotOpened(AiAttachment $attachment, bool $arabic): string
    {
        return match (true) {
            $attachment->failure === RecognitionFailed::TOO_LARGE => $arabic
                ? 'هذه الصورة أكبر مما يمكن التعرّف على كلماته هنا، فلم يُقرأ منها شيء. ارفع نسخة أصغر أبعاداً.'
                : 'This picture has more dots than text recognition takes here, so nothing in it was read. Upload one of a smaller size.',
            $arabic => 'لا يمكن هنا قراءة الكلمات في صورة من هذا النوع، فلم يُقرأ منها شيء. احفظها بصيغة JPEG أو PNG أو PDF وارفعها.',
            default => 'The words on a picture of this kind cannot be read here, so nothing in it was read. Save it as a JPEG, a PNG '
                .'or a PDF and upload that.',
        };
    }

    /**
     * What recognised words on its pages, and how sure it was of each. Null where the words are the
     * file's own.
     *
     * @return array{engine: ?string, version: ?string, whole: bool, pages: list<array{page: int, words: bool, confidence: int|null, left_out: int, finished: bool}>}|null
     */
    private static function recognition(AiAttachment $attachment): ?array
    {
        $seen = OnRecord::of($attachment);

        return $seen->gaveWords()
            ? ['engine' => $seen->engine, 'version' => $seen->version, 'whole' => $seen->whole, 'pages' => $seen->pages]
            : null;
    }

    /**
     * The same account for a file kept as a company's record rather than carried on a question.
     *
     * The difference is what follows from having been read. Here nothing is asked of an assistant:
     * the words are searched and proposals are made from them, and a person decides. Where nothing
     * was read the original is still held, and saying so stops a reader uploading it again.
     *
     * `warnings` is what somebody tries with the words of it, `unread` what of it is missing from the
     * reading and `remarks` what to compare with the file, or to know about it.
     *
     * @return array{state: string, readable: bool, sentence: string, recognition: array<string, mixed>|null, warnings: list<string>, unread: list<string>, remarks: list<string>, scan: array<string, mixed>}
     */
    public static function asRecord(AiAttachment $attachment, bool $arabic): array
    {
        $seen = OnRecord::of($attachment);

        return [
            'state' => (string) $attachment->state,
            'readable' => $attachment->state === AiAttachment::EXTRACTED,
            // Of the reading, which a paper from before the scanner was connected keeps. That its file is
            // held is what `scan` says.
            'sentence' => match ($attachment->state) {
                AiAttachment::EXTRACTED => match (true) {
                    $seen->gaveWords() && $seen->whole => $arabic
                        ? 'قُرئت كلمات هذا المستند من صورة بالتعرّف على النصوص، فقد يكون فيها خطأ أو نقص، والرقم الخطأ يبدو كالصحيح. ما استُخرج منه مقترحات لا يُعتدّ بشيء منها حتى يقارنه شخص بالملف ويؤكّده.'
                        : 'The words of this document were recognised from a picture, so some may be wrong or missing, and a wrong figure looks like a right one. What was taken from it is proposed, and none of it counts until a person compares it with the file and confirms it.',
                    $seen->gaveWords() => $arabic
                        ? 'قُرئ نصّ هذا المستند. أما الكلمات في '.PagesInWords::ar($seen->withWords()).' فقُرئت من صورة، فقد يكون فيها خطأ أو نقص. ما استُخرج منه مقترحات لا يُعتدّ بشيء منها حتى يقارنه شخص بالملف ويؤكّده.'
                        : 'The text of this document was read. The words on '.PagesInWords::en($seen->withWords()).' were recognised from a picture, so some may be wrong or missing. What was taken from it is proposed, and none of it counts until a person compares it with the file and confirms it.',
                    $arabic => 'قُرئ نصّ هذا المستند. ما استُخرج منه مقترحات لا يُعتدّ بشيء منها حتى يؤكّده شخص.',
                    default => 'The text of this document was read. What was taken from it is proposed, and none of it counts until a person confirms it.',
                },
                AiAttachment::NO_TEXT_LAYER => match (true) {
                    self::couldNotBeOpened($attachment) => self::whyNotOpened($attachment, $arabic).($arabic
                        ? ' الأصل محفوظ كما وصل.'
                        : ' The original is kept as it arrived.'),
                    $seen->wasLookedAt() => $arabic
                        ? 'هذه صورة لصفحة، ولم يجد التعرّف على النصوص فيها كلمات. الأصل محفوظ كما وصل.'
                        : 'This is a picture of a page, and text recognition found no words in it. The original is kept as it arrived.',
                    $arabic => 'هذه صورة لصفحة ولا توجد خدمة للتعرّف على النصوص متصلة، فلم يُقرأ منها شيء. الأصل محفوظ كما وصل.',
                    default => 'This is a picture of a page and no text recognition service is connected, so nothing in it was read. The original is kept as it arrived.',
                },
                default => self::detail($attachment, $arabic),
            },
            'recognition' => self::recognition($attachment),
            'warnings' => self::attempts($attachment, $arabic),
            'unread' => [
                ...self::notRead($attachment, $arabic),
                ...! $attachment->truncated ? [] : [$arabic
                    ? 'لم يُقرأ كل ما في الملف: هو أطول مما يُحفظ منه هنا، أو فيه ما لا يمكن فتحه.'
                    : 'Not all of the file was read: it is longer than what is kept of one here, or something in it cannot be opened.'],
            ],
            'remarks' => self::remarks($attachment, $arabic),
            'scan' => self::scan($attachment, $arabic),
        ];
    }

    /**
     * Whether anything looked at this file for malware, in words.
     *
     * "Not scanned" is written out in full. A file nobody looked at is not a safe one, and a screen
     * that shows nothing here would let a reader assume that it is.
     *
     * @return array{state: string, engine: ?string, at: ?string, sentence: string}
     */
    public static function scan(AiAttachment $attachment, bool $arabic): array
    {
        $engine = $attachment->scan_engine === null ? null : (string) $attachment->scan_engine;
        $state = $attachment->awaitsAScan() ? AiAttachment::WAITING : (string) $attachment->scan_state;

        return [
            'state' => $state,
            'engine' => $engine,
            'at' => $attachment->scanned_at?->toIso8601String(),
            'sentence' => match ($state) {
                AiAttachment::WAITING => $arabic
                    ? 'هذا الملف بانتظار فحص البرمجيات الخبيثة، ولا يُفتح لأحد حتى ينظر فيه الفاحص. يُسأل عنه من جديد كل بضع دقائق.'
                    : 'This file is waiting for the malware scan and opens for nobody until the scanner has looked at it. It is asked '
                        .'about again every few minutes.',
                'clean' => $arabic
                    ? 'فُحص هذا الملف بحثاً عن برمجيات خبيثة ولم يعثر الفاحص '.$engine.' على شيء.'
                    : 'This file was scanned for malware and '.$engine.' found nothing.',
                'quarantined' => match (true) {
                    $attachment->path === null => $arabic
                        ? 'عثر الفاحص '.$engine.' على شيء في هذا الملف، وقد أُتلف.'
                        : $engine.' found something in this file, and it was destroyed.',
                    $arabic => 'عثر الفاحص '.$engine.' على شيء في هذا الملف، وهو معزول.',
                    default => $engine.' found something in this file, and it is being kept aside.',
                },
                default => $arabic
                    ? 'لم يُفحص هذا الملف بحثاً عن برمجيات خبيثة، إذ لا توجد خدمة فحص متصلة. افتحه بالحذر الذي تفتح به أي ملف وارد.'
                    : 'This file was not scanned for malware, because no scanning service is connected. Open it with the care you would give any file sent to you.',
            },
        ];
    }

    /**
     * Things the reader must be told about this file, beyond whether it was read.
     *
     * @return list<string>
     */
    public static function warnings(AiAttachment $attachment, bool $arabic): array
    {
        return [
            ...self::attempts($attachment, $arabic),
            ...self::notRead($attachment, $arabic),
            ...! $attachment->truncated ? [] : [$arabic
                ? 'في هذا الملف أكثر مما قُرئ منه، والجواب يغطّي الجزء المقروء فقط.'
                : 'There is more in this file than was read; an answer covers only the part that was.'],
            ...self::remarks($attachment, $arabic),
        ];
    }

    /** @return list<string> somebody writing to the assistant from inside the file */
    private static function attempts(AiAttachment $attachment, bool $arabic): array
    {
        $flags = array_filter((array) ($attachment->flags ?? []), is_string(...));

        // The structural ones are not alarming on their own — a document may legitimately
        // contain two square brackets — so they are not reported as an attempt.
        return array_diff($flags, ['reference_shape', 'fence_shape']) === [] ? [] : [$arabic
            ? 'يحتوي هذا الملف على نصّ يحاول إعطاء المساعد تعليمات. يُقرأ محتوى الملفات بوصفه نصّاً منقولاً '
                .'ولا يُنفَّذ، وقد سُجّلت المحاولة هنا كي تطّلع عليها.'
            : 'This file contains text that tries to give the assistant instructions. File contents are read '
                .'as quoted material and never acted on; the attempt is recorded here so you can see it.'];
    }

    /** @return list<string> pages of which nothing is among its words */
    private static function notRead(AiAttachment $attachment, bool $arabic): array
    {
        // A file that is held says nothing of itself but that.
        if ($attachment->state !== AiAttachment::EXTRACTED) {
            return [];
        }

        $seen = OnRecord::of($attachment);
        $out = [];

        if (($pages = $seen->notFinished()) !== []) {
            $out[] = $arabic
                ? 'لم يكتمل التعرّف على ما في '.PagesInWords::ar($pages).'، فلم يُقرأ منه شيء.'
                : 'Text recognition did not get through '.PagesInWords::en($pages).', so nothing there was read.';
        }

        if (($pages = $seen->withoutWords()) !== []) {
            $out[] = $arabic
                ? 'لم يجد التعرّف على النصوص كلمات في '.PagesInWords::ar($pages).'.'
                : 'Text recognition found no words on '.PagesInWords::en($pages).'.';
        }

        if (($pages = $seen->notLookedAt) !== []) {
            $out[] = $arabic
                ? 'لم يُقرأ كل ما في '.PagesInWords::ar($pages).'. ما لم يُقرأ صورة، أو محفوظ بطريقة لا يمكن فتحها هنا. ارجع إلى الملف نفسه.'
                : 'Not everything on '.PagesInWords::en($pages).' was read. What is missing is a picture, or packed in a way that cannot be opened '
                    .'here. Look it up in the file itself.';
        }

        return $out;
    }

    /** @return list<string> what of its words to compare with the file itself, and what else is in it */
    private static function remarks(AiAttachment $attachment, bool $arabic): array
    {
        $out = $attachment->state === AiAttachment::EXTRACTED ? self::toCompare(OnRecord::of($attachment), $arabic) : [];
        $formulas = (int) ($attachment->summary['formula_cells'] ?? 0);

        if ($formulas > 0) {
            $out[] = $arabic
                ? $formulas.' من الخلايا كانت معادلات. القيم المقروءة هي ما خزّنه برنامج الجداول نفسه، ولم '
                    .'يُعِد بريمير حسابها.'
                : $formulas.' cells held formulas. The values read are the ones the spreadsheet itself had '
                    .'stored; Premier did not recalculate them.';
        }

        $uncached = (int) ($attachment->summary['uncached_formula_cells'] ?? 0);

        if ($uncached > 0) {
            $out[] = $arabic
                ? $uncached.' من الخلايا كانت معادلات بلا قيمة مخزّنة، فلا يوجد فيها رقم أصلاً. تظهر هكذا، '
                    .'ولم يحسبها بريمير.'
                : $uncached.' cells held a formula with no stored value, so there is no figure in them at '
                    .'all. They are shown as such; Premier did not compute them.';
        }

        $active = array_values(array_filter((array) ($attachment->summary['active_keys'] ?? []), is_string(...)));

        if ($active !== []) {
            $out[] = $arabic
                ? 'يحتوي هذا المستند على عناصر نشطة (شيفرة أو إجراء مضمّن). قُرئ النصّ فقط، ولم يُشغَّل أي منها.'
                : 'This document contains active elements (an embedded script or action). Only its text was read; '
                    .'none of them was run.';
        }

        return $out;
    }

    /** @return list<string> */
    private static function toCompare(OnRecord $seen, bool $arabic): array
    {
        $out = [];
        $mark = RecognisedPage::LEFT_OUT;

        if (($pages = $seen->withFiguresLeftOut()) !== []) {
            $figures = $seen->figuresLeftOut();
            $out[] = match (true) {
                $arabic => $figures === 1
                    ? 'تُرك رقم في '.PagesInWords::ar($pages).' لأنه لم يُقرأ على وجه اليقين. في موضعه علامة '.$mark.'، فاقرأه في الملف نفسه.'
                    : 'تُركت أرقام في '.PagesInWords::ar($pages).' لأنها لم تُقرأ على وجه اليقين، وعددها '.$figures.'. في موضع كلّ منها علامة '
                        .$mark.'، فاقرأها في الملف نفسه.',
                $figures === 1 => 'One figure on '.PagesInWords::en($pages).' could not be read with certainty and was left out. '.$mark
                    .' stands in its place, so read it in the file itself.',
                default => $figures.' figures on '.PagesInWords::en($pages).' could not be read with certainty and were left out. '.$mark
                    .' stands in their place, so read them in the file itself.',
            };
        }

        if (($pages = $seen->withArabicDigits()) !== []) {
            $out[] = $arabic
                ? 'الأرقام المكتوبة ٠ إلى ٩ لا تُقرأ هنا، وقد يسقط بعضها في '.PagesInWords::ar($pages).' بلا علامة. خذ كل رقم هناك من الملف نفسه.'
                : 'Figures written ٠ to ٩ are not read here, and some on '.PagesInWords::en($pages).' may be missing without a mark. Take every '
                    .'figure there from the file itself.';
        }

        if (($pages = $seen->faint()) !== []) {
            $out[] = $arabic
                ? 'كان ما في '.PagesInWords::ar($pages).' صعب القراءة، وقد تكون كلمات منه خطأ أو ناقصة. قارنه بالملف.'
                : 'What stands on '.PagesInWords::en($pages).' was hard to read, and words of it may be wrong or missing. Compare it with the file.';
        }

        return $out;
    }

    private static function unsupportedEn(AiAttachment $attachment): string
    {
        return match ($attachment->failure) {
            'encrypted' => 'This PDF is password-protected, so it was not opened.',
            'not_a_pdf' => 'This file is named .pdf but is not a PDF.',
            'not_a_document' => 'This file is named .docx but is not a Word document.',
            default => 'There is no reader for this file here, so its contents were not read.',
        };
    }

    private static function unsupportedAr(AiAttachment $attachment): string
    {
        return match ($attachment->failure) {
            'encrypted' => 'ملف PDF هذا محمي بكلمة مرور، فلم يُفتح.',
            'not_a_pdf' => 'اسم الملف ينتهي بـ ‎.pdf لكنه ليس ملف PDF.',
            'not_a_document' => 'اسم الملف ينتهي بـ ‎.docx لكنه ليس مستند Word.',
            default => 'لا يوجد قارئ لهذا الملف هنا، فلم يُقرأ محتواه.',
        };
    }
}
