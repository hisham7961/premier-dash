<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Domain\Support\ReadOnce;
use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Whether one of the centers is on for the installation, since when, by whom and why. Off until somebody turns it on.
 * Who may, and for which company or office it is on besides, is asked by the center itself.
 */
final readonly class SwitchOfACenter
{
    /** @param  string  $center  the first word of its setting and of what the trail calls it: `<center>.center` */
    public function __construct(private string $center, private AuditLogger $audit) {}

    public function isOn(): bool
    {
        return ($this->told()['on'] ?? false) === true;
    }

    /** @return array{on: bool, since: string|null, by: int|null, reason: string|null} */
    public function told(): array
    {
        return ReadOnce::of('the switch of '.$this->center, fn (): ?array => AppSetting::get($this->setting())) ?? ['on' => false, 'since' => null, 'by' => null, 'reason' => null];
    }

    public function turn(bool $on, User $by, ?string $reason): void
    {
        DB::transaction(function () use ($on, $by, $reason): void {
            // Two at once settle it one after the other, and the second one changes nothing.
            DB::select('select pg_advisory_xact_lock(hashtext(?))', [$this->setting()]);

            if ($this->isOn() === $on) {
                return;
            }

            AppSetting::set($this->setting(), ['on' => $on, 'since' => now()->toIso8601String(), 'by' => (int) $by->id, 'reason' => $reason], $this->center, userId: (int) $by->id);
            $this->audit->log($on ? $this->setting().'.turned_on' : $this->setting().'.turned_off', actor: $by);
        });
    }

    private function setting(): string
    {
        return $this->center.'.center';
    }
}
