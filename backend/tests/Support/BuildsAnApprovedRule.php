<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\LegalRuleRegistry;
use App\Domain\Legal\Packs\PackDryRuns;
use App\Models\Approval;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use App\Models\LegalSourceVersion;
use App\Models\User;

/**
 * A rule somebody actually approved, built through the registries that approve one.
 *
 * ## Why this is a trait and not a few lines in each test
 *
 * Because the database will not accept the shortcut. `country_pack_versions_active_is_approved`
 * and its siblings refuse an active version with no approval behind it, so a fixture that writes
 * `status = 'active'` straight through the model is rejected by Postgres — which is the schema
 * doing exactly what V4 §29 asks of it, and which is worth knowing before writing the fixture
 * rather than after.
 *
 * The ceremony is therefore unavoidable: a curator records a version, marks it reviewed, cites an
 * accepted source text, requests activation; a **different** person with the approving grant
 * decides that approval; and the pack version is published the same way. That is six objects and
 * two people for one rule, and it is the point — a rule nobody approved decides nothing, and a
 * test that could fabricate one would be testing a state the product cannot reach.
 *
 * Four test files had built this independently before this trait existed. A fifth copy is how the
 * copies start disagreeing about what "approved" means.
 */
trait BuildsAnApprovedRule
{
    private ?User $ruleCurator = null;

    private ?User $ruleApprover = null;

    /**
     * An active rule version of any kind, in force from a date, with its outcome.
     *
     * @param  array<string, mixed>  $outcome
     * @param  array<string, mixed>  $expression
     * @param  array<string, mixed>  $inputs
     */
    private function approvedRule(
        Jurisdiction $jurisdiction,
        string $kind,
        array $outcome,
        string $key = 'fixture.rule',
        string $packCode = 'FIX.pack',
        string $topic = 'value_added_tax',
        string $effectiveFrom = '2026-01-01',
        array $expression = ['always' => true],
        /*
         * The inputs the expression reads, declared as the rule stores them. Empty for a rule
         * that asks nothing — `['always' => true]` — and required for any that does, because
         * the registry validates an expression against its declarations and refuses one that
         * references an input nobody declared.
         */
        array $inputs = [],
        bool $activate = true,
        /*
         * Publishing closes the pack version's content: the registry refuses a rule added to one
         * that is already published, because an active pack version's content is what a reviewer
         * approved. A caller building two rules in one pack therefore records the first with
         * `publish: false` and lets the last call close it.
         */
        bool $publish = true,
        /** The last day it is the law, for one that was repealed. */
        ?string $effectiveTo = null,
    ): LegalRuleVersion {
        static $sequence = 0;
        $sequence++;

        $packs = app(CountryPackRegistry::class);
        $rules = app(LegalRuleRegistry::class);

        $pack = CountryPack::query()->where('code', $packCode)->first();

        if (! $pack instanceof CountryPack) {
            [$pack, $problems] = $packs->createPack([
                'jurisdiction_id' => $jurisdiction->id,
                'topic' => $topic,
                'code' => $packCode,
                'title' => 'Fixture pack',
                'title_ar' => 'حزمة اختبارية',
            ], $this->ruleCurator());

            $this->assertNoProblems($problems, 'createPack');
        }

        /** @var CountryPack $pack */
        $packVersion = CountryPackVersion::query()
            ->where('country_pack_id', $pack->id)
            ->where('version_label', '2026.01')
            ->first();

        if (! $packVersion instanceof CountryPackVersion) {
            [$packVersion, $problems] = $packs->recordVersion($pack, [
                'version_label' => '2026.01',
                // A rule is law from the day the version of its pack is, and not from an earlier one it names.
                'effective_from' => min('2026-01-01', $effectiveFrom),
            ], $this->ruleCurator());

            $this->assertNoProblems($problems, 'recordVersion');
        }

        /** @var CountryPackVersion $packVersion */
        [$rule, $problems] = $rules->createRule($pack, [
            'key' => $key,
            'kind' => $kind,
            'title' => 'Fixture rule '.$sequence,
            'title_ar' => 'قاعدة اختبارية '.$sequence,
        ], $this->ruleCurator());

        $this->assertNoProblems($problems, 'createRule');

        /** @var LegalRule $rule */
        [$version, $problems] = $rules->recordVersion($rule, $packVersion, [
            'version_label' => '2026.01.'.$sequence,
            'expression' => $expression,
            'inputs' => $inputs,
            'outcome' => $outcome,
            'cases' => RuleCase::withNothingOnRecord($expression, $inputs),
            'effective_from' => $effectiveFrom,
            'effective_to' => $effectiveTo,
        ], $this->ruleCurator());

        $this->assertNoProblems($problems, 'recordVersion(rule)');

        /** @var LegalRuleVersion $version */
        $rules->markVersion($version, LegalRuleVersion::REVIEWED, $this->ruleCurator());
        $version = $version->fresh() ?? $version;

        $rules->cite($version, (int) $this->acceptedSourceText()->id, 'Article 1');
        $version = $version->fresh() ?? $version;

        if (! $activate) {
            // Reviewed and cited but nobody activated it, which is the state that must decide
            // nothing. Returned as it stands.
            if ($publish) {
                $this->publishPackVersion($packVersion);
            }

            return $version->fresh() ?? $version;
        }

        [$approval] = $rules->requestActivation($version, $this->ruleCurator());

        /** @var Approval $approval */
        [$active, $problems] = $rules->activate(
            $version,
            $this->ruleApprover(),
            (int) $this->decideApproval($approval)->id,
        );

        $this->assertNoProblems($problems, 'activate');

        if ($publish) {
            $this->publishPackVersion($packVersion);
        }

        /** @var LegalRuleVersion $active */
        return $active;
    }

