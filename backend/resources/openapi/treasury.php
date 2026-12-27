<?php

declare(strict_types=1);

/** One line for every address of `treasury`. */
return [
    'companies.treasury.accounts' => 'The accounts of a company at its banks: what each holds in each currency and the day of it, what a person restricted and what of that ended, and which journal of the books it is with what the books hold on it today. That both agree formally is said by the books alone.',
    'companies.treasury.movements' => 'The booked movements nobody explained yet, or with `said` those a person said something of, the newest first, narrowed by `account` or to one `movement`. `other_sides` are up to three of the same amount the other way at another account of the company within a week. `words` are those of the bank, for whoever may see its details.',
    'companies.treasury.restrict' => ['says' => 'Write down that an amount at a bank may not be used, for a `reason`, since a day and with the paper it stands in. `is_left_out` says that the bank already leaves it out of what it calls available, so that it is not taken off twice. The same one twice answers 409. Nothing at the bank changes.', 'answers' => [201 => 'Envelope'], 'refuses' => [404, 409]],
    'companies.treasury.release' => ['says' => 'The restriction ended, and `why`. `lock_version` is that of the restriction as it was read. It stays in the list with who ended it.', 'refuses' => [404, 409]],
    'companies.treasury.journal' => ['says' => 'Which journal of the books an account is, by the `key` the list of journals gives, or null for none. A journal is that of one account.', 'refuses' => [404, 409]],
    'companies.treasury.movements.say' => ['says' => 'What a movement was: a kind and never an entry. With `own_transfer` and `other_side` both sides are said at once, and the money is neither in nor out for the company.', 'refuses' => [404]],
    'companies.treasury.movements.undo' => ['says' => 'What a person said of a movement is taken back, of both sides where it was a transfer.', 'refuses' => [404, 409]],
];
