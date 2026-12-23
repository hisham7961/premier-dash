<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Legal\Obligations\CompanyEvidence;
use App\Domain\Legal\Obligations\FilingCycles;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;

/**
 * What a return that begins with the first period after registration asks beside its conditions:
 * whether the company was registered for its tax there on some day of the period.
 *
 * It is a question about the company as any other and is answered from the same record. A no is a no
 * whatever the conditions say, and while nobody can say, the return stays open.
 *
 * The period a registration begins in is the first one, and one it ended in is still filed for. So
 * nothing that may be owed drops out in silence.
 */
final readonly class FirstPeriod
{
    /** Why a return is not asked for although its conditions may be met. */
    public const OUTSIDE = 'it_is_asked_for_only_from_the_first_period_after_registration';

    /** What this question goes by among the inputs of a rule. The name of an input has no dot in it, so none is ever called this. */
    private const NAMED = 'registered_for.';

    private function __construct(private LegalRule $rule, private LegalRuleVersion $version, private string $tax) {}

    /** Null where a version does not begin with a registration, or names no tax by which to tell which one it follows. */
    public static function of(LegalRule $rule, LegalRuleVersion $version): ?self
    {
        $says = is_array($version->outcome) ? $version->outcome : [];

        if ($rule->kind !== RuleOutcome::FILING_REQUIREMENT || ($says['first_period_after_registration'] ?? null) !== true) {
            return null;
        }

        $tax = TaxType::of($says, (string) $rule->key);

        return $tax === TaxType::UNKNOWN ? null : new self($rule, $version, $tax);
    }

    /**
     * The question, declared as an input of a rule is.
     *
     * @return array<string, array<string, mixed>> by the name it goes by
     */
    public function asks(): array
    {
        $name = self::NAMED.TaxDomain::kindsFor($this->tax)[0];

        return [$name => self::declared($name)];
    }

    /** @return array<string, mixed>|null what such a name asks, or null for the name of anything else */
    public static function declared(string $name): ?array
    {
        return str_starts_with($name, self::NAMED) ? [
            'type' => RuleInputs::BOOLEAN,
            'source' => RuleInputs::FROM_ENTITY,
            'entity_key' => EntityAttribute::IS_REGISTERED,
            'registration' => substr($name, strlen(self::NAMED)),
            'where' => EntityAttribute::HERE,
        ] : null;
    }

    /**
     * What the conditions answered, with this beside it. Nothing is asked where they said no already.
     *
     * @return array{verdict: RuleVerdict, gaps: array<string, string>, left_open_by: list<string>, not_asked: string|null, asked: array<string, array<string, mixed>>}
     */
    public function beside(RuleVerdict $verdict, LegalEntity $entity, Jurisdiction $place, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $said = ['verdict' => $verdict, 'gaps' => [], 'left_open_by' => [], 'not_asked' => null, 'asked' => []];

        if ($verdict->isNo()) {
            return $said;
        }

        $asked = $this->asks();
        [$was, $why] = CompanyEvidence::registeredWithin($entity, $this->tax, $place, $from, $to);

        if ($was === true) {
            return [...$said, 'asked' => $asked];
        }

        if ($was === false) {
            return [...$said, 'verdict' => $verdict->notAskedFor(), 'not_asked' => self::OUTSIDE, 'asked' => $asked];
        }

        $name = (string) array_key_first($asked);
        $doubt = $why.':'.$name;

        return [...$said, 'verdict' => $verdict->leftOpenBecause($doubt), 'gaps' => [$name => (string) $why], 'left_open_by' => [$doubt], 'asked' => $asked];
    }

    /**
     * The same for a company as it stands on a day: of the period of the return that holds it.
     *
     * @return array{verdict: RuleVerdict, gaps: array<string, string>, left_open_by: list<string>, not_asked: string|null, asked: array<string, array<string, mixed>>}
     */
    public function besideOn(RuleVerdict $verdict, LegalEntity $entity, Jurisdiction $place, CarbonImmutable $day, ?FilingCycles $cycles = null): array
    {
        $period = $verdict->isNo() ? null : ($cycles ?? new FilingCycles($entity))
            ->periodOf($this->rule, (array) $this->version->outcome, (int) $place->id, $day)[0];

        return $this->beside($verdict, $entity, $place, $period?->start ?? $day, $period?->end ?? $day);
    }
}
