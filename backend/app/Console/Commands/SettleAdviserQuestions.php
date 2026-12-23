<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\StandingGrant;
use App\Domain\Legal\Advisers\EngagementDesk;
use App\Models\LegalAdviceRequest;
use App\Models\LegalAdviceReview;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Console\Command;
use Throwable;

/**
 * Closes what is still open between an entity and an adviser whose engagement ran out.
 *
 * Nobody does anything on the day an engagement ends. What was asked under it goes on under the next one
 * where that opens the record, and is taken back otherwise, with the reason on it.
 */
final class SettleAdviserQuestions extends Command
{
    protected $signature = 'premier:settle-adviser-questions';

    protected $description = 'Take back what was asked under an adviser\'s engagement that has ended, or hand it on to the one that took its place';

    public function handle(LegalEntityContext $context, EngagementDesk $desk): int
    {
        /** @var array<string, array{0: int, 1: int}> $pairs entity and adviser */
        $pairs = $context->runUnscoped(static function (): array {
            $ended = UserLegalEntityAccess::query()->whereNotIn('id', StandingGrant::only(UserLegalEntityAccess::query())->select('id'))->select('id');
            $open = [];

            foreach ([
                [LegalAdviceReview::query()->where('state', LegalAdviceReview::OPEN), 'reviewer_id'],
                [LegalAdviceRequest::query()->live(), 'asked_by'],
            ] as [$rows, $adviser]) {
                foreach ($rows->whereIn('engagement_id', $ended)->distinct()->get(['legal_entity_id', $adviser]) as $row) {
                    $open[$row->legal_entity_id.':'.$row->getAttribute($adviser)] = [(int) $row->legal_entity_id, (int) $row->getAttribute($adviser)];
                }
            }

            return $open;
        });
        $failed = 0;

        foreach ($pairs as [$entity, $adviser]) {
            try {
                $this->settle($desk, $context, $entity, $adviser);
            } catch (Throwable $e) {
                // One that cannot be closed today does not keep the others open. The next look tries it again.
                report($e);
                $failed++;
            }
        }

        $this->info(sprintf('%d adviser(s) with something open under an engagement that has ended.', count($pairs)));

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function settle(EngagementDesk $desk, LegalEntityContext $context, int $legalEntityId, int $adviserId): void
    {
        $context->runOnly($legalEntityId, static fn () => $desk->settleOpenWork(User::query()->withTrashed()->findOrFail($adviserId), $legalEntityId, null));
    }
}
