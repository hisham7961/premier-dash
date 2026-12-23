<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Legal\Guardrails\Degradation;
use App\Domain\Legal\Guardrails\GuardrailMode;
use App\Domain\Legal\Guardrails\LivePolicy;
use App\Domain\Legal\Guardrails\ModeResolver;
use App\Domain\Legal\Guardrails\ResolutionContext;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Which policy speaks, over every question a policy can ask.
 *
 * The order is a promise made to somebody who writes two policies and expects to know which one
 * applies, so each neighbouring pair in it is tried here in both directions of row order.
 */
final class GuardrailModeResolverTest extends TestCase
{
    #[Test]
    public function with_no_policy_the_platform_advises_and_never_stops_anything(): void
    {
        $mode = ModeResolver::resolve([], self::attempt());

        self::assertSame(GuardrailMode::ADVISORY, $mode->mode);
        self::assertSame(GuardrailMode::WARN, $mode->posture);
        self::assertNull($mode->policy);
        self::assertSame('no_policy_covers_this', $mode->because);
    }

    /** Each pair differs in exactly one question. The first of the two is the closer. */
    public static function pairs(): array
    {
        return [
            'a company before its legal person' => ['scope',
                ['scopeKind' => 'company', 'companyId' => 1], ['scopeKind' => 'legal_entity', 'legalEntityId' => 7]],
            'a legal person before the group' => ['scope',
                ['scopeKind' => 'legal_entity', 'legalEntityId' => 7], ['scopeKind' => 'global']],
            'a named rule version before none' => ['rule_version', ['ruleVersionId' => 90], []],
            'a named kind of breach before none' => ['violation_type', ['violationType' => 'late_or_missing_filing'], []],
            'critical before high or worse' => ['severity', ['severity' => 'critical'], ['severity' => 'high']],
            'a stated severity before none' => ['severity', ['severity' => 'low'], []],
            'a named activity before none' => ['activity', ['activityCode' => 'FOOD-1'], []],
            'a free zone before its country' => ['jurisdiction', ['jurisdictionId' => 31], ['jurisdictionId' => 30]],
            'a country before nowhere' => ['jurisdiction', ['jurisdictionId' => 30], []],
            'a named operation before any' => ['operation', ['operation' => 'export.produce'], ['operation' => null]],

            // And the order between two questions, one neighbour at a time.
            'whose before which rule' => ['scope',
                ['scopeKind' => 'legal_entity', 'legalEntityId' => 7], ['scopeKind' => 'global', 'ruleVersionId' => 90]],
            'which rule before what kind' => ['rule_version', ['ruleVersionId' => 90], ['violationType' => 'late_or_missing_filing']],
            'what kind before how severe' => ['violation_type', ['violationType' => 'late_or_missing_filing'], ['severity' => 'critical']],
            'how severe before which activity' => ['severity', ['severity' => 'low'], ['activityCode' => 'FOOD-1']],
            'which activity before where' => ['activity', ['activityCode' => 'FOOD-1'], ['jurisdictionId' => 31]],
            'where before which operation' => ['jurisdiction',
                ['jurisdictionId' => 30, 'operation' => null], ['operation' => 'export.produce']],
        ];
    }

    #[Test]
    #[DataProvider('pairs')]
    public function the_closer_policy_speaks_whatever_order_the_rows_come_in(string $decidedBy, array $closer, array $wider): void
    {
        // The closer one is the gentler, so that "the firmer wins" could not pass this by accident,
        // and the older, so that "the older wins" could not either way round.
        foreach ([[1, 2], [2, 1]] as [$closerId, $widerId]) {
            $first = self::policy(['policyId' => $closerId, 'mode' => 'advisory', 'advice' => 'warn'] + $closer);
            $second = self::policy(['policyId' => $widerId, 'mode' => 'approval'] + $wider);

            foreach ([[$first, $second], [$second, $first]] as $order) {
                $mode = ModeResolver::resolve($order, self::finding());

                self::assertSame($closerId, $mode->policy?->policyId);
                self::assertSame(GuardrailMode::WARN, $mode->posture);
                self::assertSame('the_closest_of_several', $mode->because);
                self::assertSame($decidedBy, $mode->overruled[0]['because']);
                self::assertTrue($mode->softensAFirmerPolicy(), 'a firmer policy was passed over and nobody was told');
            }
        }
    }

