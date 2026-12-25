<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Studio;

use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Domain\Workforce\Studio\Templates;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Studio\ChangeTemplateRequest;
use App\Http\Requests\Workforce\Studio\CloseTemplateRequest;
use App\Http\Requests\Workforce\Studio\MakeTemplateRequest;
use App\Http\Resources\Workforce\StudioAnswer;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/** The templates of one office. Those of the product stand in the catalogue and are nobody's to change. */
final class OfficeTemplatesController extends Controller
{
    use TellsTheStudio;

    private const WORDS = ['title_en', 'title_ar', 'about_en', 'about_ar'];

    public function __construct(private readonly Templates $templates, private readonly StudioAnswer $answer) {}

    public function index(Request $request, WorkforceOffice $office): JsonResponse
    {
        $closed = $request->boolean('closed');
        $rows = WorkforceTemplate::query()->with('maker')->when($closed, static fn ($all) => $all->whereNotNull('archived_at'), static fn ($all) => $all->whereNull('archived_at'))->orderBy('title_en')->orderBy('id')->get();

        return response()->json(['data' => $rows->map(static fn (WorkforceTemplate $one): array => StudioAnswer::template($one, $office, $request->user()))->all()]);
    }

    public function show(Request $request, WorkforceOffice $office, WorkforceTemplate $template): JsonResponse
    {
        return $this->after([], $office, $template, $request->user());
    }

    public function store(MakeTemplateRequest $request, WorkforceOffice $office): JsonResponse
    {
        $asked = $request->validated();
        [$from, $problems] = $this->from($asked);
        [$template, $problems] = $problems === [] ? $this->templates->add($office, Arr::only($asked, self::WORDS), (array) $request->input('terms', []), $from, $request->user()) : [null, $problems];

        return $template === null ? $this->refused($problems) : $this->after([], $office, $template, $request->user(), 201);
    }

    public function update(ChangeTemplateRequest $request, WorkforceOffice $office, WorkforceTemplate $template): JsonResponse
    {
        $asked = $request->validated();

        return $this->after($this->templates->change($office, $template, Arr::only($asked, self::WORDS), (array) $request->input('terms', []), $asked['lock_version'], $request->user()), $office, $template, $request->user());
    }

    /** It is offered no longer. Whoever was begun from it goes on. */
    public function close(CloseTemplateRequest $request, WorkforceOffice $office, WorkforceTemplate $template): JsonResponse
    {
        return $this->after($this->templates->close($office, $template, true, $request->integer('lock_version'), $request->user()), $office, $template, $request->user());
    }

    public function reopen(CloseTemplateRequest $request, WorkforceOffice $office, WorkforceTemplate $template): JsonResponse
    {
        return $this->after($this->templates->close($office, $template, false, $request->integer('lock_version'), $request->user()), $office, $template, $request->user());
    }

    /**
     * What it is written over, and nothing of who that was or what they did.
     *
     * @param  array<string, mixed>  $asked
     * @return array{0: array{role: string|null, department: string|null, terms: array<string, mixed>, words: array<string, string|null>}, 1: list<string>}
     */
    private function from(array $asked): array
    {
        $template = isset($asked['template_id']) ? WorkforceTemplate::query()->find($asked['template_id']) : null;
        $employee = isset($asked['deployment_id']) ? WorkforceDeployment::query()->with(['employee', 'version', 'department'])->find($asked['deployment_id']) : null;
        $role = TemplateCatalogue::get($asked['role'] ?? null);
        $department = $asked['department'] ?? $template?->department_key ?? $employee?->department?->key ?? $role?->department;
        $words = match (true) {
            $template !== null => $template->only(self::WORDS),
            $employee !== null => $employee->employee->only(self::WORDS),
            $role !== null => ['title_en' => $role->title['en'], 'title_ar' => $role->title['ar'], 'about_en' => $role->about['en'], 'about_ar' => $role->about['ar']],
            default => [],
        };

        foreach (['title', 'about'] as $what) {
            // A word of one's own in one language is not mixed with what it is taken from.
            if (trim(($asked[$what.'_en'] ?? '').($asked[$what.'_ar'] ?? '')) !== '') {
                unset($words[$what.'_en'], $words[$what.'_ar']);
            }
        }

        return [[
            'role' => $template?->role_key ?? $employee?->employee->template_key ?? $asked['role'] ?? null,
            // A department of one's own has no key, and a template then belongs to none.
            'department' => isset(TemplateCatalogue::DEPARTMENTS[$department]) ? $department : null,
            'terms' => match (true) {
                $template !== null => Templates::termsOf($template),
                $employee !== null => ($employee->version ?? $employee->versions()->first())->terms ?? [],
                default => $role?->terms() ?? [],
            },
            'words' => $words,
            'writers' => match (true) {
                $template !== null => Templates::version($template)->writers(),
                $employee !== null => ($employee->version ?? $employee->versions()->first())?->writersUnapproved() ?? [],
                default => [],
            },
        ], array_keys(array_filter([
            'begin_from_one' => count(array_filter(Arr::only($asked, ['role', 'template_id', 'deployment_id']), static fn (mixed $one): bool => $one !== null)) > 1,
            'template_is_not_there' => isset($asked['template_id']) && $template === null,
            'employee_is_not_here' => isset($asked['deployment_id']) && $employee === null,
            'department_not_known' => isset($asked['department']) && ! isset(TemplateCatalogue::DEPARTMENTS[$asked['department']]),
        ]))];
    }

    /** @param  list<string>  $problems */
    private function after(array $problems, WorkforceOffice $office, WorkforceTemplate $template, User $reader, int $status = 200): JsonResponse
    {
        return $problems === [] ? response()->json(['data' => $this->answer->wholeTemplate($template->refresh(), $office, $reader)], $status) : $this->refused($problems);
    }
}
