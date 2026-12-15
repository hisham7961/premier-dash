<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Notifications\NotificationTypes;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\NotificationRule;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule as ValidationRule;

/**
 * When the platform should interrupt you, and about what.
 *
 * A rule belongs to one person: there is no shared "everybody gets this" rule, because an alert
 * about a figure someone's role hides would be a leak dressed up as a convenience. The rule's
 * type is checked against the person's permissions when it is saved, and again when the alert
 * is about to be sent — permissions change, and a rule saved last month must not outlive the
 * access that justified it.
 */
final class NotificationRuleController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CompanyContext $companies,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $rules = NotificationRule::query()
            ->where('user_id', $user->id)
            ->orderBy('type')
            ->get()
            ->keyBy('type');

        $catalogue = [];

        foreach (NotificationTypes::catalogue() as $type => $meta) {
            $permission = $meta['permission'];

            if ($permission !== null && ! $user->hasPermission($permission)) {
                continue;
            }

            /** @var NotificationRule|null $rule */
            $rule = $rules->get($type);

            $catalogue[] = [
                'type' => $type,
                'name' => $meta['name'],
                'name_ar' => $meta['name_ar'],
                'description' => $meta['description'],
                'configurable' => $meta['configurable'],
                'thresholds' => $meta['thresholds'],
                'rule' => $rule === null ? null : $this->present($rule),
                'enabled' => $rule?->enabled ?? ! $meta['configurable'],
            ];
        }

        return response()->json([
            'data' => $catalogue,
            'meta' => [
                'default_quiet_hours' => config('premier.notifications.default_quiet_hours'),
                'push_available' => (bool) config('premier.notifications.fcm_enabled'),
                'note' => 'Alerts that warn about the platform itself cannot be switched off. Everything else can.',
            ],
        ]);
    }

    public function upsert(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'type' => ['required', ValidationRule::in(NotificationTypes::keys())],
            'company_id' => ['nullable', ValidationRule::in($this->companies->ids())],
            'enabled' => ['required', 'boolean'],
            'channels' => ['sometimes', 'array'],
            'channels.*' => [ValidationRule::in(['push', 'in_app'])],
            'threshold_amount' => ['nullable', 'numeric', 'min:0'],
            'threshold_currency' => ['nullable', ...Currency::codeRules(), 'required_with:threshold_amount'],
            'threshold_qty' => ['nullable', 'numeric', 'min:0'],
            'threshold_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'quiet_hours_start' => ['nullable', 'date_format:H:i'],
            'quiet_hours_end' => ['nullable', 'date_format:H:i', 'required_with:quiet_hours_start'],
            'max_per_day' => ['sometimes', 'integer', 'min:1', 'max:200'],
        ]);

        $meta = NotificationTypes::catalogue()[$data['type']];

        if ($meta['permission'] !== null && ! $user->hasPermission($meta['permission'])) {
            return response()->json([
                'error' => 'not_permitted',
                'message' => 'This alert reports a figure your role does not include.',
            ], 403);
        }

        if (! $meta['configurable'] && $data['enabled'] === false) {
            return response()->json([
                'error' => 'alert_required',
                'message' => 'This alert warns you that the platform itself has a problem and cannot be switched off.',
            ], 422);
        }

        $rule = NotificationRule::query()->firstOrNew([
            'user_id' => $user->id,
            'type' => $data['type'],
            'company_id' => $data['company_id'] ?? null,
        ]);

        $before = $rule->exists ? $rule->getAttributes() : [];

        $rule->fill($data);
        $rule->user_id = $user->id;
        $rule->channels = $data['channels'] ?? ['push', 'in_app'];
        $rule->max_per_day = $data['max_per_day'] ?? 20;

        if (array_key_exists('threshold_currency', $data) && $data['threshold_currency'] !== null) {
            $rule->threshold_currency = mb_strtoupper($data['threshold_currency']);
        }

        $rule->save();

        $before === []
            ? $this->audit->log('notifications.rule_created', $rule, context: ['type' => $rule->type])
            : $this->audit->logChange('notifications.rule_updated', $rule, $before);

        return response()->json(['data' => $this->present($rule)]);
    }

    public function destroy(Request $request, NotificationRule $rule): JsonResponse
    {
        abort_unless($rule->user_id === $request->user()->id, 404);

        $this->audit->log('notifications.rule_deleted', $rule, context: ['type' => $rule->type]);
        $rule->delete();

        return response()->json([
            'data' => ['deleted' => true],
            'meta' => ['note' => 'Back to the default for this alert type.'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function present(NotificationRule $rule): array
    {
        return [
            'id' => $rule->id,
            'type' => $rule->type,
            'company_id' => $rule->company_id,
            'enabled' => $rule->enabled,
            'channels' => $rule->channels ?? [],
            'threshold_amount' => $rule->threshold_amount === null ? null : (string) $rule->threshold_amount,
            'threshold_currency' => $rule->threshold_currency,
            'threshold_qty' => $rule->threshold_qty === null ? null : (string) $rule->threshold_qty,
            'threshold_days' => $rule->threshold_days,
            'quiet_hours_start' => $rule->quiet_hours_start,
            'quiet_hours_end' => $rule->quiet_hours_end,
            'max_per_day' => $rule->max_per_day,
        ];
    }
}