    #[Test]
    public function between_two_equally_close_the_firmer_speaks_and_then_the_older(): void
    {
        // A business may carry two activities, and each may have its own policy.
        $gentle = self::policy(['policyId' => 1, 'activityCode' => 'FOOD-1', 'mode' => 'advisory', 'advice' => 'warn']);
        $firm = self::policy(['policyId' => 9, 'activityCode' => 'TRADE-2', 'mode' => 'approval']);
        $equal = self::policy(['policyId' => 4, 'activityCode' => 'TRADE-2', 'mode' => 'approval']);

        foreach ([[$gentle, $firm], [$firm, $gentle]] as $order) {
            self::assertSame(9, ModeResolver::resolve($order, self::finding())->policy?->policyId);
        }

        foreach ([[$equal, $firm], [$firm, $equal]] as $order) {
            $mode = ModeResolver::resolve($order, self::finding());
            self::assertSame(4, $mode->policy?->policyId);
            self::assertSame('equally_close', $mode->overruled[0]['because']);
        }
    }

    /** One way for each question to be answered no, and one for it not to be answerable. */
    public static function mismatches(): array
    {
        return [
            'another company' => [['scopeKind' => 'company', 'companyId' => 2]],
            'another legal person' => [['scopeKind' => 'legal_entity', 'legalEntityId' => 8]],
            'another rule version' => [['ruleVersionId' => 91]],
            'another kind of breach' => [['violationType' => 'missing_registration']],
            'only worse than this' => [['severity' => 'critical'], ['severity' => 'medium']],
            'another activity' => [['activityCode' => 'METAL-9']],
            'another country' => [['jurisdictionId' => 44]],
            'another operation' => [['operation' => 'closing.advance']],
            'a rule version nobody cited' => [['ruleVersionId' => 90], ['ruleVersionId' => null]],
            'a breach nobody classified' => [['violationType' => 'late_or_missing_filing'], ['violationType' => 'unclassified']],
            'a severity nobody stated' => [['severity' => 'low'], ['severity' => null]],
            'an activity nobody recorded' => [['activityCode' => 'FOOD-1'], ['activityCodes' => []]],
            'a place nobody recorded' => [['jurisdictionId' => 30], ['jurisdictionLineage' => []]],
        ];
    }

    #[Test]
    #[DataProvider('mismatches')]
    public function a_policy_about_something_else_does_not_speak(array $policy, array $context = []): void
    {
        $mode = ModeResolver::resolve([self::policy(['mode' => 'enforcement'] + $policy)], self::finding($context));

        self::assertNull($mode->policy);
        // As where nobody wrote one at all: it advises, and nothing of that policy's firmness is left.
        self::assertSame(GuardrailMode::DEFAULT_POSTURE, $mode->posture);
    }

    #[Test]
    public function a_severity_means_this_severe_or_worse(): void
    {
        $policy = self::policy(['severity' => 'high', 'mode' => 'approval']);

        foreach (['critical' => true, 'high' => true, 'medium' => false, 'low' => false] as $severity => $speaks) {
            self::assertSame(
                $speaks,
                ModeResolver::resolve([$policy], self::finding(['severity' => $severity]))->policy !== null,
                $severity,
            );
        }
    }

    #[Test]
    public function a_policy_that_waits_for_a_finding_is_silent_without_one(): void
    {
        $onFinding = self::policy(['mode' => 'enforcement']);
        $everyTime = self::policy(['policyId' => 2, 'mode' => 'approval', 'trigger' => 'every_time']);

        self::assertNull(ModeResolver::resolve([$onFinding], self::attempt())->policy);
        self::assertSame(2, ModeResolver::resolve([$onFinding, $everyTime], self::attempt())->policy?->policyId);
    }

