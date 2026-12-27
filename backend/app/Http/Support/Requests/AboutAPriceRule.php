<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Models\Approval;

/** The least an article is sold for, or why a store has another price. */
final class AboutAPriceRule implements SaysWhatIsAsked
{
    public function say(Approval $request, array $asked, Said $said): void
    {
        $said->from('about', 'enterprise_commerce.rules.kinds', $asked['kind'] ?? null)->typed('article', $asked['article_name'] ?? null)->typed('in_store', $asked['store_name'] ?? null)
            ->money('least_price', $asked['amount'] ?? null, $asked['currency'] ?? null)->typed('may_differ', $asked['percent'] ?? null)
            ->from('reason', 'enterprise_commerce.rules.reasons', $asked['reason'] ?? null)->day('until', $asked['until'] ?? null)->typed('why', $asked['why'] ?? null)->typed('version', $asked['version'] ?? null);
    }
}
