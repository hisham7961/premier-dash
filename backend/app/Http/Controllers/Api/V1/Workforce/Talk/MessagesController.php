<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Talk;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\WhoIsMeant;
use App\Domain\Workforce\Talk\MessageDraft;
use App\Domain\Workforce\Talk\MessageList;
use App\Domain\Workforce\Talk\Messages;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Talk\ListMessagesRequest;
use App\Http\Requests\Workforce\Talk\MessageRules;
use App\Http\Requests\Workforce\Talk\SendMessageRequest;
use App\Http\Support\TalkRefusal;
use App\Models\WorkforceMessage;
use App\Models\WorkforceMessageRead;
use App\Models\WorkforceOffice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The messages of an office: the inbox of whoever asks, what stands with a piece of work, one thread, and writing one. */
final class MessagesController extends Controller
{
    public function __construct(private readonly Messages $messages, private readonly MessageList $list) {}

    public function index(ListMessagesRequest $request, WorkforceOffice $office): JsonResponse
    {
        $page = $this->list->page($office, $request->user(), $request->validated());

        return response()->json(['data' => $this->list->lines($page->items(), $request->user()), 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage()] + $this->list->counts($office, $request->user())
            + ['may' => self::may($request, $office)]]);
    }

    /** The whole thread it belongs to. */
    public function show(Request $request, WorkforceOffice $office, int $message): JsonResponse
    {
        $one = MessageList::openTo($request->user())->where('office_id', $office->id)->findOrFail($message);

        return response()->json(['data' => ['id' => (int) $one->id, 'thread' => $this->list->lines($this->list->thread($one, $request->user()), $request->user()), 'may' => self::may($request, $office)]]);
    }

    /** @return list<string> a request is work that is given, and takes the right to give it */
    private static function may(Request $request, WorkforceOffice $office): array
    {
        return OfficesInReach::holdsFor($request->user(), Permissions::WORKFORCE_ASSIGN, $office) ? ['write', 'request'] : ['write'];
    }

    /** 201 where it is new, 200 where the same click was heard already. */
    public function store(SendMessageRequest $request, WorkforceOffice $office): JsonResponse
    {
        $said = $request->validated();
        $to = WhoIsMeant::by($said['to'] ?? null, $office);

        if (isset($said['to']) && $to === null) {
            return TalkRefusal::because(['receiver_not_found']);
        }

        [$message, $problems] = $this->messages->send(new MessageDraft(
            $said['kind'], $said['words'], [$said['about']['kind'], (int) $said['about']['id']], $to, MessageRules::read($said['refs'] ?? []), array_map(intval(...), $said['mentions'] ?? []),
            isset($said['answers']) ? (int) $said['answers'] : null, $said['due_on'] ?? null, $said['expects'] ?? null, $said['key'] ?? null,
        ), ActingFor::person($request->user(), $office));

        if ($message === null) {
            return TalkRefusal::because($problems);
        }

        return response()->json(['data' => $this->list->lines(WorkforceMessage::query()->whateverItNeeds()->whereKey($message->id)->get(), $request->user())[0]], $message->wasRecentlyCreated ? 201 : 200);
    }

    /** Somebody opened it. Said by the page that shows it, and only of what is in their own inbox. */
    public function read(Request $request, WorkforceOffice $office, int $message): JsonResponse
    {
        MessageList::openTo($request->user())->where('office_id', $office->id)->findOrFail($message);
        WorkforceMessageRead::query()->where(['message_id' => $message, 'user_id' => $request->user()->id])->firstOrFail();
        $this->messages->read($request->user(), $message);

        return response()->json(['data' => $this->list->counts($office, $request->user())]);
    }
}
