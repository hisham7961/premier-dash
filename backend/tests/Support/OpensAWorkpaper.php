<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Money\CurrencyPrecision;
use App\Models\CalculationArtifact;
use App\Models\ReportExport;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/**
 * Opens the file of a kept tax working and does its sums with nothing but what is in it.
 */
trait OpensAWorkpaper
{
    /** @return array<string, string> the files of a package, by name */
    private function filesOf(int $export): array
    {
        $row = ReportExport::query()->withoutGlobalScopes()->findOrFail($export);
        $path = Storage::disk((string) config('premier.exports.disk', 'local'))->path((string) $row->file_path);
        self::assertSame(hash_file('sha256', $path), $row->content_sha256);

        $zip = new ZipArchive;
        self::assertTrue($zip->open($path));
        $files = [];

        for ($at = 0; $at < $zip->numFiles; $at++) {
            $files[(string) $zip->getNameIndex($at)] = (string) $zip->getFromIndex($at);
        }

        $zip->close();

        return $files;
    }

    /** @return list<array<string, string>> the rows of one table, by its headings */
    private static function rowsOf(array $files, string $name): array
    {
        $rows = array_map(
            static fn (string $line): array => str_getcsv($line, escape: ''),
            array_filter(
                explode("\n", substr($files[$name], 3)),
                static fn (string $line): bool => $line !== '' && ! str_starts_with($line, '#') && ! str_starts_with($line, '"# ') && $line !== '""',
            ),
        );
        $headings = array_shift($rows);

        return array_map(static fn (array $row): array => array_combine($headings, $row), array_values($rows));
    }

    /**
     * That a file holds the figures which were kept, and that somebody with the file alone comes to
     * the same ones: the index fits the files, the amounts read come to what the rate is taken of,
     * the rate gives the tax, and the lines add up to the totals.
     *
     * @return array<string, string> what each line comes to
     */
    private function assertOpensAsItWasKept(array $files, int $working): array
    {
        $index = json_decode($files['manifest.json'], true, flags: JSON_THROW_ON_ERROR);

        foreach ($index['files'] as $listed) {
            self::assertSame(hash('sha256', $files[$listed['name']]), $listed['sha256'], $listed['name']);
        }

        $kept = CalculationArtifact::query()->withoutGlobalScopes()->findOrFail($working);
        self::assertSame($kept->payload_digest, $index['made_from']['figures']);

        $steps = [];
        foreach (self::rowsOf($files, '02-steps.csv') as $row) {
            $steps[$row['Line']] = BigDecimal::of($row['Comes to'])->plus($steps[$row['Line']] ?? 0);
        }

        $came = [];
        $worked = 0;
        $figures = self::rowsOf($files, '01-figures.csv');
        self::assertCount(count($kept->answer()['lines']), $figures);

        foreach ($kept->answer()['lines'] as $at => $line) {
            $row = $figures[$at];
            self::assertSame($line['key'], $row['Line']);

            if (! isset($line['amount']['value'])) {
                continue;
            }

            self::assertSame([$line['amount']['value'], $line['amount']['currency']], [$row['Amount'], $row['Currency']], $line['key']);

            if (isset($steps[$line['key']])) {
                $places = CurrencyPrecision::for($row['Currency']);
                $base = $steps[$line['key']]->toScale($places, RoundingMode::HalfUp);
                $tax = $base->multipliedBy($row['Rate %'] === '' ? '0' : $row['Rate %'])->dividedBy(100, $places, RoundingMode::HalfUp);

                self::assertSame((string) $base, $row['Worked out on'], $line['key']);
                self::assertSame((string) $tax->abs(), (string) BigDecimal::of($row['Amount'])->abs(), $line['key']);
                $worked++;
            }

            if ($row['Adds up these lines'] !== '') {
                $sum = BigDecimal::zero();

                foreach (explode(', ', $row['Adds up these lines']) as $part) {
                    $sum = str_starts_with($part, 'less ') ? $sum->minus($came[substr($part, 5)]) : $sum->plus($came[$part]);
                }

                self::assertTrue($sum->isEqualTo($row['Amount']), $line['key'].': '.$sum.' and not '.$row['Amount']);
                $worked++;
            }

            $came[$line['key']] = $row['Amount'];
        }

        self::assertGreaterThan(1, $worked, 'nothing in the file was worked out again');

        return $came;
    }
}
