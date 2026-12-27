<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Datasets;

use App\Models\FabricAdClaim;
use App\Models\FabricAdDay;
use App\Models\FabricBalance;
use App\Models\FabricBill;
use App\Models\FabricCampaign;
use App\Models\FabricCaseEvent;
use App\Models\FabricCharge;
use App\Models\FabricCostLine;
use App\Models\FabricCreative;
use App\Models\FabricDefect;
use App\Models\FabricDispute;
use App\Models\FabricFreight;
use App\Models\FabricFreightCost;
use App\Models\FabricFreightLine;
use App\Models\FabricIncident;
use App\Models\FabricLedgerBalance;
use App\Models\FabricLedgerEntry;
use App\Models\FabricLedgerLine;
use App\Models\FabricListing;
use App\Models\FabricMovement;
use App\Models\FabricOrder;
use App\Models\FabricOrderLine;
use App\Models\FabricParcel;
use App\Models\FabricParcelEvent;
use App\Models\FabricPayout;
use App\Models\FabricPayoutItem;
use App\Models\FabricPlan;
use App\Models\FabricPromotion;
use App\Models\FabricRefund;
use App\Models\FabricResource;
use App\Models\FabricReturn;
use App\Models\FabricReturnLine;
use App\Models\FabricSearchDay;
use App\Models\FabricServiceCheck;
use App\Models\FabricStock;
use App\Models\FabricSubscription;
use App\Models\FabricSupply;
use App\Models\FabricSupplyLine;
use App\Models\FabricUsageDay;
use App\Models\FabricWebDay;
use App\Models\FabricWorkItem;
use Illuminate\Database\Eloquent\Model;

/** One kind of thing a source can tell: its fields, the one that says when, what belongs to it and who may read it. */
final readonly class Dataset
{
    /** @var array<string, class-string<Model>> by dataset, those that belong to another one too */
    private const MODELS = [
        'orders' => FabricOrder::class,
        'order_lines' => FabricOrderLine::class,
        'returns' => FabricReturn::class,
        'return_lines' => FabricReturnLine::class,
        'listings' => FabricListing::class,
        'promotions' => FabricPromotion::class,
        'charges' => FabricCharge::class,
        'refunds' => FabricRefund::class,
        'disputes' => FabricDispute::class,
        'payouts' => FabricPayout::class,
        'payout_items' => FabricPayoutItem::class,
        'balances' => FabricBalance::class,
        'movements' => FabricMovement::class,
        'ledger_balances' => FabricLedgerBalance::class,
        'ledger_entries' => FabricLedgerEntry::class,
        'ledger_lines' => FabricLedgerLine::class,
        'parcels' => FabricParcel::class,
        'parcel_events' => FabricParcelEvent::class,
        'stock' => FabricStock::class,
        'supplies' => FabricSupply::class,
        'supply_lines' => FabricSupplyLine::class,
        'freights' => FabricFreight::class,
        'freight_lines' => FabricFreightLine::class,
        'freight_costs' => FabricFreightCost::class,
        'defects' => FabricDefect::class,
        'campaigns' => FabricCampaign::class,
        'creatives' => FabricCreative::class,
        'ad_days' => FabricAdDay::class,
        'ad_claims' => FabricAdClaim::class,
        'web_days' => FabricWebDay::class,
        'search_days' => FabricSearchDay::class,
        'subscriptions' => FabricSubscription::class,
        'plans' => FabricPlan::class,
        'bills' => FabricBill::class,
        'cost_lines' => FabricCostLine::class,
        'usage_days' => FabricUsageDay::class,
        'service_checks' => FabricServiceCheck::class,
        'incidents' => FabricIncident::class,
        'resources' => FabricResource::class,
        'work_items' => FabricWorkItem::class,
        'case_events' => FabricCaseEvent::class,
    ];

    /** @var list<string> both are asked for each row that comes in */
    private array $needed;

    private ?string $about;

    /**
     * @param  array<string, Field>  $fields
     * @param  array<string, Dataset>  $children  rows that go in, change and leave with it
     * @param  ?GoesOn  $goesOn  null for what happened on a day and was over then
     */
    private function __construct(public string $key, public string $permission, public string $moment, public array $fields, public array $children, public ?GoesOn $goesOn = null)
    {
        $this->needed = array_keys(array_filter($fields, static fn (Field $field): bool => $field->isRequired));
        $this->about = array_find_key($fields, static fn (Field $field): bool => $field->isAboutAPerson());
    }

    /**
     * @param  array<string, string>  $fields  as `Field::read` takes them
     * @param  array<string, array<string, string>>  $children
     */
    public static function of(string $key, string $permission, string $moment, array $fields, array $children = [], ?GoesOn $goesOn = null): self
    {
        $read = static fn (array $told): array => array_combine(array_keys($told), array_map(Field::read(...), array_keys($told), array_values($told)));
        $below = [];

        foreach ($children as $name => $theirs) {
            $below[$name] = new self($name, $permission, $moment, $read($theirs), []);
        }

        return new self($key, $permission, $moment, $read($fields), $below, $goesOn);
    }

    public function table(): string
    {
        return 'fabric_'.$this->key;
    }

    /** @return list<string> */
    public function required(): array
    {
        return $this->needed;
    }

    /** @return class-string<Model> */
    public function model(): string
    {
        return self::MODELS[$this->key];
    }

    /** Things that stand, as an offer or a campaign: they have no day of their own, only the last time they were told. */
    public function isStanding(): bool
    {
        return $this->moment === 'seen_at';
    }

    /** The field that tells whom it is about. No dataset has two. */
    public function person(): ?string
    {
        return $this->about;
    }

    /** @return list<string> fields that are no answer for whoever may only read the dataset */
    public function withheld(): array
    {
        return array_keys(array_filter($this->fields, static fn (Field $field): bool => in_array($field->type, ['person', 'private'], true)));
    }
}
