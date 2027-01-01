<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\EntityClock;
use App\Domain\Ai\Attachments\AttachmentRefused;
use App\Domain\Ai\Attachments\Attachments;
use App\Domain\Ai\Attachments\Extraction;
use App\Domain\Legal\Documents\Contracts\ContractClauses;
use App\Domain\Legal\Documents\Contracts\ContractVocabulary;
use App\Domain\Legal\Documents\Contracts\KeepsDraftPapers;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentRegister;
use App\Domain\Legal\Documents\Reading\DocumentText;
use App\Domain\Legal\EntityBooks;
use App\Domain\Reporting\MissingPdfBrowser;
use App\Domain\Reporting\ReportWriter;
use App\Domain\Support\Figures;
use App\Domain\Support\Pdf\PdfRefused;
use App\Domain\Support\Pdf\StampedPdf;
use App\Domain\Support\PeriodName;
use App\Models\AiAttachment;
use App\Models\LegalContractText;
use App\Models\LegalContractTextVersion;
use App\Models\LegalDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The paper of a draft: its clauses on pages that each say it is one, filed with the company's papers.
 *
 * "Draft" is drawn over the finished pages and not set among the clauses, so there is no page of any
 * length without it. The words of the paper are the clauses letter for letter, so its reading is
 * written from them and nothing guesses at it.
 */
