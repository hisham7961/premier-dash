<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A link between one account here and one account at Google or Apple.
 *
 * It is deliberately thin. Everything that decides whether a sign-in succeeds lives in
 * `FederatedSignIn`; this only records that a link exists and when it was last used. The
 * migration's own docblock carries why the row is a link and never an account.
 *
 * @property int $id
 * @property int $user_id
 * @property string $provider
 * @property string $subject
 * @property string|null $email_at_link
 * @property int|null $linked_by
 */
class FederatedIdentity extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'provider',
        'subject',
        'email_at_link',
        'linked_by',
        'linked_at',
        'last_used_at',
    ];

    protected function casts(): array
    {
        return [
            'linked_at' => 'immutable_datetime',
            'last_used_at' => 'immutable_datetime',
        ];
    }

    /**
     * What the owner's screen shows about this link.
     *
     * The subject is NOT in it. It is the provider's identifier for a person, it identifies them
     * across every app that uses the same provider, and putting it in an API response spends a
     * correlatable identifier for no benefit — the screen's question is *which Google account is
     * linked*, which the email answers, not *what is its subject*.
     *
     * @return array<string, mixed>
     */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'email_at_link' => $this->email_at_link,
            'linked_at' => $this->linked_at?->toIso8601String(),
            'last_used_at' => $this->last_used_at?->toIso8601String(),
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
