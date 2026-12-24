<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\MissingPermission;
use App\Domain\Legal\Closing\ClosingProblems;
use App\Domain\Legal\Closing\ClosingReadiness;
use App\Domain\Reporting\Definition\ReportPackages;
use App\Http\Controllers\Concerns\SendsExportedFiles;
use App\Http\Controllers\Controller;
use App\Models\ClosingPackage;
use App\Models\ClosingPeriod;
use App\Models\User;
use App\Providers\Legal\ClosingPackages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The packages made from a close: what there is, making one, and taking one away.
 */
class ClosingPackageController extends Controller
{
    use SendsExportedFiles;

    public function __construct(
        private readonly ClosingPackages $packages,
        private readonly ClosingReadiness $readiness,
    ) {}

    public function index(Request $request, ClosingPeriod $period): JsonResponse
    {
        $user = $this->user($request);
        $made = ClosingPackage::query()
            ->where('closing_period_id', '=', $period->id)
            ->with(['export', 'maker', 'version'])
            ->orderByDesc('id')
            ->limit(50)
            ->get();
        $stateNow = $made->isEmpty() ? '' : $this->readiness->stateNow($period);

        return response()->json(['data' => [
            'may_be_made' => array_map(static function (string $kind) use ($period, $user): array {
                $problems = ClosingPackages::problemsMaking($period, $kind, $user);

                return ['kind' => $kind, ...self::named($kind), 'problems' => $problems, 'details' => self::explain($problems, $kind, $user)];
            }, ClosingPackages::KINDS),
            'packages' => $made
                ->map(fn (ClosingPackage $package): array => $this->present($package, $period, $stateNow, $user))
                ->all(),
            'disclaimer' => ClosingReadiness::disclaimer(),
        ]]);
    }

    public function store(Request $request, ClosingPeriod $period): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'string', 'max:32'],
            // A version of the period as it was signed. Left out, it is the period as it is.
            'version' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ]);
        $user = $this->user($request);

        [$package, $problems] = $this->packages->make($period, (string) $data['kind'], $user, app()->getLocale(), isset($data['version']) ? (int) $data['version'] : null);

        if ($package === null) {
            return response()->json(
                [
                    'error' => $problems === ['not_permitted'] ? 'forbidden' : 'unprocessable',
                    'problems' => $problems,
                    'details' => self::explain($problems, (string) $data['kind'], $user),
                ],
                $problems === ['not_permitted'] ? 403 : 422,
            );
        }

        return response()->json(
            ['data' => $this->present($package, $period, (string) $package->source_fingerprint, $user)],
            201,
        );
    }

    /**
     * The bytes, for anybody entitled to the figures in them and not only whoever made it.
     *
     * The company is settled by the time this runs: a package of another one is not found.
     */
    public function download(Request $request, ClosingPackage $package): StreamedResponse|JsonResponse
    {
        $user = $this->user($request);

        $ofTheBooks = ClosingPackages::whatTheBooksLack($package->period, $user);

        if ($ofTheBooks !== null || ! ReportPackages::permits((string) $package->kind, $user, self::carriedBy($package))) {
            $lacks = ReportPackages::whatIsMissing((string) $package->kind, $user, self::carriedBy($package)) ?? $ofTheBooks;
            $needs = MissingPermission::field($lacks, $user) ?? ['en' => '', 'ar' => ''];

            return response()->json([
                'error' => 'not_permitted',
                'message' => trim('This package holds figures your role does not include. '.$needs['en']),
                'message_ar' => trim('تتضمن هذه الحزمة أرقاماً لا يشملها دورك. '.$needs['ar']),
                'permission' => $lacks,
            ], 403);
        }

        $export = $package->export;

        if ($export === null || ! $export->isDownloadable()) {
            return response()->json([
                'error' => 'expired',
                'message' => 'This package is no longer kept. Make it again.',
                'message_ar' => 'لم تعد هذه الحزمة محفوظة. أصدرها من جديد.',
            ], 410);
        }

        return $this->sendExportedFile(
            $export,
            str_replace('_', '-', (string) $package->kind).'-'.$package->created_at?->format('Y-m-d').'.zip',
            fn () => $this->packages->recordDownload($package, $user),
        );
    }

    /** @return array<string, mixed> */
    private function present(ClosingPackage $package, ClosingPeriod $period, string $stateNow, User $user): array
    {
        $overtaken = $this->packages->overtaken($package, $period, $stateNow);
        $export = $package->export;
        $may = ReportPackages::permits((string) $package->kind, $user, self::carriedBy($package)) && ClosingPackages::whatTheBooksLack($period, $user) === null;

        return [
            'id' => (int) $package->id,
            'kind' => (string) $package->kind,
            ...self::named((string) $package->kind),
            'language' => (string) $package->language,
            'made_by' => $package->maker?->name,
            'made_at' => $package->created_at?->toIso8601String(),
            'made_from_approved_figures' => $package->wasSigned(),
            // Which version of the period these figures are, where they were signed.
            'version' => $package->version?->number,
            'stands' => $overtaken === null,
            'overtaken_because' => $overtaken['en'] ?? null,
            'overtaken_because_ar' => $overtaken['ar'] ?? null,
            'figures_digest' => $package->figures()->value('payload_digest'),
            'content_digest' => (string) $package->content_digest,
            'sha256' => $export?->content_sha256,
            'bytes' => $export?->file_size === null ? null : (int) $export->file_size,
            'kept' => $export?->held_for !== null,
            'expires_at' => $export?->expires_at?->toIso8601String(),
            'download_url' => $may && $export?->isDownloadable() === true
                ? '/api/v1/legal/closing/packages/'.$package->id.'/download'
                : null,
            'withheld' => ! $may,
            'withheld_because' => $may ? null : MissingPermission::field(ReportPackages::whatIsMissing((string) $package->kind, $user, self::carriedBy($package)), $user),
        ];
    }

    /**
     * What stops one from being made. A permission that is missing is named.
     *
     * @param  list<string>  $problems
     * @return list<array{code: string, en: string, ar: string}>
     */
    private static function explain(array $problems, string $kind, User $user): array
    {
        $needs = $problems === ['not_permitted'] ? MissingPermission::field(ReportPackages::whatIsMissing($kind, $user), $user) : null;

        return $needs === null ? ClosingProblems::explain($problems) : [['code' => 'not_permitted', ...$needs]];
    }

    /** @return list<string> what this one holds and another of its kind need not */
    private static function carriedBy(ClosingPackage $package): array
    {
        return array_values(array_filter((array) ($package->export?->filters['carries'] ?? []), is_string(...)));
    }

    /** @return array{label: string, label_ar: string} */
    private static function named(string $kind): array
    {
        $label = ReportPackages::label($kind);

        return ['label' => $label['en'], 'label_ar' => $label['ar']];
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
