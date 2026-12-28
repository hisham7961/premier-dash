<?php

declare(strict_types=1);

namespace App\Domain\Connect\Life;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\SourceNews;
use App\Domain\Connect\Runs\Ending;
use App\Domain\Connect\Runs\EndOfARight;
use App\Domain\Connect\Way\Signing;
use App\Models\ConnectAccount;
use App\Models\ConnectSecret;
use Illuminate\Support\Facades\DB;

/**
 * Rights whose last day is known, told by the provider or typed by whoever gave them. A month, a week and a day before it
 * is said that one ends; when it has ended the account stops, whether or not anything was asked in the meantime.
 */
final readonly class EndingRights
{
    /** So many days before it is said, once each. */
    public const DAYS = [1, 7, 30];

    public function __construct(private LegalEntityContext $entities, private EndOfARight $ended, private Ending $ending) {}

    /** @return array{ended: int, ending: int} */
    public function work(): array
    {
        $done = ['ended' => 0, 'ending' => 0];
        $due = $this->entities->runUnscoped(static fn () => ConnectSecret::query()->whereNull('ended_at')->where('key', '<>', ConnectSecret::SHORT)->whereNotNull('ends_at')->where('ends_at', '<=', now()->addDays(max(self::DAYS)))
            ->orderBy('ends_at')->get(['id', 'legal_entity_id', 'connect_account_id', 'ends_at']));

        foreach ($due as $one) {
            // One company that cannot be written to holds up no other.
            $what = rescue(fn (): ?string => $this->entities->runOnly((int) $one->legal_entity_id, fn (): ?string => $this->look($one)));
            $what === null || $done[$what]++;
        }

        return $done;
    }

    private function look(ConnectSecret $right): ?string
    {
        $account = ConnectAccount::query()->findOrFail($right->connect_account_id);

        if ($account->isOver() || $account->state === ConnectAccount::NEEDS_AUTHORITY) {
            return null;
        }

        // While others were looked at somebody may have put another in its place.
        $held = Signing::rightOf($account);

        if (! in_array((int) $right->id, $held, true)) {
            return null;
        }

        if ($right->ends_at->isPast()) {
            $this->ended->of($account, $held);

            return $account->refresh()->state === ConnectAccount::NEEDS_AUTHORITY ? 'ended' : null;
        }

        $days = array_find(self::DAYS, static fn (int $days): bool => $right->ends_at->lessThanOrEqualTo(now()->addDays($days)));
        // Whoever hears it says each of the three once, however often it is looked.
        DB::transaction(fn () => $this->ending->say(new SourceNews(SourceNews::AUTHORITY_ENDS, (int) $right->legal_entity_id, (int) $account->id, facts: ['days' => $days, 'right' => (int) $right->id])));

        return 'ending';
    }
}
