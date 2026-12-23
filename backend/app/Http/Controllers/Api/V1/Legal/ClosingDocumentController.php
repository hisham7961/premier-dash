<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Ai\Attachments\AttachmentRefused;
use App\Domain\Ai\Attachments\Attachments;
use App\Domain\Legal\Closing\ClosingDocuments;
use App\Domain\Legal\Closing\ClosingProblems;
use App\Http\Controllers\Controller;
use App\Http\Support\StoredFile;
use App\Models\ClosingDocument;
use App\Models\ClosingPeriod;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The files that support a close. */
class ClosingDocumentController extends Controller
{
    public function __construct(
        private readonly ClosingDocuments $documents,
        private readonly Attachments $attachments,
    ) {}

    public function index(Request $request, ClosingPeriod $period): JsonResponse
    {
        return response()->json(['data' => $this->documents->of($period, $this->user($request))]);
    }

    public function store(Request $request, ClosingPeriod $period): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file'],
            'item_key' => ['sometimes', 'nullable', 'string', 'max:64'],
        ]);

        $user = $this->user($request);
        $itemKey = $data['item_key'] ?? null;
        $problems = $this->documents->problemsAttaching($period, $itemKey, $user);

        if ($problems !== []) {
            return $this->refused($problems);
        }

        try {
            $file = $this->attachments->storeForClosingPeriod(
                (int) $period->id,
                $user,
                $period->book()->companyId,
                $request->file('file'),
            );
        } catch (AttachmentRefused $refused) {
            // It already says which kind of file this is and why it is not taken, in both languages.
            throw $refused->asValidation();
        }

        [$document, $problems] = $this->documents->attach($period, $file, $itemKey, $user);

        if ($document === null) {
            // The bytes arrived and the binding did not, so they go. Nothing would point at them.
            $file->delete();

            return $this->refused($problems);
        }

        return response()->json(['data' => $this->documents->payload($document->load(['attachment', 'attacher']), $user)], 201);
    }

    public function show(Request $request, int $document): JsonResponse
    {
        $user = $this->user($request);
        $row = $this->documents->find($document, $user);

        abort_if($row === null, 404);

        return response()->json(
            ['data' => $this->documents->payload($row, $user)],
            $this->documents->mayOpen($row, $user) ? 200 : 403,
        );
    }

    public function download(Request $request, int $document): StreamedResponse|JsonResponse
    {
        $user = $this->user($request);
        $row = $this->documents->find($document, $user);

        abort_if($row === null, 404);

        if (! $this->documents->mayOpen($row, $user)) {
            return response()->json(['data' => $this->documents->payload($row, $user)], 403);
        }

        $file = $row->attachment;

        abort_if($file === null, 404);

        [$bytes, $problem] = $file->toHandOver();

        if ($problem !== null) {
            if (StoredFile::isAFinding($problem)) {
                $this->documents->recordAltered($row, $problem, $user);
            }

            return StoredFile::refused($problem);
        }

        $this->documents->recordDownload($row, $user);

        return StoredFile::stream($file, (string) $bytes);
    }

    public function destroy(Request $request, ClosingDocument $document): JsonResponse
    {
        [$done, $problems] = $this->documents->remove($document, $this->user($request));

        return $done ? response()->json(['data' => ['removed' => true]]) : $this->refused($problems);
    }

    /** @param  list<string>  $problems */
    private function refused(array $problems): JsonResponse
    {
        return response()->json(['error' => 'unprocessable', 'problems' => $problems, 'details' => ClosingProblems::explain($problems)], 422);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