    #[Test]
    public function when_the_registers_cannot_be_read_the_closest_scope_answers_whatever_its_conditions(): void
    {
        $group = self::policy(['policyId' => 1, 'scopeKind' => 'global', 'legalEntityId' => null, 'mode' => 'enforcement']);
        $entity = self::policy(['policyId' => 2, 'severity' => 'critical', 'ruleVersionId' => 90, 'mode' => 'approval']);
        $elsewhere = self::policy(['policyId' => 3, 'legalEntityId' => 8]);

        $asked = ModeResolver::wouldBeAsked([$group, $entity, $elsewhere], self::attempt());

        self::assertSame([2], array_map(static fn (LivePolicy $policy): int => $policy->policyId, $asked));
        self::assertSame([1], array_map(
            static fn (LivePolicy $policy): int => $policy->policyId,
            ModeResolver::wouldBeAsked([$group, $elsewhere], self::attempt()),
        ));
    }

    #[Test]
    public function a_behaviour_is_never_firmer_than_the_mode_somebody_approved(): void
    {
        $advisory = self::policy(['mode' => 'advisory', 'behaviours' => array_fill_keys(Degradation::SITUATIONS, 'block')]);
        $approval = self::policy(['mode' => 'approval', 'behaviours' => array_fill_keys(Degradation::SITUATIONS, 'block')]);

        foreach (Degradation::SITUATIONS as $situation) {
            self::assertSame(GuardrailMode::OBSERVE, $advisory->postureWhen($situation));
            self::assertSame(GuardrailMode::HOLD, $approval->postureWhen($situation));
        }

        self::assertNotContains('block', Degradation::allowedFor('enforcement', Degradation::MISSING_EVIDENCE));
        self::assertSame(['proceed'], Degradation::allowedFor('advisory', Degradation::OUTAGE));
        self::assertSame(['proceed', 'hold'], Degradation::allowedFor('approval', Degradation::OUTAGE));
    }

    #[Test]
    public function the_answer_cannot_be_changed_after_it_is_given_and_the_resolver_remembers_nothing(): void
    {
        self::assertTrue((new ReflectionClass(ModeResolver::resolve([], self::attempt())))->isReadOnly());

        $resolver = new ReflectionClass(ModeResolver::class);
        self::assertSame([], $resolver->getProperties(), 'a resolver with somewhere to remember will one day remember');
    }

    private static function policy(array $over = []): LivePolicy
    {
        $defaults = [
            'policyId' => 1, 'versionId' => 1, 'versionNumber' => 1,
            'scopeKind' => 'legal_entity', 'companyId' => null, 'legalEntityId' => null, 'jurisdictionId' => null,
            'operation' => 'export.produce', 'violationType' => null, 'activityCode' => null, 'severity' => null,
            'ruleVersionId' => null, 'ruleVersionLabel' => null,
            'mode' => 'advisory', 'advice' => 'observe', 'trigger' => 'on_finding',
            'title' => 'Policy', 'titleAr' => 'سياسة',
            'behaviours' => array_fill_keys(Degradation::SITUATIONS, 'proceed'),
        ];

        $given = $over + $defaults;

        if ($given['scopeKind'] === 'legal_entity' && ! array_key_exists('legalEntityId', $over)) {
            $given['legalEntityId'] = 7;
        }

        return new LivePolicy(...$given);
    }

    private static function attempt(array $over = []): ResolutionContext
    {
        return new ResolutionContext(...($over + [
            'operation' => 'export.produce',
            'companyIds' => [1],
            'legalEntityId' => 7,
            'jurisdictionLineage' => [31, 30],
            'activityCodes' => ['FOOD-1', 'TRADE-2'],
        ]));
    }

    private static function finding(array $over = []): ResolutionContext
    {
        return self::attempt($over + [
            'hasFinding' => true,
            'violationType' => 'late_or_missing_filing',
            'severity' => 'critical',
            'ruleVersionId' => 90,
        ]);
    }
}
