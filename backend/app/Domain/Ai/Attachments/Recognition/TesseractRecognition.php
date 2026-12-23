<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Recognition;

use App\Domain\Support\TemporaryFolder;

/**
 * Text recognition by Tesseract, in Arabic and English, on this server.
 *
 * The pages of a PDF and photographs are drawn by `pdftoppm` first, all to one size. Neither program is
 * ever given an address, only the path of a file, so nothing of a page leaves the server.
 */
final class TesseractRecognition implements ReadsPageByPage
{
    /** Arabic first. The other way round more figures of an Arabic page were read wrong. */
    private const LANGUAGES = ['ara', 'eng'];

    /** With this a page that lies on its side or stands on its head is read as well. */
    private const ORIENTATION = 'osd';

    /** Dots along the longer side of a page as it is drawn. On A4 that is 300 to the inch. */
    private const DOTS = 3508;

    /**
     * Up to how many dots for each letter that stands alone a line is writing and not dirt. Arabic has many
     * of the first and few of the second, and since 5.4 the engine leaves a line with more than two out
     * without a word. Six is what it was before, and changes nothing there.
     */
    private const DOTS_ARE_LETTERS = 'textord_noise_normratio=6';

    /** For a picture the engine opens itself. More than any camera or scanner makes of one page. */
    public const MOST_DOTS = 64_000_000;

    /**
     * How the pictures begin that the engine opens by itself. It takes a file it does not know for a list
     * of other files to read, so nothing else is ever handed to it.
     */
    private const PICTURES = '/\A(?:\x89PNG\r\n\x1A\n|GIF8[79]a|BM|RIFF....WEBP|II\*\0|MM\0\*|\xFF\xD8\xFF)/s';

    private const PDF = '%PDF-';

    /** @var list<string>|null what `tesseract` says it can read, asked once */
    private ?array $languages = null;

    /**
     * @param  int  $mostPages  of one file
     * @param  int  $pageSeconds  for one page
     * @param  int  $seconds  for one file in all
     */
    public function __construct(
        private readonly int $mostPages,
        private readonly int $pageSeconds,
        private readonly int $seconds,
    ) {}

    public function available(): bool
    {
        return array_diff(self::LANGUAGES, $this->languages()) === []
            && BoundedProgram::find('pdftoppm') !== null
            && BoundedProgram::find('pdfinfo') !== null;
    }

    public function engine(): string
    {
        return 'Tesseract';
    }

    public function version(): ?string
    {
        $said = $this->ask(['--version']);

        return preg_match('/tesseract\s+v?(\d[\w.\-]*)/', (string) $said, $found) === 1 ? $found[1] : null;
    }

    public function pages(string $path, string $extension): array
    {
        return array_values(array_map(static fn (RecognisedPage $page): string => $page->text, $this->recognise($path, $extension)->pages));
    }

    public function recognise(string $path, string $extension, ?array $only = null): RecognisedPages
    {
        return TemporaryFolder::during(function (string $folder) use ($path, $only): RecognisedPages {
            $until = microtime(true) + $this->seconds;
            [$pages, $read] = $this->opened($path, $folder);
            // How many it has is what the file says of itself, so no list is made of them all.
            $wanted = $only ?? range(1, min($pages, max(1, $this->mostPages)));
            $seen = [];

            foreach (array_slice($wanted, 0, $this->mostPages) as $page) {
                $seconds = min($this->pageSeconds, $until - microtime(true));

                if ($seconds <= 0) {
                    break;
                }

                $table = $read($page, $seconds);
                $seen[$page] = $table === null ? new RecognisedPage('', finished: false) : TesseractPage::read($table);
            }

            if (array_filter($seen, static fn (RecognisedPage $page): bool => $page->finished) === []) {
                throw new RecognitionFailed;
            }

            return new RecognisedPages($seen, ($only === null ? $pages : count($only)) - count($seen));
        });
    }

    /**
     * How many pages a file has, and how one of them is read.
     *
     * @return array{int, callable(int, float): ?string}
     *
     * @throws RecognitionFailed
     */
    private function opened(string $path, string $folder): array
    {
        $begins = (string) file_get_contents($path, length: 1024);

        if (str_contains($begins, self::PDF)) {
            return $this->openedPdf($path, $folder);
        }

        if (preg_match(self::PICTURES, $begins) !== 1) {
            throw new RecognitionFailed(RecognitionFailed::KIND_NOT_READ);
        }

        $upright = $folder.'/photograph.pdf';

        if (UprightPhotograph::asPdf($path, $upright)) {
            return $this->openedPdf($upright, $folder);
        }

        $size = @getimagesize($path) ?: [0, 0];
        $sizes = TiffPages::sizes($path) ?: [[$size[0], $size[1]]];
        $fits = array_map(static fn (array $of): bool => $of[0] * $of[1] <= self::MOST_DOTS, $sizes);

        if (! in_array(true, $fits, true)) {
            throw new RecognitionFailed(RecognitionFailed::TOO_LARGE);
        }

        return [
            count($sizes),
            fn (int $page, float $seconds): ?string => $fits[$page - 1] ?? false
                ? $this->table($path, $folder, $seconds, count($sizes) > 1 ? $page - 1 : null)
                : null,
        ];
    }

    /**
     * @return array{int, callable(int, float): ?string}
     *
     * @throws RecognitionFailed
     */
    private function openedPdf(string $pdf, string $folder): array
    {
        $said = BoundedProgram::run([(string) BoundedProgram::find('pdfinfo'), $pdf], $folder, $this->pageSeconds);

        if (preg_match('/^Pages:\s+([1-9]\d*)/m', (string) $said, $found) !== 1) {
            throw new RecognitionFailed;
        }

        return [(int) $found[1], function (int $page, float $seconds) use ($pdf, $folder): ?string {
            $until = microtime(true) + $seconds;
            $picture = $folder.'/page';

            try {
                $drawn = BoundedProgram::run([
                    (string) BoundedProgram::find('pdftoppm'), '-gray', '-scale-to', (string) self::DOTS,
                    '-f', (string) $page, '-l', (string) $page, '-singlefile', $pdf, $picture,
                ], $folder, $seconds);

                return $drawn === null || ! is_file($picture.'.pgm')
                    ? null
                    : $this->table($picture.'.pgm', $folder, max(1.0, $until - microtime(true)));
            } finally {
                @unlink($picture.'.pgm');
            }
        }];
    }

    /** The words of one picture with their places and how sure the engine was of each, or null where it failed. */
    private function table(string $picture, string $folder, float $seconds, ?int $pageOfFile = null): ?string
    {
        return BoundedProgram::run([
            (string) BoundedProgram::find('tesseract'), $picture, '-',
            '-l', implode('+', self::LANGUAGES),
            '--psm', in_array(self::ORIENTATION, $this->languages(), true) ? '1' : '3',
            '-c', 'tessedit_create_tsv=1',
            '-c', self::DOTS_ARE_LETTERS,
            ...($pageOfFile === null ? [] : ['-c', "tessedit_page_number={$pageOfFile}"]),
        ], $folder, $seconds);
    }

    /** @return list<string> */
    private function languages(): array
    {
        return $this->languages ??= array_values(array_filter(array_map(trim(...), explode("\n", (string) $this->ask(['--list-langs'])))));
    }

    /** @param  list<string>  $about */
    private function ask(array $about): ?string
    {
        $program = BoundedProgram::find('tesseract');

        return $program === null ? null : BoundedProgram::run([$program, ...$about], sys_get_temp_dir(), 10);
    }
}
