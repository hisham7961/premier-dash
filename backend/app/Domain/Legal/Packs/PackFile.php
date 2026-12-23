<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs;

use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\LegalRuleRegistry;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\LegalRuleVersionSource;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * One version of a pack as a file: written out to be read or moved, and read back in as a draft.
 *
 * ```
 * format          "premier-dash.country-pack"
 * format_version  1
 * content_hash    sha256 of `content` with its keys in order
 * content
 *   place     code, level, country_code, name, name_ar
 *   pack      code, topic, title, title_ar, test_only
 *   version   label, summary, summary_ar, published_on, effective_from, effective_to
 *   rules[]   key, kind, title, title_ar, notes, obligation_identity, version_label, effective_from,
 *             effective_to, proposed_by_a_model, confidence, expression, inputs, outcome, cases,
 *             citations[]  name, name_ar, url, document_identifier, version_label, text_digest, article
 * ```
 *
 * A file is somebody else's claim about a law. The hash says it arrived as it was written and says
 * nothing about who wrote it, so everything in it is checked like anything typed by hand, all of it
 * is written or none is, and it arrives as a draft. No approval, no standing and no signature is in
 * the format, and a file that carries one is refused rather than read around.
 */
final readonly class PackFile
{
    public const FORMAT = 'premier-dash.country-pack';

    public const FORMAT_VERSION = 1;

    public const MOST_RULES = 300;

    private const PARTS = [
        'place' => ['code', 'level', 'country_code', 'name', 'name_ar'],
        'pack' => ['code', 'topic', 'title', 'title_ar', 'test_only'],
        'version' => ['label', 'summary', 'summary_ar', 'published_on', 'effective_from', 'effective_to'],
    ];

    private const RULE = [
        'key', 'kind', 'title', 'title_ar', 'notes', 'obligation_identity', 'version_label', 'effective_from',
        'effective_to', 'proposed_by_a_model', 'confidence', 'expression', 'inputs', 'outcome', 'cases', 'citations',
    ];

    private const CITATION = ['name', 'name_ar', 'url', 'document_identifier', 'version_label', 'text_digest', 'article'];

    public function __construct(
        private CountryPackRegistry $packs,
        private LegalRuleRegistry $rules,
    ) {}

    // ------------------------------------------------------------- written out

    /** @return array{format: string, format_version: int, content_hash: string, content: array<string, mixed>} */
    public static function of(CountryPackVersion $version): array
    {
        $pack = $version->pack()->with('jurisdiction')->firstOrFail();
        $content = [
            'place' => $pack->jurisdiction?->only(self::PARTS['place']) ?? [],
            'pack' => [...$pack->only(['code', 'topic', 'title', 'title_ar']), 'test_only' => $pack->isSynthetic()],
            'version' => [
                'label' => $version->version_label,
                'summary' => $version->summary,
                'summary_ar' => $version->summary_ar,
                'published_on' => $version->published_on?->toDateString(),
                'effective_from' => $version->effective_from?->toDateString(),
                'effective_to' => $version->effective_to?->toDateString(),
            ],
            'rules' => LegalRuleVersion::query()
                ->where('country_pack_version_id', $version->id)
                ->with([
                    'citations.sourceVersion:id,legal_source_id,version_label,content_digest',
                    'citations.sourceVersion.source:id,name,name_ar,url,document_identifier',
                ])
                ->orderBy('id')
                ->get()
                // The last one written, where a rule was written twice under one version.
                ->keyBy('legal_rule_id')
                ->map(self::rule(...))
                ->sortBy('key')
                ->values()
                ->all(),
        ];

        return [
            'format' => self::FORMAT,
            'format_version' => self::FORMAT_VERSION,
            'content_hash' => RuleExpression::digest($content),
            'content' => $content,
        ];
    }

    /** @return array<string, mixed> */
    private static function rule(LegalRuleVersion $version): array
    {
        return [
            ...$version->rule()->firstOrFail()->only(['key', 'kind', 'title', 'title_ar', 'notes', 'obligation_identity']),
            'version_label' => $version->version_label,
            'effective_from' => $version->effective_from?->toDateString(),
            'effective_to' => $version->effective_to?->toDateString(),
            'proposed_by_a_model' => $version->isProposal(),
            'confidence' => $version->isProposal() && $version->confidence !== null ? (string) $version->confidence : null,
            'expression' => $version->expression,
            'inputs' => $version->inputs ?? [],
            'outcome' => $version->outcome ?? [],
            'cases' => $version->cases ?? [],
            'citations' => $version->citations
                ->map(static fn (LegalRuleVersionSource $citation): array => [
                    'name' => $citation->sourceVersion?->source?->name,
                    'name_ar' => $citation->sourceVersion?->source?->name_ar,
                    'url' => $citation->sourceVersion?->source?->url,
                    'document_identifier' => $citation->sourceVersion?->source?->document_identifier,
                    'version_label' => $citation->sourceVersion?->version_label,
                    'text_digest' => $citation->sourceVersion?->content_digest,
                    'article' => $citation->article(),
                ])
                ->sortBy(static fn (array $said): string => $said['text_digest'].$said['article'])
                ->values()
                ->all(),
        ];
    }

    // ----------------------------------------------------------------- read in

    /**
     * What the file would write, worked out by writing it and taking it back.
     *
     * @param  array<array-key, mixed>  $file
     * @return array{0: ?array<string, mixed>, 1: list<string>} what it holds, with what is wrong with each rule
     */
    public function preview(array $file, User $by, ?string $as = null): array
    {
        return $this->read($file, $by, $as, false);
    }

    /**
     * Write it, as a draft version with a draft of every rule, or write nothing.
     *
     * @param  array<array-key, mixed>  $file
     * @return array{0: ?array<string, mixed>, 1: list<string>}
     */
    public function import(array $file, User $by, ?string $as = null): array
    {
        return $this->read($file, $by, $as, true);
    }

    /**
     * @param  array<array-key, mixed>  $file
     * @return array{0: ?array<string, mixed>, 1: list<string>}
     */
    private function read(array $file, User $by, ?string $as, bool $keep): array
    {
        $problems = self::problemsWithTheFile($file);

        if ($problems !== []) {
            return [null, $problems];
        }

        /** @var array{place: array<string, mixed>, pack: array<string, mixed>, version: array<string, mixed>, rules: list<array<string, mixed>>} $content */
        $content = $file['content'];
        $place = Jurisdiction::query()->where('code', $content['place']['code'])->first();

        if ($place === null) {
            return [null, ['the_place_is_not_on_record']];
        }

        if ($place->country_code !== $content['place']['country_code'] || $place->level !== $content['place']['level']) {
            // The same code for another kind of place: the rules would be filed under a law nobody
            // wrote them for.
            return [null, ['the_pack_is_of_another_place']];
        }

        DB::beginTransaction();

        try {
            [$read, $problems] = $this->written($content, (string) $file['content_hash'], $place, $by, $as);
            $keep && $problems === [] ? DB::commit() : DB::rollBack();
        } catch (Throwable $failed) {
            DB::rollBack();

            throw $failed;
        }

        return [$read, $problems];
    }

    /**
     * @param  array{place: array<string, mixed>, pack: array<string, mixed>, version: array<string, mixed>, rules: list<array<string, mixed>>}  $content
     * @return array{0: ?array<string, mixed>, 1: list<string>}
     */
    private function written(array $content, string $hash, Jurisdiction $place, User $by, ?string $as): array
    {
        $pack = CountryPack::query()
            ->where('jurisdiction_id', $place->id)
            ->where('topic', $content['pack']['topic'])
            ->where('test_only', $content['pack']['test_only'])
            ->first();
        $isNew = $pack === null;

        if ($pack === null) {
            [$pack, $problems] = $this->packs->createPack([...$content['pack'], 'jurisdiction_id' => $place->id], $by);

            if ($pack === null) {
                return [null, $problems];
            }
        }

        $label = $as ?? (string) $content['version']['label'];
        $there = $pack->versions()->where('version_label', $label)->first();

        if ($there instanceof CountryPackVersion && self::of($there)['content_hash'] === $hash) {
            return [null, ['this_version_is_already_here']];
        }

        $live = $pack->activeVersion();
        [$version, $problems] = $this->packs->recordVersion($pack, [
            ...array_diff_key($content['version'], ['label' => true]),
            'version_label' => $label,
            'supersedes_id' => $live?->id,
        ], $by);

        if ($version === null) {
            return [null, $problems];
        }

        [$wrong, $missing] = $this->rulesWritten($content['rules'], $pack, $version, $place, $by);
        $rows = PackComparison::between($live, $version);

        return [[
            'place' => $place->only(['id', 'code', 'name', 'name_ar']),
            'pack' => [...$pack->only(['id', 'code', 'topic', 'title', 'title_ar']), 'test_only' => $pack->isSynthetic(), 'is_new' => $isNew],
            'version' => ['id' => (int) $version->id, 'version_label' => $version->version_label,
                'effective_from' => $version->effective_from?->toDateString(), 'effective_to' => $version->effective_to?->toDateString()],
            'compared_with' => $live?->only(['id', 'version_label']),
            'content_hash' => $hash,
            'rules' => array_map(static fn (array $row): array => array_diff_key($row, ['version_id' => true, 'was_version_id' => true]), $rows),
            'refused' => $wrong,
            'texts_not_here' => $missing,
            'proposed_by_a_model' => count(array_filter($content['rules'], static fn (array $rule): bool => $rule['proposed_by_a_model'] === true)),
        ], $wrong === [] ? [] : ['a_rule_was_refused']];
    }

    /**
     * Every rule first and every version after, because one rule may be dated by another.
     *
     * @param  list<array<string, mixed>>  $rules
     * @return array{0: list<array{key: string, title: ?string, title_ar: ?string, problems: list<string>}>, 1: list<array<string, mixed>>}
     */
    private function rulesWritten(array $rules, CountryPack $pack, CountryPackVersion $version, Jurisdiction $place, User $by): array
    {
        $wrong = [];
        $missing = [];
        $rows = [];
        $refuse = static function (array $said, array $problems) use (&$wrong): void {
            $wrong[] = [
                'key' => is_string($said['key'] ?? null) ? $said['key'] : '',
                'title' => is_string($said['title'] ?? null) ? $said['title'] : null,
                'title_ar' => is_string($said['title_ar'] ?? null) ? $said['title_ar'] : null,
                'problems' => array_values(array_unique($problems)),
            ];
        };

        foreach ($rules as $index => $said) {
            $rule = LegalRule::query()->where('country_pack_id', $pack->id)->where('key', $said['key'])->first();

            if ($rule !== null && $rule->kind !== $said['kind']) {
                $refuse($said, ['a_rule_of_another_kind_has_this_key']);

                continue;
            }

            if ($rule === null) {
                [$rule, $problems] = $this->rules->createRule($pack, $said, $by);

                if ($rule === null) {
                    $refuse($said, $problems);

                    continue;
                }
            }

            $rows[$index] = $rule;
        }

        // Another rule of the file may speak of a form of company that one of these describes.
        uasort($rows, static fn (LegalRule $one, LegalRule $other): int => ($other->kind === RuleOutcome::ENTITY_FORM) <=> ($one->kind === RuleOutcome::ENTITY_FORM));

        foreach ($rows as $index => $rule) {
            $said = $rules[$index];
            [$known, $unknown] = self::citationsOn($said['citations'], $place);
            $written = [
                ...array_intersect_key($said, array_flip(['expression', 'inputs', 'outcome', 'cases', 'effective_from', 'effective_to'])),
                'version_label' => is_string($said['version_label']) ? LegalRuleRegistry::freeLabel($rule, trim($said['version_label'])) : null,
                'supersedes_id' => $rule->activeVersion()?->id,
                // By name only, so that whoever checks it knows which texts to bring.
                'review_note' => $unknown === [] ? null : implode("\n", array_map(self::named(...), $unknown)),
            ];

            [$row, $problems] = $said['proposed_by_a_model'] === true
                ? $this->rules->propose($rule, $version, $written, $by, is_scalar($said['confidence']) ? (string) $said['confidence'] : null)
                : $this->rules->recordImported($rule, $version, $written, $by);

            if ($row === null) {
                $refuse($said, $problems);

                continue;
            }

            foreach ($known as [$text, $article]) {
                $this->rules->cite($row, $text, $article);
            }

            foreach ($unknown as $text) {
                $missing[] = [...$text, 'rule_key' => $rule->key];
            }
        }

        return [$wrong, $missing];
    }

    /**
     * The texts the file names that are held here, by what they say and not by what they are called.
     *
     * @param  list<array<string, mixed>>  $citations
     * @return array{0: list<array{0: int, 1: ?string}>, 1: list<array<string, mixed>>}
     */
    private static function citationsOn(array $citations, Jurisdiction $place): array
    {
        $known = $unknown = [];

        foreach ($citations as $said) {
            $text = is_string($said['text_digest'])
                ? LegalSourceVersion::query()
                    ->where('content_digest', $said['text_digest'])
                    ->whereHas('source', fn ($source) => $source->where('country_code', $place->country_code))
                    ->orderBy('id')
                    ->first()
                : null;

            if ($text === null) {
                $unknown[] = array_diff_key($said, ['text_digest' => true]);
            } else {
                $known[(int) $text->id] = [(int) $text->id, $said['article']];
            }
        }

        return [array_values($known), $unknown];
    }

    /** @param  array<string, mixed>  $text */
    private static function named(array $text): string
    {
        return implode(', ', array_filter([$text['name'], $text['document_identifier'], $text['version_label'], $text['article']]));
    }

    /**
     * Whether it is a file of this kind, whole, and holding nothing this format has no place for.
     *
     * @param  array<array-key, mixed>  $file
     * @return list<string>
     */
    private static function problemsWithTheFile(array $file): array
    {
        if (($file['format'] ?? null) !== self::FORMAT || ! is_array($file['content'] ?? null)) {
            return ['not_a_pack_file'];
        }

        if (($file['format_version'] ?? null) !== self::FORMAT_VERSION) {
            return ['a_later_format'];
        }

        if (! is_string($file['content_hash'] ?? null) || ! hash_equals($file['content_hash'], RuleExpression::digest($file['content']))) {
            return ['the_file_was_changed'];
        }

        $content = $file['content'];
        $wrong = self::partProblem($content, ['place', 'pack', 'version', 'rules']);

        if ($wrong !== null || ! is_array($content['rules']) || ! array_is_list($content['rules'])) {
            return [$wrong ?? 'not_a_pack_file'];
        }

        foreach (self::PARTS as $part => $fields) {
            $wrong = self::partProblem($content[$part], $fields);

            if ($wrong !== null || ! self::areWords($content[$part], ['test_only'])) {
                return [$wrong ?? 'not_a_pack_file'];
            }
        }

        if (! is_bool($content['pack']['test_only'])) {
            return ['not_a_pack_file'];
        }

        if ($content['rules'] === []) {
            return ['the_file_holds_no_rules'];
        }

        if (count($content['rules']) > self::MOST_RULES) {
            return ['the_file_holds_too_much'];
        }

        foreach ($content['rules'] as $rule) {
            $wrong = self::partProblem($rule, self::RULE);

            if ($wrong !== null
                || ! self::areWords($rule, ['proposed_by_a_model', 'expression', 'inputs', 'outcome', 'cases', 'citations'])
                || ! is_bool($rule['proposed_by_a_model'])
                || ! is_array($rule['expression']) || ! is_array($rule['inputs']) || ! is_array($rule['outcome']) || ! is_array($rule['cases'])
                || ! is_array($rule['citations']) || ! array_is_list($rule['citations'])) {
                return [$wrong ?? 'not_a_pack_file'];
            }

            foreach ($rule['citations'] as $citation) {
                $wrong = self::partProblem($citation, self::CITATION);

                if ($wrong !== null || ! self::areWords($citation, []) || mb_strlen((string) $citation['article']) > 255) {
                    return [$wrong ?? 'not_a_pack_file'];
                }
            }
        }

        $keys = array_column($content['rules'], 'key');

        return count(array_unique($keys)) === count($keys) ? [] : ['two_rules_have_one_key'];
    }

    /**
     * Neither less nor more. A field this format does not have could only be a claim it does not
     * accept: an approval, a standing, a name somebody signed with.
     *
     * @param  list<string>  $fields
     */
    private static function partProblem(mixed $part, array $fields): ?string
    {
        return match (true) {
            ! is_array($part) => 'not_a_pack_file',
            array_diff(array_keys($part), $fields) !== [] => 'the_file_says_more_than_it_may',
            count($part) !== count($fields) => 'not_a_pack_file',
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $part
     * @param  list<string>  $but
     */
    private static function areWords(array $part, array $but): bool
    {
        foreach ($part as $field => $value) {
            if (! in_array($field, $but, true) && $value !== null && ! is_string($value)) {
                return false;
            }
        }

        return true;
    }
}
