<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Access\AuditLogger;
use App\Models\LegalTaxonomy;
use App\Models\LegalTaxonomyFile;
use App\Models\LegalTaxonomyMapping;
use App\Models\User;

/**
 * The files of a taxonomy, and what each figure here is called in it.
 */
final class TaxonomyLibrary
{
    public const FILE_ADDED = 'legal.taxonomy_file_added';

    public const FILE_REMOVED = 'legal.taxonomy_file_removed';

    public const MAPPED = 'legal.taxonomy_figure_mapped';

    public const UNMAPPED = 'legal.taxonomy_figure_unmapped';

    /** Of all the files together. A taxonomy is read whole, in memory. */
    private const MOST_BYTES = 24 * 1024 * 1024;

    public function __construct(
        private readonly FilingFigures $figures,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /**
     * Put a file on record as it was published. A second file at the same path replaces the first.
     *
     * @return array{0: ?LegalTaxonomyFile, 1: list<string>}
     */
    public function addFile(LegalTaxonomy $taxonomy, string $path, string $contents, User $by): array
    {
        $path = ltrim(str_replace('\\', '/', trim($path)), '/');
        $document = TaxonomyReader::parse($contents);
        $role = $document === null ? null : TaxonomyReader::roleOf($document);
        $others = (int) LegalTaxonomyFile::query()
            ->where('taxonomy_id', '=', $taxonomy->id)->where('path', '<>', $path)
            ->get(['id', 'contents'])->sum(static fn (LegalTaxonomyFile $file): int => strlen((string) $file->contents));

        $problems = array_values(array_filter([
            ...PublishedLibrary::problemsChanging($taxonomy),
            preg_match('~^[\w./-]{1,200}$~', $path) !== 1 || str_contains($path, '..') ? 'file_path_not_readable' : null,
            $document === null ? 'file_not_xml' : ($role === null ? 'file_not_of_a_taxonomy' : null),
            $others + strlen($contents) > self::MOST_BYTES ? 'taxonomy_too_large' : null,
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        $file = LegalTaxonomyFile::query()->updateOrCreate(
            ['taxonomy_id' => $taxonomy->id, 'path' => $path],
            ['role' => $role, 'contents' => $contents, 'sha256' => hash('sha256', $contents)],
        );

        $taxonomy->writtenBy($by)->save();
        $this->audit->log(self::FILE_ADDED, $taxonomy, ['file_id' => (int) $file->id, 'path' => $path, 'role' => $role], actor: $by);

        return [$file, []];
    }

    /** @return list<string> */
    public function removeFile(LegalTaxonomyFile $file, LegalTaxonomy $taxonomy, User $by): array
    {
        $problems = PublishedLibrary::problemsChanging($taxonomy);

        if ($problems === []) {
            $taxonomy->writtenBy($by)->save();
            $this->audit->log(self::FILE_REMOVED, $taxonomy, ['path' => $file->path], actor: $by);
            $file->delete();
        }

        return $problems;
    }

    /**
     * Say what one figure is called in this version, and in no other.
     *
     * @param  array{figure: string, concept_namespace: string, concept_name: string, decimals?: ?string, sign?: int, entity_scheme: string, entity_identifier: string}  $input
     * @return array{0: ?LegalTaxonomyMapping, 1: list<string>}
     */
    public function map(LegalTaxonomy $taxonomy, array $input, User $by): array
    {
        $concept = TaxonomyReader::of($taxonomy)->concept($input['concept_namespace'], $input['concept_name']);
        $money = array_key_exists($input['figure'], $this->figures->catalogue());
        $decimals = isset($input['decimals']) && trim((string) $input['decimals']) !== '' ? trim((string) $input['decimals']) : null;
        $numeric = $concept !== null && $concept->unit() !== LegalTaxonomyMapping::NONE;

        $problems = array_values(array_filter([
            ...PublishedLibrary::problemsChanging($taxonomy),
            $money || self::isText($input['figure']) ? null : 'figure_unknown:'.$input['figure'],
            $concept === null ? 'concept_unknown:'.$input['concept_name'] : null,
            $concept?->abstract === true ? 'concept_is_a_heading:'.$concept->name : null,
            // An amount under a name for text would be printed as words, and the other way round.
            $concept !== null && $money !== ($concept->holds === TaxonomyConcept::MONETARY) ? 'concept_of_another_kind:'.$concept->name : null,
            $numeric && ($decimals === null || preg_match('/^(INF|-?\d{1,2})$/', $decimals) !== 1) ? 'decimals_not_stated' : null,
            FilingFacts::has(self::factNamed((string) $input['entity_identifier'])) ? null : 'identifier_unknown',
            filter_var($input['entity_scheme'], FILTER_VALIDATE_URL) === false ? 'scheme_not_an_address' : null,
        ]));

        if ($problems !== [] || $concept === null) {
            return [null, $problems];
        }

        $mapping = LegalTaxonomyMapping::query()->updateOrCreate(
            ['taxonomy_id' => $taxonomy->id, 'figure' => $input['figure']],
            [
                'concept_namespace' => $concept->namespace,
                'concept_name' => $concept->name,
                'period_type' => $concept->periodType,
                'unit' => $concept->unit(),
                'decimals' => $numeric ? $decimals : null,
                'sign' => ($input['sign'] ?? 1) === -1 ? -1 : 1,
                'entity_scheme' => $input['entity_scheme'],
                'entity_identifier' => $input['entity_identifier'],
                'created_by' => $by->id,
            ],
        );

        $taxonomy->writtenBy($by)->save();
        $this->audit->log(self::MAPPED, $taxonomy, ['figure' => $mapping->figure, 'concept' => $mapping->concept_name], actor: $by);

        return [$mapping, []];
    }

    /** @return list<string> */
    public function unmap(LegalTaxonomyMapping $mapping, LegalTaxonomy $taxonomy, User $by): array
    {
        $problems = PublishedLibrary::problemsChanging($taxonomy);

        if ($problems === []) {
            $taxonomy->writtenBy($by)->save();
            $this->audit->log(self::UNMAPPED, $taxonomy, ['figure' => $mapping->figure], actor: $by);
            $mapping->delete();
        }

        return $problems;
    }

    /** @return list<string> */
    public static function problemsAdopting(LegalTaxonomy $taxonomy): array
    {
        $files = $taxonomy->files()->get();
        $entry = basename((string) parse_url((string) $taxonomy->entry_point, PHP_URL_PATH));
        $found = $files->contains(static fn (LegalTaxonomyFile $file): bool => $file->role === LegalTaxonomyFile::SCHEMA && basename((string) $file->path) === $entry);
        $mappings = $taxonomy->mappings()->get();
        $read = $mappings->isEmpty() ? null : TaxonomyReader::of($taxonomy);

        return [
            ...($found ? [] : ['no_schema']),
            ...($mappings->isEmpty() ? ['no_mappings'] : []),
            // A schema can be replaced after a figure was mapped to something in the old one.
            ...$mappings
                ->filter(static fn (LegalTaxonomyMapping $mapping): bool => ! self::stillFits($mapping, $read?->concept((string) $mapping->concept_namespace, (string) $mapping->concept_name)))
                ->map(static fn (LegalTaxonomyMapping $mapping): string => 'concept_unknown:'.$mapping->concept_name)
                ->values()->all(),
        ];
    }

    /** The name a filing's facts know this identifier by. */
    public static function factNamed(string $identifier): string
    {
        return in_array($identifier, ['registration_number', 'tax_identification_number'], true) ? 'entity.'.$identifier : 'registration.'.$identifier;
    }

    /** What is written as words: a fact about the entity or the period, or what somebody typed. */
    private static function isText(string $figure): bool
    {
        return FilingFacts::has($figure) || preg_match('/^answer\.[A-Za-z0-9][A-Za-z0-9._-]{0,63}$/', $figure) === 1;
    }

    private static function stillFits(LegalTaxonomyMapping $mapping, ?TaxonomyConcept $concept): bool
    {
        return $concept !== null && ! $concept->abstract
            && $concept->periodType === $mapping->period_type && $concept->unit() === $mapping->unit;
    }
}
