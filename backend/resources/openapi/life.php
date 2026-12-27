<?php

declare(strict_types=1);

$held = ['refuses' => [409]];

return [
    'companies.accounts.life' => ['says' => 'What stands around an account: the version it runs on, the one before and a newer one, what proves that it reads, how far its right reaches beyond what was agreed, what asking it may cost, and in `may` every move that is open now.', 'refuses' => [409, 422]],
    'companies.accounts.test' => ['says' => 'One page out of the account, now. It is shown and kept nowhere. Without `dataset` it is one that costs nothing. Rows are shown where the reader may see facts of that kind; otherwise only how many there are. `change` is what a proof names.'] + $held,
    'companies.accounts.confirm' => ['says' => 'Somebody looked at the page of the last day and says that it is right. It proves this version of the connector in a trial account or a real one, and no other.'] + $held,
    'companies.accounts.activate' => ['says' => 'Read by its rhythm from now on. Only after a page came with the right it holds.'] + $held,
    'companies.accounts.pause' => ['says' => 'Nothing is asked until somebody lets it go on, with the reason in `why`. The right and what was read stay.'] + $held,
    'companies.accounts.resume' => ['says' => 'Let it go on. Where its right ended meanwhile it stands where that has to be put right first, and the answer says so.'] + $held,
    'companies.accounts.rotate' => ['says' => 'Another right for one that still holds, with a password. It is looked into and tried at once, and the account goes on when a page came with it. `stopped` says why it waits instead.'] + $held,
    'companies.accounts.renew' => ['says' => 'A new right for one that ended, with a password; without `secrets` it is the one given on the page of the provider a moment ago. Reading goes on where it stopped and nothing is taken in twice.'] + $held,
    'companies.accounts.storages.decide' => ['says' => 'Say yes or no to the storage a provider laid a report in, with a password. `storages` of the life of the account shows the whole name it answered with; `host` is that name as it was shown. A yes holds for this one name and this one account, and the reading that waits for it goes on by itself.'] + $held,
    'companies.accounts.rights.allow' => ['says' => 'Agree to a right that reaches further than before, with a password. `rights` is the list that was shown; another one is answered with 409.'] + $held,
    'companies.accounts.disconnect' => ['says' => 'End an account, with a password and the reason in `why`. Its secrets are destroyed at once, what waits in the line ends and no message is read any more. What was read stays as of a source that is gone. `at_the_provider` says what a person has left to do there.'] + $held,
    'companies.accounts.retire' => ['says' => 'End an account whose connector is not kept up any more, with a password. `goes_on_with` names the account that tells the same from now on.'] + $held,
    'companies.accounts.versions.show' => ['says' => 'What going over to a version would mean: its contract held now, every difference, and what of the facts of the last days would be read otherwise. Nothing changes. `digest` stands for all of it.', 'refuses' => [409, 422]],
    'companies.accounts.versions.move' => ['says' => 'Read it by that version from now on. `digest` is that of what was shown. A page has to come by it first. What was read before stays until somebody asks for it to be read again.'] + $held,
    'companies.accounts.versions.back' => ['says' => 'One step back, to the version it was read by before.'] + $held,
    'companies.accounts.words.index' => ['says' => 'What its sources say that no version describes, since when, and by plain rules what each word could mean. No description changes by itself.', 'refuses' => [409, 422]],
    'companies.accounts.words.describe' => ['says' => 'Take a word into the next version of a connector written here. It is a proposal: nothing reads by it before somebody else approved that version.', 'answers' => [201 => 'Envelope'], 'refuses' => [409]],
    'companies.accounts.budget.show' => ['says' => 'What asking the account may cost in a month, who said so, and what was spent. That is worked out here from the price of a question. What the provider bills stands on its bill.', 'refuses' => [409, 422]],
    'companies.accounts.budget.store' => ['says' => 'Propose a sum for a month, with the reason. It holds once somebody else has approved it.', 'answers' => [201 => 'Envelope'], 'refuses' => [409]],
    'companies.accounts.budget.destroy' => ['says' => 'No sum holds from now on, and what costs is not asked.', 'refuses' => [409, 422]],
    'companies.accounts.diagnosis.show' => ['says' => 'What somebody who helps needs to know about the account: states, versions, counts and days. No secret, no mark of one, no address, no name, and nothing a provider said.', 'refuses' => [409, 422]],
    'companies.accounts.diagnosis.file' => ['says' => 'The same as a file, where the policy of the company lets files out.', 'refuses' => [409]],
    'companies.reading_stops.look' => 'What to look at before reading that was stopped goes on: rights that ended, accounts that failed, what was laid aside, and how much waits and will go on by itself.',
];
