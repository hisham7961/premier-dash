<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Academy;

use App\Domain\Ai\Attachments\Attachments;
use App\Domain\Workforce\Academy\Materials;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Academy\AddMaterialRequest;
use App\Http\Requests\Workforce\Academy\MaterialActRequest;
use App\Http\Resources\Workforce\AcademyAnswer;
use App\Models\AiAttachment;
use App\Models\WorkforceMaterial;
use App\Models\WorkforceOffice;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The papers an office teaches from. One that rests on what a reader may not see is not there for them. */
final class MaterialsController extends Controller
{
    use Told;

    private const WITH = ['maker:id,name', 'approver:id,name', 'reader:id,name', 'deployment.employee'];

    public function __construct(private readonly Materials $materials, private readonly Attachments $files, private readonly AcademyAnswer $answer) {}

    public function index(Request $request, WorkforceOffice $office): JsonResponse
    {
        $asked = $request->validate(['state' => ['nullable', 'string', Rule::in(WorkforceMaterial::STATES)], 'kind' => ['nullable', 'string', Rule::in(WorkforceMaterial::KINDS)], 'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        return self::page(WorkforceMaterial::query()->with(self::WITH)->when($asked['state'] ?? null, static fn ($q, $state) => $q->where('state', $state))->when($asked['kind'] ?? null, static fn ($q, $kind) => $q->where('kind', $kind))
            ->orderByDesc('id')->paginate((int) ($asked['per_page'] ?? 25)), fn (WorkforceMaterial $one): array => $this->answer->material($one, $office, $request->user()), ['today' => $this->answer->today($office), 'may' => self::mayTeach($request, $office)]);
    }

    public function show(Request $request, WorkforceOffice $office, WorkforceMaterial $material): JsonResponse
    {
        return self::told([], $this->whole($request, $office, $material));
    }

    public function store(AddMaterialRequest $request, WorkforceOffice $office): JsonResponse
    {
        $file = $request->file('file');
        [$made, $problems] = $this->materials->add($office, $request->safe()->except(['file', 'text']), $file === null ? null : fn (int $company): AiAttachment => $this->files->storeForLegalEntity($company, $request->user(), [], $file), $request->validated('text'), $request->user());

        return self::told($problems, fn (): array => $this->whole($request, $office, $made)(), 201);
    }

    public function act(MaterialActRequest $request, WorkforceOffice $office, WorkforceMaterial $material): JsonResponse
    {
        $said = $request->validated();
        $problems = match ($said['act']) {
            'read' => $this->materials->read($material, $said['text'] ?? null, (int) $said['lock_version'], $request->user()),
            'approve' => $this->materials->approve($material, $said['from'], $said['until'] ?? null, $said['in_short'] ?? null, (int) $said['lock_version'], $request->user()),
            'end' => $this->materials->end($material, $said['why'], (int) $said['lock_version'], $request->user()),
        };

        return self::told($problems, $this->whole($request, $office, $material));
    }

    /** @return Closure(): array<string, mixed> */
    private function whole(Request $request, WorkforceOffice $office, WorkforceMaterial $one): Closure
    {
        return fn (): array => $this->answer->wholeMaterial($one->load([...self::WITH, 'attachment']), $office, $request->user());
    }
}
