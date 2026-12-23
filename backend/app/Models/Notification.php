<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An in-app notification, optionally mirrored to a push message.
 *
 * dedupe_key is unique per user: the same logical event can never produce two
 * notifications, however many times the sync engine re-reads the underlying record.
 */
class Notification extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'read_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'push_sent_at' => 'datetime',
            'level' => 'integer',
            'also_requires' => 'array',
            'company_decides' => 'boolean',
            'needs_companies' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** Who took it on, which need not be the person this copy was written for. */
    public function acknowledger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'acknowledged_by')->withTrashed();
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(NotificationDelivery::class);
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }

    /**
     * This reader's notifications, as of the access they hold right now.
     *
     * The dispatcher checks `canAccessCompany()` once, when it decides who to deliver to. A
     * notification then sits in the table carrying an amount and a counterparty's name, and
     * every read path asked only whose row it was — so a company grant withdrawn afterwards
     * left the feed paying out indefinitely. §31 is explicit that revoked access must not be
     * recoverable *"through old conversations, summaries, attachments, embeddings, cached
     * responses, or reports"*; a notification is the same kind of keepsake.
     *
     * A row with no company is about the platform rather than about a business — an expiring
     * API key, a sync that stopped — and belongs to whoever holds the permission, so it stays.
     *
     * A row about a legal entity is decided by the entity and not by the company beside it. The
     * two are not the same grant: an entity can hold two companies and a reader only one of them,
     * and a standalone entity has no company at all, which would otherwise read as "the platform"
     * and be shown to every holder of the permission.
     *
     * A row can ask for more than its type does: a permission of its own, the one company whose books
     * it speaks of, or every company whose books were added together. All were asked when it was
     * written, and are asked again here. The owner holds every company, one out of view included.
     *
     * Every argument is required. Leaving one out would answer with rows the caller never checked,
     * so the callers that have nothing to compute go through `NoticeAccess::readableBy()`.
     *
     * @param  list<int>  $companies  the companies the reader may see right now
     * @param  list<string>  $withheldTypes  the types whose permission they do not hold right now
     * @param  list<int>  $legalEntities  the legal entities they may reach right now
     * @param  list<string>  $permissions  every permission they hold right now, for every company
     * @param  array<int, list<string>>  $forCompanies  the same and what they hold for one company, by company
     * @param  array<int, list<string>>  $forEntities  the same by legal entity
     */
    public function scopeVisibleTo(
        Builder $query,
        User $user,
        array $companies,
        array $withheldTypes,
        array $legalEntities,
        array $permissions,
        array $forCompanies,
        array $forEntities,
    ): Builder {
        $within = static fn (Builder $one, array $held): Builder => $one
            ->whereRaw('also_requires <@ ?::jsonb', [json_encode(array_values($held), JSON_THROW_ON_ERROR)]);

        return $query
            ->where('user_id', $user->id)
            ->whereNotIn('type', $withheldTypes)
            ->where(static function (Builder $held) use ($within, $permissions, $forCompanies, $forEntities): void {
                $held->where(static fn (Builder $everywhere): Builder => $within($everywhere, $permissions));

                foreach ($forCompanies as $company => $more) {
                    $held->orWhere(static fn (Builder $one): Builder => $within($one->whereNull('legal_entity_id')->where('company_id', $company), $more));
                }

                foreach ($forEntities as $entity => $more) {
                    $held->orWhere(static fn (Builder $one): Builder => $within($one->where('legal_entity_id', $entity), $more));
                }
            })
            ->when(! $user->is_owner, static fn (Builder $theirs): Builder => $theirs
                ->whereRaw('needs_companies <@ ?::jsonb', [json_encode(array_values($companies), JSON_THROW_ON_ERROR)]))
            ->where(static fn (Builder $decided): Builder => $decided
                ->where('company_decides', false)
                ->orWhereIn('company_id', $companies))
            ->where(static fn (Builder $scoped): Builder => $scoped
                ->whereIn('legal_entity_id', $legalEntities)
                ->orWhere(static fn (Builder $business): Builder => $business
                    ->whereNull('legal_entity_id')
                    ->where(static fn (Builder $company): Builder => $company
                        ->whereNull('company_id')
                        ->orWhereIn('company_id', $companies))));
    }
}
