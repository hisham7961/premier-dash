<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Odoo\ModelRegistry;
use App\Domain\Quality\Finding;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use Illuminate\Support\Facades\DB;

/**
 * Fields this platform asks for that the connected database does not expose.
 *
 * `ModelRegistry` divides every model's fields into **required** — the model cannot be mirrored
 * without them — and **optional**, which exist on some Odoo versions and not others. Capability
 * discovery asks each database what it actually has and records the answer in
 * `odoo_capabilities.fields`, with anything the registry wanted and did not find in
 * `missing_fields`. §30 names both halves as separate conditions, and they are separate findings
 * here for a reason that is easy to miss: a missing **required** field means a model is not being
 * read at all, while a missing **optional** field means a figure over a model that is otherwise
 * complete is unavailable. One is a broken step; the other is correct behaviour with a consequence.
 *
 * Two subclasses so the registry can name §30's two conditions separately while the query stays in
 * one place — {@see MissingRequiredFields} and {@see MissingOptionalFields}.
 *
 * **Odoo renames fields between versions, and that is the usual cause.** `res.currency.rate` has
 * carried `rate`, `company_rate` and `inverse_company_rate` at different times; all three are
 * registered optional for exactly that reason. So an optional field reported missing here is more
 * often a version difference the platform already handles than a fault, and the finding says so
 * rather than implying the database is wrong.
 */
abstract class MissingFields extends MirrorCheck
{
    public function dataset(): string
    {
        return 'Odoo model fields';
    }

    public function affectedMetrics(): array
    {
        return [];
    }

    /** Which half of the registry's field lists this check is about. */
    abstract protected function tier(): string;

    public function run(QualityScope $scope): array
    {
        $connections = $scope->connectionIds();

        if ($connections === []) {
            return [];
        }

        $required = $this->tier() === 'required';
        $findings = [];

        foreach ($connections as $connectionId) {
            $rows = DB::table('odoo_capabilities')
                ->where('odoo_connection_id', $connectionId)
                ->where('available', true)
                ->where('readable', true)
                ->whereNotNull('fields')
                ->get();

            if ($rows->isEmpty()) {
                continue;
            }

            $clean = 0;

            foreach ($rows as $row) {
                $model = (string) $row->model;
                $spec = ModelRegistry::get($model);

                if ($spec === null || ($spec['tier'] ?? 'probe') === 'probe' || ModelRegistry::mayBeLeftOut($model)) {
                    continue;
                }

                /** @var array<string, mixed> $available */
                $available = json_decode((string) $row->fields, true) ?: [];
                $wanted = $spec[$required ? 'required' : 'optional'] ?? [];
                $absent = array_values(array_filter(
                    $wanted,
                    static fn (string $field): bool => ! array_key_exists($field, $available),
                ));

                if ($absent === []) {
                    $clean++;

                    continue;
                }

                $findings[] = $required
                    ? $this->confirmed(
                        Finding::CRITICAL,
                        [
                            'en' => $model.' is missing '.count($absent).' field'
                                .(count($absent) === 1 ? '' : 's').' it cannot be mirrored without',
                            'ar' => 'ينقص '.$model.' '.count($absent).' حقلاً لا يمكن نسخه بدونها',
                        ],
                        [
                            'en' => 'Absent: '.implode(', ', $absent).'. Every figure over this '
                                .'model is read from records that could not be stored correctly, '
                                .'or from no records at all.',
                            'ar' => 'الغائب: '.implode('، ', $absent).'. وكل رقم على هذا النموذج '
                                .'مقروء من سجلات تعذّر تخزينها صحيحةً، أو من لا سجلات أصلاً.',
                        ],
                        ['model' => $model, 'missing_fields' => $absent, 'fields_available' => count($available)],
                        $connectionId, $scope->connectionName($connectionId), null, null,
                        $row->probed_at === null ? null : (string) $row->probed_at,
                    )
                    : $this->warning(
                        Finding::LOW,
                        [
                            'en' => $model.' does not expose '.count($absent).' optional field'
                                .(count($absent) === 1 ? '' : 's'),
                            'ar' => 'لا يعرض '.$model.' '.count($absent).' حقلاً اختيارياً',
                        ],
                        [
                            'en' => 'Absent: '.implode(', ', $absent).'. These are registered '
                                .'optional because Odoo has moved or renamed them between versions, '
                                .'so this is usually a version difference the platform already '
                                .'handles rather than a fault. A figure that needs one of them is '
                                .'reported unavailable with its reason rather than estimated.',
                            'ar' => 'الغائب: '.implode('، ', $absent).'. وهذه مسجَّلة اختيارية لأن '
                                .'أودو نقلها أو غيّر أسماءها بين الإصدارات، فهذا غالباً فرق إصدار '
                                .'تتعامل معه المنصة أصلاً لا عطل. والرقم الذي يحتاج أحدها يُعرض غير '
                                .'متاح مع سببه لا مقدَّراً.',
                        ],
                        ['model' => $model, 'missing_fields' => $absent, 'fields_available' => count($available)],
                        $connectionId, $scope->connectionName($connectionId), null, null,
                        $row->probed_at === null ? null : (string) $row->probed_at,
                    );
            }

            if ($clean > 0) {
                $findings[] = $this->clean(
                    [
                        'en' => $clean.' probed model'.($clean === 1 ? '' : 's').' expose every '
                            .$this->tier().' field this platform asks for.',
                        'ar' => $clean.' نموذجاً مفحوصاً تعرض كل حقل '
                            .($required ? 'مطلوب' : 'اختياري').' تطلبه هذه المنصة.',
                    ],
                    ['models_complete' => $clean],
                    (string) $rows->max('probed_at'),
                );
            }
        }

        return $findings;
    }

    protected function labelAr(): string
    {
        return $this->tier() === 'required' ? 'حقول مطلوبة ناقصة' : 'حقول اختيارية ناقصة';
    }
}
