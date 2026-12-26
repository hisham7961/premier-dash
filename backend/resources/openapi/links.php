<?php

declare(strict_types=1);

/** One line for every address of `links`. */
return [
    'companies.matches.index' => 'The open questions of a company whether two are one, those with the most money first, narrowed by `kind`, `rule`, `sureness` and `currency`. Amounts stand in their own currencies and are ordered by their number alone. A side the reader may not see is `hidden` and says nothing. `meta.kinds` counts what is open.',
    'companies.matches.show' => 'One question: everything both sides are known by and say, what speaks for it and against it, and in `touches` which money and which figures would move with a yes.',
    'companies.matches.confirm' => ['says' => 'Yes, they are one. `why` is kept with it, and `lock_version` is that of the thing as it was read: changed since then, or answered by somebody else, this answers 409. With a side that is not shown to them nobody decides (403).', 'refuses' => [403, 409]],
    'companies.matches.reject' => ['says' => 'No, they are two. It is not asked again for as long as both say of themselves what they say now.', 'refuses' => [403, 409]],
    'companies.matches.another' => ['says' => 'No, not this one but `thing`, another one of the same kind.', 'refuses' => [403, 409]],
    'companies.matches.several' => ['says' => 'One answer (`yes`) to several questions at once, only where all rest on the same rule with the same evidence and nothing speaks against any of them. All are answered or none.', 'refuses' => [403, 409]],
    'companies.matches.look' => ['says' => 'Let the rules look at the company again. They do so every night by themselves.', 'answers' => [202 => 'Envelope']],
    'companies.things.index' => 'The things of a company of one `kind`, found by a name, a number or a code.',
    'companies.things.show' => 'What one thing is made of, how each part was found to belong to it, what is still asked about it, and every decision about it.',
    'companies.things.split' => ['says' => 'Take `parts` out of a thing. They become a thing of their own, and the rules never bring the two together again.', 'refuses' => [403, 409]],
    'companies.things.join' => ['says' => 'Make a thing and `with` one. Both states that were read are named.', 'refuses' => [403, 409]],
    'companies.things.undo' => ['says' => 'Take one decision back, of a person or of a rule: exactly what it changed is as it was. Where something was decided on top of it since, that comes first (409).', 'refuses' => [403, 409]],
];
