<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use Brick\Math\BigDecimal;

/** A difference somebody would let stand, two records of money somebody says belong together, or how much may pass without a person. */
final class AboutWhatAgrees implements SaysWhatIsAsked
{
    /** What a case about goods is counted in, where one about money has a currency. */
    private const PIECES = 'pcs';

    public function say(Approval $request, array $asked, Said $said): void
    {
        $in = $asked['currency'] ?? null;

        match ($request->operation) {
            ApprovalOperation::ENTERPRISE_TIE_DECIDE => $said->from('about', 'enterprise_ties.pairs', $asked['title'] ?? null)
                ->typed('one_record', $asked['from'] ?? null)->typed('other_record', $asked['to'] ?? null)
                ->words('belong_together', isset($asked['is_so']) ? Said::both($asked['is_so'] === true ? 'yes' : 'no') : null)->money('amount', $asked['amount'] ?? null, $in),
            ApprovalOperation::ENTERPRISE_CASE_ACCEPT => $this->howMuch(
                $said->from('about', 'enterprise_ties.kinds', $asked['title'] ?? null)->typed('reference', $asked['about'] ?? null),
                ['should_be' => $asked['expected'] ?? null, 'came_to' => $asked['observed'] ?? null, 'apart_by' => $asked['difference'] ?? null],
                $in,
            ),
            default => $this->howMuch($said->from('about', 'enterprise_ties.kinds', $asked['title'] ?? null), ['may_pass' => $asked['amount'] ?? null], $in)
                ->typed('tolerance', $asked['percent'] ?? null)->typed('version', $asked['version'] ?? null),
        };

        $said->typed('why', $asked['why'] ?? null);
    }

    /** @param  array<string, mixed>  $amounts  by the name of their line */
    private function howMuch(Said $said, array $amounts, mixed $in): Said
    {
        foreach ($amounts as $label => $amount) {
            if ($in !== self::PIECES) {
                $said->money($label, $amount, $in);
            } elseif (is_numeric($amount)) {
                $pieces = (string) BigDecimal::of((string) $amount)->strippedOfTrailingZeros();
                $said->words($label, Said::both('pieces', ['number' => $pieces]));
            }
        }

        return $said;
    }
}
