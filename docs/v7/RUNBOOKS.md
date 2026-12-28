# What to do when something is not as it should be

For whoever administers the center and for whoever runs the server. Each part says how it looks, what to do in turn and what is then on the screen. Every part was done once as it is written here, over an invented business; the test that does it stands at its end. No part changes anything at a provider or in Odoo.

Where the names of buttons stand in quotation marks, they are those of the pages in English. Every page has them in Arabic as well.

| What you see | Part |
|---|---|
| An account is failing, late or incomplete | 1 |
| "Give the right to read again", or a right that ends soon | 2 |
| A figure is "Not known" since a certain day, or a source tells its data differently | 3 |
| Something was read wrongly and has to be taken in again | 4 |
| Rows were not taken in, or messages were set aside | 5 |
| Two sides do not agree | 6 |
| A page or a report shows an old day | 7 |
| A key, a figure or a file may have got into the wrong hands | 8 |
| A new release, a backup, going back | 9 to 11 |
| Nobody knows whose it is | 12 |
| An employee of the center does something it should not | 13 |

## 1. A reading that fails

**How it looks.** Under `/enterprise/integrations` the account says "Failing", "Reads with gaps" or "Not being read", with the reason and one next step. "Healthy" is said only after a reading came to its end.

1. Open the account and read the reason. "The provider is at fault or does not answer" with "Nothing to do. It is tried again by itself" means what it says: under Readings stands when it is tried again.
2. Wait for one turn, usually an hour. The account says "Healthy" once a reading came to its end, and what was missed is there.
3. If days are still missing, the line under "What is read" shows them. Press "Read what is missing", or "Read days" with a first and a last day. What stood there already is not counted twice.
4. If several accounts of different providers fail at the same minute it is not the providers. Go to [RUNBOOK.md](../RUNBOOK.md) §12: the lane `connect` or the way out of the server.

**What the others see meanwhile.** Figures stay, with the day up to which they are whole. No page turns a day that was not read into a nought.

Done by `WhatToDoAboutAReadingTest::test_a_reading_that_fails`.

## 2. A right that ends

**How it looks.** Beside the account stands "Right ends on" a day; a week before, a piece of work is made for those who may renew it. Once it ended the account says "Failing", "The right has ended", "Give the right to read again".

1. Make a new key at the provider that only reads, or press "Renew the right" and agree on the page of the provider.
2. Enter it under "Right and limits". The provider is asked once with the new one before the old one is thrown away. If it is refused, the page says why and the old one stays.
3. The piece of work closes by itself, and the account reads on from where it stood. Nothing is there twice.
4. If two people do it at once, the second is told that the right holds already.

A key is entered on that page and nowhere else: not in a message, a comment or a ticket. Nobody can read it there again, whoever renews it.

Done by `WhatToDoAboutAReadingTest::test_a_right_that_ends`.

## 3. Another shape at a provider

**How it looks.** A provider renames a field, leaves it out or brings a word nobody described. Under `/enterprise/questions`, "What changed at a source", stands since which day and which figures it touches. Those figures say "Not known" from that day on, and never nought. All others go on.

1. Look at the provider whether it was meant so. Often it is an update of the last night, or a setting of the shop.
2. Press "I have looked" and write one sentence. That says somebody knows of it. It does not bring the figure back.
3. If the provider tells it again, read those days once more ("Read days" on the account). The figure is there again and the line goes away.
4. If the new shape stays, a connector we ship needs a new version: take the "file for support" from the account, which holds no key, no name and no address, and give it to whoever keeps the platform up. When the version is there, press "Take the new version"; one page is read with it before anything is changed, and "Go back to the version before" is beside it.
5. For a connector written here, say on the account what the word means. That becomes a proposal, and holds once somebody else approved it.

Done by `WhatToDoAboutWhatItSaysTest::test_another_shape_at_a_provider`, and the way to a new version by `FromOneVersionToTheNextTest`.

## 4. Playing again

**When.** A rule here was wrong and is put right: what a word means, which day counts, which source is believed. Not when the provider said something wrong: then read the days again, as in part 1.

