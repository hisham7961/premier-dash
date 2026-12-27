<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Tower\Raised\OfTheGuardians;
use App\Domain\Strategy\Center\Inbox;
use App\Domain\Strategy\Center\InboxEntry;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\Waiting;
use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * What waits for a yes or a no. Where the strategic center is on and open it is the inbox of that center, which hears of
 * our requests like of any other; where it is not, our requests are told alone. Nothing is asked for a second time, and
 * nothing is decided here: each leads to where it is answered.
 */
final readonly class Waits
{
    public function __construct(private Inbox $inbox, private StrategySwitch $switch, private RequestsOfTheCenter $ours) {}

    /**
     * @param  array<int, LegalEntity>  $companies
     * @return array{list: list<array{company: int, title: mixed, severity: string, since: string, due: ?string, theirs: bool, link: string, key: string}>, more: bool}
     */
    public function of(array $companies, User $reader): array
    {
        return ReadOnce::of('what waits for '.$reader->id.' in '.implode(',', array_keys($companies)), function () use ($companies, $reader): array {
            [$list, $more] = [[], false];

            foreach ($companies as $id => $company) {
                if ($this->switch->isOnFor($id) && CompanyAuthority::holdsForEntity($reader, P::STRATEGY_VIEW, $id)) {
                    $told = $this->inbox->of($company, $reader);
                    $more = $more || $told['more'] !== [];

                    foreach ($told['entries'] as $one) {
                        // What a guardian found is an alert, and stands among them.
                        if ($one->putOffUntil === null && ! str_starts_with($one->first->kind, OfTheGuardians::KIND)) {
                            $list[] = self::entry($one->first, $id, $one);
                        }
                    }
                } else {
                    foreach ($this->ours->waiting($company, $reader, PutOffHere::whatWaits($reader, $id)) as $one) {
                        $more = $more || $one->hasMoreBehind;
                        $list[] = self::entry($one, $id);
                    }
                }
            }

            usort($list, static fn (array $one, array $other): int => [! $one['theirs'], Severity::rank($one['severity']), $one['due'] ?? '9999', $one['since'], $one['key']] <=> [! $other['theirs'], Severity::rank($other['severity']), $other['due'] ?? '9999', $other['since'], $other['key']]);

            return ['list' => $list, 'more' => $more];
        });
    }

    /** @return array<string, mixed> */
    private static function entry(Waiting $one, int $company, ?InboxEntry $as = null): array
    {
        return [
            'company' => $company, 'title' => $one->title, 'severity' => $as->severity ?? $one->severity, 'since' => $one->since, 'due' => $as === null ? $one->dueOn : $as->dueOn, 'theirs' => $as->isTheirs ?? $one->isTheirs,
            'link' => $one->link, 'key' => $one->kind.'-'.$one->recordId.'-'.$company,
        ];
    }
}
