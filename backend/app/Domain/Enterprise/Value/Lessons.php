<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Value;

use App\Domain\Fabric\Identity\DecisionRefused;
use App\Models\EnterpriseImprovement;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * What a company learned from an improvement that is over, also from one that brought nothing or a loss. It counts once
 * somebody else has read it, stays with its company, and is found again by its cause.
 */
final readonly class Lessons
{
    public const string PROPOSED = 'proposed';

    public const string APPROVED = 'approved';

    public const string REFUSED = 'refused';

    public function __construct(private Improvements $improvements) {}

    /** @throws DecisionRefused */
    public function write(EnterpriseImprovement $one, int $seen, string $text, string $language, User $by): EnterpriseImprovement
    {
        return $this->improvements->move($one, $seen, 'lesson_written', $by, static fn (): array => ['lesson' => $text, 'lesson_language' => $language, 'lesson_by' => $by->id, 'lesson_state' => self::PROPOSED, 'lesson_read_by' => null, 'lesson_read_at' => null], [EnterpriseImprovement::VERIFIED]);
    }

    /** Whoever wrote it does not say yes to it. With a yes the improvement is over. */
    public function read(EnterpriseImprovement $one, int $seen, bool $isYes, User $by): EnterpriseImprovement
    {
        $one->lesson_state === self::PROPOSED || throw new DecisionRefused('no_lesson', 409);
        (int) $one->lesson_by !== (int) $by->id || throw new DecisionRefused('not_by_whoever_wrote_it', 403);

        return $this->improvements->move($one, $seen, $isYes ? 'learned' : 'lesson_refused', $by, static fn (): array => ['lesson_state' => $isYes ? self::APPROVED : self::REFUSED, 'lesson_read_by' => $by->id, 'lesson_read_at' => now('UTC')] + ($isYes ? ['ended_at' => now('UTC'), 'ended_by' => $by->id] : []),
            [EnterpriseImprovement::VERIFIED], $isYes ? EnterpriseImprovement::LEARNED : null);
    }

    /**
     * What came of it when something of this cause was tried here before, the last one first.
     *
     * @return Collection<int, EnterpriseImprovement>
     */
    public function of(LegalEntity $company, string $cause, ?int $but = null, int $most = 5): Collection
    {
        return EnterpriseImprovement::query()->where('legal_entity_id', $company->id)->where('cause', $cause)->where('stage', EnterpriseImprovement::LEARNED)->when($but !== null, static fn ($some) => $some->whereKeyNot($but))->orderByDesc('ended_at')->limit($most)->get();
    }
}
