<?php

declare(strict_types=1);

/** One line for every address of `ties`. */
return [
    'companies.cases.index' => 'Where two sides do not agree, the largest differences first or by `sort` those that are oldest or moved last, narrowed by `kind`, `state`, `source`, `currency` and `least`. Without `state` those that are not closed. `open` in `meta` tells the open differences of each currency, which are never added. Only the kinds whose two sides the reader may see.',
    'companies.cases.show' => 'One case: what was expected and seen, what is known to account for it, both sides with their ties, its steps, what would close it, what rests on it, what could still be tied to it, and in `request` what waits for a second person.',
    'companies.cases.accept' => ['says' => 'Let the difference stand, for the reason in `why`. `lock_version` is that of the case as it was read. Above what one person may decide alone it is only asked for, the case stays as it is and `request` says so. Nothing outside changes. It opens again once its amounts are others.', 'refuses' => [403, 409]],
    'companies.cases.look' => ['says' => 'Let what came in be tied and compared now. It happens every ten minutes by itself.', 'answers' => [202 => 'Envelope']],
    'companies.cases.tolerances' => 'What difference may pass in each kind of case, up to where one person lets one stand alone (`by_hand`), and everything that waits for a second person.',
    'companies.cases.tolerances.propose' => ['says' => 'Propose another tolerance for one `kind`. It holds once somebody else has approved it, as the next version.', 'answers' => [201 => 'Envelope'], 'refuses' => [403, 409]],
    'companies.cases.requests.approve' => ['says' => 'The second person says yes, to exactly what `seen_digest` stands for. Whoever asked cannot, and what moved since is another matter.', 'refuses' => [403, 404]],
    'companies.cases.requests.refuse' => ['says' => 'The second person says no, and everything stays as it was.', 'refuses' => [403, 404]],
    'companies.money.find' => 'Orders, payments, payouts and parcels that are called by `number`, as far as the reader may see them.',
    'companies.money.way' => ['says' => 'From an order to its money and back: in `sale` what was ordered, invoiced, paid, given back, paid out and claimed, which are words for one sale and are never added; in `levels` and `ties` every fact on the way and what connects them; in `cases` what does not agree.', 'refuses' => [403, 404]],
    'companies.money.agreed' => 'How much of the money of some days hangs together with what it should lead to, for each dataset and currency by number and amount, and what cannot be tied at all with the reason. Thirty days without `from` and `to`.',
    'companies.money.ties.make' => ['says' => 'Two facts belong together though nothing says so but the person, for the reason in `why`. Above what one person may decide alone the tie is only proposed and waits for a second person.', 'answers' => [201 => 'Envelope'], 'refuses' => [403, 404, 409]],
    'companies.money.ties.confirm' => ['says' => 'Yes, what a rule only asked about belongs together.', 'refuses' => [403, 409]],
    'companies.money.ties.undo' => ['says' => 'No, these two do not belong together. No rule ties them again.', 'refuses' => [403, 409]],
];
