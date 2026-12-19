<?php

declare(strict_types=1);

namespace App\Domain\Odoo;

use App\Domain\Business\Subscriptions\SubscriptionAvailability;
use App\Models\OdooCapability;
use App\Models\OdooConnection;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Whether this Odoo database has subscriptions in it at all, asked of the database.
 *
 * §17 opens by refusing the shortcut: "Discover whether the connected Odoo deployment exposes
 * subscription, recurring revenue, sales plan, contract, or equivalent models. Model names and
 * fields differ by version and installed modules. Discover the actual source rather than
 * hardcoding assumptions." The reason is that there is no single answer to copy. Odoo has moved
 * subscriptions three times:
 *
 *   - **Odoo 16 and older, enterprise**: a model of their own, `sale.subscription`, with
 *     `sale.subscription.template` for the plans.
 *   - **Odoo 17 and newer**: no such model. A subscription is a `sale.order` carrying
 *     `is_subscription`, `subscription_state` and a `plan_id` pointing at
 *     `sale.subscription.plan`.
 *   - **Community, any version**: nothing at all, unless the OCA `contract` module is installed,
 *     which brings `contract.contract` and `contract.line`.
 *
 * And a fourth case that is not Odoo's: the company bills through a platform of its own and Odoo
 * only sees the invoices. That case is real, and §17 says what to do about it — offer a connector
 * interface, invent nothing — which is `Contracts\SubscriptionBillingProvider` and
 * `SubscriptionConnectors`, registered empty.
 *
 * This class decides between those four from evidence rather than from the version string. The
 * evidence is already collected: `CapabilityDiscovery` asks every registered model for its
 * `fields_get` and stores the whole answer, so "does this database have `sale.subscription`" and
 * "does its `sale.order` carry `is_subscription`" are both questions about rows this platform
 * already holds. Nothing here opens a connection; `probeModels()` names what a fresh probe should
 * ask for, and the caller at the edge is the one that asks.
 *
 * Four answers, and they are different answers:
 *
 *   - **discovered** — a shape is there, readable, with the fields it cannot work without.
 *   - **absent** — the probe ran and this database has none of them. Not an error: most Odoo
 *     databases are not subscription businesses, and a trading company's dashboard should not
 *     carry an MRR tile reading zero.
 *   - **not_readable** — the model is installed and the integration user may not read it. The
 *     owner can fix this one, in Odoo, by granting the read right — so it must not be reported
 *     as "you don't have subscriptions".
 *   - **not_probed** — nobody has asked yet. Reporting this as "absent" would be the one
 *     genuinely dishonest answer available, because it reads as evidence and is the lack of it.
 */
final class SubscriptionSource
{
    /*
     * The vocabulary is `SubscriptionAvailability`'s, not this class's.
     *
     * What was found is a fact about the account that screens read; which model and which field
     * prove it is Odoo knowledge, and only that half belongs here. Aliased rather than re-declared
     * so there is one spelling of each state in the codebase, and so this file still reads as
     * though it owned them.
     */
    public const ORDER_FLAG = SubscriptionAvailability::ORDER_FLAG;

    public const SUBSCRIPTION_MODEL = SubscriptionAvailability::SUBSCRIPTION_MODEL;

    public const CONTRACT_MODEL = SubscriptionAvailability::CONTRACT_MODEL;

    public const EXTERNAL = SubscriptionAvailability::EXTERNAL;

    public const DISCOVERED = SubscriptionAvailability::DISCOVERED;

    public const ABSENT = SubscriptionAvailability::ABSENT;

    public const NOT_READABLE = SubscriptionAvailability::NOT_READABLE;

    public const NOT_PROBED = SubscriptionAvailability::NOT_PROBED;

