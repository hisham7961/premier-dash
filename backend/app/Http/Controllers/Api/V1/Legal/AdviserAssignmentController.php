<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\OutsideAdvisers;
use App\Domain\Legal\Advisers\AssignmentDesk;
use App\Domain\Reporting\ReportRunner;
use App\Http\Controllers\Controller;
use App\Http\Support\AskableRecords;
use App\Http\Support\AssignmentView;
use App\Http\Support\Refusal;
use App\Http\Support\RoomView;
use App\Models\AdviserAssignment;
use App\Models\LegalEntity;
use App\Models\ReportExport;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * What an adviser was given to see under one engagement: choosing it, reading the list and taking it back.
 *
 * The engagement was agreed to with its days, its kinds and what may be read of them. Within those one
 * person with the permission and their password gives a record at a time. An engagement of another
 * entity answers as one that does not exist, and so does a record of another.
 */
final class AdviserAssignmentController extends Controller
{
    private const WORDS = 'legal_advisers';

    public function __construct(
        private readonly AssignmentDesk $desk,
        private readonly AssignmentView $view,
        private readonly AskableRecords $records,
    ) {}

    public function index(Request $request, LegalEntity $entity, int $engagement): JsonResponse
    {
        /** @var User $reader */
        $reader = $request->user();
        $row = $this->of($entity, $engagement);

        return response()->json([
            'data' => $this->view->under($row, $reader),
            'meta' => ['choices' => $this->view->choices(), 'may_be_given' => $row->areas ?? [], 'may_allow_copies' => (bool) $row->may_take_copies],
        ]);
    }

    /** The records of one kind that this person could give, to choose from. */
    public function assignable(Request $request, LegalEntity $entity, int $engagement): JsonResponse
    {
        $row = $this->of($entity, $engagement);
        $asked = $request->validate([
            'kind' => ['required', Rule::in(array_keys(AdviserAssignment::AREA_OF))],
            'q' => ['sometimes', 'nullable', 'string', 'min:2', 'max:100'],
        ]);

        /** @var User $by */
        $by = $request->user();

        return response()->json([
            'data' => $this->records->assignable($asked['kind'], $row, $by, $asked['q'] ?? null),
            'meta' => ['opened' => in_array(AdviserAssignment::AREA_OF[$asked['kind']], $row->areas ?? [], true)],
        ]);
    }

    public function store(Request $request, LegalEntity $entity, int $engagement): JsonResponse
    {
        $row = $this->of($entity, $engagement);
        $asked = $request->validate([
            'kind' => ['required', Rule::in([...array_keys(AdviserAssignment::AREA_OF), AdviserAssignment::REGISTER])],
            'subject_ids' => ['required_unless:kind,'.AdviserAssignment::REGISTER, 'array', 'max:'.AssignmentDesk::MOST],
            'subject_ids.*' => ['integer', 'min:1', 'distinct'],
            'pages' => ['required_if:kind,'.AdviserAssignment::REGISTER, 'array', 'max:'.AssignmentDesk::MOST],
            'pages.*' => ['string', 'max:64', 'distinct'],
            'purpose' => ['nullable', 'string', 'max:500'],
            'until' => ['nullable', 'date_format:Y-m-d'],
        ]);

        /** @var User $by */
        $by = $request->user();
        $kind = (string) $asked['kind'];
        $isAPage = $kind === AdviserAssignment::REGISTER;
        $subjects = $isAPage ? array_values($asked['pages']) : array_values(array_map(intval(...), $asked['subject_ids']));

        // One of them that this person may not open is as unknown as one that does not exist, and none is given.
        $known = $isAPage ? array_filter($subjects, $this->view->isAPage(...)) : array_keys($this->records->mayGive($kind, $subjects, $row, $by));

        if (count($known) !== count($subjects)) {
            return Refusal::because(['subject_unknown'], self::WORDS);
        }

        [$given, $problems] = $this->desk->assign($by, $row->load('user'), $kind, $subjects, ['copies' => $request->boolean('copies')] + $asked);

        if ($problems !== []) {
            // A room says itself why it takes no guest.
            $ofTheRoom = $kind === 'data_room' && __(self::WORDS.'.problems.'.explode(':', $problems[0])[0]) === self::WORDS.'.problems.'.explode(':', $problems[0])[0];

            return Refusal::because($problems, $ofTheRoom ? RoomView::WORDS : self::WORDS);
        }

        // A file somebody outside was given is kept while they may open it.
        if ($kind === 'report') {
            ReportExport::query()->whereKey($subjects)->whereNull('held_for')->get()
                ->each(static fn (ReportExport $file) => app(ReportRunner::class)->hold($file, ReportExport::HELD_FOR_REVIEW));
        }

        return response()->json(['data' => $this->view->rows(new Collection($given), $by)], 201);
    }

    public function end(Request $request, LegalEntity $entity, int $engagement, AdviserAssignment $assignment): JsonResponse
    {
        $row = $this->of($entity, $engagement);
        abort_unless((int) $assignment->engagement_id === (int) $row->id && (int) $assignment->legal_entity_id === (int) $entity->id, 404);
        $asked = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        /** @var User $by */
        $by = $request->user();
        $problems = $this->desk->end($by, $assignment, $asked['reason']);

        return $problems !== []
            ? Refusal::because($problems, self::WORDS)
            : response()->json(['data' => $this->view->rows(new Collection([$assignment->refresh()]), $by)[0]]);
    }

    private function of(LegalEntity $entity, int $engagement): UserLegalEntityAccess
    {
        return OutsideAdvisers::engagementsFor((int) $entity->id)->findOrFail($engagement);
    }
}
