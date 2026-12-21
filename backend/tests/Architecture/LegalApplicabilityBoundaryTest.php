<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Legal\LegalFactKey;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What a legal conclusion is allowed to rest on — V4 §15's R15.6 and R15.7.
 *
 * §15 puts the question this way: applicability "resolves from the verified activity and market
 * facts on the legal entity and never from the V3 dashboard business profile; no code path in the
 * legal applicability engine may read company_business_activities or BusinessProfile to reach a
 * legal conclusion."
 *
 * Both halves are easy to get wrong in the same direction, and the reason is that the dashboard
 * profile is *right there*. A company that has said it does cosmetics has said something useful,
 * and reaching for it would make a cosmetics obligation appear for an owner who ticked a box on a
 * settings screen — one with no effective dates, no provenance, no evidence and no approval. §15's
 * own words for that profile are that it governs "presentation and feature availability" and "must
 * not change accounting facts"; it does not decide what a company owes a ministry.
 *
 * So the activity a legal conclusion reads is a dated `legal_entity_facts` row, with a provenance
 * and somebody's name against it, and nothing else is admissible.
 *
 * ## Why this is checked as text rather than as imports
 *
 * `ModuleBoundaryTest` already refuses an import: `ARCHITECTURE.md` lets `Legal` depend on
 * `Access`, `Approvals` and `Money`, so `use App\Domain\Business\...` in this module is a red test
 * already. What it cannot see is a raw query — `DB::table('company_business_activities')` needs no
 * import at all, and a fully-qualified call inside a method body needs none either. That is the
 * path this suite closes.
 */
final class LegalApplicabilityBoundaryTest extends TestCase
{
    /** Names that would mean a legal conclusion had been reached from the dashboard's profile. */
    private const FORBIDDEN = [
        'company_business_activities',
        'BusinessProfile',
        'BusinessActivity',
        'ActivityRegistry',
    ];

    #[Test]
    public function the_legal_module_never_reaches_for_the_dashboard_business_profile(): void
    {
        $offences = [];

        foreach ($this->legalSources() as $path => $source) {
            foreach (self::FORBIDDEN as $name) {
                /*
                 * Prose is allowed to name it, and has to be: the docblock on `BusinessActivity`'s
                 * own legal dimension explains that applicability must NOT come from there, and a
                 * check that refused the explanation along with the thing would push the reasoning
                 * out of the file that needs it. So comment lines are stripped first, and what is
                 * left is code.
                 */
                if (str_contains($this->withoutComments($source), $name)) {
                    $offences[] = $path.' names '.$name;
                }
            }
        }

        self::assertSame([], $offences, implode("\n", $offences));
    }

    #[Test]
    public function the_fact_read_applies_the_standard_the_fact_kind_is_held_to(): void
    {
        /*
         * `conclusive()` branches on the fact key; `authoritative()` does not. A read that asked
         * for `authoritative()` directly would admit an asserted activity, which is the one thing
         * R15.7 forbids — and it would do it invisibly, because the answer would simply be an
         * answer rather than a gap.
         *
         * `FactEvidence::hasUnverified()` is the deliberate exception and says so: it asks what is
         * on record and unverified precisely in order to refuse it.
         */
        $source = (string) file_get_contents(app_path('Domain/Legal/Obligations/FactEvidence.php'));

        self::assertStringContainsString('->conclusive($key)', $source);
        self::assertSame(
            1,
            mb_substr_count($this->withoutComments($source), '->authoritative()'),
            'FactEvidence reads authoritative facts somewhere other than the unverified check',
        );
    }

    #[Test]
    public function the_verification_standard_is_stricter_than_the_ordinary_one_and_never_looser(): void
    {
        foreach (LegalFactKey::NEEDS_VERIFICATION as $key) {
            self::assertTrue(
                LegalFactKey::exists($key),
                "[{$key}] is held to verification and is not a declared fact key",
            );
            self::assertTrue(LegalFactKey::needsVerification($key));
        }

        /*
         * The two lists are different vocabularies — one of fact keys, one of provenances — and
         * the relation that matters is between the provenance *sets* they stand for. A kind held
         * to verification admits `[verified]`; every other kind admits `AUTHORITATIVE`. So the
         * strict standard can only ever narrow, never admit something the ordinary one refuses,
         * and in particular never admit a proposal.
         */
        self::assertContains(LegalFactKey::VERIFIED, LegalFactKey::AUTHORITATIVE);
        self::assertSame(
            [],
            array_diff([LegalFactKey::VERIFIED], LegalFactKey::AUTHORITATIVE),
            'the verification standard admits a provenance no engine may read',
        );

        // §7's line, restated here because this suite is where somebody widening the lists will
        // look.
        self::assertNotContains(LegalFactKey::AI_PROPOSED, LegalFactKey::AUTHORITATIVE);
        self::assertNotSame(LegalFactKey::AI_PROPOSED, LegalFactKey::VERIFIED);
    }

    #[Test]
    public function every_activity_and_market_fact_section_fifteen_names_is_held_to_verification(): void
    {
        // §15 names these five: what the entity is licensed to do, what it actually does, and the
        // markets and counterparty countries that decide whose law reaches it. A sixth kind may be
        // added here; none of these five may quietly leave.
        foreach ([
            LegalFactKey::LICENSED_ACTIVITY,
            LegalFactKey::ACTUAL_ACTIVITY,
            LegalFactKey::MARKET,
            LegalFactKey::CUSTOMER_COUNTRY,
            LegalFactKey::SUPPLIER_COUNTRY,
        ] as $key) {
            self::assertContains(
                $key,
                LegalFactKey::NEEDS_VERIFICATION,
                "§15 asks for [{$key}] to be verified before a conclusion rests on it",
            );
        }
    }

    /** @return array<string, string> */
    private function legalSources(): array
    {
        $sources = [];

        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(app_path('Domain/Legal'), \FilesystemIterator::SKIP_DOTS),
        ) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $sources[$file->getFilename()] = (string) file_get_contents($file->getPathname());
        }

        self::assertNotSame([], $sources, 'the Legal module could not be read');

        return $sources;
    }

    private function withoutComments(string $source): string
    {
        $code = '';

        foreach (token_get_all($source) as $token) {
            if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }

            $code .= is_array($token) ? $token[1] : $token;
        }

        return $code;
    }
}
