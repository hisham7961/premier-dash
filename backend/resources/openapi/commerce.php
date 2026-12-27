<?php

declare(strict_types=1);

/** One line for every address of `commerce`. */
return [
    'companies.price_rules.index' => 'What the company says of its prices: the least an article is sold for, and why a store has another price. What waits comes first, then what holds, then what no longer does. `meta` has the kinds, reasons and stores one can be about, and in `may_propose` whether the reader may.',
    'companies.price_rules.articles' => 'The articles a rule can be about, by a part of their name in `search` or one by its number in `id`. At most twenty.',
    'companies.price_rules.propose' => ['says' => 'Propose the least price of an article (`kind` floor with `article`, `amount` and `currency`) or a known difference (`differs` with `percent` and an article, a store or both). It holds as the next version once somebody else has approved it. No price in any store is changed.', 'answers' => [201 => 'Envelope'], 'refuses' => [403, 409]],
    'companies.price_rules.end' => ['says' => 'End one that holds. The audit asks about this price again.', 'refuses' => [403, 409]],
];
