<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills\Ways;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Quality\ModelFit;
use App\Domain\Workforce\Skills\Part;
use App\Domain\Workforce\Skills\Reading;
use App\Domain\Workforce\Skills\SkillCall;
use App\Domain\Workforce\Skills\Words;
use App\Models\LegalEntity;

/**
 * Which model is good enough for which kind of work, as the platform evaluated them and as the page of models shows it.
 * What a case costs stands beside it for whoever sees the costs of the office.
 */
final readonly class ReadsHowModelsDo implements Way
{
    private const COLUMNS = [
        ['key' => 'work', 'kind' => 'text', 'label' => ['en' => 'Kind of work', 'ar' => 'نوع العمل']],
        ['key' => 'model', 'kind' => 'text', 'label' => ['en' => 'Model', 'ar' => 'النموذج']],
        ['key' => 'fit', 'kind' => 'text', 'label' => ['en' => 'Good enough', 'ar' => 'يكفي لهذا العمل']],
        ['key' => 'why', 'kind' => 'text', 'label' => ['en' => 'Reason', 'ar' => 'السبب']],
        ['key' => 'share', 'kind' => 'figure', 'label' => ['en' => 'Answered right', 'ar' => 'أجاب صحيحاً']],
        ['key' => 'cases', 'kind' => 'figure', 'label' => ['en' => 'Cases asked', 'ar' => 'الحالات المسؤولة']],
        ['key' => 'evaluated_on', 'kind' => 'day', 'label' => ['en' => 'Evaluated on', 'ar' => 'تاريخ التقييم']],
    ];

    private const COST = ['key' => 'cost', 'kind' => 'figure', 'label' => ['en' => 'Cost of a case', 'ar' => 'تكلفة الحالة']];

    public function takes(): array
    {
        return [];
    }

    public function requires(): array
    {
        return [];
    }

    public function gives(): array
    {
        return ['figures' => [], 'tables' => ['models']];
    }

    public function named(): string
    {
        return 'models';
    }

    public function take(SkillCall $call, Reading $reading): int
    {
        $office = $call->for->office;
        $seesCosts = OfficesInReach::holdsFor($call->for->user, Permissions::WORKFORCE_VIEW_COSTS, $office);
        $says = static fn (string $key): string => (string) __('workforce_quality.'.$key, [], $reading->language);
        $rows = [];

        foreach (app(ModelFit::class)->table($office) as $kind) {
            foreach ($kind['models'] as $one) {
                $rows[] = [
                    'work' => $says('work_kinds.'.$kind['kind']),
                    'model' => (string) ($reading->language === 'ar' ? ($one['name_ar'] ?? $one['name']) : $one['name']),
                    'fit' => $says('fit_states.'.$one['state']),
                    'why' => $one['why'] === null ? null : $says('fit_why.'.$one['why']),
                    'share' => Reading::cell($one['share'] ?? ['reason' => Unavailable::NOT_YET_MEASURED], 'percent'),
                    'cases' => Reading::cell($one['cases'], 'count'),
                    'evaluated_on' => $one['evaluated_on'],
                ] + ($seesCosts ? ['cost' => Reading::cell($one['cost_micros'] === null ? ['reason' => Unavailable::NOT_YET_MEASURED] : ['value' => bcdiv((string) $one['cost_micros'], '1000000', 6), 'currency' => 'USD'])] : []);
            }
        }

        $part = new Part(LegalEntity::query()->whereKey($office->companyIds())->orderBy('id')->firstOrFail());
        $reading->restsOn([Permissions::WORKFORCE_VIEW, ...$seesCosts ? [Permissions::WORKFORCE_VIEW_COSTS] : []]);
        $reading->table('models', $part, [...self::COLUMNS, ...$seesCosts ? [self::COST] : []], $rows, called: 'model_benchmark');
        $rows === [] || $reading->source('report', 'ai_models', Words::called('model_benchmark')[$reading->language], now()->toDateString());

        return 1;
    }
}