    /**
     * What each shape is, and what would prove it.
     *
     * `requires` is the evidence without which the shape cannot be read at all; a shape whose
     * model is present but whose required field is not is reported absent, because a
     * subscription nobody can tell apart from an ordinary order is not a subscription this
     * platform can count. `supports` is everything else the shape would use — recorded, so the
     * owner's screen can say which figures a later release will be able to produce here, and so
     * that a database missing `recurring_monthly` is known to be missing it before a metric is
     * written against it.
     *
     * @var array<string, array{model:string, requires:list<string>, supports:list<string>, plan_model:?string, line_model:?string, label:string, label_ar:string}>
     */
    private const SHAPES = [
        self::ORDER_FLAG => [
            'model' => 'sale.order',
            'requires' => ['is_subscription'],
            'supports' => [
                'subscription_state', 'plan_id', 'recurrence_id', 'recurring_monthly',
                'next_invoice_date', 'start_date', 'end_date', 'first_contract_date',
                // "Parent Contract": the order a renewal came from. Without it the bridge cannot
                // net a renewal off against its successor, so an account whose probe reports this
                // one missing is an account whose renewed contracts read as churn in full.
                'subscription_id',
            ],
            'plan_model' => 'sale.subscription.plan',
            'line_model' => 'sale.order.line',
            'label' => 'Subscription orders (Odoo 17 and newer)',
            'label_ar' => 'طلبات الاشتراك (أودو 17 وأحدث)',
        ],
        self::SUBSCRIPTION_MODEL => [
            'model' => 'sale.subscription',
            'requires' => [],
            'supports' => [
                'recurring_total', 'recurring_monthly', 'recurring_rule_type', 'recurring_interval',
                'stage_id', 'stage_category', 'date_start', 'date', 'next_invoice_date',
                'template_id', 'to_renew', 'close_reason_id',
            ],
            'plan_model' => 'sale.subscription.template',
            'line_model' => null,
            'label' => 'Subscriptions (Odoo 16 and older)',
            'label_ar' => 'الاشتراكات (أودو 16 وأقدم)',
        ],
        self::CONTRACT_MODEL => [
            'model' => 'contract.contract',
            'requires' => [],
            'supports' => ['recurring_next_date', 'date_start', 'date_end', 'contract_type', 'partner_id'],
            'plan_model' => null,
            'line_model' => 'contract.line',
            'label' => 'Recurring contracts (contract module)',
            'label_ar' => 'العقود المتكررة (وحدة العقود)',
        ],
    ];

    /**
     * The shapes this platform's mirror actually reads.
     *
     * Discovery and mirroring are two different claims, and §17 needs both said out loud. The
     * probe can recognise four sources; the mirror reads one of them — the 17-and-newer shape,
     * where a subscription is a `sale.order` carrying `is_subscription` and a plan. The others
     * are recognised and not read, because their field names cannot be checked against anything
     * public (`sale_subscription` is an enterprise module; the contract module's names move
     * between its own releases) and §58 forbids inventing an Odoo capability.
     *
     * An account on one of those shapes is told which shape it has and that this platform does
     * not read it. That is a different sentence from "you have no subscriptions", and the owner
     * can act on it; the alternative — a mapper written from guesswork — produces a figure
     * nobody can trace back to a record.
     *
     * @var list<string>
     */
    private const MIRRORED = [self::ORDER_FLAG];

    /**
     * The order the shapes are preferred in.
     *
     * Odoo's own subscriptions come first, newest shape first: a database that has both
     * `is_subscription` on its orders and a leftover `contract.contract` from a migration is an
     * Odoo 17 subscription business, and reading the leftovers instead would double-count it.
     *
     * @var list<string>
     */
    private const PRIORITY = [self::ORDER_FLAG, self::SUBSCRIPTION_MODEL, self::CONTRACT_MODEL];

    public function __construct(private readonly SubscriptionConnectors $connectors) {}

    /**
     * Every model a fresh probe should ask about, including the ones that answer 404.
     *
     * `sale.order` is in the list although the mirror reads it every cycle: the subscription
     * question is about its *fields*, and a database upgraded to 17 since the last capability
     * refresh gained `is_subscription` without anything else changing.
     *
     * @return list<string>
     */
    public static function probeModels(): array
    {
        $models = [];

        foreach (self::SHAPES as $shape) {
            foreach ([$shape['model'], $shape['plan_model'], $shape['line_model']] as $model) {
                if ($model !== null) {
                    $models[] = $model;
                }
            }
        }

        return array_values(array_unique($models));
    }

