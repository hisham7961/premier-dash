<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One filing: what one entity owes one authority for one period, from one set of books.
 *
 * Read only by somebody who reaches both the entity and the book.
 *
 * An amendment is another row that names the one it replaces. The earlier one keeps its documents,
 * its status and what was heard back.
 *
 * @property string $status
 * @property array<string, string> $answers
 */
class LegalFiling extends Model
{
    use CompanyScoped;
    use LegalEntityScoped;

    public const DRAFT = 'draft';

    public const IN_REVIEW = 'in_review';

    /** Approved here. Nothing has been sent to anybody. */
    public const APPROVED = 'approved';

    public const SUBMITTED = 'submitted';

    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    /** @var list<string> */
    public const STATUSES = [self::DRAFT, self::IN_REVIEW, self::APPROVED, self::SUBMITTED, self::ACCEPTED, self::REJECTED];

    /** The ones that say something reached the authority. Nothing in a filing changes after that. */
    public const FILED = [self::SUBMITTED, self::ACCEPTED, self::REJECTED];

    /**
     * From => to. A filing goes back to being a draft from any state in which it can still change.
     *
     * And it becomes submitted from any of them. What was handed in is a document that had been
     * approved, and by the time somebody writes that down the books can have moved again.
     *
     * @var array<string, list<string>>
     */
    public const TRANSITIONS = [
        self::DRAFT => [self::IN_REVIEW, self::SUBMITTED],
        self::IN_REVIEW => [self::DRAFT, self::APPROVED, self::SUBMITTED],
        self::APPROVED => [self::DRAFT, self::SUBMITTED],
        self::SUBMITTED => [self::ACCEPTED, self::REJECTED],
        self::ACCEPTED => [],
        self::REJECTED => [],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'period_from' => 'date', 'period_to' => 'date',
            'answers' => 'array', 'version' => 'integer',
        ];
    }

    /** @return BelongsTo<LegalEntity, $this> */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<Jurisdiction, $this> */
    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    /** @return BelongsTo<LegalAuthority, $this> */
    public function authority(): BelongsTo
    {
        return $this->belongsTo(LegalAuthority::class, 'authority_id');
    }

    /** @return BelongsTo<LegalObligation, $this> */
    public function obligation(): BelongsTo
    {
        return $this->belongsTo(LegalObligation::class, 'legal_obligation_id');
    }

    /** @return BelongsTo<LegalFormDefinition, $this> */
    public function form(): BelongsTo
    {
        return $this->belongsTo(LegalFormDefinition::class, 'form_definition_id');
    }

    /** @return BelongsTo<self, $this> */
    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }

    /** @return HasOne<self, $this> */
    public function amendment(): HasOne
    {
        return $this->hasOne(self::class, 'supersedes_id');
    }

    /** @return HasMany<LegalFilingArtifact, $this> */
    public function artifacts(): HasMany
    {
        return $this->hasMany(LegalFilingArtifact::class)->orderByDesc('id');
    }

    /** @return HasMany<LegalFilingSubmission, $this> */
    public function submissions(): HasMany
    {
        return $this->hasMany(LegalFilingSubmission::class)->orderByDesc('id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isFiled(): bool
    {
        return in_array($this->status, self::FILED, true);
    }

    public static function may(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /** @return array{en: string, ar: string} */
    public static function describe(string $status): array
    {
        return match ($status) {
            self::DRAFT => ['en' => 'Draft', 'ar' => 'مسوّدة'],
            self::IN_REVIEW => ['en' => 'In review', 'ar' => 'قيد المراجعة'],
            self::APPROVED => ['en' => 'Approved, not submitted', 'ar' => 'معتمد ولم يُقدَّم'],
            self::SUBMITTED => ['en' => 'Submitted, no answer yet', 'ar' => 'قُدِّم ولم يصل رد'],
            self::ACCEPTED => ['en' => 'Accepted by the authority', 'ar' => 'قبلته الجهة'],
            self::REJECTED => ['en' => 'Rejected by the authority', 'ar' => 'رفضته الجهة'],
        };
    }
}
