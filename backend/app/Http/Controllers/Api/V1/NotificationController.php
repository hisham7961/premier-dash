<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Notifications\NotificationTypes;
use App\Http\Controllers\Controller;
use App\Models\Notification;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A person's own notifications. Nobody reads anyone else's.
 */
final class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'unread_only' => ['sometimes', 'boolean'],
            'type' => ['sometimes', Rule::in(NotificationTypes::keys())],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        $notifications = Notification::query()
            ->where('user_id', $request->user()->id)
            ->when($request->boolean('unread_only'), fn ($q) => $q->whereNull('read_at'))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')->value()))
            ->orderByDesc('id')
            ->paginate(perPage: $request->integer('per_page', 30));

        $locale = app()->getLocale();

        return response()->json([
            'data' => collect($notifications->items())->map(fn (Notification $n): array => [
                'id' => $n->id,
                'type' => $n->type,
                'severity' => $n->severity,
                'title' => $locale === 'ar' ? ($n->title_ar ?? $n->title) : $n->title,
                'body' => $locale === 'ar' ? ($n->body_ar ?? $n->body) : $n->body,
                'title_en' => $n->title,
                'title_ar' => $n->title_ar,
                'body_en' => $n->body,
                'body_ar' => $n->body_ar,
                'data' => $n->data,
                'deep_link' => $n->deep_link,
                'company_id' => $n->company_id,
                'read_at' => $n->read_at?->toIso8601String(),
                'created_at' => $n->created_at?->toIso8601String(),
            ])->all(),
            'meta' => [
                'total' => $notifications->total(),
                'unread' => Notification::query()
                    ->where('user_id', $request->user()->id)
                    ->whereNull('read_at')
                    ->count(),
                'current_page' => $notifications->currentPage(),
                'last_page' => $notifications->lastPage(),
            ],
        ]);
    }

    public function markRead(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['sometimes', 'array', 'max:500'],
            'ids.*' => ['integer'],
            'all' => ['sometimes', 'boolean'],
        ]);

        $query = Notification::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('read_at');

        if (($data['all'] ?? false) !== true) {
            if (($data['ids'] ?? []) === []) {
                return response()->json([
                    'errors' => ['ids' => ['Give the notifications to mark, or set "all" to true.']],
                ], 422);
            }

            $query->whereIn('id', $data['ids']);
        }

        $count = $query->update(['read_at' => CarbonImmutable::now()]);

        return response()->json(['data' => ['marked_read' => $count]]);
    }

    public function destroy(Request $request, Notification $notification): JsonResponse
    {
        abort_unless($notification->user_id === $request->user()->id, 404);

        $notification->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }
}
