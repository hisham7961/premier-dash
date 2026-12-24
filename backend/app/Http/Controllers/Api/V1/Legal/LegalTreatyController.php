<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\EntityClock;
use App\Domain\Approvals\OpenApprovals;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\CrossBorder\DeterminationView;
use App\Domain\Legal\CrossBorder\Treaties;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\Jurisdiction;
use App\Models\TaxTreaty;
use App\Models\TaxTreatyRate;
use App\Models\TaxTreatyVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Tax treaties: what is on record, which version may be relied on, and which pairs of countries
 * nobody has looked at.
 */
final class LegalTreatyController extends Controller
{
    private const CATALOGUE = LegalCrossingController::CATALOGUE;

    public function __construct(private readonly Treaties $treaties) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['jurisdiction_id' => ['sometimes', 'nullable', 'integer']]);

        $rows = TaxTreaty::query()->with(['countries', 'versions.rates', 'versions.sourceVersion.source'])
            ->when(($data['jurisdiction_id'] ?? null) !== null, static fn ($q) => $q->whereHas('countries', static fn ($q) => $q->whereKey((int) $data['jurisdiction_id'])))
            ->orderBy('title')->get();
        $open = OpenApprovals::of(TaxTreatyVersion::class, $rows->flatMap->versions->pluck('id'));
        $people = self::people($rows->flatMap->versions);

        return response()->json([
            'data' => $rows->map(static fn (TaxTreaty $treaty): array => self::shown($treaty, $people, $open))->all(),
            'meta' => [
                'payment_kinds' => CrossBorderVocabulary::PAYMENT_KINDS,
                'relief_methods' => CrossBorderVocabulary::RELIEF_METHODS,
                ...self::note('a_treaty_is_read_and_not_supplied'),
            ],
        ]);
    }

    /** One country against every other on the register: what has been looked at, and nothing about the law. */
    public function coverage(Request $request): JsonResponse
    {
        $data = $request->validate(['jurisdiction_id' => ['required', 'integer'], 'as_of' => ['sometimes', 'date_format:Y-m-d']]);
        $country = Jurisdiction::query()->where('level', 'country')->find((int) $data['jurisdiction_id']);

        if (! $country instanceof Jurisdiction) {
            return Refusal::notFound(self::CATALOGUE);
        }

        $on = CarbonImmutable::parse($data['as_of'] ?? (new EntityClock)->todayWhere(null, $country)->toDateString());
        $rows = Treaties::coverage($country, $on);
        $people = self::people(collect($rows)->flatMap(static fn (array $row): array => $row['versions']));

        return response()->json([
            'data' => array_map(static fn (array $row): array => [
                'country' => DeterminationView::place($row['country']),
                'coverage' => $row['coverage'],
                'treaties' => array_map(static fn (TaxTreatyVersion $version): array => [
                    'treaty_id' => (int) $version->tax_treaty_id,
                    'title' => $version->treaty->title,
                    'title_ar' => $version->treaty->title_ar,
                    ...self::version($version, $people),
                ], $row['versions']),
            ], $rows),
            'meta' => [
                'country' => DeterminationView::place($country),
                'as_of' => $on->toDateString(),
                'counts' => [...array_fill_keys([Treaties::IN_FORCE, Treaties::RECORDED, Treaties::NONE_ON_RECORD], 0), ...array_count_values(array_column($rows, 'coverage'))],
                ...self::note('none_on_record_is_not_none'),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
            'title' => ['required', 'string', 'max:240'],
            'title_ar' => ['required', 'string', 'max:240'],
            'jurisdiction_ids' => ['required', 'array', 'min:2', 'max:40'],
            'jurisdiction_ids.*' => ['integer'],
        ]);

        [$treaty, $problems] = $this->treaties->open($data, $request->user());

        return $treaty === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => self::shown($treaty->load(['countries', 'versions']), [])], 201);
    }

    public function draft(Request $request, TaxTreaty $treaty): JsonResponse
    {
        [$row, $problems] = $this->treaties->draft($treaty, $request->validate(self::versionRules()), $request->user());

        return $row === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => self::version($row->load(['rates', 'sourceVersion.source']), self::people([$row]))], 201);
    }

    public function redraft(Request $request, TaxTreaty $treaty, TaxTreatyVersion $version): JsonResponse
    {
        $data = $request->validate(self::versionRules());

        return $this->after($treaty, $version, fn (): array => $this->treaties->draft($treaty, $data, $request->user(), $version));
    }

    /** Say that it was compared with the official text. */
    public function verify(Request $request, TaxTreaty $treaty, TaxTreatyVersion $version): JsonResponse
    {
        return $this->after($treaty, $version, fn (): array => $this->treaties->verify($version, $request->user()));
    }

    public function requestActivation(Request $request, TaxTreaty $treaty, TaxTreatyVersion $version): JsonResponse
    {
        if ((int) $version->tax_treaty_id !== (int) $treaty->id) {
            return Refusal::notFound(self::CATALOGUE);
        }

        [$approval, $problems] = $this->treaties->requestActivation($version, $request->user());

        return $approval === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => ['approval_id' => (int) $approval->id, 'payload_digest' => $approval->payload_digest]], 202);
    }

    public function activate(Request $request, TaxTreaty $treaty, TaxTreatyVersion $version): JsonResponse
    {
        $data = $request->validate(['approval_id' => ['required', 'integer']]);

        return $this->after($treaty, $version, fn (): array => $this->treaties->activate($version, (int) $data['approval_id'], $request->user()));
    }

    public function withdraw(Request $request, TaxTreaty $treaty, TaxTreatyVersion $version): JsonResponse
    {
        $data = $request->validate(['because' => ['required', 'string', 'max:500']]);

        return $this->after($treaty, $version, fn (): array => $this->treaties->withdraw($version, $data['because'], $request->user()));
    }

    /** @return array<string, mixed> */
    private static function versionRules(): array
    {
        return [
            'version_label' => ['required', 'string', 'max:64'],
            'legal_source_version_id' => ['sometimes', 'nullable', 'integer', 'exists:legal_source_versions,id'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'relief_method' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', CrossBorderVocabulary::RELIEF_METHODS)],
            'relief_article' => ['sometimes', 'nullable', 'string', 'max:64'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'rates' => ['present', 'array', 'max:60'],
            'rates.*.payment_kind' => ['required', 'string', 'in:'.implode(',', CrossBorderVocabulary::PAYMENT_KINDS)],
            'rates.*.article' => ['required', 'string', 'max:64'],
            'rates.*.rate_percent' => ['required', 'numeric', 'decimal:0,4', 'between:0,100'],
            'rates.*.minimum_shareholding_percent' => ['sometimes', 'nullable', 'numeric', 'decimal:0,4', 'between:0,100'],
            'rates.*.requires_beneficial_owner' => ['sometimes', 'boolean'],
            'rates.*.condition_note' => ['sometimes', 'nullable', 'string', 'max:240'],
        ];
    }

    /** @param  callable(): array{0: TaxTreatyVersion|null, 1: list<string>}  $write */
    private function after(TaxTreaty $treaty, TaxTreatyVersion $version, callable $write): JsonResponse
    {
        if ((int) $version->tax_treaty_id !== (int) $treaty->id) {
            return Refusal::notFound(self::CATALOGUE);
        }

        [$row, $problems] = $write();

        return $row === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => self::version($row->load(['rates', 'sourceVersion.source']), self::people([$row]))]);
    }

    /**
     * Who drafted, checked and activated some versions, by id.
     *
     * @param  iterable<TaxTreatyVersion>  $versions
     * @return array<int, string>
     */
    private static function people(iterable $versions): array
    {
        $ids = collect($versions)->flatMap(static fn (TaxTreatyVersion $row): array => [$row->drafted_by, $row->verified_by, $row->activated_by]);

        return User::query()->whereKey($ids->filter()->unique())->pluck('name', 'id')->all();
    }

    /**
     * @param  array<int, string>  $people
     * @param  array<int, array{id: int, status: string}>  $open
     * @return array<string, mixed>
     */
    private static function shown(TaxTreaty $treaty, array $people, array $open = []): array
    {
        return [
            'id' => (int) $treaty->id,
            'code' => $treaty->code,
            'title' => $treaty->title,
            'title_ar' => $treaty->title_ar,
            'countries' => $treaty->countries->map(DeterminationView::place(...))->values()->all(),
            'versions' => $treaty->versions->sortByDesc('effective_from')
                ->map(static fn (TaxTreatyVersion $row): array => [...self::version($row, $people), 'approval_id' => $open[(int) $row->id]['id'] ?? null, 'approval' => $open[(int) $row->id] ?? null])->values()->all(),
        ];
    }

    /**
     * @param  array<int, string>  $people
     * @return array<string, mixed>
     */
    private static function version(TaxTreatyVersion $row, array $people): array
    {
        $source = $row->relationLoaded('sourceVersion') ? $row->sourceVersion : null;

        return [
            'id' => (int) $row->id,
            'version_label' => $row->version_label,
            'state' => $row->state,
            'effective_from' => $row->effective_from->toDateString(),
            'effective_to' => $row->effective_to?->toDateString(),
            'source' => $source === null ? null : [
                'legal_source_version_id' => (int) $source->id, 'name' => $source->source?->name, 'is_accepted' => in_array($source->status, $source::CITABLE, true),
            ],
            'relief_method' => $row->relief_method,
            'relief_article' => $row->relief_article,
            'notes' => $row->notes,
            'drafted_by' => $people[$row->drafted_by] ?? null,
            'verified_by' => $people[$row->verified_by] ?? null,
            'verified_at' => $row->verified_at?->toIso8601String(),
            'activated_by' => $people[$row->activated_by] ?? null,
            'activated_at' => $row->activated_at?->toIso8601String(),
            'rates' => $row->rates->sortBy('id')->map(static fn (TaxTreatyRate $rate): array => [
                'payment_kind' => $rate->payment_kind,
                'article' => $rate->article,
                'rate_percent' => $rate->rate_percent,
                'minimum_shareholding_percent' => $rate->minimum_shareholding_percent,
                'requires_beneficial_owner' => $rate->requires_beneficial_owner,
                'condition_note' => $rate->condition_note,
            ])->values()->all(),
        ];
    }

    /** @return array{note: string, note_ar: string} */
    private static function note(string $which): array
    {
        return [
            'note' => (string) __(self::CATALOGUE.'.notes.'.$which, locale: 'en'),
            'note_ar' => (string) __(self::CATALOGUE.'.notes.'.$which, locale: 'ar'),
        ];
    }
}
