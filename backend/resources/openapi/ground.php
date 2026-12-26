<?php

declare(strict_types=1);

return [
    'views.ground.index' => 'The pages of the connectivity center this reader can open for the companies named in `companies`, of one `area` where it is given, those that fit the kind of business first. `left_out` names the companies that were asked for and are closed, and why.',
    'views.ground.show' => ['says' => 'One page of the connectivity center, worked out for the companies in `companies`: `range` or `start` and `end`, `against` (none, previous, last_year), `currency`, `tax_basis`, the filters the page itself names, `page`, `size` and `sort` (a leading `-` turns the usual order round). A filter that names another company\'s record and a page nobody has are not found alike. Several companies need the right to see them together.', 'answers' => [200 => 'EnterpriseView']],
    'views.ground.file' => ['says' => 'A file of the answer to the same question, as `format` pdf, xlsx or csv, with every row of its tables up to 5,000. It stands among the exports of whoever made it, and is judged again when it is taken away: a right or a company lost since then closes it.', 'answers' => [201 => 'Envelope']],
];
