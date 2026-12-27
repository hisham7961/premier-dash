<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Strategy\Board\PacketMaker;
use App\Domain\Strategy\Said as InBoth;
use App\Models\Approval;

/** An improvement as it was recommended, with what it is thought to bring and to cost, and money that is let go. */
final class AboutWhatIsImproved implements SaysWhatIsAsked
{
    public function say(Approval $request, array $asked, Said $said): void
    {
        $in = $asked['currency'] ?? null;

        if ($request->operation === ApprovalOperation::ENTERPRISE_LEAK_ACCEPT) {
            $said->from('about', 'enterprise_assure.kinds', $asked['title'] ?? null)->typed('reference', $asked['about'] ?? null)->typed('period', ($asked['period'] ?? '') === '' ? null : $asked['period'])
                ->money('should_be', $asked['expected'] ?? null, $in)->money('came_to', $asked['observed'] ?? null, $in)->money('let_go', $asked['exposure'] ?? null, $in)->typed('why', $asked['why'] ?? null);

            return;
        }

        $title = isset($asked['titled']) ? InBoth::fromKept($asked['titled']) : null;
        $title === null ? $said->typed('about', $asked['title'] ?? null) : $said->words('about', self::both($title));
        $said->from('cause', 'enterprise_assure.causes', $asked['cause'] ?? null)->typed('was_found', $asked['found'] ?? null)->typed('recommended', self::option($asked['option'] ?? null))
            ->items('instead_of', array_map(static fn (mixed $one): array => ['en' => self::option($one) ?? '', 'ar' => self::option($one) ?? ''], array_values((array) ($asked['others'] ?? []))))
            ->money('worth_from', $asked['from'] ?? null, $in)->money('worth_to', $asked['to'] ?? null, $in)->money('would_cost', $asked['cost'] ?? null, $in)->days('period', $asked['from_day'] ?? null, $asked['until_day'] ?? null)
            ->words('judged_by', isset($asked['measure']['metric']) ? PacketMaker::nameOf($asked['measure']['metric']) : null);
    }

    /** @return array{en: string, ar: string} */
    private static function both(InBoth $said): array
    {
        return ['en' => $said->in('en'), 'ar' => $said->in('ar')];
    }

    private static function option(mixed $one): ?string
    {
        return is_array($one) && isset($one['name'], $one['says']) ? $one['name'].': '.$one['says'] : null;
    }
}
