<?php

declare(strict_types=1);

/** One line for every address of `trust`. */
return [
    'companies.trust.authorities.index' => 'For each kind of fact of a company: who is believed today (`now`), on which days who was (`days`), who could be chosen, and every proposal and decision before. Without a decision the usual rule holds, and `standing` says that nobody approved it.',
    'companies.trust.authorities.preview' => ['says' => 'What the figures of one `month` are and what they would be. Nothing is kept and nobody is asked. Figures the reader may not see are counted in `left_out`.', 'refuses' => [409, 422]],
    'companies.trust.authorities.propose' => ['says' => 'Ask that from a day on (`from`, and up to `to`) these `origins` are believed for a `fact`, each as `source:<id>` or `odoo:<id>`; none at all asks for the usual rule. It holds once somebody else approved it in the approval center, and never for a month that is closed (422).', 'refuses' => [409, 422], 'answers' => [201 => 'Envelope']],
    'companies.trust.targets.index' => 'What is expected of each kind of data of a company, the newest version first: since when it should be whole, how fresh, and which difference is let pass.',
    'companies.trust.targets.propose' => ['says' => 'Ask for what is to be expected. It holds once somebody else approved it. What is left out is not agreed on, and then no share of it is told anywhere.', 'refuses' => [409, 422], 'answers' => [201 => 'Envelope']],
    'companies.trust.conflicts.index' => 'Records of a company that contradict each other, those a figure rests on first. `state` is `open` unless it is asked for otherwise, and `settled` is all the others.',
    'companies.trust.conflicts.show' => 'One contradiction: what each of the two says, which figures rest on it, and the answer. A field about a person is said to differ and not how.',
    'companies.trust.conflicts.decide' => ['says' => 'Which of the two is right: `counts`, `other` or `neither`, with `why`. Neither record is changed. `lock` is that of the reading: changed since, or answered by somebody else, this answers 409.', 'refuses' => [409, 422]],
    'companies.trust.drifts.index' => 'What changed at the sources of a company: a field that is no longer told, a word nobody knows, a day far from the usual. Figures resting on it are marked until somebody has looked.',
    'companies.trust.drifts.look' => ['says' => 'Say that it was looked at and what was found. The figures count again from then on.', 'refuses' => [409, 422]],
    'views.figures.trace' => 'Where a figure comes from: its rule and the version of it, each source with the approval by which it is believed, what is wrong with it, and page by page the records it was drawn from, with when the source said so, when it was taken in, by what and under which mapping.',
];
