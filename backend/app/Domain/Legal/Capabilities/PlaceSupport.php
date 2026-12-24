<?php

declare(strict_types=1);

namespace App\Domain\Legal\Capabilities;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\Monitoring\SourceCoverage;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalFiling;
use App\Models\LegalFilingArtifact;
use App\Models\LegalFilingSubmission;
use App\Models\LegalFormDefinition;
use App\Models\LegalFormLayout;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceVersion;
use App\Models\LegalTaxonomy;
use Illuminate\Database\Eloquent\Builder;

/**
 * How far a place is supported, in one of five words and never in more than the record earns.
 *
 * The word is worked out each time from what is on record and is kept nowhere, so nobody can write
 * one down. A page about a place says nothing about its law: with nothing on record the word is that
 * nothing is held, and with invented rules it is that the software was tried. The highest needs all
 * three of a qualified signature that still covers the file, an approved rule that is really in
 * force, and a filing the authority there accepted with its own paper on record. The filing is
 * looked for among those the reader can open, because that somebody filed there is their record. One
 * that was made on an invented form or in an invented taxonomy counts for nothing here, whoever
 * wrote down that it was accepted.
 */
final readonly class PlaceSupport
{
    public const NOTHING_HELD = 'nothing_held';

    public const SOFTWARE_TESTED = 'software_tested';

    public const TEXTS_HELD = 'texts_held';

    public const RULES_APPROVED = 'rules_approved';

    public const CERTIFIED = 'certified';

    /** @var list<string> The lowest first. */
    public const LEVELS = [self::NOTHING_HELD, self::SOFTWARE_TESTED, self::TEXTS_HELD, self::RULES_APPROVED, self::CERTIFIED];

    /** How far a form or a taxonomy of an authority is known to be right, the lowest first. Only the last is verified. */
    private const NONE = 'none';

    private const INVENTED = 'invented';

    private const DESCRIBED = 'described';

    private const PROVEN = 'proven';

    public function __construct(private RulesInForce $rules, private SourceCoverage $coverage) {}

    /**
     * Every place on record with its word, and what earned it.
     *
     * @return array<int, array{level: string, rule_versions: list<int>, accepted_filings: int, signed: bool}>
     */
    public function ofAll(): array
    {
        $packs = CountryPack::query()->whereHas('versions')->get(['jurisdiction_id', 'test_only']);
        $real = $packs->where('test_only', false)->pluck('jurisdiction_id')->map(intval(...))->unique()->all();
        // Tried is said of invented rules. A subject opened for real and still empty was not tried.
        $tried = $packs->where('test_only', true)->pluck('jurisdiction_id')->map(intval(...))->unique()->all();
        $texts = LegalSourceVersion::query()->where('status', LegalSourceVersion::ACCEPTED)
            ->join('legal_sources', 'legal_sources.id', '=', 'legal_source_versions.legal_source_id')
            ->distinct()->pluck('legal_sources.jurisdiction_id')->map(intval(...))->all();
        $accepted = $this->acceptedFilings();
        $found = [];

        foreach (Jurisdiction::query()->orderBy('id')->get() as $place) {
            $id = (int) $place->id;
            $rules = in_array($id, $real, true) ? $this->rulesOf($place) : [];
            $filings = $accepted[$id] ?? 0;
            $signed = $rules !== [] && ($this->coverage->certificationOf($place)['state'] ?? null) === SourceCoverage::CERTIFIED;

            $found[$id] = [
                'level' => self::levelFor($rules !== [], $signed, $filings > 0, in_array($id, $texts, true), in_array($id, $tried, true)),
                'rule_versions' => $rules,
                'accepted_filings' => $filings,
                'signed' => $signed,
            ];
        }

        return $found;
    }

    /** The one place a word is chosen. Whatever is missing, the word is the lower one. */
    public static function levelFor(bool $rulesInForce, bool $signed, bool $filingAccepted, bool $textsHeld, bool $tried): string
    {
        return match (true) {
            $rulesInForce && $signed && $filingAccepted => self::CERTIFIED,
            $rulesInForce => self::RULES_APPROVED,
            $textsHeld => self::TEXTS_HELD,
            $tried => self::SOFTWARE_TESTED,
            default => self::NOTHING_HELD,
        };
    }

    /** @return array{code: string, en: string, ar: string, means: array{en: string, ar: string}} */
    public static function worded(string $level): array
    {
        $say = static fn (string $what, string $language): string => (string) __('legal_modules.support.'.$level.'.'.$what, locale: $language);

        return [
            'code' => $level, 'en' => $say('name', 'en'), 'ar' => $say('name', 'ar'),
            'means' => ['en' => $say('means', 'en'), 'ar' => $say('means', 'ar')],
        ];
    }

    /**
     * Whether what is filed with the authorities of a place was ever taken by one of them.
     *
     * Said apart from the word for its law, and forms apart from taxonomies: a form that was accepted
     * says nothing about a document written for a program to read. An approval here verifies neither.
     *
     * @return array{forms: array{code: string, verified: bool, en: string, ar: string}, taxonomies: array{code: string, verified: bool, en: string, ar: string}}
     */
    public static function published(int $jurisdictionId): array
    {
        $said = static function (string $kind, string $model) use ($jurisdictionId): array {
            $versions = $model::query()->approved()->where('jurisdiction_id', '=', $jurisdictionId)->get(['id', 'test_only', 'proven_on']);
            $own = $versions->reject(static fn (LegalFormDefinition|LegalTaxonomy $version): bool => $version->isInvented());
            $code = match (true) {
                $own->contains(static fn (LegalFormDefinition|LegalTaxonomy $version): bool => $version->proven_on !== null) => self::PROVEN,
                $own->isNotEmpty() => self::DESCRIBED,
                $versions->isNotEmpty() => self::INVENTED,
                default => self::NONE,
            };

            return [
                'code' => $code,
                'verified' => $code === self::PROVEN,
                'en' => (string) __("legal_modules.published.{$kind}.{$code}", locale: 'en'),
                'ar' => (string) __("legal_modules.published.{$kind}.{$code}", locale: 'ar'),
            ];
        };

        return ['forms' => $said('forms', LegalFormDefinition::class), 'taxonomies' => $said('taxonomies', LegalTaxonomy::class)];
    }

    /** @return list<int> the approved rule versions that govern today, from packs that are not invented */
    private function rulesOf(Jurisdiction $place): array
    {
        $settled = $this->rules->governingOn((int) $place->id, (new EntityClock)->todayWhere(null, $place)->toDateString(), RuleOutcome::KINDS);

        return array_values(array_map(
            static fn (array $pair): int => (int) $pair[1]->id,
            array_filter($settled['governing'], static fn (array $pair): bool => self::isReal($pair[1])),
        ));
    }

    private static function isReal(LegalRuleVersion $version): bool
    {
        return $version->packVersion?->pack?->test_only === false;
    }

    /**
     * Filings an authority said yes to in writing, by place. What a person only wrote down counts
     * for nothing here, and neither does what was made on something invented.
     *
     * @return array<int, int>
     */
    private function acceptedFilings(): array
    {
        return LegalFiling::query()
            ->whereIn('id', LegalFilingSubmission::query()
                ->where('outcome', LegalFilingSubmission::ACCEPTED)
                ->where('outcome_source', LegalFilingSubmission::EVIDENCE)
                ->whereNotIn('artifact_id', LegalFilingArtifact::query()
                    ->whereIn('taxonomy_id', LegalTaxonomy::query()->where('test_only', '=', true)->select('id'))
                    ->orWhereIn('layout_id', LegalFormLayout::query()->where('test_only', '=', true)->select('id'))
                    ->select('id'))
                ->select('legal_filing_id'))
            ->where(static fn (Builder $filing): Builder => $filing
                ->whereNull('form_definition_id')
                ->orWhereIn('form_definition_id', LegalFormDefinition::query()->real()->select('id')))
            ->whereNotNull('jurisdiction_id')
            ->groupBy('jurisdiction_id')
            ->selectRaw('jurisdiction_id, count(*) as filings')
            ->pluck('filings', 'jurisdiction_id')
            ->map(intval(...))
            ->all();
    }
}
