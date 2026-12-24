<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One address inside a private network, for one Odoo account.
 *
 * @property int $id
 * @property int $odoo_connection_id
 * @property string $host
 * @property int $port
 * @property list<string> $addresses
 * @property string|null $certificate
 * @property string|null $certificate_kind
 * @property string $reason
 * @property CarbonImmutable|null $expires_at
 * @property int|null $requested_by
 * @property CarbonImmutable $requested_at
 * @property int|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property int|null $tested_by
 * @property CarbonImmutable|null $tested_at
 * @property bool|null $test_passed
 * @property string|null $test_result
 * @property string|null $certificate_seen_sha256
 * @property CarbonImmutable|null $certificate_seen_until
 * @property int|null $activated_by
 * @property CarbonImmutable|null $activated_at
 * @property int|null $revoked_by
 * @property CarbonImmutable|null $revoked_at
 */
final class OdooPrivateDestination extends Model
{
    public const REQUESTED = 'requested';

    public const APPROVED = 'approved';

    public const TESTED = 'tested';

    public const OPEN = 'open';

    public const EXPIRED = 'expired';

    public const CLOSED = 'closed';

    /** An authority of the company's own, whose certificates are trusted for this one address. */
    public const AUTHORITY = 'authority';

    /** The one certificate of the server itself, and no other. */
    public const SERVER = 'server';

    /** How long a test that passed can be opened on. */
    public const HOURS_A_TEST_COUNTS = 24;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'port' => 'integer', 'addresses' => 'array', 'test_passed' => 'boolean', 'expires_at' => 'immutable_datetime',
            'requested_at' => 'immutable_datetime', 'approved_at' => 'immutable_datetime', 'tested_at' => 'immutable_datetime',
            'certificate_seen_until' => 'immutable_datetime', 'activated_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime',
        ];
    }

    public function state(): string
    {
        return match (true) {
            $this->revoked_at !== null => self::CLOSED,
            $this->expires_at !== null && $this->expires_at->isPast() => self::EXPIRED,
            $this->activated_at !== null => self::OPEN,
            $this->testCounts() => self::TESTED,
            $this->approved_at !== null => self::APPROVED,
            default => self::REQUESTED,
        };
    }

    public function testCounts(): bool
    {
        return $this->test_passed === true && $this->tested_at !== null
            && $this->tested_at->greaterThan(CarbonImmutable::now()->subHours(self::HOURS_A_TEST_COUNTS));
    }

    /** @return BelongsTo<OdooConnection, $this> */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(OdooConnection::class, 'odoo_connection_id');
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function tester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tested_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function activator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'activated_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by')->withTrashed();
    }
}