    /**
     * Whether the mirror reads subscription records on this shape, as against merely finding it.
     */
    public static function mirrors(?string $shape): bool
    {
        return $shape !== null && in_array($shape, self::MIRRORED, true);
    }

    /**
     * @return array<string, array{model:string, requires:list<string>, supports:list<string>, plan_model:?string, line_model:?string, label:string, label_ar:string}>
     */
    public static function shapes(): array
    {
        return self::SHAPES;
    }

    /**
     * Work the answer out and write it onto the account.
     *
     * Called by the probe and by the nightly capability refresh, for the same reason
     * `ServerIdentity::record()` is: the conclusion is a fact this platform read, and a screen
     * that needs it should read the fact rather than reach back through the integration to
     * derive it again. `subscription_state` is left null while nobody has asked, because null
     * and "asked, and there are none" are different answers.
     */
    public function record(OdooConnection $connection): SubscriptionAvailability
    {
        $report = $this->report($connection);

        $connection->forceFill([
            'subscription_state' => $report['state'] === self::NOT_PROBED ? null : $report['state'],
            'subscription_shape' => $report['shape'],
            'subscription_probed_at' => $report['state'] === self::NOT_PROBED ? null : CarbonImmutable::now(),
        ])->save();

        return SubscriptionAvailability::of($connection);
    }

    /**
     * The shape this connection's database exposes, or null.
     */
    public function shapeFor(OdooConnection $connection): ?string
    {
        return $this->report($connection)['shape'];
    }

    public function isDiscovered(OdooConnection $connection): bool
    {
        return $this->report($connection)['state'] === self::DISCOVERED;
    }

    /**
     * What was found, what was looked for, and what has not been looked for yet.
     *
     * @return array{
     *     state: string,
     *     shape: ?string,
     *     label: ?string,
     *     label_ar: ?string,
     *     probed_at: ?string,
     *     candidates: array<string, array{shape:string, model:string, state:string, label:string, label_ar:string, fields_present:list<string>, fields_missing:list<string>, supports_present:list<string>, supports_missing:list<string>, plan_model:?string, plan_state:?string, line_model:?string, line_state:?string, mirrored:bool, note:?string}>,
     *     connector: array{registered:int, configured:list<string>},
     *     reports_figures: bool,
     *     mirrored: bool,
     *     reason: ?string,
     *     message: array{en:string, ar:string},
     * }
     */
    public function report(OdooConnection $connection): array
    {
        $capabilities = OdooCapability::query()
            ->where('odoo_connection_id', $connection->id)
            ->whereIn('model', self::probeModels())
            ->get()
            ->keyBy('model');

        $candidates = [];

        foreach (self::SHAPES as $key => $shape) {
            $candidates[$key] = $this->assess($key, $shape, $capabilities);
        }

        $found = null;
        $probedAt = null;

        foreach (self::PRIORITY as $key) {
            if ($candidates[$key]['state'] === self::DISCOVERED) {
                $found = $key;
                $probedAt = $capabilities[self::SHAPES[$key]['model']]->probed_at?->toIso8601String();
                break;
            }
        }

        $state = match (true) {
            $found !== null => self::DISCOVERED,
            $this->connectors->hasConfigured() => self::DISCOVERED,
            $this->anyIs(self::NOT_READABLE, $candidates) => self::NOT_READABLE,
            $this->allAre(self::NOT_PROBED, $candidates) => self::NOT_PROBED,
            default => self::ABSENT,
        };

        if ($found === null && $state === self::DISCOVERED) {
            $found = self::EXTERNAL;
        }

        return [
            'state' => $state,
            'shape' => $found,
            'label' => $this->labelOf($found, 'label'),
            'label_ar' => $this->labelOf($found, 'label_ar'),
            'probed_at' => $probedAt,
            'candidates' => $candidates,
            'connector' => $this->connectors->describe(),
            /*
             * The figures have landed for the one shape the mirror reads, so this is now true
             * exactly where `mirrored` is: `MetricRegistry` computes monthly and annual recurring
             * revenue, live subscriptions, subscribed customers and revenue per subscribed
             * customer from `sales_orders`, cut by plan, billing cycle and stage.
             *
             * The two keys stay separate even though they currently agree, because their
             * agreement is a fact about today and not a definition. Mirroring a second shape
             * would make `mirrored` true before any figure read it, and that is the moment a
             * screen must not show an MRR tile. What this key does NOT promise is that a given
             * database records an amount: a deployment can hold the contracts and no
             * `recurring_monthly`, and the figure itself then answers
             * `recurring_amount_not_recorded`. That is a per-figure state, not a per-account one.
             */
            'reports_figures' => self::mirrors($found),
            'mirrored' => self::mirrors($found),
            'reason' => SubscriptionAvailability::fromParts($state, $found)->reason(),
            'message' => $this->describe($state, $found),
        ];
    }

