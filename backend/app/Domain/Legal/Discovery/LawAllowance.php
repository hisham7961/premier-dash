<?php

declare(strict_types=1);

namespace App\Domain\Legal\Discovery;

use App\Domain\Research\NamesItsPayer;
use App\Models\AiBudget;
use App\Models\ResearchAdapter;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What one piece of research into the law may take that stands on nobody's budget: free sites within the day
 * of the installation, and a paid search only for the person who asked, where paid research is on and the
 * installation has a ceiling for it. With no such ceiling nothing is ever paid.
 */
final class LawAllowance implements NamesItsPayer
{
    /** Known only when it has happened, so it is counted always and refused from the next one on. */
    private const COUNTED_AFTER = [self::BYTES, self::SECONDS];

    private ?string $no = null;

    /** @var array<string, int> */
    private array $used = [];

    public function __construct(
        private readonly LawLimits $limits,
        private readonly int $pages,
        private readonly ?User $payer = null,
    ) {}

    public function take(string $unit, int $amount): bool
    {
        $amount = max(0, $amount);

        $isTaken = match (true) {
            $unit === self::MONEY => $this->payer !== null && self::hasACeiling(),
            $unit === self::PAGES && ($this->used[$unit] ?? 0) + $amount > $this->pages => false,
            default => self::count($unit, $amount, $this->limits->aDay($unit)),
        };

        if ($isTaken) {
            $this->used[$unit] = ($this->used[$unit] ?? 0) + $amount;
        } else {
            $this->no = $unit;
        }

        return $isTaken;
    }

    public function why(): ?string
    {
        return $this->no;
    }

    public function used(string $unit): int
    {
        return $this->used[$unit] ?? 0;
    }

    public function payer(): ?User
    {
        return $this->payer;
    }

    /** A search service is paid by the month from the budget of a company, and this is no company's work. */
    public function reaches(string $way): bool
    {
        return $way === ResearchAdapter::MODEL && $this->payer !== null;
    }

    public static function hasACeiling(): bool
    {
        return AiBudget::query()->where('is_enabled', true)->where('scope', AiBudget::GLOBAL)->exists();
    }

    /** One statement, so that two walks at once cannot both have the last page of the day. */
    private static function count(string $unit, int $amount, ?int $most): bool
    {
        $day = CarbonImmutable::now('UTC')->toDateString();
        $isAfter = in_array($unit, self::COUNTED_AFTER, true);

        if ($most !== null && ! $isAfter && $amount > $most) {
            return false;
        }

        $row = DB::selectOne(
            'insert into legal_research_usage as was (day, unit, used) values (?, ?, ?)
             on conflict (day, unit) do update set used = was.used + excluded.used
             where ? or was.used + excluded.used <= ? returning used',
            [$day, $unit, $amount, $most === null || $isAfter, $most ?? 0],
        );

        return $row !== null && ($most === null || (int) $row->used <= $most);
    }
}
