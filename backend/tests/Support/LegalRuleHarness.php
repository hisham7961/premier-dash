<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\LegalRuleRegistry;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Packs\PackDryRuns;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Approval;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalObligation;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use App\Models\LegalSourceVersion;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;

/**
 * The fixtures a test of the obligation engine needs, in one place.
 *
 * Building an *active* rule is not a one-liner and is not meant to be: a version is active only
 * once a person approved it and it cites an accepted text, a pack version only once it has been
 * published the same way, and an entity only reachable once somebody was granted it. Two tests of
 * §15's merge machinery need all of that, and a second copy of it would drift — the way that shows
 * is one suite proving a rule is in force while the other proves the same thing about a draft.
 *
 * Extracted from `ObligationEngineTest`, which had it first; nothing here is new, and the methods
 * keep the names and the reasoning they had there.
 */
trait LegalRuleHarness
{
    /** Cached so a test's fixtures all hang off one curator, one approver and one entity. */
    private ?User $curator = null;

    private ?User $approver = null;

    private ?User $manager = null;

    private ?LegalEntity $entity = null;

    private function engine(): ObligationEngine
    {
        return app(ObligationEngine::class);
    }

    private function asOf(): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-12-20');
    }

    /** @return Builder<LegalObligation> */
    private function obligations(): Builder
    {
        return LegalObligation::query()->withoutLegalEntityScope()
            ->where('legal_entity_id', $this->entity()->id);
    }

    private function only(): LegalObligation
    {
        $obligations = $this->obligations()->get();

        self::assertCount(1, $obligations, 'expected exactly one obligation for this entity');

        /** @var LegalObligation $obligation */
        $obligation = $obligations->first();

        return $obligation;
    }

    /**
     * The database's refusal of a statement, as a message, or null if it was accepted.
     *
     * Each attempt is wrapped in a savepoint. PostgreSQL aborts the whole transaction at the first
     * refused statement, and `RefreshDatabase` has one open, so without this the next query in the
     * test fails with `25P02` instead of running.
     */
    private function refused(callable $attempt): ?string
    {
        DB::beginTransaction();

        try {
            $attempt();
            DB::rollBack();

            return null;
        } catch (\Throwable $e) {
            DB::rollBack();

            return $e->getMessage();
        }
    }

    /** @param  array<string, mixed>  $value */
    private function fact(
        string $key,
        array $value,
        string $from = '2026-01-01',
        string $provenance = LegalFactKey::OBSERVED,
    ): LegalEntityFact {
        $entity = $this->entity();

        // `legal_entity_facts_verified_is_attributed` refuses a verified fact that names nobody:
        // "somebody checked this" with no somebody is the claim §7's provenance exists to stop.
        $attribution = $provenance === LegalFactKey::VERIFIED
            ? ['verified_by' => $this->curator()->id, 'verified_at' => now()]
            : [];

        /** @var LegalEntityFact $fact */
        $fact = LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'fact_key' => $key,
            'value' => $value,
            'provenance' => $provenance,
            'effective_from' => $from,
            'recorded_at' => now(),
            ...$attribution,
        ]);

        return $fact;
    }

    /**
     * The inputs an expression needs declared, by the names these tests use.
     *
     * `RuleInputs` refuses an input the expression never references and `recordVersion` refuses an
     * expression that reads an input nothing declares, so the two have to agree. Derived from the
     * expression rather than passed in, because a test that had to restate its own inputs would
     * eventually restate them wrongly and fail for a reason that had nothing to do with its point.
     *
     * @param  array<string, mixed>  $expression
     * @return array<string, array<string, mixed>>
     */
    private static function inputsFor(array $expression): array
    {
        $json = json_encode($expression) ?: '';

        $known = [
            'staff' => [
                'type' => RuleInputs::INTEGER,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::EMPLOYEE_COUNT,
                'label' => 'Staff',
                'label_ar' => 'الموظفون',
            ],
            // §15's activity question. Read through `code` rather than `label`, the same field the
            // registry's own keys use: comparing a free-text label is the assumed classification
            // §7 forbids.
            'activity' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::ACTUAL_ACTIVITY,
            ],
            // The same question of everything the business does, and of every country it sells into.
            'activities' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::ACTUAL_ACTIVITY,
                'reads' => RuleInputs::READS_SET,
            ],
            'markets' => [
                'type' => RuleInputs::COUNTRY_CODE,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::MARKET,
                'reads' => RuleInputs::READS_SET,
            ],
        ];

        return array_filter(
            $known,
            static fn (string $name): bool => str_contains($json, '"'.$name.'"'),
            ARRAY_FILTER_USE_KEY,
        );
    }

    /**
     * A rule whose version is active, in a pack whose version is published, in a jurisdiction.
     *
     * The whole chain, because nothing shorter produces a rule the engine will read: a version is
     * only active once a person approved it and it cites an accepted text, and a pack version is only
     * active once it has been published the same way.
     *
     * The expression decides the inputs: one that reads `staff` declares the headcount fact, and
     * `['always' => true]` declares none, because {@see RuleInputs} refuses an input the expression
     * never references.
     *
     * @param  array<string, mixed>  $expression
     * @param  array<string, mixed>|null  $outcome
     * @param  array<string, mixed>  $packOverrides
     * @param  array<string, mixed>  $ruleOverrides
     */
    /**
     * The pack `activeFilingRules` built, by its code.
     *
     * The helper creates it and hands back only the rule versions, which is what every caller
     * wanted until §15's merge reviews needed the pack itself to raise a review against.
     */
    private function pack(string $code = 'AE.vat'): CountryPack
    {
        $pack = CountryPack::query()
            ->where('jurisdiction_id', $this->jurisdiction()->id)
            ->where('code', $code)
            ->first();

        self::assertInstanceOf(CountryPack::class, $pack, "no pack [{$code}] was built");

        return $pack;
    }

    /**
     * Ask for an approval, approve it as the approver, and hand back the decided row.
     *
     * `decide()` does the approving half; this is the pair of it, for a caller that needs the
     * approval's id to consume. Named apart because `decide()` reads as "make a decision" and this
     * reads as "it is decided".
     */
    private function approved(Approval $approval): Approval
    {
        return $this->decide($approval);
    }

    private function activeFilingRule(
        array $expression,
        ?array $outcome = null,
        array $packOverrides = [],
        array $ruleOverrides = [],
        string $effectiveFrom = '2026-01-01',
    ): LegalRuleVersion {
        return $this->activeFilingRules(
            [compact('expression', 'outcome', 'ruleOverrides', 'effectiveFrom')],
            $packOverrides,
        )[0];
    }

    /**
     * Several rules in ONE pack, all active, in a pack version published once at the end.
     *
     * §15's merge needs that shape — a jurisdiction's VAT pack carrying both a general rule and a
     * cosmetics-sector rule, each asking for the same filing. It cannot be had by calling
     * `activeFilingRule` twice: publishing a pack version freezes it, and `recordVersion` rightly
     * refuses `pack_version_is_already_published`. So every rule is recorded and activated first
     * and the pack is published once, which is also the order a real curator works in.
     *
     * @param  list<array{expression: array<string, mixed>, outcome?: array<string, mixed>|null, ruleOverrides?: array<string, mixed>, effectiveFrom?: string, effectiveTo?: string|null}>  $specs
     * @param  array<string, mixed>  $packOverrides
     * @return list<LegalRuleVersion>
     */
    private function activeFilingRules(array $specs, array $packOverrides = []): array
    {
        $packs = app(CountryPackRegistry::class);
        $rules = app(LegalRuleRegistry::class);

        [$pack, $packProblems] = $packs->createPack($packOverrides + [
            'jurisdiction_id' => $this->jurisdiction()->id,
            'topic' => 'value_added_tax',
            'code' => 'AE.vat',
            'title' => 'Value added tax',
            'title_ar' => 'ضريبة القيمة المضافة',
        ], $this->curator());

        self::assertSame([], $packProblems);
        self::assertInstanceOf(CountryPack::class, $pack);

        [$packVersion, $versionProblems] = $packs->recordVersion($pack, [
            'version_label' => '2026.01',
            'effective_from' => '2026-01-01',
        ], $this->curator());

        self::assertSame([], $versionProblems);
        self::assertInstanceOf(CountryPackVersion::class, $packVersion);

        $active = [];

        foreach ($specs as $spec) {
            $expression = $spec['expression'];

            [$rule, $ruleProblems] = $rules->createRule($pack, ($spec['ruleOverrides'] ?? []) + [
                'key' => 'vat.return',
                'kind' => RuleOutcome::FILING_REQUIREMENT,
                'title' => 'Quarterly return',
                'title_ar' => 'الإقرار الربع سنوي',
            ], $this->curator());

            self::assertSame([], $ruleProblems);
            self::assertInstanceOf(LegalRule::class, $rule);

            [$version, $recordProblems] = $rules->recordVersion($rule, $packVersion, [
                'version_label' => '2026.01',
                'expression' => $expression,
                'inputs' => self::inputsFor($expression),
                'cases' => RuleCase::withNothingOnRecord($expression, self::inputsFor($expression)),
                // An exemption states a scope rather than a form and a frequency; the spec says
                // which kind of rule this is, and the default is the filing requirement every other
                // caller wants.
                'outcome' => $spec['outcome'] ?? (
                    ($spec['ruleOverrides']['kind'] ?? null) === RuleOutcome::EXEMPTION
                        ? ['scope' => 'Stated by the fixture', 'full' => true]
                        : ['form' => 'VAT-201', 'frequency' => 'quarter']
                ),
                'effective_from' => $spec['effectiveFrom'] ?? '2026-01-01',
                'effective_to' => $spec['effectiveTo'] ?? null,
            ], $this->curator());

            self::assertSame([], $recordProblems);
            self::assertInstanceOf(LegalRuleVersion::class, $version);

            $rules->cite($version, (int) $this->acceptedText()->id, 'Article 19(1)');
            $rules->markVersion($version, LegalRuleVersion::REVIEWED, $this->curator());
            $version = $version->fresh() ?? $version;

            [$ruleApproval] = $rules->requestActivation($version, $this->curator());
            self::assertInstanceOf(Approval::class, $ruleApproval);

            [$activated, $activationProblems] = $rules->activate(
                $version,
                $this->approver(),
                (int) $this->decide($ruleApproval)->id,
            );

            self::assertSame([], $activationProblems);
            self::assertInstanceOf(LegalRuleVersion::class, $activated);

            $active[] = $activated;
        }

        $this->publish($packVersion);

        return $active;
    }

    /**
     * A VAT return the general rule requires and a cosmetics exemption lets go of.
     *
     * Returns the exemption's version, so a test can corrupt it. Both rules go into one pack in one
     * call, because publishing a pack version freezes it.
     *
     * @param  array<string, mixed>|null  $outcome
     * @param  string|null  $until  the last day the exemption itself is the law
     */
    private function exemptedReturn(?array $outcome = null, string $activityCode = 'cosmetics', ?string $until = null): LegalRuleVersion
    {
        [, $exemption] = $this->activeFilingRules([
            [
                'expression' => ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 1]],
                'ruleOverrides' => ['key' => 'vat.return.general', 'obligation_identity' => 'vat.return'],
            ],
            [
                'expression' => ['compare' => ['input' => 'activity', 'op' => '=', 'value' => 'cosmetics']],
                'ruleOverrides' => [
                    'key' => 'vat.return.exempt',
                    'kind' => RuleOutcome::EXEMPTION,
                    'obligation_identity' => 'vat.return',
                ],
                'outcome' => $outcome ?? ['scope' => 'Cosmetics importers', 'full' => true],
                'effectiveTo' => $until,
            ],
        ]);

        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 7]);
        $this->fact(
            LegalFactKey::ACTUAL_ACTIVITY,
            ['label' => 'What this entity does', 'code' => $activityCode],
            provenance: LegalFactKey::VERIFIED,
        );

        return $exemption;
    }

    private function publish(CountryPackVersion $version): void
    {
        $packs = app(CountryPackRegistry::class);

        // Already published, because a second rule went into the same pack. Publishing is a
        // one-way move and asking for it twice is refused, rightly.
        if (($version->fresh()?->status ?? $version->status) === CountryPackVersion::ACTIVE) {
            return;
        }

        $packs->markVersion($version, CountryPackVersion::REVIEWED, $this->curator());
        $version = $version->fresh() ?? $version;

        self::assertSame([], app(PackDryRuns::class)->run($version, $this->curator())[1]);

        [$approval, $problems] = $packs->requestPublication($version, $this->curator());

        self::assertSame([], $problems);
        self::assertInstanceOf(Approval::class, $approval);

        [$published, $publishProblems] = $packs->publish(
            $version,
            $this->approver(),
            (int) $this->decide($approval)->id,
        );

        self::assertSame([], $publishProblems);
        self::assertInstanceOf(CountryPackVersion::class, $published);
    }

    private function decide(Approval $approval): Approval
    {
        app(ScopeSelection::class);
        app(LegalEntityContext::class)->resolve($this->approver());

        [$decided, $problems] = app(ApprovalGate::class)->approve(
            (int) $approval->id,
            $this->approver(),
            (string) $approval->payload_digest,
            null,
            'tax agent',
        );

        self::assertSame([], $problems);
        self::assertInstanceOf(Approval::class, $decided);

        // The approval machinery resolves the scope for the approver; the engine's callers do not
        // run as anybody, so the context is put back where these tests expect it.
        $this->resolveForCurator();

        return $decided;
    }

    private function acceptedText(): LegalSourceVersion
    {
        /** @var LegalSource $source */
        $source = LegalSource::query()->create([
            'country_code' => 'AE',
            'kind' => 'tax_authority',
            'name' => 'Fixture authority publication',
            'url' => 'https://tax.example.gov/fixture/'.bin2hex(random_bytes(4)),
            'original_language' => 'ar',
            'trust_tier' => 'official',
            'created_by' => $this->curator()->id,
        ]);

        $body = 'Fixture text '.bin2hex(random_bytes(8));

        /** @var LegalSourceVersion $version */
        $version = LegalSourceVersion::query()->create([
            'legal_source_id' => $source->id,
            'version_label' => '2026.01',
            'status' => LegalSourceVersion::ACCEPTED,
            'content_digest' => hash('sha256', $body),
            'normalised_digest' => hash('sha256', trim($body)),
            'original_text' => $body,
            'original_language' => 'ar',
            'effective_from' => '2026-01-01',
            // A rule enters into force only on a text somebody compared with the original.
            'verification_state' => LegalSourceVersion::HUMAN_VERIFIED,
            'reviewed_by' => $this->curator()->id,
            'reviewed_at' => now(),
            'recorded_by' => $this->curator()->id,
            'recorded_at' => now(),
        ]);

        return $version;
    }

    private function jurisdiction(): Jurisdiction
    {
        /** @var Jurisdiction $jurisdiction */
        $jurisdiction = Jurisdiction::query()->firstOrCreate(
            ['code' => 'AE'],
            [
                'level' => 'country',
                'country_code' => 'AE',
                'name' => 'United Arab Emirates',
                'name_ar' => 'الإمارات العربية المتحدة',
                'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
                'created_by' => $this->curator()->id,
            ],
        );

        return $jurisdiction;
    }

    private function subJurisdiction(): Jurisdiction
    {
        /** @var Jurisdiction $emirate */
        $emirate = Jurisdiction::query()->firstOrCreate(
            ['code' => 'AE-DU'],
            [
                'parent_id' => $this->jurisdiction()->id,
                'level' => 'emirate',
                'country_code' => 'AE',
                'name' => 'Dubai',
                'name_ar' => 'دبي',
                'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
                'created_by' => $this->curator()->id,
            ],
        );

        return $emirate;
    }

    private function curator(): User
    {
        if ($this->curator === null) {
            $this->seedPermissions();
            $this->curator = $this->userWith([
                Permissions::LEGAL_VIEW,
                Permissions::LEGAL_MANAGE_JURISDICTIONS,
            ]);
        }

        return $this->curator;
    }

    private function approver(): User
    {
        if ($this->approver === null) {
            $this->seedPermissions();
            $this->approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES]);
        }

        return $this->approver;
    }

    /** Somebody who may progress obligations, decide on evidence and approve an override of a status. */
    private function manager(): User
    {
        if ($this->manager === null) {
            $this->seedPermissions();
            $this->manager = $this->userWith([
                Permissions::LEGAL_VIEW,
                Permissions::LEGAL_MANAGE_OBLIGATIONS,
                Permissions::LEGAL_APPROVE_ACTIONS,
            ]);

            if ($this->entity instanceof LegalEntity) {
                $this->opened($this->entity, $this->manager);
            }
        }

        return $this->manager;
    }

    /** Nobody decides for a business that was not opened to them. */
    private function opened(LegalEntity $entity, User $to): void
    {
        UserLegalEntityAccess::query()->create(['user_id' => $to->id, 'legal_entity_id' => $entity->id]);
    }

    private function entity(): LegalEntity
    {
        if ($this->entity instanceof LegalEntity) {
            return $this->entity;
        }

        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Obligation Fixture FZ-LLC',
            'country_code' => 'AE',
            'jurisdiction_id' => $this->jurisdiction()->id,
        ]);

        $this->opened($entity, $this->curator());

        if ($this->manager !== null) {
            $this->opened($entity, $this->manager);
        }

        $this->entity = $entity;
        $this->resolveForCurator();

        return $entity;
    }

    /**
     * An entity that exists on paper and not in law.
     *
     * §5 requires a planned entity to work everywhere a registered one does, which is exactly why it
     * has to be excluded here rather than simply absent: it is a real row that a real screen shows.
     */
    private function plannedEntity(): LegalEntity
    {
        /** @var LegalEntity $planned */
        $planned = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Not Yet Formed FZ-LLC',
            'country_code' => 'AE',
            'jurisdiction_id' => $this->jurisdiction()->id,
            'kind' => LegalEntity::KIND_PLANNED,
        ]);

        return $planned;
    }

    private function secondEntity(): LegalEntity
    {
        /** @var LegalEntity $other */
        $other = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Second Fixture FZ-LLC',
            'country_code' => 'AE',
            'jurisdiction_id' => $this->jurisdiction()->id,
        ]);

        return $other;
    }

    private function resolveForCurator(): void
    {
        app(CompanyContext::class)->resolve($this->curator());
        app(LegalEntityContext::class)->resolve($this->curator());
    }
}
