<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\TestCase;

/**
 * An uploaded file has one way in, one list of what is accepted, one set of quotation marks, and no
 * address of its own.
 *
 * A second uploader would be a second place to forget the scan, the seal and the type check. A
 * second fence string is worse than untidy: `Quoted::defuse()` takes the markers it knows about out
 * of a document, so a document could forge the ones it does not.
 */
final class OneDocumentPipelineTest extends TestCase
{
    /** The classes that take a file from a request, and what each does with it. */
    private const RECEIVERS = [
        'app/Domain/Ai/Attachments/Attachments.php',
        // A spoken question: read once and dropped, never stored.
        'app/Domain/Ai/Voice/Recordings.php',
    ];

    #[Test]
    public function one_class_stores_what_somebody_uploads(): void
    {
        $receiving = [];
        $writing = [];
        $aside = [];

        foreach ($this->sources() as $path => $code) {
            if (str_contains($code, 'UploadedFile')) {
                $receiving[] = $path;
            }
            if (preg_match('/Storage::(?:disk\([^;]*?\)->)?(?:put|putFile|putFileAs|writeStream|append|prepend)\(/s', $code) === 1) {
                $writing[] = $path;
            }
            if (preg_match('/->file\([^)]*\)\s*\??->(?:store|storeAs|storePublicly|storePubliclyAs|move)\(/', $code) === 1) {
                $aside[] = $path;
            }
        }

        self::assertSame(self::RECEIVERS, $receiving, 'a class outside the one pipeline takes an uploaded file');
        self::assertSame(['app/Domain/Ai/Attachments/Attachments.php'], $writing, 'a class outside the one pipeline writes to a disk');
        self::assertSame([], $aside, 'an upload is stored without being checked, scanned or sealed');
    }

    /** What is accepted is `AcceptedTypes`' word. A rule beside it is a second list that drifts. */
    #[Test]
    public function what_may_be_uploaded_is_written_down_once(): void
    {
        $offenders = [];

        foreach ($this->sources() as $path => $code) {
            if (preg_match('/[\'"|](?:mimes|mimetypes|extensions):|File::types\(|->extensions\(|Rule::file\(/', $code) === 1) {
                $offenders[] = $path;
            }
        }

        self::assertSame([], $offenders);
    }

    #[Test]
    public function quoted_material_has_one_fence_and_one_set_of_shapes_to_look_for(): void
    {
        $fences = [];
        $shapes = [];
        $spelled = [];

        foreach ($this->sources() as $path => $code) {
            $fences = [...$fences, ...array_fill(0, (int) preg_match_all('/const\s+(?:string\s+)?\w*FENCE\w*\s*=/', $code), $path)];
            $shapes = [...$shapes, ...array_fill(0, (int) preg_match_all('/const\s+(?:array\s+)?ATTEMPTS\s*=/', $code), $path)];

            if (preg_match('/-{3,}\s*PREMIER/', $code) === 1) {
                $spelled[] = $path;
            }
        }

        $only = ['app/Domain/Ai/Attachments/Quoted.php'];
        self::assertSame($only, $fences);
        self::assertSame($only, $shapes);
        self::assertSame($only, $spelled, 'the marks round quoted material are written out in a second place');
    }

    /** A file leaves through a controller that asks who is reading, and in no other way. */
    #[Test]
    public function no_stored_file_has_an_address_of_its_own(): void
    {
        $offenders = [];

        foreach ($this->sources() as $path => $code) {
            if (preg_match('/Storage::url\(|->temporaryUrl\(|Storage::disk\([\'"]public[\'"]\)|temporaryUploadUrl\(|storePublicly/', $code) === 1) {
                $offenders[] = $path;
            }
        }

        self::assertSame([], $offenders);
        self::assertFalse(app('router')->has('storage.local'), 'the framework hands out files from the private disk to anybody with a link');

        foreach (['premier.ai.attachments.disk', 'premier.exports.disk'] as $setting) {
            $disk = (array) config('filesystems.disks.'.config($setting, 'local'));

            self::assertNotSame([], $disk, $setting.' names no disk');
            self::assertArrayNotHasKey('url', $disk, $setting.' is a disk with an address');
            self::assertNotSame('public', $disk['visibility'] ?? 'private', $setting.' is a public disk');
            self::assertFalse($disk['serve'] ?? false, $setting.' is served by the framework');
        }
    }

    /** @return array<string, string> relative path => source with its comments taken out */
    private function sources(): array
    {
        $found = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path('app'), RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $code = '';

            foreach (token_get_all((string) file_get_contents($file->getPathname())) as $token) {
                $code .= is_array($token) ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? ' ' : $token[1]) : $token;
            }

            $found[substr($file->getPathname(), strlen(base_path()) + 1)] = $code;
        }

        ksort($found);
        self::assertGreaterThan(400, count($found), 'the application was not found, so this measures nothing');

        return $found;
    }
}
