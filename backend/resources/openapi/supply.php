<?php

declare(strict_types=1);

/** One line for every address of `supply`. */
return [
    'companies.supply.rules' => 'What the company says of its supply: what a store holds and costs, what the parts of a supplier\'s score weigh, and how a kind of bill of a consignment is shared out. What waits comes first, then what holds, then what no longer does. `meta` has the kinds, bills, stores and measures one can choose from.',
    'companies.supply.consignments' => 'Consignments whose bills can be shared out on their own, by a part of their number in `search`, each with its articles. At most twenty.',
    'companies.supply.differences' => 'Articles whose own stores count another number than the books hold, and what somebody found. One that was counted or booked again is asked about again.',
    'companies.supply.rules.say' => ['says' => 'Say something of supply. What a store holds (`kind` store) holds at once. The weights of the score (`score`) and how a bill is shared out (`dividing`) hold as the next version once a second person approved them.', 'answers' => [201 => 'Envelope'], 'refuses' => [403, 409, 422]],
    'companies.supply.rules.end' => ['says' => 'End one that holds. The figures go back to what each bill says of itself, and to the usual weights.', 'refuses' => [403, 409]],
    'companies.supply.look' => ['says' => 'Write down what a difference was, with both numbers as they were on the page. Neither the count nor the books are changed.', 'answers' => [201 => 'Envelope'], 'refuses' => [403, 409, 422]],
];
