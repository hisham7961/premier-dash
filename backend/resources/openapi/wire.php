<?php

declare(strict_types=1);

return [
    'companies.connectors.index' => 'The providers this platform knows: what each can tell, how an account of it is given the right to read, how far it is proven that this works (`state`, from described to verified live), and for one that is not built why it is not.',
    'companies.connectors.show' => 'One provider: what is asked for when an account of it is described, the rights to give it and no others, its datasets with their fields and limits, the kinds of source it holds, and the versions of what is read.',
    'companies.accounts.index' => 'The accounts of a company at its providers, with how each stands and how it does by its last readings (`stands`), until when its right lasts and what is wrong with it. No secret is in any answer.',
    'companies.accounts.show' => 'One account: its settings, which secrets were given, by whom and when, how far its right reaches, what stands in it, and what was changed.',
    'companies.accounts.store' => ['says' => 'Describe an account at a provider. It is a draft and reads nothing before it was given its right and somebody let it.', 'answers' => [201 => 'Envelope'], 'refuses' => [409]],
    'companies.accounts.update' => ['says' => 'Another name or other settings of an account. `lock_version` is the one that was read; changed by somebody else since then, this answers 409.', 'refuses' => [409]],
    'companies.accounts.secrets.update' => ['says' => 'Give an account the words it reads with, with a password. They are sealed at once and never told again, not even in part. Those of before end.', 'refuses' => [409]],
    'companies.accounts.secrets.destroy' => ['says' => 'Take the right to read back from an account. Its secrets are removed here and it reads nothing more. What it brought in stays. Ending the right at the provider as well is up to a person there.', 'refuses' => [409, 422]],
    'companies.accounts.consent.begin' => ['says' => 'Where a person goes to give the right on the page of the provider itself. The way back holds once, for this person and for a short while.', 'refuses' => [409]],
    'companies.accounts.consent.end' => ['says' => 'What the provider sent back with the person, `state` and `code`. It counts once, for whoever began it and for no other account.', 'refuses' => [409]],
    'companies.accounts.sources.find' => ['says' => 'Ask the provider now how far the right reaches and which stores, ad accounts or bank accounts stand in the account. What it finds belongs to nobody until a person gives it to a company. `with_other_companies` counts what another company holds, without naming it.', 'refuses' => [409]],
    'companies.sources.index' => 'The stores, ad accounts, bank accounts and projects a company has, and those found in its accounts that belong to nobody yet.',
    'companies.sources.show' => 'One store, ad account, bank account or project of a company. The account it was found in is named only where that is this company\'s as well.',
    'companies.sources.give' => ['says' => 'Say which company a source belongs to, with its currency, its clock and, where it is sold under one, the brand. Facts are taken in for that company from then on. Given to another one later, what stood stays with the first. One that the company had before is read on from where it ended; where the provider\'s key does not say so, `was_read_before` shows which it could be, and `goes_on_from` names it or `is_another` says that it is a new one.', 'refuses' => [409]],
    'companies.sources.take_back' => ['says' => 'A source belongs to this company no more. Nothing is read for it from then on, and what it told stays.', 'refuses' => [409, 422]],
    'companies.hosts.index' => 'The servers a company named itself, for a program it runs under an address of its own, with who asked for each and who let it through.',
    'companies.hosts.store' => ['says' => 'Name a server an account is to be asked at, with the reason. Nothing goes there before a second person lets it through. An address inside a private network is refused.', 'answers' => [201 => 'Envelope'], 'refuses' => [409]],
    'companies.hosts.decide' => ['says' => 'Let a server through or turn it down, with a password. Whoever asked for it cannot.', 'refuses' => [409]],
    'companies.hosts.destroy' => ['says' => 'Nothing goes to this server from now on, with a password. The accounts that were asked there stand still.', 'refuses' => [409, 422]],
];
