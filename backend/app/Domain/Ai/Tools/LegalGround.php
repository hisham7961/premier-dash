<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Workspace\GroundingGate;
use App\Domain\Legal\Workspace\LegalDisclosure;
use App\Models\Company;
use App\Models\LegalContractText;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalObligation;
use App\Models\LegalRisk;
use App\Models\LegalRuleVersion;
use App\Models\SyncCheckpoint;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What every tool over the legal centre does the same way: whose records, on what rule, cited how.
 *
 * It works nothing out. The figures come from the engine the page reads, and the decision whether a
 * statement may be made from {@see GroundingGate}. What is here is the shape they are handed over in,
 * so that an answer built from three readings discloses the same seven things three times.
 */
final class LegalGround
{
    /** An answer about more than this many legal persons at once is a report, and there is one. */
    public const MOST_ENTITIES = 8;

    /** The page of a record, for a citation somebody can open. */
    private const PAGES = [
        'legal_entity' => LegalEntity::class,
        'legal_obligation' => LegalObligation::class,
        'legal_document' => LegalDocument::class,
        'legal_contract_text' => LegalContractText::class,
        'legal_filing' => LegalFiling::class,
        'legal_risk' => LegalRisk::class,
        'legal_rule_version' => LegalRuleVersion::class,
    ];

    /**
     * One legal person, or several for a reader who may combine them.
     *
     * A page may show everybody's entities side by side, each in a row of its own. An answer is one
     * text over everything that was read for it, so over several of them it is a group answer, and a
     * scope that holds several without anybody having asked for a group is refused here by name. It is
     * not narrowed to the first: that would answer about one and be read as an answer about all.
     *
     * Asked by every tool that reads whatever is in scope. One that reads the law, or one paper, puts
     * nobody together.
     *
     * @throws ToolRefused
     */
    public static function oneOrTogether(): void
    {
        $scope = app(LegalEntityContext::class);
        $reader = $scope->user();

        if (count($scope->ids()) > 1 && $reader?->hasPermission(Permissions::REPORTS_VIEW_COMBINED) !== true) {
            throw ToolRefused::severalEntities($reader);
        }
    }

    /**
     * The legal entities this question is about, at most {@see self::MOST_ENTITIES} of them.
     *
     * @return Collection<int, LegalEntity>
     *
     * @throws ToolRefused
     */
    public static function entities(): Collection
    {
        self::oneOrTogether();
        $ids = app(LegalEntityContext::class)->ids();

        if ($ids === []) {
            throw ToolRefused::badArguments('No legal entity is in scope for this reader, so there are no legal records to read. Say that, and do not answer from memory.');
        }

        return LegalEntity::query()->whereIn('id', $ids)->orderBy('id')->limit(self::MOST_ENTITIES)->get();
    }

    /** How many entities in scope were left out of the answer, which it has to say. */
    public static function leftOut(Collection $entities): int
    {
        return max(0, count(app(LegalEntityContext::class)->ids()) - $entities->count());
    }

    /**
     * A day the question names, refused by name rather than replaced by a default.
     *
     * A model that asked about 2024 and was answered about today was answered about the wrong thing
     * without being told.
     *
     * @param  array<string, mixed>  $arguments
     *
     * @throws ToolRefused
     */
    public static function day(array $arguments, string $key): ?string
    {
        $raw = Argument::text($arguments, $key);

        if ($raw === null) {
            return null;
        }

        $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $raw) : null;

        if (! $day instanceof CarbonImmutable || $day->toDateString() !== $raw) {
            throw ToolRefused::badArguments($key.' must be a day that exists, as YYYY-MM-DD; received: '.$raw.'.');
        }

