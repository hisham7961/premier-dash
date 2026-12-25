<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Costs\Amounts;
use App\Domain\Workforce\Skills\Ways\AsksATool;
use App\Domain\Workforce\Skills\Ways\MakesAFile;
use App\Domain\Workforce\Skills\Ways\ReadsAStatement;
use App\Domain\Workforce\Skills\Ways\Way;

/**
 * The contract test a version passes before anybody may turn it on. It reads the definition and uses nothing: every
 * name is there in both languages, every right and every tool exists, the input closes itself against what was not
 * asked for, what costs says so, and whoever leaves something behind is looked at.
 */
final readonly class ContractCheck
{
    /** Names an input may not have: the scope is given by the desk and never said by whoever asks. */
    private const NEVER_TAKEN = ['office', 'office_id', 'user', 'user_id', 'on_behalf_of', 'permissions', 'companies', 'company_ids', 'legal_entity_id', 'token', 'password', 'secret', 'sql', 'url', 'command', 'model', 'domain', 'method'];

    public function __construct(private SkillCatalogue $catalogue, private ToolRegistry $tools) {}

    /** @return list<string> what it does not hold to, by key; none where it passed */
    public function of(Skill $skill): array
    {
        $is = $skill->definition();
        $found = array_filter([
            'has_no_name' => ! self::saysBoth($is->names) || ! self::saysBoth($is->purpose),
            'has_no_field' => $is->domains === [],
            'takes_what_it_does_not_name' => ($is->input['additionalProperties'] ?? true) !== false || ($is->input['type'] ?? null) !== 'object',
            'asks_for_a_field_it_does_not_take' => array_diff($is->input['required'] ?? [], array_keys($is->input['properties'] ?? [])) !== [],
            'takes_the_scope_from_outside' => array_intersect(array_keys($is->input['properties'] ?? []), self::NEVER_TAKEN) !== [],
            'does_not_say_what_it_gives' => ($is->output['type'] ?? null) !== 'object' || ! isset($is->output['properties']['figures'], $is->output['properties']['made']),
            'does_not_know_its_data' => ! in_array($is->data, [Classification::PUBLIC, Classification::INTERNAL, Classification::CONFIDENTIAL, Classification::RESTRICTED], true),
            'has_no_rights' => $is->permissions === [],
            'leaves_something_unseen' => $is->effect === 'draft' && $is->review === 'none',
        ]);

        return array_values(array_unique([...array_keys($found), ...($skill instanceof Ability ? $this->ofAnAbility($skill) : [])]));
    }

    /** @return list<string> */
    private function ofAnAbility(Ability $skill): array
    {
        $is = $skill->definition();
        // What it reads with is what it names: a right it leaves out is held back from everybody, whoever asks.
        $reads = SkillDesk::withWhatTheyStandOn($skill->mayUse());
        $found = [
            'its_rights_are_not_known' => array_diff($skill->mayUse(), Permissions::all()) !== [],
            'has_no_way' => $skill->ways === [] && $skill->piece === null,
            'its_alternative_is_not_there' => array_any($skill->instead, fn (string $one): bool => $one === $is->key || $this->catalogue->get($one) === null),
            'its_cost_is_not_known' => $is->cost === 'research' && $skill->atMost() == new Amounts,
            'reads_rows_that_stay_on_their_page' => array_any($skill->ways, static fn (Way $way): bool => $way instanceof ReadsAStatement && array_diff($way->reports(), ReadsAStatement::STATEMENTS) !== []),
            'its_report_needs_more_rights' => array_any($skill->ways, static fn (Way $way): bool => ($rests = self::rightsOfTheReports($way)) !== [] && array_diff([Permissions::REPORTS_VIEW, ...$rests], $reads) !== []),
            'its_figures_need_more_rights' => array_diff(array_merge(...array_map(static fn (string $right): array => Permissions::figuresNeed($right), $skill->mayUse())), $reads) !== [],
            'its_need_is_not_known' => array_any($is->needs, static fn (string $one): bool => ! in_array($one, OfficeNeeds::ALL, true) && ! str_starts_with($one, OfficeNeeds::ACTIVITY)),
        ];

        foreach ($skill->ways as $way) {
            if ($way instanceof AsksATool) {
                $right = $this->tools->permissionOf($way->tool());
                $found['its_tool_is_not_there'] = ($found['its_tool_is_not_there'] ?? false) || ! $this->tools->has($way->tool());
                $found['its_tool_needs_more_rights'] = ($found['its_tool_needs_more_rights'] ?? false) || ($right !== null && ! in_array($right, $skill->mayUse(), true));
            }
        }

        return array_keys(array_filter($found));
    }

    /**
     * Every right the reports of a way ask for or open more with.
     *
     * @return list<string>
     */
    private static function rightsOfTheReports(Way $way): array
    {
        return array_merge([], ...match (true) {
            $way instanceof ReadsAStatement => array_map(static fn (string $id): array => ReportCatalogue::get($id)->opensWith(), $way->reports()),
            $way instanceof MakesAFile => array_map(static fn (string $id): array => ReportCatalogue::get($id)->fileOpensWith(), MakesAFile::reports()),
            $way instanceof AsksATool => [$way->report()?->opensWith() ?? []],
            default => [],
        });
    }

    /** @param  array<string, string>  $words */
    private static function saysBoth(array $words): bool
    {
        return array_all(['en', 'ar'], static fn (string $language): bool => trim($words[$language] ?? '') !== '' && ! str_starts_with($words[$language], 'workforce_skills.'));
    }
}