final readonly class ContractPapers implements KeepsDraftPapers
{
    private const SIDE = 842;

    /** What its reading is signed with, because no reader looked at its pages. */
    private const READER = ['contract-draft', '1'];

    public function __construct(
        private Attachments $files,
        private DocumentRegister $register,
        private EntityClock $clock = new EntityClock,
    ) {}

    public function keep(LegalContractTextVersion $version, User $by): array
    {
        $text = $version->text;
        $entity = $text->legalEntity;

        try {
            $pdf = StampedPdf::of(ReportWriter::printed(self::page($text, $version)), ReportWriter::printed($this->stamp($text, $version)));
            $file = $this->files->storeMadeForLegalEntity((int) $entity->id, $by, EntityBooks::verifiedCompanies($entity), 'contract-draft.pdf', $pdf);
        } catch (MissingPdfBrowser|PdfRefused|AttachmentRefused) {
            // The words are saved and stand without it. It can be asked for again.
            return [null, ['paper_not_made']];
        }

        try {
            [$paper, $problems] = DB::transaction(fn (): array => $this->file($text, $version, $file, $by));
        } catch (Throwable $broken) {
            $file->letGo();

            throw $broken;
        }

        if ((int) $paper?->ai_attachment_id !== (int) $file->id) {
            $file->letGo();
        }

        return [$paper, $problems];
    }

    /** @return array{0: LegalDocument|null, 1: list<string>} */
    private function file(LegalContractText $text, LegalContractTextVersion $version, AiAttachment $file, User $by): array
    {
        // Printing took its time. Somebody may have saved another version, or asked for this paper too.
        LegalContractText::query()->whereKey($text->id)->lockForUpdate()->first();
        $version->refresh();

        if ($version->legal_document_id !== null) {
            return [$version->paper, []];
        }

        if ($version->erased_at !== null || (int) $text->versions()->max('version') !== (int) $version->version) {
            return [null, ['changed_meanwhile']];
        }

        $before = LegalDocument::query()
            ->where('legal_entity_id', $text->legal_entity_id)->where('state', LegalDocument::DRAFT)
            ->whereIn('id', $text->versions()->whereNotNull('legal_document_id')->select('legal_document_id'))
            ->first();

        $words = self::words($text, $version);

        // Known to the letter, so it waits for nobody to look at its pages.
        if (! $file->isQuarantined()) {
            $file->forceFill(Extraction::read($words, (array) $file->summary, $file->pages)->readBy(...self::READER)->columns([]))->save();
        }

        [$paper, $problems] = $this->register->record([
            'legal_entity_id' => (int) $text->legal_entity_id,
            'classification' => DocumentCategory::CONTRACT,
            'title' => (string) $text->title,
            'title_ar' => (string) $text->title_ar,
            // It names whom the contract's entry names, and goes when that does.
            'retain_until' => $text->record?->retain_until?->toDateString(),
            ...($before === null ? [] : ['supersedes_id' => (int) $before->id]),
        ], $by, $file, new DocumentText(
            state: DocumentText::EXTRACTED,
            sourceSha256: (string) $file->sha256,
            text: $words,
            reader: self::READER[0],
            readerVersion: self::READER[1],
            pages: $file->pages,
        ), draft: true);

        if ($paper !== null) {
            $version->forceFill(['legal_document_id' => $paper->id])->save();
        }

        return [$paper, $problems];
    }

    private static function page(LegalContractText $text, LegalContractTextVersion $version): string
    {
        $languages = ContractVocabulary::writtenIn((string) $text->language);
        $clauses = (array) $version->clauses;
        $body = '';

        foreach (array_values($clauses) as $at => $clause) {
            $sides = '';

            foreach ($languages as $in) {
                [$heading, $words] = self::said($clause, $in);
                $notes = array_filter([
                    $clause['by'] === ContractVocabulary::BY_MODEL ? self::word('by_a_model', $in) : null,
                    $clause['rests_on'] === null ? null : self::word('rests_on', $in, [
                        'rule' => (string) $clause['rests_on'][$in === ContractVocabulary::ARABIC ? 'title_ar' : 'title'],
                        'version' => (string) $clause['rests_on']['version'],
                    ]),
                ]);

                $sides .= self::block($in, sprintf(
                    '<h2><bdi dir="%s">%d.</bdi> %s</h2><p class="%s">%s</p>%s',
                    $in === ContractVocabulary::ARABIC ? 'rtl' : 'ltr',
                    $at + 1,
                    self::marked((string) $heading, $in),
                    $words === null ? 'note' : 'words',
                    $words === null ? e(self::word('nothing_here', $in)) : self::marked($words, $in),
                    implode('', array_map(static fn (string $note): string => '<p class="note">'.e($note).'</p>', $notes)),
                ));
            }

            $body .= '<section class="clause">'.$sides.'</section>';
        }

        $open = ContractClauses::open($clauses, (string) $text->language)['places'];

        if ($open !== []) {
            $body .= '<section class="clause open">'.implode('', array_map(static fn (string $in): string => self::block($in, sprintf(
                '<h2>%s</h2><p class="words">%s</p>',
                e(self::word('open', $in)),
                implode('<br>', array_map(static fn (array $place): string => e((string) $place['called'][$in]), self::standingIn($in, $open))),
            )), $languages)).'</section>';
        }

        $front = implode('', array_map(static fn (string $in): string => self::block($in, sprintf(
            '<p class="note">%s%s %s</p><h1>%s</h1><p>%s</p>',
            e((string) __('legal_contracts.types.'.$text->contract_type, locale: $in)),
            $in === ContractVocabulary::ARABIC ? '،' : ',',
            e(self::word('draft', $in)),
            e((string) ($in === ContractVocabulary::ARABIC ? $text->title_ar : $text->title)),
            e($text->legalEntity->displayName($in)),
        )), $languages));
        $columns = count($languages);
        $title = e((string) $text->title);
        $letters = view('paper.letters')->render();

        return <<<HTML
            <!DOCTYPE html><html><head><meta charset="utf-8"><title>{$title}</title><style>
            {$letters}
            @page{size:A4;margin:18mm 16mm 24mm}
            body{font-size:10pt;line-height:1.6}
            header,.clause{display:grid;grid-template-columns:repeat({$columns},minmax(0,1fr));column-gap:10mm;align-items:start}
            header{margin-bottom:12mm}
            h1{font-size:21pt;font-weight:700;line-height:1.3;margin:2mm 0 2.5mm;text-wrap:balance}
            header p{font-size:11pt;text-wrap:balance}
            .code{white-space:nowrap}
            header .note{font-size:9pt}
            h2{font-size:11.5pt;font-weight:600;line-height:1.45;margin:0 0 1.2mm;break-after:avoid}
            h2 bdi{font-weight:400;color:var(--ink-3)}
            .clause{margin-bottom:7mm}
            .words{white-space:pre-line;overflow-wrap:anywhere;orphans:3;widows:3}
            .note{font-size:8.5pt;color:var(--ink-2);margin-top:1mm}
            /* What nobody has settled yet is framed as what is not known. */
            .open{margin-top:10mm;padding:5mm 6mm;border:.7pt dashed var(--ink-3);border-radius:3mm;break-inside:avoid}
            mark{background:none;color:inherit;border-bottom:.8pt dotted var(--ink)}
            [dir=rtl]{line-height:1.85}
            </style></head><body><header>{$front}</header>{$body}</body></html>
            HTML;
    }

    /** Two square pages, as `StampedPdf` lays them: a line along the foot of each page, and the word across it. */
    private function stamp(LegalContractText $text, LegalContractTextVersion $version): string
    {
        $side = self::SIDE;
        $on = $version->written_at->setTimezone($this->clock->zoneOf($text->legalEntity)['zone'])->toDateString();
        $foot = implode('', array_map(static fn (string $in): string => self::block($in, e(self::word('foot', $in, [
            'version' => (string) $version->version,
            'day' => PeriodName::day($on, $in),
        ]))), [ContractVocabulary::ARABIC, ContractVocabulary::ENGLISH]));
        $letters = view('paper.letters')->render();
        $across = e(self::word('draft', ContractVocabulary::ARABIC)).'<br>'.e(self::word('draft', ContractVocabulary::ENGLISH));

        return <<<HTML
            <!DOCTYPE html><html><head><meta charset="utf-8"><style>
            @page{size:{$side}pt {$side}pt;margin:0}
            {$letters}
            section{width:{$side}pt;height:{$side}pt;position:relative;overflow:hidden;break-after:page}
            section:last-child{break-after:auto}
            .foot{position:absolute;left:0;right:0;bottom:0;padding:5pt 18pt;font-size:10pt;line-height:1.4;color:#333;background:rgba(255,255,255,.75)}
            .across{position:absolute;inset:0;display:flex;align-items:center;justify-content:center;transform:rotate(-32deg);font-size:96pt;font-weight:700;line-height:1.25;color:rgba(60,60,60,.11);text-align:center}
            </style></head><body>
            <section><div class="foot">{$foot}</div></section>
            <section><div class="across"><div>{$across}</div></div></section>
            </body></html>
            HTML;
    }

    /** The clauses as they stand on the page, for whoever looks for a word in the company's papers. */
    private static function words(LegalContractText $text, LegalContractTextVersion $version): string
    {
        $said = [];

        foreach (ContractVocabulary::writtenIn((string) $text->language) as $in) {
            $said[] = self::word('draft', $in).'. '.($in === ContractVocabulary::ARABIC ? $text->title_ar : $text->title);

            foreach (array_values((array) $version->clauses) as $at => $clause) {
                [$heading, $words] = self::said($clause, $in);
                $said[] = trim(($at + 1).'. '.$heading."\n".$words);
            }
        }

        return implode("\n\n", $said);
    }

    /**
     * @param  array<string, mixed>  $clause
     * @return array{0: string|null, 1: string|null}
     */
    private static function said(array $clause, string $in): array
    {
        return $in === ContractVocabulary::ARABIC ? [$clause['heading_ar'], $clause['text_ar']] : [$clause['heading'], $clause['text']];
    }

    /**
     * The open places under the names of one language. One whose name only its writer knows stands in the language it was
     * written in, and in the other where that would have none to name.
     *
     * @param  list<array<string, mixed>>  $open
     * @return list<array<string, mixed>>
     */
    private static function standingIn(string $in, array $open): array
    {
        return array_values(array_filter($open, static fn (array $place): bool => $place['key'] !== null || in_array($in, $place['languages'], true))) ?: $open;
    }

    /** Words as they were written, with a line under each place nobody has filled. */
    private static function marked(string $words, string $in): string
    {
        // An amount in an Arabic clause is printed with its currency at its own end.
        $whole = $in === ContractVocabulary::ARABIC ? Figures::inSentence($words) : $words;

        // A number with its hyphen, as of a registration, is one word and is not parted at the end of a line.
        $kept = (string) preg_replace('/(?<![\w&-])(?=[\w-]*\d)[A-Za-z0-9]{1,16}(?:-[A-Za-z0-9]{1,16}){1,3}(?![\w-])/', '<span class="code">$0</span>', e($whole));

        return (string) preg_replace('/\[[^\[\]\r\n]+\]/u', '<mark>$0</mark>', $kept);
    }

    private static function block(string $in, string $html): string
    {
        return sprintf('<div lang="%s" dir="%s">%s</div>', $in, $in === ContractVocabulary::ARABIC ? 'rtl' : 'ltr', $html);
    }

    /** @param  array<string, string>  $with */
    private static function word(string $key, string $in, array $with = []): string
    {
        return (string) __('legal_contracts.paper.'.$key, $with, $in);
    }
}
