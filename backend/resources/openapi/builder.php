<?php

declare(strict_types=1);

$changed = ' `lock_version` is the one that was read; changed by somebody else since then, this answers 409.';

return [
    'companies.builder.beginnings' => 'What a connector of one\'s own can begin with: the contracts for a shop, a delivery company, a warehouse, a supplier and a platform the company runs itself, and every dataset with its fields.',
    'companies.builder.proposals.index' => 'The connectors of a company that are being written, with how many lines of each wait for a word of a person.',
    'companies.builder.proposals.show' => 'One connector being written: its steps, each with what stands in it and what is wrong with it and where, the lines somebody or something proposed with the passage each rests on, what was left out and why, and what only a person can say.',
    'companies.builder.proposals.store' => ['says' => 'Begin a connector: from nothing or from a `contract` for a system of one\'s own with `name` and `names`, or the next version of one with `from`.', 'answers' => [201 => 'Envelope'], 'refuses' => [409]],
    'companies.builder.proposals.step' => ['says' => 'One step as it is now. `part` is its text in JSON and replaces what stood in this step alone; faults are told with the step and do not stop it from being kept. A key, an open pattern or a word that names a part of the program is refused.'.$changed, 'refuses' => [409]],
    'companies.builder.proposals.lines' => ['says' => 'Take lines on or leave them out, by their number. Money, currency, days, states and identity are never taken on without this.'.$changed, 'refuses' => [409]],
    'companies.builder.proposals.describe' => ['says' => 'Read a published description of the interface, OpenAPI 3.0 or 3.1 or Swagger 2, as JSON or YAML. Questions that only read become lines, whatever changes something is counted and left out, and nothing in it is opened or kept.'.$changed, 'refuses' => [409]],
    'companies.builder.proposals.pages' => ['says' => 'Have public pages of documentation read by the worker of the public web. What they say of the interface becomes lines, each with its passage and address.'.$changed, 'answers' => [202 => 'Envelope'], 'refuses' => [409]],
    'companies.builder.proposals.match' => ['says' => 'Which field of an example answer is which field here, by name, kind, example and what was approved before, each with its reason and how sure it is. The example is not kept.'.$changed, 'refuses' => [409]],
    'companies.builder.proposals.example' => ['says' => 'Read an example answer by the description as it stands, without asking anybody: the first rows as they would be taken in, what would be refused and why, and what nobody described. Nothing of it is kept but that it was tried. An example with something that looks like a key is refused.', 'refuses' => [409, 422]],
    'companies.builder.proposals.question' => ['says' => 'Ask the system itself, once, for one page, with a right typed here for this alone, and with a password. The server has to be approved by somebody else before. No row, no right and no answer is kept.', 'refuses' => [409, 422]],
    'companies.builder.proposals.changes' => ['says' => 'How many of the facts a source told already would be told differently by this description, in which fields and months, and by how much money. Nothing is changed: that is asked for by itself, as reading again.', 'refuses' => [409, 422]],
    'companies.builder.proposals.hand_in' => ['says' => 'Hand it in as a version that never changes, with the reason. Somebody else decides under Approvals. Lines that wait and faults of the contract stop it.'.$changed, 'answers' => [201 => 'Envelope'], 'refuses' => [409]],
    'companies.builder.proposals.destroy' => ['says' => 'Give a connector up that is being written. It stays on record and is worked on no more.', 'refuses' => [409, 422]],
    'companies.builder.versions.index' => 'The versions of connectors written here for this company, and those another company shares with it: what waits, what is in force and what was before.',
    'companies.builder.versions.show' => 'One version: which servers it asks, for what and with which rights, and beside the version before it what is new, servers, questions and rights first.',
    'companies.builder.versions.withdraw' => ['says' => 'Take a version back before anybody decided on it.', 'refuses' => [409, 422]],
    'companies.builder.versions.back' => ['says' => 'The version before this one is in force again, with a password. It was approved once and is the same. Accounts go on with the version they run on.', 'refuses' => [409, 422]],
    'companies.builder.versions.stop' => ['says' => 'Nothing is read by this version from now on, by no account of any company.', 'refuses' => [409, 422]],
    'companies.builder.versions.share' => ['says' => 'Let the other companies of the center read by this version, with a password.', 'refuses' => [409, 422]],
    'companies.builder.versions.keep' => ['says' => 'Keep this version to the company that wrote it, with a password. Accounts of other companies read by it no more.', 'refuses' => [409, 422]],
];
