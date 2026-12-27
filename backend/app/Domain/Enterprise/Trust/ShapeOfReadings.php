<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Trust;

use App\Domain\Fabric\Trust\Drifts;
use App\Models\ConnectRun;
use App\Models\FabricDrift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What the last readings met that nobody described, and what they no longer had: each becomes a question once, and is
 * closed by a later reading that has the field again, or by a connector that was taught the word.
 */
final readonly class ShapeOfReadings
{
    private const int DAYS_BACK = 14;

    public function __construct(private Drifts $drifts) {}

    /** @return list<FabricDrift> those that are new */
    public function look(int $company): array
    {
        $found = [];
        $runs = DB::table('connect_runs as r')->join('connect_streams as s', 's.id', '=', 'r.connect_stream_id')->join('connect_sources as o', 'o.id', '=', 'r.connect_source_id')
            ->where('r.legal_entity_id', $company)->whereNotNull('r.ended_at')->where('r.ended_at', '>=', now()->subDays(self::DAYS_BACK))->where('r.rows_seen', '>', 0)
            ->orderBy('r.id')->get(['r.id', 'r.connect_source_id', 's.dataset', 'r.told', 'r.ended_at', 'r.manifest_version', 'r.lane', 'o.zone']);

        foreach ($runs as $run) {
            $told = (array) json_decode((string) $run->told, true);
            [$words, $missing] = [array_map(strval(...), array_keys((array) ($told['words'] ?? []))), array_values((array) ($told['missing'] ?? []))];
            $ended = CarbonImmutable::parse($run->ended_at);
            // A page of older months says how it was told then, and nothing of what is told today.
            $isOfThePast = $run->lane === ConnectRun::PAST;
            $found = [...$found, ...$this->drifts->shape($company, (int) $run->connect_source_id, $run->dataset, (int) $run->id, $words, $isOfThePast ? [] : $missing, $ended->setTimezone((string) $run->zone)->toDateString(), $ended)];

            foreach (FabricDrift::query()->where('connect_source_id', $run->connect_source_id)->where('dataset', $run->dataset)->where('state', '<>', FabricDrift::MENDED)->where('connect_run_id', '<', $run->id)->whereIn('kind', [FabricDrift::FIELD, FabricDrift::WORD, FabricDrift::STATE])->get() as $before) {
                $isToldAgain = $before->kind === FabricDrift::FIELD
                    ? ! $isOfThePast && $this->drifts->isToldAgain($before, (int) $run->id)
                    : ! in_array($before->field.':'.$before->word, $words, true) && (int) $run->manifest_version > (int) DB::table('connect_runs')->where('legal_entity_id', $company)->where('id', $before->connect_run_id)->value('manifest_version');
                $isToldAgain && $this->drifts->mend($before, $ended);
            }
        }

        return array_values(array_filter($found, static fn (FabricDrift $one): bool => $one->refresh()->state === FabricDrift::OPEN));
    }
}
