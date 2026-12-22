<?php

declare(strict_types=1);

namespace App\Domain\Business\Subscriptions;

use App\Domain\Analytics\Support\Unavailable;
use App\Models\OdooConnection;

/**
 * Whether recurring revenue is possible for an account, as far as a screen needs to know.
 *
 * The finding out belongs to the Odoo layer: which model names and which field names mean
 * "subscriptions" differs by Odoo version and installed module, and `Odoo\SubscriptionSource` is
 * where that knowledge lives. The *conclusion* is not Odoo knowledge. It is a fact about this
 * account, recorded on it by the probe, and this class is how everything else reads it — so a
 * dashboard can say "your Odoo records no subscriptions" without reaching through the integration
 * to work it out again under every request.
 *
 * Four states, and the fourth is the one that matters most. Null in the database means nobody has
 * asked yet, and "we found none" is a different sentence from "we never looked": only one of them
 * is evidence, and a screen that prints the first when it means the second has misled its reader.
 */
final class SubscriptionAvailability
{
    /** A subscription source is there and readable. */
    public const DISCOVERED = 'discovered';

    /** Every candidate was asked, and this database has none. Not a failure. */
    public const ABSENT = 'absent';

    /** A subscription model is installed and the integration user may not read it. */
    public const NOT_READABLE = 'not_readable';

    /** Nobody has asked this account yet. */
    public const NOT_PROBED = 'not_probed';

    /** @var list<string> */
    public const STATES = [self::DISCOVERED, self::ABSENT, self::NOT_READABLE, self::NOT_PROBED];

    /** Odoo 17 and newer: a sale order that says it is a subscription. */
    public const ORDER_FLAG = 'sale_order_subscription';

    /** Odoo 16 and older, enterprise: a subscription model of its own. */
    public const SUBSCRIPTION_MODEL = 'sale_subscription';

    /** Community, with the `contract` module installed. */
    public const CONTRACT_MODEL = 'contract_contract';

    /** Not in Odoo at all: an authorised external billing system. */
    public const EXTERNAL = 'external_connector';

    /** @var array<string, array{en:string, ar:string}> */
    private const SHAPE_LABELS = [
        self::ORDER_FLAG => [
            'en' => 'Subscription orders (Odoo 17 and newer)',
            'ar' => 'طلبات الاشتراك (أودو 17 وأحدث)',
        ],
        self::SUBSCRIPTION_MODEL => [
            'en' => 'Subscriptions (Odoo 16 and older)',
            'ar' => 'الاشتراكات (أودو 16 وأقدم)',
        ],
        self::CONTRACT_MODEL => [
            'en' => 'Recurring contracts (contract module)',
            'ar' => 'العقود المتكررة (وحدة العقود)',
        ],
        self::EXTERNAL => [
            'en' => 'An authorised external billing system',
            'ar' => 'نظام فوترة خارجي مُصرَّح به',
        ],
    ];

    private function __construct(
        public readonly int $connectionId,
        public readonly string $state,
        public readonly ?string $shape,
        public readonly ?string $probedAt,
    ) {}

    /**
     * What was recorded for this account.
     */
    public static function of(OdooConnection $connection): self
    {
        $state = $connection->subscription_state;

        return new self(
            (int) $connection->id,
            in_array($state, self::STATES, true) ? (string) $state : self::NOT_PROBED,
            self::isKnownShape($connection->subscription_shape) ? (string) $connection->subscription_shape : null,
            $connection->subscription_probed_at?->toIso8601String(),
        );
    }

    /**
     * The same answer, before it has been recorded.
     *
     * The probe builds one of these out of what it just found, so the sentence the owner reads
     * after a probe is the same sentence, from the same place, as the one a screen reads later
     * from the recorded column.
     */
    public static function fromParts(string $state, ?string $shape, ?string $probedAt = null, int $connectionId = 0): self
    {
        return new self(
            $connectionId,
            in_array($state, self::STATES, true) ? $state : self::NOT_PROBED,
            self::isKnownShape($shape) ? $shape : null,
            $probedAt,
        );
    }

    public static function isKnownShape(mixed $shape): bool
    {
        return is_string($shape) && isset(self::SHAPE_LABELS[$shape]);
    }

    /**
     * @return array{en:string, ar:string}|null
     */
    public static function labelFor(?string $shape): ?array
    {
        return $shape === null ? null : (self::SHAPE_LABELS[$shape] ?? null);
    }

    public function isDiscovered(): bool
    {
        return $this->state === self::DISCOVERED;
    }

    /**
     * Why a recurring-revenue figure is not available, or null when one could be.
     */
    public function reason(): ?string
    {
        return $this->isDiscovered() ? null : Unavailable::NO_SUBSCRIPTION_SOURCE;
    }

    /**
     * @return array{en:string, ar:string}
     */
    public function message(): array
    {
        if ($this->isDiscovered()) {
            $label = self::labelFor($this->shape);

            if ($this->shape === self::EXTERNAL || $label === null) {
                return [
                    'en' => 'Subscriptions are read from an authorised external billing system.',
                    'ar' => 'تُقرأ الاشتراكات من نظام فوترة خارجي مُصرَّح به.',
                ];
            }

            return [
                'en' => 'This Odoo database records subscriptions as '.$label['en'].'.',
                'ar' => 'تسجّل قاعدة بيانات أودو هذه الاشتراكات على هيئة '.$label['ar'].'.',
            ];
        }

        return match ($this->state) {
            self::NOT_READABLE => [
                'en' => 'This Odoo database has a subscription model, and the integration user is not allowed to read it. Granting that user read access in Odoo is what makes these figures possible.',
                'ar' => 'تحتوي قاعدة بيانات أودو هذه على نموذج اشتراكات، ومستخدم التكامل غير مسموح له بقراءته. منح هذا المستخدم صلاحية القراءة في أودو هو ما يتيح هذه الأرقام.',
            ],
            self::NOT_PROBED => [
                'en' => 'This Odoo database has not been asked yet whether it records subscriptions.',
                'ar' => 'لم تُسأل قاعدة بيانات أودو هذه بعد عمّا إذا كانت تسجّل الاشتراكات.',
            ],
            default => [
                'en' => 'This Odoo database records no subscriptions, recurring plans or recurring contracts, so no recurring revenue figure can be produced from it.',
                'ar' => 'لا تسجّل قاعدة بيانات أودو هذه أي اشتراكات أو خطط متكررة أو عقود متكررة، لذلك لا يمكن إنتاج رقم إيراد متكرر منها.',
            ],
        };
    }

    /**
     * @return array{connection_id:int, state:string, shape:?string, label:?string, label_ar:?string, probed_at:?string, reason:?string, message:array{en:string, ar:string}}
     */
    public function toArray(): array
    {
        $label = self::labelFor($this->shape);

        return [
            'connection_id' => $this->connectionId,
            'state' => $this->state,
            'shape' => $this->shape,
            'label' => $label['en'] ?? null,
            'label_ar' => $label['ar'] ?? null,
            'probed_at' => $this->probedAt,
            'reason' => $this->reason(),
            'message' => $this->message(),
        ];
    }
}
