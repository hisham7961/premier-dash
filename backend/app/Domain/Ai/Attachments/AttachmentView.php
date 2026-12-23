<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments;

use App\Domain\Ai\Attachments\Recognition\RecognisedPages;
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
            'recognition' => self::recognition($attachment),
            'warnings' => self::warnings($attachment, $arabic),
            'created_at' => $attachment->created_at?->toIso8601String(),
        ];
    }

    /** What happened to this file, in one sentence. */
    public static function detail(AiAttachment $attachment, bool $arabic): string
    {
        return match ($attachment->standing()) {
            AiAttachment::WAITING => self::waiting($attachment, $arabic),
            AiAttachment::EXTRACTED => match (true) {
                $attachment->recognised() !== null => $arabic
                    ? 'قُرئت كلمات هذا الملف من صورة بالتعرّف على النصوص، فقد يكون في بعضها خطأ. يمكن سؤال المساعد عنه.'
                    : 'The words in this file were recognised from a picture, so some may be wrong. The assistant can be asked about it.',
                $arabic => 'قُرئ محتوى هذا الملف ويمكن سؤال المساعد عنه.',
                default => 'This file was read and the assistant can be asked about it.',
            },
            AiAttachment::NO_TEXT_LAYER => match (true) {
                self::wasLookedAt($attachment) => $arabic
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
                $attachment->failure === 'recognition_failed' => $arabic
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

    /** Text recognition looked at its pages, whatever came of it. */
    private static function wasLookedAt(AiAttachment $attachment): bool
    {
        return ($attachment->summary['recognition']['available'] ?? false) === true;
    }

    /**
     * What recognised its words, and how sure it was of each page.
     *
     * @return array{engine: string, version: ?string, pages: list<array{page: int, confidence: ?int}>}|null
     */
    public static function recognition(AiAttachment $attachment): ?array
    {
        $said = $attachment->standing() === AiAttachment::EXTRACTED ? $attachment->recognised() : null;

        return $said === null ? null : [
            'engine' => (string) $said['engine'],
            'version' => $said['version'] ?? null,
            'pages' => RecognisedPages::named((array) ($said['confidence'] ?? [])),
        ];
    }

    /**
     * The same account for a file kept as a company's record rather than carried on a question.
     *
     * The difference is what follows from having been read. Here nothing is asked of an assistant:
     * the words are searched and proposals are made from them, and a person decides. Where nothing
     * was read the original is still held, and saying so stops a reader uploading it again.
     *
     * @return array{state: string, readable: bool, sentence: string, recognition: array<string, mixed>|null, warnings: list<string>, scan: array<string, mixed>}
     */
    public static function asRecord(AiAttachment $attachment, bool $arabic): array
    {
        return [
            'state' => (string) $attachment->state,
            'readable' => $attachment->state === AiAttachment::EXTRACTED,
            // Of the reading, which a paper from before the scanner was connected keeps. That its file is
            // held is what `scan` says.
            'sentence' => match ($attachment->state) {
                AiAttachment::EXTRACTED => match (true) {
                    $attachment->recognised() !== null => $arabic
                        ? 'قُرئت كلمات هذا المستند من صورة بالتعرّف على النصوص، فقد يكون في بعضها خطأ. ما استُخرج منه مقترحات لا يُعتدّ بشيء منها حتى يقارنه شخص بالملف ويؤكّده.'
                        : 'The words of this document were recognised from a picture, so some may be wrong. What was taken from it is proposed, and none of it counts until a person compares it with the file and confirms it.',
                    $arabic => 'قُرئ نصّ هذا المستند. ما استُخرج منه مقترحات لا يُعتدّ بشيء منها حتى يؤكّده شخص.',
                    default => 'The text of this document was read. What was taken from it is proposed, and none of it counts until a person confirms it.',
                },
                AiAttachment::NO_TEXT_LAYER => self::wasLookedAt($attachment)
                    ? ($arabic
                        ? 'هذه صورة لصفحة، ولم يجد التعرّف على النصوص فيها كلمات. الأصل محفوظ كما وصل.'
                        : 'This is a picture of a page, and text recognition found no words in it. The original is kept as it arrived.')
                    : ($arabic
                        ? 'هذه صورة لصفحة ولا توجد خدمة للتعرّف على النصوص متصلة، فلم يُقرأ منها شيء. الأصل محفوظ كما وصل.'
                        : 'This is a picture of a page and no text recognition service is connected, so nothing in it was read. The original is kept as it arrived.'),
                default => self::detail($attachment, $arabic),
            },
            'recognition' => self::recognition($attachment),
            'warnings' => self::warnings($attachment, $arabic),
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
        $out = [];
        $flags = array_values(array_filter((array) ($attachment->flags ?? []), is_string(...)));

        // The structural ones are not alarming on their own — a document may legitimately
        // contain two square brackets — so they are not reported as an attempt.
        $attempts = array_values(array_diff($flags, ['reference_shape', 'fence_shape']));

        if ($attempts !== []) {
            $out[] = $arabic
                ? 'يحتوي هذا الملف على نصّ يحاول إعطاء المساعد تعليمات. يُقرأ محتوى الملفات بوصفه نصّاً منقولاً '
                    .'ولا يُنفَّذ، وقد سُجّلت المحاولة هنا كي تطّلع عليها.'
                : 'This file contains text that tries to give the assistant instructions. File contents are read '
                    .'as quoted material and never acted on; the attempt is recorded here so you can see it.';
        }

        $faint = RecognisedPages::faint((array) (self::recognition($attachment)['pages'] ?? []));

        if ($faint !== []) {
            $pages = implode($arabic ? '، ' : ', ', $faint);
            $out[] = match (true) {
                $arabic => count($faint) === 1
                    ? 'قُرئت الصفحة '.$pages.' بصعوبة، والأرقام فيها خاصةً قد تكون خطأ. قارنها بالملف.'
                    : 'قُرئت الصفحات '.$pages.' بصعوبة، والأرقام فيها خاصةً قد تكون خطأ. قارنها بالملف.',
                default => count($faint) === 1
                    ? 'Page '.$pages.' was hard to read, and its figures in particular may be wrong. Compare it with the file.'
                    : 'Pages '.$pages.' were hard to read, and their figures in particular may be wrong. Compare them with the file.',
            };
        }

        if ($attachment->truncated) {
            $out[] = $arabic
                ? 'هذا الملف أطول مما قُرئ منه، والجواب يغطّي الجزء المقروء فقط.'
                : 'This file is longer than what was read; an answer covers only the part that was.';
        }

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