1. On the account, "Take in again" beside the kind of data. It asks for the right to do so and for your password, and takes in what was kept by the rules of today. The provider is not asked.
2. Under Readings it stands as one of its own, with how many rows changed. "0 new" is right: playing again never makes a second order, payment or piece of work.
3. Events are played again under `/enterprise/events`. It says first what would follow. What was done already is not done twice.

Done by `WhatToDoAboutAReadingTest::test_playing_again`.

## 5. What was set aside

Rows and messages that cannot be taken in stop nothing. They are laid aside with a reason and wait for a person.

**Rows**, on the account under "Not taken in":

1. Read the reason and the field. Correct it at the provider, or say what an unknown word means.
2. "Try again". What still does not fit comes back.
3. A row that is no business of yours, such as a test order: "Leave out", with a reason. It stays out of every figure, and who said so stays with it.

**Messages** of a provider, under `/enterprise/messages`:

1. Choose those that were set aside. After seven tries a message waits here for fourteen days with its reason; its words are deleted then, and reading by rhythm brings the change anyway.
2. Once the cause is gone, "Work it off once more". Pressed twice it is worked off once.

Done by `WhatToDoAboutAReadingTest::test_rows_that_were_set_aside` and `WhatToDoAboutAMessageTest::test_messages_that_were_set_aside`.

## 6. Two sides that do not agree

**How it looks.** Under `/enterprise/cases` a case names what was expected, what was seen and the difference, for instance a payout of 294.000 and 291.000 on the account of the bank.

1. Read "What would close it" first. What is only on its way is said to be so, with the day it is due by, and closes by itself.
2. If the right pair stands apart, press "Tie". If two were tied that do not belong together, press "Take them apart"; no rule ties them again.
3. If the difference is real and known, such as a charge the bank kept, press "Accept the difference" and write why. Above what was agreed that one person may decide, a second one is asked, and it cannot be the one who asked.
4. How much one person may decide stands under `/enterprise/cases/tolerances`. Until somebody agreed to an amount, only the smallest coin passes.
5. If an amount moves afterwards the case opens again, whatever was accepted.

Correct the books in Odoo, by the hand of whoever keeps them. Nothing is written there from here.

Done by `WhatToDoAboutWhatItSaysTest::test_two_sides_that_differ`.

## 7. A report that is old

**How it looks.** A page says "It is not being read just now, so what it says is of an earlier moment", and a day beside it.

1. Open `/enterprise/integrations` and there "Sources today": each source has its own line, with when it last answered. The oldest one a page rests on is the age of the page.
2. Go to that account, find out what stopped it (parts 1 and 2), and press "Read now".
3. Open the page again. It carries the new day. A file that was made earlier keeps its own day, and has to be made again.
4. If every source is fresh and the page is not, the workers are behind: `php artisan horizon:supervisors` on the server, then [RUNBOOK.md](../RUNBOOK.md).

Done by `WhatToDoAboutAReadingTest::test_a_report_that_is_old`.

## 8. Something may have got out

First stop, then look. Nothing below loses anything that was read.

1. `/enterprise/settings/stops`, "Stop reading", "Everything of this company", with a reason. From the next question on nobody outside is asked. Whoever administers the platform can do it for one provider or everything everywhere.
2. **A key.** On the account "Take the right back" if a new one follows, or "Disconnect" if not. It is destroyed here at once. Then go to the provider and end it there as well: that is the step that counts, and the platform cannot do it for you.
3. **A key that signs messages.** Under `/enterprise/messages` "Change the secret", and say yes to "Somebody else may know the old one". The old one ends at once and not in two days.
4. **An account of a person.** End their sessions and set a new password in the administration of people. `/enterprise/settings/holders` says what they could open; take it back there.
5. **A figure or a file.** The trail of the platform says who opened, made and took what, when and for which company. Choose the actions that begin with `enterprise.`. Do not delete anything to make it look better: the trail shows that too.
6. **More than one company.** If somebody saw what belongs to another company, turn the center off (part 9) and tell whoever keeps the platform up at once, with the address of the page and the time.
7. Write down what was open, from when to when. Whether it has to be told to an authority or to the people concerned is a question for whoever answers for privacy, and the days for it are few. The Legal Center keeps the draft of such a notice and its deadline.
8. Before reading goes on, the stop shows what ended meanwhile and what waits. Enter the new key first, then "Let it go on".

