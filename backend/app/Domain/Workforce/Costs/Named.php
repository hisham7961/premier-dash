<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Costs;

use App\Domain\Research\Limits\RunAllowance;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\User;
use App\Models\WorkforceBudget;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceProject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** What the numbers and keys of the ledger are called, in both languages. Asked inside the office they belong to. */
final class Named
{
    /** @var array<string, array<array-key, array{en: string, ar: string}|null>> what was looked up once, null where it has no name */
    private array $known = [];

    public function __construct(private readonly SkillCatalogue $skills) {}

    /**
     * @param  list<int|string>  $keys
     * @return array<array-key, array{en: string, ar: string}> what has no name is left out
     */
    public function all(string $what, array $keys): array
    {
        $new = array_values(array_filter($keys, fn (int|string $key): bool => ! array_key_exists($key, $this->known[$what] ?? [])));

        if ($new !== []) {
            $this->known[$what] = $this->find($what, $new) + ($this->known[$what] ?? []) + array_fill_keys($new, null);
        }

        return array_filter(array_intersect_key($this->known[$what] ?? [], array_flip($keys)));
    }

    /**
     * @param  non-empty-list<int|string>  $keys
     * @return array<array-key, array{en: string, ar: string}>
     */
    private function find(string $what, array $keys): array
    {
        return match ($what) {
            'department' => WorkforceDepartment::query()->whereKey($keys)->get()->mapWithKeys(static fn (WorkforceDepartment $one): array => [(int) $one->id => self::pair($one->name_en, $one->name_ar)])->all(),
            'deployment' => $this->employees($keys),
            'project' => WorkforceProject::query()->whereKey($keys)->pluck('title', 'id')->map(static fn (string $title): array => self::pair($title, null))->all(),
            'order' => WorkforceOrder::query()->when(app(OfficeContext::class)->reader(), static fn (Builder $some, User $reader): Builder => $some->seenBy($reader))->whereKey($keys)->join('tasks', 'tasks.id', '=', 'workforce_orders.task_id')->pluck('tasks.title', 'workforce_orders.id')->map(static fn (?string $title): array => self::pair($title, $title))->all(),
            'model' => AiModel::query()->whereKey($keys)->get()->mapWithKeys(static fn (AiModel $one): array => [(int) $one->id => self::pair($one->name, $one->name_ar)])->all(),
            'provider' => $this->providers($keys),
            'skill' => array_filter(array_combine($keys, array_map(fn (int|string $key): ?array => $this->skills->get((string) $key)?->definition()->names, $keys))),
            'source' => self::known('strategy_spend.modules.', $keys),
            'role' => $this->roles($keys),
            default => [],
        };
    }

    /** @return array{en: string, ar: string} */
    public function provider(string $key): array
    {
        return $this->all('provider', [$key])[$key] ?? self::pair($key, $key);
    }

    /** @return array{en: string, ar: string} what a budget is for */
    public function budget(WorkforceBudget $budget): array
    {
        $of = $budget->scope === WorkforceBudget::OFFICE ? null : ($this->all($budget->scope, [$budget->target()])[$budget->target()] ?? self::pair((string) $budget->target(), null));
        $source = $budget->provider === null ? null : $this->provider($budget->provider);
        $say = static function (string $locale) use ($budget, $of, $source): string {
            $said = (string) __('workforce_cost.scopes.'.$budget->scope, ['name' => $of[$locale] ?? ''], $locale);

            return $source === null ? $said : (string) __('workforce_cost.one_source', ['work' => $said, 'source' => $source[$locale]], $locale);
        };

        return ['en' => $say('en'), 'ar' => $say('ar')];
    }

    /** @return list<string> the kinds of work somebody was made for here, by the key of the template */
    public function rolesIn(WorkforceOffice $office): array
    {
        return WorkforceEmployee::query()->withoutGlobalScopes()->whereIn('id', WorkforceDeployment::query()->where('office_id', $office->id)->select('employee_id'))
            ->whereNotNull('template_key')->distinct()->orderBy('template_key')->pluck('template_key')->all();
    }

    /** @return list<int> the projects something was asked for in here */
    public function projectsIn(WorkforceOffice $office): array
    {
        return WorkforceProject::query()->where('office_id', $office->id)->orderBy('id')->pluck('id')->map(intval(...))->all();
    }

    /**
     * @param  list<int|string>  $keys
     * @return array<string, array{en: string, ar: string}>
     */
    private function providers(array $keys): array
    {
        return AiProvider::query()->whereIn('key', $keys)->get()->mapWithKeys(static fn (AiProvider $one): array => [$one->key => self::pair($one->name, $one->name_ar)])->all()
            + (in_array(RunAllowance::PAID_SEARCH, $keys, true) ? [RunAllowance::PAID_SEARCH => self::pair((string) __('strategy_spend.paid_search', [], 'en'), (string) __('strategy_spend.paid_search', [], 'ar'))] : []);
    }

    /**
     * An employee is called by name and title together, because two of one name may work here.
     *
     * @param  list<int|string>  $keys
     * @return array<int, array{en: string, ar: string}>
     */
    private function employees(array $keys): array
    {
        return WorkforceDeployment::query()->whereKey($keys)->join('workforce_employees as who', 'who.id', '=', 'workforce_deployments.employee_id')
            ->get(['workforce_deployments.id', 'who.name_en', 'who.name_ar', 'who.title_en', 'who.title_ar'])
            ->mapWithKeys(static fn (WorkforceDeployment $one): array => [(int) $one->id => [
                'en' => implode(', ', array_filter([$one->name_en, $one->title_en])), 'ar' => implode('، ', array_filter([$one->name_ar, $one->title_ar])),
            ]])->all();
    }

    /**
     * The title those of one kind of work have here.
     *
     * @param  list<int|string>  $keys
     * @return array<string, array{en: string, ar: string}>
     */
    private function roles(array $keys): array
    {
        return DB::table('workforce_employees')->whereIn('template_key', $keys)->whereIn('id', WorkforceDeployment::query()->select('employee_id'))->orderByDesc('id')->get(['template_key', 'title_en', 'title_ar'])
            ->mapWithKeys(static fn (object $one): array => [(string) $one->template_key => self::pair($one->title_en, $one->title_ar)])->all();
    }

    /**
     * @param  list<int|string>  $keys
     * @return array<array-key, array{en: string, ar: string}>
     */
    private static function known(string $in, array $keys): array
    {
        return array_filter(array_combine($keys, array_map(static fn (int|string $key): ?array => __($in.$key, [], 'en') === $in.$key ? null : self::pair((string) __($in.$key, [], 'en'), (string) __($in.$key, [], 'ar')), $keys)));
    }

    /** @return array{en: string, ar: string} */
    private static function pair(?string $en, ?string $ar): array
    {
        return ['en' => (string) ($en ?? $ar), 'ar' => (string) ($ar ?? $en)];
    }
}
