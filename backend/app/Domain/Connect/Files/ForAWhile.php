<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files;

use App\Domain\Support\KeptFile;
use App\Domain\Support\TemporaryFolder;
use App\Models\ConnectImport;
use App\Models\ReportExport;
use Closure;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The file of an import between being looked at and being taken: sealed, for an hour, and then gone. It is opened for
 * one piece of work at a time, in a folder that goes with it.
 */
final class ForAWhile
{
    public const MINUTES = 60;

    public const FOLDER = 'connect-files';

    /** @return string where it lies */
    public function put(int $company, string $from): string
    {
        $path = sprintf('%s/%d/%s', self::FOLDER, $company, Str::ulid());
        KeptFile::put(ReportExport::disk(), $path, $from);

        return $path;
    }

    /**
     * @template T
     *
     * @param  Closure(string): T  $work  told where the opened file lies, in the letters every reader knows
     * @return T
     */
    public function open(ConnectImport $import, Closure $work): mixed
    {
        $kept = $import->file_path === null || $import->kept_until?->isPast() === true ? null : KeptFile::on(ReportExport::disk(), $import->file_path, true);

        if ($kept === null || ! $kept->is($import->file_sha256)) {
            throw new FileRefused('no_longer_there');
        }

        return TemporaryFolder::during(static function (string $folder) use ($import, $kept, $work): mixed {
            $path = $folder.'/file';
            $into = fopen($path, 'xb');

            foreach ($kept->parts() as $part) {
                fwrite($into, $part);
            }

            fclose($into);

            if ($import->letters !== null) {
                LettersOfAFile::writeOver($path, $path.'.utf8', $import->letters);
                $path .= '.utf8';
            }

            return $work($path);
        });
    }

    public function drop(?string $path): void
    {
        $path === null || Storage::disk(ReportExport::disk())->delete($path);
    }
}
