<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Capabilities\Capability;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Capabilities\CapabilitySwitches;
use App\Domain\Legal\Capabilities\Prerequisite;
use App\Domain\Legal\Capabilities\TellsWhatIsThere;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The parts of the compliance centre: which are on, for whom, and what each stands on. */
final class LegalModuleController extends Controller
{
    private const CATALOGUE = 'legal_modules';

    public function __construct(
        private readonly CapabilityStates $states,
        private readonly CapabilitySwitches $switches,
        private readonly TellsWhatIsThere $there,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $reader */
        $reader = $request->user();

        return response()->json(['data' => $this->parts($reader)]);
    }

    /** Turn one on or off: for the installation, a place or a company. Null takes a decision back. */
    public function update(Request $request, string $module): JsonResponse
    {
        $asked = $request->validate([
            'on' => ['present', 'nullable', 'boolean'],
            'legal_entity_id' => ['sometimes', 'nullable', 'integer'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        /** @var User $by */
        $by = $request->user();
        $problems = $this->switches->decide(
            $module,
            $asked['on'] === null ? null : $request->boolean('on'),
            $by,
            isset($asked['legal_entity_id']) ? (int) $asked['legal_entity_id'] : null,
            isset($asked['jurisdiction_id']) ? (int) $asked['jurisdiction_id'] : null,
        );

        return match (true) {
            $problems === [] => response()->json(['data' => $this->parts($by)]),
            $problems === ['unknown:legal_entity'] => Refusal::notFound(self::CATALOGUE),
            default => Refusal::because($problems, self::CATALOGUE),
        };
    }

    /**
     * What was decided, and by whom, is for whoever may decide it. What a part needs is for everybody
     * who reads its page.
     *
     * @return list<array<string, mixed>>
     */
    private function parts(User $reader): array
    {
        $decided = $reader->hasPermission(Permissions::LEGAL_MANAGE_SETTINGS) ? $this->switches->decisions() : null;

        return array_values(array_map(fn (Capability $one): array => [
            'key' => $one->key,
            'name' => $one->called()['en'],
            'name_ar' => $one->called()['ar'],
            'may_be_turned_off' => $one->mayRest,
            'on' => $this->states->isOnEverywhere($one->key),
            'decided' => $decided === null ? null : ($decided[$one->key] ?? ['everywhere' => null, 'places' => [], 'entities' => []]),
            'works_by_itself' => $one->worksByItself(),
            'needs' => array_map(fn (string $need): array => $this->need($need, in_array($need, $one->waitsFor, true)), [...$one->waitsFor, ...$one->betterWith]),
        ], CapabilityRegister::all()));
    }

    /** @return array<string, mixed> */
    private function need(string $key, bool $nothingWithoutIt): array
    {
        $standing = match (true) {
            Prerequisite::isGivenEachTime($key) => Prerequisite::EACH_TIME,
            $this->there->has($key) => Prerequisite::THERE,
            default => Prerequisite::MISSING,
        };

        return [
            'key' => $key,
            ...Prerequisite::worded($key),
            'nothing_without_it' => $nothingWithoutIt,
            'standing' => [
                'code' => $standing,
                'en' => (string) __('legal_modules.standing.'.$standing, locale: 'en'),
                'ar' => (string) __('legal_modules.standing.'.$standing, locale: 'ar'),
            ],
        ];
    }
}