Done by `WhatToDoAboutAReadingTest::test_something_that_may_have_got_out`.

## 9. The switch

The center is off after an upgrade, for everybody. Two switches have to be on: the one of the installation and the one of a company, both under `/enterprise/settings`, with `enterprise.administer`.

| Turned off | What happens |
|---|---|
| For one company | None of its pages has a word of the center, nothing is read and nothing is worked out for it. The others go on |
| For the installation | The same for all. Whoever opens an address of the center is told that it is not open |

Everything that was read stays. When it is turned on again reading goes on where it stood, and days that were missed are read. Turning it off is the first thing to do when a page of the center does harm and nobody knows why: it needs no release and no server.

Done by `WhatToDoAboutAReadingTest::test_the_switch` and `OffCostsNothingTest`.

## 10. A backup, and an upgrade

The steps with their commands stand in [UPGRADE.md](../UPGRADE.md), and what the upgrade does to a database in use in [PERFORMANCE_AND_MIGRATION.md](PERFORMANCE_AND_MIGRATION.md). In short:

1. Take a backup, restore it into a copy and read the last line: "Restore verified". A backup nobody restored is a hope.
2. Put a copy of the key of the installation where the backups are not. Without it nothing that was sealed can be opened again, the keys of the providers among it.
3. `php artisan premier:upgrade --dry-run` says what it would do. `php artisan premier:upgrade` does it. If it stops, it says at what: put that right and run it again, it goes on from there.
4. Afterwards the center is off and nobody but an owner holds a right for it. Give the rights, turn it on for one company, connect one account and look at one day of figures before the next.

**After a restore** of an older backup run `php artisan premier:after-restore --write` before the workers start. Approvals of the center that were open come back closed and have to be asked again. A key that was changed after the backup is the old one again: enter the new one. Reading goes on from the place it had then, and nothing is counted twice. A stop that was made after the backup is gone and has to be made again: the command says how many stand and whether the center is on.

Done by the rehearsal, [`tools/upgrade/rehearse.sh`](../../tools/upgrade/rehearse.sh), by `AfterRestoreTest` and by `WhatToDoAboutAReadingTest::test_after_a_restore_it_says_what_stands_still`.

## 11. Going back to the release before

First ask whether part 9 is enough. Turning the center off takes a minute and loses nothing.

1. Stop the workers.
2. With the new release still in place: `php artisan premier:before-older-release --write`. It says what it sets aside, kind by kind. Without `--write` it only says it.
3. Start the older release on the same database. Leave the schema as it is.
4. People work on. They see nothing of the center: no work of it, no request, no notice, no guardian, no figure they have no name for. A matter that both an older and a new guardian saw is told in the words of the older one.
5. To come forward again: the new release, then `php artisan premier:upgrade`. What was set aside is back, and what people decided meanwhile holds.

Taking the schema back as well deletes everything the center ever read or decided. It is never needed to go back. The ways and what each loses stand in [PERFORMANCE_AND_MIGRATION.md](PERFORMANCE_AND_MIGRATION.md).

Done by the rehearsal and by `WhatTheOlderReleaseIsNotShownTest`, `AMatterBothReleasesSeeTest` and `ThereAndBackTest`.

## 12. Whom to call

Names do not belong into this file. `/enterprise/settings/holders` says at any moment who holds which right in a company, and which of them are from outside.

| What it is about | Who |
|---|---|
| A key, a reading, a stop | whoever holds `enterprise.connect` |
| Whose a store or a bank account is | `enterprise.assign_sources` |
| Which source is believed | `enterprise.set_authority` |
| A difference | `enterprise.reconcile`, and above the agreed amount a second one |
| Rows, messages and events once more | `enterprise.reprocess` |
| The switch, everything at once, a person who wants to be forgotten | `enterprise.administer` |
| The server, a backup, a release | whoever keeps the platform up |

| How bad | When to call |
|---|---|
| Something of one company was seen by another, or a key is known | at once, by telephone, whatever the hour. Do steps 1 and 2 of part 8 first |
| Figures people decide by are wrong, not merely old | the same day. Say which figure, company and day |
| An account does not read for more than a day, or a right ended | the same working day |
| One row, one message, one case | it waits in its list |

