<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Access\AuditLogger;
use App\Models\LegalTaxonomy;
use App\Models\LegalTaxonomyFile;
use App\Models\LegalTaxonomyMapping;
use App\Models\User;
use Illuminate\Support\Facades\DB;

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
     * The concepts something can be reported under and, where a figure is named, that take what it is.
     *
     * @return list<TaxonomyConcept>
     */
    public function concepts(LegalTaxonomy $taxonomy, ?string $figure = null): array
    {
        $asked = $figure === null ? null : $this->asked($figure, $taxonomy);

        return array_values(array_filter(
            TaxonomyReader::of($taxonomy)->concepts,
            static fn (TaxonomyConcept $concept): bool => ! $concept->abstract && ($asked === null || self::unfit($asked, $concept) === []),
        ));
    }

    /**
     * What one concept can be broken down by, and into which members. Null where the files declare no such concept.
     *
     * @return list<array{namespace: string, name: string, needed: bool, typed: bool, default: ?array{namespace: string, name: string}, members: list<array{namespace: string, name: string}>}>|null
     */
    public static function breakdown(LegalTaxonomy $taxonomy, string $namespace, string $name): ?array
    {
        $read = TaxonomyReader::of($taxonomy);

        if ($read->concept($namespace, $name) === null) {
            return null;
        }

        $axes = $read->dimensions()->axesOf(TaxonomyConcept::key($namespace, $name));

        return array_map(static fn (string $axis, array $said): array => [
            ...TaxonomyConcept::named($axis),
            'needed' => $said['needed'],
            'typed' => $said['typed'],
            'default' => $said['default'] === null ? null : TaxonomyConcept::named($said['default']),
            // What is meant where nothing is said is not said, so it is not among those to choose.
            'members' => array_map(TaxonomyConcept::named(...), array_values(array_diff($said['members'], [(string) $said['default']]))),
        ], array_keys($axes), array_values($axes));
    }

    /**
     * Say what one figure is called in this version, and in no other.
     *
     * A figure can have a name for each part of a breakdown. Said again for the same part, the new name
     * takes the place of the old one, and so it does of `$earlier`, whichever part that was for.
     *
     * @param  array{figure: string, concept_namespace: string, concept_name: string, decimals?: ?string, sign?: int, entity_scheme: string, entity_identifier: string, members?: list<array{axis_namespace: string, axis_name: string, member_namespace: string, member_name: string}>}  $input
     * @return array{0: ?LegalTaxonomyMapping, 1: list<string>}
     */
    public function map(LegalTaxonomy $taxonomy, array $input, User $by, ?LegalTaxonomyMapping $earlier = null): array
    {
        $read = TaxonomyReader::of($taxonomy);
        $concept = $read->concept($input['concept_namespace'], $input['concept_name']);
        $asked = $this->asked($input['figure'], $taxonomy);
        $decimals = isset($input['decimals']) && trim((string) $input['decimals']) !== '' ? trim((string) $input['decimals']) : null;
        $numeric = $concept !== null && $concept->unit() !== LegalTaxonomyMapping::NONE;
        [$members, $wrong] = $concept === null ? [[], []] : self::placed($read, $concept, $input['members'] ?? []);

        $problems = array_values(array_filter([
            ...PublishedLibrary::problemsChanging($taxonomy),
            $asked === null ? 'figure_unknown:'.$input['figure'] : null,
            $concept === null ? 'concept_unknown:'.$input['concept_name'] : null,
            $concept?->abstract === true ? 'concept_is_a_heading:'.$concept->name : null,
            ...($asked === null || $concept === null ? [] : self::unfit($asked, $concept)),
            ...$wrong,
            $numeric && ($decimals === null || preg_match('/^(INF|-?\d{1,2})$/', $decimals) !== 1) ? 'decimals_not_stated' : null,
            FilingFacts::has(self::factNamed((string) $input['entity_identifier'])) ? null : 'identifier_unknown',
            filter_var($input['entity_scheme'], FILTER_VALIDATE_URL) === false ? 'scheme_not_an_address' : null,
        ]));

        if ($problems !== [] || $concept === null) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($taxonomy, $input, $by, $earlier, $concept, $members, $numeric, $decimals): array {
            $mapping = LegalTaxonomyMapping::query()->updateOrCreate(
                ['taxonomy_id' => $taxonomy->id, 'figure' => $input['figure'], 'members_digest' => LegalTaxonomyMapping::digestOf($members)],
                [
                    'members' => $members,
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

            if ($earlier !== null && ! $earlier->is($mapping)) {
                $earlier->delete();
            }

            $taxonomy->writtenBy($by)->save();
            $this->audit->log(self::MAPPED, $taxonomy, [
                'figure' => $mapping->figure, 'concept' => $mapping->concept_name, 'members' => array_column($members, 'member_name'),
            ], actor: $by);

            return [$mapping, []];
        });
    }

    /** @return list<string> */
    public function unmap(LegalTaxonomyMapping $mapping, LegalTaxonomy $taxonomy, User $by): array
    {
        $problems = PublishedLibrary::problemsChanging($taxonomy);

        if ($problems === []) {
            $taxonomy->writtenBy($by)->save();
            $this->audit->log(self::UNMAPPED, $taxonomy, ['figure' => $mapping->figure, 'members' => array_column($mapping->members, 'member_name')], actor: $by);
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
            // A file can be replaced after a figure was mapped to something in the old one.
            ...($read === null ? [] : $mappings->flatMap(static fn (LegalTaxonomyMapping $mapping): array => self::noLonger($mapping, $read))->unique()->values()->all()),
        ];
    }

    /** The name a filing's facts know this identifier by. */
    public static function factNamed(string $identifier): string
    {
        return in_array($identifier, ['registration_number', 'tax_identification_number'], true) ? 'entity.'.$identifier : 'registration.'.$identifier;
    }

    /**
     * What goes under this name: an amount, a number, words or a day, and whether it is of one day or of
     * a period where that is known. Null where nothing here goes by it.
     *
     * @return array{type: string, period_type: ?string}|null
     */
    private function asked(string $figure, LegalTaxonomy $taxonomy): ?array
    {
        $worked = $this->figures->catalogue()[$figure] ?? null;

        return match (true) {
            $worked !== null => ['type' => FormField::MONEY, 'period_type' => $worked['period_type'] ?? null],
            FilingFacts::has($figure) => ['type' => FilingFacts::typeOf($figure), 'period_type' => null],
            // As the authority's forms ask for it. One no form asks for yet is taken as words.
            TypedAnswers::isOne($figure) => [
                'type' => TypedAnswers::askedBy((int) $taxonomy->authority_id)[$figure]['type'] ?? FormField::TEXT, 'period_type' => null,
            ],
            default => null,
        };
    }

    /**
     * An amount under a name for text would be printed as words, and the other way round.
     *
     * @param  array{type: string, period_type: ?string}  $asked
     * @return list<string>
     */
    private static function unfit(array $asked, TaxonomyConcept $concept): array
    {
        $takes = match ($asked['type']) {
            FormField::MONEY => [TaxonomyConcept::MONETARY],
            FormField::NUMBER => [TaxonomyConcept::NUMERIC, TaxonomyConcept::TEXT],
            FormField::DATE => [TaxonomyConcept::DATE, TaxonomyConcept::TEXT],
            default => [TaxonomyConcept::TEXT, TaxonomyConcept::NUMERIC, TaxonomyConcept::DATE],
        };

        if (! in_array($concept->holds, $takes, true)) {
            return ['concept_of_another_kind:'.$concept->name];
        }

        return match (true) {
            $asked['period_type'] === null, $asked['period_type'] === $concept->periodType => [],
            $concept->periodType === LegalTaxonomyMapping::INSTANT => ['concept_for_a_day:'.$concept->name],
            default => ['concept_for_a_period:'.$concept->name],
        };
    }

    /**
     * The members a figure is to be reported for, each with its place in a context as the taxonomy asks.
     *
     * @param  list<array{axis_namespace: string, axis_name: string, member_namespace: string, member_name: string}>  $given
     * @return array{0: list<array{axis_namespace: string, axis_name: string, member_namespace: string, member_name: string, container: string}>, 1: list<string>}
     */
    private static function placed(TaxonomyReader $taxonomy, TaxonomyConcept $concept, array $given): array
    {
        $named = [];
        $twice = [];

        foreach ($given as $one) {
            $axis = TaxonomyConcept::key($one['axis_namespace'], $one['axis_name']);
            $twice = isset($named[$axis]) ? [...$twice, 'axis_named_twice:'.$one['axis_name']] : $twice;
            $named[$axis] = TaxonomyConcept::key($one['member_namespace'], $one['member_name']);
        }

        [$wrong, $places] = $twice !== [] ? [$twice, []] : $taxonomy->dimensions()->fit(TaxonomyConcept::key($concept->namespace, $concept->name), $named);

        if ($wrong !== []) {
            return [[], $wrong];
        }

        return [array_map(static fn (array $one): array => [
            'axis_namespace' => $one['axis_namespace'], 'axis_name' => $one['axis_name'],
            'member_namespace' => $one['member_namespace'], 'member_name' => $one['member_name'],
            'container' => $places[TaxonomyConcept::key($one['axis_namespace'], $one['axis_name'])],
        ], $given), []];
    }

    /** @return list<string> why a name that was chosen is no longer one the files have */
    private static function noLonger(LegalTaxonomyMapping $mapping, TaxonomyReader $taxonomy): array
    {
        $concept = $taxonomy->concept((string) $mapping->concept_namespace, (string) $mapping->concept_name);

        if ($concept === null || $concept->abstract || $concept->periodType !== $mapping->period_type || $concept->unit() !== $mapping->unit) {
            return ['concept_unknown:'.$mapping->concept_name];
        }

        return self::placed($taxonomy, $concept, $mapping->members)[1];
    }
}
