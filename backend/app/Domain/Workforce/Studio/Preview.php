<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Studio;

use App\Domain\Access\Permissions as P;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Costs\Outlook;
use App\Domain\Workforce\Governance\Acts;
use App\Domain\Workforce\Governance\Resolver;
use App\Domain\Workforce\Governance\Verdict;
use App\Domain\Workforce\Governance\WaysOut;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Skills\SkillDesk;
use App\Domain\Workforce\Skills\SkillStandings;
use App\Domain\Workforce\Skills\Told;
use App\Domain\Workforce\Staff\Terms;
use App\Models\LegalEntity;
use App\Models\StrategyBrand;
use App\Models\User;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceOffice;

/**
 * What an employee of a version may do, see and cost once it works, for the person who asks. Every line comes from the
 * place that decides it when work is done: the resolver of acts, the standing of skills, the terms, the ledger. It is
 * told so that somebody can judge a version, and lets nobody do anything.
 */
final readonly class Preview
{
    public function __construct(private Resolver $resolver, private SkillCatalogue $skills, private SkillStandings $standings, private Outlook $outlook) {}

    /** @return array<string, mixed> */
    public function of(WorkforceDeploymentVersion $version, WorkforceOffice $office, User $reader): array
    {
        $terms = Terms::read($version->terms);
        $does = $this->does($version, $office, $reader);
        $sees = $this->sees($terms, $office, $reader);
        $costs = $this->costs($terms, $office, $reader);

        return [
            'level' => ['level' => $terms->level, 'name' => (string) __('workforce_gov.levels.'.$terms->level.'.name', [], 'en'), 'name_ar' => (string) __('workforce_gov.levels.'.$terms->level.'.name', [], 'ar')],
            'does' => $does, 'never' => array_map(static fn (string $act): array => self::said('workforce_gov.never', $act), Acts::NEVER),
            'skills' => $this->skills($version, $terms, $office, $reader),
            'sees' => $sees, 'costs' => $costs,
            'says' => array_map(static fn (string $language): array => self::inWords($language, $does, $sees, $costs), ['en' => 'en', 'ar' => 'ar']),
        ];
    }

    /** @return list<array<string, mixed>> each act, asked for by this person, on a schedule, and by itself */
    private function does(WorkforceDeploymentVersion $version, WorkforceOffice $office, User $reader): array
    {
        return array_map(fn (string $act): array => self::said('workforce_gov.acts', $act) + array_map(
            fn (?string $kind): array => self::verdict($this->resolver->wouldBe($version, $reader, $office, $act, null, $kind)),
            ['asked' => null, 'on_schedule' => 'scheduled', 'by_itself' => 'self_initiated'],
        ), Acts::all());
    }

    /** @return list<array<string, mixed>> */
    private function skills(WorkforceDeploymentVersion $version, Terms $terms, WorkforceOffice $office, User $reader): array
    {
        $standings = $this->standings->in($office, $reader);

        return array_map(function (string $key) use ($version, $standings, $office, $reader): array {
            $skill = $this->skills->get($key);
            $is = $skill?->definition();
            $stands = $standings[$key] ?? ['ready' => false, 'why' => 'skill_not_known', 'missing' => [], 'lacks' => [], 'instead' => []];
            $may = $skill === null ? Verdict::refused('act_not_known') : $this->resolver->wouldBe($version, $reader, $office, SkillDesk::actOf($skill), $is);
            $why = $stands['why'] === null ? null : Told::because($stands['why'], $stands['missing']);

            return [
                'key' => $key, 'name' => $is?->names['en'], 'name_ar' => $is?->names['ar'], 'purpose' => $is?->purpose['en'], 'purpose_ar' => $is?->purpose['ar'],
                'effect' => $is?->effect, 'review' => $is?->review, 'cost' => $is?->cost, 'data' => $is?->data,
                // Whether it can be used here now, and whether this version would be let use it.
                'ready' => $stands['ready'], 'why' => $stands['why'], 'said' => $why['en'] ?? null, 'said_ar' => $why['ar'] ?? null,
                'missing' => array_map(Told::missing(...), $stands['missing']), 'ways' => array_map(WaysOut::need(...), $stands['missing']), 'lacks' => array_map(SkillStandings::right(...), $stands['lacks']), 'may' => self::verdict($may),
                // Its ceiling is short of what the skill takes.
                'beyond' => array_map(SkillStandings::right(...), array_values(array_diff($skill === null ? [] : SkillDesk::takes($skill), Terms::read($version->terms)->permissions))),
            ];
        }, array_keys($terms->skills));
    }

    /** @return array<string, mixed> */
    private function sees(Terms $terms, WorkforceOffice $office, User $reader): array
    {
        $held = OfficesInReach::heldAt($reader, (int) $office->id);

        return [
            'companies' => LegalEntity::query()->whereKey($office->companyIds())->orderBy('id')->get()->map(static fn (LegalEntity $one): array => ['id' => (int) $one->id, 'name' => $one->displayName('en'), 'name_ar' => $one->displayName('ar')])->all(),
            'brands' => $terms->brands === [] ? [] : StrategyBrand::query()->whereKey($terms->brands)->orderBy('id')->get()->map(static fn (StrategyBrand $one): array => ['id' => (int) $one->id, 'name' => $one->name, 'name_ar' => $one->name_ar ?? $one->name])->all(),
            'activities' => array_values(array_filter(array_map(static fn (string $one): ?array => ($is = ActivityRegistry::get($one)) === null ? null : ['key' => $one, 'name' => $is->label, 'name_ar' => $is->labelAr], $terms->activities))),
            'sources' => array_map(static fn (string $one): array => self::said('workforce_studio.sources', $one), $terms->sources),
            // It never sees more than the person it works for. What they lack is said, since for them it works without it.
            'permissions' => array_map(static fn (string $one): array => SkillStandings::right($one) + ['you_hold' => in_array($one, $held, true)], $terms->permissions),
        ];
    }

    /** @return array<string, mixed> */
    private function costs(Terms $terms, WorkforceOffice $office, User $reader): array
    {
        $paid = array_values(array_filter(array_keys($terms->skills), fn (string $one): bool => ! in_array($this->skills->get($one)?->definition()->cost, [null, 'none'], true)));
        $sees = OfficesInReach::holdsFor($reader, P::WORKFORCE_VIEW_COSTS, $office);
        $pays = array_filter([$terms->budget['run'], $terms->budget['day'], $terms->budget['month']], static fn (?string $one): bool => $one !== null) !== [];

        return [
            // Without a budget of its own nothing is paid for it, whatever the office may spend.
            'pays' => $pays, 'budget' => $terms->budget, 'limits' => $terms->limits, 'model' => self::said('workforce_studio.models', $terms->modelPolicy), 'models' => $terms->models,
            'paid_skills' => array_map(fn (string $one): array => ['key' => $one, 'name' => $this->skills->get($one)?->definition()->names['en'], 'name_ar' => $this->skills->get($one)?->definition()->names['ar'], 'so_far' => $sees ? $this->outlook->ofASkill($office, $one) : null], $paid),
            // Of what was paid so far. The budget is a part of its terms, which everybody here reads.
            'shown' => $sees,
        ];
    }

    /** @return array{allowed: bool, needs_approval: bool, why: string|null, said: string|null, said_ar: string|null} */
    private static function verdict(Verdict $verdict): array
    {
        $said = static fn (string $language): ?string => $verdict->why === null ? null : (string) __('workforce_gov.why.'.$verdict->why, [], $language);

        return ['allowed' => $verdict->allowed, 'needs_approval' => $verdict->needsAnApproval(), 'why' => $verdict->why, 'said' => $said('en'), 'said_ar' => $said('ar')];
    }

    /**
     * @param  list<array<string, mixed>>  $does
     * @param  array<string, mixed>  $sees
     * @param  array<string, mixed>  $costs
     * @return list<string>
     */
    private static function inWords(string $language, array $does, array $sees, array $costs): array
    {
        $name = $language === 'ar' ? 'name_ar' : 'name';
        $list = static fn (array $of): string => implode($language === 'ar' ? '، ' : ', ', array_column($of, $name));
        $may = static fn (string $when): array => array_values(array_filter($does, static fn (array $one): bool => $one[$when]['allowed']));
        $say = static fn (string $key, array $with = []): string => (string) __('workforce_studio.says.'.$key, $with, $language);
        $asks = array_values(array_filter($does, static fn (array $one): bool => $one['asked']['needs_approval']));
        $without = array_values(array_filter($sees['permissions'], static fn (array $one): bool => ! $one['you_hold']));
        $most = array_filter(['run' => $costs['budget']['run'], 'day' => $costs['budget']['day'], 'month' => $costs['budget']['month']], static fn (?string $one): bool => $one !== null);

        return [
            $may('asked') === [] ? $say('does_nothing') : $say('asked', ['acts' => $list($may('asked'))]),
            ...($asks === [] ? [] : [$say('asks_first', ['acts' => $list($asks)])]),
            $may('on_schedule') === [] ? $say('begins_nothing') : $say('on_schedule', ['acts' => $list($may('on_schedule'))]),
            ...($may('by_itself') === [] ? [] : [$say('by_itself', ['acts' => $list($may('by_itself'))])]),
            $say('never'),
            $say('sees', ['companies' => $list($sees['companies'])]),
            ...($without === [] ? [] : [$say('without', ['permissions' => $list($without)])]),
            ...($most === [] ? [$say('pays_nothing')] : array_map(static fn (string $of): string => $say('most_'.$of, ['amount' => $costs['budget'][$of].' '.$costs['budget']['currency']]), array_keys($most))),
        ];
    }

    /** @return array{key: string, name: string, name_ar: string} */
    private static function said(string $group, string $key): array
    {
        return ['key' => $key, 'name' => (string) __($group.'.'.$key, [], 'en'), 'name_ar' => (string) __($group.'.'.$key, [], 'ar')];
    }
}
