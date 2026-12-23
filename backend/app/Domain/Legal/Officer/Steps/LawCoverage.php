<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer\Steps;

use App\Domain\Access\Permissions;
use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Officer\OfficerTurn;
use App\Domain\Legal\Packs\Research\PlaceResearch;
use App\Domain\Legal\Packs\Research\TextsToRead;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\Jurisdiction;
use App\Models\LegalOfficerItem;

/**
 * Which of the places the entity answers to have law here that somebody approved, and a first reading of
 * the texts on file where nobody has drawn a rule from them.
 *
 * A place without approved law is said to have none, and nothing about it is guessed. Where its official
 * texts are on file a model is asked to draft their rules, on a subject the entity's own file speaks of
 * and at the cost of whoever turned paid research on. What comes back is a draft for two people to go
 * through. Where a text is missing, or the money, or a model, the run says which it was.
 */
final class LawCoverage implements OfficerStep
{
    /** How many readings one turn begins. The rest is left for the next one. */
    public const BEGUN_AT_ONCE = 2;

    public function __construct(
        private readonly RulesInForce $rules,
        private readonly TextsToRead $texts,
        private readonly PlaceResearch $research,
    ) {}

    public function key(): string
    {
        return 'law_coverage';
    }

    public function operation(): string
    {
        return AutonomyCatalogue::RESEARCH_THE_LAW;
    }

    public function part(): ?string
    {
        return null;
    }

    public function permissions(): array
    {
        return [Permissions::LEGAL_VIEW];
    }

    public function take(OfficerTurn $turn): void
    {
        $today = $turn->today->toDateString();
        $places = EntityJurisdictions::on($turn->entity, $today);
        $turn->read('jurisdiction', array_map(static fn (Jurisdiction $place): int => (int) $place->id, $places));

        if ($places === []) {
            $turn->couldNot('nowhere_on_record');

            return;
        }

        $off = Jurisdiction::idsSwitchedOff();
        $inUse = array_values(array_filter($places, static fn (Jurisdiction $place): bool => ! in_array((int) $place->id, $off, true)));
        $bare = array_values(array_filter($inUse, fn (Jurisdiction $place): bool => ! $this->rules->covers((int) $place->id, $today)));

        $turn->couldNot('place_switched_off', count($places) - count($inUse));
        $turn->couldNot('no_approved_law_there', count($bare));
        $this->read($turn, $inUse, $bare);
    }

    /**
     * @param  list<Jurisdiction>  $places
     * @param  list<Jurisdiction>  $bare  those among them without approved law
     */
    private function read(OfficerTurn $turn, array $places, array $bare): void
    {
        $waiting = $this->texts->waiting($turn->entity, $places, array_map(static fn (Jurisdiction $place): int => (int) $place->id, $bare), $turn->today);

        $turn->saw('subject_read_before', $waiting['read_before']);
        $turn->couldNot('no_text_on_file_there', $waiting['no_text']);
        $turn->couldNot('nothing_names_a_subject', $waiting['no_subject']);
        $turn->couldNot('reading_stopped_lately', $waiting['stopped']);

        if ($waiting['readings'] === []) {
            return;
        }

        [$payer, $why] = $this->texts->payer($turn->by);

        if ($payer === null) {
            $turn->couldNot((string) $why, count($waiting['readings']));

            return;
        }

        $begun = 0;
        $left = 0;

        foreach ($waiting['readings'] as ['place' => $place, 'subject' => $subject, 'texts' => $texts]) {
            if ($begun === self::BEGUN_AT_ONCE) {
                $left++;

                continue;
            }

            $made = $turn->make('rule_drafts', LegalOfficerItem::AS_A_DRAFT, function () use ($turn, $place, $subject, $texts, $payer): ?int {
                [$run, $problems] = $this->research->ask($place, $subject, $payer, $texts, $turn->by);

                foreach ($problems as $problem) {
                    // Somebody asked for the same thing and it is still being read.
                    $problem === 'already_asked' ? $turn->saw('reading_under_way', 1) : $turn->couldNot($problem);
                }

                return $run === null ? null : (int) $run->id;
            });

            $begun += (int) ($made !== null);
        }

        $turn->saw('reading_left_for_the_next_run', $left);
    }
}
