<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy\Place;

use App\Domain\Legal\Work\Assignee;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Deliverables;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderDraft;
use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\SkillResult;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\User;
use App\Models\WorkforceDeployment;
use Illuminate\Support\Str;
use LogicException;

/** What a reviewer and whoever compares models need in front of them: the finished work of a colleague, and a model nobody asked anything yet. */
final readonly class WorkOfInvention
{
    public const MODEL = 'Practice Model';

    public function __construct(private OrderBoard $board, private Deliverables $results, private OfficeContext $offices) {}

    /** @return int the number of work whose result gives an amount of money and not its currency */
    public function ofAColleague(WorkforceDeployment $colleague, User $person): int
    {
        $for = ActingFor::person($person, $colleague->office()->firstOrFail());
        $order = $this->offices->as($for, fn () => $this->board->give(new OrderDraft(title: 'Practice sales', purpose: 'What was sold last month', to: Assignee::employee($colleague), expects: ['result' => 'The sales']), $for))->order;
        [$made, $problems] = $order === null ? [null, ['no_order']] : $this->results->make($order, [new SkillResult(SkillResult::DONE, figures: [
            new Figure('net_invoiced_sales', ['en' => 'Net sales', 'ar' => 'صافي المبيعات'], '780.000', 'money', asOf: now()->toDateString()),
        ])]);

        return $made === null ? throw new LogicException('Work of invention could not be laid: '.implode(', ', $problems)) : (int) $order->id;
    }

    /** It is switched on and stands in no profile, so nothing is ever sent to it. */
    public function aModelNobodyAsked(): void
    {
        $provider = AiProvider::query()->create(['key' => 'practice-'.Str::uuid(), 'name' => 'Practice Provider', 'name_ar' => 'مزود تدريبي', 'kind' => 'openai', 'is_local' => true, 'max_classification' => 'public', 'approved_at' => now(), 'is_enabled' => true]);
        AiModel::query()->create(['ai_provider_id' => $provider->id, 'gateway_name' => 'practice-'.Str::uuid(), 'name' => self::MODEL, 'name_ar' => 'نموذج تدريبي', 'is_enabled' => true]);
    }
}
