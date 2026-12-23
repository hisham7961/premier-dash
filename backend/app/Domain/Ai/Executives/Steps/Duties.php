<?php

declare(strict_types=1);

namespace App\Domain\Ai\Executives\Steps;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\ExecutiveRoles;
use App\Domain\Ai\Executives\ExecutiveStep;
use App\Domain\Ai\Executives\StepAt;
use App\Domain\Ai\Executives\StepTold;
use App\Domain\Legal\Officer\OfficerWords;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Domain\Legal\Workspace\ObligationReading;
use App\Domain\Legal\Workspace\StandingReading;
use App\Models\Jurisdiction;

/**
 * The compliance officer: what the record and the rules in force say this entity owes.
 *
 * What nobody could decide is its own finding, beside what is late and what falls due. It is never left
 * out and never taken for a duty that does not apply.
 */
final readonly class Duties implements ExecutiveStep
{
    public function __construct(private StandingReading $standing, private ObligationReading $duties) {}

    public function key(): string
    {
        return 'duties';
    }

    public function role(): string
    {
        return ExecutiveRoles::COMPLIANCE_OFFICER;
    }

    public function task(): string
    {
        return 'legal_obligations';
    }

    public function needs(): array
    {
        return [Permissions::LEGAL_VIEW];
    }

    public function opens(): array
    {
        return [];
    }

    public function take(StepAt $at): StepTold
    {
        // Kept, and read later by everybody who may read the review, so it says that a registration with a
        // tax authority ended and never which.
        $standing = $this->standing->read($at->today, RegistrationDisclosure::visibleTo(null));
        $duties = $this->duties->read((int) $at->run->days_ahead, $at->today);
        $told = (new StepTold('obligations'))->restsOn(array_map(
            static fn (array $duty): ?int => $duty['rule_version']['version_id'] ?? null,
            [...$duties['overdue'], ...$duties['upcoming'], ...$duties['undecided']],
        ));
        $places = Jurisdiction::query()->get(['id', 'code', 'name', 'name_ar'])->keyBy('code');

        foreach (['overdue' => 'duty_overdue', 'upcoming' => 'duty_due', 'undecided' => 'duty_not_decided'] as $list => $code) {
            foreach ($duties[$list] as $duty) {
                $told->found($code, [
                    'what' => self::topic((string) $duty['topic']),
                    'period' => (string) $duty['period_key'],
                    'place' => self::placeOf($places->get((string) $duty['jurisdiction'])),
                    'on' => $duty['due_on'],
                ], $list === 'undecided' ? StepTold::UNKNOWN : StepTold::OPEN, ['kind' => 'legal_obligation', 'id' => $duty['obligation_id']]);
            }
        }

        if ($duties['undecided'] !== []) {
            $told->doubt('duties_not_decided', ['count' => count($duties['undecided'])]);
        }

        if (($duties['counts']['nothing_recorded'] ?? 0) > 0) {
            $told->doubt('duties_nothing_recorded', ['count' => $duties['counts']['nothing_recorded']]);
        }

        foreach ($standing['coverage_unknown'] as $uncovered) {
            $place = $uncovered['jurisdiction_id'] === null ? null : $places->firstWhere('id', $uncovered['jurisdiction_id']);
            $told->found($place === null ? 'no_place_on_record' : 'no_law_on_file', ['place' => self::placeOf($place)], StepTold::UNKNOWN);
            $told->doubt($place === null ? 'no_place_on_record' : 'no_law_on_file:'.$place->code, ['place' => self::placeOf($place)]);
        }

        foreach ($standing['gaps'] as $gap) {
            $with = ['place' => self::placeOf($places->get((string) $gap['jurisdiction']))];

            if ($gap['gap'] === 'registration_lapsed') {
                $told->found('registration_lapsed', $with + ['what' => $gap['detail'] === StandingReading::SOME_TAX
                    ? array_combine(['en', 'ar'], RegistrationDisclosure::called())
                    : ['en' => OfficerWords::registration($gap['detail'], 'en'), 'ar' => OfficerWords::registration($gap['detail'], 'ar')],
                ], StepTold::OPEN);
            } else {
                $told->found('not_registered', $with + ['what' => self::topic((string) $gap['topic'])], StepTold::OPEN);
            }
        }

        return $told;
    }

    /** @return array{en: string, ar: string} */
    public static function topic(string $topic): array
    {
        return RuleCitation::topics()[$topic] ?? ['en' => $topic, 'ar' => $topic];
    }

    /** @return array{en: string, ar: string} */
    public static function placeOf(?Jurisdiction $place): array
    {
        return $place === null
            ? ['en' => OfficerWords::plain('nowhere_stated', 'en'), 'ar' => OfficerWords::plain('nowhere_stated', 'ar')]
            : ['en' => (string) $place->name, 'ar' => (string) ($place->name_ar ?: $place->name)];
    }
}
