<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Trust;

use App\Domain\Access\AuditLogger;
use App\Domain\Fabric\Authority\NotSettled;
use App\Domain\Fabric\Contracts\AsksForApproval;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Support\ReadOnce;
use App\Models\FabricTrustTarget;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** What a company expects of each dataset, agreed by two people. Without it there is no whole to measure a part against. */
final readonly class Targets
{
    public function __construct(private AsksForApproval $approval, private AuditLogger $audit) {}

    /**
     * What holds now, by company and dataset.
     *
     * @param  list<int>  $companies
     * @return array<int, array<string, FabricTrustTarget>>
     */
    public function standing(array $companies): array
    {
        $found = [];

        $rows = ReadOnce::of('what is expected of '.implode(',', $companies), static fn (): array => DB::table('fabric_trust_targets')->whereIn('legal_entity_id', $companies)->where('state', FabricTrustTarget::STANDS)->orderBy('decided_at')->orderBy('id')->get()->all());

        foreach (FabricTrustTarget::hydrate($rows) as $one) {
            $found[(int) $one->legal_entity_id][$one->dataset] = $one;
        }

        return $found;
    }

    /**
     * @param  array{whole_from?: ?string, whole_percent?: ?string, fresh_minutes?: ?int, tolerance_percent?: ?string}  $expected
     *
     * @throws NotSettled
     */
    public function propose(int $company, string $dataset, array $expected, string $because, User $by): FabricTrustTarget
    {
        Datasets::get($dataset);

        return DB::transaction(function () use ($company, $dataset, $expected, $because, $by): FabricTrustTarget {
            LegalEntity::query()->whereKey($company)->lockForUpdate()->firstOrFail(['id']);
            $before = FabricTrustTarget::query()->where('legal_entity_id', $company)->where('dataset', $dataset);
            (clone $before)->where('state', FabricTrustTarget::PROPOSED)->exists() && throw new NotSettled([NotSettled::ALREADY_WAITING]);
            $stands = $this->standing([$company])[$company][$dataset] ?? null;
            $proposed = new FabricTrustTarget(['legal_entity_id' => $company, 'dataset' => $dataset, 'version' => 1 + (int) $before->max('version'), ...$expected, 'because' => $because, 'proposed_by' => $by->id]);

            if ($stands !== null && self::expected($stands) === self::expected($proposed)) {
                throw new NotSettled(['nothing_changes']);
            }

            $proposed->save();
            $this->approval->ask($proposed, $by, $because);
            $this->audit->log('enterprise.trust_target.proposed', $proposed, [], ['dataset' => $dataset, 'version' => $proposed->version], $by);

            return $proposed;
        });
    }

    /** @return array{dataset: string, whole_from: ?string, whole_percent: ?string, fresh_minutes: ?int, tolerance_percent: ?string} */
    public static function expected(FabricTrustTarget $one): array
    {
        $percent = static fn (mixed $given): ?string => $given === null ? null : bcadd((string) $given, '0', 2);

        return [
            'dataset' => $one->dataset, 'whole_from' => $one->whole_from?->toDateString(), 'whole_percent' => $percent($one->whole_percent),
            'fresh_minutes' => $one->fresh_minutes === null ? null : (int) $one->fresh_minutes, 'tolerance_percent' => $percent($one->tolerance_percent),
        ];
    }
}
