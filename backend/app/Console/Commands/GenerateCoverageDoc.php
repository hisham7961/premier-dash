<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\WritesDownADocument;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Business\Profiles\BusinessActivity;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\PlaceSupport;
use App\Domain\Legal\Expansion\ExpansionDimension;
use App\Domain\Legal\Packs\FirstPlaces;
use App\Domain\Legal\Packs\PlaceCoverage;
use App\Domain\Legal\Rules\LawOnADay;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RuleWords;
use App\Models\CountryPack;
use Illuminate\Console\Command;

/**
 * Write down what is held of each country's law, apart from what the software can do with a law.
 *
 * A country on a list is easily read as a country that is covered. So the places are listed with what
 * is held of each, which in this repository is nothing, and the kinds of rule are listed with what is
 * worked out from each, which is the same everywhere. The noughts are written here and not counted,
 * because no database is read: `CountryBuilderTest` adds the places to an empty installation and
 * counts the same there.
 */
final class GenerateCoverageDoc extends Command
{
    use WritesDownADocument;

    private const WHERE = 'docs/v4/COUNTRY_RULE_COVERAGE.md';

    /** What a subject says of itself at each word. The first is the only one a page answers from. */
    private const SAYS = [
        LawOnADay::IN_FORCE => 'An approved version speaks on that day, and the pages answer from it.',
        LawOnADay::STARTS_LATER => 'A version is approved and applies from a day still to come. Until then nothing is answered from it.',
        LawOnADay::REVIEWED => 'A version was checked against its text, and somebody who may approve rules has not decided yet.',
        LawOnADay::DRAFTED => 'Somebody is writing it.',
        LawOnADay::RESEARCHED => 'Somebody is looking for the text.',
        LawOnADay::NO_LONGER => 'The last version was withdrawn or came to its end and nothing took its place. The one before it is not brought back.',
        LawOnADay::UNAVAILABLE => 'Somebody looked, and the text could not be obtained.',
        LawOnADay::UNSUPPORTED => 'Somebody looked, and the law is written in a way no kind of rule in section 3 can hold.',
        LawOnADay::NOTHING => 'Nobody has looked. It does not say that nothing is required.',
    ];

    /** @var array<string, array{string, list<string>}> what is worked out from a rule of each kind, and the parts of the centre that say it */
    private const TOLD = [
        RuleOutcome::APPLICABILITY => ['Whether a matter the law raises concerns this company at all', ['controls']],
        RuleOutcome::FILING_REQUIREMENT => ['A duty for each period, and the return that answers it', ['discovery', 'status', 'filings']],
        RuleOutcome::DUE_DATE => ['The last day of a duty, moved off a day off in the way the rule says', ['status', 'calendar']],
        RuleOutcome::REGISTRATION_THRESHOLD => ['How near a company’s sales are to a limit, and the duty to register once they pass it', ['thresholds', 'status', 'simulator']],
        RuleOutcome::EVENT_DUTY => ['A duty that starts when something is written down, such as a change of owners', ['discovery', 'status']],
        RuleOutcome::RENEWAL_CYCLE => ['When a licence has to be renewed, counted from its own last day', ['discovery', 'status', 'calendar']],
        RuleOutcome::RECORD_KEEPING => ['The duty to keep a record, and for how long', ['status', 'controls']],
        RuleOutcome::RATE => ['The tax on recorded sales, profits and payments, beside what the books recorded and never in its place', ['taxPosition', 'otherTaxes', 'filings', 'expansion', 'simulator']],
        RuleOutcome::EXEMPTION => ['A lower rate, or a duty that is not owed, with the reason', ['taxPosition', 'discovery', 'simulator']],
        RuleOutcome::DEDUCTIBLE_COST => ['Costs in the books that somebody should look at before the year’s tax is settled', ['audit']],
        RuleOutcome::LOSS_RELIEF => ['How long a loss is carried, and how much of a later profit it takes up', ['taxPosition']],
        RuleOutcome::PROFIT_DIVISION => ['How much of a profit each place taxes, where a business is in more than one, from what somebody recorded for the place', ['taxPosition', 'filings']],
        RuleOutcome::DOUBLE_TAX_RELIEF => ['What becomes of a profit another country has taxed as well: it is left out, or the tax paid there comes off, up to the limit the rule states', ['taxPosition', 'filings', 'crossBorder']],
        RuleOutcome::PENALTY => ['What being late or missing a duty could cost, never as a sum that is owed', ['risks', 'taxLedger', 'simulator']],
        RuleOutcome::CROSS_BORDER_TREATMENT => ['How a sale, a presence or a transfer across a border is treated, for a person to conclude', ['crossBorder']],
        RuleOutcome::PRODUCT_REQUIREMENT => ['What a market asks of a product: a paper, a line on its label, a limit on an ingredient', ['products']],
        RuleOutcome::MEETING_QUORUM => ['Whether enough of a company was at a meeting, and whether it was called in time', ['governance']],
        RuleOutcome::ENTITY_FORM => ['What each form of company asks of its owners, its capital and its manager', ['jurisdictions', 'entities', 'expansion']],
    ];

