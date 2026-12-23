<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\AuditLogger;
use App\Domain\Ai\Attachments\AttachmentRefused;
use App\Domain\Ai\Attachments\Attachments;
use App\Domain\Ai\Attachments\Recognition\OnRecord;
use App\Domain\Ai\Attachments\Recognition\RecognisedPage;
use App\Domain\Legal\Documents\DocumentRegister;
use App\Domain\Legal\Documents\Reading\DocumentText;
use App\Domain\Legal\Documents\Reading\Folded;
use App\Domain\Reporting\ReportWriter;
use App\Models\AiAttachment;
use App\Models\LegalDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A copy of a paper with passages taken out of it, as a paper of its own.
 *
 * It is made from the words that were read out of the original and holds nothing else, so what was
 * taken out is not in the file: there is nothing under a black bar to copy. The price is that the
 * layout, the pictures and the signatures are not in it either, and it says so on its first page.
 *
 * What was removed is never written down here or on the trail: how many passages, of what kind, and
 * why. The copy is read back before it is kept.
 */
final class RedactedCopies
{
    private const MADE = 'dataroom.redacted_copy_made';

    private const WORDS_READ = 'legal.document.words_read';

    public const KINDS = ['person', 'identity', 'amount', 'commercial', 'advice', 'other'];

    public const MOST_PASSAGES = 200;

    private const SHORTEST = 2;

    /** Stands for what was taken out. One length for all, because a length is a hint. */
    private const MARK = '█████';

