<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer\Steps;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Discovery\CompanyLawResearch;
use App\Domain\Legal\Discovery\Discoveries;
use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\Fetch\Search\SourceSearches;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Officer\OfficerTurn;
use App\Domain\Legal\Packs\Research\PlaceResearch;
use App\Domain\Legal\Packs\Research\TextsToRead;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\Jurisdiction;
use App\Models\LegalOfficerItem;
use App\Models\LegalSourceFind;

/**
 * Which of the places the entity answers to have law here that somebody approved, a first reading of the
 * texts on file where nobody has drawn a rule from them, and a look for where the law is published where
 * no text is on file at all.
 *
 * A place without approved law is said to have none, and nothing about it is guessed. Where its official
 * texts are on file a model is asked to draft their rules, and where there are none the web is searched
 * for who publishes them. Both are about a subject the entity's own file speaks of, and at the cost of
 * whoever turned paid research on. What comes back is a draft for two people to go through, or a page for
 * one of them to make a source of. Where a text is missing, or the money, or a model, the run says which.
 */
final class LawCoverage implements OfficerStep
{
    /** How many readings one turn begins, and how many searches. The rest is left for the next one. */
    public const BEGUN_AT_ONCE = 2;

    public function __construct(
        private readonly RulesInForce $rules,
        private readonly TextsToRead $texts,
        private readonly PlaceResearch $research,
        private readonly SourceSearches $searches,
        private readonly Discoveries $discoveries,
        private readonly CompanyLawResearch $wishes,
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

        $waiting = $this->texts->waiting($turn->entity, $inUse, array_map(static fn (Jurisdiction $place): int => (int) $place->id, $bare), $turn->today);
        $turn->saw('subject_read_before', $waiting['read_before']);
        $turn->couldNot('no_text_on_file_there', $waiting['no_text']);
        $turn->couldNot('nothing_names_a_subject', $waiting['no_subject']);
        $turn->couldNot('reading_stopped_lately', $waiting['stopped']);

        $this->read($turn, $waiting['readings']);
        $this->lookFor($turn, $waiting['without_a_text']);
        $turn->saw('found_pages_waiting', LegalSourceFind::query()->where('state', LegalSourceFind::PROPOSED)
            ->whereHas('search', static fn ($search) => $search->whereIn('jurisdiction_id', array_map(static fn (Jurisdiction $place): int => (int) $place->id, $inUse)))
            ->count());
    }

    /** @param  list<array{place: Jurisdiction, subject: string, texts: list<int>}>  $readings */
    private function read(OfficerTurn $turn, array $readings): void
    {
        if ($readings === []) {
            return;
        }

        [$payer, $why] = $this->texts->payer($turn->by);

        if ($payer === null) {
            $turn->couldNot((string) $why, count($readings));

            return;
        }

        $begun = 0;
        $left = 0;

        foreach ($readings as ['place' => $place, 'subject' => $subject, 'texts' => $texts]) {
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

    /**
     * Has the web searched for where the law of a place is published.
     *
     * @param  list<array{place: Jurisdiction, subject: string}>  $wanted
     */
    private function lookFor(OfficerTurn $turn, array $wanted): void
    {
        $wanted = array_values(array_filter($wanted, fn (array $one): bool => $this->wishes->wants($turn->entity, (int) $one['place']->id, $one['subject'])));
        $walked = $this->discoveries->notWalked($wanted);
        $turn->saw('official_sites_being_walked', $walked['under_way']);
        $turn->couldNot('official_sites_not_read_lately', $walked['later']);

        // The sites of public bodies first, because they are the law's own and cost nothing.
        foreach (array_slice($walked['new'], 0, self::BEGUN_AT_ONCE) as ['place' => $place, 'subject' => $subject]) {
            $turn->make('law_discovery', LegalOfficerItem::AS_A_PROPOSAL, function () use ($turn, $place, $subject): ?int {
                [$walk] = $this->discoveries->ask($place, $subject, $turn->by, $turn->entity, true);

                return $walk === null ? null : (int) $walk->id;
            });
        }

        $turn->saw('official_sites_left_for_the_next_run', max(0, count($walked['new']) - self::BEGUN_AT_ONCE));
        $language = $this->wishes->languageOf($turn->entity);
        $wanted = SourceSearches::notLookedFor($walked['rest'], $language);
        $turn->saw('subject_looked_for_before', $wanted['before']);
        $turn->saw('search_under_way', $wanted['under_way']);
        $turn->couldNot('search_stopped_lately', $wanted['stopped']);

        if ($wanted['new'] === []) {
            return;
        }

        [$payer, $why] = $this->texts->whoPays($turn->by);

        // Off is how it is shipped. That no text is on file has been said, with where to have one looked for.
        if ($why === TextsToRead::OFF) {
            return;
        }

        if (! $this->wishes->of($turn->entity)->may_pay) {
            return;
        }

        if ($payer === null || $this->searches->missing($payer, $turn->entity) !== []) {
            $turn->couldNot($payer === null ? 'nobody_asks_for_a_search' : 'nothing_to_search_with', count($wanted['new']));

            return;
        }

        foreach (array_slice($wanted['new'], 0, self::BEGUN_AT_ONCE) as ['place' => $place, 'subject' => $subject]) {
            $turn->make('source_search', LegalOfficerItem::AS_A_PROPOSAL, function () use ($turn, $place, $subject, $language, $payer): ?int {
                // Somebody asking for the same thing at this moment gets there first, and that is one search.
                [$search] = $this->searches->ask($place, $subject, $language, $payer, $turn->by, $turn->entity);

                return $search === null ? null : (int) $search->id;
            });
        }

        $turn->saw('search_left_for_the_next_run', max(0, count($wanted['new']) - self::BEGUN_AT_ONCE));
    }
}
