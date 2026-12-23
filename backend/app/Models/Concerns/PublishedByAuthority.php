<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Domain\Support\CanonicalJson;
use App\Models\Approval;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One version of something an authority publishes and a person described here.
 *
 * A draft is being written, or waits for somebody to approve it. An approved one is used and no
 * longer changes: whatever the authority changes is another version beside it. A retired one is
 * used for nothing new, and everything made from it still names it.
 *
 * One can also be made up, to try the software with. It says so for good wherever it is named, and
 * nothing that is made with it counts as the authority's own.
 *
 * @property list<int> $writers everybody who wrote in it, by their number
 * @property bool $test_only whether it was invented for trying the software
 */
trait PublishedByAuthority
{
    public const DRAFT = 'draft';

    public const APPROVED = 'approved';

    public const RETIRED = 'retired';

    public const STATUSES = [self::DRAFT, self::APPROVED, self::RETIRED];

    /** What is described, apart from whose it is and for when. @return array<string, mixed> */
    abstract public function definition(): array;

    /** @return array<string, string> */
    protected function publishedCasts(): array
    {
        return ['effective_from' => 'date', 'effective_to' => 'date', 'proven_on' => 'date', 'writers' => 'array', 'test_only' => 'boolean'];
    }

    /** @return BelongsTo<LegalAuthority, $this> */
    public function authority(): BelongsTo
    {
        return $this->belongsTo(LegalAuthority::class, 'authority_id');
    }

    /** @return BelongsTo<Jurisdiction, $this> */
    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    /** @return BelongsTo<Approval, $this> */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    /** @param  Builder<static>  $query */
    public function scopeApproved(Builder $query): void
    {
        $query->where('status', '=', self::APPROVED);
    }

    /** The authorities' own, and none that was made up. @param  Builder<static>  $query */
    public function scopeReal(Builder $query): void
    {
        $query->where('test_only', '=', false);
    }

    /** What a decision is still being waited for. The version is a draft until it comes. */
    public function requestWaiting(): ?Approval
    {
        return Approval::query()->forSubject(static::class, (int) $this->id)->pending()->latest('requested_at')->first();
    }

    public function isApproved(): bool
    {
        return $this->status === self::APPROVED;
    }

    /** Whether it was made up. One that never said so is taken for what it was described as. */
    public function isInvented(): bool
    {
        return $this->test_only === true;
    }

    /** Whoever wrote in it does not take it into use. */
    public function wasWrittenBy(User $person): bool
    {
        return in_array((int) $person->id, $this->writers ?? [], true);
    }

    /** Remember that this person wrote in it, with whatever is saved next. */
    public function writtenBy(User $person): static
    {
        return $this->wasWrittenBy($person) ? $this : $this->forceFill(['writers' => [...($this->writers ?? []), (int) $person->id]]);
    }

    /** Whether it is the version for a period that ends on this day. */
    public function isFor(CarbonInterface|string $periodEnd): bool
    {
        $day = $periodEnd instanceof CarbonInterface ? $periodEnd->toDateString() : $periodEnd;

        return $this->effective_from->toDateString() <= $day
            && ($this->effective_to === null || $this->effective_to->toDateString() >= $day);
    }

    /** What the approver is asked to approve, whole. @return array<string, mixed> */
    public function approvalPayload(): array
    {
        return [
            'authority_id' => (int) $this->authority_id,
            'code' => (string) $this->code,
            'version' => (string) $this->version,
            'title' => (string) $this->title,
            'title_ar' => (string) $this->title_ar,
            'published_at' => (string) $this->published_at,
            'effective_from' => $this->effective_from->toDateString(),
            'effective_to' => $this->effective_to?->toDateString(),
            'test_only' => $this->isInvented(),
            'definition_digest' => $this->definitionDigest(),
        ];
    }

    public function definitionDigest(): string
    {
        return CanonicalJson::digest($this->definition());
    }

    /** What it is called, on a page and in a file. An invented one says so with its name. @return array{en: string, ar: string} */
    public function named(): array
    {
        $named = ['en' => $this->title.', version '.$this->version, 'ar' => $this->title_ar.'، الإصدار '.$this->version];

        if ($this->isInvented()) {
            foreach ($named as $language => $name) {
                $named[$language] = (string) __('legal_modules.invented_name', ['name' => $name], $language);
            }
        }

        return $named;
    }
}