    /** @var list<array{string, string}> what is said in the document, and the test that would fail if it stopped being true */
    private const HELD_BY = [
        ['The places come with nothing of their law, and each is on the list and no more', 'tests/Feature/Legal/CountryBuilderTest.php'],
        ['A place with only invented rules has no law in force, earns no more than the word that the software was tried, and is given no share', 'tests/Feature/Legal/InventedLawStandsApartTest.php'],
        ['The highest word needs approved rules, a signature and an accepted filing', 'tests/Architecture/CapabilityRegisterTest.php'],
        ['Nothing can say how far a country has come beside its own packs', 'tests/Architecture/CoverageIsDerivedTest.php'],
        ['An activity no approved rule names is covered by none, and says why', 'tests/Feature/Legal/IndustryApiTest.php'],
        ['A subject with no approved rule is unknown for a company and never met', 'tests/Feature/Legal/ObligationStatusApiTest.php'],
        ['This document says what the registers say', 'tests/Architecture/CapabilityDocumentTest.php'],
    ];

    protected $signature = 'premier:coverage-doc {--output=} {--check : Say whether the document is up to date, and write nothing}';

    protected $description = 'Write what is held of each country’s law here, apart from what the software can do with a law';

    public function handle(): int
    {
        return $this->writtenDown(self::WHERE, implode("\n", [
            ...$this->opening(), ...$this->places(), ...$this->subjects(), ...$this->kinds(), ...$this->activities(), ...$this->compared(),
            ...$this->rising(), ...$this->reading(),
        ])."\n");
    }

    /** @return list<string> */
    private function opening(): array
    {
        return [
            '# Country and rule coverage',
            '',
            '*Written by `php artisan premier:coverage-doc` from the registers the screens read. Change those and',
            'write it again; an edit here is lost. Required by `docs/specifications/MASTER_V4.md` §34.*',
            '',
            'A country that was added is not a country that is covered. Two questions are kept apart:',
            '',
            '- **What is held of the law of a place?** What people put on record there and approved: section 1.',
            '- **What can the software do with a law?** The same for every place: sections 2 to 5.',
            '',
            'This repository holds no law. It has no official text, rule, rate, deadline or form of any country,',
            'so the answer to the first question is nothing for every place below, and only an installation can',
            'change it. Rules are also made up here, to try the software. They are marked as invented, counted by',
            'themselves and never as law, and no number of passing tests makes one of them say anything about a',
            'country.',
            '',
        ];
    }

    /** @return list<string> */
    private function places(): array
    {
        $places = FirstPlaces::all();
        $called = array_column($places, null, 'code');
        $subjects = count(CountryPack::TOPICS);
        // Just added: no rule, no signature, no filing, no text, and nothing tried.
        $word = PlaceSupport::worded(PlaceSupport::levelFor(false, false, false, false, false));
        $out = [
            '## 1. The places, and what is held of the law of each',
            '',
            sprintf('The page %s offers these %d to a new installation, and any other is typed in there. Each comes', $this->part('jurisdictions'), count($places)),
            'with its name, its level, the place it lies in and its time zone where it has one of its own. An',
            'empty pack is somewhere to write: it has no version, so its subject still reads '.self::quoted('standing.'.LawOnADay::NOTHING).'.',
            '',
            '| Place | Level | Lies in | Empty packs | Subjects with law in force | Packs of invented rules | Its word |',
            '|---|---|---|---|---|---|---|',
        ];

        foreach ($places as $place) {
            $out[] = sprintf(
                '| %s (%s) | %s | %s | %s | 0 of %d | 0 | %s |', $place['name'], $place['name_ar'], RuleWords::say('level.'.$place['level'])['en'],
                $place['within'] === null ? 'none' : $called[$place['within']]['name'], $place['with_packs'] ? $subjects : 'none yet', $subjects, $word['en'],
            );
        }

        return [
            ...$out, '',
            'The two counts are never added together. There is no percentage beside them either, because a share of',
            'a list of subjects says nothing about how much of a law is covered.',
            '',
        ];
    }

