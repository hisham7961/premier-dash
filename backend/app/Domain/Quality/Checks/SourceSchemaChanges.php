<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Odoo\ModelRegistry;
use App\Domain\Quality\Finding;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use App\Domain\Support\PeriodName;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Odoo models whose shape moved under the mirror.
 *
 * An Odoo upgrade can rename a field, a module can add one, and an uninstalled module takes its
 * fields away. Before this condition existed, none of that left a trace: capability discovery
 * overwrote the stored field map at every probe, so a figure that stopped being available did so
 * with no record of when or why, and the only evidence was an owner noticing a blank column.
 *
 * `CapabilityDiscovery` now records a digest of each model's field **names** and the moment it last
 * differed, with what appeared and disappeared. This reads that.
 *
 * **A field disappearing is a discrepancy; one appearing is not.** A field this platform asks for
 * that has gone is a figure that has stopped working. A field that has appeared is Odoo offering
 * something new, which costs nothing and is reported only because it dates the upgrade — and dating
 * the upgrade is what lets an owner connect "the margin column went blank" to "we upgraded on the
 * fourteenth".
 *
 * **Only recent changes are reported.** A shape that moved two years ago and has worked since is
 * history, not a finding. `WINDOW_DAYS` is the line, and the evidence always carries the date so a
 * reader can see how recent "recent" was.
 */
final class SourceSchemaChanges extends MirrorCheck
{
    /** How recently the shape must have moved to still be a finding. */
    private const WINDOW_DAYS = 90;

    public function key(): string
    {
        return 'source_schema_changes';
    }

    public function dataset(): string
    {
        return 'Odoo model shape';
    }

    public function affectedMetrics(): array
    {
        return [];
    }

    protected function label(): string
    {
        return 'Source schema changes';
    }

    protected function labelAr(): string
    {
        return 'تغيّرات مخطّط المصدر';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Where a field this platform needs has gone, check whether this Odoo version '
                .'names it differently and report it — the platform registers several spellings of '
                .'the fields Odoo has renamed before, and a new one belongs in that list. Where '
                .'fields have only appeared, nothing needs doing.',
            'ar' => 'حيث يغيب حقل تحتاجه هذه المنصة، تحقّق هل يسمّيه إصدار أودو هذا باسم مختلف '
                .'وأبلِغ عنه — فالمنصة تسجّل عدة تسميات للحقول التي غيّر أودو أسماءها من قبل، '
                .'والتسمية الجديدة تنتمي إلى تلك القائمة. وحيث لم تظهر إلا حقول جديدة، فلا شيء يلزم.',
        ];
    }

    protected function retryAction(): ?string
    {
        return 'api.v1.admin.sync.discover';
    }

    public function run(QualityScope $scope): array
    {
        $connections = $scope->connectionIds();

        if ($connections === []) {
            return [];
        }

        $since = CarbonImmutable::now()->subDays(self::WINDOW_DAYS);

        $rows = DB::table('odoo_capabilities')
            ->whereIn('odoo_connection_id', $connections)
            ->whereNotIn('model', ModelRegistry::modelsThatMayBeLeftOut())
            ->whereNotNull('shape_changed_at')
            ->where('shape_changed_at', '>=', $since)
            ->orderByDesc('shape_changed_at')
            ->get();

        if ($rows->isEmpty()) {
            return [$this->clean(
                [
                    'en' => 'No model has changed shape in the last '.self::WINDOW_DAYS.' days. A '
                        .'model probed only once has no shape to have changed from, and is not '
                        .'counted either way.',
                    'ar' => 'لم يتغيّر شكل أي نموذج خلال '.self::WINDOW_DAYS.' يوماً الماضية. '
                        .'والنموذج المفحوص مرة واحدة لا شكل سابق له ليتغيّر عنه، ولا يُحتسب في أي اتجاه.',
                ],
                ['window_days' => self::WINDOW_DAYS],
                $this->mirrorWrittenAt($connections),
            )];
        }

        $findings = [];

        foreach ($rows as $row) {
            $connectionId = (int) $row->odoo_connection_id;
            $model = (string) $row->model;
            /** @var array{appeared?: list<string>, disappeared?: list<string>, fields_before?: int, fields_now?: int} $change */
            $change = json_decode((string) $row->shape_change, true) ?: [];
            $appeared = $change['appeared'] ?? [];
            $disappeared = $change['disappeared'] ?? [];

            // Only the fields this platform actually asks for matter. Odoo models carry hundreds
            // of fields nothing here reads, and reporting their comings and goings would bury the
            // one rename that cost a figure.
            $wanted = ModelRegistry::allFields($model);
            $lost = array_values(array_intersect($disappeared, $wanted));
            $on = BusinessTime::dayOf(CarbonImmutable::parse((string) $row->shape_changed_at));

            $evidence = [
                'model' => $model,
                'changed_at' => self::moment($row->shape_changed_at),
                'fields_appeared' => count($appeared),
                'fields_disappeared' => count($disappeared),
                'fields_this_platform_needs_that_went' => $lost,
                'fields_before' => $change['fields_before'] ?? null,
                'fields_now' => $change['fields_now'] ?? null,
            ];

            $findings[] = $lost !== []
                ? $this->confirmed(
                    Finding::HIGH,
                    [
                        'en' => $model.' lost '.count($lost).' field'.(count($lost) === 1 ? '' : 's')
                            .' this platform reads',
                        'ar' => 'فقد '.$model.' حقولاً تقرؤها هذه المنصة، وعددها '.count($lost),
                    ],
                    [
                        'en' => 'Gone since '.PeriodName::day($on, 'en').': '.implode(', ', $lost)
                            .'. Odoo renames fields between versions, so this is most often an '
                            .'upgrade rather than a deletion — but until the new name is '
                            .'registered, every figure that needed the field is unavailable.',
                        'ar' => 'غاب منذ '.PeriodName::day($on, 'ar').': '.implode('، ', $lost)
                            .'. ويغيّر أودو أسماء الحقول بين الإصدارات، فهذا في الغالب ترقية لا '
                            .'حذف — لكن إلى أن تُسجَّل التسمية الجديدة، يبقى كل رقم احتاج الحقل غير متاح.',
                    ],
                    $evidence, $connectionId, $scope->connectionName($connectionId), null, null,
                    (string) $row->probed_at,
                )
                : $this->warning(
                    Finding::LOW,
                    [
                        'en' => $model.' changed shape on '.PeriodName::day($on, 'en'),
                        'ar' => 'تغيّر شكل '.$model.' في '.PeriodName::day($on, 'ar'),
                    ],
                    [
                        'en' => count($appeared).' field'.(count($appeared) === 1 ? '' : 's')
                            .' appeared and '.count($disappeared).' went, and none of the ones that '
                            .'went is a field this platform reads. Reported so the date is on '
                            .'record: it is usually an Odoo upgrade, and knowing when it happened '
                            .'is what connects it to anything that changed on the same day.',
                        'ar' => 'عدد الحقول التي ظهرت '.count($appeared).' والتي غابت '.count($disappeared)
                            .'، وليس في الغائب حقلٌ تقرؤه هذه المنصة. ويُعرض ليُسجَّل التاريخ: فهو '
                            .'غالباً ترقية لأودو، ومعرفة موعدها هي ما يربطها بأي شيء تغيّر في اليوم نفسه.',
                    ],
                    $evidence, $connectionId, $scope->connectionName($connectionId), null, null,
                    (string) $row->probed_at,
                );
        }

        return $findings;
    }
}
