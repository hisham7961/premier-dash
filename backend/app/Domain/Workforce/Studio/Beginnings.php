<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Studio;

use App\Domain\Workforce\Staff\DepartmentDesk;
use App\Domain\Workforce\Staff\EmployeeDraft;
use App\Domain\Workforce\Staff\Template;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceOffice;
use App\Models\WorkforceTemplate;
use Illuminate\Support\Arr;

/**
 * What a new employee begins with: a role of the catalogue, a template of the office, or another employee of the office.
 * What was said goes before, then the template or the copied one, then the role, narrowed to what the company does.
 *
 * A copy is of terms alone. What the other one knows, did, was lent, was approved for and may spend stays with it, and
 * the copy goes the whole way from a draft.
 */
final readonly class Beginnings
{
    /** Terms of several words each: what is said of one leaves the others as they were. */
    private const PARTS = ['limits', 'budget', 'model', 'review', 'training'];

    public function __construct(private DepartmentDesk $departments) {}

    /**
     * What was asked for, as the draft that is written. It names one beginning: a role, a template, somebody to copy,
     * a shared one, or none of them.
     *
     * @param  array<string, mixed>  $asked  role, template_id, copy_of_deployment_id, shared_employee_id, kind, for_user_id, look, place, terms and the names
     * @return array{0: EmployeeDraft, 1: list<string>}
     */
    public function asked(WorkforceOffice $office, array $asked): array
    {
        $template = isset($asked['template_id']) ? WorkforceTemplate::query()->find($asked['template_id']) : null;
        $copied = isset($asked['copy_of_deployment_id']) ? WorkforceDeployment::query()->with(['employee', 'version'])->find($asked['copy_of_deployment_id']) : null;
        $role = $template?->role_key ?? $copied?->employee->template_key ?? $asked['role'] ?? null;
        $usual = match (true) {
            TemplateCatalogue::get($role)?->forOnePerson === true => WorkforceEmployee::PERSONAL,
            $office->isOfAGroup() => WorkforceEmployee::GROUP,
            default => WorkforceEmployee::DEDICATED,
        };
        // Asked by an address its numbers are text.
        $number = static fn (string $of): ?int => isset($asked[$of]) ? (int) $asked[$of] : null;
        $said = new EmployeeDraft(
            template: $asked['role'] ?? null, kind: $asked['kind'] ?? $usual, shared: $number('shared_employee_id'),
            words: Arr::only($asked, ['name_en', 'name_ar', 'title_en', 'title_ar', 'about_en', 'about_ar']),
            look: $asked['look'] ?? null, forUser: $number('for_user_id'), place: $asked['place'] ?? [], terms: $asked['terms'] ?? [],
        );

        return match (true) {
            count(array_filter(Arr::only($asked, ['role', 'template_id', 'copy_of_deployment_id', 'shared_employee_id']), static fn (mixed $one): bool => $one !== null)) > 1 => [$said, ['begin_from_one']],
            isset($asked['template_id']) => $template === null ? [$said, ['template_is_not_there']] : $this->ofATemplate($template, $said),
            isset($asked['copy_of_deployment_id']) => $copied === null ? [$said, ['employee_is_not_here']] : $this->ofACopy($copied, $said),
            default => [$this->ofARole($office, $said), []],
        };
    }

    private function ofARole(WorkforceOffice $office, EmployeeDraft $said): EmployeeDraft
    {
        // Which data an activity has stays with the skills. Here it is only said what the employee is for.
        $fits = $said->shared === null ? TemplateCatalogue::get($said->template)->fits ?? [] : [];
        $activities = $fits === [] ? [] : array_values(array_intersect($fits, $this->departments->activities($office)));

        return $activities === [] ? $said : $this->with($said, ['terms' => $said->terms + ['activities' => $activities]]);
    }

    /** @return array{0: EmployeeDraft, 1: list<string>} */
    private function ofATemplate(WorkforceTemplate $template, EmployeeDraft $said): array
    {
        $words = $template->only(['title_en', 'title_ar', 'about_en', 'about_ar']);
        $said = $this->placed($said, $template->department_key);

        return [
            $this->over($this->with($said, ['writtenBefore' => Templates::version($template)->writers()]), Templates::termsOf($template), TemplateCatalogue::get($template->role_key), ['what' => 'template', 'id' => (int) $template->id, 'version' => $template->version], $words),
            $template->archived_at === null ? [] : ['template_is_closed'],
        ];
    }

    /** @return array{0: EmployeeDraft, 1: list<string>} */
    private function ofACopy(WorkforceDeployment $of, EmployeeDraft $said): array
    {
        $version = $of->version ?? $of->versions()->first();
        $employee = $of->employee;
        $words = $employee->only(['title_en', 'title_ar', 'about_en', 'about_ar']);
        $said = isset($said->place['department_id']) || $of->department_id === null ? $said : $this->with($said, ['place' => ['department_id' => (int) $of->department_id] + $said->place]);

        return [
            $this->over($this->with($said, ['writtenBefore' => $version?->writersUnapproved() ?? []]), Templates::withoutPeople($version?->terms ?? []), TemplateCatalogue::get($employee->template_key), ['what' => 'copy', 'id' => (int) $of->id, 'version' => $version?->number], $words),
            array_keys(array_filter([
                'copy_has_no_name' => trim(($said->words['name_en'] ?? '').($said->words['name_ar'] ?? '')) === '',
                'assistants_are_not_copied' => $employee->kind === WorkforceEmployee::PERSONAL,
            ])),
        ];
    }

    /**
     * @param  array<string, mixed>  $terms
     * @param  array<string, int|string|null>  $from
     * @param  array<string, string|null>  $words
     */
    private function over(EmployeeDraft $said, array $terms, ?Template $role, array $from, array $words): EmployeeDraft
    {
        $said = $this->with($said, ['template' => $role?->key, 'begunFrom' => $from]);

        foreach ($said->terms as $key => $one) {
            $terms[$key] = in_array($key, self::PARTS, true) && is_array($one) ? $one + ($terms[$key] ?? []) : $one;
        }

        foreach (['title', 'about'] as $what) {
            // A word of one's own in one language is not mixed with that of the template in the other.
            if (trim(($said->words[$what.'_en'] ?? '').($said->words[$what.'_ar'] ?? '')) !== '') {
                unset($words[$what.'_en'], $words[$what.'_ar']);
            }
        }

        return $this->with($said, ['words' => array_filter($said->words, static fn (?string $one): bool => trim((string) $one) !== '') + $words, 'terms' => $terms]);
    }

    private function placed(EmployeeDraft $said, ?string $department): EmployeeDraft
    {
        $open = $department === null || isset($said->place['department_id']) ? null : WorkforceDepartment::query()->where('key', $department)->whereNull('archived_at')->value('id');

        return $open === null ? $said : $this->with($said, ['place' => ['department_id' => (int) $open] + $said->place]);
    }

    /** @param  array<string, mixed>  $changes  by what the draft calls them */
    private function with(EmployeeDraft $said, array $changes): EmployeeDraft
    {
        return new EmployeeDraft(...array_replace(get_object_vars($said), $changes));
    }
}
