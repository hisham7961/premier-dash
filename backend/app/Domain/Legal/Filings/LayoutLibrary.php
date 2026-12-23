<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Access\AuditLogger;
use App\Models\LegalFormDefinition;
use App\Models\LegalFormLayout;
use App\Models\LegalFormLayoutFile;
use App\Models\User;

/**
 * The schema of an authority's layout, and what a layout needs before it is taken into use.
 */
final class LayoutLibrary
{
    public const FILE_ADDED = 'legal.filing_layout_file_added';

    public const FILE_REMOVED = 'legal.filing_layout_file_removed';

    /** Of all the files together. They are read whole, in memory, each time a file is held against them. */
    private const MOST_BYTES = 8 * 1024 * 1024;

    public function __construct(private readonly AuditLogger $audit = new AuditLogger) {}

    /**
     * Put a file on record as it was published. A second file at the same path replaces the first.
     *
     * @return array{0: ?LegalFormLayoutFile, 1: list<string>}
     */
    public function addFile(LegalFormLayout $layout, string $path, string $contents, User $by): array
    {
        $path = ltrim(str_replace('\\', '/', trim($path)), '/');
        $document = TaxonomyReader::parse($contents);
        $others = (int) LegalFormLayoutFile::query()
            ->where('layout_id', '=', $layout->id)->where('path', '<>', $path)
            ->get(['id', 'contents'])->sum(static fn (LegalFormLayoutFile $file): int => strlen((string) $file->contents));

        $problems = array_values(array_filter([
            ...PublishedLibrary::problemsChanging($layout),
            $layout->kind === LegalFormLayout::XML ? null : 'schema_is_for_xml',
            preg_match('~^[\w./-]{1,200}$~', $path) !== 1 || str_contains($path, '..') ? 'file_path_not_readable' : null,
            $document === null ? 'file_not_xml' : (LayoutSchema::isOne($document) ? null : 'file_not_a_schema'),
            $others + strlen($contents) > self::MOST_BYTES ? 'schema_too_large' : null,
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        $file = LegalFormLayoutFile::query()->updateOrCreate(
            ['layout_id' => $layout->id, 'path' => $path],
            ['contents' => $contents, 'sha256' => hash('sha256', $contents)],
        );

        $layout->writtenBy($by)->save();
        $this->audit->log(self::FILE_ADDED, $layout, ['file_id' => (int) $file->id, 'path' => $path], actor: $by);

        return [$file, []];
    }

    /** @return list<string> */
    public function removeFile(LegalFormLayoutFile $file, LegalFormLayout $layout, User $by): array
    {
        $problems = PublishedLibrary::problemsChanging($layout);

        if ($problems === []) {
            $layout->writtenBy($by)->save();
            $this->audit->log(self::FILE_REMOVED, $layout, ['path' => $file->path], actor: $by);
            $file->delete();
        }

        return $problems;
    }

    /** @return list<string> */
    public static function problemsAdopting(LegalFormLayout $layout): array
    {
        $form = $layout->form;
        $rules = LayoutRules::of($layout);
        // The form can change for as long as it is a draft, and take a field out from under a place.
        $wrong = $rules->problems();

        return [
            ...match ($form->status) {
                LegalFormDefinition::APPROVED => [],
                LegalFormDefinition::RETIRED => ['form_retired'],
                default => ['form_not_approved'],
            },
            ...$wrong,
            ...$rules->missing(),
            ...($wrong === [] && $rules->places !== [] ? LayoutSchema::of($layout)?->problems(...self::root($rules)) ?? [] : []),
        ];
    }

    /**
     * A written file beside the schema on record for its layout: whether it could be held against one, and
     * where it departs from it.
     *
     * @return array{0: string, 1: list<array{rule: string, message: string, message_ar: string}>}
     */
    public static function held(LegalFormLayout $layout, string $bytes): array
    {
        $schema = LayoutSchema::of($layout);
        $found = $schema?->findings($bytes, ...self::root(LayoutRules::of($layout)));

        return match (true) {
            $schema === null => [FilingChecks::NO_SCHEMA, []],
            $found === null => [FilingChecks::SCHEMA_NOT_USABLE, []],
            default => [FilingChecks::HELD, $found],
        };
    }

    /** The namespace the element is in that an XML file begins with, and its name. @return array{0: string, 1: string} */
    private static function root(LayoutRules $rules): array
    {
        $root = $rules->placesIn(null)[0] ?? null;
        $address = array_column($rules->settings->namespaces, 'address', 'prefix')[$root?->prefix ?? ''] ?? '';

        return [$address, (string) $root?->name];
    }
}