        return $raw;
    }

    /**
     * Two days the question must name.
     *
     * @param  array<string, mixed>  $arguments
     * @return array{0: string, 1: string}
     *
     * @throws ToolRefused
     */
    public static function period(array $arguments, int $mostDays): array
    {
        $from = self::day($arguments, 'from');
        $to = self::day($arguments, 'to');

        if ($from === null || $to === null) {
            throw ToolRefused::badArguments('`from` and `to` are both needed. Ask the reader which period they mean; none is assumed.');
        }

        if ($to < $from) {
            throw ToolRefused::badArguments('`to` is before `from`.');
        }

        if (CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) >= $mostDays) {
            throw ToolRefused::badArguments('At most '.$mostDays.' days can be read at once.');
        }

        return [$from, $to];
    }

    /**
     * Whether what is said may be stated, over every rule version it rests on.
     *
     * Settled only where every one of them settles it. Refused only where none of them could be
     * relied on. Anything between is a position with a part in it nobody can vouch for, and a reader
     * is told that instead of being shown the best of them.
     *
     * A question about a period can rest on two versions of one rule, and the last day of it belongs to
     * the later one alone. `$days` gives each a day of the period it was read for.
     *
     * @param  iterable<LegalRuleVersion>  $versions
     * @param  array<int, string>  $days  by the version's id, where it is not the day the answer is about
     * @return array{state: string, reason: string, said: array{en: string, ar: string}}
     */
    public static function decide(iterable $versions, string $on, bool $evidenceComplete, ?RulesInForce $rules = null, array $days = []): array
    {
        $rules ??= app(RulesInForce::class);
        $verdicts = [];

        foreach ($versions as $version) {
            $verdicts[] = GroundingGate::decide($version, self::sourcesOf($version), $evidenceComplete, $rules->governs($version, $days[(int) $version->id] ?? $on));
        }

        if ($verdicts === []) {
            return GroundingGate::decide(null, [], $evidenceComplete);
        }

        $of = static fn (string $state): array => array_values(array_filter($verdicts, static fn (array $one): bool => $one['state'] === $state));
        $refused = $of(GroundingGate::REFUSED);
        $uncertain = $of(GroundingGate::UNCERTAIN);

        return match (true) {
            count($refused) === count($verdicts) => $refused[0],
            $refused !== [] => ['state' => GroundingGate::UNCERTAIN] + $refused[0],
            $uncertain !== [] => $uncertain[0],
            default => $verdicts[0],
        };
    }

    /**
     * The rule version behind an answer, with the others it also rests on under `also`.
     *
     * @param  iterable<LegalRuleVersion>  $versions
     * @param  array<int, string>  $days  as for {@see self::decide()}
     * @return array<string, mixed>|null
     */
    public static function sourceVersion(iterable $versions, string $on, ?RulesInForce $rules = null, array $days = []): ?array
    {
        $rules ??= app(RulesInForce::class);
        $told = [];

        foreach ($versions as $version) {
            $day = $days[(int) $version->id] ?? $on;
            $governs = $rules->governs($version, $day);

            $told[(int) $version->id] ??= [
                'rule' => (string) ($version->rule?->key ?? ''),
                'title' => (string) ($version->rule?->title ?? ''),
                'title_ar' => (string) ($version->rule?->title_ar ?? ''),
                'version_id' => (int) $version->id,
                'version_label' => (string) $version->version_label,
                'href' => RecordPage::of(RecordPage::PAGES[LegalRuleVersion::class].$version->id, null),
                // The registry's own word for a version whose replacement is approved and starts later
                // is `superseded`, and it is still the law until then.
                'status' => $governs ? 'in_force' : (string) $version->status,
                'in_force_from' => $version->effective_from?->toDateString(),
                'in_force_to' => $governs ? $rules->governsUntil($version, $day) : $version->effective_to?->toDateString(),
                'sources' => array_map(static fn (int $id): string => 'legal_source_version:'.$id, self::sourcesOf($version)),
            ];
        }

        $first = array_shift($told);

        return $first === null ? null : $first + ($told === [] ? [] : ['also' => array_values($told)]);
    }

    /**
     * Rule versions by their ids, with what a citation needs already read.
     *
     * @param  iterable<int|string|null>  $ids
     * @return Collection<int, LegalRuleVersion>
     */
    public static function versions(iterable $ids): Collection
    {
        $wanted = array_values(array_unique(array_filter(array_map(intval(...), [...$ids]))));

        return $wanted === [] ? new Collection : LegalRuleVersion::query()->with(['rule', 'sourceVersions'])->whereKey($wanted)->orderBy('id')->get();
    }

    /** @return list<int> the versions of the published text this rule version cites */
    public static function sourcesOf(?LegalRuleVersion $version): array
    {
        return $version === null
            ? []
            : $version->loadMissing('sourceVersions')->sourceVersions->map(static fn ($source): int => (int) $source->id)->values()->all();
    }

    /**
     * One citation, made from a record's own number.
     *
     * @return array{kind: string, id: int, label: string, href: ?string, legal_entity_id: ?int}
     */
    public static function cite(string $kind, int $id, string $label, ?int $entityId = null): array
    {
        $page = self::PAGES[$kind] ?? null;

        return [
            'kind' => $kind,
            'id' => $id,
            'label' => $label,
            'href' => $page === null ? null : RecordPage::of(RecordPage::PAGES[$page].$id, $entityId),
            'legal_entity_id' => $entityId,
        ];
    }

    /** @return array{kind: string, id: int, label: string, href: ?string, legal_entity_id: ?int} */
    public static function citeEntity(LegalEntity $entity, bool $arabic): array
    {
        return self::cite('legal_entity', (int) $entity->id, $entity->displayName($arabic ? 'ar' : 'en'), (int) $entity->id);
    }

    /**
     * @param  iterable<LegalRuleVersion>  $versions
     * @return list<array{kind: string, id: int, label: string, href: ?string, legal_entity_id: ?int}>
     */
    public static function citeRules(iterable $versions, bool $arabic): array
    {
        $out = [];

        foreach ($versions as $version) {
            $rule = $version->rule;
            $title = $arabic ? ($rule?->title_ar ?: $rule?->title) : $rule?->title;
            $out[(int) $version->id] ??= self::cite('legal_rule_version', (int) $version->id, trim($title.' ('.$version->version_label.')'));
        }

        return array_values($out);
    }

    /**
     * The entities as the minimiser has to learn them, in every name a payload may carry.
     *
     * The name in the reader's language goes last, because the last one learned is the one put back.
     *
     * @param  iterable<LegalEntity>  $entities
     * @return list<array{kind: string, id: int, name: string}>
     */
    public static function identities(iterable $entities, bool $arabic): array
    {
        $out = [];

        foreach ($entities as $entity) {
            // The reader's own spelling first, so that dropping repeats keeps it; then turned round.
            $names = array_unique(array_filter([
                $entity->displayName($arabic ? 'ar' : 'en'), $entity->displayName($arabic ? 'en' : 'ar'), (string) $entity->name,
            ]));

            foreach (array_reverse($names) as $name) {
                $out[] = ['kind' => 'legal_entity', 'id' => (int) $entity->id, 'name' => $name];
            }
        }

        return $out;
    }

    /**
     * The disclosure of one reading.
     *
     * @param  list<array<string, mixed>>  $evidence
     * @param  iterable<LegalRuleVersion>  $versions
     * @param  array{state: string, reason: string, said: array{en: string, ar: string}}  $grounding
     * @param  array{en: string, ar: string}  $basis
     * @param  list<array{en: string, ar: string}>  $assumptions
     * @param  array{en: string, ar: string}|null  $missing
     * @param  array<int, string>  $days  as for {@see self::decide()}
     */
    public static function disclosure(
        array $evidence,
        iterable $versions,
        array $grounding,
        array $basis,
        string $lawAsOf,
        ?string $dataAsOf,
        array $assumptions = [],
        ?array $missing = null,
        ?RulesInForce $rules = null,
        array $days = [],
    ): LegalDisclosure {
        return new LegalDisclosure(
            evidence: $evidence,
            sourceVersion: self::sourceVersion($versions, $lawAsOf, $rules, $days),
            assumptions: $assumptions,
            applicabilityBasis: $basis,
            freshness: ['law_as_of' => $lawAsOf, 'data_as_of' => $dataAsOf],
            uncertainty: $grounding['said'],
            missingPrerequisite: $missing,
        );
    }

    /**
     * How the grounding is written into a payload.
     *
     * @param  array{state: string, reason: string, said: array{en: string, ar: string}}  $grounding
     * @return array{state: string, reason: string, why: string}
     */
    public static function told(array $grounding, bool $arabic): array
    {
        return ['state' => $grounding['state'], 'reason' => $grounding['reason'], 'why' => $grounding['said'][$arabic ? 'ar' : 'en']];
    }

    /**
     * Why some of these figures are not there, each reason once.
     *
     * @param  iterable<?Metric>  $figures
     * @return array{en: string, ar: string}|null
     */
    public static function whyMissing(iterable $figures, int $most = 3): ?array
    {
        $said = [];

        foreach ($figures as $figure) {
            if (! $figure instanceof Metric || $figure->isAvailable()) {
                continue;
            }

            $told = $figure->jsonSerialize();
            $said[(string) $told['detail']] = (string) $told['detail_ar'];
        }

        if ($said === []) {
            return null;
        }

        $said = array_slice($said, 0, $most, true);

        return ['en' => implode(' ', array_keys($said)), 'ar' => implode(' ', array_values($said))];
    }

    /**
     * The columns of a table, with the entity first where there is more than one.
     *
     * @param  list<array{0: string, 1: string, 2: string, 3: string}>  $columns  key, English, Arabic, kind
     * @return list<array{key: string, label: string, label_ar: string, kind: string}>
     */
    public static function columns(bool $several, array $columns): array
    {
        $all = [...($several ? [['entity', 'Legal entity', 'الكيان القانوني', 'dimension']] : []), ...$columns];

        return array_map(static fn (array $one): array => ['key' => $one[0], 'label' => $one[1], 'label_ar' => $one[2], 'kind' => $one[3]], $all);
    }

    /**
     * When the books of these companies were last read out of Odoo, taking the oldest of the steps the
     * figures rest on, and null where one of them never was.
     *
     * @param  list<int>  $companyIds
     * @param  list<string>  $steps
     */
    public static function booksReadAt(array $companyIds, array $steps = ['invoices', 'invoice_taxes']): ?string
    {
        $accounts = Company::query()->whereKey($companyIds)->distinct()->pluck('odoo_connection_id')->all();
        $read = SyncCheckpoint::query()
            ->whereIn('odoo_connection_id', $accounts)->whereIn('step_key', $steps)
            ->where(static fn (Builder $whose): Builder => $whose->whereNull('company_id')->orWhereIn('company_id', $companyIds))
            ->get(['odoo_connection_id', 'step_key', 'last_success_at']);

        // A step that never ran has no row, and one account's reading says nothing of another's.
        $ran = $read->groupBy('odoo_connection_id')->map->pluck('step_key');
        $missed = array_any($accounts, static fn (?int $account): bool => array_diff($steps, $ran->get($account)?->all() ?? []) !== []);

        return $missed || $read->isEmpty() || $read->contains('last_success_at', null)
            ? null
            : CarbonImmutable::parse($read->min('last_success_at'))->toIso8601String();
    }

    /** What is said where part of the scope was left out of an answer. */
    public static function notAllOf(int $leftOut): ?array
    {
        return $leftOut === 0 ? null : [
            'en' => $leftOut.' more legal entities are in scope and were not read. Name one to read it.',
            'ar' => 'توجد ضمن النطاق كيانات قانونية أخرى لم تُقرأ وعددها '.$leftOut.'. حدِّد أحدها ليُقرأ.',
        ];
    }

    /**
     * Two sentences as one, or whichever there is.
     *
     * @param  array{en: string, ar: string}|null  ...$sentences
     * @return array{en: string, ar: string}|null
     */
    public static function joined(?array ...$sentences): ?array
    {
        $sentences = array_values(array_filter($sentences));

        return $sentences === [] ? null : [
            'en' => implode(' ', array_column($sentences, 'en')),
            'ar' => implode(' ', array_column($sentences, 'ar')),
        ];
    }
}