    /** @return list<string> */
    private function subjects(): array
    {
        $names = array_map(static fn (array $name): string => '- '.$name['en'].' ('.$name['ar'].')', array_values(RuleCitation::topics()));
        $out = [
            '## 2. The subjects of a place, and how each can stand',
            '',
            sprintf('The law of a place is kept in %d subjects, because a person is qualified for a subject and not for', count($names)),
            'a country:',
            '',
            ...$names,
            '',
            'On a given day each of them stands at one of these words. Only the first is law here.',
            '',
            '| Word | What it says |',
            '|---|---|',
        ];

        foreach (PlaceCoverage::STANDINGS as $standing) {
            // Two steps of the same wait, which a reader is told as one.
            if ($standing !== LawOnADay::VERIFIED) {
                $said = RuleWords::say('standing.'.$standing);
                $out[] = sprintf('| %s (%s) | %s |', $said['en'], $said['ar'], self::SAYS[$standing]);
            }
        }

        return [...$out, ''];
    }

    /** @return list<string> */
    private function kinds(): array
    {
        $out = [
            '## 3. What the software does with a rule of each kind',
            '',
            'Any place and any subject may hold any of them. Each was tried with invented rules, and none with a',
            'country’s law. Without an approved rule the pages named here say that it is not known, and never that',
            'nothing is due. How a rule is written and read is in `RULE_ENGINE_AND_SOURCE_VERSIONING.md`, and how a tax',
            'is worked out in `TAX_CALCULATION_AND_RECONCILIATION.md`.',
            '',
            '| Kind of rule | What is worked out from it | Said under |',
            '|---|---|---|',
        ];

        foreach (RuleOutcome::KINDS as $kind) {
            [$told, $parts] = self::TOLD[$kind];
            $said = RuleWords::say('kind.'.$kind);
            $out[] = sprintf('| %s (%s) | %s | %s |', $said['en'], $said['ar'], $told, implode(', ', array_map($this->part(...), $parts)));
        }

        return [...$out, ''];
    }

    /** @return list<string> */
    private function activities(): array
    {
        $activities = array_map(static fn (BusinessActivity $one): string => sprintf('| %s (%s) | 0 |', $one->label, $one->labelAr), array_values(ActivityRegistry::all()));

        return [
            '## 4. Forms of company, duties, periods and activities',
            '',
            'Which **forms of company** exist is law of a place, so none is listed. A form is known once an approved',
            'rule names it. Until then the form on a company’s record is a word somebody typed, and no limit is',
            'read from it.',
            '',
            'No **duty** is listed, nor a **period** it is owed for. A duty is found for one company, from an approved',
            'version and for a period of that company’s own calendar, and it names the version. One a person added',
            'without a rule is theirs, and makes no subject covered. A question about an earlier day is answered by',
            'the version of that day, or not at all.',
            '',
            'An **activity** can be chosen for a company the day it is on the list. That does not say that anybody',
            'read a country’s law on it. So for every pair of an activity and a country the page '.$this->part('industries').' says',
            'one of three things: that nobody researched it, that rules about it are recorded and none is in force,',
            'or that approved rules name it. It never says that the law is complete. Here every pair is at the first.',
            '',
            '| Activity | Rules in force that name it, in all places together |',
            '|---|---|',
            ...$activities,
            '',
        ];
    }

