<?php

declare(strict_types=1);

/** One line for every address of `terms`. */
return [
    'companies.terms.index' => 'What the contracts of the company promise in numbers: drafts first, then what holds, then what held. Only terms of contracts the reader may open, and drafts only to whoever keeps the terms; that others are there is not told. `paper`, `supplier`, `source`, `kind` and `state` narrow it. `meta` has the kinds, the states, and the contracts terms can be read from. At most 300; `is_whole` says whether these are all.',
    'companies.terms.show' => ['says' => 'One term: the passage it rests on beside what it says in numbers, what an answer still needs, and for one that was verified what it came to in the days from `start` to `end` with every order it rests on and every one left out, what happened beside it, and what was credited. `worked_out` is worked out here and `credited` was entered from a paper: the two are never one figure. Nothing in it is a finding of law.', 'refuses' => [404]],
    'companies.terms.choices' => 'What the form of each kind asks for, field by field, and the price tables that can be taken in.',
    'companies.terms.partners' => 'With whom something can be agreed, by a part of the name in `search`: `suppliers`, at most twenty of the company and twenty only its books know, and `sources` that take or serve something, with the services each one watches.',
    'companies.terms.articles' => 'Articles by a part of their name in `search`, at most twenty, or by their numbers in `ids`.',
    'companies.terms.paper' => ['says' => 'One contract sentence by sentence, each with its place, or in `why_not` why it cannot be read.', 'refuses' => [404]],
    'companies.terms.read' => ['says' => 'Read a contract by rules and write a draft for every clause a rule knows. A clause that was read before keeps its draft and what a person said of it. A draft counts nowhere. No word of the contract is told to a model.', 'refuses' => [403, 404, 409]],
    'companies.terms.write' => ['says' => 'Write a draft of `kind` for the sentence at `at`.', 'answers' => [201 => 'Envelope'], 'refuses' => [403, 404, 409]],
    'companies.terms.change' => ['says' => 'Change a draft: its numbers in `body`, with whom, which side owes, its days, and the term it replaces. `version` is the one that was read. What is left out is said to be open. For a price list `table` takes in a table as it stands now.', 'refuses' => [403, 404, 409]],
    'companies.terms.drop' => ['says' => 'Drop a draft. Reading the contract again does not bring it back.', 'refuses' => [403, 404, 409]],
    'companies.terms.take_up' => ['says' => 'Take a dropped draft up again.', 'refuses' => [403, 404, 409]],
    'companies.terms.ask' => ['says' => 'Ask for the second look. The term counts once somebody who wrote none of it has approved it.', 'refuses' => [403, 404, 409]],
    'companies.terms.end' => ['says' => 'End a term that holds on `last_day`. What it came to until then stays.', 'refuses' => [403, 404, 409]],
    'companies.terms.credit' => ['says' => 'Enter what the other side credited or paid: a credit note of the books by its `origin` and `key`, or a paper by its `number`, `on`, `amount` and `currency`. `for` is a day of the days it is for.', 'refuses' => [403, 404, 409]],
    'companies.terms.take_back' => ['says' => 'Take back a credit that was entered by mistake.', 'refuses' => [403, 404, 409]],
];
