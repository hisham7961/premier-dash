<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Events;

use App\Domain\Access\Permissions as P;
use App\Models\FabricEvent;
use InvalidArgumentException;

/**
 * Everything that can happen here, as a closed list: in which version it is told, how grave it is, with which facts, and
 * how many days back it is still news of a source that was only connected today.
 *
 * A fact is a number, an amount, a day, a moment, a yes or no, or a code out of a list of ours. A text of a provider,
 * a customer or a document is never one, so an event can carry neither an instruction nor a name.
 */
final readonly class EventType
{
    public const ORDER_PLACED = 'order.placed';

    public const ORDER_CANCELLED = 'order.cancelled';

    public const PAYMENT_FAILED = 'payment.failed';

    public const PAYOUT_SHORT = 'payout.short';

    public const PAYOUT_LATE = 'payout.late';

    public const CHARGEBACK_OPENED = 'chargeback.opened';

    public const PARCEL_FAILED = 'parcel.failed';

    public const COD_LATE = 'cod.late';

    public const STOCK_EXPIRING = 'stock.expiring';

    public const BUDGET_CHANGED = 'campaign.budget_changed';

    public const SPEND_JUMPED = 'spend.jumped';

    public const SUBSCRIPTION_ENDED = 'subscription.ended';

    public const SERVICE_DOWN = 'service.down';

    public const SERVICE_UNKNOWN = 'service.unknown';

    public const COST_JUMPED = 'cost.jumped';

    public const ALERT_OPENED = 'alert.opened';

    public const SOURCE_STALE = 'source.stale';

    public const SOURCE_REFUSED = 'source.refused';

    public const AUTHORITY_ENDED = 'source.authority_ended';

    public const SHAPE_CHANGED = 'source.shape_changed';

    public const SOURCE_RECOVERED = 'source.recovered';

    /** The messages of a source stopped, while readings find what one should have told. */
    public const MESSAGES_QUIET = 'source.messages_quiet';

    public const CASE_OPENED = 'case.opened';

    public const VALUE_VERIFIED = 'value.verified';

    public const COUNT = 'count';

    public const AMOUNT = 'amount';

    public const CURRENCY = 'currency';

    public const CODE = 'code';

    public const DAY = 'day';

    public const MOMENT = 'moment';

    public const FLAG = 'flag';

    private const MONEY = ['amount' => self::AMOUNT, 'currency' => self::CURRENCY];

    private const OF_A_STREAM = ['dataset' => self::CODE];

    /** @var array<string, array{0: int, 1: string, 2: int, 3: array<string, string>}> version, severity, days back, facts */
    private const ALL = [
        self::ORDER_PLACED => [1, FabricEvent::INFO, 0, self::MONEY + ['way' => self::CODE]],
        self::ORDER_CANCELLED => [1, FabricEvent::NOTICE, 2, self::MONEY + ['way' => self::CODE]],
        self::PAYMENT_FAILED => [1, FabricEvent::NOTICE, 2, self::MONEY + ['way' => self::CODE]],
        self::PAYOUT_SHORT => [1, FabricEvent::WARNING, 60, self::MONEY + ['expected' => self::AMOUNT, 'difference' => self::AMOUNT]],
        self::PAYOUT_LATE => [1, FabricEvent::WARNING, 60, self::MONEY + ['expected_on' => self::DAY, 'days' => self::COUNT]],
        self::CHARGEBACK_OPENED => [1, FabricEvent::WARNING, 120, self::MONEY + ['answer_by' => self::MOMENT]],
        self::PARCEL_FAILED => [1, FabricEvent::NOTICE, 7, ['tries' => self::COUNT, 'state' => self::CODE]],
        self::COD_LATE => [1, FabricEvent::WARNING, 60, self::MONEY + ['days' => self::COUNT]],
        self::STOCK_EXPIRING => [1, FabricEvent::WARNING, 0, ['quantity' => self::AMOUNT, 'expires_on' => self::DAY, 'days' => self::COUNT]],
        self::BUDGET_CHANGED => [1, FabricEvent::NOTICE, 7, ['before' => self::AMOUNT, 'after' => self::AMOUNT, 'currency' => self::CURRENCY, 'level' => self::CODE]],
        self::SPEND_JUMPED => [1, FabricEvent::WARNING, 7, self::MONEY + ['usual' => self::AMOUNT, 'on' => self::DAY]],
        self::SUBSCRIPTION_ENDED => [1, FabricEvent::NOTICE, 7, self::MONEY + ['every' => self::CODE]],
        self::SERVICE_DOWN => [1, FabricEvent::CRITICAL, 2, ['kind' => self::CODE, 'down_seconds' => self::COUNT, 'on' => self::DAY]],
        self::SERVICE_UNKNOWN => [1, FabricEvent::WARNING, 2, ['watched_seconds' => self::COUNT, 'on' => self::DAY]],
        self::COST_JUMPED => [1, FabricEvent::WARNING, 7, self::MONEY + ['usual' => self::AMOUNT, 'on' => self::DAY]],
        self::ALERT_OPENED => [1, FabricEvent::WARNING, 7, ['kind' => self::CODE, 'count' => self::COUNT]],
        self::SOURCE_STALE => [1, FabricEvent::WARNING, 0, self::OF_A_STREAM + ['why' => self::CODE]],
        self::SOURCE_REFUSED => [1, FabricEvent::NOTICE, 0, self::OF_A_STREAM + ['rows' => self::COUNT, 'why' => self::CODE]],
        self::AUTHORITY_ENDED => [1, FabricEvent::CRITICAL, 0, ['account' => self::COUNT]],
        self::SHAPE_CHANGED => [1, FabricEvent::WARNING, 0, self::OF_A_STREAM + ['words' => self::COUNT, 'fields' => self::COUNT]],
        self::SOURCE_RECOVERED => [1, FabricEvent::INFO, 0, self::OF_A_STREAM + ['account' => self::COUNT]],
        self::MESSAGES_QUIET => [1, FabricEvent::WARNING, 0, self::OF_A_STREAM + ['last_at' => self::MOMENT, 'rows' => self::COUNT]],
        self::CASE_OPENED => [1, FabricEvent::NOTICE, 30, self::MONEY + ['kind' => self::CODE, 'reason' => self::CODE]],
        self::VALUE_VERIFIED => [1, FabricEvent::INFO, 0, self::MONEY + ['kind' => self::CODE]],
    ];

    /** Whose right it takes to read what an event of this beginning says. That one happened is told to whoever may see the center. */
    private const NEEDS = [
        'order' => P::ENTERPRISE_VIEW_COMMERCE, 'payment' => P::ENTERPRISE_VIEW_TREASURY, 'payout' => P::ENTERPRISE_VIEW_TREASURY, 'chargeback' => P::ENTERPRISE_VIEW_TREASURY, 'cod' => P::ENTERPRISE_VIEW_TREASURY,
        'case' => P::ENTERPRISE_VIEW_TREASURY, 'parcel' => P::ENTERPRISE_VIEW_SUPPLY, 'stock' => P::ENTERPRISE_VIEW_SUPPLY, 'campaign' => P::ENTERPRISE_VIEW_MARKETING, 'spend' => P::ENTERPRISE_VIEW_MARKETING,
        'subscription' => P::ENTERPRISE_VIEW_TECHNOLOGY, 'service' => P::ENTERPRISE_VIEW_TECHNOLOGY, 'cost' => P::ENTERPRISE_VIEW_TECHNOLOGY, 'alert' => P::ENTERPRISE_VIEW_TECHNOLOGY,
    ];

    /** @param  array<string, string>  $facts  by name, of which kind each is */
    private function __construct(public string $key, public int $version, public string $severity, public int $days, public array $facts) {}

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::ALL);
    }

    public static function isKnown(string $key): bool
    {
        return isset(self::ALL[$key]);
    }

    public static function of(string $key): self
    {
        return new self($key, ...self::ALL[$key] ?? throw new InvalidArgumentException("Nothing is called {$key} here."));
    }

    /** The right to read its facts and what it is about, or null where whoever sees the center may. */
    public function needs(): ?string
    {
        return self::NEEDS[explode('.', $this->key)[0]] ?? null;
    }

    /** @return array{en: string, ar: string} */
    public static function names(string $key): array
    {
        $word = str_replace('.', '_', $key);

        return ['en' => (string) __("enterprise_hub.types.{$word}", [], 'en'), 'ar' => (string) __("enterprise_hub.types.{$word}", [], 'ar')];
    }

    /**
     * The facts as they are kept. One that was not told is left out, and one that is not what it should be is a mistake
     * of whoever tells it.
     *
     * @param  array<string, mixed>  $given
     * @return array<string, scalar>
     */
    public function read(array $given): array
    {
        $facts = [];

        foreach ($given as $name => $value) {
            $kind = $this->facts[$name] ?? throw new InvalidArgumentException("{$this->key} says nothing about {$name}.");

            if ($value === null) {
                continue;
            }

            $isOne = match ($kind) {
                self::COUNT => is_int($value),
                self::AMOUNT => is_string($value) && preg_match('/^-?\d{1,20}(\.\d{1,12})?$/D', $value) === 1,
                self::CURRENCY => is_string($value) && preg_match('/^[A-Z]{3}$/D', $value) === 1,
                self::CODE => is_string($value) && preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $value) === 1,
                self::DAY => is_string($value) && preg_match('/^\d{4}-\d\d-\d\d$/D', $value) === 1,
                self::MOMENT => is_string($value) && preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/D', $value) === 1,
                default => is_bool($value),
            };
            $facts[$name] = $isOne ? $value : throw new InvalidArgumentException("{$name} of {$this->key} is no {$kind}.");
        }

        ksort($facts);

        return $facts;
    }
}
