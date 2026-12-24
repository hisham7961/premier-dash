<?php

declare(strict_types=1);

namespace App\Domain\Legal\Books;

use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HearsWhenDropped;
use App\Domain\Approvals\NamesWhoPrepared;
use App\Models\Approval;
use App\Models\LegalBookAttestation;
use App\Models\User;

/** What the books kept here add to a yes that one of their months is complete, on whichever page it is given. */
final class CompletenessDecision implements DecisionRule, HearsWhenDropped, NamesWhoPrepared
{
    public function __construct(private readonly CompletenessDesk $desk) {}

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function preparers(Approval $request): array
    {
        $word = self::behind($request);

        return $word === null ? [] : CompletenessDesk::behind($word);
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $word = self::behind($request);

        return match (true) {
            $word === null => ['unknown:record'],
            $decision !== Approval::APPROVED => [],
            default => CompletenessDesk::objections($word),
        };
    }

    public function decided(Approval $decided, User $by): void
    {
        $word = self::behind($decided);

        if ($word !== null) {
            $this->desk->decided($word, $decided, $by);
        }
    }

    public function dropped(Approval $request, ?User $by): void
    {
        $word = self::behind($request);

        if ($word !== null && $request->status === Approval::WITHDRAWN && $word->approved_at === null && $word->withdrawn_at === null) {
            $word->forceFill(['withdrawn_at' => now(), 'withdrawn_by' => $by?->id])->save();
        }
    }

    private static function behind(Approval $request): ?LegalBookAttestation
    {
        return $request->subject_type === LegalBookAttestation::class && $request->subject_id !== null
            ? LegalBookAttestation::query()->where('legal_entity_id', $request->legal_entity_id)->find($request->subject_id)
            : null;
    }
}
