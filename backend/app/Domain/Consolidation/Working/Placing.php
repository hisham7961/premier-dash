<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Domain\Consolidation\AccountClass;
use App\Domain\Consolidation\Papers\ChartDesk;
use App\Domain\Reporting\Statements\AccountBalance;
use App\Models\ConsolidationAccount;
use App\Models\ConsolidationAdjustmentLine;
use App\Models\ConsolidationChart;

/**
 * Which line of a report each account of each company goes to.
 *
 * By the group's own accounts where there are any. An account nobody placed is not dropped: it stands
 * in the section its type belongs to, on a line that says it has not been placed. Where the group has
 * no accounts yet, a combined view goes by the types Odoo gives and says so.
 */
final class Placing
{
    /** The line of the expenses whose kind neither Odoo nor an approval says. */
    private const KIND_NOT_KNOWN = 'kind_not_known';

    /** After every account of the group. */
    private const NOT_PLACED = 1_000_000;

    /** Lines the report makes itself come last in their section. */
    private const OWN_LINES = 2_000_000;

    /** @var array<string, ConsolidationAccount> */
    private array $byCode = [];

    /** @var array<string, ConsolidationAccount> "company:number" => the group's account */
    private array $placed = [];

    public function __construct(private readonly ?ConsolidationChart $chart)
    {
        $byId = [];

        foreach ($chart?->accounts ?? [] as $account) {
            $byId[(int) $account->id] = $this->byCode[(string) $account->code] = $account;
        }

        foreach ($chart?->mappings ?? [] as $one) {
            $this->placed[$one->company_id.':'.$one->account_odoo_id] = $byId[(int) $one->consolidation_account_id];
        }
    }

    public function hasAccounts(): bool
    {
        return $this->chart !== null;
    }

    /** Null for an account Odoo keeps beside the balance sheet, which is in no figure. */
    public function of(int $company, AccountBalance $account): ?Place
    {
        if (AccountClass::isBeside($account->type)) {
            return null;
        }

        // A line that names no account can be followed to nothing, whatever type it carries.
        $own = $account->accountOdooId === null ? null : AccountClass::of($account->type, $account->group);
        $placed = $this->placed[$company.':'.$account->accountOdooId] ?? null;

        return match (true) {
            $placed !== null && AccountClass::fits($own, (string) $placed->class) => self::onAccount($placed),
            $this->chart === null && $own !== null => self::byType(match (true) {
                $account->type !== null => $account->type,
                // Among the expenses, so that the result is whole, and never under the name of a kind.
                $own === ConsolidationAccount::EXPENSE => self::KIND_NOT_KNOWN,
                default => (string) $account->group,
            }, $own),
            default => self::notPlaced($own),
        };
    }

    /** A line of an entry of the group stands on the account it was approved for, and on no other that has its code by now. */
    public function ofLine(ConsolidationAdjustmentLine $line): Place
    {
        $account = $this->byCode[(string) $line->account_code] ?? null;

        return $line->isOn($account) ? self::onAccount($account) : self::notPlaced((string) $line->account_class);
    }

    /** A line of the report's own, that no company has an account for. */
    public static function own(string $what, string $class, ?string $section = null, int $rank = 0): Place
    {
        [$label, $labelAr] = self::named('lines.'.$what);

        return new Place('own:'.$what, $section ?? Sections::of($class), $class, null, $label, $labelAr, self::OWN_LINES + $rank, true);
    }

    private static function onAccount(ConsolidationAccount $account): Place
    {
        return new Place(
            'account:'.$account->code, Sections::of((string) $account->class), (string) $account->class, (string) $account->code,
            (string) $account->name, (string) $account->name_ar, (int) $account->position, true,
        );
    }

    private static function byType(string $type, string $class): Place
    {
        return new Place(
            'type:'.$type, Sections::of($class), $class, null, ChartDesk::typeNamed($type, 'en'), ChartDesk::typeNamed($type, 'ar'), 0, true,
        );
    }

    private static function notPlaced(?string $class): Place
    {
        [$label, $labelAr] = self::named('lines.'.($class === null ? 'without_a_type' : 'not_placed'));

        return new Place('unplaced:'.($class ?? 'without_a_type'), Sections::of($class), $class, null, $label, $labelAr, self::NOT_PLACED, false);
    }

    /** @return array{0: string, 1: string} */
    private static function named(string $key): array
    {
        return [(string) __('consolidation.'.$key, [], 'en'), (string) __('consolidation.'.$key, [], 'ar')];
    }
}
