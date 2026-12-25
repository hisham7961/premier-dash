<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Access\Permissions;
use App\Domain\Strategy\Contracts\AddsToABrief;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Said;
use App\Domain\Workforce\Contracts\Ledger;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Orders\OrderList;
use App\Domain\Workforce\Orders\Stage;
use App\Models\LegalEntity;
use App\Models\WorkforceMeetingItem;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Illuminate\Database\Eloquent\Builder;

/**
 * The part of the Chief of Staff in the brief of a company: what the employees finished in these days, what holds them
 * up, what waits for a person, what was decided, what comes next, what it costs, and the risks and chances that stand
 * in the records (`RisksAndChances`). It counts records and judges
 * nothing. What a personal assistant does for its person is in none of it.
 */
final readonly class WorkforceInABrief implements AddsToABrief
{
    public function __construct(private OfficeContext $offices, private WorkforceSwitch $switch, private Ledger $ledger, private RisksAndChances $ahead) {}

    public function speaksOf(LegalEntity $company): bool
    {
        return $this->switch->isOn() && $this->officeOf($company) !== null;
    }

    public function part(BriefAsk $ask): ?BriefPart
    {
        $office = $this->switch->isOn() ? $this->officeOf($ask->who->company) : null;

        return $office === null ? null : $this->offices->upkeep(fn (): BriefPart => $this->told($office, $ask), $office);
    }

    private function told(WorkforceOffice $office, BriefAsk $ask): BriefPart
    {
        $title = Said::of('strategy_office.workforce.title');
        $of = static fn (): Builder => WorkforceOrder::query()->whateverItNeeds()->where('office_id', $office->id)->whereNull('private_to')->whereNotNull('deployment_id');
        $in = static fn (Builder $some, string $moment): Builder => $some->where($moment, '>=', $ask->days->utcStart())->where($moment, '<', $ask->days->utcEndExclusive());
        $at = static fn (string $stage): string => '/workforce/work?office='.$office->id.'&stage='.$stage;
        $facts = [];
        $add = static function (string $key, int $number, string $severity, string $link) use (&$facts, $ask): void {
            $number > 0 && $facts[] = new BriefFact(Said::of('strategy_office.workforce.'.$key, ['number' => $number]), $severity, $ask->days->endDate(), needs: [Permissions::WORKFORCE_VIEW], link: $link, about: 'workforce:'.$key);
        };

        // By the moment it was done. Whoever closes it later changes nothing of that.
        $add('finished', $of()->whereIn('stage', [Stage::Completed->value, Stage::Closed->value])->whereHas('task', static fn (Builder $its): Builder => $in($its->withoutGlobalScopes(), 'completed_at'))->count(), 'low', $at('completed'));
        $add('did_not_succeed', $of()->where('stage', Stage::Failed->value)->count(), 'high', $at('failed'));
        $add('held_up', $of()->where('stage', Stage::Blocked->value)->count(), 'medium', $at('blocked'));
        $add('overdue', OrderList::overdue($of())->count(), 'medium', '/workforce/work?office='.$office->id.'&overdue=1', true);
        $add('waits_for_you', $of()->whereIn('stage', [Stage::NeedsAnswer->value, Stage::NeedsApproval->value, Stage::InReview->value])->count(), 'medium', '/workforce/work?office='.$office->id, true);
        $add('decided', $in(WorkforceMeetingItem::query()->whateverItNeeds()->where(['office_id' => $office->id, 'kind' => 'decision', 'state' => 'approved']), 'decided_at')->count(), 'low', '/workforce/meetings?office='.$office->id);
        $add('comes_next', $of()->whereIn('stage', [Stage::Planned->value, Stage::Queued->value, Stage::Running->value, Stage::RetryScheduled->value])->count(), 'low', $at('queued'));

        foreach ($this->ledger->of($office, 'office', (int) $office->id)->actual as $one) {
            $facts[] = new BriefFact(Said::of('strategy_office.workforce.cost', $one), 'low', $ask->days->endDate(), needs: [Permissions::WORKFORCE_VIEW, Permissions::WORKFORCE_VIEW_COSTS], link: '/workforce/costs?office='.$office->id, about: 'workforce:cost:'.$one['currency']);
        }

        // What threatens and what opens, out of the records. Where there is none, that is a line too.
        return BriefPart::of('workforce', $title, [...$facts, ...$this->ahead->of($office, $ask)], true);
    }

    private function officeOf(LegalEntity $company): ?WorkforceOffice
    {
        return $this->offices->upkeep(static fn (): ?WorkforceOffice => WorkforceOffice::query()->where('legal_entity_id', $company->id)->where('state', WorkforceOffice::ON)->first());
    }
}
