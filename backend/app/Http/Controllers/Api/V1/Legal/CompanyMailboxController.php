<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\Correspondence\Mailbox\Mailboxes;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Http\Controllers\Controller;
use App\Models\CompanyMailbox;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Which company's mailbox may be read for official letters, and whether any can be.
 *
 * None can. The authorisation is recorded, and every answer says that no mail service is connected,
 * because a mailbox that shows nothing would be taken for one with nothing in it.
 */
final class CompanyMailboxController extends Controller
{
    public function __construct(private readonly Mailboxes $mailboxes) {}

    public function index(Request $request): JsonResponse
    {
        $rows = CompanyMailbox::query()
            ->with(['company:id,name', 'authoriser:id,name'])
            ->orderBy('company_id')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => $rows->map(fn (CompanyMailbox $mailbox): array => $this->present($mailbox, $request))->all(),
            'meta' => $this->connection() + [
                'may_authorise' => $request->user()->hasPermission(Permissions::LEGAL_MANAGE_SETTINGS),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required', 'integer'],
            'address' => ['required', 'string', 'email', 'max:255'],
        ]);

        [$mailbox, $problems] = $this->mailboxes->authorise((int) $data['company_id'], (string) $data['address'], $request->user());

        return $mailbox === null
            ? $this->refused($problems, 422)
            : response()->json(['data' => $this->present($mailbox->load(['company:id,name', 'authoriser:id,name']), $request), 'meta' => $this->connection()], 201);
    }

    public function withdraw(Request $request, CompanyMailbox $mailbox): JsonResponse
    {
        [$withdrawn, $problems] = $this->mailboxes->withdraw($mailbox, $request->user());

        return $withdrawn === null
            ? $this->refused($problems, 422)
            : response()->json(['data' => $this->present($withdrawn->load(['company:id,name', 'authoriser:id,name']), $request), 'meta' => $this->connection()]);
    }

    /** What has arrived. A refusal while nothing is connected, and never an empty list instead. */
    public function messages(CompanyMailbox $mailbox): JsonResponse
    {
        [$messages, $problems] = $this->mailboxes->arrived($mailbox);

        return $messages === null
            ? $this->refused($problems, 409)
            : response()->json(['data' => $messages, 'meta' => $this->connection()]);
    }

    /** @return array<string, mixed> */
    private function present(CompanyMailbox $mailbox, Request $request): array
    {
        $shown = DocumentDisclosure::visibleTo($request->user())->parties;

        return [
            'id' => (int) $mailbox->id,
            'company_id' => (int) $mailbox->company_id,
            'company' => $mailbox->company?->name,
            'address' => $shown ? (string) $mailbox->address : DocumentDisclosure::MASK,
            'masked' => ! $shown,
            'state' => (string) $mailbox->state,
            'authorised_by' => $mailbox->authoriser?->name,
            'authorised_at' => $mailbox->authorised_at?->toIso8601String(),
            'withdrawn_at' => $mailbox->withdrawn_at?->toIso8601String(),
        ];
    }

    /** @return array{connected: bool, blocked_by: ?string, note: ?string, note_ar: ?string} */
    private function connection(): array
    {
        $blocked = $this->mailboxes->blockedBy();

        return [
            'connected' => $blocked === null,
            'blocked_by' => $blocked,
            'note' => $blocked === null ? null : 'No mail service is connected, so no mailbox is being read. Letters are recorded by hand.',
            'note_ar' => $blocked === null ? null : 'لا توجد خدمة بريد مرتبطة، ولذلك لا يُقرأ أي صندوق بريد. تُسجَّل الرسائل يدوياً.',
        ];
    }

    /** @param  list<string>  $problems */
    private function refused(array $problems, int $status): JsonResponse
    {
        $silent = in_array('not_connected:mailbox', $problems, true);

        return response()->json([
            'message' => $silent
                ? 'This mailbox was not read, because no mail service is connected. That says nothing about whether letters have arrived.'
                : 'This could not be done to the mailbox.',
            'message_ar' => $silent
                ? 'لم يُقرأ هذا الصندوق لعدم وجود خدمة بريد مرتبطة، ولا يعني ذلك عدم وصول رسائل.'
                : 'تعذّر تنفيذ هذا الإجراء على صندوق البريد.',
            'problems' => $problems,
        ], $status);
    }
}
