<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer\Steps;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Documents\Correspondence\ReplyDrafts;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Officer\OfficerTurn;
use App\Models\LegalCorrespondence;
use App\Models\LegalOfficerItem;

/**
 * A first version of the answer to each letter nobody has begun to answer, put together from the file.
 *
 * It is a draft for a person to work on. Nothing here asks for it to go out. A letter that whoever let
 * the officer work could not open is not among them.
 */
final class Letters implements OfficerStep
{
    public function __construct(private readonly ReplyDrafts $drafts) {}

    public function key(): string
    {
        return 'letters';
    }

    public function operation(): string
    {
        return AutonomyCatalogue::DRAFT_TEXTS;
    }

    public function part(): ?string
    {
        return CapabilityRegister::CORRESPONDENCE;
    }

    public function permissions(): array
    {
        return [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_DOCUMENTS];
    }

    public function take(OfficerTurn $turn): void
    {
        $letters = LegalCorrespondence::query()->openToWhoeverAsks()
            ->unanswered()
            ->where('legal_entity_id', '=', $turn->entity->id)
            ->orderBy('id')
            ->get();

        $turn->saw('letter', $letters->count());

        foreach ($letters as $letter) {
            if ($letter->replies()->whereIn('state', CorrespondenceVocabulary::NOT_SENT)->exists()) {
                $turn->saw('letter_somebody_is_answering', 1);

                continue;
            }

            $turn->make('letter', LegalOfficerItem::AS_A_DRAFT, function () use ($turn, $letter): ?int {
                [$reply, $problems] = $this->drafts->prepare($letter, $turn->by);

                foreach ($problems as $problem) {
                    $turn->couldNot($problem);
                }

                return $reply === null ? null : (int) $reply->id;
            });
        }
    }
}