    public function __construct(
        private readonly Attachments $files,
        private readonly DocumentRegister $register,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The words to take passages out of, or why there are none.
     *
     * @return array{0: string|null, 1: list<string>}
     */
    private function words(LegalDocument $source): array
    {
        $reading = $source->latestExtraction()->first()?->asText();

        return match (true) {
            // A copy of it would be a paper of its own, and no page of that one would say "draft".
            $source->isADraft() => [null, ['paper_is_a_draft']],
            $reading === null, ! $reading->hasWords() => [null, ['no_words']],
            // Whoever is given the copy could not tell that the rest of it is missing.
            $reading->truncated, self::pictures($source)->unread() !== [] => [null, ['words_cut_short']],
            default => [(string) $reading->text, []],
        };
    }

    /** What is on record of the pages of the original that are pictures. Its words are the copy's. */
    private static function pictures(LegalDocument $source): OnRecord
    {
        $reading = $source->latestExtraction()->first();

        return $reading === null ? OnRecord::ofNothing() : OnRecord::ofReading($reading);
    }

    /**
     * What somebody who takes passages out of recognised words has to know: one name can stand in them in
     * several spellings, and only the one that was chosen goes.
     *
     * @return array{text: string, text_ar: string}|null
     */
    public static function warning(LegalDocument $source): ?array
    {
        return self::pictures($source)->gaveWords() ? Words::text(RoomView::WORDS.'.redacted.look_twice') : null;
    }

    /**
     * The same, to somebody who is choosing. The words of a paper are the paper, so it is on the trail
     * as taking the file away is.
     *
     * @return array{0: string|null, 1: list<string>}
     */
    public function show(LegalDocument $source, User $reader): array
    {
        [$words, $problems] = $this->words($source);

        if ($words !== null) {
            $this->audit->log(self::WORDS_READ, $source, [], [
                'legal_entity_id' => (int) $source->legal_entity_id,
                'sha256' => (string) $source->attachment?->sha256,
            ], $reader);
        }

        return [$words, $problems];
    }

    /**
     * @param  list<array{text: string, kind: string}>  $passages
     * @param  array{title?: string|null, title_ar?: string|null}  $named
     * @return array{0: LegalDocument|null, 1: list<string>}
     *
     * @throws AttachmentRefused
     */
    public function make(User $by, LegalDocument $source, array $passages, string $reason, array $named): array
    {
        [$words, $problems] = $this->words($source);
        $reason = trim($reason);
        $titles = self::titles($source, $named);
        $patterns = array_map(self::pattern(...), array_column($passages, 'text'));

        $problems = [...$problems, ...array_keys(array_filter([
            'nothing_named' => $passages === [],
            'passage_too_short' => array_filter($passages, static fn (array $one): bool => mb_strlen(self::folded($one['text'])) < self::SHORTEST) !== [],
            'why_missing' => $reason === '',
        ]))];

        if ($problems !== [] || $words === null) {
            return [null, $problems];
        }

        // The title goes out with the copy, and a reason is read by whoever may read the copy here.
        if (self::says(implode("\n", [...$titles, $reason]), $patterns)) {
            return [null, ['passage_in_the_title']];
        }

        [$left, $found] = self::takenOut($words, $patterns);

        if (in_array(0, $found, true)) {
            return [null, ['passage_not_found']];
        }

        if (preg_match('/[\p{L}\p{N}]/u', str_replace(self::MARK, '', $left)) !== 1) {
            return [null, ['nothing_left']];
        }

        $companies = array_values(array_map(intval(...), (array) $source->attachment?->company_ids));
        $pictures = self::pictures($source);
        $front = self::front($source, $titles, array_sum($found), $pictures->gaveWords());
        $file = $this->files->storeMadeForLegalEntity((int) $source->legal_entity_id, $by, $companies, 'redacted-copy.pdf', ReportWriter::printed(self::page($front, $titles[0], $left)));

        // It is checked against what can be read in it, and one the malware scan holds has been read by nothing.
        if (! $file->hasBeenRead()) {
            $file->letGo();

            return [null, ['cannot_be_checked']];
        }

        if (self::says(self::body($file), $patterns)) {
            $file->letGo();

            return [null, ['still_there']];
        }

        // Its words are known to the letter here, and a reader would only guess at them.
        $words = implode("\f", [implode("\n", array_merge(...array_values($front))), $left]);

        [$copy, $problems] = DB::transaction(fn (): array => $this->keep($by, $source, $file, $words, $pictures, $titles, [
            'passages' => count($passages),
            'places' => array_sum($found),
            'kinds' => array_count_values(array_column($passages, 'kind')),
            'reason' => $reason,
        ]));

        if ($copy === null) {
            $file->letGo();
        }

        return [$copy, $problems];
    }

    /**
     * @param  array{0: string, 1: string}  $titles
     * @param  array{passages: int, places: int, kinds: array<string, int>, reason: string}  $what
     * @return array{0: LegalDocument|null, 1: list<string>}
     */
    private function keep(User $by, LegalDocument $source, AiAttachment $file, string $words, OnRecord $pictures, array $titles, array $what): array
    {
        [$copy, $problems] = $this->register->record([
            'legal_entity_id' => (int) $source->legal_entity_id,
            'classification' => (string) $source->classification,
            'title' => $titles[0],
            'title_ar' => $titles[1],
            'redacted_from_id' => (int) $source->id,
            'redacted_from_sha256' => (string) $source->attachment?->sha256,
            'redaction' => $what,
        ], $by, $file, new DocumentText(
            state: DocumentText::EXTRACTED,
            sourceSha256: (string) $file->sha256,
            text: $words,
            reader: 'redacted-copy',
            readerVersion: '1',
            // The words are the same ones, one page further on.
            recogniser: $pictures->engine,
            recogniserVersion: $pictures->version,
            pages: $file->pages,
            paged: true,
            recognition: $pictures->keptBehind(1),
        ));

        if ($copy !== null) {
            $this->audit->log(self::MADE, $copy, [], [
                'legal_entity_id' => (int) $source->legal_entity_id,
                'made_from' => (int) $source->id,
                'version' => (int) $source->version,
                'sha256' => (string) $source->attachment?->sha256,
                'copy_sha256' => (string) $file->sha256,
                'passages' => $what['passages'],
                'places' => $what['places'],
                'kinds' => $what['kinds'],
            ], $by);
        }

        return [$copy, $problems];
    }

    /**
     * Every place each passage stands, taken out: whatever the case, the spelling of a letter or the
     * space between two words, and inside a longer word too. Too much is put right by reading the
     * copy; too little has left.
     *
     * @param  list<string>  $patterns
     * @return array{0: string, 1: list<int>} what is left, and how often each was found
     */
    private static function takenOut(string $words, array $patterns): array
    {
        $folded = Folded::of($words);
        $places = [];
        $found = [];

        foreach ($patterns as $pattern) {
            $found[] = (int) preg_match_all($pattern, $folded->text, $matches, PREG_OFFSET_CAPTURE);
            array_push($places, ...array_map(static fn (array $match): array => [$match[1], $match[1] + strlen($match[0])], $matches[0]));
        }

        sort($places);
        $parts = [];

        foreach ($places as [$from, $to]) {
            $last = count($parts) - 1;

            if ($last >= 0 && $from <= $parts[$last][1]) {
                $parts[$last][1] = max($parts[$last][1], $to);
            } else {
                $parts[] = [$from, $to];
            }
        }

        return [$folded->without(array_map(static fn (array $part): array => [$part[0], $part[1] - $part[0]], $parts), self::MARK), $found];
    }

    /** @param  list<string>  $patterns */
    private static function says(string $text, array $patterns): bool
    {
        $folded = Folded::text($text);

        return array_filter($patterns, static fn (string $pattern): bool => preg_match($pattern, $folded) === 1) !== [];
    }

    private static function pattern(string $passage): string
    {
        $words = preg_split('/\s+/u', self::folded($passage), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return '/'.implode('\s*', array_map(static fn (string $word): string => preg_quote($word, '/'), $words)).'/iu';
    }

    private static function folded(string $passage): string
    {
        return trim(Folded::text($passage));
    }

    /**
     * @param  array{title?: string|null, title_ar?: string|null}  $named
     * @return array{0: string, 1: string}
     */
    private static function titles(LegalDocument $source, array $named): array
    {
        $title = trim((string) ($named['title'] ?? ''));
        $titleAr = trim((string) ($named['title_ar'] ?? ''));

        if ($title === '' && $titleAr === '') {
            return [
                mb_substr((string) __(RoomView::WORDS.'.redacted.title', ['title' => $source->title], 'en'), 0, 255),
                mb_substr((string) __(RoomView::WORDS.'.redacted.title', ['title' => $source->title_ar], 'ar'), 0, 255),
            ];
        }

        // A paper called one thing is called that in both languages until somebody says otherwise.
        return [$title === '' ? $titleAr : $title, $titleAr === '' ? $title : $titleAr];
    }

    /**
     * What the copy says of itself, in both languages: a heading, its title and what is not in it.
     *
     * @param  array{0: string, 1: string}  $titles
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    private static function front(LegalDocument $source, array $titles, int $places, bool $recognised): array
    {
        $in = static fn (string $locale, string $called): array => [
            (string) __(RoomView::WORDS.'.redacted.heading', [], $locale),
            $called,
            __(RoomView::WORDS.'.redacted.said', ['version' => (string) $source->version, 'count' => (string) $places, 'mark' => self::MARK], $locale)
                .($recognised ? ' '.__(RoomView::WORDS.'.redacted.recognised', ['mark' => RecognisedPage::LEFT_OUT], $locale) : ''),
        ];

        return ['ar' => $in('ar', $titles[1]), 'en' => $in('en', $titles[0])];
    }

    /**
     * That on a page of its own, and then the words, page by page as they were read.
     *
     * @param  array<string, array{0: string, 1: string, 2: string}>  $says
     */
    private static function page(array $says, string $title, string $left): string
    {
        $title = e($title);
        $front = '';

        foreach ($says as $locale => [$heading, $called, $said]) {
            $front .= sprintf('<section lang="%s" dir="%s"><h1>%s</h1><p>%s</p><p>%s</p></section>', $locale, $locale === 'ar' ? 'rtl' : 'ltr', e($heading), e($called), e($said));
        }

        $pages = implode('', array_map(static fn (string $page): string => '<pre dir="auto">'.e(trim($page, "\n")).'</pre>', explode("\f", $left)));

        return <<<HTML
            <!DOCTYPE html><html><head><meta charset="utf-8"><title>{$title}</title><style>
            @page{size:A4;margin:18mm 16mm 22mm}
            html,body{margin:0;font-family:"Noto Sans Arabic","DejaVu Sans",sans-serif;font-size:10.5pt;line-height:1.55}
            h1{font-size:16pt;margin:0 0 4mm}
            section{margin-bottom:12mm}
            pre{break-before:page;margin:0;font:inherit;white-space:pre-wrap;overflow-wrap:anywhere;unicode-bidi:plaintext;text-align:start}
            </style></head><body>{$front}{$pages}</body></html>
            HTML;
    }

    /** What can be read in the finished file, without the page that says what it is. */
    private static function body(AiAttachment $file): string
    {
        return (string) (explode("\f", (string) $file->text, 2)[1] ?? $file->text);
    }

    /** @return array<string, mixed> */
    public static function choices(): array
    {
        return [
            'kinds' => array_map(static fn (string $one): array => ['key' => $one, ...Words::name(RoomView::WORDS.'.redacted.kinds.'.$one)], self::KINDS),
            'most_passages' => self::MOST_PASSAGES,
            'means' => Words::text(RoomView::WORDS.'.redacted.means'),
        ];
    }
}
