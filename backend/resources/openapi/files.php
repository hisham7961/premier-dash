<?php

declare(strict_types=1);

return [
    'companies.files.index' => 'The statements and tables that were brought in, the latest first: what each brought, for which days and for which source, who took it in and who took it back. `sources` says up to which day each is covered. `source` and `before` narrow it.',
    'companies.files.store' => ['says' => 'Bring a statement or a table for a source. It is read and judged, and nothing of it counts yet: the answer says what would come in, what is known already, what contradicts it and what is left to say.', 'answers' => [201 => 'Envelope'], 'refuses' => [409]],
    'companies.files.sources.store' => ['says' => 'Name a bank account, a store or another source nobody asks at a provider, so that files can be brought for it.', 'answers' => [201 => 'Envelope'], 'refuses' => [409]],
    'companies.files.shapes.index' => 'The shapes of tables a company confirmed: which column says what, for a file with the same headings.',
    'companies.files.shapes.destroy' => 'End a shape. What was read by it stays, and the next file with those headings is asked about again.',
    'companies.files.kinds.show' => 'What the lines of one kind of table can say: its fields with their kinds, which of them have to be there, and how days and amounts may be written.',
    'companies.files.kinds.template' => ['says' => 'An empty table of one kind to fill in, with its headings in the `language` of the reader and one invented line.', 'answers' => [200 => 'Binary']],
    'companies.files.show' => 'One file: what was found in it, a few of its lines, what is left to say and what may be done with it now. What stands in it is shown only to whoever may read what it is about.',
    'companies.files.update' => ['says' => 'Have a file looked at again: as another kind, from another line on, for the account that is meant, or with what the table does not say itself.', 'refuses' => [409]],
    'companies.files.shape.update' => ['says' => 'Say which column of a table says what, under a name, so that the next one of its kind is read the same way.', 'refuses' => [409]],
    'companies.files.take' => ['says' => 'Take in what was looked at. `digest` is that of the look that was read: looked at otherwise since then, this answers 409. What contradicts itself has to be acknowledged by name, with a reason.', 'refuses' => [409]],
    'companies.files.undo' => ['says' => 'Take back what a file brought, with a reason. What another file or a provider told as well stays, and the states of before hold again.', 'refuses' => [409]],
    'companies.files.destroy' => ['says' => 'Let a file go that was brought and not taken in. The file itself is removed.', 'refuses' => [409, 422]],
];