    /** @return list<string> */
    private function compared(): array
    {
        $from = static fn (string $point): string => match (true) {
            ExpansionDimension::isReadFromRules($point) => 'Approved rules, and nowhere else',
            $point === ExpansionDimension::FOREIGN_OWNERSHIP => 'A finding, and beside it the approved rules on each form of company',
            $point === ExpansionDimension::RISKS => 'A finding, and the approved rule on a penalty where it names one',
            default => 'A finding',
        };
        $points = ExpansionDimension::catalogue();

        return [
            '## 5. What two places are compared on',
            '',
            sprintf('The page %s sets places side by side on %d points. A finding is what somebody looked up, kept with', $this->part('expansion'), count($points)),
            'its day and its source. A point nobody looked up says so, and never reads as free, permitted or',
            'nothing to do. A place without approved rules answers none of them. No finding about any place is in',
            'this repository.',
            '',
            '| Point | Answered from | Held here, in all places together |',
            '|---|---|---|',
            ...array_map(static fn (string $point, array $said): string => sprintf('| %s (%s) | %s | 0 |', $said['en'], $said['ar'], $from($point)), array_keys($points), $points),
            '',
        ];
    }

    /** @return list<string> */
    private function rising(): array
    {
        $steps = static fn (array $all): string => implode(', ', array_map(static fn (string $step): string => lcfirst(RuleWords::say('step.'.$step)['en']), $all));
        $top = PlaceSupport::worded(PlaceSupport::CERTIFIED);

        return [
            '## 6. How a place rises',
            '',
            'By what people do, one step after another, and by nothing the software does:',
            '',
            '- a rule: '.$steps(['written', 'cited', 'compared', 'dated', 'tested', 'reviewed', 'asked', 'approved', 'in_force', 'published']).';',
            '- a rule a model proposed: the same, and before anything else '.$steps(['claimed']).';',
            '- a pack: '.$steps(['written', 'filled', 'dated', 'tried_out', 'reviewed', 'asked', 'approved', 'put_out']).'.',
            '',
            'Whoever asks for an approval is not the one who gives it. A pack that came in as a file starts as a',
            'draft, whatever it was where it came from. The five words a place can have, with what earns each, are',
            'in section 3 of `docs/LEGAL_CAPABILITIES.md`. The highest, '.$top['en'].' ('.$top['ar'].'), waits for three things',
            'this repository cannot supply: official texts, the signature of somebody qualified in the law of the',
            'place, and a filing its authority accepted.',
            '',
        ];
    }

    /** @return list<string> */
    private function reading(): array
    {
        return [
            '## 7. Where an installation reads its own coverage',
            '',
            'Its coverage is on its own pages, on the web and on the phone, and never in this document: this',
            'repository is public.',
            '',
            '| Question | Page | Address |',
            '|---|---|---|',
            sprintf('| How many subjects have law in force in each place, and how many packs are invented | %s | `/legal/jurisdictions` |', $this->part('jurisdictions')),
            '| One place subject by subject, on any day: what is in force, what is being written, the texts behind it, the day they were last checked, and the forms of company | The same, one place | `/legal/jurisdictions/{place}` |',
            sprintf('| The places, kinds of company, activities and subjects of our companies together: which are covered, which are not, and which nobody knows | %s | `/legal` |', $this->part('overview')),
            sprintf('| The word of each place, and what earned it | %s | `/legal/sources` |', $this->part('sources')),
            sprintf('| One activity in every country | %s | `/legal/industries/coverage` |', $this->part('industries')),
            sprintf('| What no approved rule covers for our companies | %s | `/legal/discovery` |', $this->part('discovery')),
            sprintf('| Each matter of tax for one company | %s | `/legal/tax-registrations/matters` |', $this->part('taxRegistrations')),
            '',
            '## 8. What keeps this true',
            '',
            '| What is said | The test that holds it |',
            '|---|---|',
            ...array_map(static fn (array $one): string => sprintf('| %s | `backend/%s` |', $one[0], $one[1]), self::HELD_BY),
        ];
    }

    /** A part of the centre as its menu calls it. One that is no longer there stops the document from being written. */
    private function part(string $key): string
    {
        return CapabilityRegister::find($key)?->called()['en'] ?? throw new \LogicException('No part of the centre is called '.$key);
    }

    private static function quoted(string $key): string
    {
        return '“'.RuleWords::say($key)['en'].'”';
    }
}
