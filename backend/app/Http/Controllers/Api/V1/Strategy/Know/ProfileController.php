<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Know;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Profile\Books\FactsFromTheBooks;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Difference;
use App\Domain\Strategy\Profile\Facts\FactBook;
use App\Domain\Strategy\Profile\HowComplete;
use App\Domain\Strategy\Profile\OpenQuestions;
use App\Domain\Strategy\Profile\ProfileVersions;
use App\Domain\Strategy\Profile\Purpose;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Profile\WorkingProfile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Know\MakeVersionRequest;
use App\Http\Resources\Strategy\EvidenceAnswer;
use App\Http\Resources\Strategy\KnowAnswer;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyProfileVersion;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Who the company is: the version that holds, what the next one would say, and the questions still open. */
final class ProfileController extends Controller
{
    private const LISTS = [
        'states', 'fact_states', 'origins', 'roles', 'offer_kinds', 'periods', 'asset_kinds', 'asset_roles', 'audiences', 'how_often', 'look_states', 'models', 'segments', 'channels',
        'positions', 'price_levels', 'limits', 'risk_levels', 'exclusions', 'market_states', 'operations', 'import_kinds', 'import_states', 'row_states', 'columns', 'purposes', 'changes',
    ];

    public function __construct(private readonly CompanyKnowledge $knowledge, private readonly ProfileVersions $versions, private readonly HowComplete $complete, private readonly AuditLogger $audit) {}

    public function show(Request $request, LegalEntity $entity, WorkingProfile $working): JsonResponse
    {
        $known = $this->knowledge->of($entity)->without($request->user());
        $made = $known->versionId === null ? null : StrategyProfileVersion::query()->whateverItNeeds()->with('approvedBy')->find($known->versionId);
        [$seen, $hidden] = $this->differences($request->user(), $entity);

        return response()->json(['data' => [
            'company' => ['id' => (int) $entity->id, 'name' => $entity->name, 'name_ar' => $entity->name_ar, 'is_planned' => $entity->isPlanned()],
            'version' => $made === null ? null : KnowAnswer::version($made),
            'sections' => (object) ProfileVersions::sectionsOf($known),
            'withheld' => $known->withheld,
            'how' => $this->complete->of($entity, $known),
            // Two offers of one number, where at least one is wrong.
            'doubles' => $working->doubles($entity),
            'changes_since' => ['count' => count($seen), 'hidden' => $hidden],
        ]]);
    }

