<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Discovery\LawLimits;
use App\Domain\Legal\Discovery\LawResearchShown;
use App\Domain\Legal\Monitoring\Watch\PaidResearch;
use App\Domain\Legal\PublicUrl;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\LegalHostRule;
use App\Models\LegalObservedSource;
use App\Models\LegalSource;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** How research into the law stands for the whole installation: its limits, and the sites of public bodies it reads. */
final class LawResearchController extends Controller
{
    public const LIMITS_SET = 'legal.law_research.limits_set';

    public const SITE_LISTED = 'legal.host_rule.listed';

    public const SITE_REMOVED = 'legal.host_rule.removed';

    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'data' => [
                ...LawResearchShown::limits(),
                'paid_research_is_on' => PaidResearch::isOn(),
                'sites' => LegalHostRule::query()->with(['jurisdiction:id,name,name_ar', 'setter:id,name'])->orderBy('host')->get()->map(LawResearchShown::rule(...))->all(),
                'observed' => LegalObservedSource::query()->whereHas('source', static fn ($source) => $source->where('review_state', LegalSource::OBSERVED))->count(),
            ],
            'meta' => ['may_change' => $request->user()?->hasPermission(Permissions::LEGAL_MANAGE_SETTINGS) === true],
        ]);
    }

    public function update(Request $request, AuditLogger $audit): JsonResponse
    {
        $said = $request->validate([
            'is_unattended' => ['required', 'boolean'],
            'limits' => ['present', 'array:'.implode(',', array_keys(LawLimits::SHIPPED))],
            ...collect(LawLimits::SHIPPED)->mapWithKeys(static fn (array $one, string $name): array => ['limits.'.$name => ['sometimes', 'integer', 'between:1,'.$one['most']]])->all(),
        ]);
        /** @var User $by */
        $by = $request->user();
        $before = LawLimits::now();
        // What is left out keeps what it had.
        LawLimits::set((bool) $said['is_unattended'], array_map(intval(...), [...$before->limits, ...$said['limits']]), (int) $by->id);
        $audit->log(self::LIMITS_SET, null, ['is_unattended' => $before->isUnattended, ...$before->limits], ['is_unattended' => (bool) $said['is_unattended'], ...LawLimits::now()->limits], $by);

        return $this->show($request);
    }

    public function listSite(Request $request, AuditLogger $audit): JsonResponse
    {
        $said = $request->validate([
            'host' => ['required', 'string', 'max:255'],
            'with_subdomains' => ['sometimes', 'boolean'],
            'standing' => ['required', Rule::in([LegalHostRule::OFFICIAL, LegalHostRule::REFUSED])],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer', 'exists:jurisdictions,id'],
            'start_address' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);
        /** @var User $by */
        $by = $request->user();
        $host = PublicUrl::hostOf('https://'.mb_strtolower(trim($said['host'])).'/');
        $start = filled($said['start_address'] ?? null) ? trim($said['start_address']) : null;
        $startHost = $start === null ? null : PublicUrl::hostOf($start);
        $bare = static fn (?string $name): string => (string) preg_replace('/^www\./', '', (string) $name);
        $problem = match (true) {
            $host === null, $host !== mb_strtolower(trim($said['host'])), preg_match('/^[a-z0-9_-]+(\.[a-z0-9_-]+)+$/', $host) !== 1 => 'not_a_site',
            $start !== null && (! str_starts_with($start, 'https://') || $bare($startHost) !== $bare($host)) => 'not_a_site',
            $said['standing'] === LegalHostRule::OFFICIAL && ($said['jurisdiction_id'] ?? null) === null => 'site_needs_a_place',
            default => null,
        };

        if ($problem !== null) {
            return Refusal::because([$problem], 'law_research');
        }

        try {
            $rule = DB::transaction(static fn (): LegalHostRule => LegalHostRule::query()->create([
                'host' => $bare($host), 'with_subdomains' => (bool) ($said['with_subdomains'] ?? false), 'standing' => $said['standing'],
                'jurisdiction_id' => $said['jurisdiction_id'] ?? null, 'start_address' => $start, 'note' => filled($said['note'] ?? null) ? trim($said['note']) : null, 'set_by' => $by->id,
            ]));
        } catch (UniqueConstraintViolationException) {
            return Refusal::because(['site_is_listed'], 'law_research', 409);
        }

        $audit->log(self::SITE_LISTED, $rule, [], $rule->only(['host', 'with_subdomains', 'standing', 'jurisdiction_id', 'start_address']), $by);

        return response()->json(['data' => LawResearchShown::rule($rule->load(['jurisdiction:id,name,name_ar', 'setter:id,name']))], 201);
    }

    public function removeSite(Request $request, LegalHostRule $site, AuditLogger $audit): JsonResponse
    {
        /** @var User $by */
        $by = $request->user();
        $audit->log(self::SITE_REMOVED, $site, $site->only(['host', 'with_subdomains', 'standing', 'jurisdiction_id', 'start_address']), [], $by);
        $site->delete();

        return response()->json(null, 204);
    }
}
