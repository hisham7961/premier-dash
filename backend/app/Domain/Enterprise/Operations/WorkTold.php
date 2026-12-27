<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Intelligence\Process\Template;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseHypothesis;
use App\Models\EnterpriseProcess;
use App\Models\EnterpriseTarget;
use App\Models\EnterpriseTargetException;
use App\Models\LegalEntity;
use App\Models\User;

/** What was said about how work runs, as the page where it is said shows it. Only of processes the reader may see. */
final readonly class WorkTold
{
    /** Versions, targets and thoughts that are over and still told. */
    private const PAST = 20;

    public function __construct(private Processes $processes) {}

    /** @return array<string, mixed> */
    public function page(LegalEntity $company, User $reader): array
    {
        $open = $this->processes->openTo($reader, $company);
        $versions = EnterpriseProcess::query()->with(['proposer', 'approver'])->where('legal_entity_id', $company->id)->whereIn('process', array_map(strval(...), array_keys($open)))->orderByDesc('version')->limit(300)->get()->groupBy('process');
        $targets = EnterpriseTarget::query()->with(['proposer', 'approver', 'owner', 'exceptions'])->where('legal_entity_id', $company->id)->whereIn('process', array_map(strval(...), array_keys($open)))->orderByRaw("state in ('proposed', 'approved') desc")->orderByDesc('id')->limit(200)->get();

        return [
            'processes' => array_values(array_map(function (string $process, $cases) use ($company, $versions): array {
                $its = $versions->get($process) ?? collect();
                $usual = Definition::over($cases->template(), $this->processes->agreed($company, $process)?->definition);

                return [
                    'key' => $process, 'name' => $this->processes->name($company, $process), 'is_told' => Processes::isTold($process),
                    'steps' => array_map(static fn (string $one): array => ['key' => $one, 'title' => Processes::step($process, $one)], self::steps($company, $process, $usual, $cases)),
                    'stands' => ($stands = $its->firstWhere('state', EnterpriseProcess::APPROVED)) === null ? null : self::version($stands), 'waits' => ($waits = $its->firstWhere('state', EnterpriseProcess::PROPOSED)) === null ? null : self::version($waits),
                    'before' => $its->whereIn('state', [EnterpriseProcess::ENDED, EnterpriseProcess::REFUSED])->take(self::PAST)->map(self::version(...))->values()->all(),
                ];
            }, array_map(strval(...), array_keys($open)), $open)),
            'closed' => count($this->processes->of($company)) - count($open), 'targets' => $targets->map(self::target(...))->all(), 'measures' => array_map(static fn (string $one): array => ['key' => $one, 'title' => Said::of('enterprise_ops.measures.'.$one), 'is_at_least' => in_array($one, EnterpriseTarget::AT_LEAST, true)], EnterpriseTarget::MEASURES),
            'people' => User::query()->where('is_active', true)->with(['role.permissions', 'permissionOverrides', 'companyAccess'])->orderBy('name')->get()->filter(static fn (User $one): bool => CompanyAuthority::holdsForEntity($one, Permissions::ENTERPRISE_VIEW_OPERATIONS, (int) $company->id))->map(static fn (User $one): array => ['id' => (int) $one->id, 'name' => $one->name])->values()->all(),
            'currency' => FigureNow::currencyOf($company), 'may_improve' => CompanyAuthority::holdsForEntity($reader, Permissions::ENTERPRISE_IMPROVE, (int) $company->id), 'least_people' => Template::LEAST_PEOPLE,
        ];
    }

    /** @return list<array<string, mixed>> what somebody thinks is behind something, the open ones first */
    public function thoughts(LegalEntity $company, User $reader, ?string $process = null): array
    {
        $open = array_map(strval(...), array_keys($this->processes->openTo($reader, $company)));

        return EnterpriseHypothesis::query()->with(['author', 'decider'])->where('legal_entity_id', $company->id)->whereIn('process', $process === null ? $open : array_intersect($open, [$process]))
            ->orderByRaw("state = 'open' desc")->orderByDesc('id')->limit(100)->get()->map(fn (EnterpriseHypothesis $one): array => $this->thought($one, $company))->all();
    }

    /** @return array<string, mixed> */
    public function thought(EnterpriseHypothesis $one, LegalEntity $company): array
    {
        $people = User::query()->whereIn('id', array_unique(array_column($one->evidence, 'by')))->pluck('name', 'id');

        return [
            'id' => (int) $one->id, 'process' => ['key' => $one->process, 'name' => $this->processes->name($company, $one->process)], 'state' => $one->state, 'thought' => $one->thought, 'test' => $one->test, 'result' => $one->result, 'tested_on' => $one->tested_on?->toDateString(),
            'evidence' => array_map(static fn (array $its): array => ['side' => $its['side'], 'said' => $its['said'], 'by' => $people->get($its['by']), 'at' => $its['at']], $one->evidence),
            'said_by' => $one->author?->name, 'said_at' => $one->created_at?->toIso8601ZuluString(), 'decided_by' => $one->decider?->name, 'lock_version' => (int) $one->lock_version,
        ];
    }

    /** @return array<string, mixed> */
    public static function version(EnterpriseProcess $one): array
    {
        return [
            'id' => (int) $one->id, 'version' => (int) $one->version, 'state' => $one->state, 'name' => $one->name, 'definition' => $one->definition, 'why' => $one->why, 'approval_id' => $one->approval_id,
            'said' => array_map(static fn (string $label, array $lines): array => ['label' => $label, 'lines' => array_map(static fn (array $its): string => $its[app()->getLocale()] ?? $its['en'], $lines)], array_keys($its = AgreedInWords::definition(Agreements::asked($one))), $its),
            'proposed_by' => $one->proposer?->name, 'proposed_at' => $one->proposed_at?->toIso8601ZuluString(), 'approved_by' => $one->approver?->name, 'approved_at' => $one->approved_at?->toIso8601ZuluString(), 'ended_at' => $one->ended_at?->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public static function target(EnterpriseTarget $one): array
    {
        $asked = Agreements::asked($one);

        return [
            'id' => (int) $one->id, 'process' => $one->process, 'measure' => $one->measure, 'version' => (int) $one->version, 'state' => $one->state, 'value' => $one->value, 'currency' => $one->currency === null ? null : trim($one->currency),
            'says' => AgreedInWords::target($asked)[app()->getLocale()], 'was' => AgreedInWords::was($asked)[app()->getLocale()] ?? null, 'was_from' => $one->was_from?->toDateString(), 'was_to' => $one->was_to?->toDateString(),
            'owner' => $one->owner?->name, 'from_day' => $one->from_day->toDateString(), 'until_day' => $one->until_day?->toDateString(), 'why' => $one->why, 'proposed_by' => $one->proposer?->name, 'approved_by' => $one->approver?->name, 'approval_id' => $one->approval_id,
            'exceptions' => $one->exceptions->map(self::exception(...))->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function exception(EnterpriseTargetException $one): array
    {
        return ['id' => (int) $one->id, 'from_day' => $one->from_day->toDateString(), 'until_day' => $one->until_day->toDateString(), 'why' => $one->why, 'is_over' => $one->ended_at !== null];
    }

    /**
     * The steps somebody can choose from. Of a process a source tells, they are those that were told: nobody has to guess
     * how the source spells them.
     *
     * @return list<string>
     */
    private static function steps(LegalEntity $company, string $process, Template $usual, Cases\MakesCases $cases): array
    {
        return $cases instanceof Cases\EventsTold
            ? array_values(array_unique([...$usual->steps, ...$cases->told($company, now()->subDays(Looks::BACK)->toDateString(), now()->addDay()->toDateString())]))
            : $usual->steps;
    }
}
