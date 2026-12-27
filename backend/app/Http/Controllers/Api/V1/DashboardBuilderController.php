<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Dashboards\DashboardLayout;
use App\Domain\Dashboards\DashboardRenderer;
use App\Domain\Dashboards\DashboardTemplates;
use App\Domain\Dashboards\InvalidWidget;
use App\Domain\Dashboards\WidgetKind;
use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\Grain;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsRequest;
use App\Http\Support\WordsOfTheCenters;
use App\Models\Company;
use App\Models\Dashboard;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Dashboards somebody built for themselves — V3 §38.
 *
 * A dashboard is a LAYOUT. It is stored as widget kinds and registry identifiers, validated by
 * `DashboardLayout`, and answered by `DashboardRenderer` against whoever opened it. Nothing
 * here stores a figure, a company grant or a permission, which is what makes sharing one safe:
 * two readers who open the same dashboard see their own companies and their own permitted
 * figures, and a widget neither may see refuses in place rather than vanishing.
 *
 * There is no separate "manage dashboards" permission. §27 offers one as an example, and it
 * would be a gate over the act of arranging tiles rather than over any figure: every widget is
 * already gated by the data it draws, and a reader who may not see profit cannot build a profit
 * tile by rearranging their own screen. `dashboard.view` opens the module; the figures gate
 * themselves. That decision is recorded in `docs/v3/DASHBOARD_BUILDER.md` rather than left
 * implicit.
 */
class DashboardBuilderController extends Controller
{
    public function __construct(
        private readonly CompanyContext $companies,
        private readonly DashboardRenderer $renderer,
    ) {}

    /** This reader's dashboards, and anything somebody shared. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        /*
         * Your own dashboards, and the shared ones you could actually open.
         *
         * `shared` is the author's decision to let colleagues use the arrangement; it is not a
         * grant, and the renderer re-asks the authorisation question for every widget on every
         * open, so the figures were never at risk. The row itself was: each one is returned with
         * `company.name` and `connection.name`, so a dashboard shared by somebody in another part
         * of the business listed the owner-given name of a company and an Odoo account this
         * reader holds nothing in. Names of companies and accounts are business information in
         * their own right, which is the whole of §5.
         *
         * A null company or connection means "whatever the reader is looking at" and is listed
         * for everyone, which is what makes a shared dashboard shareable at all.
         */
        $companies = $this->companies->grantedIds();
        $connections = $this->grantedConnectionIds();

        $rows = Dashboard::query()
            ->where(fn ($q) => $q
                ->where('user_id', $user->id)
                ->orWhere(fn ($shared) => $shared
                    ->where('shared', true)
                    ->where(fn ($scope) => $scope->whereNull('company_id')->orWhereIn('company_id', $companies))
                    ->where(fn ($scope) => $scope->whereNull('odoo_connection_id')->orWhereIn('odoo_connection_id', $connections))))
            ->with(['user:id,name', 'company:id,name,display_name_override', 'connection:id,name'])
            ->orderByDesc('is_default')
            ->orderByDesc('updated_at')
            ->limit(100)
            ->get();