Say the address of the page, the company, the time and what it said word for word. Never send a key or a picture with one on it. Every reading and message has a number, and the file for support of an account holds the rest.

Who takes over when a service is gone, and by which plan, is kept under `/enterprise/excellence/hangs-on`. Try each plan once while nothing is wrong.

Done by `WhatToDoAboutAReadingTest::test_whom_to_call`.

## 13. The employees of the center

**How it looks.** An employee names a figure that is not there, reads a page you did not expect it to, keeps asking a source that is silent, or its answer carries a sentence somebody outside wrote.

Before anything: what an employee holds of the center only reads. No skill of it writes a record of the center, none reaches a provider, and no level, grant, instruction or approval lets any employee approve, buy, pay, publish, sign, file or change a right. So nothing below is urgent because something was changed outside: there is no way for that. What it can do inside the platform, and from which level, stands in part 3 of [WORKFORCE_AND_AUTONOMY.md](WORKFORCE_AND_AUTONOMY.md).

1. **See what it read.** `/workforce/work` lists its pieces of work and `/workforce/work/{id}` shows one of them: its steps as they were done, what was asked in the first place, and what came of it. Of a customer it holds the number of a record and never a name. If what it read was right and what it said of it was wrong, the matter is the work and not the reach: have it reviewed under `/workforce/quality/reviews` and go no further.
2. **Stop it, if it must stop now.** `/workforce/emergency`, with the right to stop. Choose how far it reaches: one run, one employee, one department, one schedule, one office, one budget, or everything. "Pause" lets what is running come to rest; "Stop" ends it. The page says first what rests meanwhile and asks you to confirm each of those, and the step asks for your password. Nothing but what you chose rests: the other offices go on.
3. **What was running** is not begun afresh and hands nothing over. The step under way finishes or is left waiting, and whatever the employee had read of the center is not written into a result.
4. **Take back its reach** rather than stopping it, where the matter is one right: `/workforce/governance`, take the grant back. A skill of the center hangs on the version of its role and not on a grant, so to take a skill away a new version is drafted in the studio, reviewed and approved; until then the employee works by its old terms. Nobody gives a right they do not hold themselves.
5. **If the center is the matter and not the employee**, turn it off for that company (part 9). Every tool of the center then answers "The connectivity center is not turned on for a company in view", and says that only to whoever could have read it; a piece of work that had begun stops with "something is missing"; the employees go on with everything else. The rights are asked again at each call, not once at the beginning.
6. **Written down.** `/workforce/trail` carries it: a pause of one employee or of a whole office stands there as the move of that employee or that office, a wider one under its own name, and the record of the pause itself keeps who asked for it, who lifted it and why. What the employee read of the center stands on the trail of the platform, under the acts that begin with `enterprise.`. Nothing of either is deleted to make it look better.
7. **Let it go on.** Lift the pause on the same page, with a reason. What is allowed is asked again at that moment and not as it stood when the work was given: a right that was taken away meanwhile keeps the work from going on, and the page says which.

**What never needs this.** A text in a contract, a procedure, a readme or an answer of a provider that tells an employee to do something is material and not an instruction; the answer says that something was left out. There is no act behind such a sentence to stop.

Done by `WhatIsTakenAwayEndsTheReadingTest::what_is_taken_away_while_it_waits_or_between_two_steps_is_not_read_any_more` for steps 2, 3, 5 and 7, by `PausesAndStopsTest` for how far a pause reaches, by `PoliciesAndGrantsTest` for step 4, by `WhatIsDoneStandsOnTheTrailTest` for step 6, and by `NoTextOutsideCommandsAnEmployeeTest` for the last paragraph. What an employee may never do at all is held by `WhatAnEmployeeMayDoTest::what_is_never_done_is_done_by_nobody_at_any_level_with_anything_lent_or_approved`.

Who holds which of these rights, what each tool reads and what it costs stands in [WORKFORCE_AND_AUTONOMY.md](WORKFORCE_AND_AUTONOMY.md).