    /**
     * @param  array<string, array{model:string, requires:list<string>, supports:list<string>, plan_model:?string, line_model:?string, label:string, label_ar:string}>|array{model:string, requires:list<string>, supports:list<string>, plan_model:?string, line_model:?string, label:string, label_ar:string}  $shape
     * @param  Collection<string, OdooCapability>  $capabilities
     * @return array{shape:string, model:string, state:string, label:string, label_ar:string, fields_present:list<string>, fields_missing:list<string>, supports_present:list<string>, supports_missing:list<string>, plan_model:?string, plan_state:?string, line_model:?string, line_state:?string, mirrored:bool, note:?string}
     */
    private function assess(string $key, array $shape, $capabilities): array
    {
        $capability = $capabilities[$shape['model']] ?? null;

        $present = $capability === null ? [] : $capability->presentFields($shape['requires']);
        $supports = $capability === null ? [] : $capability->presentFields($shape['supports']);

        $state = match (true) {
            $capability === null || $capability->probed_at === null => self::NOT_PROBED,
            ! $capability->available => self::ABSENT,
            ! $capability->readable => self::NOT_READABLE,
            count($present) < count($shape['requires']) => self::ABSENT,
            default => self::DISCOVERED,
        };

        $note = match ($state) {
            self::ABSENT => $capability !== null && $capability->available && $shape['requires'] !== []
                ? "{$shape['model']} is present but carries none of: ".implode(', ', $shape['requires']).'.'
                : null,
            self::NOT_READABLE => "The integration user may not read {$shape['model']}.",
            default => null,
        };

        return [
            'shape' => $key,
            'model' => $shape['model'],
            'state' => $state,
            'label' => $shape['label'],
            'label_ar' => $shape['label_ar'],
            'fields_present' => $present,
            'fields_missing' => array_values(array_diff($shape['requires'], $present)),
            'supports_present' => $supports,
            'supports_missing' => array_values(array_diff($shape['supports'], $supports)),
            'plan_model' => $shape['plan_model'],
            'plan_state' => $shape['plan_model'] === null ? null : $this->stateOf($capabilities[$shape['plan_model']] ?? null),
            'line_model' => $shape['line_model'],
            'line_state' => $shape['line_model'] === null ? null : $this->stateOf($capabilities[$shape['line_model']] ?? null),
            'mirrored' => self::mirrors($key),
            'note' => $note,
        ];
    }

    private function stateOf(?OdooCapability $capability): string
    {
        return match (true) {
            $capability === null || $capability->probed_at === null => self::NOT_PROBED,
            ! $capability->available => self::ABSENT,
            ! $capability->readable => self::NOT_READABLE,
            default => self::DISCOVERED,
        };
    }

    /**
     * @param  array<string, array{state:string}>  $candidates
     */
    private function anyIs(string $state, array $candidates): bool
    {
        foreach ($candidates as $candidate) {
            if ($candidate['state'] === $state) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, array{state:string}>  $candidates
     */
    private function allAre(string $state, array $candidates): bool
    {
        foreach ($candidates as $candidate) {
            if ($candidate['state'] !== $state) {
                return false;
            }
        }

        return true;
    }

    private function labelOf(?string $shape, string $which): ?string
    {
        return SubscriptionAvailability::labelFor($shape)[$which === 'label' ? 'en' : 'ar'] ?? null;
    }

    /**
     * @return array{en:string, ar:string}
     */
    private function describe(string $state, ?string $shape): array
    {
        return SubscriptionAvailability::fromParts($state, $shape)->message();
    }
}
