<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Skills;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Governance\WaysOut;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Skills\SkillLibrary;
use App\Domain\Workforce\Skills\SkillShown;
use App\Domain\Workforce\Skills\SkillStandings;
use App\Domain\Workforce\Skills\Told;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceSkill;
use App\Models\WorkforceSkillUse;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What can be used in one office now, by whom of its employees, and what cannot, why, and what can in its place. */
final class SkillsInAnOfficeController extends Controller
{
    private const RECENT = 20;

    private const DAYS = 30;

    public function __construct(private readonly SkillLibrary $library, private readonly SkillStandings $standings, private readonly SkillShown $shown) {}

    public function index(Request $request, WorkforceOffice $office): JsonResponse
    {
        $standings = $this->standings->in($office, $request->user());
        $holders = $this->holders();

        $rows = array_map(fn (Skill $one): array => $this->shown->line($one) + $this->stands($standings[$one->definition()->key]) + ['held_by' => count($holders[$one->definition()->key] ?? [])], array_values($this->library->all()));

        return response()->json(['data' => [
            'skills' => $rows, 'departments' => SkillShown::departments(array_merge(...array_column($rows, 'departments'))),
            'counts' => ['ready' => count(array_filter(array_column($standings, 'ready'))), 'all' => count($standings)],
        ]]);
    }

    public function show(Request $request, WorkforceOffice $office, string $skill): JsonResponse
    {
        /** @var User $reader */
        $reader = $request->user();
        $known = $this->library->get($skill) ?? throw (new ModelNotFoundException)->setModel(WorkforceSkill::class, [$skill]);
        // A use says for whom something was read. One's own is one's own; those of everybody are for whoever may read the trail.
        $ofAll = OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_VIEW_AUDIT, $office);
        $uses = WorkforceSkillUse::query()->where('skill_key', $skill)->when(! $ofAll, static fn ($all) => $all->where('on_behalf_of', $reader->id));

        return response()->json(['data' => $this->shown->whole($known) + $this->stands($this->standings->in($office, $reader)[$skill]) + [
            'holders' => $this->holders()[$skill] ?? [],
            'uses' => [
                'of' => $ofAll ? 'everybody' : 'yours', 'days' => self::DAYS, 'count' => (clone $uses)->where('used_at', '>=', now()->subDays(self::DAYS))->count(),
                'recent' => $uses->with(['deployment.employee'])->orderByDesc('used_at')->orderByDesc('id')->limit(self::RECENT)->get()->map(static fn (WorkforceSkillUse $one): array => [
                    'used_at' => $one->used_at->toIso8601String(), 'version' => $one->version, 'state' => $one->state, 'why' => $one->why, 'said' => $one->why === null ? null : Told::why($one->why),
                    'took_ms' => $one->took_ms, 'coverage' => $one->coverage, 'employee' => self::employee($one->deployment),
                ])->values(),
            ],
        ]]);
    }

    /**
     * @param  array{ready: bool, why: string|null, missing: list<string>, lacks: list<string>, instead: list<string>}  $standing
     * @return array<string, mixed>
     */
    private function stands(array $standing): array
    {
        return [
            'ready' => $standing['ready'], 'why' => $standing['why'], 'said' => $standing['why'] === null ? null : Told::because($standing['why'], $standing['missing']),
            'missing' => array_map(static fn (string $one): array => ['said' => Told::missing($one)] + WaysOut::need($one), $standing['missing']),
            'lacks' => array_map(SkillStandings::right(...), $standing['lacks']),
            'use_instead' => $this->shown->named($standing['instead']),
        ];
    }

    /** @return array<string, list<array<string, mixed>>> the employees of this office by the skills their version in force names */
    private function holders(): array
    {
        $holders = [];

        foreach (WorkforceDeployment::query()->with(['employee', 'version'])->whereNotNull('version_id')->where('state', '!=', WorkforceDeployment::RETIRED)->orderBy('id')->get() as $one) {
            foreach ((array) ($one->version?->terms['skills'] ?? []) as $held) {
                $now = $this->library->get((string) ($held['key'] ?? ''))?->definition()->version;

                if ($now !== null) {
                    $holders[$held['key']][] = ['deployment' => (int) $one->id, 'state' => $one->state, 'version' => (int) ($held['version'] ?? 0), 'is_older' => (int) ($held['version'] ?? 0) !== $now] + self::employee($one);
                }
            }
        }

        return $holders;
    }

    /** @return array{name: string, name_ar: string, title: string, title_ar: string}|null */
    private static function employee(?WorkforceDeployment $deployment): ?array
    {
        $who = $deployment?->employee;

        return $who === null ? null : ['name' => $who->name_en, 'name_ar' => $who->name_ar, 'title' => $who->title_en, 'title_ar' => $who->title_ar];
    }
}
