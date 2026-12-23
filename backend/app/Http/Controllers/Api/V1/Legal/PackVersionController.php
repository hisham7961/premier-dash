<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CombinedScopeNotPermitted;
use App\Domain\Access\Permissions;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\Packs\NextVersion;
use App\Domain\Legal\Packs\PackDryRuns;
use App\Domain\Legal\Packs\PackFile;
use App\Domain\Legal\Packs\PackImpact;
use App\Domain\Legal\Packs\PackSheet;
use App\Domain\Legal\Packs\PathToForce;
use App\Domain\Legal\Packs\WorkInHand;
use App\Http\Controllers\Controller;
use App\Http\Support\NamedEntities;
use App\Http\Support\Refusal;
use App\Models\CountryPackVersion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One version of a pack: everything on its page, trying it out before it is published, what it would
 * change for the reader's companies, and starting the next one from it.
 */
final class PackVersionController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** Every version being prepared, and what each one waits for. */
    public function waiting(Request $request, WorkInHand $work): JsonResponse
    {
        $asked = $request->validate(['jurisdiction_id' => ['sometimes', 'nullable', 'integer', 'min:1']]);
        $found = $work->rows(isset($asked['jurisdiction_id']) ? (int) $asked['jurisdiction_id'] : null);

        return response()->json(['data' => $found['rows'], 'meta' => ['total' => $found['total'], 'shown' => count($found['rows'])]]);
    }

    /** One version whole, beside the one it replaces or beside another one named by `with`. */
    public function show(Request $request, int $pack, int $version, PackSheet $sheet): JsonResponse
    {
        $row = self::versionOf($pack, $version);

        if ($row === null) {
            return Refusal::notFound('legal_rules');
        }

        $with = $request->integer('with');
        $against = $with > 0 && $with !== $version ? self::versionOf($pack, $with) : null;

        return $with > 0 && $against === null
            ? Refusal::notFound('legal_rules')
            : response()->json(['data' => $sheet->of($row, $against)]);
    }

    /** Correct a version while it is being prepared: its name, its days, what it says about itself. */
    public function update(Request $request, int $pack, int $version, CountryPackRegistry $packs, PathToForce $path): JsonResponse
    {
        $row = self::versionOf($pack, $version);

        if ($row === null) {
            return Refusal::notFound('legal_rules');
        }

        $data = $request->validate(self::described());
        [$revised, $problems] = $packs->reviseVersion($row, $data);

        if ($revised === null) {
            return Refusal::because($problems, 'legal_rules');
        }

        $this->audit->log('legal.country_pack_version.revised', $revised, array_keys($data), [
            'version_label' => $revised->version_label,
            'effective_from' => $revised->effective_from?->toDateString(),
        ], $request->user());

        return response()->json(['data' => ['id' => (int) $revised->id, 'version_label' => $revised->version_label, 'path' => $path->ofPack($revised)]]);
    }

    /**
     * Try a version out: every rule beside the one in force, and every case the rules carry.
     *
     * What came of it is kept, because publishing asks for it. Nothing else is written.
     */
    public function dryRun(Request $request, int $pack, int $version, PackDryRuns $runs): JsonResponse
    {
        $row = self::versionOf($pack, $version);

        if ($row === null) {
            return Refusal::notFound('legal_rules');
        }

        [$run, $problems] = $runs->run($row, $request->user());

        if ($run === null) {
            return Refusal::because($problems, 'legal_rules');
        }

        $this->audit->log('legal.country_pack_version.tried_out', $row, [], [
            'dry_run_id' => (int) $run->id,
            'verdict' => $run->verdict,
            'cases_passed' => (int) $run->cases_passed,
            'cases_failed' => (int) $run->cases_failed,
        ], $request->user());

        return response()->json(['data' => PackDryRuns::told($run, $row, true)], 201);
    }

    /**
     * What publishing it would change for the companies named: the duties that begin, end, move or
     * stop being answerable, and what they would be charged. A duty that turns on something this
     * reader may not see says so. Nothing of it is kept.
     */
    public function impact(Request $request, int $pack, int $version, PackImpact $impact): JsonResponse
    {
        $row = self::versionOf($pack, $version);

        if ($row === null) {
            return Refusal::notFound('legal_rules');
        }

        $ids = NamedEntities::ids($request);

        if (count($ids) > 1 && ! $request->user()->hasPermission(Permissions::REPORTS_VIEW_COMBINED)) {
            throw CombinedScopeNotPermitted::forLegalEntities();
        }

        $entities = NamedEntities::find($ids);

        return $entities === []
            ? Refusal::notFound('legal_rules')
            : response()->json(['data' => $impact->of($row, $entities, $request->user())]);
    }

    /**
     * Start a version from this one, with every rule, source and case it carries.
     *
     * Also the way back to an earlier wording: what was replaced is never put in force again, it is
     * said again in a new version that goes the whole way.
     */
    public function next(Request $request, int $pack, int $version, NextVersion $next): JsonResponse
    {
        $row = self::versionOf($pack, $version);

        if ($row === null) {
            return Refusal::notFound('legal_rules');
        }

        [$drafted, $problems] = $next->from($row, $request->validate(self::described(new: true)), $request->user());

        if ($drafted === null) {
            return Refusal::because($problems, 'legal_rules');
        }

        $this->audit->log('legal.country_pack_version.recorded', $drafted, [], [
            'country_pack_id' => (int) $drafted->country_pack_id,
            'version_label' => $drafted->version_label,
            'started_from_id' => (int) $row->id,
            'rules' => $drafted->ruleVersions()->count(),
        ], $request->user());

        return response()->json(['data' => ['id' => (int) $drafted->id, 'version_label' => $drafted->version_label]], 201);
    }

    /**
     * The pack as a file another installation can read, with the hash of what is in it.
     *
     * The law of a place belongs to no company, which is as far as a policy reaches, so the export
     * permission is what it costs.
     */
    public function file(Request $request, int $pack, int $version): JsonResponse
    {
        $row = self::versionOf($pack, $version);

        if ($row === null) {
            return Refusal::notFound('legal_rules');
        }

        $file = PackFile::of($row);

        $this->audit->log('legal.country_pack_version.exported', $row, [], [
            'version_label' => $row->version_label,
            'content_digest' => $file['content_hash'],
        ], $request->user());

        return response()->json(['data' => $file]);
    }

    /** @return array<string, list<string>> */
    private static function described(bool $new = false): array
    {
        return [
            'version_label' => [$new ? 'required' : 'sometimes', 'string', 'max:64'],
            'summary' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'summary_ar' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'published_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'effective_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'effective_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }

    /** A version of this pack, or null, so that a mismatched pair is not found. */
    private static function versionOf(int $pack, int $version): ?CountryPackVersion
    {
        return CountryPackVersion::query()->where('country_pack_id', $pack)->whereKey($version)->first();
    }
}