    /** What the next version would say otherwise, with the seal that whoever makes it gives back. */
    public function draft(Request $request, LegalEntity $entity): JsonResponse
    {
        $reader = $request->user();
        [$seen, $hidden, $seal] = $this->differences($reader, $entity);

        return response()->json(['data' => [
            'seal' => $seal, 'changes' => $seen, 'hidden' => $hidden,
            'may_make' => $seen !== [] && $hidden === 0 && CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_MANAGE_PROFILE, (int) $entity->id),
        ]]);
    }

    public function index(LegalEntity $entity): JsonResponse
    {
        $page = StrategyProfileVersion::query()->whateverItNeeds()->with('approvedBy')->where('legal_entity_id', $entity->id)->orderByDesc('version')->paginate(25);

        return response()->json(['data' => array_map(KnowAnswer::version(...), $page->items()), 'meta' => KnowAnswer::pages($page)]);
    }

    /** One version as it was made, and what it said otherwise than the one before it or another. */
    public function version(Request $request, LegalEntity $entity, int $version): JsonResponse
    {
        $of = StrategyProfileVersion::query()->whateverItNeeds()->with('approvedBy')->where('legal_entity_id', $entity->id);
        $made = (clone $of)->where('version', $version)->firstOrFail();
        $asked = $request->validate(['against' => ['sometimes', 'integer', 'min:1']]);
        $other = (clone $of)->where('version', (int) ($asked['against'] ?? $version - 1))->first();
        abort_if($other === null && isset($asked['against']), 404);
        $known = $this->knowledge->at($made);
        $changes = Difference::between($other === null ? [] : ProfileVersions::sectionsOf($this->knowledge->at($other)), ProfileVersions::sectionsOf($known));
        $seen = array_values(array_filter($changes, static fn (Difference $one): bool => ProfileVersions::mayRead($request->user(), $entity, $one)));
        $known = $known->without($request->user());

        return response()->json(['data' => [
            ...KnowAnswer::version($made), 'sections' => (object) ProfileVersions::sectionsOf($known), 'withheld' => $known->withheld,
            'against' => $other === null ? null : (int) $other->version, 'changes' => $seen, 'hidden' => count($changes) - count($seen),
        ]]);
    }

    /** What one statement of the profile rests on, now or in a version that was made. */
    public function evidence(Request $request, LegalEntity $entity, EvidenceDesk $evidence): JsonResponse
    {
        $asked = $request->validate([
            'section' => ['required', Rule::in(Section::ALL)], 'key' => ['required', 'string', 'max:96'], 'market' => ['sometimes', 'nullable', 'string', 'size:2'], 'version' => ['sometimes', 'integer', 'min:1'],
        ]);
        $known = isset($asked['version'])
            ? $this->knowledge->at(StrategyProfileVersion::query()->whateverItNeeds()->where('legal_entity_id', $entity->id)->where('version', $asked['version'])->firstOrFail())
            : $this->knowledge->of($entity);
        $said = array_values(array_filter($known->without($request->user())->section($asked['section']), static fn (Statement $one): bool => $one->key === $asked['key'] && $one->market === ($asked['market'] ?? null)))[0] ?? null;
        abort_if($said === null, 404);

        return response()->json(['data' => EvidenceAnswer::of($evidence->among($entity, $said->evidenceIds, $request->user()))]);
    }

    public function store(MakeVersionRequest $request, LegalEntity $entity): JsonResponse
    {
        [$version, $problems] = $this->versions->make($entity, (string) $request->validated('seal'), $request->user(), $request->validated('note'));

        if ($version === null) {
            return Refusal::because($problems, 'strategy_know');
        }

        $this->audit->log('strategy.profile.version_made', $version, context: ['legal_entity_id' => (int) $entity->id, 'version' => (int) $version->version], actor: $request->user());

        return response()->json(['data' => KnowAnswer::version($version->load('approvedBy'))], 201);
    }

    /** Ask the books and the registers now. The figures are asked for with the rights of whoever asks. */
    public function look(Request $request, LegalEntity $entity, FactsFromTheBooks $books): JsonResponse
    {
        $looked = $books->look($entity);
        $this->audit->log('strategy.profile.books_asked', $entity, context: ['legal_entity_id' => (int) $entity->id, 'new' => $looked->counts()[FactBook::NEW]], actor: $request->user());

        return response()->json(['data' => $looked]);
    }

    public function questions(Request $request, LegalEntity $entity, OpenQuestions $open): JsonResponse
    {
        $purpose = $request->validate(['purpose' => ['sometimes', Rule::in(Purpose::all())]])['purpose'] ?? Purpose::all()[0];

        return response()->json(['data' => $open->of($entity, $request->user(), $purpose), 'meta' => ['purpose' => $purpose, 'purposes' => Purpose::all()]]);
    }

    /** Every list of codes the pages of this part choose from or show, with its names in both languages, and what this reader may do here. */
    public function choices(Request $request, LegalEntity $entity): JsonResponse
    {
        $may = static fn (string $permission): bool => CompanyAuthority::holdsForEntity($request->user(), $permission, (int) $entity->id);
        $names = static fn (string $catalogue, string $list): array => array_map(
            static fn (string $code): array => ['value' => $code, 'name' => (string) __("{$catalogue}.{$list}.{$code}", [], 'en'), 'name_ar' => (string) __("{$catalogue}.{$list}.{$code}", [], 'ar')],
            array_keys((array) __("{$catalogue}.{$list}", [], 'en')),
        );

        return response()->json(['data' => [
            'may' => ['profile' => $may(Permissions::STRATEGY_MANAGE_PROFILE), 'assets' => $may(Permissions::STRATEGY_MANAGE_ASSETS)],
            'sections' => $names('strategy_core', 'sections'), 'standings' => $names('strategy_core', 'standing'), 'readiness' => $names('strategy_core', 'readiness'),
            'activities' => array_map(static fn (string $code): array => ['value' => $code, 'name' => ActivityRegistry::get($code)->label, 'name_ar' => ActivityRegistry::get($code)->labelAr], array_values(ActivityRegistry::keys())),
            ...array_combine(self::LISTS, array_map(static fn (string $list): array => $names('strategy_know', $list), self::LISTS)),
        ]]);
    }

    /** @return array{0: list<Difference>, 1: int, 2: string} what the reader may see, how many they may not, and the seal */
    private function differences(User $reader, LegalEntity $company): array
    {
        [, $all] = $this->versions->next($company);
        $seen = array_values(array_filter($all, static fn (Difference $one): bool => ProfileVersions::mayRead($reader, $company, $one)));

        return [$seen, count($all) - count($seen), Difference::seal($all)];
    }
}