        return response()->json([
            'data' => $rows->map(fn (Dashboard $row): array => $this->summary($row, $user))->all(),
            'meta' => [
                'total' => $rows->count(),
                'default' => $rows->firstWhere(fn (Dashboard $row): bool => $row->is_default && $row->isOwnedBy($user))?->id,
                'templates' => $this->templates(),
            ],
        ]);
    }

    /**
     * What a dashboard can be built out of.
     *
     * Read from the registries rather than listed, so the builder cannot offer a widget the
     * renderer will refuse or a grouping the engine does not know. Metrics are NOT listed here:
     * `/analytics/metrics` already answers that, filtered to what this reader may see, and a
     * second list would be a second place for it to fall out of step.
     *
     * A part of a page of a center that is off is not offered. A dashboard that has one keeps it, and it
     * says there why it is empty.
     */
    public function catalogue(Request $request, WordsOfTheCenters $centers): JsonResponse
    {
        $user = $request->user();
        $offered = $centers->in(WidgetKind::all(), $user);

        $kinds = [];

        foreach (array_intersect_key(WidgetKind::catalogue(), array_flip($offered)) as $key => $spec) {
            $permission = $spec['permission'] ?? null;

            $kinds[] = [
                'key' => $key,
                'shape' => $spec['shape'],
                'label' => $spec['label'],
                'label_ar' => $spec['label_ar'],
                'description' => $spec['description'],
                'description_ar' => $spec['description_ar'],
                'metrics' => $spec['metrics'] ?? [0, 0],
                'dimensions' => $spec['dimensions'] ?? [0, 0],
                'grain' => (bool) ($spec['grain'] ?? false),
                'size' => $spec['size'],
                // Said rather than hidden: an owner looking at the list should see that the
                // product has a cash flow widget and that their own role does not open it.
                'permitted' => $permission === null || $user->hasPermission($permission),
                'permission' => $permission,
            ];
        }

        return response()->json([
            'data' => [
                'widgets' => $kinds,
                'templates' => $this->templates(),
                'dimensions' => array_map(
                    static fn (string $id): array => [
                        'id' => $id,
                        'label' => DimensionRegistry::get($id)->label,
                        'label_ar' => DimensionRegistry::get($id)->labelAr,
                    ],
                    array_keys(DimensionRegistry::offered()),
                ),
                // Both carry their own bilingual names, so a picker never has to keep a second
                // copy of them in the browser's dictionaries and watch it drift.
                'grains' => array_map(
                    static fn (string $id): array => [
                        'id' => $id,
                        'en' => Grain::labels()[$id]['en'],
                        'ar' => Grain::labels()[$id]['ar'],
                    ],
                    Grain::all(),
                ),
                'comparisons' => array_values(array_map(
                    static fn (string $mode): array => [
                        'id' => $mode,
                        'en' => ComparisonMode::labels()[$mode]['en'],
                        'ar' => ComparisonMode::labels()[$mode]['ar'],
                    ],
                    array_filter(
                        ComparisonMode::all(),
                        // A widget has nowhere to keep two fixed dates: a dashboard is re-run
                        // whenever it is opened, and a custom comparison would quietly age.
                        static fn (string $mode): bool => $mode !== ComparisonMode::CUSTOM,
                    ),
                )),
                'presets' => DateRange::presets(),
            ],
            'meta' => [
                'max_widgets' => DashboardLayout::MAX_WIDGETS,
                'max_width' => DashboardLayout::MAX_WIDTH,
                'max_height' => DashboardLayout::MAX_HEIGHT,
                'layout_version' => DashboardLayout::VERSION,
            ],
        ]);
    }

    public function show(Request $request, Dashboard $dashboard): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->visible($dashboard, $user), 404);

        $dashboard->loadMissing(['user:id,name', 'company:id,name,display_name_override', 'connection:id,name']);

        return response()->json([
            'data' => [
                ...$this->summary($dashboard, $user),
                'widgets' => $dashboard->layout(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'name_ar' => ['sometimes', 'nullable', 'string', 'max:120'],
            'template' => ['sometimes', 'nullable', Rule::in(DashboardTemplates::all())],
            'company_id' => ['sometimes', 'nullable', 'integer'],
            'odoo_connection_id' => ['sometimes', 'nullable', 'integer'],
            'widgets' => ['sometimes', 'array'],
        ]);

        if ($this->named($user, $data['name']) !== null) {
            return response()->json([
                'error' => 'name_taken',
                'message' => 'You already have a dashboard with that name.',
                'message_ar' => 'لديك لوحة بهذا الاسم.',
                'errors' => ['name' => [app()->getLocale() === 'ar' ? 'لديك لوحة بهذا الاسم.' : 'You already have a dashboard with that name.']],
            ], 422);
        }

        $template = $data['template'] ?? null;

        try {
            $widgets = array_key_exists('widgets', $data)
                ? DashboardLayout::validate($data['widgets'])
                : ($template === null ? [] : DashboardTemplates::widgets($template));
        } catch (InvalidWidget $cause) {
            return $this->refuse($cause);
        }

        $dashboard = Dashboard::create([
            'user_id' => $user->id,
            'name' => $data['name'],
            'name_ar' => $data['name_ar'] ?? null,
            'company_id' => $this->company($data['company_id'] ?? null),
            'odoo_connection_id' => $this->connection($data['odoo_connection_id'] ?? null),
            'widgets' => $widgets,
            'layout_version' => DashboardLayout::VERSION,
            'template' => $template,
            'is_default' => ! Dashboard::query()->where('user_id', $user->id)->where('is_default', true)->exists(),
        ]);

        return response()->json(['data' => [
            ...$this->summary($dashboard->fresh(['user', 'company', 'connection']), $user),
            'widgets' => $dashboard->layout(),
        ]], 201);
    }

    public function update(Request $request, Dashboard $dashboard): JsonResponse
    {
        $user = $request->user();
        abort_unless($dashboard->isOwnedBy($user), 403);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'name_ar' => ['sometimes', 'nullable', 'string', 'max:120'],
            'company_id' => ['sometimes', 'nullable', 'integer'],
            'odoo_connection_id' => ['sometimes', 'nullable', 'integer'],
            'shared' => ['sometimes', 'boolean'],
            'widgets' => ['sometimes', 'array'],
        ]);

        if (array_key_exists('name', $data)) {
            $clash = $this->named($user, $data['name']);

            if ($clash !== null && $clash->id !== $dashboard->id) {
                return response()->json([
                    'error' => 'name_taken',
                    'message' => 'You already have a dashboard with that name.',
                    'message_ar' => 'لديك لوحة بهذا الاسم.',
                    'errors' => ['name' => [app()->getLocale() === 'ar' ? 'لديك لوحة بهذا الاسم.' : 'You already have a dashboard with that name.']],
                ], 422);
            }
        }

        try {
            if (array_key_exists('widgets', $data)) {
                $dashboard->widgets = DashboardLayout::validate($data['widgets']);
                $dashboard->layout_version = DashboardLayout::VERSION;
            }
        } catch (InvalidWidget $cause) {
            return $this->refuse($cause);
        }

        foreach (['name', 'name_ar', 'shared'] as $field) {
            if (array_key_exists($field, $data)) {
                $dashboard->{$field} = $data[$field];
            }
        }

        if (array_key_exists('company_id', $data)) {
            $dashboard->company_id = $this->company($data['company_id']);
        }

        // Through the guard, like the company beside it. It used to go through the blind loop
        // above with `name` and `shared`, which is how an unheld connection id was stored.
        if (array_key_exists('odoo_connection_id', $data)) {
            $dashboard->odoo_connection_id = $this->connection($data['odoo_connection_id']);
        }

        $dashboard->save();

        return response()->json(['data' => [
            ...$this->summary($dashboard->fresh(['user', 'company', 'connection']), $user),
            'widgets' => $dashboard->layout(),
        ]]);
    }

    public function destroy(Request $request, Dashboard $dashboard): JsonResponse
    {
        abort_unless($dashboard->isOwnedBy($request->user()), 403);

        $dashboard->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    /** The same layout under a new name, owned by whoever copied it and shared with nobody. */
    public function duplicate(Request $request, Dashboard $dashboard): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->visible($dashboard, $user), 404);

        $copy = Dashboard::create([
            'user_id' => $user->id,
            'name' => $this->freeName($user, $dashboard->name),
            'name_ar' => $dashboard->name_ar,
            // The company and the connection travel with the layout and are still only filters:
            // the copy answers within the new owner's scope, which may well be a smaller one.
            'company_id' => $this->company($dashboard->company_id),
            // Through `connection()` for the same reason the company beside it goes through
            // `company()`: a copy must not be the way an id the copier holds nothing in gets
            // written into a row of their own, which is what storing it verbatim did.
            'odoo_connection_id' => $this->connection($dashboard->odoo_connection_id),
            'widgets' => $dashboard->layout(),
            'layout_version' => $dashboard->layout_version,
            'template' => $dashboard->template,
            'is_default' => false,
            'shared' => false,
        ]);

        return response()->json(['data' => [
            ...$this->summary($copy->fresh(['user', 'company', 'connection']), $user),
            'widgets' => $copy->layout(),
        ]], 201);
    }

    /** Back to the template it started from, or to empty if it started from nothing. */
    public function reset(Request $request, Dashboard $dashboard): JsonResponse
    {
        $user = $request->user();
        abort_unless($dashboard->isOwnedBy($user), 403);

        $dashboard->widgets = $dashboard->template === null || ! DashboardTemplates::has($dashboard->template)
            ? []
            : DashboardTemplates::widgets($dashboard->template);
        $dashboard->layout_version = DashboardLayout::VERSION;
        $dashboard->save();

        return response()->json(['data' => [
            ...$this->summary($dashboard->fresh(['user', 'company', 'connection']), $user),
            'widgets' => $dashboard->layout(),
        ]]);
    }

    /** Which dashboard opens. One per person, enforced by the database as well as here. */
    public function makeDefault(Request $request, Dashboard $dashboard): JsonResponse
    {
        $user = $request->user();
        abort_unless($dashboard->isOwnedBy($user), 403);

        DB::transaction(function () use ($user, $dashboard): void {
            Dashboard::query()
                ->where('user_id', $user->id)
                ->where('id', '!=', $dashboard->id)
                ->where('is_default', true)
                ->update(['is_default' => false]);

            $dashboard->is_default = true;
            $dashboard->save();
        });

        return response()->json(['data' => $this->summary($dashboard->fresh(['user', 'company', 'connection']), $user)]);
    }

    /**
     * The answers, one per widget.
     *
     * Every widget is authorised here, against this reader, however the dashboard was built or
     * who shared it. A widget that refuses says why in place: a dashboard that silently dropped
     * what a reader may not see would leave them believing they had seen the whole picture.
     */
    public function render(AnalyticsRequest $request, Dashboard $dashboard): JsonResponse
    {
        $user = $request->user();
        abort_unless($this->visible($dashboard, $user), 404);

        $widgets = $this->renderer->render(
            $dashboard,
            $user,
            $this->companies->ids(),
            $request->dateRange(),
            $request->metricContext(),
        );

        $states = array_count_values(array_column($widgets, 'state'));

        return response()->json([
            'data' => [
                ...$this->summary($dashboard->loadMissing(['user', 'company', 'connection']), $user),
                'widgets' => $widgets,
            ],
            'meta' => [
                'range' => $request->dateRange(),
                'companies' => $this->companies->ids(),
                'states' => $states,
                'refused' => ($states[DashboardRenderer::NOT_PERMITTED] ?? 0)
                    + ($states[DashboardRenderer::NO_COMPANY] ?? 0),
            ],
        ]);
    }

    /**
     * Whether this reader may open this row — the row-level question, asked once.
     *
     * `Dashboard::isVisibleTo()` asks only "yours, or shared", and that was the whole read
     * check on `show()`, `render()` and `duplicate()` while `index()` applied two more
     * predicates when it built the list. The gap was not about figures — the renderer re-asks
     * every widget — it was about the row: `summary()` returns `company.name` and
     * `connection.name`, so a dashboard shared by somebody in another part of the business
     * named the owner-given name of a company and of an Odoo account this reader holds nothing
     * in, reachable by changing one small integer in a URL. `duplicate()` went further and
     * wrote the foreign `odoo_connection_id` into a row of the copier's own.
     *
     * So the record routes now ask exactly what the list asks. It stays a 404 rather than a
     * 403: a reader who may not open the row is not told whether it exists.
     *
     * The predicate reads the GRANT (`grantedIds()`), not the request's current selection, so
     * switching company does not make a colleague's shared dashboard disappear. Narrowing to
     * the selection is the renderer's job, and `DashboardRenderer::NO_COMPANY` is still how a
     * dashboard pinned to a company outside the reader's *current* scope refuses.
     */
    private function visible(Dashboard $dashboard, User $user): bool
    {
        if ($dashboard->isOwnedBy($user)) {
            return true;
        }

        if (! $dashboard->shared) {
            return false;
        }

        $company = $dashboard->company_id === null
            || in_array((int) $dashboard->company_id, $this->companies->grantedIds(), true);

        $connection = $dashboard->odoo_connection_id === null
            || in_array((int) $dashboard->odoo_connection_id, $this->grantedConnectionIds(), true);

        return $company && $connection;
    }

    /**
     * A company id, kept only if this reader actually holds it.
     *
     * A dashboard's company is a filter and never a grant, so one naming a company the reader
     * cannot see is stored without it rather than stored with a company they could then read
     * through. The renderer intersects again on every open, so this is belt as well as braces.
     */
    private function company(mixed $given): ?int
    {
        if ($given === null) {
            return null;
        }

        $id = (int) $given;

        return in_array($id, $this->companies->grantedIds(), true) ? $id : null;
    }

    /**
     * An Odoo connection id, kept only if this reader holds a company in it.
     *
     * The same rule as `company()` above, and it was missing on the field next to it. A
     * connection id arrived validated as an integer and was stored verbatim, then echoed back
     * with `connection.name` — the owner-given name of an Odoo account the reader has nothing
     * in. `docs/v3/DASHBOARD_BUILDER.md` answers that a dashboard's connection is a label and
     * isolation is enforced by company, which is true of the figures and says nothing about the
     * label, and a label is what leaks here.
     */
    private function connection(mixed $given): ?int
    {
        if ($given === null) {
            return null;
        }

        $id = (int) $given;

        return in_array($id, $this->grantedConnectionIds(), true) ? $id : null;
    }

    /**
     * The Odoo accounts this reader holds a company in.
     *
     * Derived from the grant rather than the request's selection, so a dashboard keeps working
     * when the reader switches company — the same choice `company()` makes by reading
     * `grantedIds()`.
     *
     * @return list<int>
     */
    private function grantedConnectionIds(): array
    {
        $granted = $this->companies->grantedIds();

        if ($granted === []) {
            return [];
        }

        return Company::query()
            ->whereIn('id', $granted)
            ->distinct()
            ->pluck('odoo_connection_id')
            ->map(intval(...))
            ->sort()
            ->values()
            ->all();
    }

    private function named(User $user, string $name): ?Dashboard
    {
        return Dashboard::query()->where('user_id', $user->id)->where('name', $name)->first();
    }

    private function freeName(User $user, string $name): string
    {
        $base = mb_substr($name, 0, 100);

        for ($n = 2; $n < 50; $n++) {
            $candidate = $base.' ('.$n.')';

            if ($this->named($user, $candidate) === null) {
                return $candidate;
            }
        }

        return $base.' ('.uniqid().')';
    }

    /** @return array<string, mixed> */
    private function summary(Dashboard $dashboard, User $user): array
    {
        return [
            'id' => $dashboard->id,
            'name' => $dashboard->name,
            'name_ar' => $dashboard->name_ar,
            'owner' => $dashboard->user?->name,
            'mine' => $dashboard->isOwnedBy($user),
            'shared' => $dashboard->shared,
            'is_default' => $dashboard->is_default,
            'template' => $dashboard->template,
            'company' => $dashboard->company === null ? null : [
                'id' => $dashboard->company->id,
                'name' => $dashboard->company->displayName(),
            ],
            'connection' => $dashboard->connection === null ? null : [
                'id' => $dashboard->connection->id,
                'name' => $dashboard->connection->name,
            ],
            'widget_count' => count($dashboard->layout()),
            'layout_version' => $dashboard->layout_version,
            'updated_at' => $dashboard->updated_at?->toIso8601String(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function templates(): array
    {
        $out = [];

        $user = request()->user();
        // Asked only for the kinds that a beginning is made of beside those everybody has.
        $isOffered = $user !== null && app(WordsOfTheCenters::class)->in([WidgetKind::ENTERPRISE_VIEW], $user) !== [];

        foreach (DashboardTemplates::catalogue() as $key => $spec) {
            // A beginning out of a center that is closed to this reader, or off, would be a page of refusals.
            if (isset($spec['permission']) && ! ($isOffered && $user->hasPermission($spec['permission']))) {
                continue;
            }

            $out[] = [
                'key' => $key,
                'label' => $spec['label'],
                'label_ar' => $spec['label_ar'],
                'description' => $spec['description'],
                'description_ar' => $spec['description_ar'],
                'activities' => $spec['activities'],
                'widget_count' => count($spec['widgets']),
            ];
        }

        return $out;
    }

    private function refuse(InvalidWidget $cause): JsonResponse
    {
        return response()->json([
            'error' => 'invalid_widget',
            // Written by `DashboardLayout` about the widget this reader just submitted, the
            // way CustomerController returns its own. Shaped as a Laravel validation error so
            // the builder can mark the control they got wrong.
            // @redaction-exempt — this application's own validation sentence, as above.
            'message' => $cause->getMessage(),
            'message_ar' => $cause->arabic,
            // @redaction-exempt — the same sentence, under the field it is about.
            'errors' => [$cause->field => [app()->getLocale() === 'ar' ? $cause->arabic ?? $cause->getMessage() : $cause->getMessage()]],
        ], 422);
    }
}
