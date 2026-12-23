<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Legal\Filings\FilingContent;
use App\Domain\Legal\Filings\LayoutFill;
use App\Domain\Legal\Filings\LayoutLibrary;
use App\Domain\Legal\Filings\LayoutRules;
use App\Domain\Legal\Filings\LayoutSamples;
use App\Domain\Legal\Filings\LayoutSettings;
use App\Domain\Reporting\Files\LaidOut;
use App\Domain\Reporting\Files\LaidOutDocument;
use App\Domain\Support\CharacterSet;
use App\Domain\Support\TemporaryFolder;
use App\Models\LegalFormLayout;
use Closure;

/**
 * A filing in an authority's own layout: put together where it is known what the filing says, and
 * written where files are written.
 *
 * The preview goes the same way with a filing nobody has. What is seen there is what would be made.
 */
final class LaidOutFilings
{
    /**
     * @param  Closure(string): ?string  $onRecord  what is known of the entity and the period, by its name
     * @return array{0: LaidOut, 1: list<string>, 2: list<array{key: string, label: string, label_ar: string, why: string, why_ar: string}>} the file, what stops it, and what it does not say
     */
    public static function of(LegalFormLayout $layout, FilingContent $content, Closure $onRecord): array
    {
        $fill = new LayoutFill($layout, $content, $onRecord);
        $settings = LayoutSettings::read($layout->settings);
        $lineEnd = LayoutSettings::LINE_ENDS[$settings->lineEnd];

        if ($layout->kind === LegalFormLayout::XML) {
            $file = LaidOut::tree($fill->tree(), array_column($settings->namespaces, 'address', 'prefix'));
        } elseif ($layout->kind === LegalFormLayout::FIXED) {
            $file = LaidOut::lines($fill->records(), $settings->characters, $lineEnd);
        } else {
            $rows = [...($settings->headings ? [array_column($layout->places, 'name')] : []), ...$fill->rows()];
            $file = $settings->file === LayoutSettings::WORKBOOK
                ? LaidOut::workbook($rows, $settings->sheet)
                : LaidOut::sheet($rows, LayoutSettings::SEPARATORS[$settings->separator], $settings->characters, $lineEnd);
        }

        return [$file, $fill->problems(), $fill->leftOut()];
    }

    /**
     * What a file in this layout looks like, out of invented figures. Nothing of it is kept.
     *
     * @return array{0: array{text: ?string, rows: ?list<list<string>>, left_out: list<array<string, string>>, schema: ?string, findings: list<array{rule: string, message: string, message_ar: string}>}|null, 1: list<string>}
     */
    public static function preview(LegalFormLayout $layout, string $said): array
    {
        $rules = LayoutRules::of($layout);
        $wrong = [...$rules->problems(), ...array_intersect($rules->missing(), ['no_places', 'no_records'])];

        if ($wrong !== []) {
            return [null, $wrong];
        }

        [$file, $problems, $leftOut] = self::of($layout, ...LayoutSamples::for($layout));

        if ($problems !== []) {
            return [null, $problems];
        }

        $bytes = $file->is === LaidOut::WORKBOOK ? null : TemporaryFolder::during(static function (string $folder) use ($file, $said): string {
            LaidOutDocument::write($folder.'/preview', $file, [$said]);

            return (string) file_get_contents($folder.'/preview');
        });
        [$schema, $findings] = LayoutLibrary::held($layout, (string) $bytes);

        return [[
            'text' => $bytes === null ? null : CharacterSet::decode($bytes, $file->characters),
            'rows' => $bytes === null ? $file->rows : null,
            'left_out' => $leftOut,
            'schema' => $layout->kind === LegalFormLayout::XML ? $schema : null,
            'findings' => $findings,
        ], []];
    }
}