    private function publishPackVersion(CountryPackVersion $version): void
    {
        $packs = app(CountryPackRegistry::class);

        $packs->markVersion($version, CountryPackVersion::REVIEWED, $this->ruleCurator());
        $version = $version->fresh() ?? $version;

        $this->assertNoProblems(app(PackDryRuns::class)->run($version, $this->ruleCurator())[1], 'dry run');

        [$approval, $problems] = $packs->requestPublication($version, $this->ruleCurator());
        $this->assertNoProblems($problems, 'requestPublication');

        /** @var Approval $approval */
        [, $problems] = $packs->publish(
            $version,
            $this->ruleApprover(),
            (int) $this->decideApproval($approval)->id,
        );

        $this->assertNoProblems($problems, 'publish');
    }

    /**
     * A second person decides it. The same person cannot, and the gate is what says so — which is
     * why these fixtures carry two users rather than one convenient one.
     */
    private function decideApproval(Approval $approval): Approval
    {
        app(ScopeSelection::class);
        app(LegalEntityContext::class)->resolve($this->ruleApprover());

        [$decided, $problems] = app(ApprovalGate::class)->approve(
            (int) $approval->id,
            $this->ruleApprover(),
            (string) $approval->payload_digest,
            null,
            'fixture',
        );

        $this->assertNoProblems($problems, 'approve');

        /** @var Approval $decided */
        return $decided;
    }

    /** A rule may only cite text somebody accepted; this is that text. */
    private function acceptedSourceText(): LegalSourceVersion
    {
        /** @var LegalSource $source */
        $source = LegalSource::query()->create([
            'country_code' => 'AE',
            'kind' => 'tax_authority',
            'name' => 'Fixture authority publication',
            'url' => 'https://tax.example.gov/fixture/'.bin2hex(random_bytes(4)),
            'original_language' => 'ar',
            'trust_tier' => 'official',
            'created_by' => $this->ruleCurator()->id,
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
            'reviewed_by' => $this->ruleCurator()->id,
            'reviewed_at' => now(),
            'recorded_by' => $this->ruleCurator()->id,
            'recorded_at' => now(),
        ]);

        return $version;
    }

    private function ruleCurator(): User
    {
        if ($this->ruleCurator === null) {
            $this->seedPermissions();
            $this->ruleCurator = $this->userWith([
                Permissions::LEGAL_VIEW,
                Permissions::LEGAL_MANAGE_JURISDICTIONS,
            ]);
        }

        return $this->ruleCurator;
    }

    private function ruleApprover(): User
    {
        if ($this->ruleApprover === null) {
            $this->seedPermissions();
            $this->ruleApprover = $this->userWith([
                Permissions::LEGAL_VIEW,
                Permissions::LEGAL_APPROVE_RULES,
            ]);
        }

        return $this->ruleApprover;
    }

    /** @param  list<string>  $problems */
    private function assertNoProblems(array $problems, string $step): void
    {
        self::assertSame([], $problems, "the fixture's {$step} step was refused");
    }

    /**
     * A rule as a sentence names it: by its title and never by its key, between the marks that keep it in one
     * piece inside a line of the other direction.
     */
    private function ruleNamed(string $key, string $locale = 'en'): string
    {
        $rule = LegalRule::query()->where('key', $key)->latest('id')->firstOrFail();

        return $locale === 'ar' ? "«\u{2068}{$rule->title_ar}\u{2069}»" : "“\u{2068}{$rule->title}\u{2069}”";
    }
}
